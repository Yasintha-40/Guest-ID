<?php require_once '../config/db.php'; ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>SLTDA Guide Management System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/idcardpreview.css?v=20260625">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css">
</head>
<body>

<nav class="navbar navbar-gov navbar-dark shadow sticky-top">
    <div class="container-fluid px-4 d-flex justify-content-between align-items-center">
        <a class="navbar-brand d-flex align-items-center" href="index.php">
            <img src="../img/company_logo.png" alt="Company Logo" class="me-3" style="height: 70px; object-fit: contain;">
            
            <div class="d-flex flex-column justify-content-center">
                <span class="d-block fw-bold fs-4 text-uppercase" style="letter-spacing: 0.5px; line-height: 1.1;">
                    TOUR GUIDE ID MANAGEMENT SYSTEM
                </span>
                <span class="text-info opacity-75" style="font-size: 0.9rem;">Official Administrative Portal</span>
            </div>
        </a>
        <div class="d-flex align-items-center gap-2">
            <a href="guides.php" class="btn btn-outline-light btn-sm">All Guides / Add Guide</a>
            <a href="excel_settings.php" class="btn btn-outline-light btn-sm">Excel Settings</a>
            <a href="storage_settings.php" class="btn btn-outline-light btn-sm">Storage Settings</a>
            <!-- Quick navigation: open bulk print mode screen from header actions. -->
            <a href="Bulkbrintmode.php" class="bulk-print-header-btn btn-hover-animate">
                <i class="fas fa-layer-group me-2"></i> BULK PRINT MODE
            </a>
            <button class="btn btn-outline-light btn-sm px-4 fw-bold" data-bs-toggle="modal" data-bs-target="#importModal">
                <i class="fas fa-file-import me-2"></i> BATCH IMPORT (CSV / EXCEL)
            </button>
        </div>
    </div>
</nav>

