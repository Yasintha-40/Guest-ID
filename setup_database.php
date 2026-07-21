<?php
// Database setup script
error_reporting(E_ALL);
ini_set('display_errors', 1);

$host = "127.0.0.1";
$port = "3307";
$user = "root";
$pass = "";

try {
    // Connect without specifying database
    $pdo = new PDO(
        "mysql:host=$host;port=$port;charset=utf8mb4",
        $user,
        $pass,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    // Create database
    $pdo->exec("CREATE DATABASE IF NOT EXISTS guide_system");
    echo "✓ Database 'guide_system' created/exists<br>";

    // Select the database
    $pdo->exec("USE guide_system");

    // Create guide_types table
    $pdo->exec("CREATE TABLE IF NOT EXISTS guide_types (
        id INT AUTO_INCREMENT PRIMARY KEY,
        type_name VARCHAR(50) UNIQUE NOT NULL
    )");
    echo "✓ Table 'guide_types' created/exists<br>";

    // Create provinces table
    $pdo->exec("CREATE TABLE IF NOT EXISTS provinces (
        id INT AUTO_INCREMENT PRIMARY KEY,
        province_name VARCHAR(100) UNIQUE NOT NULL
    )");
    echo "✓ Table 'provinces' created/exists<br>";

    // Create guides table
    $pdo->exec("CREATE TABLE IF NOT EXISTS guides (
        id INT AUTO_INCREMENT PRIMARY KEY,
        guide_id VARCHAR(50) UNIQUE NOT NULL,
        guide_type_id INT NOT NULL,
        province_id INT NULL,
        site VARCHAR(255),
        name_initials VARCHAR(50),
        name_nick VARCHAR(255),
        nic VARCHAR(50),
        address1 VARCHAR(255),
        address2 VARCHAR(255),
        reg_date DATE,
        expiry_date DATE,
        languages VARCHAR(255),
        image_path VARCHAR(255),
        qr_code_path VARCHAR(255),
        status VARCHAR(20) DEFAULT 'active',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (guide_type_id) REFERENCES guide_types(id),
        FOREIGN KEY (province_id) REFERENCES provinces(id)
    )");
    echo "✓ Table 'guides' created/exists<br>";

    // Insert guide types if not exists
    $types = ['National', 'Chauffeur', 'Area', 'Site'];
    $stmtType = $pdo->prepare("INSERT IGNORE INTO guide_types (type_name) VALUES (?)");
    foreach ($types as $type) {
        $stmtType->execute([$type]);
    }
    echo "✓ Guide types inserted<br>";

    // Insert provinces if not exists
    $provinces = [
        'Central Province',
        'Eastern Province',
        'North Central Province',
        'North Western Province',
        'Sabaragamuwa Province',
        'Southern Province',
        'Uva Province',
        'Western Province'
    ];
    $stmtProv = $pdo->prepare("INSERT IGNORE INTO provinces (province_name) VALUES (?)");
    foreach ($provinces as $prov) {
        $stmtProv->execute([$prov]);
    }
    echo "✓ Provinces inserted<br>";

    echo "<hr><h3>✅ Database setup completed successfully!</h3>";
    echo "<p><a href='public/dashboard.php'>Go to Dashboard</a></p>";

} catch (PDOException $e) {
    echo "❌ Error: " . $e->getMessage();
}
?>
