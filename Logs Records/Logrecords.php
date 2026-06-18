<?php
session_start();
require_once __DIR__ . '/../Includes/auth.php';
requireLogin();
requireRole(['admin', 'owner']); // Admin and Owner can access logs
require_once __DIR__ . '/../config/db.php';

function ensure_activity_logs_table($conn) {
    $sql = "CREATE TABLE IF NOT EXISTS activity_logs (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user VARCHAR(255) NOT NULL,
        role VARCHAR(100) NOT NULL,
        action VARCHAR(200) NOT NULL,
        details TEXT,
        timestamp DATETIME NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    if (!$conn->query($sql)) {
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Could not prepare activity logs table.']);
        exit;
    }
}

// Handle API requests
// Accept both `request` (older) and `action` (used by Inventory page)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['request']) || isset($_POST['action']))) {
    header('Content-Type: application/json');
    
    $request = $_POST['request'] ?? ($_POST['action'] ?? '');
    
    if ($request === 'log_activity') {
        $user = $_POST['user'] ?? 'Unknown';
        $role = $_POST['role'] ?? 'User';
        $action = $_POST['action_type'] ?? 'SYSTEM_ACTION';
        $details = $_POST['details'] ?? '';
        $timestamp = date('Y-m-d H:i:s');
        
        ensure_activity_logs_table($conn);

        $stmt = $conn->prepare("INSERT INTO activity_logs (user, role, action, details, timestamp) VALUES (?, ?, ?, ?, ?)");
        $stmt->bind_param("sssss", $user, $role, $action, $details, $timestamp);
        
        if ($stmt->execute()) {
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['success' => false, 'error' => $stmt->error]);
        }
        $stmt->close();
        exit;
    }
    
    if ($request === 'get_logs') {
        ensure_activity_logs_table($conn);

        $result = $conn->query("SELECT * FROM activity_logs ORDER BY timestamp ASC");
        $logs = [];
        
        while ($row = $result->fetch_assoc()) {
            $logs[] = $row;
        }
        
        echo json_encode($logs);
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Log Records - Palag</title>
  <link rel="stylesheet" href="Log rec_stylesheet.css">
  <link rel="stylesheet" href="../admin-theme.css">
</head>
<body class="system-body">
  <script>
// Display current user
    async function initializeUserDisplay() {
      const user = <?php echo json_encode($_SESSION['loggedInUser'] ?? 'Admin'); ?>;
      const role = <?php echo json_encode($_SESSION['role'] ?? 'admin'); ?>;
      
      document.getElementById('currentUser').textContent = user || 'User';
      document.getElementById('currentRole').textContent = role ? role.toUpperCase() : 'User';
      
      // Load and display activity logs if the page has loaded
      if (document.getElementById('activityTableBody')) {
        await displayActivityLogs();
      }
    }

    // Handle logout
    function handleLogout() {
      window.location.href = '../Login/logout.php';
    }

    // Display activity logs
    let currentLogModule = 'all';
    let auditPage = 1;
    const AUDIT_LOGS_PER_PAGE = 6;
    let cachedAuditLogs = [];

    function getModuleFromLog(log) {
      const text = ((log.action || '') + ' ' + (log.details || '')).toUpperCase();

      if (text.includes('INVENTORY') || text.includes('STOCK') || text.includes('ITEM')) return 'inventory';
      if (text.includes('MACHINE')) return 'machines';
      if (text.includes('CUSTOMER')) return 'customers';
      if (text.includes('ORDER')) return 'orders';
      if (text.includes('LOGIN') || text.includes('LOGOUT')) return 'account';
      return 'system';
    }

    function getModuleLabel(module) {
      return {
        all: 'All',
        inventory: 'Inventory',
        machines: 'Machines',
        customers: 'Customers',
        orders: 'Orders',
        account: 'Account',
        system: 'System'
      }[module] || 'System';
    }

    function getLocalActivityLogs() {
      const localLogJson = localStorage.getItem('activityLog');
      if (!localLogJson) {
        return [];
      }

      try {
        const storedLogs = JSON.parse(localLogJson);
        if (!Array.isArray(storedLogs)) {
          return [];
        }

        return storedLogs.map(log => ({
          user: log.user || 'Unknown',
          role: log.role || 'User',
          action: log.action || 'SYSTEM_ACTION',
          details: log.details || '',
          timestamp: log.timestamp ? new Date(log.timestamp) : new Date()
        }));
      } catch (error) {
        console.error('Error parsing local activity log:', error);
        return [];
      }
    }

    function getActivityLogsFIFO() {
      const localLogs = getLocalActivityLogs();

      // Fetch logs from server
      return fetch('', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: 'action=get_logs'
      })
      .then(response => response.json())

      .then(serverLogs => {
        const normalizedServerLogs = Array.isArray(serverLogs) ? serverLogs.map(log => ({
          user: log.user || 'Unknown',
          role: log.role || 'User',
          action: log.action || 'SYSTEM_ACTION',
          details: log.details || '',
          timestamp: log.timestamp ? new Date(log.timestamp) : new Date()
        })) : [];

        const combinedLogs = normalizedServerLogs.concat(localLogs);
        return combinedLogs.sort((a, b) => a.timestamp - b.timestamp);
      })
      .catch(error => {
        console.error('Error fetching logs:', error);
        return localLogs.sort((a, b) => a.timestamp - b.timestamp);
      });
    }

    async function getFilteredLogs() {
      const searchInput = document.getElementById('searchInput');
      const searchValue = searchInput ? searchInput.value.toLowerCase() : '';

      const logs = await getActivityLogsFIFO();

      return logs.filter(function(log) {
        const module = getModuleFromLog(log);
        const matchesModule = currentLogModule === 'all' || module === currentLogModule;
        const matchesSearch = !searchValue || (
          String(log.user || '').toLowerCase().includes(searchValue) ||
          String(log.role || '').toLowerCase().includes(searchValue) ||
          String(log.action || '').toLowerCase().includes(searchValue) ||
          String(log.details || '').toLowerCase().includes(searchValue)
        );

        return matchesModule && matchesSearch;
      });
    }

    let logsPage = 1;
    const LOGS_PER_PAGE = 15;
    let _cachedLogs = [];

    function renderLogsPagination() {
      const total = _cachedLogs.length;
      const totalPages = Math.ceil(total / LOGS_PER_PAGE);
      let el = document.getElementById('logsPagination');
      if (!el) {
        el = document.createElement('div');
        el.id = 'logsPagination';
        el.style.cssText = 'display:flex;align-items:center;gap:6px;justify-content:flex-end;padding:10px 4px;flex-wrap:wrap;';
        const tbl = document.getElementById('activityTableBody');
        if (tbl) tbl.closest('table').after(el);
      }
      if (totalPages <= 1) { el.innerHTML = ''; return; }
      let html = '';
      html += '<button class="btn btn-soft-brand btn-sm rounded-pill px-3" onclick="goLogsPage(' + (logsPage-1) + ')" ' + (logsPage===1?'disabled':'') + '>&#8249; Prev</button>';
      for (let i = 1; i <= totalPages; i++) {
        html += '<button class="btn btn-sm rounded-pill px-3 ' + (i===logsPage?'btn-brand':'btn-soft-brand') + '" onclick="goLogsPage(' + i + ')">' + i + '</button>';
      }
      html += '<button class="btn btn-soft-brand btn-sm rounded-pill px-3" onclick="goLogsPage(' + (logsPage+1) + ')" ' + (logsPage===totalPages?'disabled':'') + '>Next &#8250;</button>';
      html += '<span style="font-size:0.82rem;color:#888;margin-left:4px;">Page ' + logsPage + ' of ' + totalPages + ' (' + total + ' records)</span>';
      el.innerHTML = html;
    }

    function goLogsPage(page) {
      const totalPages = Math.ceil(_cachedLogs.length / LOGS_PER_PAGE);
      if (page < 1 || page > totalPages) return;
      logsPage = page;
      renderLogsPage();
    }

    function renderLogsPage() {
      const activityTableBody = document.getElementById('activityTableBody');
      if (!activityTableBody) return;
      activityTableBody.innerHTML = '';
      if (_cachedLogs.length === 0) {
        const row = document.createElement('tr');
        row.innerHTML = '<td colspan="6" class="text-center text-muted">No activity logs yet</td>';
        activityTableBody.appendChild(row);
        renderLogsPagination();
        return;
      }
      const start = (logsPage - 1) * LOGS_PER_PAGE;
      const pageItems = _cachedLogs.slice(start, start + LOGS_PER_PAGE);
      pageItems.forEach(function(log, i) {
        const row = document.createElement('tr');
        const timestamp = new Date(log.timestamp);
        row.innerHTML =
          '<td>' + (start + i + 1) + '</td>' +
          '<td>' + escapeHtml(log.user || 'Unknown') + '</td>' +
          '<td>' + escapeHtml(String(log.role || 'User').toUpperCase()) + '</td>' +
          '<td>' + escapeHtml(log.action || 'SYSTEM_ACTION') + '</td>' +
          '<td>' + escapeHtml(log.details || 'No details provided') + '</td>' +
          '<td>' + timestamp.toLocaleString() + '</td>';
        activityTableBody.appendChild(row);
      });
      renderLogsPagination();
    }

    async function displayActivityLogs() {
      const activityLog = await getFilteredLogs();
      _cachedLogs = activityLog;
      logsPage = 1;
      renderLogsPage();
    }
    function renderAuditPagination() {
      let pagination = document.getElementById('auditPagination');
      if (!pagination) {
        pagination = document.createElement('div');
        pagination.id = 'auditPagination';
        pagination.className = 'pagination-bar';
        const logsContainer = document.getElementById('logsContainer');
        if (logsContainer) {
          logsContainer.after(pagination);
        }
      }
      if (!pagination) return;

      const totalPages = Math.ceil(cachedAuditLogs.length / AUDIT_LOGS_PER_PAGE);
      if (totalPages <= 1) {
        pagination.innerHTML = '';
        pagination.hidden = true;
        return;
      }

      pagination.hidden = false;

      let html = '';
      html += '<button type="button" class="btn btn-soft-brand btn-sm rounded-pill px-3" onclick="goAuditPage(' + (auditPage - 1) + ')" ' + (auditPage === 1 ? 'disabled' : '') + '>&#8249; Prev</button>';

      for (let i = 1; i <= totalPages; i++) {
        html += '<button type="button" class="btn btn-sm rounded-pill px-3 ' + (i === auditPage ? 'btn-brand' : 'btn-soft-brand') + '" onclick="goAuditPage(' + i + ')">' + i + '</button>';
      }

      html += '<button type="button" class="btn btn-soft-brand btn-sm rounded-pill px-3" onclick="goAuditPage(' + (auditPage + 1) + ')" ' + (auditPage === totalPages ? 'disabled' : '') + '>Next &#8250;</button>';
      html += '<span class="pagination-status">Page ' + auditPage + ' of ' + totalPages + ' (' + cachedAuditLogs.length + ' records)</span>';

      pagination.innerHTML = html;
    }

    function goAuditPage(page) {
      const totalPages = Math.ceil(cachedAuditLogs.length / AUDIT_LOGS_PER_PAGE);
      if (page < 1 || page > totalPages) return;

      auditPage = page;
      renderAuditPage();
    }

    function renderAuditPage() {
      const logsContainer = document.getElementById('logsContainer');
      if (!logsContainer) return;

      logsContainer.innerHTML = '';

      if (cachedAuditLogs.length === 0) {
        logsContainer.innerHTML = '<div class="archive-empty-state"><p>No logs found for this filter.</p></div>';
        renderAuditPagination();
        return;
      }

      let currentDate = '';
      let currentGroup = null;
      const start = (auditPage - 1) * AUDIT_LOGS_PER_PAGE;
      const pageLogs = cachedAuditLogs.slice(start, start + AUDIT_LOGS_PER_PAGE);

      pageLogs.forEach(function(log) {
        const timestamp = new Date(log.timestamp);
        const dateLabel = timestamp.toLocaleDateString(undefined, {
          year: 'numeric',
          month: 'long',
          day: 'numeric'
        });

        if (dateLabel !== currentDate) {
          currentDate = dateLabel;
          currentGroup = document.createElement('div');
          currentGroup.className = 'audit-group';
          currentGroup.innerHTML = '<div class="audit-date">' + escapeHtml(dateLabel) + '</div>';
          logsContainer.appendChild(currentGroup);
        }

        const module = getModuleFromLog(log);
        const entry = document.createElement('div');
        entry.className = 'audit-entry p-3';
        entry.dataset.action = log.action || '';
        entry.dataset.admin = log.user || '';
        entry.dataset.module = module;
        entry.innerHTML =
          '<div class="audit-entry-header mb-2">' +
            '<h3 class="h5 mb-0">' + escapeHtml(log.action || 'SYSTEM_ACTION') + '</h3>' +
            '<span class="action-badge badge-update">' + escapeHtml(getModuleLabel(module)) + '</span>' +
          '</div>' +
          '<p class="audit-meta mb-2">User: ' + escapeHtml(log.user || 'Unknown') +
            ' | Role: ' + escapeHtml(String(log.role || 'User').toUpperCase()) +
            ' | ' + escapeHtml(timestamp.toLocaleTimeString()) + '</p>' +
          '<p class="mb-3 text-secondary">' + escapeHtml(log.details || 'No details provided') + '</p>' +
          '<div class="detail-box">' +
            '<strong>Module:</strong> ' + escapeHtml(getModuleLabel(module)) + ' | ' +
            '<strong>Order:</strong> FIFO | ' +
            '<strong>Timestamp:</strong> ' + escapeHtml(timestamp.toLocaleString()) +
          '</div>';

        currentGroup.appendChild(entry);
      });

      renderAuditPagination();
    }

    async function displayAuditStream(resetPage = true) {
      cachedAuditLogs = await getFilteredLogs();
      if (resetPage) {
        auditPage = 1;
      }
      renderAuditPage();
    }

    async function updateLogMetrics() {
      const logs = await getActivityLogsFIFO();
      const today = new Date().toDateString();
      const month = new Date().getMonth();
      const year = new Date().getFullYear();

      const todaysLogs = logs.filter(function(log) {
        return new Date(log.timestamp).toDateString() === today;
      }).length;

      const monthLogs = logs.filter(function(log) {
        const timestamp = new Date(log.timestamp);
        return timestamp.getMonth() === month && timestamp.getFullYear() === year;
      }).length;

      const lastLog = logs[logs.length - 1];
      const lastAction = lastLog ? new Date(lastLog.timestamp).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) : 'None';

      document.getElementById('totalLogsMetric').textContent = logs.length;
      document.getElementById('todayLogsMetric').textContent = todaysLogs;
      document.getElementById('monthLogsMetric').textContent = monthLogs;
      document.getElementById('lastActionMetric').textContent = lastAction;
    }

    async function renderLogs() {
      await displayAuditStream();
      await displayActivityLogs();
      updateLogMetrics();
    }

    async function setLogModule(module, button) {
      currentLogModule = module;
      document.querySelectorAll('.log-module-btn').forEach(function(btn) {
        btn.classList.remove('btn-brand');
        btn.classList.add('btn-soft-brand');
      });
      if (button) {
        button.classList.remove('btn-soft-brand');
        button.classList.add('btn-brand');
      }
      await renderLogs();
    }

    function escapeHtml(value) {
      return String(value).replace(/[&<>"']/g, function(char) {
        return {
          '&': '&amp;',
          '<': '&lt;',
          '>': '&gt;',
          '"': '&quot;',
          "'": '&#39;'
        }[char];
      });
    }

    // Initialize on page load
    window.addEventListener('DOMContentLoaded', async function() {
      await initializeUserDisplay();
      await renderLogs();
    });

    // Update logs when activity happens on other pages
    window.addEventListener('storage', async function() {
      await renderLogs();
    });
  </script>
  <div class="container-fluid">
    <div class="row g-0 min-vh-100">
      <aside class="col-12 col-xl-3 col-xxl-2 sidebar-panel">
        <div class="sidebar-shell d-flex flex-column p-3 p-lg-4 gap-4">
          <div class="sidebar-brand logo-only"><img src="../Login/palag-logo-transparent-v2.png" alt="The Palag Group Inc. logo" class="brand-logo"></div>

          <div>
            <div class="sidebar-label">Navigation</div>
            <nav class="d-grid gap-2">
              <a href="../Dashboard/Dashboard.php" class="sidebar-link">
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
              <a href="../Logs Records/Logrecords.php" class="sidebar-link active">
                <span class="sidebar-link-title">Log Records</span>
                <small>Audit trail and admin actions</small>
              </a>
            </nav>
          </div>
          <div class="border-top pt-3">
            <div class="sidebar-label mb-2">Logged In As</div>
            <div class="d-flex gap-2 align-items-center">
              <div class="flex-grow-1">
                <p class="mb-1 fw-semibold" id="currentUser">Admin</p>
                <small class="text-secondary" id="currentRole">admin</small>
              </div>
            </div>
            <button type="button" class="btn btn-soft-danger btn-sm w-100 mt-3 rounded-pill" onclick="handleLogout()">Log Out</button>
          </div>
          </div>
        </aside>

      <main class="col-12 col-xl-9 col-xxl-10 main-panel">
        <div class="d-flex flex-column gap-4">
          <section class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-start gap-3">
            <div class="page-title">
              <h2>Log Records</h2>
              <p>Review system actions, account activity, and record changes for management, support, and audit use.</p>
            </div>
          </section>

          <section class="row g-4">
            <div class="col-12">
              <article class="card hero-card surface-card h-100">
                <div class="card-body p-4 p-lg-5">
                  <h3 class="h4 mb-3">Activity Summary</h3>
                  <p class="mb-4">Track who changed what, when it happened, and which module was affected before producing a management report.</p>

                  <div class="row g-3">
                    <div class="col-12 col-md-3">
                      <div class="metric-tile">
                        <span class="metric-label">Total Logs</span>
                        <strong class="metric-value" id="totalLogsMetric">0</strong>
                      </div>
                    </div>
                    <div class="col-12 col-md-3">
                      <div class="metric-tile">
                        <span class="metric-label">Today's Activity</span>
                        <strong class="metric-value" id="todayLogsMetric">0</strong>
                      </div>
                    </div>
                    <div class="col-12 col-md-3">
                      <div class="metric-tile">
                        <span class="metric-label">This Month</span>
                        <strong class="metric-value" id="monthLogsMetric">0</strong>
                      </div>
                    </div>
                    <div class="col-12 col-md-3">
                      <div class="metric-tile">
                        <span class="metric-label">Last Action</span>
                        <strong class="metric-value" id="lastActionMetric">None</strong>
                      </div>
                    </div>
                  </div>
                </div>
              </article>
            </div>
          </section>

          <section class="row g-4">
            <div class="col-12">
              <article class="card surface-card h-100">
                <div class="card-body p-4">
                  <div class="card-title-row mb-4">
                    <div>
                      <h3 class="section-heading">Audit Stream</h3>
                      <p class="section-subtitle">System actions grouped by date in first-in, first-out order.</p>
                    </div>
                    <div class="d-flex flex-wrap gap-2 responsive-stack log-filters">
                      <button type="button" class="btn btn-brand btn-sm rounded-pill log-module-btn" onclick="setLogModule('all', this)">All</button>
                      <button type="button" class="btn btn-soft-brand btn-sm rounded-pill log-module-btn" onclick="setLogModule('inventory', this)">Inventory</button>
                      <button type="button" class="btn btn-soft-brand btn-sm rounded-pill log-module-btn" onclick="setLogModule('machines', this)">Machines</button>
                      <button type="button" class="btn btn-soft-brand btn-sm rounded-pill log-module-btn" onclick="setLogModule('customers', this)">Customers</button>
                      <button type="button" class="btn btn-soft-brand btn-sm rounded-pill log-module-btn" onclick="setLogModule('orders', this)">Orders</button>
                      <button type="button" class="btn btn-soft-brand btn-sm rounded-pill log-module-btn" onclick="setLogModule('account', this)">Account</button>
                      <input type="search" id="searchInput" class="form-control table-editor" placeholder="Search logs" oninput="(async () => await renderLogs())()">
                      <button type="button" class="btn btn-brand rounded-pill px-4" onclick="exportLogs()">Export CSV</button>
                    </div>
                  </div>
                  <div id="logsContainer" class="audit-stream">
                    <div class="audit-group">
                      <div class="audit-date">Today - April 22, 2026</div>

                      <div class="audit-entry p-3" data-action="update" data-admin="Maria Santos">
                        <div class="audit-entry-header mb-2">
                          <h3 class="h5 mb-0">Inventory Record Updated</h3>
                        </div>
                        <p class="audit-meta mb-2">Admin: Maria Santos | 9:15 AM</p>
                        <p class="mb-3 text-secondary">The admin updated the stock quantity for Hydraulic Pump Model HX-22.</p>
                        <div class="detail-box">
                          <strong>Module:</strong> Inventory |
                          <strong>Item:</strong> Hydraulic Pump Model HX-22 |
                          <strong>Change:</strong> 12 to 18 units
                        </div>
                      </div>

                      <div class="audit-entry p-3" data-action="update" data-admin="John Reyes">
                        <div class="audit-entry-header mb-2">
                          <h3 class="h5 mb-0">Machine Status Changed</h3>
                        </div>
                        <p class="audit-meta mb-2">Admin: John Reyes | 3:40 PM</p>
                        <p class="mb-3 text-secondary">The admin changed Machine Unit 05 status to Operational.</p>
                        <div class="detail-box">
                          <strong>Module:</strong> Machines |
                          <strong>Device:</strong> Drill Press |
                          <strong>Change:</strong> Under Repair to Operational
                        </div>
                      </div>

                      <div class="audit-entry p-3" data-action="login" data-admin="Maria Santos">
                        <div class="audit-entry-header mb-2">
                          <h3 class="h5 mb-0">User Login</h3>
                        </div>
                        <p class="audit-meta mb-2">User: Admin Maria | 8:58 AM</p>
                        <p class="mb-3 text-secondary">Logged into the system from the main office workstation.</p>
                        <div class="detail-box">
                          <strong>Session:</strong> Active |
                          <strong>Location:</strong> Office Workstation
                        </div>
                      </div>
                    </div>

                    <div class="audit-group">
                      <div class="audit-date">Yesterday - April 21, 2026</div>

                      <div class="audit-entry p-3" data-action="update" data-admin="Angela Cruz">
                        <div class="audit-entry-header mb-2">
                          <h3 class="h5 mb-0">Customer Information Edited</h3>
                        </div>
                        <p class="audit-meta mb-2">Admin: Angela Cruz | 1:05 PM</p>
                        <p class="mb-3 text-secondary">The admin revised the contact and address details for customer Roberto Lim.</p>
                        <div class="detail-box">
                          <strong>Module:</strong> Customers |
                          <strong>Customer:</strong> Roberto Lim |
                          <strong>Fields Changed:</strong> Phone, Address
                        </div>
                      </div>

                      <div class="audit-entry p-3" data-action="archive" data-admin="Angela Cruz">
                        <div class="audit-entry-header mb-2">
                          <h3 class="h5 mb-0">Record Archive Action</h3>
                        </div>
                        <p class="audit-meta mb-2">User: Admin Angela | 4:50 PM</p>
                        <p class="mb-3 text-secondary">Archived an inactive customer account after verification and approval.</p>
                        <div class="detail-box">
                          <strong>Module:</strong> Customers |
                          <strong>Action:</strong> Archive Customer Record |
                          <strong>Reason:</strong> Inactive Account
                        </div>
                      </div>
                    </div>

                    <div class="audit-group">
                      <div class="audit-date">April 20, 2026</div>

                      <div class="audit-entry p-3" data-action="create" data-admin="Maria Santos">
                        <div class="audit-entry-header mb-2">
                          <h3 class="h5 mb-0">New Machine Added</h3>
                        </div>
                        <p class="audit-meta mb-2">Admin: Maria Santos | 10:30 AM</p>
                        <p class="mb-3 text-secondary">A new milling machine was added to the inventory system.</p>
                        <div class="detail-box">
                          <strong>Module:</strong> Machines |
                          <strong>Device:</strong> Milling Machine |
                          <strong>Status:</strong> Pending
                        </div>
                      </div>

                      <div class="audit-entry p-3" data-action="archived" data-admin="John Reyes">
                        <div class="audit-entry-header mb-2">
                          <h3 class="h5 mb-0">Inventory Item Removed</h3>
                        </div>
                        <p class="audit-meta mb-2">Admin: John Reyes | 2:15 PM</p>
                        <p class="mb-3 text-secondary">Removed an obsolete inventory item from the system.</p>
                        <div class="detail-box">
                          <strong>Module:</strong> Inventory |
                          <strong>Item:</strong> Old Bolts Batch #2021 |
                          <strong>Qty Archived:</strong> 0 units
                        </div>
                      </div>
                    </div>
                  </div>
                </div>
              </article>
            </div>
          </section>

          <section class="row g-4">
            <div class="col-12">
              <article class="card surface-card h-100">
                <div class="card-body p-4">
                  <div class="card-title-row mb-4">
                    <div>
                      <h3 class="section-heading">System Activity Log</h3>
                      <p class="section-subtitle">Complete record of all user actions and system operations.</p>
                    </div>
                  </div>
                  <div class="table-responsive table-shell">
                    <table class="table align-middle">
                      <thead>
                        <tr>
                          <th>#</th>
                          <th>User</th>
                          <th>Role</th>
                          <th>Action</th>
                          <th>Details</th>
                          <th>Timestamp</th>
                        </tr>
                      </thead>
                      <tbody id="activityTableBody">
                        <tr>
                          <td colspan="6" class="text-center text-muted">Loading activity logs...</td>
                        </tr>
                      </tbody>
                    </table>
                  </div>
                </div>
              </article>
            </div>
          </section>
        </div>
      </main>
    </div>
  </div>

  <script>
    function filterLogs() {
      renderLogs();
    }

    function exportLogs() {
      const visibleEntries = document.querySelectorAll('.audit-entry:not([style*="display: none"])');
      let csv = 'Date,Action,Admin,Title,Description\n';

      visibleEntries.forEach(function(entry) {
        const date = entry.closest('.audit-group').querySelector('.audit-date').textContent.trim();
        const action = entry.getAttribute('data-action');
        const admin = entry.getAttribute('data-admin');
        const title = entry.querySelector('h3').textContent.trim();
        const description = entry.querySelector('p.text-secondary').textContent.trim();
        csv += '"' + date + '","' + action + '","' + admin + '","' + title + '","' + description + '"\n';
      });

      const blob = new Blob([csv], { type: 'text/csv' });
      const url = window.URL.createObjectURL(blob);
      const link = document.createElement('a');
      link.href = url;
      link.download = 'logs_' + new Date().toISOString().split('T')[0] + '.csv';
      link.click();
      window.URL.revokeObjectURL(url);
    }
  </script>
</body>
</html>








