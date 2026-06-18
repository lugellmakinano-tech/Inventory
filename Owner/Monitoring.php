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
  <!-- =========================
       SIDEBAR
  ========================= -->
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
    <!-- TOPBAR -->
    <div class="topbar">
      <h1>Owner Monitoring Dashboard</h1>  
    </div>

    <!-- TOP CARDS -->
    <section class="top-cards">
      <div class="card">
        <span>Total Revenue</span>
        <h2 id="totalRevenueValue">No data</h2>
      </div>

      <div class="card">
        <span>Today's Orders</span>
        <h2 id="todaysOrdersValue">No data</h2>
      </div>

      <div class="card">
        <span>Critical Alerts</span>
        <h2 id="criticalAlertsValue">No data</h2>
      </div>
    </section>

    <!-- MONITORING -->
    <section class="monitoring">
      <!-- LEFT -->
      <div class="left-side">
        <div class="box">
          <div class="box-title">
            <h2>Live Activity Monitoring</h2>
            <div class="live"></div>
          </div>

          <div class="activity-list" id="activityList">
            <div class="activity" style="justify-content:center;">
              <div class="activity-left" style="gap:10px;">
                <div class="icon" style="width:42px; height:42px;">•</div>
                <div>
                  <h4>No recent activity</h4>
                  <p>Waiting for real updates from the backend.</p>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- RIGHT -->
      <div class="right-side">
        <div class="box">
          <div class="box-title">
            <h2>System Alerts</h2>
          </div>

          <div class="alert" style="background:rgba(255,255,255,0.03); border:1px solid rgba(255,255,255,0.05);">
            <h3 style="margin-bottom:8px;">No alerts</h3>
            <p>Real-time alert data will appear here.</p>
          </div>
        </div>

        <!-- SUMMARY -->
      </div>
    </section>
  </main>

  <script>
    // Load real data for Dashboard cards + live activity + alerts
    async function loadOwnerMonitoring() {
      const el = (id) => document.getElementById(id);

      try {
        // Dashboard numbers: use inventory_dashboard API as real proxy for now
        const invRes = await fetch('../api/inventory_dashboard.php');
        const inv = await invRes.json();
        if (inv && inv.success) {
          const lowCount = Number(inv.inventoryMetrics?.lowStockCount ?? 0);
          el('criticalAlertsValue').textContent = String(lowCount);
          const totalRevenue = Number(inv.totalInventoryValue ?? 0);
          el('totalRevenueValue').textContent = '₱' + totalRevenue.toLocaleString(undefined, { maximumFractionDigits: 0 });
          el('todaysOrdersValue').textContent = '—';
        }

        // Live activities: map latest server log records into dashboard activity cards
        let activities = [];
        try {
          const logsRes = await fetch('../Logs Records/Logrecords.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
            body: 'request=get_logs'
          });
          const logs = await logsRes.json();

          if (Array.isArray(logs) && logs.length) {
            const latest = logs.slice().reverse().slice(0, 4);
            activities = latest.map((l) => {
              const dt = l.timestamp ? new Date(l.timestamp) : null;
              const time = dt ? dt.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) : '';
              const details = String(l.details || '');
              const action = String(l.action || '').toLowerCase();

              let title = 'Inventory Updated';
              let subtitle = details || 'System change detected.';
              let icon = '✓';

              if (details.toLowerCase().includes('low') || action.includes('low') || details.toLowerCase().includes('low stock')) {
                title = 'Low Stock Alert';
                icon = '!';
              } else if (details.toLowerCase().includes('customer')) {
                title = 'Customer Added';
                icon = '+';
              } else if (details.toLowerCase().includes('order')) {
                title = 'Transaction Completed';
                icon = '$';
              }

              return { title, subtitle, icon, time };
            });
          }
        } catch (e) {
          activities = [];
        }

        const activityList = el('activityList');
        if (activityList) {
          if (!activities.length) {
            activityList.innerHTML = `
              <div class="activity" style="justify-content:center;">
                <div class="activity-left" style="gap:10px;">
                  <div class="icon" style="width:42px; height:42px;">•</div>
                  <div>
                    <h4>No recent activity</h4>
                    <p>Waiting for real updates from the backend.</p>
                  </div>
                </div>
              </div>
            `;
          } else {
            activityList.innerHTML = activities.map((a) => `
              <div class="activity">
                <div class="activity-left">
                  <div class="icon">${a.icon}</div>
                  <div>
                    <h4>${a.title}</h4>
                    <p>${a.subtitle}</p>
                  </div>
                </div>
                <div class="time">${a.time}</div>
              </div>
            `).join('');
          }
        }

        // Alerts: derive from lowStockCount
        const alerts = [];
        const lowCount = Number(inv?.inventoryMetrics?.lowStockCount ?? 0);
        if (lowCount > 0) {
          alerts.push({ kind: 'danger', title: 'Low Stock Warning', message: `${lowCount} products need immediate restocking.` });
        } else {
          alerts.push({ kind: 'success', title: 'System Stable', message: 'No critical system issues detected.' });
        }

        const rightBox = document.querySelector('.right-side .box');
        const alertsHtml = alerts.map(a => `
          <div class="alert ${a.kind}">
            <h3>${a.title}</h3>
            <p>${a.message}</p>
          </div>
        `).join('');

        // Replace existing placeholder alert block (the first .alert in right box)
        if (rightBox) {
          const existing = rightBox.querySelector('.alert');
          if (existing) existing.remove();
          rightBox.insertAdjacentHTML('beforeend', alertsHtml);
        }

      } catch (e) {
        // keep placeholders
      }
    }

    document.addEventListener('DOMContentLoaded', loadOwnerMonitoring);
  </script>
</body>
</html>