<div class="container-fluid py-4 px-4">
    <div id="dashboardWrapper" class="dashboard-container">
        
        <div id="searchSection" class="search-sidebar shadow-sm">
            <div class="search-header-content mb-4 text-center">
                <h2 class="fw-bold text-dark mb-1">Record Search</h2>
                <p class="text-muted small">Access and manage official guide profiles.</p>
            </div>
            <form id="searchForm" class="row g-3">
                <div class="col-12">
                    <label class="data-label mb-1">Guide Category</label>
                    <select id="guideType" class="form-select" required>
                        <option value="National">National Guide</option>
                        <option value="Chauffeur">Chauffeur Guide</option>
                        <option value="Area">Area Guide</option>
                        <option value="Site">Site Guide</option>
                    </select>
                </div>
                <div class="col-12">
                    <label class="data-label mb-1">Guide Identification ID</label>
                    <div class="input-group shadow-sm">
                        <input type="text" id="guideIdInput" class="form-control" placeholder="e.g. N-1534" required>
                        <button class="btn btn-primary px-4 fw-bold btn-hover-animate" type="submit" style="background-color: #1e3a8a;">FIND</button>
                    </div>
                </div>
            </form>
        </div>

        <div id="recordView" class="record-display-area">
            <div class="record-card shadow">
                <div class="record-header-strip d-flex justify-content-between align-items-center">
                    <h3 class="mb-0 fw-bold" id="titleGuideId"></h3>
                    <button class="btn btn-outline-light btn-sm px-4 rounded-pill" onclick="goBack()">
                        <i class="fas fa-times me-2"></i> CLOSE
                    </button>
                </div>

                <div class="row g-0">
                    <div class="col-md-3 profile-sidebar text-center">
                       <div class="image-wrapper mb-4 shadow-sm" onclick="triggerPhotoUpdate()" style="cursor: pointer;">
                          <img id="displayImage" src="../img/default_photo.png" class="guide-portrait">
                          <!-- NewUpdate: use the shared default photo asset so the preview never 404s. -->
                        </div>
                        <div class="d-flex flex-column w-100 overflow-hidden"> 
                          <h4 id="displayNameNick" class="fw-bold text-dark mb-1"></h4>
                        </div>
                        <div id="statusBadgeDisplay"></div>
                        <hr class="my-4 w-100">
                        <a id="displayQrLink" href="#" target="_blank" class="btn btn-sm btn-outline-dark w-100 btn-hover-animate">
                            <i class="fas fa-qrcode me-2"></i> ONLINE PROFILE
                        </a>
                    </div>

                    <div class="col-md-9 bg-white">
                        <div class="info-grid">
                            <div class="data-group" style="grid-column: span 2;">
                                <div class="data-label">Full Name</div>
                                <div id="displayName" class="data-value"></div>
                            </div>
                            <div class="data-group">
                                <div class="data-label">NIC Number</div>
                                <div id="displayNic" class="data-value"></div>
                            </div>
                            <div class="data-group">
                                <div class="data-label">Category</div>
                                <div id="displayCategory" class="data-value"></div>
                            </div>
                            <div id="siteDataGroup" class="data-group hidden">
                                <div class="data-label">Assigned Site</div>
                                <div id="displaySite" class="data-value text-site-bold fw-bold"></div>
                            </div>
                            <div class="data-group">
                                <div class="data-label">Province</div>
                                <div id="displayProvince" class="data-value"></div>
                            </div>
                            <div class="data-group">
                                <div class="data-label">Languages</div>
                                <div id="displayLanguages" class="data-value"></div>
                            </div>
                            <div class="data-group" style="grid-column: span 3;">
                                <div class="data-label">Registered Address</div>
                                <div id="displayAddress" class="data-value small"></div>
                            </div>
                        </div>

                        <div class="px-4 pb-3 text-end">
                            <button type="button" class="btn btn-outline-primary" id="editDetailsBtn" data-bs-toggle="modal" data-bs-target="#detailsModal"><i class="fas fa-pen me-2"></i>Edit details</button>
                        </div>

                        <div class="admin-section">
                            <form id="updateForm" class="row g-4">
                                <input type="hidden" id="hiddenId">
                                <input type="hidden" id="currentGuideId">

                                <div class="col-md-6">
                                    <label class="data-label mb-2">Registration Date</label>
                                    <input type="date" id="editRegDate" class="form-control border-0 shadow-sm">
                                </div>
                                <div class="col-md-6">
                                    <label class="data-label mb-2">Expiry Date</label>
                                    <input type="date" id="editExpDate" class="form-control border-0 shadow-sm">
                                </div>
                                <div class="col-12 text-end">
                                    <button type="submit" id="genIdBtn" class="btn btn-primary px-5 fw-bold shadow rounded-pill btn-hover-animate" style="background-color: #1e3a8a;">
                                        <i class="fas fa-print me-2"></i> GENERATE ID CARD
                                    </button>
                                </div>
                            </form>
                        </div>

                        <?php include 'idcardpreview.php'; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="detailsModal" tabindex="-1" aria-labelledby="detailsModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form id="detailsForm" class="modal-content">
            <div class="modal-header"><h2 class="modal-title fs-5" id="detailsModalTitle">Edit guide details</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body"><div id="detailsError" class="alert alert-danger d-none" role="alert"></div><div class="row g-3">
                <div class="col-md-6"><label class="form-label" for="detailsName">Full name</label><input class="form-control" id="detailsName" name="name_initials" maxlength="255" required></div>
                <div class="col-md-6"><label class="form-label" for="detailsNick">Nickname</label><input class="form-control" id="detailsNick" name="name_nick" maxlength="100"></div>
                <div class="col-md-6"><label class="form-label" for="detailsNic">NIC number</label><input class="form-control" id="detailsNic" name="nic" maxlength="20"></div>
                <div class="col-md-6"><label class="form-label" for="detailsLanguages">Languages</label><input class="form-control" id="detailsLanguages" name="languages"></div>
                <div class="col-md-6"><label class="form-label" for="detailsAddress1">Address line 1</label><input class="form-control" id="detailsAddress1" name="address1"></div>
                <div class="col-md-6"><label class="form-label" for="detailsAddress2">Address line 2</label><input class="form-control" id="detailsAddress2" name="address2"></div>
                <div class="col-12" id="detailsSiteField" hidden><label class="form-label" for="detailsSite">Assigned site</label><input class="form-control" id="detailsSite" name="site" maxlength="255"></div>
            </div></div>
            <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Save details</button></div>
        </form>
    </div>
