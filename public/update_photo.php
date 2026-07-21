<?php
// update_photo.php
require_once '../config/db.php';
header('Content-Type: application/json');

// Using filter_input or null coalescing to avoid the Undefined Index notice
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'POST') {
    $id = $_POST['id'] ?? null;
    $guide_id = $_POST['guide_id'] ?? null;
    $category = $_POST['category'] ?? null;
    $image = $_FILES['image'] ?? null;

    if ($id && $guide_id && $category && $image) {
        // Map category to folder name
        $folderMap = [
            'National' => 'NATIONAL_GUIDE_PHOTO',
            'Chauffeur' => 'CHAUFFEUR_GUIDE_PHOTO',
            'Area' => 'AREA_GUIDE_PHOTO',
            'Site' => 'SITE_GUIDE_PHOTO'
        ];

        $folder = '../data/' . ($folderMap[$category] ?? 'OTHER_PHOTOS');
        if (!is_dir($folder)) mkdir($folder, 0777, true);

        $ext = pathinfo($image['name'], PATHINFO_EXTENSION);
        $fileName = $guide_id . '.' . $ext;
        $targetPath = $folder . '/' . $fileName;

        if (move_uploaded_file($image['tmp_name'], $targetPath)) {
            // Update the path in the database
            $sql = "UPDATE guides SET image_path = ? WHERE id = ?";
            $pdo->prepare($sql)->execute([$targetPath, $id]);

            echo json_encode(['success' => true, 'new_path' => $targetPath]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Upload failed.']);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'Missing data.']);
    }
}