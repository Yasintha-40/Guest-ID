<?php
require __DIR__.'/../config/db.php'; require __DIR__.'/../config/storage.php';
header('Content-Type: application/json');
try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !($guide = guide_row($pdo, (int)($_POST['id'] ?? 0)))) throw new Exception('Guide not found.');
    $path = save_guide_photo($guide, $_FILES['image'] ?? null);
    echo json_encode(['success'=>true,'new_path'=>$path]);
} catch (Throwable $e) { echo json_encode(['success'=>false,'message'=>$e->getMessage()]); }
