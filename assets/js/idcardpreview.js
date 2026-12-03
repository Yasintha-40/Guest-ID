// ======================================================
// ID CARD PREVIEW SCRIPT
// File: assets/js/idcardpreview.js
// ======================================================

/**
 * Format address for ID card printing (SLTDA standard).
 * - Combines address1 and address2
 * - Breaks intelligently at spaces/commas only (no mid-word breaks)
 * - Returns exactly 2 lines (or fewer if address is short)
 * - Deterministic output for consistent printing
 * @param {Object} guide
 * @returns {string[]} Array of 1-2 address lines
 */
function getGuideAddressLines(guide) {
    if (!guide) return [];

    // Clean and normalize both address fields
    const addr1Raw = guide.address1 ? String(guide.address1).trim() : '';
    const addr2Raw = guide.address2 ? String(guide.address2).trim() : '';

    // Remove user-entered newlines and collapse multiple spaces
    const addr1 = addr1Raw
        .split(/\r?\n/)
        .map((line) => line.trim())
        .filter(Boolean)
        .join(' ')
        .replace(/\s+/g, ' ')
        .trim();

    const addr2 = addr2Raw
        .split(/\r?\n/)
        .map((line) => line.trim())
        .filter(Boolean)
        .join(' ')
        .replace(/\s+/g, ' ')
        .trim();

    // Combine into single clean string
    const fullAddress = [addr1, addr2]
        .filter(Boolean)
        .join(' ')
        .replace(/\s+/g, ' ')
        .trim();

    if (!fullAddress) return [];

    // Target character limit per line (matches SLTDA printed cards)
    const MAX_CHARS_LINE1 = 45;
    const MAX_CHARS_LINE2 = 45;

    // If address fits on one line, return it
    if (fullAddress.length <= MAX_CHARS_LINE1) {
        return [fullAddress];
    }

    // Find best break point for line 1 (prefer comma, then space)
    let breakPoint = -1;
    
    // Try to break at last comma before limit
    for (let i = MAX_CHARS_LINE1; i >= 0; i--) {
        if (fullAddress[i] === ',') {
            breakPoint = i + 1; // Include the comma
            break;
        }
    }

    // If no comma found, break at last space before limit
    if (breakPoint === -1) {
        for (let i = MAX_CHARS_LINE1; i >= 0; i--) {
            if (fullAddress[i] === ' ') {
                breakPoint = i;
                break;
            }
        }
    }

    // Fallback: if no break point found, force break at limit
    if (breakPoint === -1) {
        breakPoint = MAX_CHARS_LINE1;
    }

    // Split into two lines
    const line1 = fullAddress.slice(0, breakPoint).trim();
    const line2 = fullAddress.slice(breakPoint).trim().slice(0, MAX_CHARS_LINE2);

    return [line1, line2].filter(Boolean);
}


/**
 * Render ID Card Preview using guide data
 * @param {Object} guide - Guide object from get_guide.php
 */
