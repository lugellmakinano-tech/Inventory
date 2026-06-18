<?php
session_start();
require_once "../includes/auth.php";

requireLogin(); // must be logged in


$conn = new mysqli("localhost", "root", "", "mywebsite");

if ($conn->connect_error) {
    die("Database connection failed: " . $conn->connect_error);
}

$conn->set_charset("utf8mb4");

if (!isset($_SESSION['loggedInUser'])) {
    header("Location: ../Login/login.php");
    exit();
}

$activeCustomers = 0;

$profilesTableExists = $conn->query("SHOW TABLES LIKE 'customer_profiles'")->num_rows > 0;
if ($profilesTableExists) {
    $countSql = "SELECT COUNT(*) AS total FROM client_accounts c
        LEFT JOIN customer_profiles p ON p.client_id = c.id
        WHERE COALESCE(p.deleted, 0) = 0
          AND COALESCE(p.archived, 0) = 0";
} else {
    $countSql = "SELECT COUNT(*) AS total FROM client_accounts";
}
$result = $conn->query($countSql);
if ($result) {
    $row = $result->fetch_assoc();
    $activeCustomers = $row['total'];
}

// Machine Sales Performance - real data from orders
$machines = [
    'Helmet Sanitizing Vendo Machine',
    'Carwash Vendo Machine - Minute to Clean It',
    'E-Loading and Bills Payment Vendo',
    'Snack Vendo Machine - Drinks Vendo Machine',
];

$machineLabels = [
    'Helmet Sanitizing Vendo Machine',
    'Carwash Vendo Machine',
    'E-Loading and Bills Payment Vendo',
    'Snack Vendo Machine / Drinks Vendo Machine',
];

$machineSales = [];
$ordersTableExists = $conn->query("SHOW TABLES LIKE 'orders'")->num_rows > 0;

foreach ($machines as $machine) {
    $qty = 0;
    if ($ordersTableExists) {
        $stmt = $conn->prepare("SELECT COALESCE(SUM(quantity), 0) AS total FROM orders WHERE product_name LIKE ? AND status IN ('Completed', 'To Ship', 'To Receive', 'Processing') AND archived = 0");
        $like = '%' . $machine . '%';
        $stmt->bind_param("s", $like);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_assoc();
        $qty = (int)($res['total'] ?? 0);
        $stmt->close();
    }
    $machineSales[] = $qty;
}

$maxSales = max(array_merge($machineSales, [1])); // avoid division by zero

// Total orders count
$totalOrders = 0;
if ($ordersTableExists) {
    $res = $conn->query("SELECT COUNT(*) AS total FROM orders WHERE archived = 0");
    if ($res) $totalOrders = (int)$res->fetch_assoc()['total'];
}

?>




<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Palag Dashboard</title>
  <link rel="stylesheet" href="Db_stylesheet.css">
  <link rel="stylesheet" href="../admin-theme.css">
  <style>
    .dashboard-metric-link{
      display: block;
      text-decoration: none;
      height: 100%;
      border-radius: inherit;
      position: relative;
      overflow: hidden;
    }
    .dashboard-metric-link:hover,
    .dashboard-metric-link:focus-visible{
      border: 1px solid rgba(215, 183, 116, 0.55);
      box-shadow: 0 0 0 2px rgba(215, 183, 116, 0.18), 0 18px 55px rgba(215, 183, 116, 0.08);
    }
    .dashboard-metric-link:hover .card-body,
    .dashboard-metric-link:focus-visible .card-body{
      transform: translateY(-1px);
      transition: transform 0.2s ease;
    }

    .stat-card-link:hover,
    .stat-card-link:focus-visible{
      border: 1px solid rgba(215, 183, 116, 0.55);
      box-shadow: 0 0 0 2px rgba(215, 183, 116, 0.18), 0 18px 55px rgba(215, 183, 116, 0.08);
    }

    .stat-card-link:hover .card-body,
    .stat-card-link:focus-visible .card-body{
      transform: translateY(-1px);
      transition: transform 0.2s ease;
    }

  </style>

