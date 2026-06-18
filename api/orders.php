<?php
// Prevent PHP errors/warnings from corrupting JSON output
ini_set('display_errors', '0');
error_reporting(0);
ob_start();

session_start();
require_once __DIR__ . '/../config/db.php';

ob_clean();
header('Content-Type: application/json');

function send_json($data, $status = 200) {
    http_response_code($status);
    echo json_encode($data);
    exit();
}

function read_json_body() {
    $raw = file_get_contents('php://input');
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

function ensure_orders_table($conn) {
    $sql = "CREATE TABLE IF NOT EXISTS orders (
        id INT AUTO_INCREMENT PRIMARY KEY,
        client_id INT NULL,
        full_name VARCHAR(150) NOT NULL,
        email VARCHAR(150) DEFAULT '',
        phone VARCHAR(40) DEFAULT '',
        product_name VARCHAR(180) NOT NULL,
        quantity INT NOT NULL DEFAULT 1,
        payment_method VARCHAR(60) DEFAULT '',
        additional_request TEXT NULL,
        status VARCHAR(40) NOT NULL DEFAULT 'To Pay',
        receipt_no VARCHAR(80) DEFAULT '',
        archived TINYINT(1) NOT NULL DEFAULT 0,
        delivery_date DATE NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    if (!$conn->query($sql)) {
        send_json(['success' => false, 'message' => 'Could not prepare orders table.'], 500);
    }
}

function map_status_for_admin($status) {
    $map = [
        'To Pay' => 'Pending',
        'To Ship' => 'Processing',
        'To Receive' => 'Processing',
        'Return/Refund' => 'Processing'
    ];
    return $map[$status] ?? $status;
}

function map_status_for_client($status) {
    $map = [
        'Pending' => 'To Pay',
        'Processing' => 'To Ship'
    ];
    return $map[$status] ?? $status;
}

function row_to_order($row, $forAdmin = false) {
    $status = $forAdmin ? map_status_for_admin($row['status']) : map_status_for_client($row['status']);
    return [
        'id' => (int) $row['id'],
        'orderId' => 'TPG-' . str_pad((string) $row['id'], 4, '0', STR_PAD_LEFT),
        'fullName' => $row['full_name'],
        'customerName' => $row['full_name'],
        'email' => $row['email'],
        'phone' => $row['phone'],
        'contactNumber' => $row['phone'],
        'productName' => $row['product_name'],
        'product' => $row['product_name'],
        'quantity' => (int) $row['quantity'],
        'paymentMethod' => $row['payment_method'],
        'additionalRequest' => $row['additional_request'],
        'request' => $row['additional_request'],
        'status' => $status,

        'receiptNo' => $row['receipt_no'],
        'paymentExpiresAt' => (strtotime($row['created_at']) + 86400) * 1000,
        'date' => date('M d, Y h:i A', strtotime($row['created_at'])),
        'orderDate' => date('M d, Y h:i A', strtotime($row['created_at'])),
        'archived' => (bool) $row['archived'],
        'deliveryDate' => $row['delivery_date'] ?? null
    ];
}

ensure_orders_table($conn);
// Add delivery_date column if it doesn't exist (for existing installations)
$conn->query("ALTER TABLE orders ADD COLUMN IF NOT EXISTS delivery_date DATE NULL");

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

if ($method === 'GET') {
    $scope = $_GET['scope'] ?? 'client';
    $archived = isset($_GET['archived']) ? (int) $_GET['archived'] : 0;

    if ($scope === 'admin') {
        if (!isset($_SESSION['loggedInUser'])) {
            send_json(['success' => false, 'message' => 'Admin login required.'], 401);
        }

        $stmt = $conn->prepare("SELECT * FROM orders WHERE archived = ? ORDER BY created_at DESC, id DESC");
        $stmt->bind_param("i", $archived);
    } else {
        if (!isset($_SESSION['user_id'])) {
            send_json(['success' => false, 'message' => 'Client login required.'], 401);
        }

        $clientId = (int) $_SESSION['user_id'];
        $stmt = $conn->prepare("SELECT * FROM orders WHERE client_id = ? AND archived = ? ORDER BY created_at ASC, id ASC");
        $stmt->bind_param("ii", $clientId, $archived);
    }

    $stmt->execute();
    $result = $stmt->get_result();
    $orders = [];

    while ($row = $result->fetch_assoc()) {
        $orders[] = row_to_order($row, $scope === 'admin');
    }

    send_json(['success' => true, 'orders' => $orders]);
}

if ($method === 'POST' && $action === 'create') {
    if (!isset($_SESSION['user_id'])) {
        send_json(['success' => false, 'message' => 'Client login required.'], 401);
    }

    $data = read_json_body();
    $clientId = (int) $_SESSION['user_id'];
    $fullName = trim($data['customerName'] ?? $data['fullName'] ?? $_SESSION['username'] ?? '');
    $phone = trim($data['contactNumber'] ?? $data['phone'] ?? '');
    $email = trim($data['email'] ?? $_SESSION['email'] ?? '');
    $productName = trim($data['product'] ?? $data['productName'] ?? '');
    $quantity = max(1, (int) ($data['quantity'] ?? 1));
    $paymentMethod = trim($data['paymentMethod'] ?? '');
    $request = trim($data['request'] ?? $data['additionalRequest'] ?? '');
    $receiptNo = 'RCPT-' . substr((string) time(), -6) . random_int(10, 99);
    $status = 'To Pay';

    if ($fullName === '' || $productName === '') {
        send_json(['success' => false, 'message' => 'Missing required order fields.'], 422);
    }

    $stmt = $conn->prepare("INSERT INTO orders (client_id, full_name, email, phone, product_name, quantity, payment_method, additional_request, status, receipt_no) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("issssissss", $clientId, $fullName, $email, $phone, $productName, $quantity, $paymentMethod, $request, $status, $receiptNo);

    if (!$stmt->execute()) {
        send_json(['success' => false, 'message' => 'Order could not be saved.'], 500);
    }

    $id = $conn->insert_id;
    $result = $conn->query("SELECT * FROM orders WHERE id = " . (int) $id . " LIMIT 1");
    send_json(['success' => true, 'order' => row_to_order($result->fetch_assoc())]);
}

if ($method === 'POST' && $action === 'status') {
    if (!isset($_SESSION['loggedInUser']) && !isset($_SESSION['user_id'])) {
        send_json(['success' => false, 'message' => 'Login required.'], 401);
    }

    $data = read_json_body();
    $id = (int) ($data['id'] ?? 0);
    $status = trim($data['status'] ?? '');

    $rawDate = trim($data['deliveryDate'] ?? '');
    $deliveryDate = ($rawDate !== '' && strtotime($rawDate)) ? $rawDate : null;
    $clientStatuses = ['To Pay', 'To Ship', 'To Receive', 'Completed', 'Return/Refund'];
    $adminStatuses = ['Pending', 'Processing', 'Completed'];
    $allowed = isset($_SESSION['loggedInUser']) ? $adminStatuses : $clientStatuses;

    if ($id < 1 || !in_array($status, $allowed, true)) {
        send_json(['success' => false, 'message' => 'Invalid order status.'], 422);
    }

    if (isset($_SESSION['loggedInUser'])) {
        $stmt = $conn->prepare("UPDATE orders SET status = ?, delivery_date = ? WHERE id = ?");
        $stmt->bind_param("ssi", $status, $deliveryDate, $id);
    } else {
        $clientId = (int) $_SESSION['user_id'];
        $stmt = $conn->prepare("UPDATE orders SET status = ? WHERE id = ? AND client_id = ?");
        $stmt->bind_param("sii", $status, $id, $clientId);
    }

    if (!$stmt->execute()) {
        send_json(['success' => false, 'message' => 'Order status could not be updated.'], 500);
    }

    send_json(['success' => true]);
}

if ($method === 'POST' && $action === 'archive') {
    if (!isset($_SESSION['loggedInUser'])) {
        send_json(['success' => false, 'message' => 'Admin login required.'], 401);
    }

    $data = read_json_body();
    $id = (int) ($data['id'] ?? 0);
    $archived = (int) ($data['archived'] ?? 1);
    $stmt = $conn->prepare("UPDATE orders SET archived = ? WHERE id = ?");
    $stmt->bind_param("ii", $archived, $id);

    if (!$stmt->execute()) {
        send_json(['success' => false, 'message' => 'Archive could not be updated.'], 500);
    }

    send_json(['success' => true]);
}

if ($method === 'POST' && $action === 'delete') {
    if (!isset($_SESSION['loggedInUser'])) {
        send_json(['success' => false, 'message' => 'Admin login required.'], 401);
    }

    $data = read_json_body();
    $id = (int) ($data['id'] ?? 0);
    $stmt = $conn->prepare("DELETE FROM orders WHERE id = ? AND archived = 1");
    $stmt->bind_param("i", $id);

    if (!$stmt->execute()) {
        send_json(['success' => false, 'message' => 'Archived order could not be deleted.'], 500);
    }

    send_json(['success' => true]);
}

send_json(['success' => false, 'message' => 'Unsupported request.'], 400);
?>