</div>

<div class="modal fade" id="photoModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-sm modal-dialog-centered">
        <form id="photoForm" class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header text-white border-0 py-3" style="background-color: var(--navy);">
                <h6 class="modal-title fw-bold">
                    <i class="fas fa-camera-retro me-2 text-info"></i>UPDATE PHOTO
                </h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4 text-center">
                <input type="file" id="photoInput" class="form-control mb-3 shadow-sm border-2" accept="image/*" required>
                
                <div id="photoPreviewContainer" class="mb-3 hidden">
                    <div class="p-1 bg-light rounded-3 shadow-sm border">
                        <img id="imgPreview" src="" class="img-fluid rounded-3" style="max-height: 180px; width: 100%; object-fit: cover;">
                    </div>
                </div>

                <button type="submit" id="uploadPhotoBtn" class="btn btn-primary w-100 fw-bold rounded-pill py-2 btn-hover-animate shadow" style="background-color: var(--navy); border: none;">
                    <i class="fas fa-cloud-upload-alt me-2"></i> UPDATE NOW
                </button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="importModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form class="modal-content" action="../auth/batch_import.php" method="POST" enctype="multipart/form-data">
            <div class="modal-header bg-navy text-white" style="background-color: #1e3a8a;">
                <h5 class="modal-title">Batch Record Import</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <p class="text-muted small mb-4">Select the category and upload a CSV or Excel (.xls or .xlsx) file. Area and Site guides also require a province. Existing records are skipped.</p>
                <label class="fw-bold mb-2" for="importCategory">Guide category</label>
                <select name="category" id="importCategory" class="form-select mb-3" required><option value="">Select category</option><option>National</option><option>Chauffeur</option><option>Area</option><option>Site</option></select>
                <div id="importProvinceField" hidden>
                    <label class="fw-bold mb-2" for="importProvince">Province</label>
                    <select name="province" id="importProvince" class="form-select mb-3" disabled><option value="">Select province</option><?php foreach ($pdo->query('SELECT id, province_name FROM provinces ORDER BY province_name') as $p): ?><option value="<?= (int)$p['id'] ?>"><?= htmlspecialchars($p['province_name']) ?></option><?php endforeach; ?></select>
                </div>
                <div class="mb-3">
                    <label class="fw-bold mb-2">Select CSV or Excel File</label>
                    <input type="file" name="import_file" id="importFile" class="form-control" accept=".csv,.xls,.xlsx" required>
                    <div id="importFileError" class="text-danger small mt-2" role="alert"></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary px-4" style="background-color: #1e3a8a;">Start Import</button>
            </div>
        </form>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/xlsx@0.18.5/dist/xlsx.full.min.js"></script>
