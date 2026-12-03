<?php
// Change this root if the share is mounted under a different path for Apache.
const GUIDE_STORAGE_ROOT = 'X:\\Asela\\S & QA\\SLTDA\\S & Q\\Malith\\Deep Scan Malith\\Malith\\ID_Print';
function guide_id_clean($id) { return strtoupper(preg_replace('/[\s\x{00a0}]+/u', '', trim($id))); }
function guide_storage_dir($type, $province, $kind, $legacy = false) {
    global $pdo;
    if (in_array($kind, ['photo', 'qr'], true) && !$legacy) {
        if (!in_array($type, ['National', 'Chauffeur', 'Area', 'Site'], true)) return null;
        return 'C:\\Guest-ID\\' . ($kind === 'photo' ? 'Photos' : 'QR') . DIRECTORY_SEPARATOR . $type;
    }
    static $configured = null;
    if ($configured === null) {
        $configured = [];
        if (isset($pdo)) {
            try {
                foreach ($pdo->query('SELECT setting_key, folder_path FROM guide_storage_settings') as $row) $configured[$row['setting_key']] = $row['folder_path'];
            } catch (PDOException $e) {
                // Existing installations continue to use their legacy folders until settings are created.
            }
        }
    }
    if (!in_array($type, ['National', 'Chauffeur', 'Area', 'Site'], true) || !in_array($kind, ['photo', 'qr'], true)) return null;
    $specificKey = $kind . ':' . $type . ':' . $province;
    $categoryKey = $kind . ':' . $type;
    if (!empty($configured[$specificKey])) return $configured[$specificKey];
    if (!empty($configured[$categoryKey])) return $configured[$categoryKey];
    $root = !empty($configured['storage:root']) ? rtrim($configured['storage:root'], "\\/") : GUIDE_STORAGE_ROOT;
    if (preg_match('/^[A-Za-z]:$/', $root)) $root .= '\\';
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
function ensure_guide_media_table($pdo) {
    static $ready = false;
    if ($ready) return;
    $pdo->exec('CREATE TABLE IF NOT EXISTS guide_media_paths (guide_record_id INT NOT NULL PRIMARY KEY, photo_file_path TEXT NULL, qr_image_file_path TEXT NULL, CONSTRAINT guide_media_record_fk FOREIGN KEY (guide_record_id) REFERENCES guides(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $ready = true;
}
function guide_media_file($pdo, $guide, $kind) {
    if (!in_array($kind, ['photo', 'qr'], true)) return null;
    $field = $kind === 'photo' ? 'photo_file_path' : 'qr_image_file_path';
    try {
        $stmt = $pdo->prepare("SELECT $field FROM guide_media_paths WHERE guide_record_id=?");
        $stmt->execute([(int)$guide['id']]);
        $file = $stmt->fetchColumn();
        $base = basename(str_replace('\\', '/', (string)$file));
        $id = preg_quote(guide_id_clean($guide['guide_id']), '/');
        if ($file && preg_match('/^(?:qr_)?' . $id . '\.(?:jpe?g|png|webp|gif)$/iD', $base) && is_file($file)) return $file;
    } catch (PDOException $e) { /* Older databases fall back to the configured folder. */ }
    $id = guide_id_clean($guide['guide_id']);
    $file = guide_file(guide_storage_dir($guide['type_name'], $guide['province_name'], $kind), $id);
    if (!$file) $file = guide_file(guide_storage_dir($guide['type_name'], $guide['province_name'], $kind, true), $id);
    return $file;
}
function store_guide_qr_path($pdo, $guide, $path, $profileUrl) {
    ensure_guide_media_table($pdo);
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('UPDATE guides SET qr_code_path=? WHERE id=?');
        $stmt->execute([$profileUrl, $guide['id']]);
        if ($path) {
            $stmt = $pdo->prepare('INSERT INTO guide_media_paths (guide_record_id,qr_image_file_path) VALUES (?,?) ON DUPLICATE KEY UPDATE qr_image_file_path=VALUES(qr_image_file_path)');
            $stmt->execute([$guide['id'], $path]);
        }
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}
function guide_row($pdo, $id) {
    $stmt = $pdo->prepare('SELECT g.*, t.type_name, p.province_name FROM guides g JOIN guide_types t ON t.id=g.guide_type_id LEFT JOIN provinces p ON p.id=g.province_id WHERE g.id=?');
    $stmt->execute([$id]); return $stmt->fetch(PDO::FETCH_ASSOC);
}
function save_guide_photo($guide, $upload) {
    global $pdo;
    $id = guide_id_clean($guide['guide_id']);
    if (!preg_match('/^[NCAS]-[0-9]+$/', $id)) throw new Exception('Invalid guide number.');
    if (!$upload || $upload['error'] !== UPLOAD_ERR_OK || $upload['size'] > 5*1024*1024) throw new Exception('Select an image smaller than 5 MB.');
    $info = @getimagesize($upload['tmp_name']);
    $types = [IMAGETYPE_JPEG=>'jpg', IMAGETYPE_PNG=>'png', IMAGETYPE_WEBP=>'webp'];
    if (!$info || !isset($types[$info[2]])) throw new Exception('Use a valid JPEG, PNG or WebP image.');
    $dir = guide_storage_dir($guide['type_name'], $guide['province_name'], 'photo');
    if ($dir && !is_dir($dir)) @mkdir($dir, 0777, true);
    if (!$dir || !is_dir($dir) || !is_writable($dir)) throw new Exception('Local photo folder is unavailable or not writable. Check Apache permissions for C:\\Guest-ID\\Photos.');
    ensure_guide_media_table($pdo);
    $lockName = 'guide_photo_' . sha1((string)$guide['id']);
    $lock = $pdo->prepare('SELECT GET_LOCK(?, 10)');
    $lock->execute([$lockName]);
    if ((int)$lock->fetchColumn() !== 1) throw new Exception('Another photo update is in progress. Please retry.');
    try {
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
    $url = 'guide_file.php?kind=photo&id=' . (int)$guide['id'];
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('UPDATE guides SET image_path=? WHERE id=?');
        $stmt->execute([$url, $guide['id']]);
        $stmt = $pdo->prepare('INSERT INTO guide_media_paths (guide_record_id,photo_file_path) VALUES (?,?) ON DUPLICATE KEY UPDATE photo_file_path=VALUES(photo_file_path)');
        $stmt->execute([$guide['id'], $target]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        @unlink($target);
        if ($backup) @rename($backup, $existing);
        throw new Exception('Could not save the photo reference. Please retry.');
    }
    return $url;
    } finally {
        $release = $pdo->prepare('SELECT RELEASE_LOCK(?)');
        $release->execute([$lockName]);
    }
}
