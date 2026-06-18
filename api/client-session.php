<?php
ini_set('display_errors', '0');
error_reporting(0);
ob_start();

session_start();
require_once __DIR__ . '/../config/db.php';

ob_clean();
header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => true, 'loggedIn' => false]);
    exit();
}

$clientId = (int) $_SESSION['user_id'];
$stmt = $conn->prepare("SELECT id, name, email, phone FROM client_accounts WHERE id = ? LIMIT 1");
$stmt->bind_param("i", $clientId);
$stmt->execute();
$result = $stmt->get_result();

if (!$row = $result->fetch_assoc()) {
    echo json_encode(['success' => true, 'loggedIn' => false]);
    exit();
}

$identifier = $row['email'] ?: $row['phone'];

echo json_encode([
    'success' => true,
    'loggedIn' => true,
    'user' => [
        'id' => (int) $row['id'],
        'identifier' => $identifier,
        'name' => $row['name'],
        'email' => $row['email'],
        'phone' => $row['phone']
    ]
]);
?>