<script>
    const importCategory = document.getElementById('importCategory');
    const importProvince = document.getElementById('importProvince');
    const importProvinceField = document.getElementById('importProvinceField');
    importCategory.addEventListener('change', function () {
        const needsProvince = ['Area', 'Site'].includes(this.value);
        importProvinceField.hidden = !needsProvince;
        importProvince.disabled = !needsProvince;
        importProvince.required = needsProvince;
        if (!needsProvince) importProvince.value = '';
    });
    const importFile = document.getElementById('importFile');
    const importForm = importFile.form;
    importForm.addEventListener('submit', async function (event) {
        const file = importFile.files[0];
        if (!file || !/\.xls$/i.test(file.name)) return;
        event.preventDefault();
        const error = document.getElementById('importFileError');
        error.textContent = '';
        if (file.size > 10 * 1024 * 1024) {
            error.textContent = 'Upload a file no larger than 10 MB.';
            return;
        }
        if (typeof XLSX === 'undefined') {
            error.textContent = 'Could not load the Excel converter. Check your internet connection and reload the page.';
            return;
        }
        const button = importForm.querySelector('[type="submit"]');
        button.disabled = true;
        try {
            const workbook = XLSX.read(await file.arrayBuffer(), { type: 'array' });
            const data = XLSX.write(workbook, { bookType: 'xlsx', type: 'array' });
            const converted = new File([data], file.name.replace(/\.xls$/i, '.xlsx'), { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' });
            if (converted.size > 10 * 1024 * 1024) throw new Error('The converted file is larger than 10 MB.');
            const transfer = new DataTransfer();
            transfer.items.add(converted);
            importFile.files = transfer.files;
            importForm.requestSubmit();
        } catch (e) {
            error.textContent = e.message || 'Could not read this Excel file.';
            button.disabled = false;
        }
    });
</script>
<div class="modal fade" id="genSuccessModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-sm modal-dialog-centered" style="max-width: 400px;">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-body text-center p-4">
                <div class="mb-3">
                    <i class="fas fa-check-circle fa-4x text-success animate__animated animate__bounceIn"></i>
                </div>
                <h5 class="fw-bold text-dark mb-1">ID Generated Successfully</h5>
                <p class="text-muted small mb-4">The record for <span id="successGuideId" class="fw-bold"></span> has been updated and the ID card is ready for printing.</p>
                <button type="button" class="btn btn-primary btn-sm px-4 fw-bold rounded-pill" data-bs-dismiss="modal" style="background-color: #1e3a8a;">
                    DONE
                </button>
            </div>
        </div>
    </div>
</div>

<?php if (isset($_GET['import_success'])): ?>
<div class="modal fade" id="successModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-sm modal-dialog-centered" style="max-width: 400px;">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-body text-center p-4">
                <div class="mb-3">
                    <i class="fas fa-check-circle fa-4x text-success animate__animated animate__bounceIn"></i>
                </div>
                <h5 class="fw-bold text-dark mb-1">Import Successful</h5>
                
                <div class="my-3 p-2 bg-light rounded shadow-sm">
                    <p class="text-muted small mb-1">
                        <i class="fas fa-sync me-1 text-primary"></i> 
                        Total Synchronized: <strong><?php echo (int)$_GET['import_success']; ?></strong>
                    </p>
                    <?php if (isset($_GET['new_added'])): ?>
                    <p class="text-success small mb-0 fw-bold">
                        <i class="fas fa-plus-circle me-1"></i> 
                        New Records Added: <?php echo (int)$_GET['new_added']; ?>
                    </p>
                    <?php endif; ?>
                </div>

                <button type="button" class="btn btn-primary btn-sm px-4 fw-bold rounded-pill" data-bs-dismiss="modal" style="background-color: #1e3a8a;">
                    CONTINUE
                </button>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<!-- NewUpdate: Load html2canvas + jsPDF so the preview can export directly to PDF. -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"
        crossorigin="anonymous"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"
        crossorigin="anonymous"></script>
<!-- Updated: Print now uses PDF export for stable output (no browser CSS recalculation) -->
<script src="../assets/js/idcardpreview.js?v=20261203b"></script>
<script>
// Track current guide data for preview rendering
let currentGuide = null;
let openDetailsAfterSearch = false;

document.getElementById('detailsModal').addEventListener('show.bs.modal', () => {
    if (!currentGuide) return;
    const fields = {detailsName: 'name_initials', detailsNick: 'name_nick', detailsNic: 'nic', detailsLanguages: 'languages', detailsAddress1: 'address1', detailsAddress2: 'address2', detailsSite: 'site'};
    Object.entries(fields).forEach(([id, key]) => { document.getElementById(id).value = currentGuide[key] || ''; });
    document.getElementById('detailsSiteField').hidden = currentGuide.type_name !== 'Site';
    document.getElementById('detailsError').classList.add('d-none');
});

document.getElementById('detailsForm').addEventListener('submit', async function (event) {
    event.preventDefault();
    if (!currentGuide) return;
    const guideId = currentGuide.id;
    const button = this.querySelector('[type="submit"]');
    const error = document.getElementById('detailsError');
    const data = new FormData(this);
    data.append('id', guideId);
    button.disabled = true;
    error.classList.add('d-none');
    try {
        const response = await fetch('update_guide_details.php', {method: 'POST', body: data});
        const result = await response.json();
        if (!response.ok || !result.success) throw new Error(result.message || 'Could not save details.');
        if (!currentGuide || String(currentGuide.id) !== String(guideId)) return;
        Object.assign(currentGuide, result.details);
        document.getElementById('displayName').textContent = currentGuide.name_initials;
        document.getElementById('displayNameNick').textContent = currentGuide.name_nick;
        document.getElementById('displayNic').textContent = currentGuide.nic;
        document.getElementById('displayLanguages').textContent = currentGuide.languages || 'English';
        document.getElementById('displayAddress').textContent = [currentGuide.address1, currentGuide.address2].filter(Boolean).join(', ');
        document.getElementById('displaySite').textContent = currentGuide.site || 'N/A';
        if (typeof renderIdCardPreview === 'function') renderIdCardPreview(currentGuide);
        bootstrap.Modal.getInstance(document.getElementById('detailsModal')).hide();
    } catch (err) {
        error.textContent = err.message || 'Could not save details.';
        error.classList.remove('d-none');
    } finally { button.disabled = false; }
});

// Normalize image paths to resolve correctly
function normalizeImagePath(path) {
    if (!path) return '../assets/img/default.jpg';
    const cleaned = String(path).trim().replace(/\\/g, '/');
    if (cleaned.startsWith('guide_file.php?')) return cleaned;
    if (cleaned.startsWith('http://') || cleaned.startsWith('https://') || cleaned.startsWith('data:')) {
        return cleaned;
    }
    if (cleaned.startsWith('/') || cleaned.startsWith('../')) {
        return cleaned;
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

// Normalize QR paths for the QR link
function normalizeQrPath(path) {
    if (!path) return '#';
    const cleaned = String(path).trim().replace(/\\/g, '/');
    if (cleaned.startsWith('http://') || cleaned.startsWith('https://') || cleaned.startsWith('data:')) {
        return cleaned;
    }
    if (cleaned.startsWith('/') || cleaned.startsWith('../')) {
        return cleaned;
    }
    return `../${cleaned}`;
}

// Toggle ID preview visibility
function toggleIdPreview(forceShow) {
    const preview = document.getElementById('idPreview');
    if (!preview) return;
    if (typeof forceShow === 'boolean') {
        preview.classList.toggle('hidden', !forceShow);
        return;
    }
    preview.classList.toggle('hidden');
}

// Generate QR code for guide
function generateQrForGuide(guideId) {
    const cleaned = String(guideId || '').trim();
    if (!cleaned) {
        return Promise.reject(new Error('Guide ID missing for QR generation.'));
    }
    return fetch('qr-generator.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: 'guide_id=' + encodeURIComponent(cleaned)
    })
    .then(res => res.json())
    .then(data => {
        if (data.status !== 'success') {
            throw new Error(data.message || 'QR generation failed.');
        }
        if (data.storage_warning) alert(data.storage_warning);
        return data;
    });
}

// Update part: sync generated QR output to the preview card and online profile link.
function applyGeneratedQrToUi(qrData, expectedGuideId = '') {
    const activeGuideId = String(document.getElementById('currentGuideId')?.value || '').trim();
    if (expectedGuideId && activeGuideId && activeGuideId !== expectedGuideId) {
        // Update part: prevent stale async QR responses from overwriting a newer search result.
        return;
    }

    const qrPath = qrData && qrData.qr_path ? String(qrData.qr_path) : '';
    const qrImg = document.getElementById('cardQr');
    if (qrImg && qrPath) {
        if (qrPath.startsWith('http://') || qrPath.startsWith('https://')) {
            qrImg.src = qrPath;
        } else {
            qrImg.src = `../${qrPath}${qrPath.includes('?') ? '&' : '?'}t=${Date.now()}`;
        }
    }

    const qrLink = document.getElementById('displayQrLink');
    const profileUrl = qrData && qrData.qr_profile_url ? String(qrData.qr_profile_url) : '';
    if (qrLink) {
        qrLink.href = profileUrl || (qrPath ? normalizeQrPath(qrPath) : '#');
    }

    if (currentGuide && profileUrl) {
        // Update part: keep current guide data in sync for preview refresh / printing.
        currentGuide.qr_code_path = profileUrl;
    }
    if (currentGuide && qrPath) {
        currentGuide.qr_image_url = /^https?:\/\//i.test(qrPath) ? qrPath : '../' + qrPath;
    }
}

// Search Controller
document.getElementById('searchForm').addEventListener('submit', function(e) {
    e.preventDefault();
    const shouldOpenDetails = openDetailsAfterSearch;
    openDetailsAfterSearch = false;
    const id = document.getElementById('guideIdInput').value;
    const type = document.getElementById('guideType').value;

    fetch(`get_guide.php?id=${encodeURIComponent(id)}&type=${type}`)
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                const g = data.guide;
                currentGuide = { ...g };

                // --- NEW HEADER COLOR LOGIC ---
                const headerStrip = document.querySelector('.record-header-strip');
                headerStrip.classList.remove('bg-national', 'bg-chauffeur', 'bg-area', 'bg-site');
                headerStrip.classList.add('bg-' + g.type_name.toLowerCase());
                // ------------------------------

                document.getElementById('dashboardWrapper').classList.add('transition-active');
                // toggleIdPreview(false); // Hide preview initially
                
                document.getElementById('titleGuideId').innerText = g.guide_id;
                document.getElementById('hiddenId').value = g.id;
                // NEW: Keep current guide ID in hidden input for QR-related scripts.
                const currentGuideIdInput = document.getElementById('currentGuideId');
                if (currentGuideIdInput) {
                    currentGuideIdInput.value = g.guide_id || '';
                }
                document.getElementById('displayName').innerText = g.name_initials;
                document.getElementById('displayNameNick').innerText = g.name_nick;
                document.getElementById('displayNic').innerText = g.nic;
                document.getElementById('displayCategory').innerText = g.type_name;
                document.getElementById('displayLanguages').innerText = g.languages || 'English';
                document.getElementById('displayAddress').innerText = `${g.address1}, ${g.address2}`;
                document.getElementById('displayProvince').innerText = g.province_name || 'N/A';
                
                const siteWrapper = document.getElementById('siteDataGroup');
                if (g.type_name === 'Site') {
                    siteWrapper.classList.remove('hidden');
                    document.getElementById('displaySite').innerText = g.site || 'N/A';
                } else {
                    siteWrapper.classList.add('hidden');
                }

                const status = g.status || 'Pending';
                const statusClass = status === 'Printed' ? 'status-printed' : 'status-pending';
                document.getElementById('statusBadgeDisplay').innerHTML = `<span class="badge-status ${statusClass}">${status}</span>`;

                document.getElementById('editRegDate').value = g.reg_date;
                document.getElementById('editExpDate').value = g.expiry_date;
                
                document.getElementById('displayImage').src = g.image_path ? normalizeImagePath(g.image_path) : '../img/default_photo.png';
                if (g.qr_code_path) document.getElementById('displayQrLink').href = normalizeQrPath(g.qr_code_path);

                if (shouldOpenDetails) {
                    bootstrap.Modal.getOrCreateInstance(document.getElementById('detailsModal')).show();
                }

                // NEW: Render and show preview immediately after Find.
                if (typeof renderIdCardPreview === 'function') {
                    renderIdCardPreview(currentGuide);
                }
                toggleIdPreview(true);

                // Update part: generate QR immediately after FIND so preview uses the latest code.
                const searchedGuideId = String(g.guide_id || '').trim();
                if (searchedGuideId) {
                    generateQrForGuide(searchedGuideId)
                        .then((qrData) => {
                            applyGeneratedQrToUi(qrData, searchedGuideId);
                        })
                        .catch((err) => {
                            console.warn('QR generation on FIND warning:', err);
                        });
                }
            } else {
                alert('âš ï¸ Record not found.');
            }
        });
});

