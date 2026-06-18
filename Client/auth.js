class PalagAccount {
  constructor() {
    this.accountsKey = 'palagGroupAccounts';
    this.sessionKey = 'currentUser';
  }

  getAccounts() {
    return JSON.parse(localStorage.getItem(this.accountsKey) || '{}');
  }

  saveAccounts(accounts) {
    localStorage.setItem(this.accountsKey, JSON.stringify(accounts));
  }

  getCurrentIdentifier() {
    return localStorage.getItem(this.sessionKey);
  }

  isEmail(value) {
    return String(value || '').includes('@');
  }

  getCurrentUser() {
    const identifier = this.getCurrentIdentifier();
    if (!identifier) return null;

    const accounts = this.getAccounts();
    const account = accounts[identifier] || {};
    const isEmail = this.isEmail(identifier);

    return {
      identifier,
      isEmail,
      email: isEmail ? identifier : '',
      phone: !isEmail ? identifier : (account.phone || ''),
      name: account.name || localStorage.getItem('currentUserName') || (isEmail ? identifier.split('@')[0] : identifier),
      address: account.address || ''
    };
  }

  isLoggedIn() {
    return localStorage.getItem('userLoggedIn') === 'true' && Boolean(this.getCurrentIdentifier());
  }

  async syncSession() {
    try {
      const response = await fetch('../api/client-session.php', {
        credentials: 'same-origin'
      });
      const result = await response.json();

      if (!result.success || !result.loggedIn || !result.user) {
        return false;
      }

      this.setSession(result.user.identifier, result.user.name);
      const accounts = this.getAccounts();
      accounts[result.user.identifier] = {
        ...(accounts[result.user.identifier] || {}),
        name: result.user.name,
        email: result.user.email || '',
        phone: result.user.phone || '',
        verified: true
      };
      this.saveAccounts(accounts);
      return true;
    } catch (error) {
      console.error('Failed to sync client session:', error);
      return false;
    }
  }

  signup(name, identifier, password, verifyCode) {
    const accounts = this.getAccounts();

    // basic identifier uniqueness (email or phone)
    if (accounts[identifier]) {
      return { success: false, message: 'This account is already registered.' };
    }

    // require verification flag/code (simple local approach)
    if (!verifyCode) {
      return { success: false, message: 'Please verify your email/phone first.' };
    }

    accounts[identifier] = {
      name,
      password,
      phone: this.isEmail(identifier) ? '' : identifier,
      email: this.isEmail(identifier) ? identifier : '',
      address: '',
      createdAt: new Date().toISOString(),
      verified: true
    };

    this.saveAccounts(accounts);
    this.setSession(identifier, name);
    return { success: true };
  }

  login(identifier, password) {
    const accounts = this.getAccounts();
    if (!accounts[identifier] || accounts[identifier].password !== password) {
      return { success: false, message: 'Wrong login credentials.' };
    }

    if (!accounts[identifier].verified) {
      return { success: false, message: 'Account not verified yet. Please verify first.' };
    }

    this.setSession(identifier, accounts[identifier].name);
    return { success: true };
  }

  updateProfile(profile) {
    const user = this.getCurrentUser();
    if (!user) return false;

    const accounts = this.getAccounts();
    const currentId = user.identifier;

    accounts[currentId] = {
      ...accounts[currentId],
      name: profile.name,
      phone: profile.phone,
      address: profile.address
    };

    this.saveAccounts(accounts);
    localStorage.setItem('currentUserName', profile.name);
    return true;
  }

  setSession(identifier, name) {
    localStorage.setItem('userLoggedIn', 'true');
    localStorage.setItem('currentUser', identifier);
    localStorage.setItem('currentUserName', name);
    sessionStorage.setItem('userLoggedIn', 'true');
  }

  logout() {
    localStorage.removeItem('userLoggedIn');
    localStorage.removeItem('currentUser');
    localStorage.removeItem('currentUserName');
    sessionStorage.removeItem('userLoggedIn');
  }
}

