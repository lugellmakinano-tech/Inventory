<?php
session_start();
require_once __DIR__ . '/../Includes/auth.php';
requireLogin();
requireRole(['admin']); // Admin-only page
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Customers - Palag</title>
  <link rel="stylesheet" href="Cust_stylesheet.css">
  <link rel="stylesheet" href="../admin-theme.css">
  <style>
    .metric-tile-link{
      display: block;
      text-decoration: none;
      cursor: pointer;
      position: relative;
      overflow: hidden;
      transition: transform 0.2s ease, box-shadow 0.2s ease, border-color 0.2s ease;
    }
    .metric-tile-link:hover,
    .metric-tile-link:focus-visible{
      transform: none;
      border-color: rgba(212, 175, 55, 0.35);
      box-shadow: none;
    }

    /* Disable hover behavior for Recent Orders tile (no link) */
    #customerOverview-recent-orders-link:hover,
    #customerOverview-recent-orders-link:focus-visible{
      border-color: inherit;
      box-shadow: none;
      transform: none;
      cursor: default;
    }

    #customerOverview-recent-orders-link{
      text-decoration: none;
    }




    .archive-drawer {
      position: fixed;
      top: 50%;
      left: 50%;
      width: min(760px, calc(100% - 2rem));
      max-height: min(82vh, 720px);
      background:
        linear-gradient(145deg, rgba(20, 35, 56, 0.72), rgba(5, 8, 13, 0.96)),
        rgba(5, 8, 13, 0.96);
      border: 1px solid rgba(215, 183, 116, 0.18);
      border-radius: 0.9rem;
      box-shadow: 0 28px 70px rgba(0, 0, 0, 0.48);
      transform: translate(-50%, -46%) scale(0.96);
      opacity: 0;
      transition: opacity 0.2s ease, transform 0.2s ease;
      z-index: 1050;
      overflow-y: auto;
      pointer-events: none;
    }
    .archive-drawer.active {
      transform: translate(-50%, -50%) scale(1);
      opacity: 1;
      pointer-events: auto;
    }
    .archive-overlay {
      position: fixed;
      inset: 0;
      background: rgba(0, 0, 0, 0.68);
      opacity: 0;
      transition: opacity 0.25s ease;
      z-index: 1040;
      pointer-events: none;
    }
    .archive-overlay.active {
      opacity: 1;
      pointer-events: auto;
    }
    .archive-drawer-header,
    .archive-drawer-actions,
    .archive-drawer-footer {
      padding: 1rem;
      border-bottom: 1px solid rgba(215, 183, 116, 0.14);
    }
    .archive-drawer-header {
      display: flex;
      justify-content: space-between;
      align-items: flex-start;
      gap: 1rem;
    }
    .archive-drawer-actions {
      display: flex;
      flex-wrap: wrap;
      gap: .75rem;
      align-items: center;
      background: rgba(215, 183, 116, 0.08);
    }
    .archive-drawer-list {
      padding: 1rem;
    }

    .archive-drawer-table {
      width: 100%;
      border-collapse: collapse;
      table-layout: fixed;
    }

    .archive-drawer-table th,
    .archive-drawer-table td {
      padding: .6rem 0.5rem;
      border-bottom: 1px solid rgba(215, 183, 116, 0.12);
      vertical-align: middle;
      overflow: hidden;
      text-overflow: ellipsis;
      white-space: nowrap;
    }

    .archive-drawer-table th:nth-child(1),
    .archive-drawer-table td:nth-child(1) {
      width: 50px;
      text-align: center;
    }

    .archive-drawer-table th:nth-child(9),
    .archive-drawer-table td:nth-child(9) {
      width: 220px;
    }

    .archive-drawer-table th {
      text-align: left;
      font-weight: 600;
    }
    .archive-drawer-table td > button {
      margin-right: .4rem;
    }
    .archive-empty-state {
      padding: 2rem;
      text-align: center;
      color: var(--text-soft);
    }
    .archive-drawer-close {
      border: none;
      background: transparent;
      font-size: 1.3rem;
      line-height: 1;
      color: var(--gold);
      cursor: pointer;
    }
  </style>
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

    // Customer data management
    function initializeCustomerData() {
      // Customer records are loaded from MySQL through ../api/customers.php.
    }

    function getCustomers() {
      return currentCustomers;
    }

    function updateCustomerOverviewMetrics() {
      const customers = getCustomers();

      const activeCustomersEl = document.getElementById('metric-active-customers');
      if (activeCustomersEl) activeCustomersEl.textContent = customers.length;

      const recentOrdersEl = document.querySelector('#customerOverview-metric-recent-orders');
      const pendingFollowUpEl = document.querySelector('#customerOverview-metric-pending-followup');
      const archivedProfilesEl = document.querySelector('#customerOverview-metric-archived-profiles');

      const recentOrders = customers.filter(customer => Number(customer.quantity || 0) > 0).length;
      const pendingFollowUp = customers.filter(customer => Number(customer.quantity || 0) === 0).length;
      const archivedProfiles = currentArchivedCustomers.length;

      if (recentOrdersEl) recentOrdersEl.textContent = recentOrders;
      if (pendingFollowUpEl) pendingFollowUpEl.textContent = String(pendingFollowUp).padStart(2, '0');
      if (archivedProfilesEl) archivedProfilesEl.textContent = archivedProfiles;
    }

    // Initialize on page load
    window.addEventListener('DOMContentLoaded', async function() {
      initializeCustomerData();
      initializeUserDisplay();
      await loadCustomers();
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
              <a href="../Customer/Customer.php" class="sidebar-link active">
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
              <h2>Customer Records</h2>
              <p>Maintain customer profiles, contact details, and purchased items while keeping inactive accounts archived for traceability.</p>
            </div>
          </section>

          <section class="row g-4">
            <div class="col-12">
              <article class="card hero-card surface-card h-100">
                <div class="card-body p-4 p-lg-5">
                  <h3 class="h4 mb-3">Customer Overview</h3>
                  <p class="mb-4">Use this page to keep buyer information current, track purchased units, and preserve customer history for future follow-ups.</p>

                  <div class="row g-3">
                    <div class="col-12 col-md-3">
                      <div class="metric-tile">
                        <span class="metric-label">Active Customers</span>
                        <strong class="metric-value" id="metric-active-customers">0</strong>
                      </div>
                    </div>
                    <div class="col-12 col-md-3">
                      <div class="metric-tile" id="customerOverview-recent-orders-link" aria-label="Recent Orders" role="presentation" style="cursor: default; pointer-events: none;">
                        <span class="metric-label">Recent Orders</span>
                        <strong class="metric-value" id="customerOverview-metric-recent-orders">0</strong>
                      </div>
                    </div>
                    <div class="col-12 col-md-3">
                      <div class="metric-tile">
                        <span class="metric-label">Pending Follow-Up</span>
                        <strong class="metric-value">06</strong>
                      </div>
                    </div>
                    <div class="col-12 col-md-3">
                      <div class="metric-tile">
                        <span class="metric-label">Archived Profiles</span>
                        <strong class="metric-value">08</strong>
                      </div>
                    </div>
                  </div>
                </div>
              </article>
            </div>
          </section>

          <section class="row g-4">
            <div class="col-12">
              <article class="card surface-card h-100" id="customerSection">
                <div class="card-body p-4">
                  <div class="card-title-row mb-4">
                    <div>
                      <h3 class="section-heading">Customer List</h3>
                      <p class="section-subtitle">Editable customer profiles with contact information and purchased units.</p>
                    </div>

                    <div class="d-flex flex-wrap gap-2 responsive-stack">
                      <button type="button" class="btn btn-brand rounded-pill px-4" onclick="addCustomer()">Add Customer</button>
                      <button type="button" class="btn btn-soft-warning rounded-pill px-4" onclick="showArchive()">View Archive</button>
                    </div>
                  </div>

                  <div class="table-responsive table-shell">
                    <table class="table align-middle customer-table">
                      <thead>
                        <tr>
                          <th>ID</th>
                          <th>Name</th>
                          <th>Contact</th>
                          <th>Email</th>
                          <th>Address</th>
                          <th>Unit Purchased</th>
                          <th>Quantity</th>
                          <th>Actions</th>
                        </tr>
                      </thead>
                      <tbody id="customerTableBody">
                        <tr id="row-1">
                          <td>1</td>
                          <td class="editable">Juan Dela Cruz</td>
                          <td class="editable">09123456789</td>
                          <td class="editable">juan@email.com</td>
                          <td class="editable">Cavite</td>
                          <td class="editable">Steel Rod</td>
                          <td class="editable">50</td>
                          <td class="action-cell">
                            <div class="actions">
                              <button type="button" class="btn btn-soft-brand btn-sm rounded-pill px-3" onclick="editRow(this)">Edit</button>
                              <button type="button" class="btn btn-soft-warning btn-sm rounded-pill px-3" onclick="archiveRow(this)">Archive</button>
                            </div>
                          </td>
                        </tr>
                      </tbody>
                    </table>
                  </div>
                </div>
              </article>
            </div>
          </section>

          <section class="row">
            <div class="col-12">
  <style>
    /* Center modal for Archived Customers */
    #archiveDrawer.archive-drawer,
    .archive-drawer#archiveDrawer {
      position: fixed;
      top: 50%;
      left: 50%;
      transform: translate(-50%, -50%) scale(0.96);
      opacity: 0;
      pointer-events: none;
      transition: opacity 0.2s ease, transform 0.2s ease;
      max-height: min(82vh, 720px);
      overflow-y: auto;
      width: min(760px, calc(100% - 2rem));
      z-index: 1050;
    }
    #archiveDrawer.archive-drawer.active,
    #archiveDrawer.active {
      transform: translate(-50%, -50%) scale(1);
      opacity: 1;
      pointer-events: auto;
    }
    #archiveOverlay.archive-overlay,
    .archive-overlay#archiveOverlay {
      position: fixed;
      inset: 0;
      background: rgba(0, 0, 0, 0.68);
      opacity: 0;
      transition: opacity 0.25s ease;
      z-index: 1040;
      pointer-events: none;
    }
    #archiveOverlay.archive-overlay.active,
    #archiveOverlay.active {
      opacity: 1;
      pointer-events: auto;
    }
  </style>

  <div class="archive-overlay" id="archiveOverlay" onclick="closeArchiveDrawer()"></div>
  <div class="archive-drawer" id="archiveDrawer">
                <div class="archive-drawer-header">
                  <div>
                    <h3 class="section-heading">Archived Customers</h3>
                    <p class="section-subtitle">Inactive customer profiles that can be restored or permanently deleted.</p>
                  </div>
                  <button class="archive-drawer-close" type="button" onclick="closeArchiveDrawer()">Ã—</button>
                </div>
                <div class="archive-drawer-actions">
                  <label class="d-flex align-items-center gap-2 mb-0">
                    <input id="archiveSelectAll" type="checkbox" onchange="toggleSelectAllArchived(this)">
                    Select All
                  </label>
                  <button type="button" class="btn btn-soft-success btn-sm rounded-pill px-3" onclick="restoreSelectedArchived()">Restore Selected</button>
                  <button type="button" class="btn btn-soft-danger btn-sm rounded-pill px-3" onclick="deleteSelectedArchived()">Delete Selected</button>
                </div>
                <div class="archive-drawer-list" id="archiveDrawerList"></div>
              </div>
              <div style="display:none;">
                <table>
                  <tbody id="archiveTableBody">
                    <tr>
                      <td>1</td>
                      <td>Maria Santos</td>
                      <td>09987654321</td>
                      <td>maria@email.com</td>
                      <td>Manila</td>
                      <td>Machine Oil</td>
                      <td>25</td>
                      <td class="action-cell">
                        <div class="actions">
                          <button type="button" class="btn btn-soft-success btn-sm rounded-pill px-3" onclick="unarchiveRow(this)">Restore</button>
                        </div>
                      </td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </div>
          </section>
        </div>
      </main>
    </div>
  </div>

  <script>
    const customerTableBody = document.getElementById('customerTableBody');
    const customerArchiveTableBody = document.getElementById('archiveTableBody');
    const customerSection = document.getElementById('customerSection');
    const archiveDrawer = document.getElementById('archiveDrawer');
    const archiveOverlay = document.getElementById('archiveOverlay');
    const archiveDrawerList = document.getElementById('archiveDrawerList');
    const archiveSelectAll = document.getElementById('archiveSelectAll');
    let currentCustomers = [];
    let currentArchivedCustomers = [];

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

    function createInput(value, type) {
      return '<input type="' + type + '" class="form-control form-control-sm table-editor" value="' + escapeHtml(value) + '">';
    }

    function renderActiveActions(cell) {
      cell.innerHTML =
        '<div class="actions">' +
          '<button type="button" class="btn btn-soft-brand btn-sm rounded-pill px-3" onclick="editRow(this)">Edit</button>' +
          '<button type="button" class="btn btn-soft-warning btn-sm rounded-pill px-3" onclick="archiveRow(this)">Archive</button>' +
        '</div>';
    }

    function renderEditingActions(cell) {
      cell.innerHTML =
        '<div class="actions">' +
          '<button type="button" class="btn btn-soft-danger btn-sm rounded-pill px-3" onclick="cancelEdit(this)">Cancel</button>' +
          '<button type="button" class="btn btn-brand btn-sm rounded-pill px-3" onclick="saveRow(this)">Save</button>' +
        '</div>';
    }

    function renderArchiveActions(cell) {
      cell.innerHTML =
        '<div class="actions">' +
          '<button type="button" class="btn btn-soft-success btn-sm rounded-pill px-3" onclick="unarchiveRow(this)">Restore</button>' +
          '<button type="button" class="btn btn-soft-danger btn-sm rounded-pill px-3" onclick="deleteArchivedCustomer(this)">Delete</button>' +
        '</div>';
    }

    async function customerApi(action = '', payload = null, query = '') {
      const url = '../api/customers.php' + (action ? '?action=' + encodeURIComponent(action) : query);
      const options = payload ? {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload)
      } : {
        credentials: 'same-origin'
      };

      const response = await fetch(url, options);
      if (response.status === 401) {
        window.location.href = '../Login/login.php';
        return { success: false };
      }

      return response.json();
    }

    async function loadCustomers() {
      const activeResult = await customerApi('', null, '?archived=0');
      const archivedResult = await customerApi('', null, '?archived=1');

      currentCustomers = activeResult.success ? activeResult.customers : [];
      currentArchivedCustomers = archivedResult.success ? archivedResult.customers : [];

      renderCustomerRows();
      renderHiddenArchiveRows();
      updateCustomerOverviewMetrics();
    }

    function customerRowHtml(customer, index, archived = false) {
      return (
        '<tr data-customer-id="' + escapeHtml(customer.id || '') + '">' +
          '<td>' + (index + 1) + '</td>' +
          '<td class="' + (archived ? '' : 'editable') + '">' + escapeHtml(customer.name || '') + '</td>' +
          '<td class="' + (archived ? '' : 'editable') + '">' + escapeHtml(customer.phone || '') + '</td>' +
          '<td class="' + (archived ? '' : 'editable') + '">' + escapeHtml(customer.email || '') + '</td>' +
          '<td class="' + (archived ? '' : 'editable') + '">' + escapeHtml(customer.address || '') + '</td>' +
          '<td class="' + (archived ? '' : 'editable') + '">' + escapeHtml(customer.purchasedUnit || '') + '</td>' +
          '<td class="' + (archived ? '' : 'editable') + '">' + escapeHtml(customer.quantity || 0) + '</td>' +
          '<td class="action-cell"></td>' +
        '</tr>'
      );
    }

    let custPage = 1;
    const CUST_PER_PAGE = 10;

    function renderCustomerPagination() {
      const total = currentCustomers.length;
      const totalPages = Math.ceil(total / CUST_PER_PAGE);
      let el = document.getElementById('custPagination');
      if (!el) {
        el = document.createElement('div');
        el.id = 'custPagination';
        el.style.cssText = 'display:flex;align-items:center;gap:6px;justify-content:flex-end;padding:10px 4px;flex-wrap:wrap;';
        customerTableBody.closest('table').after(el);
      }
      if (totalPages <= 1) { el.innerHTML = ''; return; }
      let html = '';
      html += `<button class="btn btn-soft-brand btn-sm rounded-pill px-3" onclick="goCustPage(${custPage-1})" ${custPage===1?'disabled':''}>&#8249; Prev</button>`;
      for (let i = 1; i <= totalPages; i++) {
        html += `<button class="btn btn-sm rounded-pill px-3 ${i===custPage?'btn-brand':'btn-soft-brand'}" onclick="goCustPage(${i})">${i}</button>`;
      }
      html += `<button class="btn btn-soft-brand btn-sm rounded-pill px-3" onclick="goCustPage(${custPage+1})" ${custPage===totalPages?'disabled':''}>Next &#8250;</button>`;
      html += `<span style="font-size:0.82rem;color:#888;margin-left:4px;">Page ${custPage} of ${totalPages} (${total} customers)</span>`;
      el.innerHTML = html;
    }

    function goCustPage(page) {
      const totalPages = Math.ceil(currentCustomers.length / CUST_PER_PAGE);
      if (page < 1 || page > totalPages) return;
      custPage = page;
      renderCustomerRows();
    }

    function renderCustomerRows() {
      const start = (custPage - 1) * CUST_PER_PAGE;
      const pageItems = currentCustomers.slice(start, start + CUST_PER_PAGE);
      customerTableBody.innerHTML = pageItems.map(function(customer, index) {
        return customerRowHtml(customer, start + index, false);
      }).join('');
      Array.from(customerTableBody.querySelectorAll('.action-cell')).forEach(renderActiveActions);
      renderCustomerPagination();
    }

    function renderHiddenArchiveRows() {
      customerArchiveTableBody.innerHTML = currentArchivedCustomers.map(function(customer, index) {
        return customerRowHtml(customer, index, true);
      }).join('');
      Array.from(customerArchiveTableBody.querySelectorAll('.action-cell')).forEach(renderArchiveActions);
    }

    async function deleteArchivedCustomer(button) {
      if (!confirm('Are you sure you want to permanently delete this archived customer?')) return;
      await deleteArchiveRow(button.closest('tr'));
      if (archiveSelectAll) {
        archiveSelectAll.checked = false;
      }
      await loadCustomers();
      populateArchiveDrawer();
    }

    function closeArchiveDrawer() {
      archiveDrawer.classList.remove('active');
      archiveOverlay.classList.remove('active');
      if (archiveSelectAll) {
        archiveSelectAll.checked = false;
      }
    }

    function showArchive() {
      populateArchiveDrawer();
      archiveDrawer.classList.add('active');
      archiveOverlay.classList.add('active');
    }

    function showCustomers() {
      closeArchiveDrawer();
    }

    function populateArchiveDrawer() {
      const rows = currentArchivedCustomers;
      if (rows.length === 0) {
        archiveDrawerList.innerHTML = '<div class="archive-empty-state"><p>No archived customers yet.</p></div>';
        if (archiveSelectAll) {
          archiveSelectAll.checked = false;
          archiveSelectAll.disabled = true;
        }
        return;
      }

      if (archiveSelectAll) {
        archiveSelectAll.checked = false;
        archiveSelectAll.disabled = false;
      }

      archiveDrawerList.innerHTML = `
        <table class="archive-drawer-table">
          <thead>
            <tr>
              <th></th>
              <th>Name</th>
              <th>Contact</th>
              <th>Email</th>
              <th>Address</th>
              <th>Unit Purchased</th>
              <th>Quantity</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody>
            ${rows.map(function(customer, index) {
              return `
                <tr data-customer-id="${escapeHtml(customer.id)}">
                  <td><input type="checkbox" class="archive-item-checkbox" data-customer-id="${escapeHtml(customer.id)}" onchange="updateArchiveSelectAllState()"></td>
                  <td>${escapeHtml(customer.name || '')}</td>
                  <td>${escapeHtml(customer.phone || '')}</td>
                  <td>${escapeHtml(customer.email || '')}</td>
                  <td>${escapeHtml(customer.address || '')}</td>
                  <td>${escapeHtml(customer.purchasedUnit || '')}</td>
                  <td>${escapeHtml(customer.quantity || 0)}</td>
                  <td>
                    <div class="actions">
                      <button type="button" class="btn btn-soft-success btn-sm rounded-pill px-3" onclick="restoreArchiveDrawerRow(this)">Restore</button>
                      <button type="button" class="btn btn-soft-danger btn-sm rounded-pill px-3" onclick="deleteArchiveDrawerRow(this)">Delete</button>
                    </div>
                  </td>
                </tr>
              `;
            }).join('')}
          </tbody>
        </table>
      `;
    }

    function updateArchiveSelectAllState() {
      const checkboxes = Array.from(document.querySelectorAll('.archive-item-checkbox'));
      const checked = checkboxes.filter(function(input) { return input.checked; });
      if (archiveSelectAll) {
        archiveSelectAll.checked = checkboxes.length > 0 && checked.length === checkboxes.length;
      }
    }

    function toggleSelectAllArchived(source) {
      Array.from(document.querySelectorAll('.archive-item-checkbox')).forEach(function(input) {
        input.checked = source.checked;
      });
    }

    function getSelectedArchiveIds() {
      return Array.from(document.querySelectorAll('.archive-item-checkbox:checked')).map(function(input) {
        return Number(input.dataset.customerId);
      });
    }

    async function restoreSelectedArchived() {
      const selected = getSelectedArchiveIds();
      if (!selected.length) {
        alert('Please select at least one archived customer to restore.');
        return;
      }
      await Promise.all(selected.map(function(id) {
        return customerApi('archive', { id, archived: 0 });
      }));
      await loadCustomers();
      closeArchiveDrawer();
      populateArchiveDrawer();
      alert('Selected archived customers have been restored.');
    }

    async function deleteSelectedArchived() {
      const selected = getSelectedArchiveIds();
      if (!selected.length) {
        alert('Please select at least one archived customer to delete.');
        return;
      }
      if (!confirm('Are you sure you want to permanently delete the selected archived customers?')) return;
      await Promise.all(selected.map(function(id) {
        return customerApi('delete', { id });
      }));
      await loadCustomers();
      closeArchiveDrawer();
      populateArchiveDrawer();
      alert('Selected archived customers have been deleted.');
    }

    async function restoreArchiveDrawerRow(button) {
      const id = Number(button.closest('tr').dataset.customerId);
      await customerApi('archive', { id, archived: 0 });
      await loadCustomers();
      populateArchiveDrawer();
    }

    async function deleteArchiveDrawerRow(button) {
      if (!confirm('Are you sure you want to permanently delete this archived customer?')) return;
      const id = Number(button.closest('tr').dataset.customerId);
      await customerApi('delete', { id });
      await loadCustomers();
      populateArchiveDrawer();
    }

    async function restoreArchiveRow(archiveRow) {
      const id = Number(archiveRow.dataset.customerId);
      await customerApi('archive', { id, archived: 0 });
      logActivity('RESTORE_CUSTOMER', 'Restored archived customer ID: ' + id);
    }

    async function deleteArchiveRow(archiveRow) {
      const id = Number(archiveRow.dataset.customerId);
      await customerApi('delete', { id });
    }

    function getDisplayValues(row) {
      return Array.from(row.querySelectorAll('td.editable')).map(function(cell) {
        return cell.textContent.trim();
      });
    }

    function getEditorValues(row) {
      return Array.from(row.querySelectorAll('td.editable input')).map(function(field) {
        return field.value.trim();
      });
    }

    function addCustomer() {
      showCustomers();

      if (customerTableBody.querySelector('tr.editing')) {
        alert('Please save or cancel the current edit first.');
        return;
      }

      const nextId = customerTableBody.querySelectorAll('tr').length + 1;
      const row = document.createElement('tr');
      row.id = 'row-' + nextId;
      row.classList.add('editing');
      row.dataset.new = 'true';
      row.dataset.customerId = '0';

      row.innerHTML =
        '<td>' + nextId + '</td>' +
        '<td class="editable">' + createInput('', 'text') + '</td>' +
        '<td class="editable">' + createInput('', 'text') + '</td>' +
        '<td class="editable">' + createInput('', 'email') + '</td>' +
        '<td class="editable">' + createInput('', 'text') + '</td>' +
        '<td class="editable">' + createInput('', 'text') + '</td>' +
        '<td class="editable">' + createInput('', 'number') + '</td>' +
        '<td class="action-cell"></td>';

      customerTableBody.appendChild(row);
      renderEditingActions(row.querySelector('.action-cell'));
      customerSection.scrollIntoView({ behavior: 'smooth', block: 'start' });
      row.querySelector('input').focus();
    }

    function editRow(button) {
      const row = button.closest('tr');
      const currentEditingRow = customerTableBody.querySelector('tr.editing');

      if (currentEditingRow && currentEditingRow !== row) {
        alert('Please save or cancel the current edit first.');
        return;
      }

      row.dataset.originalValues = JSON.stringify(getDisplayValues(row));
      row.classList.add('editing');

      const values = JSON.parse(row.dataset.originalValues);
      const editableCells = row.querySelectorAll('td.editable');

      editableCells[0].innerHTML = createInput(values[0], 'text');
      editableCells[1].innerHTML = createInput(values[1], 'text');
      editableCells[2].innerHTML = createInput(values[2], 'email');
      editableCells[3].innerHTML = createInput(values[3], 'text');
      editableCells[4].innerHTML = createInput(values[4], 'text');
      editableCells[5].innerHTML = createInput(values[5], 'number');

      renderEditingActions(row.querySelector('.action-cell'));
    }

    function cancelEdit(button) {
      const row = button.closest('tr');

      if (row.dataset.new === 'true') {
        row.remove();
        return;
      }

      applyValuesToRow(row, JSON.parse(row.dataset.originalValues || '[]'));
    }

    async function saveRow(button) {
      const row = button.closest('tr');
      const values = getEditorValues(row);

      if (!values[0]) {
        alert('Customer name is required.');
        return;
      }

      const isNew = row.dataset.new === 'true';
      const customerName = values[0];
      const customerId = row.querySelector('td:first-child').textContent;
      const result = await customerApi('save', {
        id: Number(row.dataset.customerId || 0),
        name: values[0],
        phone: values[1],
        email: values[2],
        address: values[3],
        purchasedUnit: values[4],
        quantity: values[5]
      });

      if (!result.success) {
        alert(result.message || 'Customer could not be saved.');
        return;
      }

      await loadCustomers();
      
      if (isNew) {
        logActivity('ADD_CUSTOMER', `Added new customer: ${customerName} (ID: ${customerId})`);
        alert('Customer added successfully!');
      } else {
        logActivity('EDIT_CUSTOMER', `Updated customer: ${customerName} (ID: ${customerId})`);
        alert('Customer updated successfully!');
      }
    }

    function applyValuesToRow(row, values) {
      row.querySelectorAll('td.editable').forEach(function(cell, index) {
        cell.textContent = values[index];
      });

      row.classList.remove('editing');
      renderActiveActions(row.querySelector('.action-cell'));
      delete row.dataset.new;
      delete row.dataset.originalValues;
    }

    async function archiveRow(button) {
      const row = button.closest('tr');
      const values = getDisplayValues(row);
      const customerName = values[0];
      const customerId = Number(row.dataset.customerId || 0);
      await customerApi('archive', { id: customerId, archived: 1 });
      await loadCustomers();
      
      logActivity('ARCHIVE_CUSTOMER', `Archived customer: ${customerName}`);
      alert('Customer archived successfully!');
    }

    async function unarchiveRow(button) {
      const archiveRow = button.closest('tr');
      const id = Number(archiveRow.dataset.customerId || 0);
      await customerApi('archive', { id, archived: 0 });
      await loadCustomers();
      
      logActivity('RESTORE_CUSTOMER', `Restored archived customer ID: ${id}`);
      showCustomers();
      alert('Customer restored successfully!');
    }
  </script>
</body>
</html>




