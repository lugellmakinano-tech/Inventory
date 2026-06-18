<?php
require_once __DIR__ . '/../Includes/auth.php';
requireLogin();
requireRole(['owner']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>Inventory Logs</title>
  <link rel="stylesheet" href="InventoryLogs.css">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">

</head>
<body>
  <!-- =========================
       SIDEBAR
  ========================= -->

  <aside class="sidebar">

    <div class="logo">
      OWNER PORTAL
    </div>

    <div class="nav-title">
      NAVIGATION
    </div>

    <div class="nav-menu">

      <a class="nav-item" data-view="dashboard" href="Monitoring.php" style="text-decoration:none;">
        <h3>Dashboard</h3>
        <p>Owner overview and monitoring</p>
      </a>

      <a class="nav-item active" data-view="inventory-logs" href="InventoryLogs.php" style="text-decoration:none;" aria-current="page">
        <h3>Inventory Logs</h3>
        <p>Monitor stock movement and updates</p>
      </a>

      <a class="nav-item" data-view="orders" href="Orders.php" style="text-decoration:none;">
        <h3>Orders</h3>
        <p>Track customer transactions</p>
      </a>

      
      <!-- LOGGED IN AS / LOG OUT (under Analytics) -->
      <div class="sidebar-footer">
        <div class="sidebar-footer-label">Logged In As</div>
        <div class="sidebar-footer-role">Owner</div>
        <a class="sidebar-logout" href="../Login/logout.php">Log Out</a>
      </div>

    </div>

  </aside>

  <!-- =========================
       MAIN
  ========================= -->

  <main class="main">

    <div class="wrap">

      <section class="inventory-logs" aria-label="Inventory Logs">


      <div class="inventory-header box-title" style="margin-bottom:18px;">
        <h2 style="margin:0; font-size:1.4rem; color:var(--gold);">Inventory Logs</h2>
        <div class="top-actions">
          <a class="back-link" href="./Monitoring.php">
            <button class="btn" type="button">Back to Monitoring</button>
          </a>
          <button class="btn" id="btn-export" type="button">Export</button>
        </div>
      </div>

  <div class="filters" id="ownerLogFilters">
        <input
          id="log-search"
          type="text"

          placeholder="Search item..."
          class="input"
          style="min-width:260px; flex:1;"
        />

        <select id="log-action" class="input" style="min-width:220px; flex:0;">
          <option value="all">All actions</option>
          <option value="updated">Updated</option>
          <option value="added">Added</option>
          <option value="removed">Removed</option>
          <option value="low">Low Stock</option>
        </select>

        <button class="btn" id="btn-reset" type="button">Reset</button>
      </div>

      <div class="inventory-table box" style="padding:0; overflow:hidden;">
        <table class="table">
          <thead>
            <tr>
              <th>Date/Time</th>
              <th>Item</th>
              <th>Action</th>
              
              <th>By</th>
              <th>Notes</th>
            </tr>
          </thead>
          <tbody id="logs-body">
            <!-- injected by JS -->
          </tbody>
        </table>
      </div>

      <!-- =========================
           MACHINE INVENTORY (VIEWER)
      ========================= -->
      <div style="height:22px;"></div>

      <div class="inventory-header box-title" style="margin-bottom:18px;">
        <h2 style="margin:0; font-size:1.25rem; color:var(--gold);">Machine Inventory</h2>
        <div class="top-actions">
          <select id="machineInventoryFilter" class="input" style="min-width:260px; flex:0;">
            <option value="all">All Machine Types</option>
            <option value="Helmet Sanitizing Vendo Machine">Helmet Sanitizing Vendo Machine</option>
            <option value="Carwash Vendo Machine">Carwash Vendo Machine</option>
            <option value="E-Loading and Bills Payment Vendo">E-Loading and Bills Payment Vendo</option>
          </select>
        </div>
      </div>

      <div class="inventory-table box" style="padding:0; overflow:hidden;">
        <table class="table">
          <thead>
            <tr>
              <th>Raw Material</th>
              <th>Stock Quantity</th>
              <th>Unit</th>
              <th>Machine Type</th>
              <th>Used For Machine</th>
              <th>Cost Per Unit</th>
              <th>Total Inventory Value</th>
            </tr>
          </thead>
          <tbody id="ownerMachineInventoryTableBody">
            <!-- injected by JS -->
          </tbody>
        </table>
      </div>

    </section>


  </div>

  <script>
    // =========================
    // INVENTORY LOGS (EXISTING)
    // =========================
    let logs = [];

    // =========================
    // MACHINE INVENTORY (VIEWER)
    // =========================
    let machineInventoryItems = [];
    let currentMachineInventoryFilter = 'all';



    function setMachineInventoryFilter(value) {
      currentMachineInventoryFilter = value;
      renderMachineInventoryTable();
    }

    async function fetchMachineInventoryData() {
      const res = await fetch('../api/machine_inventory.php');
      const data = await res.json();
      if (!res.ok || !data.success) {
        throw new Error(data.message || 'Failed to load machine inventory');
      }
      machineInventoryItems = data.machineInventory || [];
      renderMachineInventoryTable();
    
      // Hook up filter dropdown if present
      const filterEl = document.getElementById('machineInventoryFilter');
      if (filterEl && !filterEl.dataset.boundToMachineInventory) {
        filterEl.addEventListener('change', (e) => setMachineInventoryFilter(e.target.value));
        filterEl.dataset.boundToMachineInventory = 'true';
      }

    }

    function renderMachineInventoryTable() {
      const tbody = document.getElementById('ownerMachineInventoryTableBody');
      if (!tbody) return;

      const filter = currentMachineInventoryFilter;
      const visibleItems = filter === 'all'
        ? machineInventoryItems
        : machineInventoryItems.filter(item => item.machineType === filter);

      tbody.innerHTML = '';

      if (!visibleItems.length) {
        tbody.innerHTML = '<tr><td colspan="7" style="color:#888; text-align:center; padding:18px;">No machine inventory items found.</td></tr>';
        return;
      }

      visibleItems.forEach(item => {
        const quantity = Number(item.quantity ?? 0);
        const cost = Number(item.cost ?? 0);
        const total = quantity * cost;

        const row = document.createElement('tr');
        row.innerHTML = `
          <td>${escapeHtml(item.rawMaterial ?? '')}</td>
          <td>${quantity.toLocaleString()}</td>
          <td>${escapeHtml(item.unit ?? '')}</td>
          <td>${escapeHtml(item.machineType ?? '')}</td>
          <td>${escapeHtml(item.usedFor ?? '')}</td>
          <td>₱${cost.toLocaleString()}</td>
          <td>₱${total.toLocaleString()}</td>
        `;
        tbody.appendChild(row);
      });
    }

    // keep escapeHtml shared by both sections
    function escapeHtml(value) {
      return String(value).replace(/[&<>"']/g, function(char) {
        return {
          '&': '&amp;',
          '<': '<',
          '>': '>',
          '"': '"',
          "'": '&#39;'
        }[char];
      });
    }




    async function fetchInventoryLogs() {
      try {
        // Reuse the existing logging API pattern used elsewhere in the project.
        // If this endpoint returns empty array, the page will show "No logs found".
        const res = await fetch('../Logs Records/Logrecords.php', {

          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
          body: 'request=get_logs'
        });

        const data = await res.json();
        // Expected from Logrecords.php get_logs: [{user, role, action, details, timestamp}, ...]
        // Map those into this page's table format.
        if (!Array.isArray(data)) return [];

        return data.map((row) => {
          const actionRaw = (row.action || '').toString();
          const detailsRaw = (row.details || '').toString();
          // Try to reuse existing naming:
          // - action: added/updated/removed/low (if your backend uses them)
          // - item: from details (fallback)
          const itemGuess = detailsRaw.includes(':') ? detailsRaw.split(':')[1].trim() : detailsRaw;
          const deltaGuess = '';

          return {
            dt: row.timestamp ? new Date(row.timestamp).toLocaleString() : '',
            item: itemGuess || 'Unknown',
            action: actionRaw || 'updated',
            delta: deltaGuess,
            by: row.user || 'Unknown',
            notes: detailsRaw || ''
          };
        });

      } catch (e) {
        console.error('Failed to fetch inventory logs:', e);
        return [];
      }
    }


    const actionSelect = document.getElementById('log-action');
    const searchInput = document.getElementById('log-search');
    const logsBody = document.getElementById('logs-body');

    // Pagination (logs): show at least 10 per page
    const LOGS_PER_PAGE = 10;
    let logsPage = 1;
    let _lastFilteredLogs = [];


    // Inventory Logs page sidebar: make links consistent with other pages
    // (this keeps styling consistent and avoids mismatched active states)
    document.querySelectorAll('.nav-item[data-view]').forEach((el) => {
      el.classList.toggle('active', el.dataset.view === 'inventory-logs');
    });

    // Ensure the active link visually matches sidebar CSS expectations
    // by toggling the existing active class.
    const navActiveLink = document.querySelector('.nav-item.active');
    if (navActiveLink && navActiveLink.dataset.view !== 'inventory-logs') {
      navActiveLink.classList.remove('active');
    }

    const inventoryNavEl = document.querySelector('.nav-item[data-view="inventory-logs"]');
    if (inventoryNavEl) inventoryNavEl.classList.add('active');


    const actionLabel = (a) => {
      switch (a) {
        case 'added': return 'Added';
        case 'updated': return 'Updated';
        case 'removed': return 'Removed';
        case 'low': return 'Low Stock';
        default: return a;
      }
    };

    function renderLogs() {
      const q = (searchInput.value || '').trim().toLowerCase();
      const action = actionSelect.value;

      // guard if backend returns unexpected shape
      const safeLogs = Array.isArray(logs) ? logs : [];

      let filtered = safeLogs.slice();
      if (q) filtered = filtered.filter(l => String(l.item || '').toLowerCase().includes(q));
      if (action !== 'all') filtered = filtered.filter(l => String(l.action || '') === action);

      _lastFilteredLogs = filtered;
      logsPage = 1;

      const totalPages = Math.max(1, Math.ceil(filtered.length / LOGS_PER_PAGE));
      const start = (logsPage - 1) * LOGS_PER_PAGE;
      const pageItems = filtered.slice(start, start + LOGS_PER_PAGE);

      if (!pageItems.length) {
        logsBody.innerHTML = `
          <tr>
            <td colspan="6" style="padding:18px; color:#aaa; text-align:center;">No logs found.</td>
          </tr>
        `;
        // remove pagination if exists
        const pagEl0 = document.getElementById('ownerLogsPagination');
        if (pagEl0) pagEl0.remove();
        return;
      }

      logsBody.innerHTML = pageItems.map(l => {
        return `
          <tr>
            <td>${l.dt ?? ''}</td>
            <td>${l.item ?? ''}</td>
            <td>${actionLabel(l.action)}</td>
            <td>${l.by ?? ''}</td>
            <td>${l.notes ?? ''}</td>
          </tr>
        `;
      }).join('');

      renderLogsPagination(totalPages, filtered.length);
    }

    function renderLogsPagination(totalPages, totalItems) {
      let el = document.getElementById('ownerLogsPagination');
      if (!el) {
        el = document.createElement('div');
        el.id = 'ownerLogsPagination';
        el.style.cssText = 'display:flex;align-items:center;gap:6px;justify-content:flex-end;padding:10px 4px;flex-wrap:wrap;';
        const table = document.getElementById('logs-body')?.closest('table');
        if (table) table.after(el);
      }

      if (totalPages <= 1) {
        el.innerHTML = '';
        return;
      }

      let html = '';
      html += `<button class="btn btn-soft-brand btn-sm rounded-pill px-3" onclick="goOwnerLogsPage(${logsPage - 1})" ${logsPage === 1 ? 'disabled' : ''}>‹ Prev</button>`;
      for (let i = 1; i <= totalPages; i++) {
        html += `<button class="btn btn-sm rounded-pill px-3 ${i === logsPage ? 'btn-brand' : 'btn-soft-brand'}" onclick="goOwnerLogsPage(${i})">${i}</button>`;
      }
      html += `<button class="btn btn-soft-brand btn-sm rounded-pill px-3" onclick="goOwnerLogsPage(${logsPage + 1})" ${logsPage === totalPages ? 'disabled' : ''}>Next ›</button>`;
      html += `<span style="font-size:0.82rem;color:#888;margin-left:4px;">Page ${logsPage} of ${totalPages} (${totalItems} logs)</span>`;
      el.innerHTML = html;
    }

    // expose for inline onclick
    window.goOwnerLogsPage = function(page) {
      const filtered = _lastFilteredLogs;
      if (!Array.isArray(filtered)) return;
      const totalPages = Math.max(1, Math.ceil(filtered.length / LOGS_PER_PAGE));
      if (page < 1 || page > totalPages) return;
      logsPage = page;

      const start = (logsPage - 1) * LOGS_PER_PAGE;
      const pageItems = filtered.slice(start, start + LOGS_PER_PAGE);

      logsBody.innerHTML = pageItems.map(l => {
        return `
          <tr>
            <td>${l.dt ?? ''}</td>
            <td>${l.item ?? ''}</td>
            <td>${actionLabel(l.action)}</td>
            <td>${l.by ?? ''}</td>
            <td>${l.notes ?? ''}</td>
          </tr>
        `;
      }).join('');

      renderLogsPagination(totalPages, filtered.length);
    };



    document.getElementById('btn-reset').addEventListener('click', () => {
      searchInput.value = '';
      actionSelect.value = 'all';
      renderLogs();
    });

    document.getElementById('btn-export').addEventListener('click', () => {
      const q = (searchInput.value || '').trim().toLowerCase();
      const action = actionSelect.value;

      let filtered = logs.slice();
      if (q) filtered = filtered.filter(l => l.item.toLowerCase().includes(q));
      if (action !== 'all') filtered = filtered.filter(l => l.action === action);

      const headers = ['Date/Time','Item','Action','Qty Change','By','Notes'];
      const rows = filtered.map(l => [l.dt, l.item, actionLabel(l.action), l.delta, l.by, l.notes]);

      const csv = [headers, ...rows]
        .map(r => r.map(v => `"${String(v).replaceAll('"','""')}"`).join(','))
        .join('\n');

      const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
      const url = URL.createObjectURL(blob);

      const a = document.createElement('a');
      a.href = url;
      a.download = `inventory-logs-${new Date().toISOString().slice(0,10)}.csv`;
      document.body.appendChild(a);
      a.click();
      a.remove();
      URL.revokeObjectURL(url);
    });

    // Re-render on changes for better UX
    actionSelect.addEventListener('change', renderLogs);
    searchInput.addEventListener('input', renderLogs);

    // Load real logs, then render.
    logsBody.innerHTML = `
      <tr>
        <td colspan="6" style="padding:18px; color:#aaa; text-align:center;">Loading logs...</td>
      </tr>
    `;

    (async () => {
      logs = await fetchInventoryLogs();
      renderLogs();

      // Load and render machine inventory (viewer-only)
      try {
        await fetchMachineInventoryData();
      } catch (e) {
        console.error('Failed to load machine inventory on Owner page:', e);
        const tbody = document.getElementById('ownerMachineInventoryTableBody');
        if (tbody) {
          tbody.innerHTML = '<tr><td colspan="7" style="color:#888; text-align:center; padding:18px;">Unable to load machine inventory.</td></tr>';
        }
      }
    })();
  </script>
</body>
</html>




