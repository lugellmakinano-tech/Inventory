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
  <title>Owner Monitoring Dashboard</title>
  <link rel="stylesheet" href="Monitoring.css">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
</head>
<body>
  <aside class="sidebar">
    <div class="logo">OWNER PORTAL</div>
    <div class="nav-title">NAVIGATION</div>
    <div class="nav-menu">
      <a class="nav-item active" data-view="dashboard" href="Monitoring.php" style="text-decoration:none;" aria-current="page">
        <h3>Dashboard</h3>
        <p>Owner overview and monitoring</p>
      </a>
      <a class="nav-item" data-view="inventory-logs" href="InventoryLogs.php" style="text-decoration:none;">
        <h3>Inventory Logs</h3>
        <p>Monitor stock movement and updates</p>
      </a>
      <a class="nav-item" data-view="orders" href="Orders.php" style="text-decoration:none;">
        <h3>Orders</h3>
        <p>Track customer transactions</p>
      </a>
      
    </div>
  </aside>

  <main class="main">
    <div class="topbar">
      <h1>Owner Monitoring Dashboard</h1>
      <div class="owner-profile" id="ownerName">Owner Account</div>
      <div class="owner-profile-sub" id="ownerRole" style="opacity:.85; margin-top:6px;">Owner</div>
      <div style="margin-top:16px; display:flex; justify-content:flex-start;">
        <a class="back-link" href="../Login/logout.php" style="text-decoration:none;">
          <button class="btn" type="button">Log Out</button>
        </a>
      </div>
    </div>

    <section class="top-cards">
      <div class="card">
        <span>Total Revenue</span>
        <h2 id="totalRevenueValue">Loading...</h2>
      </div>

      <div class="card">
        <span>Today's Orders</span>
        <h2 id="todaysOrdersValue">Loading...</h2>
      </div>

      <div class="card">
        <span>Critical Alerts</span>
        <h2 id="criticalAlertsValue">Loading...</h2>
      </div>
    </section>

    <section class="monitoring">
      <div class="left-side">
        <div class="box">
          <div class="box-title">
            <h2>Live Activity Monitoring</h2>
            <div class="live"></div>
          </div>
          <div class="activity-list" id="activityList"></div>
        </div>
      </div>

      <div class="right-side">
        <div class="box">
          <div class="box-title">
            <h2>System Alerts</h2>
          </div>
          <div id="alertsContainer"></div>
        </div>
      </div>
    </section>
  </main>

  <script>
    const $ = (id) => document.getElementById(id);

    function money(n) {
      const num = Number(n) || 0;
      try {
        return '₱' + num.toLocaleString(undefined, { maximumFractionDigits: 0 });
      } catch {
        return '₱' + num;
      }
    }

    function renderActivities(activities) {
      const el = $('activityList');
      if (!activities || !activities.length) {
        el.innerHTML = `
          <div class="activity" style="justify-content:center;">
            <div class="activity-left" style="gap:10px;">
              <div class="icon" style="width:42px; height:42px;">•</div>
              <div>
                <h4>No recent activity</h4>
                <p>Waiting for real updates from the backend.</p>
              </div>
            </div>
          </div>`;
        return;
      }

      const items = activities.slice(0, 4).map(a => `
        <div class="activity">
          <div class="activity-left">
            <div class="icon">${a.icon || '✓'}</div>
            <div>
              <h4>${a.title}</h4>
              <p>${a.subtitle}</p>
            </div>
          </div>
          <div class="time">${a.time || ''}</div>
        </div>`).join('');

      el.innerHTML = items;
    }

    function renderAlerts(alerts) {
      const container = $('alertsContainer');
      if (!alerts || !alerts.length) {
        container.innerHTML = `
          <div class="alert" style="background:rgba(255,255,255,0.03); border:1px solid rgba(255,255,255,0.05);">
            <h3 style="margin-bottom:8px;">No alerts</h3>
            <p>Real-time alert data will appear here.</p>
          </div>`;
        return;
      }

      container.innerHTML = alerts.slice(0, 2).map(a => `
        <div class="alert ${a.kind || ''}">
          <h3>${a.title}</h3>
          <p>${a.message}</p>
        </div>`).join('');
    }

    async function loadDashboardNumbers() {
      try {
        // Revenue/orders/critical alerts are not available from existing API endpoints for Owner.
        // Until a dedicated endpoint exists, we load real inventory metrics as a proxy for alerts.
        const inv = await fetch('../api/inventory_dashboard.php');
        const payload = await inv.json();

        if (!payload || !payload.success) throw new Error(payload?.message || 'inventory_dashboard failed');

        $('criticalAlertsValue').textContent = String(payload?.inventoryMetrics?.lowStockCount ?? 0);
        $('totalRevenueValue').textContent = money(payload?.totalInventoryValue ?? 0);
        $('todaysOrdersValue').textContent = '—';

        // Activities & alerts should come from activity_logs.
        // For now, we attempt to load the latest activity logs from Logrecords.php.
        let acts = [];
        try {
          const res = await fetch('../Logs Records/Logrecords.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
            body: 'request=get_logs'
          });
          const logs = await res.json();

          if (Array.isArray(logs)) {
            const latest = logs.slice().reverse().slice(0, 4);
            acts = latest.map((l) => {
              const dt = l.timestamp ? new Date(l.timestamp) : new Date();
              const time = dt.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
              const actionText = String(l.action || '').toLowerCase();
              const details = String(l.details || '');

              let title = 'Activity Updated';
              let subtitle = details || 'System change detected.';
              let icon = '✓';

              if (actionText.includes('low') || details.toLowerCase().includes('low')) {
                title = 'Low Stock Alert';
                icon = '!';
              } else if (details.toLowerCase().includes('customer')) {
                title = 'Customer Added';
                icon = '+';
              } else if (details.toLowerCase().includes('order')) {
                title = 'Transaction Completed';
                icon = '$';
              } else if (details.toLowerCase().includes('update') || details.toLowerCase().includes('changed')) {
                title = 'Inventory Updated';
                icon = '✓';
              }

              return { title, subtitle, icon, time };
            });
          }
        } catch (e) {
          // ignore
        }

        renderActivities(acts);

        // Alerts derived from low stock count (real inventory proxy)
        const lowCount = Number(payload?.inventoryMetrics?.lowStockCount ?? 0);
        const alerts = [];
        if (lowCount > 0) {
          alerts.push({
            kind: 'danger',
            title: 'Low Stock Warning',
            message: `${lowCount} products need immediate restocking.`
          });
        }

        if (alerts.length === 0) {
          alerts.push({
            kind: 'success',
            title: 'System Stable',
            message: 'No critical system issues detected.'
          });
        }

        renderAlerts(alerts);
      } catch (e) {
        // fallback
        $('criticalAlertsValue').textContent = '0';
        $('totalRevenueValue').textContent = money(0);
        $('todaysOrdersValue').textContent = '—';
        renderActivities([]);
        renderAlerts([]);
      }
    }

    document.addEventListener('DOMContentLoaded', loadDashboardNumbers);
  </script>
</body>
</html>

