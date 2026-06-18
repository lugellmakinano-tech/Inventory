<?php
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

function require_admin_session() {
    if (!isset($_SESSION['loggedInUser'])) {
        send_json(['success' => false, 'message' => 'Admin login required.'], 401);
    }
}

function ensure_customer_profiles_table($conn) {
    $sql = "CREATE TABLE IF NOT EXISTS customer_profiles (
        client_id INT PRIMARY KEY,
        address VARCHAR(255) DEFAULT '',
        archived TINYINT(1) NOT NULL DEFAULT 0,
        deleted TINYINT(1) NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    if (!$conn->query($sql)) {
        send_json(['success' => false, 'message' => 'Could not prepare customer profiles table.'], 500);
    }
}

function ensure_orders_table_for_customer_query($conn) {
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
        cancel_reason TEXT NULL,
        receipt_no VARCHAR(80) DEFAULT '',
        archived TINYINT(1) NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    if (!$conn->query($sql)) {
        send_json(['success' => false, 'message' => 'Could not prepare orders table.'], 500);
    }
}

function get_customer_by_id($conn, $id) {
    $stmt = $conn->prepare("
        SELECT
            c.id,
            c.name,
            c.email,
            c.phone,
            COALESCE(p.address, '') AS address,
            COALESCE(p.archived, 0) AS archived,
            COALESCE(p.deleted, 0) AS deleted,
            COALESCE(orders_summary.quantity, 0) AS quantity,
            COALESCE(orders_summary.product_name, '') AS purchased_unit
        FROM client_accounts c
        LEFT JOIN customer_profiles p ON p.client_id = c.id
        LEFT JOIN (
            SELECT
                o.client_id,
                SUM(o.quantity) AS quantity,
                SUBSTRING_INDEX(GROUP_CONCAT(o.product_name ORDER BY o.created_at DESC SEPARATOR '||'), '||', 1) AS product_name
            FROM orders o
            WHERE o.status IN ('Completed', 'To Ship', 'To Receive', 'Processing')
              AND o.archived = 0
            GROUP BY o.client_id
        ) orders_summary ON orders_summary.client_id = c.id
        WHERE c.id = ?
        LIMIT 1
    ");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $result = $stmt->get_result();
    return $result->fetch_assoc();
}

function format_customer($row) {
    return [
        'id' => (int) $row['id'],
        'name' => $row['name'] ?? '',
        'phone' => $row['phone'] ?? '',
        'email' => $row['email'] ?? '',
        'address' => $row['address'] ?? '',
        'purchasedUnit' => $row['purchased_unit'] ?? '',
        'quantity' => (int) ($row['quantity'] ?? 0),
        'archived' => (bool) ($row['archived'] ?? 0)
    ];
}

require_admin_session();
ensure_customer_profiles_table($conn);
ensure_orders_table_for_customer_query($conn);

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

if ($method === 'GET') {
    $archived = isset($_GET['archived']) ? (int) $_GET['archived'] : 0;

    $stmt = $conn->prepare("
        SELECT
            c.id,
            c.name,
            c.email,
            c.phone,
            COALESCE(p.address, '') AS address,
            COALESCE(p.archived, 0) AS archived,
            COALESCE(p.deleted, 0) AS deleted,
            COALESCE(orders_summary.quantity, 0) AS quantity,
            COALESCE(orders_summary.product_name, '') AS purchased_unit
        FROM client_accounts c
        LEFT JOIN customer_profiles p ON p.client_id = c.id
        LEFT JOIN (
            SELECT
                o.client_id,
                SUM(o.quantity) AS quantity,
                SUBSTRING_INDEX(GROUP_CONCAT(o.product_name ORDER BY o.created_at DESC SEPARATOR '||'), '||', 1) AS product_name
            FROM orders o
            WHERE o.status IN ('Completed', 'To Ship', 'To Receive', 'Processing')
              AND o.archived = 0
            GROUP BY o.client_id
        ) orders_summary ON orders_summary.client_id = c.id
        WHERE COALESCE(p.archived, 0) = ?
          AND COALESCE(p.deleted, 0) = 0
        ORDER BY c.id DESC
    ");
    $stmt->bind_param("i", $archived);
    $stmt->execute();
    $result = $stmt->get_result();

    $customers = [];
    while ($row = $result->fetch_assoc()) {
        $customers[] = format_customer($row);
    }

    send_json(['success' => true, 'customers' => $customers]);
}

if ($method === 'POST' && $action === 'save') {
    $data = read_json_body();
    $id = (int) ($data['id'] ?? 0);
    $name = trim($data['name'] ?? '');
    $phone = trim($data['phone'] ?? '');
    $email = trim($data['email'] ?? '');
    $address = trim($data['address'] ?? '');

    if ($name === '') {
        send_json(['success' => false, 'message' => 'Customer name is required.'], 422);
    }

    if ($id > 0) {
        $stmt = $conn->prepare("UPDATE client_accounts SET name = ?, email = ?, phone = ? WHERE id = ?");
        $stmt->bind_param("sssi", $name, $email, $phone, $id);
        if (!$stmt->execute()) {
            send_json(['success' => false, 'message' => 'Customer could not be updated.'], 500);
        }
    } else {
        $password = 'admin-created';
        $stmt = $conn->prepare("INSERT INTO client_accounts (name, email, phone, password) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("ssss", $name, $email, $phone, $password);
        if (!$stmt->execute()) {
            send_json(['success' => false, 'message' => 'Customer could not be created.'], 500);
        }
        $id = (int) $conn->insert_id;
    }

    $archived = 0;
    $deleted = 0;
    $stmt = $conn->prepare("INSERT INTO customer_profiles (client_id, address, archived, deleted) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE address = VALUES(address), archived = 0, deleted = 0");
    $stmt->bind_param("isii", $id, $address, $archived, $deleted);
    if (!$stmt->execute()) {
        send_json(['success' => false, 'message' => 'Customer profile could not be saved.'], 500);
    }

    $row = get_customer_by_id($conn, $id);
    send_json(['success' => true, 'customer' => format_customer($row)]);
}

if ($method === 'POST' && $action === 'archive') {
    $data = read_json_body();
    $id = (int) ($data['id'] ?? 0);
    $archived = (int) ($data['archived'] ?? 1);
    $address = '';
    $deleted = 0;

    if ($id < 1) {
        send_json(['success' => false, 'message' => 'Invalid customer.'], 422);
    }

    $stmt = $conn->prepare("INSERT INTO customer_profiles (client_id, address, archived, deleted) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE archived = VALUES(archived), deleted = 0");
    $stmt->bind_param("isii", $id, $address, $archived, $deleted);

    if (!$stmt->execute()) {
        send_json(['success' => false, 'message' => 'Customer archive state could not be updated.'], 500);
    }

    send_json(['success' => true]);
}

if ($method === 'POST' && $action === 'delete') {
    $data = read_json_body();
    $id = (int) ($data['id'] ?? 0);
    $address = '';
    $archived = 1;
    $deleted = 1;

    if ($id < 1) {
        send_json(['success' => false, 'message' => 'Invalid customer.'], 422);
    }

    $stmt = $conn->prepare("INSERT INTO customer_profiles (client_id, address, archived, deleted) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE archived = 1, deleted = 1");
    $stmt->bind_param("isii", $id, $address, $archived, $deleted);

    if (!$stmt->execute()) {
        send_json(['success' => false, 'message' => 'Customer could not be deleted.'], 500);
    }

    send_json(['success' => true]);
}

send_json(['success' => false, 'message' => 'Unsupported request.'], 400);
?>
