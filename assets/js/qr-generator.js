// ======================================================
// QR GENERATOR SCRIPT
// File: assets/js/qr-generator.js
// ======================================================

document.addEventListener('DOMContentLoaded', () => {

    const generateBtn = document.getElementById('generateIdBtn');
    if (!generateBtn) return;

    generateBtn.addEventListener('click', () => {

        const guideIdInput = document.getElementById('currentGuideId');
        const guideId = guideIdInput ? guideIdInput.value : '';

        if (!guideId) {
            if (window.showNotification) {
                showNotification('Please select a guide first', 'warn');
            }
            return;
        }

        // NewQrcode: Call the public QR generator endpoint used by this project.
        fetch('qr-generator.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded'
            },
            body: 'guide_id=' + encodeURIComponent(guideId)
        })
        .then(res => res.json())
        .then(data => {
            if (data.status === 'success') {

                /* Update QR in ID preview */
                const qrImg = document.getElementById('cardQr');
                if (qrImg) {
                    qrImg.src = '../' + data.qr_path + '?t=' + Date.now();
                }

                if (window.showNotification) {
                    showNotification('QR code generated successfully', 'success');
                }

            } else {
                showNotification(data.message || 'QR generation failed', 'error');
            }
        })
        .catch(() => {
            showNotification('Server error while generating QR', 'error');
        });
    });
});