function renderIdCardPreview(guide) {
    // NEW: Select template by guide type so Chauffeur/Area use the correct design.
    const typeName = (guide.type_name || '').toLowerCase();
    const guideIdRaw = String(guide.guide_id || '').trim().toUpperCase();
    const guideIdPrefix = guideIdRaw.split('-')[0] || '';
    const isSiteType = typeName.includes('site') || guideIdPrefix === 'S';
    const isAreaType = typeName.includes('area') || guideIdPrefix === 'A';
    const isChauffeurType = typeName.includes('chauffeur');
    const isNationalType = !isSiteType && !isAreaType && !isChauffeurType && (
        typeName.includes('national') || guideIdPrefix === 'N' || guideIdPrefix === ''
    );
    // NEW: Use updated National Guide templates for the default preview.
    const nationalFrontImage = '../img/National_ID_Frontend.png?v=20260625d';
    const nationalBackImage = '../img/National_ID_Back.png?v=20260625';
    let defaultFront = nationalFrontImage;
    let defaultBack = nationalBackImage;

    function normalizeProvinceKey(rawValue) {
        const base = String(rawValue || '')
            .toLowerCase()
            .replace(/province/g, '')
            .replace(/[_-]+/g, ' ')
            .replace(/[.,]/g, ' ')
            .replace(/\s+/g, ' ')
            .trim();
        if (!base) return '';
        if (base === 'northcentral') return 'north central';
        if (base === 'northwestern') return 'north western';
        if (base === 'northwest') return 'north west';
        return base;
    }

    if (isChauffeurType) {
        // NEW: Use Chauffeur templates when user selects Chauffeur Guide.
        defaultFront = '../img/profile_pictures/other/Chauffeur/chauffeur_guide_front_side.jpg';
        defaultBack = '../img/profile_pictures/other/Chauffeur/chofa_guide_back_side.jpg';
    } else if (isAreaType) {
        // NEW: Use Area Guide back template and province-specific front templates.
        defaultBack = '../img/profile_pictures/other/Area Guide/area_guide_back_side.jpg';
        const provinceKey = normalizeProvinceKey(guide.province_name);
        const areaFrontByProvince = {
            'central': '../img/profile_pictures/other/Area Guide/area_guide_front_side_central.jpg',
            'eastern': '../img/profile_pictures/other/Area Guide/area_guide_front_side_este (1).jpg',
            'western': '../img/profile_pictures/other/Area Guide/area_guide_front_side-west (1).jpg',
            'southern': '../img/profile_pictures/other/Area Guide/area_guide_front_side_sout (1).jpg',
            'north': '../img/profile_pictures/other/Area Guide/area_guide_front_side-nort (1).jpg',
            'northern': '../img/profile_pictures/other/Area Guide/area_guide_front_side-nort (1).jpg',
            'north central': '../img/profile_pictures/other/Area Guide/area_guide_front_side_nort_cent (1).jpg',
            'north western': '../img/profile_pictures/other/Area Guide/area_guide_front_side_nort_west (1).jpg',
            'sabaragamuwa': '../img/profile_pictures/other/Area Guide/area_guide_front_side_saba (1).jpg',
            'uva': '../img/profile_pictures/other/Area Guide/area_guide_front_side_uva (1).jpg'
        };
        if (areaFrontByProvince[provinceKey]) {
            defaultFront = areaFrontByProvince[provinceKey];
        }
    } else if (isSiteType) {
        // NEW: Use Site Guide back template and province-specific front templates.
        defaultBack = '../img/profile_pictures/other/site_guide/Site_guide_back_side.jpg';
        defaultFront = '../img/profile_pictures/other/site_guide/site_guide_front_side_cent.jpg';
        const provinceKey = normalizeProvinceKey(guide.province_name);
        const siteFrontByProvince = {
            'central': '../img/profile_pictures/other/site_guide/site_guide_front_side_cent.jpg',
            'eastern': '../img/profile_pictures/other/site_guide/site_guide_front_side_east (1).jpg',
            'western': '../img/profile_pictures/other/site_guide/site_guide_front_side_west (1).jpg',
            'southern': '../img/profile_pictures/other/site_guide/site_guide_front_side_sout (1).jpg',
            'north': '../img/profile_pictures/other/site_guide/site_guide_front_side_nort (1).jpg',
            'northern': '../img/profile_pictures/other/site_guide/site_guide_front_side_nort (1).jpg',
            'north central': '../img/profile_pictures/other/site_guide/site_guide_front_side_nort_cent (1).jpg',
            'north western': '../img/profile_pictures/other/site_guide/site_guide_front_side_nort_west (1).jpg',
            'north west': '../img/profile_pictures/other/site_guide/site_guide_front_side_nort_west (1).jpg',
            'sabaragamuwa': '../img/profile_pictures/other/site_guide/site_guide_front_side_saba (1).jpg',
            'uva': '../img/profile_pictures/other/site_guide/site_guide_front_side_uva (1).jpg'
        };
        if (siteFrontByProvince[provinceKey]) {
            defaultFront = siteFrontByProvince[provinceKey];
        }
    } else if (isNationalType) {
        defaultFront = nationalFrontImage;
        defaultBack = nationalBackImage;
    }

    // NEW: Apply template-specific styling hooks for layout tweaks.
    const previewRoot = document.getElementById('idPreview');
    if (previewRoot) {
        previewRoot.classList.remove('id-preview--chauffeur', 'id-preview--national', 'id-preview--area', 'id-preview--site');
        if (typeName.includes('chauffeur')) {
            previewRoot.classList.add('id-preview--chauffeur');
        } else if (isAreaType) {
            previewRoot.classList.add('id-preview--area');
        } else if (isSiteType) {
            previewRoot.classList.add('id-preview--site');
        } else {
            previewRoot.classList.add('id-preview--national');
        }
    }

    // NEW: Keep safe fallback image if guide photo is missing.
    const fallbackPhoto = '../img/default_photo.png';
    const defaultPhotoPattern = /default_photo\.png$/i;
    const defaultQrPattern = /default_qr\.png$/i;

    // NEW: Normalize DB paths so they resolve from /public/ correctly.
    // NEW: Some records store only the filename (e.g., "N-0012.jpg"), so map to /img/profile_pictures.
    function normalizePath(path) {
        if (!path) return '';
        const cleaned = String(path).trim().replace(/\\/g, '/');
        if (cleaned.startsWith('guide_file.php?')) return cleaned;
        if (cleaned.startsWith('http://') || cleaned.startsWith('https://') || cleaned.startsWith('data:')) {
            return cleaned;
        }
        if (cleaned.startsWith('/') || cleaned.startsWith('../')) {
            return cleaned;
        }
        // NEW: Respect legacy DB folders like CHAUFFEUR_GUIDE_PHOTO at project root.
        if (cleaned.toUpperCase().includes('GUIDE_PHOTO')) {
            return `../${cleaned}`;
        }
        if (cleaned.startsWith('img/')) {
            return `../${cleaned}`;
        }
        if (cleaned.startsWith('profile_pictures/')) {
            return `../img/${cleaned}`;
        }
        const imgIndex = cleaned.indexOf('img/profile_pictures/');
        if (imgIndex !== -1) {
            return `../${cleaned.slice(imgIndex)}`;
        }
        return `../img/profile_pictures/${cleaned}`;
    }

    // NEW: Format dates as DD-MM-YYYY for the card preview.
    function formatCardDate(value) {
        if (!value) return '';
        const str = String(value).trim();
        const match = str.match(/^(\d{4})-(\d{2})-(\d{2})$/);
        if (match) {
            return `${match[3]}-${match[2]}-${match[1]}`;
        }
        return str;
    }

    // NEW: Guard DOM updates so missing preview fields don't crash the page.
    function setText(id, value) {
        const el = document.getElementById(id);
        if (el) {
            el.innerText = value;
        }
    }

    // NEW: Guard image assignments to avoid null errors on pages without the preview.
    function setSrc(id, value) {
        const el = document.getElementById(id);
        if (el) {
            el.src = value;
        }
    }

    // NEW: Apply a fallback image if the main source fails to load.
    function setImageWithFallback(id, primarySrc, fallbackSrc) {
        const el = document.getElementById(id);
        if (!el) return;
        el.onerror = () => {
            if (el.src !== fallbackSrc) {
                el.src = fallbackSrc;
            }
        };
        el.src = primarySrc || fallbackSrc;
    }

    const frontBgEl = document.getElementById('cardFrontBg');
    const backBgEl = document.getElementById('cardBackBg');

    if (frontBgEl) {
        frontBgEl.src = defaultFront;
    }
    if (backBgEl) {
        backBgEl.src = defaultBack;
    }

    // ---------- FRONT SIDE ----------
    setText('cardNickName', guide.name_nick || '');

    // NEW: Show "All Island" for both National and Chauffeur guides
    // Site/Area guides show province/site instead
    const isSite = isSiteType;
    const isArea = isAreaType;
    const guideTypeLabel = (isSite || isArea)
        ? ''
        : 'All Island';
    setText('cardGuideType', guideTypeLabel);

    // NEW: For Site Guides, prioritize site name over province
    let displayText = '';
    if (isSite) {
        // Site Guides: show site name (e.g., "Sigiriya")
        displayText = guide.site || guide.province_name || guide.province || '';
    } else if (isArea) {
        // Area Guides: show province
        displayText = guide.province_name || guide.province || '';
    }
    
    let provinceValue = String(displayText || '').trim();
    if (!provinceValue || provinceValue === 'N/A') {
        const fallback = guide.province_id;
        const fallbackValue = String(fallback || '').trim();
        if (fallbackValue && isNaN(Number(fallbackValue))) {
            provinceValue = fallbackValue;
        }
    }
    const provinceText = (provinceValue && provinceValue !== 'N/A' && isNaN(Number(provinceValue))) ? provinceValue : '';
    const showProvince = (isSite || isArea) && !!provinceText;
    setText('cardProvince', showProvince ? provinceText : '');
    const provinceEl = document.getElementById('cardProvince');
    if (provinceEl) {
        provinceEl.style.display = showProvince ? 'block' : 'none';
    }

    setText('cardGuideId', guide.guide_id || '');

    setText('cardIssued', formatCardDate(guide.reg_date));

    setText('cardExpiry', formatCardDate(guide.expiry_date));

    // ---------- BACK SIDE ----------
    setText('cardFullName', guide.name_initials || '');

    // NEW: Clean and format address to avoid double commas and force a tidy wrap.
    const addressEl = document.getElementById('cardAddress');
    if (addressEl) {
        const addressLines = getGuideAddressLines(guide);
        addressEl.textContent = '';
        addressLines.forEach((line) => {
            const lineEl = document.createElement('span');
            lineEl.className = 'card-address-line';
            lineEl.textContent = line;
            addressEl.appendChild(lineEl);
        });

        const compactLength = addressLines.join(' ').replace(/\s+/g, ' ').length;
        addressEl.classList.toggle('card-address--small', compactLength > 70);
    }

    setText('cardNIC', guide.nic || '');

    // NEW: Format Languages to wrap cleanly when many entries are provided.
    const languagesEl = document.getElementById('cardLanguages');
    if (languagesEl) {
        const rawLanguages = guide.languages || 'English';
        const parts = String(rawLanguages)
            .split(',')
            .map((part) => part.trim())
            .filter(Boolean);

        // NEW: Wrap languages into 3-per-line with trailing commas for printed style.
        let formattedLanguages = parts.join(', ');
        if (parts.length > 2) {
            const lines = [];
            for (let i = 0; i < parts.length; i += 3) {
                const chunk = parts.slice(i, i + 3);
                let line = chunk.join(', ');
                if (i + 3 < parts.length) {
                    line += ',';
                }
                lines.push(line);
            }
            formattedLanguages = lines.join('\n');
        }

        languagesEl.textContent = formattedLanguages;
        const compactLength = formattedLanguages.replace(/\s+/g, ' ').length;
        languagesEl.classList.toggle('card-languages--small', parts.length > 4 || compactLength > 45);
    }

    // NEW: Load QR code image for the guide; fall back to default QR if missing.
    const qrEl = document.getElementById('cardQr');
    const qrBlock = qrEl?.closest('.card-qr-block');
    if (qrEl) {
        const syncDefaultQrClass = () => {
            if (!qrBlock) return;
            qrBlock.classList.toggle('card-qr-block--default', defaultQrPattern.test(qrEl.src));
        };
        qrEl.addEventListener('load', syncDefaultQrClass);
        qrEl.addEventListener('error', syncDefaultQrClass);
        qrEl.onerror = () => {
            if (!defaultQrPattern.test(qrEl.src)) {
                qrEl.src = '../img/default_qr.png';
            }
        };
        if (guide.qr_image_url) {
            setSrc('cardQr', guide.qr_image_url);
        } else if (guide.guide_id) {
            const qrId = String(guide.guide_id).replace(/\s+/g, '');
            setSrc('cardQr', `../img/qr_codes/qr_${qrId}.png`);
        } else {
            setSrc('cardQr', '../img/default_qr.png');
        }
        syncDefaultQrClass();
    } else {
        if (guide.qr_image_url) {
            setSrc('cardQr', guide.qr_image_url);
        } else if (guide.guide_id) {
            const qrId = String(guide.guide_id).replace(/\s+/g, '');
            setSrc('cardQr', `../img/qr_codes/qr_${qrId}.png`);
        } else {
            setSrc('cardQr', '../img/default_qr.png');
        }
    }

    // ---------- IMAGES ----------
    const cardPhotoEl = document.getElementById('cardPhoto');
    if (cardPhotoEl) {
        const syncDefaultPhotoClass = () => {
            cardPhotoEl.classList.toggle('card-photo--default', defaultPhotoPattern.test(cardPhotoEl.src));
        };
        cardPhotoEl.addEventListener('load', syncDefaultPhotoClass);
        cardPhotoEl.addEventListener('error', syncDefaultPhotoClass);
        setImageWithFallback('cardPhoto', normalizePath(guide.image_path), fallbackPhoto);
        syncDefaultPhotoClass();
    } else {
        setImageWithFallback('cardPhoto', normalizePath(guide.image_path), fallbackPhoto);
    }
}

