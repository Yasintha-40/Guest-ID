<?php
require_once '../config/db.php';
require_once '../config/storage.php';
header('Content-Type: application/json');

$id = $_GET['id'] ?? '';
$type = $_GET['type'] ?? '';

// Clean the ID (remove spaces) just like the migration logic
$cleanId = str_replace(' ', '', $id);

// Use LEFT JOIN so we still get the guide even if province_id is empty
$sql = "SELECT g.*, t.type_name, p.province_name 
        FROM guides g 
        JOIN guide_types t ON g.guide_type_id = t.id 
        LEFT JOIN provinces p ON g.province_id = p.id 
        WHERE REPLACE(g.guide_id, ' ', '') = ? AND t.type_name = ?";

$stmt = $pdo->prepare($sql);
$stmt->execute([$cleanId, $type]);
$guide = $stmt->fetch();

if ($guide) {
    $localPhoto = guide_media_file($pdo, $guide, 'photo');
    if ($localPhoto) $guide['image_path'] = 'guide_file.php?kind=photo&id=' . $guide['id'];
    if (guide_media_file($pdo, $guide, 'qr')) $guide['qr_image_url'] = 'guide_file.php?kind=qr&id=' . $guide['id'];
    // Force "N/A" if the join didn't find a province name
    if (empty($guide['province_name'])) {
        $guide['province_name'] = 'N/A';
    }
    echo json_encode(['success' => true, 'guide' => $guide]);
} else {
    echo json_encode(['success' => false]);
}
