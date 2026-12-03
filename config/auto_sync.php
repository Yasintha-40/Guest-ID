<?php
// Run from Windows Task Scheduler; never expose this worker as a web endpoint.
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('CLI only'); }
require __DIR__ . '/db.php';
require_once __DIR__ . '/sync_excel.php';

$pdo->exec("CREATE TABLE IF NOT EXISTS excel_sync_state (
    setting_key VARCHAR(64) NOT NULL PRIMARY KEY,
    signature CHAR(64) NULL,
    checked_at DATETIME NOT NULL,
    synced_at DATETIME NULL,
    result_json MEDIUMTEXT NULL,
    error_message TEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$lock = $pdo->query("SELECT GET_LOCK('guest_id_excel_auto_sync', 0)");
if ((int)$lock->fetchColumn() !== 1) exit(0);

try {
    $settings = $pdo->query('SELECT setting_key, file_path, sheet_name FROM excel_settings ORDER BY setting_key')->fetchAll(PDO::FETCH_ASSOC);
    $getState = $pdo->prepare('SELECT signature FROM excel_sync_state WHERE setting_key=?');
    $save = $pdo->prepare('INSERT INTO excel_sync_state (setting_key, signature, checked_at, synced_at, result_json, error_message) VALUES (?, ?, NOW(), ?, ?, ?) ON DUPLICATE KEY UPDATE signature=VALUES(signature), checked_at=NOW(), synced_at=VALUES(synced_at), result_json=VALUES(result_json), error_message=VALUES(error_message)');
    $failed = false;
    foreach ($settings as $book) {
        $key = $book['setting_key']; $path = $book['file_path'];
        $getState->execute([$key]); $old = $getState->fetchColumn();
        try {
            if (!is_file($path) || !is_readable($path)) throw new Exception('Workbook is unavailable to the scheduled task. Check the path and account permissions.');
            $hash = hash_file('sha256', $path);
            if ($hash === false) throw new Exception('Could not read workbook.');
            $signature = hash('sha256', $path . "\0" . $book['sheet_name'] . "\0" . $hash);
            if ($signature === $old) {
                $clearError = $pdo->prepare('UPDATE excel_sync_state SET checked_at=NOW(), error_message=NULL WHERE setting_key=? AND error_message IS NOT NULL');
                $clearError->execute([$key]);
                continue;
            }
            // Share the workbook lock with the registration writer.
            $workbookLock = 'excel_' . sha1(strtolower($path));
            $stmt = $pdo->prepare('SELECT GET_LOCK(?, 0)'); $stmt->execute([$workbookLock]);
            if ((int)$stmt->fetchColumn() !== 1) throw new Exception('Workbook is busy; sync will retry.');
            try {
                $pdo->beginTransaction();
                $result = sync_workbook($pdo, $path, $book['sheet_name'], $key);
                clearstatcache(true, $path);
                if (hash_file('sha256', $path) !== $hash) throw new Exception('Workbook changed during sync; retrying.');
                $save->execute([$key, $signature, date('Y-m-d H:i:s'), json_encode($result, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), null]);
                $pdo->commit();
                echo "$key: {$result['added']} added, {$result['updated']} updated, " . count($result['issues']) . " issues\n";
            } finally {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $release = $pdo->prepare('SELECT RELEASE_LOCK(?)'); $release->execute([$workbookLock]);
            }
        } catch (Throwable $e) {
            $failed = true;
            // Keep the previous signature so transient failures are retried.
            $save->execute([$key, $old ?: null, null, null, $e->getMessage()]);
            fwrite(STDERR, "$key: " . $e->getMessage() . "\n");
        }
    }
    if ($failed) exit(1);
} finally { $pdo->query("SELECT RELEASE_LOCK('guest_id_excel_auto_sync')"); }
