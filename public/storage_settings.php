<?php
session_start();
require __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/storage.php';
function h($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
$provinces = $pdo->query('SELECT province_name FROM provinces ORDER BY province_name')->fetchAll(PDO::FETCH_COLUMN);
$keys = ['storage:root' => 'Base folder for guide files'];
foreach (['National', 'Chauffeur', 'Area', 'Site'] as $category) {
    foreach (['photo', 'qr'] as $kind) $keys[$kind . ':' . $category] = $category . ' — ' . ($kind === 'photo' ? 'Photos' : 'QR codes');
}
foreach ($provinces as $province) $keys['photo:Area:' . $province] = 'Area — ' . $province . ' photos';
$message = ''; $error = ''; $warnings = []; $values = [];
foreach (['C:\\Guest-ID\\Photos', 'C:\\Guest-ID\\QR'] as $storageFolder) {
    if (!is_dir($storageFolder) && !@mkdir($storageFolder, 0777, true) && !is_dir($storageFolder)) {
        $warnings[] = 'Could not create ' . $storageFolder . '. Check the permissions of the account running Apache.';
    } elseif (!is_writable($storageFolder)) {
        $warnings[] = $storageFolder . ' is not writable by the account running Apache.';
    }
}
if (empty($_SESSION['storage_settings_token'])) $_SESSION['storage_settings_token'] = bin2hex(random_bytes(32));
try {
    $pdo->exec('CREATE TABLE IF NOT EXISTS guide_storage_settings (setting_key VARCHAR(100) NOT NULL PRIMARY KEY, folder_path VARCHAR(1000) NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    foreach ($pdo->query('SELECT setting_key, folder_path FROM guide_storage_settings') as $row) $values[$row['setting_key']] = $row['folder_path'];
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!hash_equals($_SESSION['storage_settings_token'], (string)($_POST['token'] ?? ''))) throw new Exception('Session expired. Refresh the page and try again.');
        $new = [];
        foreach ($keys as $key => $label) {
            $path = trim((string)($_POST['folder'][$key] ?? ''));
            if ($path === '') continue;
            if (strlen($path) > 1000 || !preg_match('~^(?:[A-Za-z]:[\\\\/]|\\\\\\\\)[^\r\n]*$~D', $path)) throw new Exception('Enter a full Windows drive path or network path for ' . $label . '.');
            $new[$key] = rtrim($path, "\\/");
            // Keep the separator for a drive root, e.g. C:\.
            if (preg_match('/^[A-Za-z]:$/', $new[$key])) $new[$key] .= '\\';
            if (!is_dir($new[$key]) || !is_writable($new[$key])) $warnings[] = $label . ': folder is unavailable or not writable by the web server.';
        }
        $pdo->beginTransaction();
        $save = $pdo->prepare('INSERT INTO guide_storage_settings (setting_key, folder_path) VALUES (?, ?) ON DUPLICATE KEY UPDATE folder_path=VALUES(folder_path)');
        $delete = $pdo->prepare('DELETE FROM guide_storage_settings WHERE setting_key=?');
        foreach ($keys as $key => $label) {
            if (isset($new[$key])) $save->execute([$key, $new[$key]]);
            else $delete->execute([$key]);
        }
        $pdo->commit(); $values = $new; $message = 'Storage settings saved.';
    }
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $error = $e instanceof PDOException ? 'Could not access storage settings in the database.' : $e->getMessage();
}
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Storage settings</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"><link rel="stylesheet" href="../assets/css/app-pages.css"></head>
<body class="app-page"><header class="app-header"><div class="app-header-inner"><a class="app-brand" href="dashboard.php"><img src="../img/company_logo.png" alt="SLTDA logo"><span><span class="app-brand-title">TOUR GUIDE ID MANAGEMENT SYSTEM</span><span class="app-brand-subtitle">Official Administrative Portal</span></span></a><a class="btn btn-outline-light btn-sm" href="dashboard.php">&larr; Dashboard</a></div></header>
<main class="container py-4"><h1 class="h2">Photo and QR storage settings</h1><p class="text-muted">New photos and QR codes are saved under C:\Guest-ID\Photos and C:\Guest-ID\QR on the computer running Apache. Existing settings are retained for finding older files.</p>
<?php if ($message): ?><div class="alert alert-success"><?=h($message)?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-danger"><?=h($error)?></div><?php endif; ?>
<?php if ($warnings): ?><div class="alert alert-warning"><strong>Check these folders:</strong><ul class="mb-0"><?php foreach ($warnings as $warning): ?><li><?=h($warning)?></li><?php endforeach; ?></ul></div><?php endif; ?>
<div class="alert alert-info">The paths below are used only to locate older files and do not change where new photos or QR codes are saved. Changing a path does not move files. Network folders must be accessible to Apache.</div>
<form method="post" class="card"><input type="hidden" name="token" value="<?=h($_SESSION['storage_settings_token'])?>"><h2 class="h5 mb-3">Folders by guide category</h2>
<?php foreach ($keys as $key => $label): if ($key === 'photo:Area:' . ($provinces[0] ?? '')): ?><h2 class="h5 mt-3 mb-3">Area photo folders by province (optional)</h2><?php endif; ?>
<div class="row g-2 align-items-center border-bottom pb-3 mb-3"><div class="col-lg-4"><label class="form-label mb-0" for="folder-<?=h($key)?>"><?=h($label)?></label></div><div class="col-lg-8"><div class="input-group"><input class="form-control" id="folder-<?=h($key)?>" name="folder[<?=h($key)?>]" value="<?=h($values[$key] ?? '')?>" maxlength="1000" placeholder="C:\xampp\guide-files or \\server\share\folder"><button class="btn btn-outline-primary browse-folder" type="button">Choose Folder</button></div></div></div>
<?php endforeach; ?><div><button class="btn btn-primary" type="submit">Save storage settings</button></div></form></main><script>
document.querySelectorAll('.browse-folder').forEach(function (button) {
    button.addEventListener('click', async function () {
        const input = button.parentElement.querySelector('input');
        const data = new FormData();
        data.append('token', document.querySelector('input[name="token"]').value);
        button.disabled = true;
        button.textContent = 'Opening...';
        try {
            const response = await fetch('browse_storage_folder.php', {method: 'POST', body: data});
            const result = await response.json();
            if (!response.ok || !result.success) throw new Error(result.message || 'Could not open folder picker.');
            if (!result.cancelled) input.value = result.path;
        } catch (error) { alert(error.message || 'Could not open folder picker.'); }
        finally { button.disabled = false; button.textContent = 'Choose Folder'; }
    });
});
</script></body></html>
