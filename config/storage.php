<?php
// Change this root if the share is mounted under a different path for Apache.
const GUIDE_STORAGE_ROOT = 'X:\\Asela\\S & QA\\SLTDA\\S & Q\\Malith\\Deep Scan Malith\\Malith\\ID_Print';
function guide_id_clean($id) { return strtoupper(preg_replace('/[\s\x{00a0}]+/u', '', trim($id))); }
function guide_storage_dir($type, $province, $kind) {
    $root = GUIDE_STORAGE_ROOT;
    $paths = [
        'National' => ['photo' => 'NATIONAL_GUIDE/NATIONAL_GUIDE_PHOTO', 'qr' => 'NATIONAL_GUIDE/NATIONAL_GUIDE_QR'],
        'Chauffeur' => ['photo' => 'CHAUFFEUR_GUIDE/CHAUFFEUR_GUIDE_PHOTO', 'qr' => 'CHAUFFEUR_GUIDE/CHAUFFEUR QR'],
        'Area' => ['photo' => 'AREA_GUIDE/All_AREA_GUIDE_PHOTO', 'qr' => null],
        'Site' => ['photo' => 'SITE_GUIDE/SITE_GUIDE_PHOTO', 'qr' => null],
    ];
    if (!isset($paths[$type][$kind])) return null;
    $path = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $paths[$type][$kind]);
    if ($type === 'Area' && $kind === 'photo') {
        $provinces = ['Central'=>'Central Province','Eastern'=>'Easten Province','North Central'=>'NCP Image','North Western'=>'North western Province','Northern'=>'Northen Province','Sabaragamuwa'=>'Sabaragamuwa Province','Southern'=>'Southern Province','Uva'=>'Uva Province','Western'=>'Western Province'];
        if (!isset($provinces[$province])) return null;
        $path .= DIRECTORY_SEPARATOR . $provinces[$province];
    }
    return $path;
}
function guide_file($dir, $id) {
    if (!$dir || !is_dir($dir)) return null;
    foreach (['jpg','jpeg','png','webp','gif'] as $ext) {
        $path = $dir . DIRECTORY_SEPARATOR . $id . '.' . $ext;
        if (is_file($path)) return $path;
    }
    return null;
}
function guide_row($pdo, $id) {
    $stmt = $pdo->prepare('SELECT g.*, t.type_name, p.province_name FROM guides g JOIN guide_types t ON t.id=g.guide_type_id LEFT JOIN provinces p ON p.id=g.province_id WHERE g.id=?');
    $stmt->execute([$id]); return $stmt->fetch(PDO::FETCH_ASSOC);
}
function save_guide_photo($guide, $upload) {
    $id = guide_id_clean($guide['guide_id']);
    if (!preg_match('/^[NCAS]-[0-9]+$/', $id)) throw new Exception('Invalid guide number.');
    if (!$upload || $upload['error'] !== UPLOAD_ERR_OK || $upload['size'] > 5*1024*1024) throw new Exception('Select an image smaller than 5 MB.');
    $info = @getimagesize($upload['tmp_name']);
    $types = [IMAGETYPE_JPEG=>'jpg', IMAGETYPE_PNG=>'png', IMAGETYPE_WEBP=>'webp'];
    if (!$info || !isset($types[$info[2]])) throw new Exception('Use a valid JPEG, PNG or WebP image.');
    $dir = guide_storage_dir($guide['type_name'], $guide['province_name'], 'photo');
    if (!$dir || !is_dir($dir) || !is_writable($dir)) throw new Exception('Photo folder is unavailable or not writable. Check the X drive and Apache permissions.');
    $existing = guide_file($dir, $id);
    $target = $dir . DIRECTORY_SEPARATOR . $id . '.' . $types[$info[2]];
    // Keep the previous photo in the same directory before replacing it.
    $backup = null;
    if ($existing) {
        $backup = $existing . '.backup-' . date('YmdHis') . '-' . bin2hex(random_bytes(3));
        if (!rename($existing, $backup)) throw new Exception('Could not preserve the existing photo.');
    }
    if (!move_uploaded_file($upload['tmp_name'], $target)) {
        if ($backup) rename($backup, $existing);
        throw new Exception('Could not save the photo.');
    }
    return 'guide_file.php?kind=photo&id=' . (int)$guide['id'];
}
