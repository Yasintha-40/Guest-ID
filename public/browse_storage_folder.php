<?php
session_start();
header('Content-Type: application/json; charset=utf-8');
function folder_response($status, $payload) { http_response_code($status); echo json_encode($payload); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') folder_response(405, ['success'=>false, 'message'=>'Method not allowed.']);
if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) folder_response(403, ['success'=>false, 'message'=>'Browse is available only when opening the application on the XAMPP computer. Enter the server folder path manually.']);
if (empty($_SESSION['storage_settings_token']) || !hash_equals($_SESSION['storage_settings_token'], (string)($_POST['token'] ?? ''))) folder_response(403, ['success'=>false, 'message'=>'Session expired. Refresh the page.']);
if (PHP_OS_FAMILY !== 'Windows') folder_response(400, ['success'=>false, 'message'=>'The folder picker requires Windows. Enter the path manually.']);
session_write_close();
set_time_limit(100);
$process = proc_open(['powershell.exe', '-NoProfile', '-NonInteractive', '-STA', '-ExecutionPolicy', 'RemoteSigned', '-File', __DIR__ . '/../config/select_storage_folder.ps1'], [['pipe','r'], ['pipe','w'], ['pipe','w']], $pipes);
if (!is_resource($process)) folder_response(500, ['success'=>false, 'message'=>'Could not open the folder picker. Enter the path manually.']);
fclose($pipes[0]);
$deadline = microtime(true) + 90;
while (($status = proc_get_status($process))['running']) {
    if (microtime(true) > $deadline) {
        proc_terminate($process); fclose($pipes[1]); fclose($pipes[2]); proc_close($process);
        folder_response(408, ['success'=>false, 'message'=>'Folder picker timed out. If Apache runs as a Windows service, enter the path manually.']);
    }
    usleep(100000);
}
$output = trim(stream_get_contents($pipes[1])); fclose($pipes[1]);
$detail = trim(stream_get_contents($pipes[2])); fclose($pipes[2]); proc_close($process);
if ($status['exitcode'] !== 0) folder_response(500, ['success'=>false, 'message'=>'Could not open the Windows folder picker. Enter the path manually.']);
if ($output === '') folder_response(200, ['success'=>true, 'cancelled'=>true]);
$path = base64_decode($output, true);
if ($path === false || !is_dir($path)) folder_response(400, ['success'=>false, 'message'=>'Selected folder is unavailable to Apache. Enter an accessible path manually.']);
folder_response(200, ['success'=>true, 'path'=>$path]);
