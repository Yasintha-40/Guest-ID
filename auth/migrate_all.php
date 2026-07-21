<?php
// auth/migrate_all.php
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once '../config/db.php';

function migrateGuideData($pdo, $filePath) {
    if (!file_exists($filePath)) {
        echo "⚠️ File not found: $filePath <br>";
        return;
    }

    $file = fopen($filePath, 'r');
    
    // 1. Normalize headers (Lowercase & Trim)
    $headers = array_map(function($h) {
        return strtolower(trim($h));
    }, fgetcsv($file));
    $idx = array_flip($headers);

    $sql = "INSERT IGNORE INTO guides (
                guide_id, guide_type_id, province_id, site, name_initials, 
                name_nick, nic, address1, address2, reg_date, 
                expiry_date, languages, image_path, qr_code_path, status
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
    $stmt = $pdo->prepare($sql);

    $count = 0;
    while (($data = fgetcsv($file)) !== false) {
        // --- 2. MATCH LOWERCASE KEYS ---
        $guideKey = $idx['guideno'] ?? $idx['guide no'] ?? $idx['guide_id'] ?? null;
        if ($guideKey === null || empty(trim($data[$guideKey]))) continue;
        
        $cleanId = strtoupper(str_replace(' ', '', $data[$guideKey]));

        // --- 3. CATEGORY RECOGNITION (Lowercase Keys) ---
        $currentRowTypeId = null;
        $catKey = $idx['category'] ?? null;
        $rowCategory = ($catKey !== null) ? trim($data[$catKey]) : '';

        if (!empty($rowCategory)) {
            $searchCategory = trim(str_ireplace('GUIDE', '', $rowCategory));
            $stmtType = $pdo->prepare("SELECT id FROM guide_types WHERE type_name LIKE ?");
            $stmtType->execute(["%$searchCategory%"]);
            $currentRowTypeId = $stmtType->fetchColumn();
        }

        // Fallback Prefix
        if (!$currentRowTypeId) {
            $prefix = substr($cleanId, 0, 1);
            $typeMapping = ['N' => 'National', 'C' => 'Chauffeur', 'A' => 'Area', 'S' => 'Site'];
            if (isset($typeMapping[$prefix])) {
                $stmtType = $pdo->prepare("SELECT id FROM guide_types WHERE type_name LIKE ?");
                $stmtType->execute(["%" . $typeMapping[$prefix] . "%"]);
                $currentRowTypeId = $stmtType->fetchColumn();
            }
        }

        if (!$currentRowTypeId) continue;

        // --- 4. DATA CLEANING (Lowercase Keys) ---
        $rawNic = $data[$idx['nic']] ?? '';
        $cleanNic = (strpos(strtoupper($rawNic), 'E+') !== false) 
                    ? number_format((float)$rawNic, 0, '', '') 
                    : trim($rawNic);

        $dateKey = $idx['registration date'] ?? $idx['registation date'] ?? $idx['regdate'] ?? null;
        $regDateRaw = ($dateKey !== null) ? trim($data[$dateKey]) : '';
        $regDate = !empty($regDateRaw) ? date("Y-m-d", strtotime($regDateRaw)) : null;

        $provKey = $idx['province'] ?? null;
        $provinceId = null;
        if ($provKey !== null && !empty(trim($data[$provKey]))) {
            $provinceSearch = trim(str_ireplace('Province', '', $data[$provKey]));
            $stmtProv = $pdo->prepare("SELECT id FROM provinces WHERE province_name = ? OR province_name = ?");
            $stmtProv->execute([$provinceSearch, $provinceSearch . " Province"]);
            $provinceId = $stmtProv->fetchColumn() ?: null;
        }

        // --- 5. SITE HANDLING (Defensive) ---
        $siteKey = $idx['site'] ?? null;
        $siteName = ($siteKey !== null) ? trim($data[$siteKey]) : null;

        // --- 6. EXECUTION ---
        $stmt->execute([
            $cleanId, $currentRowTypeId, $provinceId, $siteName,
            $data[$idx['name with initials']] ?? null,
            $data[$idx['nickname']] ?? null,
            $cleanNic,
            $data[$idx['address 01']] ?? null,
            $data[$idx['address 02']] ?? null,
            $regDate, null, 
            $data[$idx['language']] ?? null,
            $data[$idx['image']] ?? null,
            $data[$idx['qr code']] ?? null,
            trim($data[0] ?? '') 
        ]);
        $count++;
    }
    fclose($file);
    echo "✅ Successfully Processed $count records.<br>";
}

// --- EXECUTION ---
//$pdo->exec("SET FOREIGN_KEY_CHECKS = 0;");
//$pdo->exec("TRUNCATE TABLE guides;");
//$pdo->exec("SET FOREIGN_KEY_CHECKS = 1;");

migrateGuideData($pdo, '../data/National 2026.csv');
//migrateGuideData($pdo, '../data/Chauffeur Guide 2026.csv');
echo "<strong>Migration Completed.</strong>";
?>