class PalagOrders {
  constructor(account) {
    this.account = account;
    this.paymentWindowMs = 24 * 60 * 60 * 1000;
  }

  key(identifier = this.account.getCurrentIdentifier()) {
    return `orders_${identifier}`;
  }

  getOrders(identifier = this.account.getCurrentIdentifier()) {
    if (!identifier) return [];

    const now = Date.now();
    let changed = false;

    const orders = JSON.parse(localStorage.getItem(this.key(identifier)) || '[]').map((order, index) => {
      const normalized = this.normalizeOrder(order, index);

      // Auto-cancel after 24 hours for To Pay
      if (normalized.status === 'To Pay' && now > normalized.paymentExpiresAt) {
        changed = true;
        return {
          ...normalized,
          status: 'Cancelled',
          cancelledAt: new Date().toISOString(),
          cancelReason: 'Payment was not completed within 24 hours.'
        };
      }

      return normalized;
    });

    if (changed) this.saveOrders(orders, identifier);
    return orders;
  }

  normalizeOrder(order, index) {
    const orderNumber = order.orderNumber || index + 1;
    const createdAt = order.createdAt || new Date().toISOString();
    const statusMap = {
      Pending: 'To Pay',
      'Pending Delivery': 'To Ship',
      Delivery: 'To Receive',
      'To Receive': 'To Receive',
      Received: 'Completed'
    };

    return {
      ...order,
      orderNumber,
      orderId: order.orderId || `TPG-${String(orderNumber).padStart(4, '0')}`,
      createdAt,
      status: statusMap[order.status] || order.status || 'To Pay',
      paymentExpiresAt: order.paymentExpiresAt || (new Date(createdAt).getTime() + this.paymentWindowMs),
      receiptNo: order.receiptNo || `RCPT-${String(orderNumber).padStart(6, '0')}`
    };
  }

  saveOrders(orders, identifier = this.account.getCurrentIdentifier()) {
    localStorage.setItem(this.key(identifier), JSON.stringify(orders));
  }

  create(order) {
    const orders = this.getOrders();
    const orderNumber = orders.length + 1;
    const orderId = `TPG-${String(orderNumber).padStart(4, '0')}`;

    const created = {
      ...order,
      orderNumber,
      orderId,
      createdAt: new Date().toISOString(),
      orderDate: new Date().toLocaleString(),
      status: 'To Pay',
      paymentExpiresAt: Date.now() + this.paymentWindowMs,
      receiptNo: `RCPT-${Date.now().toString().slice(-6)}`
    };

    orders.push(created);
    this.saveOrders(orders);
    return created;
  }

  updateStatus(orderId, status) {
    const orders = this.getOrders();
    const nextOrders = orders.map(order => order.orderId === orderId ? { ...order, status } : order);
    this.saveOrders(nextOrders);
  }

  cancel(orderId, reason = 'Cancelled by customer.') {
    const orders = this.getOrders();
    const nextOrders = orders.map(order => order.orderId === orderId ? {
      ...order,
      status: 'Cancelled',
      cancelledAt: new Date().toISOString(),
      cancelReason: reason
    } : order);
    this.saveOrders(nextOrders);
  }
}

const account = new PalagAccount();
const orderStore = new PalagOrders(account);
window.palagAccount = account;
window.palagOrders = orderStore;

function appBasePath() {
  return '../';
}

function renderHeaderLogo() {
  const header = document.querySelector('.site-header');
  if (!header) return;
  if (header.classList.contains('no-header-logo')) return;

  let logo = header.querySelector('.page-logo');
  if (!logo) {
    logo = document.createElement('div');
    logo.className = 'page-logo';
    header.insertBefore(logo, header.firstElementChild);
  }

  logo.innerHTML = `
    <a href="${appBasePath()}HOME PAGE/Homepage.html" aria-label="The Palag Group home">
      <img src="${appBasePath()}the palag group logo.png" alt="The Palag Group logo">
      <span>The Palag<br>Group Inc.</span>
    </a>
  `;
}