// NEW: Print only the ID preview block.
function waitForPreviewImages(root, timeoutMs = 5000) {
    const images = Array.from(root.querySelectorAll('img'));
    const pending = images.filter((img) => !img.complete || img.naturalWidth === 0);
    if (pending.length === 0) {
        return Promise.resolve();
    }
    return new Promise((resolve) => {
        let remaining = pending.length;
        let settled = false;
        const finish = () => {
            if (settled) return;
            settled = true;
            resolve();
        };
        const onDone = () => {
            remaining -= 1;
            if (remaining <= 0) {
                finish();
            }
        };
        pending.forEach((img) => {
            img.addEventListener('load', onDone, { once: true });
            img.addEventListener('error', onDone, { once: true });
        });
        setTimeout(finish, timeoutMs);
    });
}



/**
 * Prepare DOM for stable printing - prevent CSS recalculation
 */
function prepareForPrint(element) {
    // Apply print-lock utility class
    element.classList.add('print-lock');
    
    // Force layout calculation before print
    element.offsetHeight; // Trigger reflow
    
    // Lock all dimensions
    const cards = element.querySelectorAll('.card-front, .card-back');
    cards.forEach(card => {
        const computed = window.getComputedStyle(card);
        card.style.width = computed.width;
        card.style.height = computed.height;
    });
    
    // Disable transforms that cause recalculation
    const textElements = element.querySelectorAll('.card-name, .card-guide-type, .card-province, .card-id');
    textElements.forEach(el => {
        el.style.transform = 'none';
    });
    
    // Force image rendering optimization
    const images = element.querySelectorAll('img');
    images.forEach(img => {
        img.style.imageRendering = 'crisp-edges';
    });
}

