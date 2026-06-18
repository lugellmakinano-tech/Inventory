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

$conn->set_charset('utf8mb4');

// NOTE: Do NOT auto-create inventory_snapshots here.
// If the table is dropped, it should stay dropped unless you run an explicit migration/seed.


// Find latest snapshot group
$latestGroupRes = $conn->query('SELECT MAX(snapshot_group) AS max_group FROM inventory_snapshots');
$latestGroup = $latestGroupRes ? $latestGroupRes->fetch_assoc()['max_group'] : null;

// If no snapshots exist yet, compute from current table
$rows = [];
if (!$latestGroup) {
  $inv = $conn->query('SELECT raw_material, quantity, unit, machine_type, used_for, cost FROM machine_inventory');
  while ($r = $inv->fetch_assoc()) {
    $rows[] = [
      'rawMaterial' => $r['raw_material'],
      'quantity' => (int)$r['quantity'],
      'unit' => $r['unit'],
      'machineType' => $r['machine_type'],
      'usedFor' => $r['used_for'],
      'cost' => (float)$r['cost'],
    ];
  }
  $computed = compute_dashboard_from_items($rows);
  $computed['success'] = true;
  $computed['mode'] = 'current-only';
  send_json($computed);
}

// Latest items from snapshots
$latestStmt = $conn->prepare('SELECT raw_material, quantity, unit, machine_type, used_for, cost FROM inventory_snapshots WHERE snapshot_group = ?');
$latestStmt->bind_param('s', $latestGroup);
$latestStmt->execute();
$latestRes = $latestStmt->get_result();
while ($r = $latestRes->fetch_assoc()) {
  $rows[] = [
    'rawMaterial' => $r['raw_material'],
    'quantity' => (int)$r['quantity'],
    'unit' => $r['unit'],
    'machineType' => $r['machine_type'],
    'usedFor' => $r['used_for'],
    'cost' => (float)$r['cost'],
  ];
}

$computed = compute_dashboard_from_items($rows);

// Value over time: last 6 months (aggregated from snapshots by month)
$histRes = $conn->query("SELECT snapshot_group, raw_material, quantity, cost FROM inventory_snapshots WHERE snapshot_group >= (NOW() - INTERVAL 12 MONTH) ORDER BY snapshot_group ASC");
$byMonth = [];
if ($histRes) {
  while ($r = $histRes->fetch_assoc()) {
    $monthKey = date('Y-m', strtotime($r['snapshot_group']));
    if (!isset($byMonth[$monthKey])) $byMonth[$monthKey] = 0;
    $byMonth[$monthKey] += ((int)$r['quantity']) * ((float)$r['cost']);
  }
}

ksort($byMonth);
$last = array_slice($byMonth, -6, null, true);

$labels = [];
$values = [];
foreach ($last as $monthKey => $sum) {
  $dt = new DateTime($monthKey . '-01');
  $labels[] = $dt->format('M');
  $values[] = (float)$sum;
}

$computed['inventoryValueOverTime'] = [
  'labels' => $labels,
  'values' => $values
];

$computed['success'] = true;
$computed['mode'] = 'snapshots';
send_json($computed);

function compute_dashboard_from_items($rows) {
  $totalValue = 0.0;
  $totalQty = 0;

  $byCategoryQty = [];
  $status = [
    'in_stock' => 0,
    'low_stock' => 0,
    'out_of_stock' => 0,
  ];

  $top = [];

  foreach ($rows as $item) {
    $qty = (int)($item['quantity'] ?? 0);
    $cost = (float)($item['cost'] ?? 0);
    $val = $qty * $cost;

    $totalValue += $val;
    $totalQty += $qty;

    $cat = trim((string)($item['machineType'] ?? ''));
    if ($cat === '') $cat = 'Uncategorized';
    if (!isset($byCategoryQty[$cat])) $byCategoryQty[$cat] = 0;
    $byCategoryQty[$cat] += $qty;

    if ($qty === 0) $status['out_of_stock']++;
    else if ($qty <= 25) $status['low_stock']++;
    else $status['in_stock']++;

    $top[] = [
      'name' => (string)($item['rawMaterial'] ?? ''),
      'value' => (float)$val
    ];
  }

  arsort($byCategoryQty);
  $topCats = array_slice($byCategoryQty, 0, 5, true);
  $categoryLabels = array_keys($topCats);
  $categoryValues = array_values($topCats);

  usort($top, fn($a,$b) => $b['value'] <=> $a['value']);
  $top10 = array_slice($top, 0, 10);
  $topLabels = array_map(fn($x) => $x['name'], $top10);
  $topValues = array_map(fn($x) => (float)$x['value'], $top10);

  // Status chart expects 4 labels
  $onOrder = 0;

  return [
    'totalInventoryValue' => (float)$totalValue,
    'totalQuantity' => (int)$totalQty,
    'charts' => [
      'category' => [
        'labels' => $categoryLabels,
        'values' => $categoryValues,
      ],
      'status' => [
        'labels' => ['In Stock', 'Low Stock', 'Out of Stock', 'On Order'],
        'values' => [
          (int)$status['in_stock'],
          (int)$status['low_stock'],
          (int)$status['out_of_stock'],
          (int)$onOrder,
        ],
      ],
      'topItems' => [
        'labels' => $topLabels,
        'values' => $topValues,
      ],
    ],
    'inventoryMetrics' => [
      'lowStockCount' => (int)$status['low_stock'],
      'outOfStockCount' => (int)$status['out_of_stock'],
    ]
  ];
}


