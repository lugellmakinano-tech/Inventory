<?php
session_start();
require_once __DIR__ . '/../config/db.php';

header('Content-Type: application/json');

// Must be logged in as a client
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Not logged in.']);
    exit();
}

$clientId = (int) $_SESSION['user_id'];

$raw  = file_get_contents('php://input');
$data = json_decode($raw, true);

if (!is_array($data)) {
    echo json_encode(['success' => false, 'message' => 'Invalid request.']);
    exit();
}

$name    = trim($data['name']    ?? '');
$phone   = trim($data['phone']   ?? '');
$address = trim($data['address'] ?? '');

if ($name === '') {
    echo json_encode(['success' => false, 'message' => 'Full name is required.']);
    exit();
}

// Update name and phone in client_accounts
$stmt = $conn->prepare("UPDATE client_accounts SET name = ?, phone = ? WHERE id = ?");
if (!$stmt) {
    echo json_encode(['success' => false, 'message' => 'Database error.']);
    exit();
}
$stmt->bind_param("ssi", $name, $phone, $clientId);
if (!$stmt->execute()) {
    echo json_encode(['success' => false, 'message' => 'Could not update account.']);
    exit();
}
$stmt->close();

// Upsert address in customer_profiles
$stmt2 = $conn->prepare("
    INSERT INTO customer_profiles (client_id, address, archived, deleted)
    VALUES (?, ?, 0, 0)
    ON DUPLICATE KEY UPDATE address = VALUES(address)
");
if ($stmt2) {
    $stmt2->bind_param("is", $clientId, $address);
    $stmt2->execute();
    $stmt2->close();
}

// Refresh session name so nav stays current
$_SESSION['username'] = $name;

echo json_encode(['success' => true]);
?>
