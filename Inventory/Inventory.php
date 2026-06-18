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
  <title>Inventory Management - Palag</title>
  <link rel="stylesheet" href="Inv_stylesheet.css">
  <link rel="stylesheet" href="../admin-theme.css">
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
</head>
<body class="system-body">
  <script>
    let machineInventoryItems = [];
    let currentMachineInventoryFilter = 'all';

    function setMachineInventoryFilter(value) {
      currentMachineInventoryFilter = value;
      loadMachineInventory();
    }

    async function fetchMachineInventoryData() {
      try {
        const response = await fetch('../api/machine_inventory.php');
        const data = await response.json();
        if (!response.ok || !data.success) {
          throw new Error(data.message || 'Failed to load machine inventory from the database.');
        }
        machineInventoryItems = data.machineInventory || [];
        loadMachineInventory();
        updateMachineInventoryGrandTotal();
        updateInventoryMetrics();
      } catch (error) {
        console.error('Unable to load machine inventory:', error);
        alert('Could not load machine inventory from database.');
      }
    }

    function getMachineInventoryItems() {
      return machineInventoryItems;
    }

    async function saveMachineInventoryData(items) {
      machineInventoryItems = items;
      try {
        const response = await fetch('../api/machine_inventory.php?action=save', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ items })
        });
        const data = await response.json();
        if (!response.ok || !data.success) {
          throw new Error(data.message || 'Failed to save machine inventory to the database.');
        }
      } catch (error) {
        console.error('Unable to save machine inventory:', error);
        alert('Could not save machine inventory to database.');
      }
    }

    function saveMachineInventoryFromTable() {
      const rows = Array.from(document.querySelectorAll('#machineInventoryTableBody tr:not(.editing)'));
      const items = rows.map(row => {
        const cells = row.querySelectorAll('td');
        return {
          rawMaterial: cells[0].textContent.trim(),
          quantity: parseInt(cells[1].textContent.trim(), 10),
          unit: cells[2].textContent.trim(),
          machineType: cells[3].textContent.trim(),
          usedFor: cells[4].textContent.trim(),
          cost: parseFloat(cells[5].textContent.replace('₱', '').replace(/,/g, '').trim())
        };
      });
      saveMachineInventoryData(items);
    }

    // Pagination state for machine inventory
    let machineInvPage = 1;
    const MACHINE_INV_PER_PAGE = 10;

    function renderMachineInvPagination(totalItems) {
      const totalPages = Math.ceil(totalItems / MACHINE_INV_PER_PAGE);
      let el = document.getElementById('machineInvPagination');
      if (!el) {
        el = document.createElement('div');
        el.id = 'machineInvPagination';
        el.style.cssText = 'display:flex;align-items:center;gap:6px;justify-content:flex-end;padding:10px 4px;flex-wrap:wrap;';
        document.getElementById('machineInventoryTableBody').closest('table').after(el);
      }
      if (totalPages <= 1) { el.innerHTML = ''; return; }
      let html = '';
      html += `<button class="btn btn-soft-brand btn-sm rounded-pill px-3" onclick="goMachineInvPage(${machineInvPage-1})" ${machineInvPage===1?'disabled':''}>‹ Prev</button>`;
      for (let i = 1; i <= totalPages; i++) {
        html += `<button class="btn btn-sm rounded-pill px-3 ${i===machineInvPage?'btn-brand':'btn-soft-brand'}" onclick="goMachineInvPage(${i})">${i}</button>`;
      }
      html += `<button class="btn btn-soft-brand btn-sm rounded-pill px-3" onclick="goMachineInvPage(${machineInvPage+1})" ${machineInvPage===totalPages?'disabled':''}>Next ›</button>`;
      html += `<span style="font-size:0.82rem;color:#888;margin-left:4px;">Page ${machineInvPage} of ${totalPages} (${totalItems} items)</span>`;
      el.innerHTML = html;
    }

    function goMachineInvPage(page) {
      const items = getMachineInventoryItems();
      const filter = currentMachineInventoryFilter;
      const visibleItems = filter === 'all' ? items : items.filter(item => item.machineType === filter);
      const totalPages = Math.ceil(visibleItems.length / MACHINE_INV_PER_PAGE);
      if (page < 1 || page > totalPages) return;
      machineInvPage = page;
      loadMachineInventory();
    }

    // Load machine inventory into table
    function loadMachineInventory() {
      const items = getMachineInventoryItems();
      const tbody = document.getElementById('machineInventoryTableBody');
      const filter = currentMachineInventoryFilter;
      const visibleItems = filter === 'all'
        ? items
        : items.filter(item => item.machineType === filter);

      tbody.innerHTML = '';

      if (visibleItems.length === 0) {
        tbody.innerHTML = '<tr><td colspan="8" class="text-center text-muted">No inventory items found for the selected machine type.</td></tr>';
        document.getElementById('machineInventoryGrandTotal').textContent = '₱0';
        return;
      }

      const totalItems = visibleItems.length;
      const totalPages = Math.ceil(totalItems / MACHINE_INV_PER_PAGE);
      if (machineInvPage > totalPages) machineInvPage = Math.max(1, totalPages);
      const start = (machineInvPage - 1) * MACHINE_INV_PER_PAGE;
      const pageItems = visibleItems.slice(start, start + MACHINE_INV_PER_PAGE);

      pageItems.forEach((item) => {
        const total = item.quantity * item.cost;
        const row = document.createElement('tr');
        row.innerHTML = `
          <td>${escapeHtml(item.rawMaterial)}</td>
          <td>${item.quantity}</td>
          <td>${escapeHtml(item.unit)}</td>
          <td>${escapeHtml(item.machineType)}</td>
          <td>${escapeHtml(item.usedFor)}</td>
          <td>₱${item.cost.toLocaleString()}</td>
          <td>₱${total.toLocaleString()}</td>
          <td class="action-cell">
            <button type="button" class="btn btn-soft-brand btn-sm rounded-pill px-3" onclick="editMachineRow(this)">Edit</button>
          </td>
        `;
        tbody.appendChild(row);
      });

      renderMachineInvPagination(totalItems);
      updateMachineInventoryGrandTotal(visibleItems);
    }

    function initializeUserDisplay() {
      const user = <?php echo json_encode($_SESSION['loggedInUser'] ?? 'Admin'); ?>;
      const role = <?php echo json_encode($_SESSION['role'] ?? 'admin'); ?>;
      document.getElementById('currentUser').textContent = user || 'User';
      document.getElementById('currentRole').textContent = role ? role.toUpperCase() : 'User';
    }

    function handleLogout() {
      window.location.href = '../Login/logout.php';
    }

    async function loadInventoryDashboardMetrics() {
      try {
        const res = await fetch('../api/inventory_dashboard.php');
        const payload = await res.json();
        if (!res.ok || !payload.success) {
          throw new Error(payload.message || 'Failed to load inventory dashboard metrics');
        }

        const totalValue = payload.totalInventoryValue ?? 0;
        const totalQty = payload.totalQuantity ?? 0;
        const lowStockCount = payload.inventoryMetrics?.lowStockCount ?? 0;
        const outOfStockCount = payload.inventoryMetrics?.outOfStockCount ?? 0;

        const vEl = document.getElementById('inventoryTotalValue');
        const qEl = document.getElementById('inventoryTotalQty');
        const lowEl = document.getElementById('inventoryLowStockCount');
        const outEl = document.getElementById('inventoryOutOfStockCount');

        if (vEl) vEl.textContent = '₱' + Number(totalValue).toLocaleString();
        if (qEl) qEl.textContent = Number(totalQty).toLocaleString();
        if (lowEl) lowEl.textContent = Number(lowStockCount).toLocaleString();
        if (outEl) outEl.textContent = Number(outOfStockCount).toLocaleString();
      } catch (err) {
        console.error('Unable to load inventory dashboard metrics:', err);
        // Keep existing fallback values
      }
    }

    window.addEventListener('DOMContentLoaded', function() {
      initializeInventoryData();
      initializeUserDisplay();
      fetchMachineInventoryData();
      loadInventoryDashboardMetrics();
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
              <a href="./Inventory.php" class="sidebar-link active">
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
          <!-- Page Title -->
          <section class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-start gap-3">
            <div class="page-title">
              <h2>Inventory Management</h2>
              <p>Monitor inventory levels, track stock movement, and optimize stock to avoid stockouts and overstock.</p>
            </div>
          </section>

          <!-- Key Metrics -->
          <section class="row row-cols-1 row-cols-md-2 row-cols-lg-3 g-3">
            <div class="col">
              <article class="card metric-card surface-card h-100">
                <div class="card-body p-4">
                  <p class="metric-label">Total Inventory Value</p>
                  <strong class="metric-value" id="inventoryTotalValue">₱0</strong>
                  <small class="text-secondary d-block mt-2">Total value of all items</small>
                </div>
              </article>
            </div>
            <div class="col">
              <article class="card metric-card surface-card h-100">
                <div class="card-body p-4">
                  <p class="metric-label">Total Quantity</p>
                  <strong class="metric-value" id="inventoryTotalQty">0</strong>
                  <small class="text-secondary d-block mt-2">Total units in stock</small>
                </div>
              </article>
            </div>
            <div class="col">
              <article class="card metric-card surface-card h-100">
                <div class="card-body p-4">
                  <p class="metric-label">Low Stock Items</p>
                  <strong class="metric-value warning" id="inventoryLowStockCount">0</strong>
                  <small class="text-secondary d-block mt-2">Need restock soon</small>
                </div>
              </article>
            </div>
            <div class="col">
              <article class="card metric-card surface-card h-100">
                <div class="card-body p-4">
                  <p class="metric-label">Out of Stock</p>
                  <strong class="metric-value danger" id="inventoryOutOfStockCount">0</strong>
                  <small class="text-secondary d-block mt-2">Urgent restocking</small>
                </div>
              </article>
            </div>
          </section>
        
          <div class="machine-inventory">

 <!-- Machine Inventory Table -->
<section class="row g-4">
  <div class="col-12">
    <article class="card surface-card h-100">
      <div class="card-body p-4">
        <div class="card-title-row mb-4">
          <div>
            <h4 class="section-heading mb-0">Machine Inventory</h4>
            <p class="section-subtitle">Track raw materials, quantities, unit costs, and total inventory value.</p>
          </div>
          <button type="button" class="btn btn-brand rounded-pill px-4" onclick="addMachineInventoryRow()">Add New Machine Inventory</button>
        </div>

        <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-3">
          <div class="d-flex gap-2 align-items-center">
            <label for="machineInventoryFilter" class="mb-0 text-secondary">Show:</label>
            <select id="machineInventoryFilter" class="form-select form-select-sm" onchange="setMachineInventoryFilter(this.value)">
              <option value="all">All Machine Types</option>
              <option value="Helmet Sanitizing Vendo Machine">Helmet Sanitizing Vendo Machine</option>
              <option value="Carwash Vendo Machine">Carwash Vendo Machine</option>
              <option value="E-Loading and Bills Payment Vendo">E-Loading and Bills Payment Vendo</option>
              <option value="Snack Vendo Machine/Drink Vendo Machine">Snack Vendo Machine/Drink Vendo Machine</option>

            </select>
          </div>
        </div>

        <div class="table-responsive table-shell">
          <table class="table align-middle">
           
        <thead>
  <tr>
    <th>Raw Material</th>
    <th>Stock Quantity</th>
    <th>Unit</th>
    <th>Machine Type</th>
    <th>Used For Machine</th>
    <th>Cost Per Unit</th>
    <th>Total Inventory Value</th>
    <th>Actions</th>
  </tr>
</thead>

<tbody id="machineInventoryTableBody">
  <tr>
    <td>Steel Sheet</td>
    <td>50</td>
    <td>kg</td>
    <td>Helmet Sanitizing Vendo Machine</td>
    <td>Vendo Machine Body / Cabinet</td>
    <td>₱120</td>
    <td>₱6,000</td>
    <td class="action-cell">
      <button type="button" class="btn btn-soft-brand btn-sm rounded-pill px-3" onclick="editMachineRow(this)">Edit</button>
    </td>
  </tr>

  <tr>
    <td>Lubricant Oil</td>
    <td>10</td>
    <td>Liters</td>
    <td>Carwash Vendo Machine</td>
    <td>Motor and Moving Parts Maintenance</td>
    <td>₱250</td>
    <td>₱2,500</td>
    <td class="action-cell">
      <button type="button" class="btn btn-soft-brand btn-sm rounded-pill px-3" onclick="editMachineRow(this)">Edit</button>
    </td>
  </tr>

  <tr>
    <td>Bolts</td>
    <td>200</td>
    <td>pcs</td>
    <td>E-Loading and Bills Payment Vendo</td>
    <td>Machine Frame Assembly</td>
    <td>₱5</td>
    <td>₱1,000</td>
    <td class="action-cell">
      <button type="button" class="btn btn-soft-brand btn-sm rounded-pill px-3" onclick="editMachineRow(this)">Edit</button>
    </td>
  </tr>
</tbody>


           <tfoot>
  <tr>
    <td colspan="6"><strong>Total Inventory Value</strong></td>
    <td><strong id="machineInventoryGrandTotal">₱9,500</strong></td>
    <td></td>
  </tr>
</tfoot>
          </table>
        </div>
      </div>
    </article>
  </div>
</section>

<script>
function toggleCustomUnit(select) {
  const customInput = select.closest('td').querySelector('.custom-unit-input');
  if (!customInput) return;
  if (select.value === '__custom__') {
    customInput.style.display = 'block';
    customInput.focus();
  } else {
    customInput.style.display = 'none';
    customInput.value = '';
  }
}

function editMachineRow(button) {
  const row = button.closest('tr');
  const cells = row.querySelectorAll('td');

  const rawMaterial = cells[0].textContent.trim();
  const quantity = cells[1].textContent.trim();
  const unit = cells[2].textContent.trim();
  const machineType = cells[3].textContent.trim();
  const usedFor = cells[4].textContent.trim();
  const cost = cells[5].textContent.replace('₱', '').replace(',', '').trim();

  row.dataset.original = JSON.stringify({ rawMaterial, quantity, unit, machineType, usedFor, cost });

  cells[0].innerHTML = `<input class="form-control form-control-sm" value="${rawMaterial}">`;
  cells[1].innerHTML = `<input type="number" class="form-control form-control-sm" value="${quantity}">`;

  const knownUnits = ['kg', 'Liters', 'pcs', 'meters', 'Gallon', 'MM'];
  const isCustomUnit = unit && !knownUnits.includes(unit);
  cells[2].innerHTML = `
    <select class="form-control form-control-sm unit-select" onchange="toggleCustomUnit(this)">
      <option ${unit === 'kg' ? 'selected' : ''}>kg</option>
      <option ${unit === 'Liters' ? 'selected' : ''}>Liters</option>
      <option ${unit === 'pcs' ? 'selected' : ''}>pcs</option>
      <option ${unit === 'meters' ? 'selected' : ''}>meters</option>
      <option ${unit === 'Gallon' ? 'selected' : ''}>Gallon</option>
      <option ${unit === 'MM' ? 'selected' : ''}>MM</option>
      <option value="__custom__" ${isCustomUnit ? 'selected' : ''}>Other (type custom)...</option>
    </select>
    <input type="text" class="form-control form-control-sm mt-1 custom-unit-input" placeholder="Type custom unit"
      style="display:${isCustomUnit ? 'block' : 'none'};" value="${isCustomUnit ? unit : ''}">
  `;

  cells[3].innerHTML = `
    <select class="form-control form-control-sm">
      <option ${machineType === 'Helmet Sanitizing Vendo Machine' ? 'selected' : ''}>Helmet Sanitizing Vendo Machine</option>
      <option ${machineType === 'Carwash Vendo Machine' ? 'selected' : ''}>Carwash Vendo Machine</option>
      <option ${machineType === 'E-Loading and Bills Payment Vendo' ? 'selected' : ''}>E-Loading and Bills Payment Vendo</option>
      <option ${machineType === 'Snack Vendo Machine/Drink Vendo Machine' ? 'selected' : ''}>Snack Vendo Machine/Drink Vendo Machine</option>


    </select>
  `;

  cells[4].innerHTML = `
    <select class="form-control form-control-sm">
      <option ${usedFor === 'Vendo Machine Body / Cabinet' ? 'selected' : ''}>Vendo Machine Body / Cabinet</option>
      <option ${usedFor === 'Motor and Moving Parts Maintenance' ? 'selected' : ''}>Motor and Moving Parts Maintenance</option>
      <option ${usedFor === 'Machine Frame Assembly' ? 'selected' : ''}>Machine Frame Assembly</option>
      <option ${usedFor === 'Coin Slot / Payment System' ? 'selected' : ''}>Coin Slot / Payment System</option>
      <option ${usedFor === 'Electrical Wiring' ? 'selected' : ''}>Electrical Wiring</option>
    </select>
  `;

  cells[5].innerHTML = `<input type="number" class="form-control form-control-sm" value="${cost}">`;

  cells[7].innerHTML = `
    <button type="button" class="btn btn-brand btn-sm rounded-pill px-3" onclick="saveMachineRow(this)">Save</button>
    <button type="button" class="btn btn-soft-danger btn-sm rounded-pill px-3" onclick="cancelMachineEdit(this)">Cancel</button>
  `;
}

function addMachineInventoryRow() {
  if (document.querySelector('#machineInventoryTableBody tr.editing')) {
    alert('Please save or cancel the current row before adding a new item.');
    return;
  }

  const row = document.createElement('tr');
  row.classList.add('editing');
  row.dataset.new = 'true';
  row.innerHTML = `
    <td><input class="form-control form-control-sm" placeholder="Raw Material"></td>
    <td><input type="number" class="form-control form-control-sm" min="0" placeholder="Quantity"></td>
    <td>
      <select class="form-control form-control-sm unit-select" onchange="toggleCustomUnit(this)">
        <option value="kg">kg</option>
        <option value="Liters">Liters</option>
        <option value="pcs">pcs</option>
        <option value="meters">meters</option>
        <option value="Gallon">Gallon</option>
        <option value="MM">MM</option>
        <option value="__custom__">Other (type custom)...</option>
      </select>
      <input type="text" class="form-control form-control-sm mt-1 custom-unit-input" placeholder="Type custom unit" style="display:none;">
    </td>
    <td>
      <select class="form-control form-control-sm">
        <option>Helmet Sanitizing Vendo Machine</option>
        <option>Carwash Vendo Machine</option>
        <option>E-Loading and Bills Payment Vendo</option>
        <option>Snack Vendo Machine/Drink Vendo Machine</option>

      </select>

    </td>
    <td>
      <select class="form-control form-control-sm">
        <option>Vendo Machine Body / Cabinet</option>
        <option>Motor and Moving Parts Maintenance</option>
        <option>Machine Frame Assembly</option>
        <option>Coin Slot / Payment System</option>
        <option>Electrical Wiring</option>
      </select>
    </td>
    <td><input type="number" class="form-control form-control-sm" min="0" placeholder="Cost"></td>
    <td>₱0</td>
    <td class="action-cell">
      <button type="button" class="btn btn-brand btn-sm rounded-pill px-3" onclick="saveMachineRow(this)">Save</button>
      <button type="button" class="btn btn-soft-danger btn-sm rounded-pill px-3" onclick="cancelMachineEdit(this)">Cancel</button>
    </td>
  `;

  document.getElementById('machineInventoryTableBody').prepend(row);
  row.querySelector('input').focus();
}

function saveMachineRow(button) {
  const row = button.closest('tr');
  const cells = row.querySelectorAll('td');

  const rawMaterial = cells[0].querySelector('input').value.trim();
  const quantity = Number(cells[1].querySelector('input').value);
  const unitSelect = cells[2].querySelector('select');
  const unitCustomInput = cells[2].querySelector('.custom-unit-input');
  const unit = unitSelect.value === '__custom__'
    ? (unitCustomInput ? unitCustomInput.value.trim() : '')
    : unitSelect.value;
  const machineType = cells[3].querySelector('select').value;
  const usedFor = cells[4].querySelector('select').value;
  const cost = Number(cells[5].querySelector('input').value);
  const total = quantity * cost;

  if (!rawMaterial || quantity <= 0 || cost < 0 || !unit) {
    alert('Please enter valid raw material, quantity, unit, and cost values.');
    return;
  }

  cells[0].textContent = rawMaterial;
  cells[1].textContent = quantity;
  cells[2].textContent = unit;
  cells[3].textContent = machineType;
  cells[4].textContent = usedFor;
  cells[5].textContent = `₱${cost.toLocaleString()}`;
  cells[6].textContent = `₱${total.toLocaleString()}`;

  cells[7].innerHTML = `
    <button type="button" class="btn btn-soft-brand btn-sm rounded-pill px-3" onclick="editMachineRow(this)">Edit</button>
  `;

  // Log activity BEFORE clearing dataset flags (so we can detect add vs edit)
  const isNew = row.dataset.new === 'true';
  if (isNew) {
    logInventoryActivity(
      'ADD_MACHINE_INVENTORY',
      `Added: ${rawMaterial} — Qty: ${quantity} ${unit}, Cost: ₱${cost.toLocaleString()}, Machine: ${machineType || 'N/A'}`
    );
  } else {
    const original = JSON.parse(row.dataset.original || '{}');
    const changes = [];
    if (original.rawMaterial !== rawMaterial) changes.push(`Name: "${original.rawMaterial}" → "${rawMaterial}"`);
    if (Number(original.quantity) !== quantity)  changes.push(`Qty: ${original.quantity} → ${quantity}`);
    if (original.unit !== unit)                  changes.push(`Unit: "${original.unit}" → "${unit}"`);
    if (original.machineType !== machineType)    changes.push(`Machine: "${original.machineType}" → "${machineType}"`);
    if (original.usedFor !== usedFor)            changes.push(`Used For: "${original.usedFor}" → "${usedFor}"`);
    if (Number(original.cost) !== cost)          changes.push(`Cost: ₱${Number(original.cost).toLocaleString()} → ₱${cost.toLocaleString()}`);
    const summary = changes.length ? changes.join(', ') : 'No changes';
    logInventoryActivity(
      'UPDATE_MACHINE_INVENTORY',
      `Updated: ${rawMaterial} — ${summary}`
    );
  }

  row.classList.remove('editing');
  delete row.dataset.new;
  delete row.dataset.original;

  // Persist changes to the database via API
  saveMachineInventoryFromTable();

  updateMachineInventoryGrandTotal();
}

function cancelMachineEdit(button) {
  const row = button.closest('tr');

  if (row.dataset.new === 'true') {
    row.remove();
    updateMachineInventoryGrandTotal();
    return;
  }

  const cells = row.querySelectorAll('td');
  const original = JSON.parse(row.dataset.original || '{}');

  cells[0].textContent = original.rawMaterial;
  cells[1].textContent = original.quantity;
  cells[2].textContent = original.unit;
  cells[3].textContent = original.machineType;
  cells[4].textContent = original.usedFor;
  cells[5].textContent = `₱${Number(original.cost).toLocaleString()}`;
  cells[6].textContent = `₱${(Number(original.quantity) * Number(original.cost)).toLocaleString()}`;

  cells[7].innerHTML = `
    <button type="button" class="btn btn-soft-brand btn-sm rounded-pill px-3" onclick="editMachineRow(this)">Edit</button>
  `;
}

function updateMachineInventoryGrandTotal() {
  let total = 0;

  document.querySelectorAll('#machineInventoryTableBody tr').forEach(row => {
    const value = row.children[6].textContent.replace('₱', '').replace(',', '').trim();
    total += Number(value || 0);
  });

  document.getElementById('machineInventoryGrandTotal').textContent = `₱${total.toLocaleString()}`;

  // Update low stock items based on machine inventory
  updateLowStockFromMachineInventory();
}

function updateLowStockFromMachineInventory() {
  const machineRows = Array.from(document.querySelectorAll('#machineInventoryTableBody tr:not(.editing)'));
  const lowStockRows = Array.from(document.querySelectorAll('#inventoryAlertTableBody tr'));

  // Clear existing machine-related low stock items
  lowStockRows.forEach(row => {
    const itemName = row.cells[1].textContent.trim();
    const isMachineItem = machineRows.some(machineRow =>
      machineRow.cells[0].textContent.trim() === itemName
    );
    if (isMachineItem) {
      row.remove();
    }
  });

  // Add low stock alerts for machine inventory items
  machineRows.forEach((machineRow, index) => {
    const rawMaterial = machineRow.cells[0].textContent.trim();
    const quantity = Number(machineRow.cells[1].textContent.trim());
    const unit = machineRow.cells[2].textContent.trim();

    let status = '';
    let reorderLevel = '';

    if (quantity === 0) {
      status = 'Out of Stock';
      reorderLevel = 'Out of Stock';
    } else if (quantity <= 25) {
      status = 'Low Stock';
      reorderLevel = 'Low Stock';
    }

    if (status) {
      const itemCode = `MCH${String(index + 1).padStart(3, '0')}`;
      const newRow = document.createElement('tr');
      const statusClass = status === 'Out of Stock' ? 'out-stock' : 'low-stock';

      newRow.innerHTML = `
        <td>${escapeHtml(itemCode)}</td>
        <td>${escapeHtml(rawMaterial)}</td>
        <td>${escapeHtml(quantity.toString())}</td>
        <td><span class="status-badge ${statusClass}">${escapeHtml(status)}</span></td>
        <td><button type="button" class="btn btn-soft-warning btn-sm rounded-pill px-3" onclick="archiveInventoryRow(this)">Archive</button></td>
      `;

      document.getElementById('inventoryAlertTableBody').appendChild(newRow);
    }
  });

  // Update dashboard metrics
  updateInventoryMetrics();
}

function updateInventoryMetrics() {
  const lowStockCount = document.querySelectorAll('#inventoryAlertTableBody tr .status-badge.low-stock').length;
  const outOfStockCount = document.querySelectorAll('#inventoryAlertTableBody tr .status-badge.out-stock').length;

  // Update the metric tiles if they exist
  const lowStockEl = document.querySelector('[data-metric="inventory-alerts"]');
  if (lowStockEl) {
    lowStockEl.textContent = lowStockCount;
  }

  const outOfStockEl = document.querySelector('[data-metric="out-of-stock"]');
  if (outOfStockEl) {
    outOfStockEl.textContent = outOfStockCount;
  }
}
</script>



          <!-- Low Stock Items Table -->
          <section class="row g-4">
            <div class="col-12">
              <article class="card surface-card h-100">
                <div class="card-body p-4">
                  <div class="card-title-row mb-4">
                    <div>
                      <h4 class="section-heading mb-0">Low Stock Items</h4>
                      <p class="section-subtitle">Archive resolved or inactive stock alerts for traceability.</p>
                    </div>
                    <button type="button" class="btn btn-soft-warning rounded-pill px-4" onclick="showInventoryArchive()">View Archive</button>
                  </div>
                  <div class="table-responsive table-shell">
                    <table class="table align-middle">
                      <thead>
                        <tr>
                          <th>Item Code</th>
                          <th>Item Name</th>
                          <th>Current Stock</th>
                          <th>Status</th>
                          <th>Actions</th>
                        </tr>
                      </thead>
                      <tbody id="inventoryAlertTableBody">
                        <!-- Low stock items will be populated automatically from machine inventory -->
                      </tbody>

          <section class="row">
            <div class="col-12">
              <div class="archive-overlay" id="inventoryArchiveOverlay" onclick="closeInventoryArchive()"></div>
              <div class="archive-drawer" id="inventoryArchiveDrawer">
                <div class="archive-drawer-header">
                  <div>
                    <h3 class="section-heading">Archived Inventory Alerts</h3>
                    <p class="section-subtitle">Resolved or inactive stock alerts that can be restored or permanently deleted.</p>
                  </div>
                  <button class="archive-drawer-close" type="button" onclick="closeInventoryArchive()">×</button>
                </div>
                <div class="archive-drawer-actions">
                  <label class="d-flex align-items-center gap-2 mb-0">
                    <input id="inventoryArchiveSelectAll" type="checkbox" onchange="toggleSelectAllInventoryArchived(this)">
                    Select All
                  </label>
                  <button type="button" class="btn btn-soft-success btn-sm rounded-pill px-3" onclick="restoreSelectedInventoryArchived()">Restore Selected</button>
                  <button type="button" class="btn btn-soft-danger btn-sm rounded-pill px-3" onclick="deleteSelectedInventoryArchived()">Delete Selected</button>
                </div>
                <div class="archive-drawer-list" id="inventoryArchiveDrawerList"></div>
                <div style="display:none;">
                  <table>
                    <tbody id="inventoryArchiveTableBody"></tbody>
                  </table>
                </div>
              </div>
            </div>
          </section>
        </div>
      </main>
    </div>
  </div>

  <script>
    const inventoryAlertTableBody = document.getElementById('inventoryAlertTableBody');
    const inventoryArchiveTableBody = document.getElementById('inventoryArchiveTableBody');
    const inventoryArchiveDrawer = document.getElementById('inventoryArchiveDrawer');
    const inventoryArchiveOverlay = document.getElementById('inventoryArchiveOverlay');
    const inventoryArchiveDrawerList = document.getElementById('inventoryArchiveDrawerList');
    const inventoryArchiveSelectAll = document.getElementById('inventoryArchiveSelectAll');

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

    function getInventoryRowValues(row) {
      const cells = row.querySelectorAll('td');
      return {
        code: cells[0].textContent.trim(),
        name: cells[1].textContent.trim(),
        currentStock: cells[2].textContent.trim(),
        status: cells[3].textContent.trim(),
        reorderLevel: cells[3].textContent.trim() // For compatibility with existing archive functions
      };
    }

    function createInventoryAlertRow(values) {
      const row = document.createElement('tr');
      const statusClass = values.status === 'Out of Stock' ? 'out-stock' : 'low-stock';
      row.innerHTML =
        '<td>' + escapeHtml(values.code) + '</td>' +
        '<td>' + escapeHtml(values.name) + '</td>' +
        '<td>' + escapeHtml(values.currentStock) + '</td>' +
        '<td><span class="status-badge ' + statusClass + '">' + escapeHtml(values.status) + '</span></td>' +
        '<td><button type="button" class="btn btn-soft-warning btn-sm rounded-pill px-3" onclick="archiveInventoryRow(this)">Archive</button></td>';
      return row;
    }

    function createInventoryArchiveRow(values) {
      const row = document.createElement('tr');
      row.innerHTML =
        '<td>' + escapeHtml(values.code) + '</td>' +
        '<td>' + escapeHtml(values.name) + '</td>' +
        '<td>' + escapeHtml(values.currentStock) + '</td>' +
        '<td>' + escapeHtml(values.status) + '</td>' +
        '<td class="action-cell">' +
          '<button type="button" class="btn btn-soft-success btn-sm rounded-pill px-3" onclick="restoreInventoryArchiveRow(this)">Restore</button> ' +
          '<button type="button" class="btn btn-soft-danger btn-sm rounded-pill px-3" onclick="deleteInventoryArchiveRow(this)">Delete</button>' +
        '</td>';
      return row;
    }

    function archiveInventoryRow(button) {
      const row = button.closest('tr');
      const values = getInventoryRowValues(row);
      inventoryArchiveTableBody.appendChild(createInventoryArchiveRow(values));
      row.remove();
      logInventoryActivity('ARCHIVE_INVENTORY_ALERT', `Archived inventory alert: ${values.name}`);
      alert('Inventory alert archived successfully!');
    }

    function showInventoryArchive() {
      populateInventoryArchiveDrawer();
      inventoryArchiveDrawer.classList.add('active');
      inventoryArchiveOverlay.classList.add('active');
    }

    function closeInventoryArchive() {
      inventoryArchiveDrawer.classList.remove('active');
      inventoryArchiveOverlay.classList.remove('active');
      if (inventoryArchiveSelectAll) {
        inventoryArchiveSelectAll.checked = false;
      }
    }

    function populateInventoryArchiveDrawer() {
      const rows = Array.from(inventoryArchiveTableBody.querySelectorAll('tr'));
      if (rows.length === 0) {
        inventoryArchiveDrawerList.innerHTML = '<div class="archive-empty-state"><p>No archived inventory alerts yet.</p></div>';
        if (inventoryArchiveSelectAll) {
          inventoryArchiveSelectAll.checked = false;
          inventoryArchiveSelectAll.disabled = true;
        }
        return;
      }

      if (inventoryArchiveSelectAll) {
        inventoryArchiveSelectAll.checked = false;
        inventoryArchiveSelectAll.disabled = false;
      }

      inventoryArchiveDrawerList.innerHTML = `
        <table class="archive-drawer-table">
          <thead>
            <tr>
              <th></th>
              <th>Code</th>
              <th>Item</th>
              <th>Stock</th>
              <th>Status</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody>
            ${rows.map(function(row, index) {
              const cells = row.querySelectorAll('td');
              return `
                <tr data-archive-index="${index}">
                  <td><input type="checkbox" class="inventory-archive-item-checkbox" data-archive-index="${index}" onchange="updateInventoryArchiveSelectAllState()"></td>
                  <td>${escapeHtml(cells[0].textContent.trim())}</td>
                  <td>${escapeHtml(cells[1].textContent.trim())}</td>
                  <td>${escapeHtml(cells[2].textContent.trim())}</td>
                  <td>${escapeHtml(cells[3].textContent.trim())}</td>
                  <td></td>
                </tr>
              `;
            }).join('')}
          </tbody>
        </table>
      `;
    }

    function updateInventoryArchiveSelectAllState() {
      const checkboxes = Array.from(document.querySelectorAll('.inventory-archive-item-checkbox'));
      const checked = checkboxes.filter(function(input) { return input.checked; });
      if (inventoryArchiveSelectAll) {
        inventoryArchiveSelectAll.checked = checkboxes.length > 0 && checked.length === checkboxes.length;
      }
    }

    function toggleSelectAllInventoryArchived(source) {
      Array.from(document.querySelectorAll('.inventory-archive-item-checkbox')).forEach(function(input) {
        input.checked = source.checked;
      });
    }

    function getSelectedInventoryArchiveIndexes() {
      return Array.from(document.querySelectorAll('.inventory-archive-item-checkbox:checked')).map(function(input) {
        return Number(input.dataset.archiveIndex);
      });
    }

    function restoreInventoryArchiveRow(button) {
      restoreInventoryArchiveTableRow(button.closest('tr'));
      closeInventoryArchive();
      alert('Inventory alert restored successfully!');
    }

    function deleteInventoryArchiveRow(button) {
      if (!confirm('Are you sure you want to permanently delete this archived inventory alert?')) return;
      const row = button.closest('tr');
      const values = getInventoryArchiveValues(row);
      row.remove();
      logInventoryActivity('DELETE_ARCHIVED_INVENTORY_ALERT', `Deleted archived inventory alert: ${values.name}`);
    }

    function getInventoryArchiveValues(row) {
      const cells = row.querySelectorAll('td');
      return {
        code: cells[0].textContent.trim(),
        name: cells[1].textContent.trim(),
        currentStock: cells[2].textContent.trim(),
        reorderLevel: cells[3].textContent.trim(),
        status: cells[4].textContent.trim()
      };
    }

    function restoreInventoryArchiveTableRow(row) {
      const values = getInventoryArchiveValues(row);
      inventoryAlertTableBody.appendChild(createInventoryAlertRow(values));
      row.remove();
      logInventoryActivity('RESTORE_INVENTORY_ALERT', `Restored inventory alert: ${values.name}`);
    }

    function restoreInventoryArchiveDrawerRow(button) {
      const index = Number(button.closest('tr').dataset.archiveIndex);
      const row = inventoryArchiveTableBody.querySelectorAll('tr')[index];
      if (row) {
        restoreInventoryArchiveTableRow(row);
        populateInventoryArchiveDrawer();
      }
    }

    function deleteInventoryArchiveDrawerRow(button) {
      if (!confirm('Are you sure you want to permanently delete this archived inventory alert?')) return;
      const index = Number(button.closest('tr').dataset.archiveIndex);
      const row = inventoryArchiveTableBody.querySelectorAll('tr')[index];
      if (row) {
        const values = getInventoryArchiveValues(row);
        row.remove();
        logInventoryActivity('DELETE_ARCHIVED_INVENTORY_ALERT', `Deleted archived inventory alert: ${values.name}`);
        populateInventoryArchiveDrawer();
      }
    }

    function restoreSelectedInventoryArchived() {
      const selected = getSelectedInventoryArchiveIndexes().sort(function(a, b) { return b - a; });
      if (!selected.length) {
        alert('Please select at least one archived inventory alert to restore.');
        return;
      }
      selected.forEach(function(index) {
        const row = inventoryArchiveTableBody.querySelectorAll('tr')[index];
        if (row) {
          restoreInventoryArchiveTableRow(row);
        }
      });
      closeInventoryArchive();
      alert('Selected archived inventory alerts have been restored.');
    }

    function deleteSelectedInventoryArchived() {
      const selected = getSelectedInventoryArchiveIndexes().sort(function(a, b) { return b - a; });
      if (!selected.length) {
        alert('Please select at least one archived inventory alert to delete.');
        return;
      }
      if (!confirm('Are you sure you want to permanently delete the selected archived inventory alerts?')) return;
      selected.forEach(function(index) {
        const row = inventoryArchiveTableBody.querySelectorAll('tr')[index];
        if (row) {
          const values = getInventoryArchiveValues(row);
          row.remove();
          logInventoryActivity('DELETE_ARCHIVED_INVENTORY_ALERT', `Deleted archived inventory alert: ${values.name}`);
        }
      });
      closeInventoryArchive();
      alert('Selected archived inventory alerts have been deleted.');
    }

    function logInventoryActivity(action, details) {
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

    // Chart.js color scheme
    const colors = {
      primary: '#4fd5f0',
      success: '#57c49d',
      warning: '#f4b84e',
      danger: '#e9726d',
      info: '#2f5f9d',
      dark: '#070912'
    };

    // Inventory Value Chart
    const ctx1 = document.getElementById('inventoryValueChart').getContext('2d');
    new Chart(ctx1, {
      type: 'line',
      data: {
        labels: ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun'],
        datasets: [{
          label: 'Inventory Value',
          data: [4500000, 5200000, 6100000, 5800000, 7400000, 12456000],
          borderColor: colors.primary,
          backgroundColor: 'rgba(79, 213, 240, 0.1)',
          borderWidth: 3,
          fill: true,
          tension: 0.4,
          pointRadius: 5,
          pointBackgroundColor: colors.primary
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: { display: false }
        },
        scales: {
          y: {
            ticks: { color: '#b9c2d9', callback: (v) => '₱' + (v/1000000).toFixed(1) + 'M' },
            grid: { color: 'rgba(79, 213, 240, 0.1)' }
          },
          x: { ticks: { color: '#b9c2d9' }, grid: { display: false } }
        }
      }
    });

    // Category Chart
    const ctx2 = document.getElementById('categoryChart').getContext('2d');
    new Chart(ctx2, {
      type: 'doughnut',
      data: {
        labels: ['Raw Materials', 'Finished Goods', 'WIP', 'MICS', 'Packaging'],
        datasets: [{
          data: [34, 25, 18, 15, 8],
          backgroundColor: [colors.primary, colors.success, colors.warning, colors.danger, colors.info]
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { labels: { color: '#b9c2d9' } } }
      }
    });

    // Status Chart
    const ctx3 = document.getElementById('statusChart').getContext('2d');
    new Chart(ctx3, {
      type: 'doughnut',
      data: {
        labels: ['In Stock', 'Low Stock', 'Out of Stock', 'On Order'],
        datasets: [{
          data: [69, 18, 8, 5],
          backgroundColor: [colors.success, colors.warning, colors.danger, colors.info]
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { labels: { color: '#b9c2d9' } } }
      }
    });

    // Top Items Chart
    const ctx4 = document.getElementById('topItemsChart').getContext('2d');
    new Chart(ctx4, {
      type: 'bar',
      data: {
        labels: ['Item 1', 'Item 2', 'Item 3', 'Item 4', 'Item 5', 'Item 6', 'Item 7', 'Item 8', 'Item 9', 'Item 10'],
        datasets: [{
          label: 'Value',
          data: [4000000, 3200000, 2800000, 2400000, 1800000, 1500000, 1200000, 1000000, 800000, 600000],
          backgroundColor: colors.primary
        }]
      },
      options: {
        indexAxis: 'y',
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: {
          x: {
            ticks: { color: '#b9c2d9', callback: (v) => '₱' + (v/1000000).toFixed(1) + 'M' },
            grid: { color: 'rgba(79, 213, 240, 0.1)' }
          },
          y: { ticks: { color: '#b9c2d9' }, grid: { display: false } }
        }
      }
    });

    // Movement Chart
    const ctx5 = document.getElementById('movementChart').getContext('2d');
    new Chart(ctx5, {
      type: 'bar',
      data: {
        labels: ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun'],
        datasets: [
          {
            label: 'In',
            data: [5000, 3500, 4200, 6100, 5800, 7400],
            backgroundColor: colors.success
          },
          {
            label: 'Out',
            data: [3000, 2200, 3100, 4500, 3900, 5100],
            backgroundColor: colors.danger
          }
        ]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { labels: { color: '#b9c2d9' } } },
        scales: {
          y: { ticks: { color: '#b9c2d9' }, grid: { color: 'rgba(79, 213, 240, 0.1)' } },
          x: { ticks: { color: '#b9c2d9' }, grid: { display: false } }
        }
      }
    });
  </script>
</body>
</html>




