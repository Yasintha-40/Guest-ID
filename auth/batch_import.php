<?php
// auth/batch_import.php
error_reporting(E_ALL);
ini_set('display_errors', 1);
require_once '../config/db.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'POST' && isset($_FILES['import_file'])) {
    $tmpPath = $_FILES['import_file']['tmp_name'];
    $handle = fopen($tmpPath, 'r');
    
    if (!$handle) {
        die("❌ Failed to open file.");
    }

    // 1. CLEAN HEADERS: Case-insensitive & Space-insensitive
    $headers = array_map(function($h) { return strtolower(trim($h)); }, fgetcsv($handle));
    $idx = array_flip($headers);

    // 2. USE INSERT IGNORE: Gracefully handles duplicates or re-added records
    $sql = "INSERT IGNORE INTO guides (
                guide_id, guide_type_id, province_id, site, name_initials, 
                name_nick, nic, address1, address2, reg_date, 
                expiry_date, languages, image_path, qr_code_path, status
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
    $stmt = $pdo->prepare($sql);

    $totalProcessed = 0;
    $newAdded = 0;

    while (($data = fgetcsv($handle)) !== false) {
        // --- 3. GUIDE ID CLEANING (Removes spaces, Forces Upper) ---
        $guideKey = $idx['guide no'] ?? $idx['guideno'] ?? $idx['guide_id'] ?? null;
        if ($guideKey === null || !isset($data[$guideKey]) || empty(trim($data[$guideKey]))) continue;
        $cleanId = strtoupper(str_replace(' ', '', $data[$guideKey]));

        // --- 4. AGGRESSIVE PROVINCE MAPPING (Fixes NULL ID) ---
        $provinceId = null;
        $provKey = $idx['province'] ?? null;
        if ($provKey !== null && isset($data[$provKey])) {
            // Removes 'Province' suffix to match database entry 'North Western'
            $rawProv = trim(str_ireplace('Province', '', $data[$provKey]));
            if (!empty($rawProv)) {
                $stP = $pdo->prepare("SELECT id FROM provinces WHERE province_name LIKE ? OR province_name = ?");
                $stP->execute(["%$rawProv%", $rawProv]);
                $provinceId = $stP->fetchColumn() ?: null;
            }
        }

        // --- 5. CATEGORY MAPPING (Handles 'Category ' trailing space) ---
        $currentRowTypeId = null;
        $catKey = $idx['category'] ?? $idx['category '] ?? null;
        if ($catKey !== null && isset($data[$catKey])) {
            $search = trim(str_ireplace('GUIDE', '', $data[$catKey]));
            $stT = $pdo->prepare("SELECT id FROM guide_types WHERE type_name LIKE ?");
            $stT->execute(["%$search%"]);
            $currentRowTypeId = $stT->fetchColumn() ?: null;
        }

        // --- 6. SAFE DATA ASSIGNMENT (Notice-Proof) ---
        $nicVal   = (isset($idx['nic']) && isset($data[$idx['nic']])) ? trim($data[$idx['nic']]) : null;
        $siteVal  = (isset($idx['site']) && isset($data[$idx['site']])) ? trim($data[$idx['site']]) : null;
        
        // Correctly maps 'Image ' with trailing space
        $imageVal = (isset($idx['image ']) && isset($data[$idx['image ']])) ? trim($data[$idx['image ']]) : 
                    ((isset($idx['image']) && isset($data[$idx['image']])) ? trim($data[$idx['image']]) : null);

        // Handles dot-formatted dates and the typo 'Registation'
        $regKey = $idx['registation date'] ?? $idx['registration date'] ?? null;
        $regDate = ($regKey !== null && isset($data[$regKey]) && !empty($data[$regKey])) ? 
                   date('Y-m-d', strtotime(str_replace('.', '-', $data[$regKey]))) : null;

        // --- 7. EXECUTION ---
        try {
            $stmt->execute([
                $cleanId, 
                $currentRowTypeId, 
                $provinceId, 
                $siteVal,
                $data[$idx['name with initials'] ?? -1] ?? null,
                $data[$idx['nickname'] ?? -1] ?? null,
                $nicVal,
                $data[$idx['address 01'] ?? -1] ?? null,
                $data[$idx['address 02'] ?? -1] ?? null,
                $regDate, 
                null,
                $data[$idx['language'] ?? -1] ?? null,
                $imageVal, 
                $data[$idx['qr code'] ?? -1] ?? null,
                trim($data[0] ?? 'Pending') // Status from first column
            ]);
            
            // Increment count only if record was actually added
            if ($stmt->rowCount() > 0) {
                $newAdded++;
            }
        } catch (PDOException $e) { }
        
        $totalProcessed++;
    }
    fclose($handle);
    
    // Redirect with dynamic counts for the dashboard modal
    header("Location: ../public/dashboard.php?import_success=$totalProcessed&new_added=$newAdded");
    exit();
}   


