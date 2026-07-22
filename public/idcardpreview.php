<?php
// NEW: Preview markup extracted for reuse on the dashboard without redirects.
?>
<div id="idPreview" class="id-preview hidden">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="mb-1 fw-bold text-dark">ID Card Preview</h4>
            <p class="text-muted small mb-0">Review the generated card before printing.</p>
        </div>
        <div class="d-flex gap-2">
            <button type="button" class="btn btn-outline-secondary px-3 fw-bold shadow-sm" onclick="toggleIdPreview(false)">
                <i class="fas fa-times"></i>
            </button>
        </div>
    </div>

    <div class="id-card-wrapper">
        <div class="card-front">
            <div class="card-portrait">
                <img id="cardFrontBg" class="card-bg"
                    src="../img/National_ID_Frontend.png?v=20260625d"
                    alt="National ID Card Front Template">
                <img id="cardPhoto" class="card-photo" src="../img/default_photo.png" alt="Guide Photo">
                <div id="cardNickName" class="card-name"></div>
                <div id="cardGuideType" class="card-guide-type"></div>
                <div id="cardProvince" class="card-province"></div>
                <div id="cardGuideId" class="card-id"></div>
                
                <div class="card-dates">
                    <div class="card-date-block">
                        <div id="cardIssued" class="card-date-value"></div>
                        <div class="card-date-label">Issued Date</div>
                    </div>
                    <div class="card-date-block">
                        <div id="cardExpiry" class="card-date-value"></div>
                        <div class="card-date-label">Expiry Date</div>
                    </div>
                </div>
                
                <div class="card-qr-block">
                    <img id="cardQr" class="card-qr-image" src="../img/default_qr.png" alt="QR Code">
                </div>
            </div>
        </div>

        <div class="card-back">
            <div class="card-portrait">
                <img id="cardBackBg" class="card-bg"
                    src="../img/National_ID_Back.png?v=20260625"
                    alt="ID Card Back Template">
                <div class="card-back-info">

    <div class="card-back-row">
        <span class="card-back-label">Name</span>
        <span class="card-back-colon">&nbsp; :</span>
        <span id="cardFullName" class="card-back-value"></span>
    </div>

    <div class="card-back-row">
        <span class="card-back-label">Address</span>
        <span class="card-back-colon">&nbsp; :</span>
        <span id="cardAddress" class="card-back-value card-address"></span>
    </div>

    <div class="card-back-row">
        <span class="card-back-label">NIC</span>
        <span class="card-back-colon">&nbsp; :</span>
        <span id="cardNIC" class="card-back-value"></span>
    </div>

    <div class="card-back-row card-back-row--languages">
        <span class="card-back-label">Languages</span>
        <span class="card-back-colon">&nbsp; :</span>
        <span id="cardLanguages" class="card-back-value card-languages"></span>
    </div>
</div>
            </div>
        </div>
    </div>
    
        <!-- NewUpdate: PDF Print Standard button for Zebra ZC300 operators. -->
        <button id="btnDownloadPdf" type="button" class="btn btn-outline-dark pdf-print-btn px-4 fw-semibold shadow-sm">
            <i class="fas fa-file-pdf me-2"></i>
            Download PDF Print Standard
        </button>
    </div>
    <!-- Update part: highlight the recommended CR80 print settings for the ZC300 workflow. -->
    <div class="pdf-settings mt-3">
        <div class="pdf-settings-title fw-semibold text-dark">PDF Settings</div>
        <div class="pdf-settings-grid">
            <span>Printer</span><span>Zebra ZC300 (Duplex CR80)</span>
            <span>Card Size</span><span>CR80</span>
            <span>Width</span><span>85.6 mm</span>
            <span>Height</span><span>54.0 mm</span>
            <span>Orientation</span><span>Portrait (Vertical)</span>
            <span>Print Type</span><span>Color (or Mono)</span>
            <span>Card Type</span><span>PVC</span>
            <span>Thickness</span><span>30 mil (0.76 mm)</span>
            <span>Driver</span><span>CardStudio ZC300 Direct-to-Card</span>
        </div>
    </div>
</div>