function goBack() {
    document.getElementById('dashboardWrapper').classList.remove('transition-active');
    toggleIdPreview(false);
}

// Validation Logic & Update Controller
document.getElementById('updateForm').addEventListener('submit', function(e) {
    e.preventDefault();
    const regDate = document.getElementById('editRegDate').value;
    const expDate = document.getElementById('editExpDate').value;

    // Date Validation
    if (regDate && expDate && expDate < regDate) {
        alert("âš ï¸ DATE ERROR: Expiry Date cannot be earlier than Registration Date.");
        return;
    }

    const btn = document.getElementById('genIdBtn');
    const originalContent = btn.innerHTML;
    
    btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i> PROCESSING...';
    btn.disabled = true;

    const formData = new FormData();
    formData.append('id', document.getElementById('hiddenId').value);
    formData.append('reg_date', regDate);
    formData.append('exp_date', expDate);
    formData.append('guide_id', document.getElementById('titleGuideId').innerText);
    formData.append('category', document.getElementById('displayCategory').innerText);

    const selectedPhoto = document.getElementById('photoInput')?.files?.[0];
    if (selectedPhoto) {
        formData.append('image', selectedPhoto);
    }

    fetch('update_guide.php', { method: 'POST', body: formData })
    .then(r => r.json())
    .then(data => {
        btn.disabled = false;
        btn.innerHTML = originalContent;
        
        if(data.success) {
            const currentId = document.getElementById('titleGuideId').innerText;
            document.getElementById('successGuideId').innerText = currentId;
            
            var genModal = new bootstrap.Modal(document.getElementById('genSuccessModal'));
            genModal.show();
            
            document.getElementById('statusBadgeDisplay').innerHTML = `<span class="badge-status status-printed">Printed</span>`;

            // Update current guide data and render preview
            if (currentGuide) {
                currentGuide.reg_date = regDate;
                currentGuide.expiry_date = expDate;
                if (data.new_path) {
                    currentGuide.image_path = data.new_path;
                    document.getElementById('displayImage').src = data.new_path + (data.new_path.includes('?') ? '&' : '?') + 'v=' + new Date().getTime();
                }
            }

            if (currentGuide && typeof renderIdCardPreview === 'function') {
                renderIdCardPreview(currentGuide);
                toggleIdPreview(true);

                // Generate and update QR code
                generateQrForGuide(currentGuide.guide_id)
                    .then((qrData) => {
                        // Update part: reuse shared QR UI sync logic after update/save.
                        applyGeneratedQrToUi(qrData, String(currentGuide.guide_id || '').trim());

                        // NEW: Print after QR refresh attempt.
                        if (typeof printIdPreview === 'function') {
                            printIdPreview();
                        }
                    })
                    .catch((err) => {
                        console.warn('QR generation warning:', err);
                        // NEW: Print even if QR generation fails.
                        if (typeof printIdPreview === 'function') {
                            printIdPreview();
                        }
                    });
            }
        } else {
            alert('âŒ Error: ' + data.message);
        }
    })
    .catch(err => {
        btn.disabled = false;
        btn.innerHTML = originalContent;
        console.error('Fetch error:', err);
    });
});

