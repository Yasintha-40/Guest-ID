<?php
// ======================================================
// QR GENERATOR (COMPATIBLE WITH OLD ENDROID QR VERSION)
// File: public/qr-generator.php
// ======================================================

// Database connection
require __DIR__ . '/../config/db.php';

// Composer autoload (required for Endroid QR)
// NEW: Load only if present to avoid fatal errors when vendor is missing.
$autoload = __DIR__ . '/../vendor/autoload.php';
if (file_exists($autoload)) {
    require $autoload;
}

// Return JSON response
header('Content-Type: application/json');

// Get guide ID from AJAX
// NewQrcode: Trim input to avoid whitespace-related QR mismatches.
$guideId = trim($_POST['guide_id'] ?? '');
// NewQrcode: Use a clean ID for filenames and DB updates.
$guideIdClean = preg_replace('/\s+/', '', $guideId);
// NewQrcode: Build canonical profile URL once and reuse in all branches.
$qrData = 'https://srilanka.travel/index.php?route=travel/guide&guide_reg_no='
    . urlencode($guideIdClean);
$qrProfileUrl = $qrData;

// Validation
if (empty($guideId)) {
    echo json_encode([
        'status' => 'error',
        'message' => 'Guide ID is required'
    ]);
    exit;
}

// NewQrcode: Store QR codes under the project /img/qr_codes folder (public/img doesn't exist).
$qrDir = __DIR__ . '/../img/qr_codes/';
if (!is_dir($qrDir)) {
    mkdir($qrDir, 0777, true);
}

// NEW: If directory is not writable, skip local save and use remote QR image.
if (!is_writable($qrDir)) {
    $qrImagePath = 'https://api.qrserver.com/v1/create-qr-code/?size=300x300&margin=5&data=' . urlencode($qrData);
    $qrSaved = false;
} else {
    // NewQrcode: Track generated image path (local file or remote fallback).
    $qrImagePath = null;
    $qrSaved = false;

    // QR file name (must match preview logic)
    // NewQrcode: Keep filenames consistent with the cleaned guide ID.
    $fileName = 'qr_' . $guideIdClean . '.png';
    $filePath = $qrDir . $fileName;

    try {
        // -------------------------------
        // GENERATE QR CODE (SAFE VERSION)
        // -------------------------------
        if (class_exists('Endroid\QrCode\QrCode')) {
            // NewQrcode: Use legacy Endroid QR class when available.
            // NewQrcode: Instantiate via class string to avoid hard dependency when the package is missing.
            $qrClass = 'Endroid\\QrCode\\QrCode';
            $qrCode = new $qrClass($qrData);
            $qrCode->setSize(300);
            $qrCode->setMargin(5);
            $qrCode->setErrorCorrectionLevel('high'); // NewQrcode: Old Endroid API expects a string.
            $qrCode->writeFile($filePath);
            $qrSaved = true;
        } elseif (class_exists('Endroid\QrCode\Builder\Builder')) {
            // NewQrcode: Support newer Endroid versions that use the Builder API.
            // NewQrcode: Use class string to avoid hard dependency warnings in editors.
            $builderClass = 'Endroid\\QrCode\\Builder\\Builder';
            $builder = $builderClass::create()
                ->data($qrData)
                ->size(300)
                ->margin(5)
                ->build();
            $builder->saveToFile($filePath);
            $qrSaved = true;
        } else {
            // NewQrcode: Fallback to online QR generation if Endroid isn't installed.
            $qrUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=300x300&margin=5&data=' . urlencode($qrData);
            $qrImage = @file_get_contents($qrUrl);
            if ($qrImage === false) {
                throw new Exception('QR library not available and online generation failed.');
            }
            file_put_contents($filePath, $qrImage);
            $qrSaved = true;
        }
        // Relative path for preview (local file).
        $qrImagePath = 'img/qr_codes/' . $fileName;
    } catch (Exception $e) {
        // NewQrcode: Fall back to a remote QR image URL for preview if local generation fails.
        $qrImagePath = 'https://api.qrserver.com/v1/create-qr-code/?size=300x300&margin=5&data=' . urlencode($qrData);
    }
}

// NewQrcode: Always store the scan URL in the DB (image path is derived by ID).
$stmt = $pdo->prepare(
    "UPDATE guides SET qr_code_path = ? WHERE REPLACE(guide_id, ' ', '') = ?"
);
$stmt->execute([$qrProfileUrl, $guideIdClean]);

// Success response (qr_path may be local relative path or a remote URL)
echo json_encode([
    'status' => 'success',
    'qr_path' => $qrImagePath,
    'qr_saved' => $qrSaved,
    'qr_profile_url' => $qrProfileUrl
]);