/**
 * Remove print preparation after printing
 */
function cleanupAfterPrint(element) {
    element.classList.remove('print-lock');
}

/**
 * Global print stabilization - prevents CSS recalculation during print dialog
 */
if (typeof window !== 'undefined') {
    window.addEventListener('beforeprint', function() {
        const preview = document.getElementById('idPreview');
        if (preview && !preview.classList.contains('hidden')) {
            prepareForPrint(preview);
        }
    });
    
    window.addEventListener('afterprint', function() {
        const preview = document.getElementById('idPreview');
        if (preview) {
            cleanupAfterPrint(preview);
        }
    });
}

/**
 * Print ID card using PDF export for maximum stability
 * 
 * This approach generates a PDF first, then opens it for printing.
 * Benefits:
 * - No browser CSS recalculation during print dialog
 * - Exact CR80 dimensions (85.6mm × 53.98mm) guaranteed
 * - Consistent output across all browsers
 * - Works perfectly with Zebra ZC300 duplex printers
 * - PDF viewers handle print scaling better than browsers
 * 
 * Replaces direct window.print() to avoid layout instability issues.
 */
async function printIdPreview() {
    try {
        // Generate PDF blob instead of using window.print()
        const pdfBlob = await generateIdCardPdfBlob();
        
        if (!pdfBlob) {
            throw new Error('Failed to generate PDF for printing');
        }
        
        // Create object URL for the PDF
        const pdfUrl = URL.createObjectURL(pdfBlob);
        
        // Open PDF in new window for printing
        const printWindow = window.open(pdfUrl, '_blank');
        
        if (!printWindow) {
            // Fallback: trigger download if popup blocked
            const link = document.createElement('a');
            link.href = pdfUrl;
            link.download = `ID-Card-Print-${Date.now()}.pdf`;
            link.click();
            URL.revokeObjectURL(pdfUrl);
            alert('Popup blocked. PDF downloaded - please open and print manually.');
            return;
        }
        
        // Auto-print PDF when loaded (most browsers support this)
        printWindow.addEventListener('load', function() {
            setTimeout(() => {
                printWindow.print();
            }, 250);
        });
        
        // Clean up object URL after some time
        setTimeout(() => {
            URL.revokeObjectURL(pdfUrl);
        }, 60000);
        
    } catch (error) {
        console.error('Print error:', error);
        alert('Print failed: ' + error.message);
    }
}

