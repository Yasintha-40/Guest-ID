<?php
require_once '../config/db.php';
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = $_POST['id'] ?? null;
    $reg_date = $_POST['reg_date'] ?? null;
    $exp_date = $_POST['exp_date'] ?? null;
    $guide_id = trim($_POST['guide_id'] ?? '');
    $category = trim($_POST['category'] ?? '');
    $image = $_FILES['image'] ?? null;

    if ($id && $reg_date && $exp_date) {
        if (strtotime($exp_date) < strtotime($reg_date)) {
            echo json_encode(['success' => false, 'message' => 'Expiry date cannot be before Registration date.']);
            exit;
        }

        try {
            $newImagePath = null;

            if ($image && isset($image['tmp_name']) && $image['error'] !== UPLOAD_ERR_NO_FILE) {
                if ($image['error'] !== UPLOAD_ERR_OK) {
                    echo json_encode(['success' => false, 'message' => 'Image upload failed.']);
                    exit;
                }

                if (!$guide_id || !$category) {
                    echo json_encode(['success' => false, 'message' => 'Missing guide ID or category for image upload.']);
                    exit;
                }

                $folderMap = [
                    'National' => 'NATIONAL_GUIDE_PHOTO',
                    'Chauffeur' => 'CHAUFFEUR_GUIDE_PHOTO',
                    'Area' => 'AREA_GUIDE_PHOTO',
                    'Site' => 'SITE_GUIDE_PHOTO'
                ];

                $folder = '../data/' . ($folderMap[$category] ?? 'OTHER_PHOTOS');
                if (!is_dir($folder)) {
                    mkdir($folder, 0777, true);
                }

                $ext = strtolower(pathinfo($image['name'], PATHINFO_EXTENSION));
                $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
                if (!in_array($ext, $allowedExtensions, true)) {
                    echo json_encode(['success' => false, 'message' => 'Only image files are allowed.']);
                    exit;
                }

                $safeGuideId = preg_replace('/[^A-Za-z0-9_-]/', '', $guide_id);
                $fileName = $safeGuideId . '.' . $ext;
                $targetPath = $folder . '/' . $fileName;

                if (!move_uploaded_file($image['tmp_name'], $targetPath)) {
                    echo json_encode(['success' => false, 'message' => 'Could not save uploaded image.']);
                    exit;
                }

                $newImagePath = $targetPath;
            }

            // We run the update regardless of whether data changed
            if ($newImagePath) {
                $sql = "UPDATE guides SET reg_date = ?, expiry_date = ?, image_path = ?, status = 'Printed' WHERE id = ?";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([$reg_date, $exp_date, $newImagePath, $id]);
            } else {
                $sql = "UPDATE guides SET reg_date = ?, expiry_date = ?, status = 'Printed' WHERE id = ?";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([$reg_date, $exp_date, $id]);
            }

            // Always return success if the query executed
            echo json_encode([
                'success' => true,
                'message' => 'ID Generated Successfully.',
                'new_path' => $newImagePath
            ]);
        } catch (PDOException $e) {
            echo json_encode(['success' => false, 'message' => 'DB Error: ' . $e->getMessage()]);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'Missing required fields.']);
    }
}
