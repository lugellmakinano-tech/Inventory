<?php
session_start();
require_once __DIR__ . '/../Includes/auth.php';
requireLogin();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Orders - Palag</title>
  <link rel="stylesheet" href="Ord_stylesheet.css">
  <link rel="stylesheet" href="../admin-theme.css">
</head>
<body class="system-body">
  <script>
    // Display current user
    function initializeUserDisplay() {
      const user = <?php echo json_encode($_SESSION['loggedInUser'] ?? 'Admin'); ?>;
      const role = <?php echo json_encode($_SESSION['role'] ?? 'admin'); ?>;
      
      document.getElementById('currentUser').textContent = user || 'User';
      document.getElementById('currentRole').textContent = role ? role.toUpperCase() : 'User';
    }

    // Handle logout
    function handleLogout() {
      window.location.href = '../Login/logout.php';
    }

    // Log activity helper (DB)
    function logActivity(action, details = '') {
      const user = <?php echo json_encode($_SESSION['loggedInUser'] ?? 'Admin'); ?>;
      const role = <?php echo json_encode($_SESSION['role'] ?? 'admin'); ?>;

      fetch('../Logs Records/Logrecords.php', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: new URLSearchParams({
          action: 'log_activity',
          action_type: action,
          details: details,
          user: user,
          role: role
        })
      }).catch(error => console.error('Error logging activity:', error));
    }

    // Orders data management
    function initializeOrdersData() {
      if (!localStorage.getItem('orders')) {
        localStorage.setItem('orders', JSON.stringify([]));
      }
    }

    function addOrder(order) {
      const orders = JSON.parse(localStorage.getItem('orders') || '[]');
      order.id = Date.now();
      orders.push(order);
      localStorage.setItem('orders', JSON.stringify(orders));
      window.dispatchEvent(new Event('storage'));
    }

    function getOrders() {
      return JSON.parse(localStorage.getItem('orders') || '[]');
    }

    // Initialize on page load
    window.addEventListener('DOMContentLoaded', function() {
      initializeOrdersData();
      initializeUserDisplay();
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
              <a href="./Orders.php" class="sidebar-link active">
                <span class="sidebar-link-title">Orders</span>
                <small>Customer orders and transaction history</small>
              </a>
              <a href="../Logs Records/Logrecords.php" class="sidebar-link">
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
          <!-- Page Header -->
          <section class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-start gap-3">
            <div class="page-title">
              <h2>Customer Orders</h2>
              <p>Track and manage all orders from your customers.</p>
            </div>
          </section>

          <!-- Stats Cards -->
          <section class="row row-cols-1 row-cols-md-2 row-cols-xl-4 g-4">
            <div class="col">
              <article class="card surface-card stat-card h-100">
                <div class="card-body p-4">
                  <p class="stat-label">Total Orders</p>
                  <strong class="stat-value" id="totalOrders">0</strong>
                  <div class="delta-pill info">All time</div>
                </div>
              </article>
            </div>
            <div class="col">
              <article class="card surface-card stat-card h-100">
                <div class="card-body p-4">
                  <p class="stat-label">Pending Orders</p>
                  <strong class="stat-value" id="pendingOrders">0</strong>
                  <div class="delta-pill warning">Need attention</div>
                </div>
              </article>
            </div>
            <div class="col">
              <article class="card surface-card stat-card h-100">
                <div class="card-body p-4">
                  <p class="stat-label">Completed Orders</p>
                  <strong class="stat-value" id="completedOrders">0</strong>
                  <div class="delta-pill success">Successfully delivered</div>
                </div>
              </article>
            </div>
            <div class="col">
              <article class="card surface-card stat-card h-100">
                <div class="card-body p-4">
                  <p class="stat-label">Archived Orders</p>
                  <strong class="stat-value" id="archivedOrders">0</strong>
                  <div class="delta-pill warning">Stored records</div>
                </div>
              </article>
            </div>
          </section>

          <!-- Search & Filter -->
          <section class="row g-4">
            <div class="col-12 col-md-6">
              <input 
                type="text" 
                class="form-control" 
                id="searchInput" 
                placeholder="Search by customer name or email..."
              >
            </div>
            <div class="col-12 col-md-6">
              <select class="form-control" id="filterStatus">
                <option value="">All Status</option>
                <option value="Pending">Pending</option>
                <option value="Processing">Processing</option>
                <option value="Completed">Completed</option>
                <option value="Cancelled">Cancelled</option>
              </select>
            </div>
            <div class="col-12">
              <button type="button" class="btn btn-soft-warning rounded-pill px-4" onclick="showOrdersArchive()">View Archive</button>
            </div>
          </section>

          <!-- Orders List -->
          <section class="row g-4">
            <div class="col-12">
              <div id="ordersContainer" class="orders-container">
                <div class="empty-state">
                  <p>ðŸ“¦ No orders yet</p>
                  <small>Orders from customers will appear here</small>
                </div>
              </div>
            </div>
          </section>
        </div>
      </main>
    </div>
  </div>

  <style>
    /* Center modal for Archived Orders */
    .archive-drawer-table-wrap {
      width: 100%;
      overflow-x: auto;
    }

    .archive-drawer-table {
      width: 100%;
      border-collapse: collapse;
      table-layout: fixed;
    }

    .archive-drawer-table th,
    .archive-drawer-table td {
      padding: 0.6rem 0.5rem;
      border-bottom: 1px solid rgba(255, 255, 255, 0.08);
      vertical-align: middle;
      overflow: hidden;
      text-overflow: ellipsis;
      white-space: nowrap;
    }

    .archive-drawer-table thead th {
      font-weight: 700;
    }

    .archive-drawer-table th.col-check,
    .archive-drawer-table td.col-check {
      width: 50px;
      text-align: center;
    }

    .archive-drawer-table th.col-actions,
    .archive-drawer-table td.col-actions {
      width: 220px;
    }

    .archive-actions-row {
      display: flex;
      gap: 0.5rem;
      justify-content: flex-start;
    }

    .archive-actions-row .btn {
      flex: 0 0 auto;
    }



    #ordersArchiveDrawer.archive-drawer,
    .archive-drawer#ordersArchiveDrawer {

      position: fixed;
      top: 50%;
      left: 50%;
      transform: translate(-50%, -50%) scale(0.98);

      opacity: 0;
      pointer-events: none;
      transition: opacity 0.2s ease, transform 0.2s ease;
      max-height: min(95vh, 950px);

      overflow-y: auto;
      width: min(1180px, calc(100% - 2rem));

      z-index: 1050;
    }
    #ordersArchiveDrawer.archive-drawer.active,
    #ordersArchiveDrawer.active {
      transform: translate(-50%, -50%) scale(1);
      opacity: 1;
      pointer-events: auto;
    }
    #ordersArchiveOverlay.archive-overlay,
    .archive-overlay#ordersArchiveOverlay {
      position: fixed;
      inset: 0;
      background: rgba(0, 0, 0, 0.68);
      opacity: 0;
      transition: opacity 0.25s ease;
      z-index: 1040;
      pointer-events: none;
    }
    #ordersArchiveOverlay.archive-overlay.active,
    #ordersArchiveOverlay.active {
      opacity: 1;
      pointer-events: auto;
    }
  </style>

  <div class="archive-overlay" id="ordersArchiveOverlay" onclick="closeOrdersArchive()"></div>
  <div class="archive-drawer" id="ordersArchiveDrawer">
    <div class="archive-drawer-header">
      <div>
        <h3 class="section-heading">Archived Orders</h3>
        <p class="section-subtitle">Inactive order records that can be restored or permanently deleted.</p>
      </div>
      <button class="archive-drawer-close" type="button" onclick="closeOrdersArchive()">Ã—</button>
    </div>
    <div class="archive-drawer-actions">
      <label class="d-flex align-items-center gap-2 mb-0">
        <input id="ordersArchiveSelectAll" type="checkbox" onchange="toggleSelectAllOrdersArchived(this)">
        Select All
      </label>
      <button type="button" class="btn btn-soft-success btn-sm rounded-pill px-3" onclick="restoreSelectedOrdersArchived()">Restore Selected</button>
      <button type="button" class="btn btn-soft-danger btn-sm rounded-pill px-3" onclick="deleteSelectedOrdersArchived()">Delete Selected</button>
    </div>
    <div class="archive-drawer-list" id="ordersArchiveDrawerList"></div>
  </div>

  <!-- Status Update Modal -->
  <div id="statusModal" class="modal">
    <div class="modal-content">
      <div class="modal-header">
        <h3>Update Order Status</h3>
        <button class="modal-close" onclick="closeStatusModal()">&times;</button>
      </div>
      <div class="modal-body">
        <p id="modalOrderInfo"></p>

        <div id="cancelReasonWrap" style="display:none; margin-bottom: 1.25rem;">
          <div class="order-notes" style="margin-bottom: 0;">
            <span class="detail-label" style="display:block; margin-bottom: 0.6rem;">ðŸ“ Cancel Reason</span>
            <textarea
              id="cancelReasonInput"
              class="form-control"
              rows="4"
              placeholder="Enter a message/reason why the order was cancelled..."
              style="resize: vertical; margin-top: 0;"
            ></textarea>
            <p id="cancelReasonError" style="display:none; margin: 0.75rem 0 0; color: var(--danger); font-weight: 600;">
              Message is required when cancelling an order.
            </p>
          </div>
        </div>

        <div class="status-options">
          <button class="status-btn status-btn-pending" onclick="updateOrderStatusTo('Pending')">
            <span class="status-icon">â³</span>
            <span class="status-text">Pending</span>
            <span class="status-desc">Waiting for processing</span>
          </button>
          <button class="status-btn status-btn-processing" onclick="updateOrderStatusTo('Processing')">
            <span class="status-icon">âš™ï¸</span>
            <span class="status-text">Processing</span>
            <span class="status-desc">Currently being handled</span>
          </button>
          <button class="status-btn status-btn-completed" onclick="updateOrderStatusTo('Completed')">
            <span class="status-icon">âœ…</span>
            <span class="status-text">Completed</span>
            <span class="status-desc">Successfully delivered</span>
          </button>
          <button class="status-btn status-btn-cancelled" onclick="updateOrderStatusTo('Cancelled')">
            <span class="status-icon">âŒ</span>
            <span class="status-text">Cancelled</span>
            <span class="status-desc">Order cancelled</span>
          </button>
        </div>
      </div>
      <div class="modal-footer">
        <button class="btn btn-secondary" onclick="closeStatusModal()">Close</button>
      </div>
    </div>
  </div>

  <!-- Modal Overlay -->
  <div id="modalOverlay" class="modal-overlay" onclick="closeStatusModal()"></div>

  <script>
    let currentOrderId = null;
    let currentOrders = [];
    let currentArchivedOrders = [];
    const ordersArchiveDrawer = document.getElementById('ordersArchiveDrawer');
    const ordersArchiveOverlay = document.getElementById('ordersArchiveOverlay');
    const ordersArchiveDrawerList = document.getElementById('ordersArchiveDrawerList');
    const ordersArchiveSelectAll = document.getElementById('ordersArchiveSelectAll');

    function escapeHtml(value) {
      return String(value || '').replace(/[&<>"']/g, function(char) {
        return {
          '&': '&amp;',
          '<': '&lt;',
          '>': '&gt;',
          '"': '&quot;',
          "'": '&#39;'
        }[char];
      });
    }

    function getArchivedOrders() {
      return JSON.parse(localStorage.getItem('palagArchivedOrders')) || [];
    }

    function setArchivedOrders(orders) {
      localStorage.setItem('palagArchivedOrders', JSON.stringify(orders));
    }

    // Load and display orders
    async function loadOrders() {
      try {
        const response = await fetch('/EME/api/orders.php?scope=admin');
        const result = await response.json();
        const orders = result.success ? result.orders : [];
        const archivedOrders = await loadArchivedOrders();
        currentOrders = orders;
        currentArchivedOrders = archivedOrders;
        displayOrders(orders);
        updateStats(orders, archivedOrders);
      } catch (error) {
        console.error('Failed to load orders:', error);
        displayOrders([]);
        updateStats([], []);
      }
    }

    async function loadArchivedOrders() {
      try {
        const response = await fetch('/EME/api/orders.php?scope=admin&archived=1');
        const result = await response.json();
        return result.success ? result.orders : [];
      } catch (error) {
        return [];
      }
    }

    function displayOrders(orders) {
      const container = document.getElementById('ordersContainer');
      const searchTerm = document.getElementById('searchInput').value.toLowerCase();
      const filterStatus = document.getElementById('filterStatus').value;

      let filteredOrders = orders.filter(order => {
        const matchesSearch = 
          String(order.fullName || '').toLowerCase().includes(searchTerm) ||
          String(order.email || '').toLowerCase().includes(searchTerm);
        const matchesStatus = !filterStatus || order.status === filterStatus;
        return matchesSearch && matchesStatus;
      }).reverse();

      if (filteredOrders.length === 0) {
        container.innerHTML = `
          <div class="empty-state">
            <p>ðŸ“­ No orders found</p>
            <small>${orders.length === 0 ? 'Orders from customers will appear here' : 'Try adjusting your search or filters'}</small>
          </div>
        `;
        return;
      }

      container.innerHTML = filteredOrders.map((order, index) => `
        <div class="order-card">
          <div class="order-header">
            <div class="order-info">
              <h4 class="order-name">${order.fullName}</h4>
              <p class="order-id">Order #${String(order.id).slice(-6)}</p>
            </div>
            <span class="status-badge status-${order.status.toLowerCase()}">${order.status}</span>
          </div>

          <div class="order-grid">
            <div class="order-detail">
              <span class="detail-label">ðŸ“§ Email</span>
              <p>${order.email}</p>
            </div>
            <div class="order-detail">
              <span class="detail-label">ðŸ“± Phone</span>
              <p>${order.phone}</p>
            </div>
            <div class="order-detail">
              <span class="detail-label">ðŸ›ï¸ Product</span>
              <p>${order.productName}</p>
            </div>
            <div class="order-detail">
              <span class="detail-label">ðŸ“¦ Quantity</span>
              <p>${order.quantity}</p>
            </div>
            <div class="order-detail">
              <span class="detail-label">ðŸ“… Date</span>
              <p>${order.date}</p>
            </div>
          </div>

          ${order.additionalRequest ? `
            <div class="order-notes">
              <span class="detail-label">ðŸ“ Notes</span>
              <p>${order.additionalRequest}</p>
            </div>
          ` : ''}

          ${order.status === 'Cancelled' && order.cancelReason ? `
            <div class="order-notes" style="border-left-color: rgba(233, 114, 109, 0.8);">
              <span class="detail-label">âŒ Cancel Reason</span>
              <p>${order.cancelReason}</p>
            </div>
          ` : ''}

          <div class="order-actions">
            <button class="btn btn-sm btn-primary" onclick="openStatusModal(${order.id}, '${order.status}')">
              Update Status
            </button>
            <button class="btn btn-sm btn-soft-warning" onclick="archiveOrder(${order.id})">
              Archive Order
            </button>
          </div>
        </div>
      `).join('');
    }

    function updateStats(orders, archivedOrders) {
      document.getElementById('totalOrders').textContent = orders.length;
      document.getElementById('pendingOrders').textContent = 
        orders.filter(o => o.status === 'Pending').length;
      document.getElementById('completedOrders').textContent = 
        orders.filter(o => o.status === 'Completed').length;
      document.getElementById('archivedOrders').textContent = archivedOrders.length;
    }

    function openStatusModal(orderId, currentStatus) {
      currentOrderId = orderId;
      document.getElementById('modalOrderInfo').textContent = 
        `Update status for order #${String(orderId).slice(-6)}`;
      document.getElementById('statusModal').classList.add('active');
      document.getElementById('modalOverlay').classList.add('active');
    }

    function closeStatusModal() {
      document.getElementById('statusModal').classList.remove('active');
      document.getElementById('modalOverlay').classList.remove('active');
      currentOrderId = null;
    }

    function syncCustomerToAdminFromAcceptedOrder(order) {
      // Admin page uses localStorage key: "customers".
      // Create/update customer record only when order becomes "Completed".
      try {
        const customersKey = 'customers';
        const raw = localStorage.getItem(customersKey);
        const customers = raw ? JSON.parse(raw) : [];

        const customerEmail = String(order.email || '').trim().toLowerCase();
        if (!customerEmail) return;

        const safeCustomers = Array.isArray(customers) ? customers : [];
        const existing = safeCustomers.find(c => String(c?.email || '').trim().toLowerCase() === customerEmail);

        const nextCustomer = {
          id: existing?.id ?? Date.now(),
          name: order.fullName || existing?.name || '',
          phone: order.phone || existing?.phone || '',
          email: customerEmail,
          address: existing?.address || '',
          purchasedUnit: order.productName || existing?.purchasedUnit || '',
          quantity: Number(order.quantity ?? existing?.quantity ?? 0)
        };

        if (existing) {
          Object.assign(existing, nextCustomer);
        } else {
          safeCustomers.push(nextCustomer);
        }

        localStorage.setItem(customersKey, JSON.stringify(safeCustomers));
        window.dispatchEvent(new Event('storage'));
      } catch (e) {
        console.error('Failed to sync customer from accepted order:', e);
      }
    }

    function updateOrderStatusTo(newStatus) {
      if (!currentOrderId) return;

      if (currentOrderId) {
        let cancelReason = '';

        if (newStatus === 'Cancelled') {
          const reasonEl = document.getElementById('cancelReasonInput');
          const errorEl = document.getElementById('cancelReasonError');
          const reason = String(reasonEl?.value || '').trim();

          if (!reason) {
            if (errorEl) errorEl.style.display = 'block';
            if (reasonEl) reasonEl.focus();
            return;
          }

          if (errorEl) errorEl.style.display = 'none';
          cancelReason = reason;
        } else {
          // Clear cancel reason if changing away from Cancelled
          if (newStatus !== 'Cancelled') {
            cancelReason = '';
          }
        }

        fetch('/EME/api/orders.php?action=status', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ id: currentOrderId, status: newStatus, cancelReason })
        }).then(response => response.json()).then(result => {
          if (!result.success) {
            alert(result.message || 'Status could not be updated.');
            return;
          }
          closeStatusModal();
          loadOrders();
        });

        // Reset modal cancel UI
        const wrapEl = document.getElementById('cancelReasonWrap');
        const reasonEl = document.getElementById('cancelReasonInput');
        if (wrapEl) wrapEl.style.display = 'none';
        if (reasonEl) reasonEl.value = '';
        const errorEl = document.getElementById('cancelReasonError');
        if (errorEl) errorEl.style.display = 'none';

      }
    }


    function deleteOrder(orderId) {
      archiveOrder(orderId);
    }

    function archiveOrder(orderId) {
      if (!confirm('Archive this order?')) return;

      fetch('/EME/api/orders.php?action=archive', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ id: orderId, archived: 1 })
      }).then(response => response.json()).then(result => {
        if (!result.success) {
          alert(result.message || 'Order could not be archived.');
          return;
        }

        loadOrders();
        alert('Order archived successfully!');
      });
    }

    async function showOrdersArchive() {
      currentArchivedOrders = await loadArchivedOrders();
      populateOrdersArchiveDrawer(currentArchivedOrders);
      ordersArchiveDrawer.classList.add('active');
      ordersArchiveOverlay.classList.add('active');
    }

    function closeOrdersArchive() {
      ordersArchiveDrawer.classList.remove('active');
      ordersArchiveOverlay.classList.remove('active');
      if (ordersArchiveSelectAll) {
        ordersArchiveSelectAll.checked = false;
      }
    }

    function populateOrdersArchiveDrawer(archivedOrders = currentArchivedOrders) {
      if (archivedOrders.length === 0) {
        ordersArchiveDrawerList.innerHTML = '<div class="archive-empty-state"><p>No archived orders yet.</p></div>';
        if (ordersArchiveSelectAll) {
          ordersArchiveSelectAll.checked = false;
          ordersArchiveSelectAll.disabled = true;
        }
        return;
      }

      if (ordersArchiveSelectAll) {
        ordersArchiveSelectAll.checked = false;
        ordersArchiveSelectAll.disabled = false;
      }

      ordersArchiveDrawerList.innerHTML = `
        <div class="archive-drawer-table-wrap">
          <table class="archive-drawer-table" role="table">
            <thead>
              <tr>
                <th class="col-check"></th>
                <th class="col-order">Order</th>
                <th class="col-customer">Customer</th>
                <th class="col-product">Product</th>
                <th class="col-status">Status</th>
                <th class="col-actions">Actions</th>
              </tr>
            </thead>
            <tbody>
              ${archivedOrders.map(function(order, index) {
                return `
                  <tr data-archive-index="${index}">
                    <td class="col-check">
                      <input type="checkbox" class="orders-archive-item-checkbox" data-order-id="${order.id}" onchange="updateOrdersArchiveSelectAllState()">
                    </td>
                    <td class="col-order">#${escapeHtml(String(order.id).slice(-6))}</td>
                    <td class="col-customer">${escapeHtml(order.fullName)}</td>
                    <td class="col-product">${escapeHtml(order.productName)}</td>
                    <td class="col-status">${escapeHtml(order.status)}</td>
                    <td class="col-actions">
                      <div class="archive-actions-row">
                        <button type="button" class="btn btn-soft-success btn-sm rounded-pill px-3" onclick="restoreArchivedOrder(${order.id})">Restore</button>
                        <button type="button" class="btn btn-soft-danger btn-sm rounded-pill px-3" onclick="deleteArchivedOrder(${order.id})">Delete</button>
                      </div>
                    </td>
                  </tr>
                `;
              }).join('')}
            </tbody>
          </table>
        </div>
      `;
    }

    function updateOrdersArchiveSelectAllState() {
      const checkboxes = Array.from(document.querySelectorAll('.orders-archive-item-checkbox'));
      const checked = checkboxes.filter(function(input) { return input.checked; });
      if (ordersArchiveSelectAll) {
        ordersArchiveSelectAll.checked = checkboxes.length > 0 && checked.length === checkboxes.length;
      }
    }

    function toggleSelectAllOrdersArchived(source) {
      Array.from(document.querySelectorAll('.orders-archive-item-checkbox')).forEach(function(input) {
        input.checked = source.checked;
      });
    }

    function getSelectedOrdersArchiveIds() {
      return Array.from(document.querySelectorAll('.orders-archive-item-checkbox:checked')).map(function(input) {
        return Number(input.dataset.orderId);
      });
    }

    async function restoreArchivedOrder(orderId) {
      await fetch('/EME/api/orders.php?action=archive', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ id: orderId, archived: 0 })
      });
    }

    async function deleteArchivedOrder(orderId) {
      await fetch('/EME/api/orders.php?action=delete', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ id: orderId })
      });
    }

    async function restoreOrdersArchiveDrawerRow(button) {
      const orderId = Number(button.closest('tr').querySelector('.orders-archive-item-checkbox').dataset.orderId);
      await restoreArchivedOrder(orderId);
      loadOrders();
      currentArchivedOrders = await loadArchivedOrders();
      populateOrdersArchiveDrawer(currentArchivedOrders);
    }

    async function deleteOrdersArchiveDrawerRow(button) {
      if (!confirm('Are you sure you want to permanently delete this archived order?')) return;
      const orderId = Number(button.closest('tr').querySelector('.orders-archive-item-checkbox').dataset.orderId);
      await deleteArchivedOrder(orderId);
      loadOrders();
      currentArchivedOrders = await loadArchivedOrders();
      populateOrdersArchiveDrawer(currentArchivedOrders);
    }

    async function restoreSelectedOrdersArchived() {
      const selected = getSelectedOrdersArchiveIds();
      if (!selected.length) {
        alert('Please select at least one archived order to restore.');
        return;
      }
      await Promise.all(selected.map(restoreArchivedOrder));
      closeOrdersArchive();
      loadOrders();
      alert('Selected archived orders have been restored.');
    }

    async function deleteSelectedOrdersArchived() {
      const selected = getSelectedOrdersArchiveIds();
      if (!selected.length) {
        alert('Please select at least one archived order to delete.');
        return;
      }
      if (!confirm('Are you sure you want to permanently delete the selected archived orders?')) return;
      await Promise.all(selected.map(deleteArchivedOrder));
      closeOrdersArchive();
      loadOrders();
      alert('Selected archived orders have been deleted.');
    }

    // Event listeners
    document.getElementById('searchInput').addEventListener('input', () => {
      displayOrders(currentOrders);
    });

    document.getElementById('filterStatus').addEventListener('change', () => {
      displayOrders(currentOrders);
    });

    // Initial load
    loadOrders();

    // Refresh every 5 seconds
    setInterval(loadOrders, 5000);
  </script>
</body>
</html>