<?php if (isset($_GET['import_success'])): ?>
    var successModal = new bootstrap.Modal(document.getElementById('successModal'));
    successModal.show();
    window.history.replaceState({}, document.title, window.location.pathname);
<?php endif; ?>

// Photo Modal Logic
function triggerPhotoUpdate() {
    const modalElement = document.getElementById('photoModal');
    if (modalElement) {
        const pModal = new bootstrap.Modal(modalElement);
        pModal.show();
    }
}

// 2. Fixed ID from 'photoInput' to 'newPhotoInput'
document.getElementById('photoInput').onchange = function (evt) {
    const [file] = this.files;
    if (file) {
        document.getElementById('photoPreviewContainer').classList.remove('hidden');
        document.getElementById('imgPreview').src = URL.createObjectURL(file);
    }
};

// 3. photoForm submission with proper FormData keys and error handling
document.getElementById('photoForm').addEventListener('submit', function(e) {
    e.preventDefault();
    
    const btn = document.getElementById('uploadPhotoBtn');
    const original = btn.innerHTML;
    
    btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i> UPLOADING...';
    btn.disabled = true;

    const formData = new FormData();
    formData.append('id', document.getElementById('hiddenId').value);
    formData.append('guide_id', document.getElementById('titleGuideId').innerText);
    formData.append('category', document.getElementById('displayCategory').innerText);
    formData.append('image', document.getElementById('photoInput').files[0]);

    fetch('update_photo.php', { method: 'POST', body: formData })
    .then(r => r.json())
    .then(data => {
        btn.disabled = false;
        btn.innerHTML = original;

        if(data.success) {
            const newImagePath = data.new_path + (data.new_path.includes('?') ? '&' : '?') + 'v=' + new Date().getTime();

            // Update the main record image with a cache-buster
            document.getElementById('displayImage').src = newImagePath;

            if (currentGuide) {
                currentGuide.image_path = data.new_path;
            }

            if (currentGuide && typeof renderIdCardPreview === 'function') {
                renderIdCardPreview(currentGuide);
                toggleIdPreview(true);
            }
            
            const modalInstance = bootstrap.Modal.getInstance(document.getElementById('photoModal'));
            if (modalInstance) modalInstance.hide();
            
            alert('âœ… Profile photo updated successfully.');
        } else {
            alert('âŒ Upload Failed: ' + data.message);
        }
    })
    .catch(err => {
        btn.disabled = false;
        btn.innerHTML = original;
        alert('âŒ System Error: Check update_photo.php');
    });
});
// Function to update the nickname and adjust font size dynamically
function updateNicknameDisplay(name) {
    const nameElem = document.getElementById('displayNameNick');
    nameElem.textContent = name;

    // Define font sizes (in rem or px) based on character count
    let fontSize;

    if (name.length > 20) {
        fontSize = "0.9rem";  // Very long names (e.g., full initials + surname)
    } else if (name.length > 15) {
        fontSize = "1.1rem";  // Medium-long names
    } else if (name.length > 10) {
        fontSize = "1.3rem";  // Standard names
    } else {
        fontSize = "1.5rem";  // Short nicknames
    }

    nameElem.style.fontSize = fontSize;
}

