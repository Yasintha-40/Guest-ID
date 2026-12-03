<?php
require_once '../config/db.php';
header('Content-Type: application/json; charset=utf-8');

function fail_details($message, $status = 400) {
    http_response_code($status);
    echo json_encode(['success' => false, 'message' => $message]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') fail_details('Method not allowed.', 405);
$id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$id) fail_details('Invalid guide.');
$fields = ['name_initials', 'name_nick', 'nic', 'languages', 'address1', 'address2', 'site'];
$details = [];
foreach ($fields as $field) {
    if (!isset($_POST[$field]) || !is_string($_POST[$field])) fail_details('Missing or invalid fields.');
    $details[$field] = trim($_POST[$field]);
}
if ($details['name_initials'] === '' || mb_strlen($details['name_initials']) > 255 || mb_strlen($details['name_nick']) > 100 || mb_strlen($details['site']) > 255) fail_details('Please check the name, nickname and site lengths.');
if ($details['nic'] !== '' && !preg_match('/^(\d{9}[vVxX]|\d{12})$/', $details['nic'])) fail_details('Enter a valid NIC (9 digits and V/X, or 12 digits).');
foreach (['languages', 'address1', 'address2'] as $field) {
    if (strlen($details[$field]) > 65535) fail_details('A field is too long.');
}
try {
    $stmt = $pdo->prepare('SELECT t.type_name FROM guides g JOIN guide_types t ON t.id = g.guide_type_id WHERE g.id = ?');
    $stmt->execute([$id]);
    $type = $stmt->fetchColumn();
    if ($type === false) fail_details('Guide not found.', 404);
    if ($type !== 'Site') unset($details['site']);
    $sets = array_map(function ($field) { return "$field = ?"; }, array_keys($details));
    $stmt = $pdo->prepare('UPDATE guides SET ' . implode(', ', $sets) . ' WHERE id = ?');
    $stmt->execute(array_merge(array_values($details), [$id]));
    echo json_encode(['success' => true, 'details' => $details]);
} catch (Throwable $e) {
    fail_details('Could not save guide details.', 500);
}