function loginUrl(tab = 'login') {
  const target = encodeURIComponent(window.location.href);
  return `${appBasePath()}LOGIN/login.php?tab=${tab}&returnTo=${target}`;
}

function renderAccountNav() {
  const nav = document.querySelector('.site-nav');
  if (!nav) return;

  if (nav.classList.contains('auth-only-nav')) {
    nav.innerHTML = `
      <a href="${loginUrl('login')}" class="login-btn">Login</a>
      <a href="${loginUrl('signup')}" class="login-btn signup-btn">Sign Up</a>
    `;
    return;
  }

  let userSection = nav.querySelector('.user-section');
  if (!userSection) {
    userSection = document.createElement('div');
    userSection.className = 'user-section';
    nav.appendChild(userSection);
  }

  if (!account.isLoggedIn()) {
    userSection.innerHTML = `
      <a href="${loginUrl('login')}" class="login-btn">Login</a>
      <a href="${loginUrl('signup')}" class="login-btn signup-btn">Sign Up</a>
    `;
    return;
  }

  const user = account.getCurrentUser();
  userSection.innerHTML = `
    <div class="account-menu">
      <button class="account-trigger" type="button" aria-haspopup="true" aria-expanded="false">
        ${escapeHtml(user.name)}
        <span aria-hidden="true">v</span>
      </button>
      <div class="account-dropdown" role="menu">
        <a href="${appBasePath()}ORDER/account.html">My Account</a>
        <a href="${appBasePath()}ORDER/my-orders.html">Purchases</a>
        <button type="button" onclick="logout()">Logout</button>
      </div>
    </div>
  `;
}

function requireLoginForAction(message = 'Please login or sign up first to continue.') {
  if (account.isLoggedIn()) return true;
  alert(message);
  window.location.href = loginUrl('login');
  return false;
}

async function requireLoginForActionAsync(message = 'Please login or sign up first to continue.') {
  if (account.isLoggedIn()) return true;
  if (await account.syncSession()) {
    renderAccountNav();
    return true;
  }

  alert(message);
  window.location.href = loginUrl('login');
  return false;
}

function logout() {
  showLogoutModal();
}

function showLogoutModal() {
  let modal = document.querySelector('.logout-modal');

  if (!modal) {
    modal = document.createElement('div');
    modal.className = 'logout-modal';
    modal.setAttribute('role', 'dialog');
    modal.setAttribute('aria-modal', 'true');
    modal.setAttribute('aria-labelledby', 'logout-title');
    modal.innerHTML = `
      <div class="logout-content">
        <div class="logout-header">
          <h2 id="logout-title">Closing Statement</h2>
        </div>
        <div class="logout-body">
          <p class="closing-statement">
            The PALAG Group Inc. continues to redefine convenience and business opportunities through smart vending
            innovation. We are committed to building long-term partnerships and delivering excellence in every machine we
            provide.
          </p>
          <p class="thank-you-text">Thank you for visiting The PALAG Group Inc.</p>
        </div>
        <div class="logout-footer">
          <button type="button" class="logout-continue-btn">Continue</button>
        </div>
      </div>
    `;
    document.body.appendChild(modal);
  }

  const continueButton = modal.querySelector('.logout-continue-btn');
  continueButton.onclick = completeLogout;
  modal.classList.add('active');
  continueButton.focus();
}

function completeLogout() {
  account.logout();
  renderAccountNav();
  window.location.href = `${appBasePath()}HOME PAGE/Homepage.html`;
}

function escapeHtml(value) {
  return String(value || '').replace(/[&<>"']/g, char => ({
    '&': '&amp;',
    '<': '<',
    '>': '>',
    '"': '"',
    "'": '&#039;'
  }[char]));
}

document.addEventListener('DOMContentLoaded', function() {
  renderHeaderLogo();
  renderAccountNav();
});
