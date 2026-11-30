<?php
require __DIR__.'/../config/db.php';
require __DIR__.'/../config/storage.php';
$guide = guide_row($pdo, (int)($_GET['id'] ?? 0));
$kind = $_GET['kind'] ?? '';
if (!$guide || !in_array($kind, ['photo','qr'], true)) { http_response_code(404); exit; }
$id = guide_id_clean($guide['guide_id']);
if (!preg_match('/^[NCAS]-[0-9]+$/', $id)) { http_response_code(404); exit; }
$file = guide_file(guide_storage_dir($guide['type_name'], $guide['province_name'], $kind), $id);
if (!$file || !($info = @getimagesize($file))) { http_response_code(404); exit; }
header('Content-Type: '.$info['mime']); header('X-Content-Type-Options: nosniff'); readfile($file);
