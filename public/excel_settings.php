<?php
session_start();
require __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/sync_excel.php';
function h($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
$legacyPath = __DIR__ . '/../config/excel_paths.json';
$provinces = $pdo->query('SELECT id, province_name FROM provinces ORDER BY province_name')->fetchAll(PDO::FETCH_ASSOC);
$keys = ['National', 'Chauffeur'];
foreach (['Area', 'Site'] as $category) foreach ($provinces as $province) $keys[] = $category . ':' . $province['id'];
if (empty($_SESSION['settings_token'])) $_SESSION['settings_token'] = bin2hex(random_bytes(32));
$values = [];
$syncStates = [];
try {
    foreach ($pdo->query('SELECT setting_key, checked_at, synced_at, result_json, error_message FROM excel_sync_state') as $state) $syncStates[$state['setting_key']] = $state;
} catch (PDOException $e) { /* The scheduled worker creates its state table on first run. */ }
foreach ($pdo->query('SELECT setting_key, file_path, sheet_name FROM excel_settings') as $row) {
    $values[$row['setting_key']] = ['path' => $row['file_path'], 'sheet' => $row['sheet_name']];
}
// Import existing file-based settings once if the database has no settings yet.
if (!$values && is_file($legacyPath) && !is_file($legacyPath . '.migrated')) {
    $legacy = json_decode(file_get_contents($legacyPath), true);
    if (is_array($legacy)) {
        $saveLegacy = $pdo->prepare('INSERT IGNORE INTO excel_settings (setting_key, file_path, sheet_name) VALUES (?, ?, ?)');
        foreach ($legacy as $key => $value) if (in_array($key, $keys, true) && is_array($value) && !empty($value['path'])) {
            $saveLegacy->execute([$key, $value['path'], $value['sheet'] ?? '']);
            $values[$key] = $value;
        }
        file_put_contents($legacyPath . '.migrated', 'migrated', LOCK_EX);
    }
}
$message = ''; $error = ''; $syncResults = []; $uploadedKeys = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals($_SESSION['settings_token'], $_POST['token'] ?? '')) throw new Exception('Session expired. Refresh the page and try again.');
        $new = [];
        $workbookDirectory = __DIR__ . '/../config/workbooks';
        foreach ($keys as $key) {
            $file = trim((string)($_POST['file'][$key] ?? ''));
            $sheet = trim((string)($_POST['sheet'][$key] ?? ''));
            $upload = $_FILES['workbook']['error'][$key] ?? UPLOAD_ERR_NO_FILE;
            if ($upload !== UPLOAD_ERR_NO_FILE) {
                if ($upload !== UPLOAD_ERR_OK) throw new Exception('Could not upload the workbook for ' . $key . '.');
                $name = (string)($_FILES['workbook']['name'][$key] ?? '');
                $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
                if (!in_array($extension, ['xls', 'xlsx'], true) || ($_FILES['workbook']['size'][$key] ?? 0) > 10 * 1024 * 1024) {
                    throw new Exception('Choose an XLS or XLSX workbook no larger than 10 MB for ' . $key . '.');
                }
                if (!is_dir($workbookDirectory) && !mkdir($workbookDirectory, 0775, true)) {
                    throw new Exception('Could not create local workbook storage.');
                }
                $file = $workbookDirectory . DIRECTORY_SEPARATOR . preg_replace('/[^a-zA-Z0-9_-]/', '_', $key) . '.' . $extension;
                if (!move_uploaded_file($_FILES['workbook']['tmp_name'][$key], $file)) {
                    throw new Exception('Could not save the selected workbook for ' . $key . '.');
                }
                $uploadedKeys[] = $key;
            }
            if ($file !== '' && (!preg_match('~^(?:[a-zA-Z]:[\\\\/]|\\\\\\\\)[^\r\n]*\.(?:xlsx|xls)$~i', $file) || strlen($file) > 1000)) throw new Exception('Enter a full Windows path ending in .xls or .xlsx for ' . $key . '.');
            if (mb_strlen($sheet) > 31 || preg_match('/[\x00-\x1f]/', $sheet)) throw new Exception('Invalid sheet name for ' . $key . '.');
            if ($file !== '') $new[$key] = ['path' => $file, 'sheet' => $sheet];
        }
        $pdo->beginTransaction();
        $delete = $pdo->prepare('DELETE FROM excel_settings WHERE setting_key = ?');
        $save = $pdo->prepare('INSERT INTO excel_settings (setting_key, file_path, sheet_name) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE file_path = VALUES(file_path), sheet_name = VALUES(sheet_name)');
        foreach ($keys as $key) {
            if (isset($new[$key])) $save->execute([$key, $new[$key]['path'], $new[$key]['sheet']]);
            else $delete->execute([$key]);
        }
        $pdo->commit();
        $values = $new; $message = 'Excel settings saved.';
        foreach ($uploadedKeys as $key) {
            try { $syncResults[$key] = sync_workbook($pdo, $new[$key]['path'], $new[$key]['sheet'], $key); }
            catch (Throwable $syncError) { $syncResults[$key] = ['added'=>0, 'updated'=>0, 'unchanged'=>0, 'issues'=>[$syncError->getMessage()]]; }
        }
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); $error = $e instanceof PDOException ? 'Could not save settings to the database.' : $e->getMessage(); }
}
function fields($key, $label, $values) { global $syncStates; $value = $values[$key] ?? []; $state = $syncStates[$key] ?? null; ?>
<div class="row g-2 align-items-end border-bottom pb-3 mb-3"><div class="col-lg-3"><label class="form-label" for="file-<?=h($key)?>"><?=h($label)?></label><?php if($state): ?><div class="form-text"><?php if($state['error_message']): ?><span class="text-danger">Sync error: <?=h($state['error_message'])?></span><?php else: ?>Last synced: <?=h($state['synced_at'] ?? 'Pending')?><?php $result=json_decode($state['result_json'] ?? '',true); if($result): ?> — <?=h($result['added'])?> added, <?=h($result['updated'])?> updated, <?=count($result['issues'])?> issues<?php if($result['issues']): ?><ul><?php foreach(array_slice($result['issues'],0,20) as $issue): ?><li><?=h($issue)?></li><?php endforeach; ?></ul><?php endif; ?><?php endif; ?><?php endif; ?></div><?php endif; ?></div><div class="col-lg-4"><input class="form-control" id="file-<?=h($key)?>" name="file[<?=h($key)?>]" value="<?=h($value['path'] ?? '')?>" placeholder="X:\folder\guides.xlsx"><div class="form-text">Current path or paste a new Windows path.</div></div><div class="col-lg-3"><label class="form-label visually-hidden" for="workbook-<?=h($key)?>">Select workbook for <?=h($label)?></label><input class="form-control" id="workbook-<?=h($key)?>" type="file" name="workbook[<?=h($key)?>]" accept=".xls,.xlsx"><div class="form-text">Or select a workbook.</div></div><div class="col-lg-2"><label class="form-label visually-hidden" for="sheet-<?=h($key)?>">Sheet name for <?=h($label)?></label><input class="form-control" id="sheet-<?=h($key)?>" name="sheet[<?=h($key)?>]" value="<?=h($value['sheet'] ?? '')?>" placeholder="Sheet name"></div></div>
<?php } ?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Excel settings</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"><link rel="stylesheet" href="../assets/css/app-pages.css"></head><body class="app-page"><header class="app-header"><div class="app-header-inner"><a class="app-brand" href="dashboard.php"><img src="../img/company_logo.png" alt="SLTDA logo"><span><span class="app-brand-title">TOUR GUIDE ID MANAGEMENT SYSTEM</span><span class="app-brand-subtitle">Official Administrative Portal</span></span></a><a class="btn btn-outline-light btn-sm" href="dashboard.php">&larr; Dashboard</a></div></header><main class="container py-4"><h1 class="h2">Excel file settings</h1><p class="text-muted">Set the workbook path or select a workbook for each category. Enter the sheet name for workbooks with multiple sheets.</p><?php if($message): ?><div class="alert alert-success"><?=h($message)?></div><?php endif; ?><?php if($error): ?><div class="alert alert-danger"><?=h($error)?></div><?php endif; ?><?php if($syncResults): ?><div class="card mb-3"><h2 class="h5">Workbook import results</h2><?php foreach($syncResults as $key => $result): ?><p><strong><?=h($key)?></strong>: <?=$result['added']?> added, <?=$result['updated']?> updated, <?=$result['unchanged']?> unchanged.</p><?php if($result['issues']): ?><ul><?php foreach($result['issues'] as $issue): ?><li><?=h($issue)?></li><?php endforeach; ?></ul><?php endif; ?><?php endforeach; ?></div><?php endif; ?><div class="alert alert-warning">Uploaded workbooks are copied to local storage and imported by guide ID. Non-empty recognised cells update matching guides; empty cells leave existing values unchanged. New guides are added when a name is supplied. Existing paths are saved without importing. New registrations are added to the configured workbook.</div><div class="alert alert-info">Automatic sync checks the saved workbook paths every minute after the Windows scheduled task is installed. For live updates, enter the original server-accessible file path; an uploaded file is a separate copy. Save your Excel changes to start the next sync. See EXCEL_AUTO_SYNC.md for setup.</div><form method="post" enctype="multipart/form-data" class="card"><input type="hidden" name="token" value="<?=h($_SESSION['settings_token'])?>"><h2 class="h5 mb-3">National and Chauffeur</h2><?php fields('National','National',$values); fields('Chauffeur','Chauffeur',$values); ?><?php foreach (['Area','Site'] as $category): ?><h2 class="h5 mt-3 mb-3"><?=h($category)?> by province</h2><?php foreach ($provinces as $province) fields($category . ':' . $province['id'], $province['province_name'], $values); endforeach; ?><div><button class="btn btn-primary" type="submit">Save settings</button></div></form></main></body></html>