</head>
<body class="system-body">
  <script>
    
       // Handle logout
function handleLogout() {
    window.location.href = '../Login/logout.php';
}

function getRoleLabel(role) {
  if (!role) return 'Admin';
  if (String(role).toLowerCase() === 'owner') return 'Owner';
  return 'Admin';
}



  </script>

  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>

  <div class="container-fluid">
    <div class="row g-0 min-vh-100">
      <aside class="col-12 col-xl-3 col-xxl-2 sidebar-panel">
        <div class="sidebar-shell d-flex flex-column p-3 p-lg-4 gap-4">
          <div class="sidebar-brand logo-only">
            <img src="../Login/palag-logo-transparent-v2.png" alt="The Palag Group Inc. logo" class="brand-logo">
          </div>

          <div>
            <div class="sidebar-label">Navigation</div>
            <nav class="d-grid gap-2">
              <a href="./Dashboard.php" class="sidebar-link active">
                <span class="sidebar-link-title">Dashboard</span>
                <small>System overview and activity summary</small>
              </a>
              <a href="../Inventory/Inventory.php" class="sidebar-link">
                <span class="sidebar-link-title">Inventory</span>
                <small>Products, quantities, and stock actions</small>
              </a>
              <a href="../Customer/Customer.php" class="sidebar-link">
                <span class="sidebar-link-title">Customers</span>
                <small>Client records and purchase details</small>
              </a>
              <a href="../Orders/Orders.php" class="sidebar-link">
                <span class="sidebar-link-title">Orders</span>
                <small>Customer orders and transaction history</small>
              </a>
              <a href="../Logs Records/Logrecords.php" class="sidebar-link">
                <span class="sidebar-link-title">Log Records</span>
                <small>Audit trail and admin actions</small>
              </a>
            </nav>
          </div>

          <div>
            <div class="sidebar-label mb-2">Logged In As</div>
            <div class="d-flex gap-2 align-items-center">
              <div class="flex-grow-1">
                <p class="mb-1 fw-semibold">
                <?php echo $_SESSION['loggedInUser']; ?>
                </p>

               <small class="text-secondary">
               <?php echo htmlspecialchars(strtoupper($_SESSION['role'] ?? 'admin')); ?>
               </small>
              </div>
            </div>
          </div>

          <div class="sidebar-logout mt-auto">
            <button type="button" class="btn btn-soft-danger btn-sm w-100 mt-3 rounded-pill" onclick="handleLogout()">Log Out</button>
          </div>
        </div>
      </aside>

      <main class="col-12 col-xl-9 col-xxl-10 main-panel">
        <div class="d-flex flex-column gap-4">
          <section class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-start gap-3">
            <div class="page-title">
              <h2>Operations Dashboard</h2>
              <p>Get a quick view of inventory health, machine readiness, customer activity, and recent system changes.</p>
            </div>
          </section>

          <section class="row row-cols-1 row-cols-md-2 row-cols-xl-4 g-4">
            <div class="col">
              <article class="card surface-card stat-card h-100">
                <a href="../Inventory/Inventory.php#low-stock-items" class="stat-card-link" aria-label="Go to Low Stock Items">
                  <div class="card-body p-4">
                    <p class="stat-label">Inventory Alerts</p>
                    <strong class="stat-value" data-metric="inventory-alerts">0</strong>
                    <div class="delta-pill warning">Low stock items</div>
                  </div>
                </a>
              </article>
            </div>

            <div class="col">
              <article class="card surface-card stat-card h-100">
                <a href="../Inventory/Inventory.php#top-machine-sales" class="stat-card-link" aria-label="Go to Available Machine List">
                  <div class="card-body p-4">
                    <p class="stat-label">Machines Ready</p>
                    <strong class="stat-value" data-metric="machines-ready">0</strong>
                    <div class="delta-pill success">Deployment cleared</div>
                  </div>
                </a>
              </article>
            </div>

            <div class="col">
              <article class="card surface-card stat-card h-100">
                <a href="../Customer/Customer.php" class="dashboard-metric-link" aria-label="Go to Customer">
                  <div class="card-body p-4">
                    <p class="stat-label">Active Customers</p>
                    <strong class="stat-value" data-metric="active-customers">
                      <?php echo htmlspecialchars($activeCustomers, ENT_QUOTES, 'UTF-8'); ?>
                    </strong>
                    <div class="delta-pill success">Current records</div>

                  </div>
                </a>
              </article>
            </div>

            <div class="col">
              <article class="card surface-card stat-card h-100">
                <a href="../Orders/Orders.php" class="dashboard-metric-link" aria-label="Go to Orders">
                  <div class="card-body p-4">
                    <p class="stat-label">Total Orders</p>
                    <strong class="stat-value" data-metric="total-orders"><?php echo number_format($totalOrders); ?></strong>
                    <div class="delta-pill info">Transaction history</div>

                  </div>
                </a>
              </article>
            </div>
          </section>

          <section class="row g-4">
            <div class="col-12">
              <article class="card surface-card h-100">
                <div class="card-body p-4 p-lg-5">
                  <div class="card-title-row">
                    <h3 class="h4 mb-0">Machine Sales Performance</h3>
                    <span class="page-chip">All Time</span>
                  </div>
                  <p class="mb-4 text-secondary">Units sold per machine (completed &amp; active orders)</p>
                  <div class="dashboard-chart">
                    <?php foreach ($machineLabels as $i => $label):
                        $qty = $machineSales[$i];
                        $pct = $maxSales > 0 ? round(($qty / $maxSales) * 100) : 0;
                    ?>
                    <div class="bar-item">
                      <span class="bar-label"><?php echo htmlspecialchars($label); ?></span>
                      <div class="bar-track"><div class="bar-fill" style="--bar-width: <?php echo $pct; ?>%;"></div></div>
                      <span class="bar-value"><?php echo number_format($qty); ?> unit<?php echo $qty !== 1 ? 's' : ''; ?></span>
                    </div>
                    <?php endforeach; ?>
                  </div>
                </div>
              </article>
            </div>
          </section>




          <!-- Charts Row 1 -->
          <section class="row g-4">
            <div class="col-12 col-lg-6">
              <article class="card surface-card h-100">
                <div class="card-body p-4">
                  <h4 class="section-heading mb-3">Inventory Value Over Time</h4>
                  <div style="position: relative; height: 280px;">
                    <canvas id="inventoryValueChart"></canvas>
                  </div>
                </div>
              </article>
            </div>
            <div class="col-12 col-lg-6">
              <article class="card surface-card h-100">
                <div class="card-body p-4">
                  <h4 class="section-heading mb-3">Stock by Category</h4>
                  <div style="position: relative; height: 280px;">
                    <canvas id="categoryChart"></canvas>
                  </div>
                </div>
              </article>
            </div>
          </section>
          <!-- Charts Row 2 -->
          <section class="row g-4">
            <div class="col-12 col-lg-6">
              <article class="card surface-card h-100">
                <div class="card-body p-4">
                  <h4 class="section-heading mb-3">Stock Status Summary</h4>
                  <div style="position: relative; height: 280px;">
                    <canvas id="statusChart"></canvas>
                  </div>
                </div>
              </article>
            </div>
            <div class="col-12 col-lg-6">
              <article class="card surface-card h-100">
                <div class="card-body p-4">
                  <h4 class="section-heading mb-3">Top 10 Items by Inventory Value</h4>
                  <div style="position: relative; height: 280px;">
                    <canvas id="topItemsChart"></canvas>
                  </div>
                </div>
              </article>
            </div>
          </section>
        </div>
      </main>
    </div>
  </div>
