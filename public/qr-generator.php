<?php
// ======================================================
// QR GENERATOR (COMPATIBLE WITH OLD ENDROID QR VERSION)
// File: public/qr-generator.php
// ======================================================

// Database connection
require __DIR__ . '/../config/db.php';
require __DIR__ . '/../config/storage.php';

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
$guideIdClean = strtoupper(preg_replace('/\s+/', '', $guideId));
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

$stmt = $pdo->prepare("SELECT g.id FROM guides g WHERE UPPER(REPLACE(g.guide_id, ' ', '')) = ? LIMIT 1");
$stmt->execute([strtoupper($guideIdClean)]);
$record = $stmt->fetchColumn();
$guide = $record ? guide_row($pdo, $record) : null;
if (!$guide || !preg_match('/^[NCAS]-[0-9]+$/', strtoupper($guideIdClean))) {
    echo json_encode(['status'=>'error', 'message'=>'Guide not found or invalid guide number.']); exit;
}
$guideIdClean = strtoupper($guideIdClean);
$externalDir = guide_storage_dir($guide['type_name'], $guide['province_name'], 'qr');
$existing = guide_media_file($pdo, $guide, 'qr');
if ($existing) {
    try { store_guide_qr_path($pdo, $guide, $existing, $qrProfileUrl); }
    catch (Throwable $e) { echo json_encode(['status'=>'error','message'=>'Could not save the QR reference in the database.']); exit; }
    echo json_encode(['status'=>'success','qr_path'=>'public/guide_file.php?kind=qr&id='.$guide['id'], 'qr_saved'=>true, 'qr_profile_url'=>$qrProfileUrl]); exit;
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
            if (file_put_contents($filePath, $qrImage) !== strlen($qrImage) || !@getimagesize($filePath)) {
                throw new Exception('Could not save a valid QR image.');
            }
            $qrSaved = true;
        }
        // Relative path for preview (local file).
        $qrImagePath = 'img/qr_codes/' . $fileName;
    } catch (Exception $e) {
        // NewQrcode: Fall back to a remote QR image URL for preview if local generation fails.
        $qrImagePath = 'https://api.qrserver.com/v1/create-qr-code/?size=300x300&margin=5&data=' . urlencode($qrData);
    }
}

// Copy the generated image to the configured category folder without overwriting an existing file.
$externalSaved = false;
if ($qrSaved && $externalDir && is_dir($externalDir) && is_writable($externalDir)) {
    $destination = $externalDir . DIRECTORY_SEPARATOR . $guideIdClean . '.png';
    $source = $qrDir . $fileName;
    $out = @fopen($destination, 'xb');
    if ($out) {
        $in = @fopen($source, 'rb');
        $copied = $in ? stream_copy_to_stream($in, $out) : false;
        if ($in) fclose($in);
        fclose($out);
        $externalSaved = $copied !== false && $copied > 0 && $copied === filesize($source) && (bool)@getimagesize($destination);
        if (!$externalSaved) @unlink($destination);
    } else {
        // Another request may have created the same QR while this request was running.
        $externalSaved = (bool)@getimagesize($destination);
    }
    if ($externalSaved) $qrImagePath = 'public/guide_file.php?kind=qr&id=' . $guide['id'];
}

// Keep the profile URL and the image file path as separate database values.
try {
    $savedFile = $externalSaved ? $destination : ($qrSaved ? $filePath : null);
    store_guide_qr_path($pdo, $guide, $savedFile, $qrProfileUrl);
} catch (Throwable $e) {
    echo json_encode(['status'=>'error', 'message'=>'Could not save the QR reference in the database.']);
    exit;
}

// Success response (qr_path may be local relative path or a remote URL)
echo json_encode([
    'status' => 'success',
    'qr_path' => $qrImagePath,
    'qr_saved' => $qrSaved,
    'storage_warning' => !$externalDir ? 'No QR folder is configured for this guide category. Open Storage Settings.' : ((!is_dir($externalDir) || !is_writable($externalDir)) ? 'QR was not saved. Check the QR folder in Storage Settings and Apache permissions.' : (!$externalSaved ? 'QR was not saved. Check QR generation and folder permissions.' : '')),
    'qr_profile_url' => $qrProfileUrl
]);
