<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Try multiple connection methods
$connections = [
    ['host' => 'localhost', 'port' => '3307', 'user' => 'root', 'pass' => ''],
    ['host' => 'localhost', 'user' => 'root', 'pass' => ''],
    ['host' => '127.0.0.1', 'port' => '3307', 'user' => 'root', 'pass' => ''],
];

$pdo = null;
foreach ($connections as $config) {
    try {
        $dsn = "mysql:host=" . $config['host'];
        if (isset($config['port'])) {
            $dsn .= ";port=" . $config['port'];
        }
        $dsn .= ";charset=utf8mb4";
        
        echo "Trying: " . $dsn . "<br>";
        
        $pdo = new PDO(
            $dsn,
            $config['user'],
            $config['pass'],
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4"
            ]
        );
        echo "✓ Connected!<br>";
        break;
    } catch (PDOException $e) {
        echo "✗ Failed: " . $e->getMessage() . "<br>";
    }
}

if (!$pdo) {
    die("Could not connect to MySQL");
}

try {
    // Create database
    $pdo->exec("CREATE DATABASE IF NOT EXISTS guide_system");
    echo "✓ Database created/exists<br>";
    
    // Select database
    $pdo->exec("USE guide_system");
    echo "✓ Database selected<br>";
    
    // Read and execute SQL file
    $sql = file_get_contents('guide_system.sql');
    $pdo->exec($sql);
    echo "✓ Tables created/exist<br>";
    
    echo "<br><strong>Database setup complete!</strong>";
    
} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
?>