/**
 * Legacy HTML print function (kept for fallback)
 */
function printIdPreviewHTML() {
    const preview = document.getElementById('idPreview');
    if (!preview) return;
    const wasHidden = preview.classList.contains('hidden');
    if (wasHidden) {
        preview.classList.remove('hidden');
    }

    const clone = preview.cloneNode(true);
    clone.classList.remove('hidden');
    
    // Prepare clone for stable printing
    prepareForPrint(clone);
    const headerControls = clone.querySelector('.d-flex');
    if (headerControls) {
        headerControls.remove();
    }
    const instructions = [
        'Zebra ZC300 Print Standard:',
        '1) Printer: Zebra ZC300, duplex CR80 PVC, 30 mil (0.76 mm).',
        '2) Job preset: Direct-to-Card mode, 100% scale, portrait orientation, zero margins.',
        '3) Print order stays fixed: front side is page 1, the printer handles the back.',
        '4) Align cards inside the feeder so the ZC300 can flip without manual intervention.',
        '5) The auto-print starts after the guide update + QR refresh completes.',
        '6) Keep the printer queue open until both sides show \"Job complete\".'
    ].join('\\n');

    if (window.console && window.console.info) {
        window.console.info(instructions);
    } else if (window.console && window.console.log) {
        window.console.log(instructions);
    }

    const baseHref = window.location.href.replace(/\/[^/]*$/, '/');
    const printWindow = window.open('', '_blank', 'width=900,height=700');
    if (!printWindow) {
        alert('Popup blocked. Please allow popups for printing.');
        if (wasHidden) {
            preview.classList.add('hidden');
        }
        return;
    }

    const html = `<!doctype html>
<html>
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <base href="${baseHref}">
  <link rel="stylesheet" href="../assets/css/idcardpreview.css?v=20260625">
  <style>
    * {
      box-sizing: border-box;
    }
    body {
      margin: 0;
      padding: 0;
      background: #f1f5f9;
      color: #0f172a;
    }
    .id-preview {
      margin-top: 0;
      background: transparent;
    }
    .id-card-wrapper {
      padding: 1rem;
      gap: 1rem;
      flex-direction: column;
      display: flex;
      align-items: center;
    }
    .card-front,
    .card-back {
      width: 320px;
      height: 490px;
      box-shadow: 0 12px 24px rgba(15, 23, 42, 0.25);
      border-radius: 16px;
      overflow: hidden;
      /* Hint browser to optimize for printing */
      will-change: transform;
      contain: layout;
    }
    .print-instructions,
    .pdf-settings {
      max-width: 360px;
      margin: 0 auto 1rem;
      background: #fff;
      border-radius: 12px;
      padding: 0.75rem 1rem;
      box-shadow: 0 8px 18px rgba(15, 23, 42, 0.12);
    }
   

    @media print {
  /* Lock page dimensions - NO RECALCULATION */
  @page {
    size: 53.98mm 85.6mm !important; /* CR80 PORTRAIT */
    margin: 0 !important;
  }

  * {
    -webkit-print-color-adjust: exact !important;
    print-color-adjust: exact !important;
    color-adjust: exact !important;
  }

  html, body {
    width: 53.98mm !important;
    height: 85.6mm !important;
    min-width: 53.98mm !important;
    max-width: 53.98mm !important;
    min-height: 85.6mm !important;
    max-height: 85.6mm !important;
    margin: 0 !important;
    padding: 0 !important;
    background: #ffffff !important;
    overflow: hidden !important;
  }

  .id-card-wrapper {
    display: block !important;
    gap: 0 !important;
    margin: 0 !important;
    padding: 0 !important;
    width: 53.98mm !important;
  }

  .card-front,
  .card-back {
    width: 53.98mm !important;
    height: 85.6mm !important;
    min-width: 53.98mm !important;
    max-width: 53.98mm !important;
    min-height: 85.6mm !important;
    max-height: 85.6mm !important;
    margin: 0 !important;
    padding: 0 !important;
    page-break-inside: avoid !important;
    break-inside: avoid !important;
    box-shadow: none !important;
    border-radius: 0 !important;
    position: relative !important;
  }

  /* FRONT = page 1 */
  .card-front {
    page-break-after: always !important;
    break-after: page !important;
  }

  /* BACK = page 2 */
  .card-back {
    page-break-after: auto !important;
    break-after: auto !important;
  }

  /* ❌ NO ROTATION - NO TRANSFORMS */
  .card-portrait {
    transform: none !important;
    width: 53.98mm !important;
    height: 85.6mm !important;
    min-width: 53.98mm !important;
    max-width: 53.98mm !important;
    min-height: 85.6mm !important;
    max-height: 85.6mm !important;
    position: relative !important;
  }

  /* Lock all text elements */
  .card-name,
  .card-guide-type,
  .card-province,
  .card-id,
  .card-date-value,
  .card-date-label,
  .card-back-label,
  .card-back-value,
  .card-back-colon {
    transform: none !important;
  }

  /* Lock photo position */
  .card-photo {
    transform: translateX(-50%) !important;
  }
}

  </style>
</head>
<body>
  ${clone.outerHTML}
</body>
</html>`;

    printWindow.document.open();
    printWindow.document.write(html);
    printWindow.document.close();

    const onReady = () => {
        waitForPreviewImages(printWindow.document).then(() => {
            // Additional stabilization before print
            const printPreview = printWindow.document.getElementById('idPreview');
            if (printPreview) {
                prepareForPrint(printPreview);
            }
            
            // Force one final layout calculation
            printWindow.document.body.offsetHeight;
            
            // Small delay to ensure browser CSS is stable
            setTimeout(() => {
                printWindow.focus();
                setTimeout(() => {
                    printWindow.close();
                }, 500);
            }, 100);
        });
    };

    if (printWindow.document.readyState === 'complete') {
        onReady();
    } else {
        printWindow.addEventListener('load', onReady, { once: true });
    }

    if (wasHidden) {
        preview.classList.add('hidden');
    }
}