//pdf download logic
const pdfButton = document.getElementById('btnDownloadPdf');
if (pdfButton) {
    pdfButton.addEventListener('click', async function(event) {
        event.preventDefault();
        if (typeof downloadIdCardPdf !== 'function') {
            alert('PDF export is not available right now.');
            return;
        }

        if (pdfButton.disabled) {
            return;
        }

        const originalInner = pdfButton.innerHTML;
        pdfButton.disabled = true;
        pdfButton.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i> PREPARING PDF...';

        try {
            await downloadIdCardPdf();
        } catch (error) {
            console.error('PDF download failed:', error);
            alert('Unable to build the download-ready PDF. Please try again.');
        } finally {
            pdfButton.disabled = false;
            pdfButton.innerHTML = originalInner;
        }
    });
}


const directoryParams = new URLSearchParams(window.location.search);
const directoryId = directoryParams.get('id');
const directoryType = directoryParams.get('type');
if (directoryId && ['National', 'Chauffeur', 'Area', 'Site'].includes(directoryType)) {
    document.getElementById('guideIdInput').value = directoryId;
    document.getElementById('guideType').value = directoryType;
    openDetailsAfterSearch = directoryParams.get('edit') === '1';
    document.getElementById('searchForm').requestSubmit();
}
</script>
</body>
</html>

