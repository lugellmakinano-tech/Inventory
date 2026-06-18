<?php
ini_set('display_errors', '0');
error_reporting(0);
ob_start();

session_start();
require_once __DIR__ . '/../Includes/auth.php';
requireLogin();
require_once __DIR__ . '/../config/db.php';

header('Content-Type: application/json; charset=utf-8');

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

function ensure_machine_inventory_table($conn) {
    $sql = "CREATE TABLE IF NOT EXISTS machine_inventory (
        id INT AUTO_INCREMENT PRIMARY KEY,
        raw_material VARCHAR(255) NOT NULL,
        quantity INT NOT NULL DEFAULT 0,
        unit VARCHAR(60) DEFAULT '',
        machine_type VARCHAR(150) DEFAULT '',
        used_for VARCHAR(255) DEFAULT '',
        cost DECIMAL(12,2) NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    if (!$conn->query($sql)) {
        send_json(['success' => false, 'message' => 'Could not prepare machine inventory table.'], 500);
    }
}

function seed_machine_inventory($conn) {
    $result = $conn->query('SELECT COUNT(*) AS cnt FROM machine_inventory');
    if (!$result) {
        send_json(['success' => false, 'message' => 'Could not read machine inventory count.'], 500);
    }

    $row = $result->fetch_assoc();
    if ((int) $row['cnt'] === 0) {
        $defaults = [
            [
                'rawMaterial' => 'Steel Sheet',
                'quantity' => 50,
                'unit' => 'kg',
                'machineType' => 'Helmet Sanitizing Vendo Machine',
                'usedFor' => 'Vendo Machine Body / Cabinet',
                'cost' => 120
            ],
            [
                'rawMaterial' => 'Lubricant Oil',
                'quantity' => 10,
                'unit' => 'Liters',
                'machineType' => 'Carwash Vendo Machine',
                'usedFor' => 'Motor and Moving Parts Maintenance',
                'cost' => 250
            ],
            [
                'rawMaterial' => 'Bolts',
                'quantity' => 200,
                'unit' => 'pcs',
                'machineType' => 'E-Loading and Bills Payment Vendo',
                'usedFor' => 'Machine Frame Assembly',
                'cost' => 5
            ]
        ];

        $stmt = $conn->prepare('INSERT INTO machine_inventory (raw_material, quantity, unit, machine_type, used_for, cost) VALUES (?, ?, ?, ?, ?, ?)');
        if (!$stmt) {
            send_json(['success' => false, 'message' => 'Could not prepare machine inventory insert statement.'], 500);
        }

        foreach ($defaults as $item) {
            $stmt->bind_param(
                'sisssd',
                $item['rawMaterial'],
                $item['quantity'],
                $item['unit'],
                $item['machineType'],
                $item['usedFor'],
                $item['cost']
            );
            if (!$stmt->execute()) {
                send_json(['success' => false, 'message' => 'Could not seed default machine inventory.'], 500);
            }
        }
    }
}

ensure_machine_inventory_table($conn);
seed_machine_inventory($conn);

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

if ($method === 'GET') {
    $result = $conn->query('SELECT id, raw_material, quantity, unit, machine_type, used_for, cost FROM machine_inventory ORDER BY id ASC');
    if (!$result) {
        send_json(['success' => false, 'message' => 'Could not load machine inventory.'], 500);
    }

    $inventory = [];
    while ($row = $result->fetch_assoc()) {
        $inventory[] = [
            'id' => (int) $row['id'],
            'rawMaterial' => $row['raw_material'],
            'quantity' => (int) $row['quantity'],
            'unit' => $row['unit'],
            'machineType' => $row['machine_type'],
            'usedFor' => $row['used_for'],
            'cost' => (float) $row['cost']
        ];
    }

    send_json(['success' => true, 'machineInventory' => $inventory]);
}

if ($method === 'POST' && $action === 'save') {
    $data = read_json_body();
    $items = isset($data['items']) && is_array($data['items']) ? $data['items'] : [];

    $conn->begin_transaction();
    try {
        if (!$conn->query('TRUNCATE TABLE machine_inventory')) {
            throw new Exception('Could not truncate machine inventory table.');
        }

        $stmt = $conn->prepare('INSERT INTO machine_inventory (raw_material, quantity, unit, machine_type, used_for, cost) VALUES (?, ?, ?, ?, ?, ?)');
        if (!$stmt) {
            throw new Exception('Could not prepare machine inventory insert statement.');
        }

        foreach ($items as $item) {
            $rawMaterial = trim($item['rawMaterial'] ?? '');
            $quantity = (int) ($item['quantity'] ?? 0);
            $unit = trim($item['unit'] ?? '');
            $machineType = trim($item['machineType'] ?? '');
            $usedFor = trim($item['usedFor'] ?? '');
            $cost = (float) ($item['cost'] ?? 0);

            $stmt->bind_param('sisssd', $rawMaterial, $quantity, $unit, $machineType, $usedFor, $cost);
            if (!$stmt->execute()) {
                throw new Exception('Could not save machine inventory row.');
            }
        }

        $conn->commit();
        send_json(['success' => true]);
    } catch (Exception $e) {
        $conn->rollback();
        send_json(['success' => false, 'message' => $e->getMessage()], 500);
    }
}

send_json(['success' => false, 'message' => 'Invalid request.'], 405);
