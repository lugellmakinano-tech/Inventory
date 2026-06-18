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
  <title>Orders</title>
  <link rel="stylesheet" href="Orders.css">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">

</head>
<body>

  <aside class="sidebar">
    <div class="logo">OWNER PORTAL</div>
    <div class="nav-title">NAVIGATION</div>

    <div class="nav-menu">

      <a class="nav-item" data-view="dashboard" href="Monitoring.php" style="text-decoration:none;">
        <h3>Dashboard</h3>
        <p>Owner overview and monitoring</p>
      </a>

      <a class="nav-item" data-view="inventory-logs" href="InventoryLogs.php" style="text-decoration:none;">
        <h3>Inventory Logs</h3>
        <p>Monitor stock movement and updates</p>
      </a>

      <a class="nav-item active" data-view="orders" href="Orders.php" style="text-decoration:none;" aria-current="page">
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

  <main class="main">
    <div class="wrap">

      <section aria-label="Orders" class="orders-section">
        <div class="box-title">
          <h2 style="margin:0; font-size:1.4rem; color:var(--gold);">Orders</h2>
          <div class="top-actions">
            <a class="back-link" href="./Monitoring.php"><button class="btn" type="button">Back to Monitoring</button></a>
            <button class="btn" id="btn-export" type="button">Export</button>
          </div>
        </div>

        <div class="filters">
          <input id="order-search" class="input" type="text" placeholder="Search order, customer, item..." style="min-width:260px; flex:1;" />

          <select id="order-status" class="input" style="min-width:220px; flex:0;">
            <option value="all">All statuses</option>
            <option value="pending">Pending</option>
            <option value="paid">Paid</option>
            <option value="processing">Processing</option>
            <option value="completed">Completed</option>
            <option value="cancelled">Cancelled</option>
            <option value="refunded">Refunded</option>
          </select>

          <input id="date-from" class="input" type="date" style="min-width:180px;" />
          <input id="date-to" class="input" type="date" style="min-width:180px;" />

          <button class="btn" id="btn-reset" type="button">Reset</button>
        </div>

        <div class="box" style="padding:0; overflow:hidden;">
          <table>
            <thead>
              <tr>
                <th>Date</th>
                <th>Order #</th>
                <th>Customer</th>
                <th>Items</th>
                <th>Status</th>
                <th>Total</th>
                <th>Payment</th>
              </tr>
            </thead>
            <tbody id="orders-body">
              <!-- injected -->
            </tbody>
          </table>
        </div>
      </section>

    </div>
  </main>

  <script>
    // Real data (fake sample orders removed)
    let orders = [];

    // Map backend order shape into this page's expected shape
    // This page expects: { date, id, customer, items, status, total, payment }
    function normalizeOrders(rawOrders) {
      if (!Array.isArray(rawOrders)) return [];

      return rawOrders.map((o) => {
        const date = o.date || o.orderDate || '';

        // Prefer admin API orderId, but keep fallback
        const id = o.orderId || o.id || '';

        // Admin API uses fullName and productName
        const customer = o.fullName || o.customerName || o.customer || '';
        const items = o.productName || o.product || o.items || '';

        const status = o.status || o.orderStatus || o.state || '';

        // Admin API uses paymentMethod and receiptNo
        const payment = o.paymentMethod || o.payment || o.receiptNo || '';

        // Backend API doesn't provide total
        const total = o.total || o.amount || o.totalAmount || '';

        return {
          date,
          id,
          customer,
          items,
          status,
          total: total ? String(total) : '',
          payment,
        };
      });
    }



    async function fetchOrders() {
      try {
        const res = await fetch('../api/orders.php?scope=admin');
        const data = await res.json();

        // api/orders.php returns: { success: true, orders: [...] }
        if (data && data.success && Array.isArray(data.orders)) return normalizeOrders(data.orders);
        if (Array.isArray(data)) return normalizeOrders(data);

        return [];
      } catch (e) {
        console.error('Failed to fetch orders:', e);
        return [];
      }
    }


    const els = {
      search: document.getElementById('order-search'),
      status: document.getElementById('order-status'),
      from: document.getElementById('date-from'),
      to: document.getElementById('date-to'),
      body: document.getElementById('orders-body'),
    };

    const statusPillClass = (s) => {
      switch(s){
        case 'completed': return 'ok';
        case 'paid': return 'ok';
        case 'processing': return 'warn';
        case 'pending': return 'warn';
        case 'cancelled': return 'bad';
        case 'refunded': return 'bad';
        default: return '';
      }
    };

    const render = () => {
      const q = (els.search.value || '').trim().toLowerCase();
      const status = els.status.value;
      const from = els.from.value ? new Date(els.from.value) : null;
      const to = els.to.value ? new Date(els.to.value) : null;

      let filtered = orders.slice();

      if (q) {
        filtered = filtered.filter(o => {
          return (
            o.id.toLowerCase().includes(q) ||
            o.customer.toLowerCase().includes(q) ||
            o.items.toLowerCase().includes(q) ||
            o.payment.toLowerCase().includes(q)
          );
        });
      }

      if (status !== 'all') filtered = filtered.filter(o => o.status === status);

      if (from) {
        filtered = filtered.filter(o => new Date(o.date) >= from);
      }
      if (to) {
        // inclusive
        const inclusiveTo = new Date(to);
        inclusiveTo.setDate(inclusiveTo.getDate() + 1);
        filtered = filtered.filter(o => new Date(o.date) < inclusiveTo);
      }

      if (!filtered.length) {
        els.body.innerHTML = `
          <tr>
            <td colspan="7" style="padding:18px; color:#aaa; text-align:center;">No orders found.</td>
          </tr>`;
        return;
      }

      els.body.innerHTML = filtered.map(o => `
        <tr>
          <td>${o.date}</td>
          <td>${o.id}</td>
          <td>${o.customer}</td>
          <td>${o.items}</td>
          <td><span class="pill ${statusPillClass(o.status)}">${o.status.toUpperCase()}</span></td>
          <td>${o.total}</td>
          <td>${o.payment}</td>
        </tr>
      `).join('');
    };

    const reset = () => {
      els.search.value = '';
      els.status.value = 'all';
      els.from.value = '';
      els.to.value = '';
      render();
    };

    document.getElementById('btn-reset').addEventListener('click', reset);
    els.search.addEventListener('input', render);
    els.status.addEventListener('change', render);
    els.from.addEventListener('change', render);
    els.to.addEventListener('change', render);

    document.getElementById('btn-export').addEventListener('click', () => {
      // export current filtered view
      const q = (els.search.value || '').trim().toLowerCase();
      const status = els.status.value;
      const from = els.from.value ? new Date(els.from.value) : null;
      const to = els.to.value ? new Date(els.to.value) : null;

      let filtered = orders.slice();

      if (q) {
        filtered = filtered.filter(o => (
          o.id.toLowerCase().includes(q) ||
          o.customer.toLowerCase().includes(q) ||
          o.items.toLowerCase().includes(q) ||
          o.payment.toLowerCase().includes(q)
        ));
      }
      if (status !== 'all') filtered = filtered.filter(o => o.status === status);
      if (from) filtered = filtered.filter(o => new Date(o.date) >= from);
      if (to) {
        const inclusiveTo = new Date(to);
        inclusiveTo.setDate(inclusiveTo.getDate() + 1);
        filtered = filtered.filter(o => new Date(o.date) < inclusiveTo);
      }

      const headers = ['Date','Order #','Customer','Items','Status','Total','Payment'];
      const rows = filtered.map(o => [o.date, o.id, o.customer, o.items, o.status, o.total, o.payment]);
      const csv = [headers, ...rows]
        .map(r => r.map(v => `"${String(v).replaceAll('"','""')}"`).join(','))
        .join('\n');

      const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
      const url = URL.createObjectURL(blob);

      const a = document.createElement('a');
      a.href = url;
      a.download = `orders-${new Date().toISOString().slice(0,10)}.csv`;
      document.body.appendChild(a);
      a.click();
      a.remove();
      URL.revokeObjectURL(url);
    });

    // Load real orders then render (fallback to empty if none)
    (async () => {
      orders = await fetchOrders();
      render();
    })();
  </script>


</body>
</html>

