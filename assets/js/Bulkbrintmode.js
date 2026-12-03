(function () {
  const MAX_SELECTION = 15;
  const PAGE_SIZE = 15;
  const RECENT_DAYS = 90;
  const allGuides = Array.isArray(window.BULK_PRINT_GUIDES) ? window.BULK_PRINT_GUIDES : [];

  const categoryFilter = document.getElementById('category-filter');
  const statusFilter = document.getElementById('status-filter');
  const loadGuidesBtn = document.getElementById('load-guides');
  const tbody = document.getElementById('guides-tbody');
  const selectAllBtn = document.getElementById('select-all');
  const printBtn = document.getElementById('print-btn');
  const issuedDateInput = document.getElementById('bulk-issued-date');
  const expiryDateInput = document.getElementById('bulk-expiry-date');
  const clearAllBtn = document.getElementById('clear-all');
  const warningBox = document.getElementById('warning-box');
  const successBox = document.getElementById('success-box');
  const statTotal = document.getElementById('stat-total');
  const statSelected = document.getElementById('stat-selected');
  const statReady = document.getElementById('stat-ready');
  const statMax = document.getElementById('stat-max');
  const maxSelectionLabel = document.getElementById('max-selection-label');
  const footerCount = document.getElementById('footer-count');
  const capacityCard = document.getElementById('capacity-card');
  const capacityText = document.getElementById('capacity-text');
  const capacityBar = document.getElementById('capacity-bar');
  const backButton = document.getElementById('back-button');
  const printLoadingBanner = document.getElementById('print-loading-banner');
  const prevPageBtn = document.getElementById('prev-page');
  const nextPageBtn = document.getElementById('next-page');
  const pageInfo = document.getElementById('page-info');

  let filterCategory = categoryFilter ? categoryFilter.value : 'national';
  let filterStatus = statusFilter ? statusFilter.value : 'recently-added';
  let loadedCategory = filterCategory;
  let loadedStatus = filterStatus;
  let selectedIds = new Set();
  let isPrinting = false;
  let currentPage = 1;

  statMax.textContent = String(MAX_SELECTION);
  maxSelectionLabel.textContent = String(MAX_SELECTION);

  function parseDate(dateValue) {
    if (!dateValue) return null;
    const raw = String(dateValue).trim();
    if (!raw) return null;

    // Support DB ISO format: YYYY-MM-DD (and YYYY/MM/DD, YYYY.MM.DD)
    let match = raw.match(/^(\d{4})[-/.](\d{1,2})[-/.](\d{1,2})$/);
    if (match) {
      const year = Number(match[1]);
      const month = Number(match[2]);
      const day = Number(match[3]);
      const parsedIso = new Date(year, month - 1, day);
      if (
        parsedIso.getFullYear() === year &&
        parsedIso.getMonth() === month - 1 &&
        parsedIso.getDate() === day
      ) {
        return parsedIso;
      }
      return null;
    }

    // Support display format: DD/MM/YYYY (and DD-MM-YYYY, DD.MM.YYYY)
    match = raw.match(/^(\d{1,2})[-/.](\d{1,2})[-/.](\d{4})$/);
    if (match) {
      const day = Number(match[1]);
      const month = Number(match[2]);
      const year = Number(match[3]);
      const parsedDmy = new Date(year, month - 1, day);
      if (
        parsedDmy.getFullYear() === year &&
        parsedDmy.getMonth() === month - 1 &&
        parsedDmy.getDate() === day
      ) {
        return parsedDmy;
      }
      return null;
    }

    const parsed = new Date(raw);
    if (Number.isNaN(parsed.getTime())) return null;
    return parsed;
  }

  function ageInDays(dateValue) {
    const date = parseDate(dateValue);
    if (!date) return null;
    const now = new Date();
    const diffMs = now.getTime() - date.getTime();
    return Math.floor(diffMs / (1000 * 60 * 60 * 24));
  }

  function normalizeDateOnly(date) {
    const d = new Date(date.getTime());
    d.setHours(0, 0, 0, 0);
    return d;
  }

  function isExpiredGuide(guide) {
    const today = normalizeDateOnly(new Date());
    const explicitExpiry = parseDate(guide.expiryDate || guide.expiry);

    // Prefer saved Expiry Date from the record when available.
    if (explicitExpiry) {
      return normalizeDateOnly(explicitExpiry).getTime() <= today.getTime();
    }

    const issueDate = parseDate(guide.regDate);
    if (!issueDate) return false;

    // Fallback rule: if Expiry Date is missing, treat ID as expiring 2 years after Issued Date.
    const calculatedExpiry = new Date(issueDate.getTime());
    calculatedExpiry.setFullYear(calculatedExpiry.getFullYear() + 2);
    return normalizeDateOnly(calculatedExpiry).getTime() <= today.getTime();
  }

  function matchesSecondFilter(guide) {
    const status = String(guide.status || '').trim().toLowerCase();
    const days = ageInDays(guide.regDate);

    if (loadedStatus === 'all-data') return true;
    if (loadedStatus === 'printed') return status === 'printed';
    if (loadedStatus === 'not-printed') return status !== 'printed';
    if (loadedStatus === 'recently-added') return days !== null && days <= RECENT_DAYS;
    if (loadedStatus === 'old-data') return days === null || days > RECENT_DAYS;
    if (loadedStatus === 'expiry-date') return isExpiredGuide(guide);
    return true;
  }

  function getFilteredGuides() {
    return allGuides.filter(function (g) {
      const categoryMatch = loadedCategory === 'all' || g.category.toLowerCase() === loadedCategory;
      return categoryMatch && matchesSecondFilter(g);
    });
  }

  
  function formatDisplayDate(isoDate) {
    if (!isoDate) return '';
    const parsed = parseDate(isoDate);
    if (!parsed) return '';
    const day = String(parsed.getDate()).padStart(2, '0');
    const month = String(parsed.getMonth() + 1).padStart(2, '0');
    const year = parsed.getFullYear();
    return day + '/' + month + '/' + year;
  }

  function setGuidesAsPrinted(ids, issuedDate, expiryDate) {
    const idSet = new Set(ids);
    const issuedDisplay = formatDisplayDate(issuedDate);
    const expiryDisplay = formatDisplayDate(expiryDate);

    allGuides.forEach(function (guide) {
      if (!idSet.has(guide.id)) return;
      guide.status = 'Printed';
      guide.regDate = issuedDate;
      guide.expiryDate = expiryDate;
      guide.issued = issuedDisplay;
      guide.expiry = expiryDisplay;
    });
  }

  async function updateSelectedGuidesInDatabase(ids, issuedDate, expiryDate) {
    const params = new URLSearchParams();
    params.set('action', 'bulk_update_print');
    params.set('issued_date', issuedDate);
    params.set('expiry_date', expiryDate);
    params.set('selected_ids', JSON.stringify(ids));

    const response = await fetch('Bulkbrintmode.php', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'
      },
      body: params.toString()
    });

    if (!response.ok) {
      throw new Error('Failed to update database.');
    }

    const data = await response.json();
    if (!data || !data.success) {
      throw new Error((data && data.message) ? data.message : 'Database update failed.');
    }
  }

  function mapCategoryToType(category) {
    const raw = String(category || '').trim().toLowerCase();
    if (raw === 'national') return 'National';
    if (raw === 'chauffeur') return 'Chauffeur';
    if (raw === 'area') return 'Area';
    if (raw === 'site') return 'Site';
    return 'National';
  }

  async function fetchGuideForCard(guideSummary) {
    const type = mapCategoryToType(guideSummary.category);
    const response = await fetch(
      'get_guide.php?id=' + encodeURIComponent(guideSummary.id) + '&type=' + encodeURIComponent(type)
    );

    if (!response.ok) {
      throw new Error('Failed to load guide details for ' + guideSummary.id + '.');
    }

    const data = await response.json();
    if (!data || !data.success || !data.guide) {
      throw new Error('Guide record not found for ' + guideSummary.id + '.');
    }

    return data.guide;
  }

  async function generateQrForGuideId(guideId) {
    const cleaned = String(guideId || '').trim();
    if (!cleaned) {
      throw new Error('Guide ID missing for QR generation.');
    }

    const response = await fetch('qr-generator.php', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'
      },
      body: 'guide_id=' + encodeURIComponent(cleaned)
    });

    if (!response.ok) {
      throw new Error('QR generation request failed for ' + cleaned + '.');
    }

    const data = await response.json();
    if (!data || data.status !== 'success') {
      throw new Error((data && data.message) ? data.message : ('QR generation failed for ' + cleaned + '.'));
    }

    return data;
  }

  async function captureCardSide(element) {
    if (typeof captureCardSideForPdf === 'function') {
      return captureCardSideForPdf(element);
    }
    if (!window.html2canvas) {
      throw new Error('html2canvas library is not loaded.');
    }
    return window.html2canvas(element, {
      backgroundColor: null,
      scale: Math.min(window.devicePixelRatio || 1, 2),
      useCORS: true,
      allowTaint: true
    });
  }

  async function generateBulkCardPdfBlob(ids, issuedDate, expiryDate) {
    if (typeof renderIdCardPreview !== 'function') {
      throw new Error('ID card renderer is not available.');
    }

    const jsPdfNamespace = window.jspdf || {};
    const jsPDF = jsPdfNamespace.jsPDF;
    if (!jsPDF) {
      throw new Error('jsPDF library is not loaded.');
    }

    const preview = document.getElementById('idPreview');
    if (!preview) {
      throw new Error('ID preview template is not available.');
    }

    const frontSide = preview.querySelector('.card-front');
    const backSide = preview.querySelector('.card-back');
    if (!frontSide || !backSide) {
      throw new Error('ID card front/back template is missing.');
    }

    const wasHidden = preview.classList.contains('hidden');
    preview.classList.remove('hidden');

    const CARD_WIDTH_MM = 53.98;
    const CARD_HEIGHT_MM = 85.6;
    const pdf = new jsPDF({
      orientation: 'portrait',
      unit: 'mm',
      format: [CARD_WIDTH_MM, CARD_HEIGHT_MM],
      compress: true
    });

    try {
      for (let i = 0; i < ids.length; i += 1) {
        const summary = allGuides.find(function (g) { return g.id === ids[i]; });
        if (!summary) continue;

        const guide = await fetchGuideForCard(summary);
        const qrData = await generateQrForGuideId(summary.id);
        guide.reg_date = issuedDate;
        guide.expiry_date = expiryDate;
        guide.status = 'Printed';

        renderIdCardPreview(guide);
        const qrEl = document.getElementById('cardQr');
        if (qrEl && qrData.qr_path) {
          const qrPath = String(qrData.qr_path);
          qrEl.src = (/^https?:\/\//i.test(qrPath) ? qrPath : '../' + qrPath) + (qrPath.includes('?') ? '&' : '?') + 't=' + Date.now();
        }
        if (typeof waitForPreviewImages === 'function') {
          await waitForPreviewImages(preview, 8000);
        }

        const frontCanvas = await captureCardSide(frontSide);
        const backCanvas = await captureCardSide(backSide);
        if (!frontCanvas || !backCanvas) {
          throw new Error('Unable to render ID card sides for ' + summary.id + '.');
        }

        if (i > 0) {
          pdf.addPage();
        }
        pdf.addImage(
          frontCanvas.toDataURL('image/png'),
          'PNG',
          0,
          0,
          CARD_WIDTH_MM,
          CARD_HEIGHT_MM,
          undefined,
          'FAST'
        );

        pdf.addPage();
        pdf.addImage(
          backCanvas.toDataURL('image/png'),
          'PNG',
          0,
          0,
          CARD_WIDTH_MM,
          CARD_HEIGHT_MM,
          undefined,
          'FAST'
        );
      }

      return pdf.output('blob');
    } finally {
      if (wasHidden) {
        preview.classList.add('hidden');
      }
    }
  }

  async function autoPrintSelectedGuides(ids, issuedDate, expiryDate) {
    const pdfBlob = await generateBulkCardPdfBlob(ids, issuedDate, expiryDate);
    if (!pdfBlob) {
      throw new Error('Failed to generate PDF for printing.');
    }

    const pdfUrl = URL.createObjectURL(pdfBlob);
    const printWindow = window.open(pdfUrl, '_blank');

    if (!printWindow) {
      const link = document.createElement('a');
      link.href = pdfUrl;
      link.download = 'Bulk-Print-' + Date.now() + '.pdf';
      link.click();
      URL.revokeObjectURL(pdfUrl);
      throw new Error('Popup blocked. PDF downloaded - please open and print manually.');
    }

    printWindow.addEventListener('load', function () {
      setTimeout(function () {
        printWindow.print();
      }, 250);
    });

    setTimeout(function () {
      URL.revokeObjectURL(pdfUrl);
    }, 60000);
  }
  function statusClass(status) {
    if (status === 'Approved') return 'status-approved';
    if (status === 'Printed') return 'status-approved';
    if (status === 'Pending') return 'status-pending';
    return 'status-suspended';
  }

  function showWarning(message) {
    warningBox.textContent = message;
    warningBox.classList.remove('hidden');
    setTimeout(function () {
      warningBox.classList.add('hidden');
    }, 3000);
  }

  function showSuccess(count) {
    successBox.textContent = 'Print job sent successfully. ' + count + ' ID card(s) are being processed by the Zebra ZC300 printer.';
    successBox.classList.remove('hidden');
    setTimeout(function () {
      successBox.classList.add('hidden');
    }, 6000);
  }

  function updateSummary(filtered, visible) {
    const selectedCount = selectedIds.size;
    statTotal.textContent = String(filtered.length);
    statSelected.textContent = String(selectedCount);
    statReady.textContent = String(selectedCount);
    footerCount.textContent = String(selectedCount);

    if (selectedCount > 0) {
      clearAllBtn.classList.remove('hidden');
      capacityCard.classList.remove('hidden');
    } else {
      clearAllBtn.classList.add('hidden');
      capacityCard.classList.add('hidden');
    }

    const percent = Math.round((selectedCount / MAX_SELECTION) * 100);
    capacityText.textContent = selectedCount + ' of ' + MAX_SELECTION + ' slots used';
    capacityBar.style.width = percent + '%';
    capacityBar.style.background = percent >= 100 ? '#dc2626' : percent >= 70 ? '#d97706' : '#1e3a6e';

    if (isPrinting) {
      printBtn.disabled = true;
      printBtn.textContent = 'Sending to Printer...';
      if (printLoadingBanner) printLoadingBanner.classList.remove('hidden');
    } else {
      if (printLoadingBanner) printLoadingBanner.classList.add('hidden');
      printBtn.disabled = selectedCount === 0;
      if (selectedCount === 0) {
        printBtn.textContent = 'Print Selected (Max 15)';
      } else {
        printBtn.textContent = 'Print Selected (' + selectedCount + ' / Max 15)';
      }
    }

    const visibleIds = visible.map(function (g) { return g.id; });
    const allVisibleSelected = visibleIds.length > 0 && visibleIds.every(function (id) { return selectedIds.has(id); });
    selectAllBtn.textContent = allVisibleSelected ? 'Deselect' : 'Select';
    selectAllBtn.title = allVisibleSelected ? 'Deselect this page' : 'Select this page (up to 15)';
    selectAllBtn.disabled = visibleIds.length === 0;
  }

  function renderRows() {
    const filtered = getFilteredGuides();
    const pageCount = Math.max(1, Math.ceil(filtered.length / PAGE_SIZE));
    currentPage = Math.min(currentPage, pageCount);
    const start = (currentPage - 1) * PAGE_SIZE;
    const visible = filtered.slice(start, start + PAGE_SIZE);
    pageInfo.textContent = filtered.length
      ? 'Showing ' + (start + 1) + '–' + (start + visible.length) + ' of ' + filtered.length + ' · Page ' + currentPage + ' of ' + pageCount
      : 'No records';
    prevPageBtn.disabled = currentPage <= 1;
    nextPageBtn.disabled = currentPage >= pageCount;

    if (filtered.length === 0) {
      tbody.innerHTML = '<tr><td colspan="11" style="text-align:center;padding:40px;color:#6b7280;">No guides found. Adjust filters and click "Load Guides".</td></tr>';
      updateSummary(filtered, visible);
      return;
    }

    const html = visible.map(function (guide) {
      const isSelected = selectedIds.has(guide.id);
      return '' +
        '<tr class="guide-row' + (isSelected ? ' selected' : '') + '" data-id="' + guide.id + '">' +
          '<td class="col-select">' + (isSelected ? '☑' : '☐') + '</td>' +
          '<td><strong>' + guide.id + '</strong></td>' +
          '<td>' + guide.name + '</td>' +
          '<td>' + (guide.nick || '') + '</td>' +
          '<td>' + guide.nic + '</td>' +
          '<td>' + (guide.languages || '') + '</td>' +
          '<td>' + (guide.address || '') + '</td>' +
          '<td>' + guide.category + '</td>' +
          '<td><span class="status ' + statusClass(guide.status) + '">' + guide.status + '</span></td>' +
          '<td>' + (guide.issued || '') + '</td>' +
          '<td>' + guide.expiry + '</td>' +
        '</tr>';
    }).join('');

    tbody.innerHTML = html;
    updateSummary(filtered, visible);
  }

  function toggleSelection(id) {
    if (selectedIds.has(id)) {
      selectedIds.delete(id);
      return;
    }
    if (selectedIds.size >= MAX_SELECTION) {
      showWarning('Maximum selection reached. Only ' + MAX_SELECTION + ' records can be printed at once.');
      return;
    }
    selectedIds.add(id);
  }

  function handleBackNavigation(event) {
    if (event) event.preventDefault();
    if (backButton) {
      backButton.classList.add('is-pressed');
      setTimeout(function () {
        backButton.classList.remove('is-pressed');
      }, 140);
    }

    const fallbackUrl = (backButton && backButton.dataset && backButton.dataset.fallback) ? backButton.dataset.fallback : 'dashboard.php';

    try {
      if (window.history.length > 1) {
        window.history.back();
        return;
      }
    } catch (err) {
      // Ignore and use fallback navigation.
    }

    window.location.href = fallbackUrl;
  }

  loadGuidesBtn.addEventListener('click', function () {
    loadedCategory = filterCategory;
    loadedStatus = filterStatus;
    selectedIds = new Set();
    currentPage = 1;
    successBox.classList.add('hidden');
    renderRows();
  });

  categoryFilter.addEventListener('change', function (e) {
    filterCategory = e.target.value;
  });

  if (statusFilter) {
    statusFilter.addEventListener('change', function (e) {
      filterStatus = e.target.value;
    });
  }

  tbody.addEventListener('click', function (e) {
    const row = e.target.closest('tr[data-id]');
    if (!row) return;
    toggleSelection(row.getAttribute('data-id'));
    renderRows();
  });

  selectAllBtn.addEventListener('click', function () {
    const filtered = getFilteredGuides();
    const start = (currentPage - 1) * PAGE_SIZE;
    const visibleIds = filtered.slice(start, start + PAGE_SIZE).map(function (g) { return g.id; });
    const allVisibleSelected = visibleIds.length > 0 && visibleIds.every(function (id) { return selectedIds.has(id); });

    if (allVisibleSelected) {
      visibleIds.forEach(function (id) { selectedIds.delete(id); });
    } else {
      for (let i = 0; i < visibleIds.length; i += 1) {
        if (selectedIds.size >= MAX_SELECTION) {
          showWarning('Maximum selection reached. Only ' + MAX_SELECTION + ' records can be printed at once.');
          break;
        }
        selectedIds.add(visibleIds[i]);
      }
    }

    renderRows();
  });

  prevPageBtn.addEventListener('click', function () {
    if (currentPage > 1) { currentPage -= 1; renderRows(); }
  });
  nextPageBtn.addEventListener('click', function () {
    if (currentPage * PAGE_SIZE < getFilteredGuides().length) { currentPage += 1; renderRows(); }
  });

  clearAllBtn.addEventListener('click', function () {
    selectedIds = new Set();
    renderRows();
  });

  if (backButton) {
    backButton.addEventListener('click', handleBackNavigation);
  }

  printBtn.addEventListener('click', async function () {
    if (selectedIds.size === 0 || isPrinting) return;

    const issuedDate = issuedDateInput ? issuedDateInput.value : '';
    const expiryDate = expiryDateInput ? expiryDateInput.value : '';

    if (!issuedDate || !expiryDate) {
      showWarning('Please enter Issued Date and Expiry Date before printing.');
      return;
    }

    if (new Date(expiryDate).getTime() < new Date(issuedDate).getTime()) {
      showWarning('Expiry Date cannot be earlier than Issued Date.');
      return;
    }

    const selectedList = Array.from(selectedIds);
    const count = selectedList.length;
    isPrinting = true;
    renderRows();

    try {
      await updateSelectedGuidesInDatabase(selectedList, issuedDate, expiryDate);
      setGuidesAsPrinted(selectedList, issuedDate, expiryDate);
      await autoPrintSelectedGuides(selectedList, issuedDate, expiryDate);
      selectedIds = new Set();
      showSuccess(count);
      renderRows();
    } catch (err) {
      showWarning(err && err.message ? err.message : 'Print update failed.');
      renderRows();
    } finally {
      isPrinting = false;
      renderRows();
    }
  });

  renderRows();
})();