</body>
  <script>
    const colors = {
      primary: '#4fd5f0',
      success: '#57c49d',
      warning: '#f4b84e',
      danger: '#e9726d',
      info: '#2f5f9d',
      dark: '#070912'
    };

    const inventoryValueCtx = document.getElementById('inventoryValueChart')?.getContext('2d');
    const categoryCtx = document.getElementById('categoryChart')?.getContext('2d');
    const statusCtx = document.getElementById('statusChart')?.getContext('2d');
    const topItemsCtx = document.getElementById('topItemsChart')?.getContext('2d');

    let inventoryValueChart, categoryChart, statusChart, topItemsChart;

    if (inventoryValueCtx) {
      inventoryValueChart = new Chart(inventoryValueCtx, {
        type: 'line',
        data: { labels: [], datasets: [{ label: 'Inventory Value', data: [], borderColor: colors.primary, backgroundColor: 'rgba(79, 213, 240, 0.1)', borderWidth: 3, fill: true, tension: 0.4, pointRadius: 5, pointBackgroundColor: colors.primary }] },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { ticks: { color: '#b9c2d9', callback: (v) => '₱' + (v/1000000).toFixed(1) + 'M' }, grid: { color: 'rgba(79, 213, 240, 0.1)' } }, x: { ticks: { color: '#b9c2d9' }, grid: { display: false } } } }
      });
    }

    if (categoryCtx) {
      categoryChart = new Chart(categoryCtx, {
        type: 'doughnut',
        data: { labels: [], datasets: [{ data: [], backgroundColor: [colors.primary, colors.success, colors.warning, colors.danger, colors.info] }] },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { labels: { color: '#b9c2d9' } } } }
      });
    }

    if (statusCtx) {
      statusChart = new Chart(statusCtx, {
        type: 'doughnut',
        data: { labels: [], datasets: [{ data: [], backgroundColor: [colors.success, colors.warning, colors.danger, colors.info] }] },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { labels: { color: '#b9c2d9' } } } }
      });
    }

    if (topItemsCtx) {
      topItemsChart = new Chart(topItemsCtx, {
        type: 'bar',
        data: { labels: [], datasets: [{ label: 'Value', data: [], backgroundColor: colors.primary }] },
        options: { indexAxis: 'y', responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { x: { ticks: { color: '#b9c2d9', callback: (v) => '₱' + (v/1000000).toFixed(1) + 'M' }, grid: { color: 'rgba(79, 213, 240, 0.1)' } }, y: { ticks: { color: '#b9c2d9' }, grid: { display: false } } } }
      });
    }

    async function loadInventoryCharts() {
      try {
        const res = await fetch('../api/inventory_dashboard.php');
        const payload = await res.json();
        if (!res.ok || !payload.success) throw new Error(payload.message || 'Failed to load inventory dashboard data');

        if (inventoryValueChart) {
          const time = payload.inventoryValueOverTime || { labels: [], values: [] };
          inventoryValueChart.data.labels = time.labels;
          inventoryValueChart.data.datasets[0].data = time.values;
          inventoryValueChart.update();
        }

        if (categoryChart) {
          const cat = payload.charts?.category || { labels: [], values: [] };
          categoryChart.data.labels = cat.labels;
          categoryChart.data.datasets[0].data = cat.values;
          categoryChart.update();
        }

        if (statusChart) {
          const st = payload.charts?.status || { labels: [], values: [] };
          statusChart.data.labels = st.labels;
          statusChart.data.datasets[0].data = st.values;
          statusChart.update();
        }

        if (topItemsChart) {
          const top = payload.charts?.topItems || { labels: [], values: [] };
          topItemsChart.data.labels = top.labels;
          topItemsChart.data.datasets[0].data = top.values;
          topItemsChart.update();
        }

        // Metrics
        const lowStockCount = payload.inventoryMetrics?.lowStockCount ?? 0;
        const lowEl = document.querySelector('[data-metric="inventory-alerts"]');
        if (lowEl) lowEl.textContent = lowStockCount;
      } catch (e) {
        console.error('Inventory dashboard charts failed:', e);
      }
    }

    document.addEventListener('DOMContentLoaded', loadInventoryCharts);
  </script>
</body>
</html>



