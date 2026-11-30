<?php
session_start();
require __DIR__ . '/../config/db.php';
function h($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
$legacyPath = __DIR__ . '/../config/excel_paths.json';
$provinces = $pdo->query('SELECT id, province_name FROM provinces ORDER BY province_name')->fetchAll(PDO::FETCH_ASSOC);
$keys = ['National', 'Chauffeur'];
foreach (['Area', 'Site'] as $category) foreach ($provinces as $province) $keys[] = $category . ':' . $province['id'];
if (empty($_SESSION['settings_token'])) $_SESSION['settings_token'] = bin2hex(random_bytes(32));
$values = [];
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
$message = ''; $error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals($_SESSION['settings_token'], $_POST['token'] ?? '')) throw new Exception('Session expired. Refresh the page and try again.');
        $new = [];
        foreach ($keys as $key) {
            $file = trim((string)($_POST['file'][$key] ?? ''));
            $sheet = trim((string)($_POST['sheet'][$key] ?? ''));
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
        $values = $new; $message = 'Excel paths saved to the database.';
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); $error = $e instanceof PDOException ? 'Could not save settings to the database.' : $e->getMessage(); }
}
function fields($key, $label, $values) { $value = $values[$key] ?? []; ?>
<div class="row g-2 align-items-end border-bottom pb-3 mb-3"><div class="col-lg-3"><label class="form-label" for="file-<?=h($key)?>"><?=h($label)?></label></div><div class="col-lg-6"><input class="form-control" id="file-<?=h($key)?>" name="file[<?=h($key)?>]" value="<?=h($value['path'] ?? '')?>" placeholder="X:\folder\guides.xlsx"></div><div class="col-lg-3"><label class="form-label visually-hidden" for="sheet-<?=h($key)?>">Sheet name for <?=h($label)?></label><input class="form-control" id="sheet-<?=h($key)?>" name="sheet[<?=h($key)?>]" value="<?=h($value['sheet'] ?? '')?>" placeholder="Sheet name (optional)"></div></div>
<?php } ?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Excel settings</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"><link rel="stylesheet" href="../assets/css/app-pages.css"></head><body class="app-page"><header class="app-header"><div class="app-header-inner"><a class="app-brand" href="dashboard.php"><img src="../img/company_logo.png" alt="SLTDA logo"><span><span class="app-brand-title">TOUR GUIDE ID MANAGEMENT SYSTEM</span><span class="app-brand-subtitle">Official Administrative Portal</span></span></a><a class="btn btn-outline-light btn-sm" href="dashboard.php">&larr; Dashboard</a></div></header><main class="container py-4"><h1 class="h2">Excel file settings</h1><p class="text-muted">Set the workbook path for each category. Enter the sheet name for workbooks with multiple sheets.</p><?php if($message): ?><div class="alert alert-success"><?=h($message)?></div><?php endif; ?><?php if($error): ?><div class="alert alert-danger"><?=h($error)?></div><?php endif; ?><div class="alert alert-warning">New guides are added to the configured workbook. Close the workbook before registering a guide.</div><form method="post" class="card"><input type="hidden" name="token" value="<?=h($_SESSION['settings_token'])?>"><h2 class="h5 mb-3">National and Chauffeur</h2><?php fields('National','National',$values); fields('Chauffeur','Chauffeur',$values); ?><?php foreach (['Area','Site'] as $category): ?><h2 class="h5 mt-3 mb-3"><?=h($category)?> by province</h2><?php foreach ($provinces as $province) fields($category . ':' . $province['id'], $province['province_name'], $values); endforeach; ?><div><button class="btn btn-primary" type="submit">Save settings</button></div></form></main></body></html>