const PDF_CARD_WIDTH_MM = 53.98;
const PDF_CARD_HEIGHT_MM = 85.6;

function captureCardSideForPdf(element) {
    if (!element || !window.html2canvas) {
        return Promise.resolve(null);
    }
    return window.html2canvas(element, {
        backgroundColor: null,
        scale: Math.min(window.devicePixelRatio || 1, 2),
        useCORS: true,
        allowTaint: true
    });
}

/**
 * Generate ID card PDF as Blob (for printing or downloading)
 */
async function generateIdCardPdfBlob() {
    const preview = document.getElementById('idPreview');
    if (!preview) {
        throw new Error('ID preview is not available for PDF export.');
    }

    const frontSide = preview.querySelector('.card-front');
    const backSide = preview.querySelector('.card-back');
    if (!frontSide || !backSide) {
        throw new Error('Card front and back sides are required.');
    }

    const wasHidden = preview.classList.contains('hidden');
    preview.classList.remove('hidden');

    await waitForPreviewImages(preview, 8000);
    const [frontCanvas, backCanvas] = await Promise.all([
        captureCardSideForPdf(frontSide),
        captureCardSideForPdf(backSide)
    ]);

    if (wasHidden) {
        preview.classList.add('hidden');
    }

    if (!frontCanvas || !backCanvas) {
        throw new Error('Unable to render the card sides for PDF export.');
    }

    const { jsPDF } = window.jspdf || {};
    if (!jsPDF) {
        throw new Error('jsPDF library is not loaded.');
    }

    const pdf = new jsPDF({
        orientation: 'portrait',
        unit: 'mm',
        format: [PDF_CARD_WIDTH_MM, PDF_CARD_HEIGHT_MM],
        compress: true
    });

    const addCanvasToPdf = (canvas, addPage) => {
        if (addPage) {
            pdf.addPage();
        }
        pdf.addImage(
            canvas.toDataURL('image/png'),
            'PNG',
            0,
            0,
            PDF_CARD_WIDTH_MM,
            PDF_CARD_HEIGHT_MM,
            undefined,
            'FAST'
        );
    };

    addCanvasToPdf(frontCanvas, false);
    addCanvasToPdf(backCanvas, true);

    return pdf.output('blob');
}

/**
 * Download ID card as PDF file
 */
async function downloadIdCardPdf() {
    try {
        const pdfBlob = await generateIdCardPdfBlob();
        
        if (!pdfBlob) {
            throw new Error('Failed to generate PDF');
        }
        
        // Generate filename
        const titleEl = document.getElementById('titleGuideId');
        const guideId = (titleEl?.innerText || 'guide-card').trim();
        const safeGuideId = guideId.replace(/[^A-Za-z0-9-_]/g, '') || 'guide-card';
        const timestamp = new Date().toISOString().replace(/[:.]/g, '-');
        const filename = `SLTDA-${safeGuideId}-${timestamp}.pdf`;
        
        // Trigger download
        const link = document.createElement('a');
        link.href = URL.createObjectURL(pdfBlob);
        link.download = filename;
        link.click();
        
        // Clean up
        setTimeout(() => {
            URL.revokeObjectURL(link.href);
        }, 100);
        
    } catch (error) {
        console.error('PDF download error:', error);
        alert('Failed to download PDF: ' + error.message);
    }
}
