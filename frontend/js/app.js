// Shared frontend helpers for the prototype.
// Automatically detect the API base path relative to the current URL
const getApiBase = () => {
  const path = window.location.pathname;
  // If we are in /frontend/somepage.html, the backend is in /backend/api/
  if (path.includes('/frontend/')) {
    const base = path.split('/frontend/')[0];
    return `${base}/backend/api`;
  }
  // Fallback for root-level or other structures
  return '../backend/api';
};

const API_BASE = getApiBase();
console.log('API_BASE detected as:', API_BASE);

/**
 * Debounce helper to limit function calls during rapid events like typing.
 */
function debounce(func, timeout = 500) {
  let timer;
  return (...args) => {
    clearTimeout(timer);
    timer = setTimeout(() => { func.apply(this, args); }, timeout);
  };
}

async function apiFetch(path, { method = 'GET', body = null } = {}) {
  const url = `${API_BASE}/${path}`;
  try {
    const res = await fetch(url, {
      method,
      credentials: 'include',
      headers: {
        'Content-Type': 'application/json',
      },
      body: body ? JSON.stringify(body) : null,
    });

    const data = await res.json().catch(() => ({}));

    if (!res.ok) {
      const msg = data.error || data.message || `API Error ${res.status}`;
      console.error(`[API Error] ${method} ${path}:`, data);
      throw new Error(msg);
    }

    return data;
  } catch (err) {
    if (err.name === 'TypeError' && err.message === 'Failed to fetch') {
      console.error('[API Network Error] Check if backend is running and path is correct:', url);
    }
    throw err;
  }
}

function setError(el, message) {
  el.textContent = message;
  el.style.display = message ? 'block' : 'none';
}

async function requireAuth() {
  const path = window.location.pathname;
  if (path.includes('login.html') || path.includes('register.html')) {
    return null; // Skip auth check on auth pages
  }

  try {
    const res = await apiFetch('auth/me', { method: 'GET' });
    return res.user;
  } catch (err) {
    console.error('Auth verification failed, redirecting to login:', err);
    window.location.href = 'login.html';
    throw err;
  }
}

/**
 * Redirects user to their role-appropriate landing page.
 */
function getRoleRedirect(role) {
  switch (role) {
    case 'admin': return 'dashboard.html';
    case 'receptionist': return 'patients.html';
    case 'clinical': return 'dashboard.html';
    case 'pharmacy': return 'pharmacy.html';
    case 'lab': return 'lab.html';
    case 'cashier': return 'billing.html';
    default: return 'dashboard.html';
  }
}

/**
 * Returns a human-readable title for a role.
 */
function formatRole(role) {
  const titles = {
    'admin': 'System Administrator',
    'receptionist': 'Receptionist',
    'clinical': 'Clinical Officer',
    'pharmacy': 'Pharmacist',
    'lab': 'Laboratory Technician',
    'cashier': 'Cashier / Billing Agent',
  };
  return titles[role] || role.charAt(0).toUpperCase() + role.slice(1);
}

/**
 * Applies UI filtering and page-level access control based on user role.
 */
function renderSidebar(role) {
  const aside = document.querySelector('.sidebar');
  const nav = document.querySelector('.sidebar-nav');
  if (!nav) return;

  // Apply Dark Theme by default for a premium look
  if (aside) aside.classList.add('dark');
  
  const path = window.location.pathname.split('/').pop().split('?')[0] || 'index.html';
  
  let links = [];

  if (role === 'admin') {
    links = [
      { section: 'Main' },
      { href: 'dashboard.html', icon: 'layout-dashboard', text: 'Dashboard' },
      { href: 'queue.html', icon: 'calendar', text: 'All Appointments' },
      { section: 'Departments' },
      { href: 'patients.html', icon: 'users', text: 'Registration' },
      { href: 'consultation.html', icon: 'stethoscope', text: 'Clinical' },
      { href: 'lab.html', icon: 'flask-conical', text: 'Laboratory' },
      { href: 'pharmacy.html', icon: 'pill', text: 'Pharmacy' },
      { href: 'billing.html', icon: 'receipt', text: 'Billing' },
      { section: 'Administration' },
      { href: 'reports.html', icon: 'bar-chart-3', text: 'Reports' },
      { href: 'users.html', icon: 'user-cog', text: 'User Management' },
      { href: 'settings.html', icon: 'settings', text: 'System Settings' }
    ];
  } else if (role === 'clinical') {
    links = [
      { section: 'Doctor Dashboard' },
      { href: 'dashboard.html', icon: 'layout-dashboard', text: 'Overview' },
      { href: 'consultation.html', icon: 'stethoscope', text: 'My Consultations' },
      { href: 'queue.html', icon: 'calendar', text: 'Waiting Queue' },
      { section: 'Records' },
      { href: 'patients.html', icon: 'users', text: 'Patient Directory' },
      { href: 'lab.html', icon: 'flask-conical', text: 'Lab Reports' }
    ];
  } else if (role === 'receptionist') {
    links = [
      { section: 'Reception' },
      { href: 'patients.html', icon: 'user-plus', text: 'Register Patient' },
      { href: 'queue.html', icon: 'calendar', text: 'Manage Queue' }
    ];
  } else if (role === 'lab') {
    links = [
      { section: 'Laboratory' },
      { href: 'queue.html', icon: 'list-todo', text: 'Lab Queue' },
      { href: 'lab.html', icon: 'flask-conical', text: 'Test Results' }
    ];
  } else if (role === 'pharmacy') {
    links = [
      { section: 'Pharmacy' },
      { href: 'queue.html', icon: 'list-todo', text: 'Prescription Queue' },
      { href: 'pharmacy.html', icon: 'pill', text: 'Dispense Drugs' }
    ];
  } else if (role === 'cashier') {
    links = [
      { section: 'Cashier' },
      { href: 'queue.html', icon: 'list-todo', text: 'Billing Queue' },
      { href: 'billing.html', icon: 'receipt', text: 'Invoices & Payments' }
    ];
  }

  nav.innerHTML = links.map(link => {
    if (link.section) {
      return `<div class="sidebar-nav-header">${link.section}</div>`;
    }
    const isActive = path === link.href ? 'active' : '';
    return `<a href="${link.href}" class="nav-item ${isActive}">
      <i data-lucide="${link.icon}" style="width: 20px; height: 20px;"></i>
      <span>${link.text}</span>
    </a>`;
  }).join('');

  if (window.lucide) {
    window.lucide.createIcons();
  }

  // Update navbar user profile if user is logged in
  apiFetch('auth/me').then(res => {
    if (res.user) {
      const u = res.user;
      const headAvatar = document.getElementById('userAvatar'); // in dashboard.html
      const headAvatarOther = document.getElementById('userAvatarHead'); // in profile.html
      
      const applyAvatar = (el) => {
        if (!el) return;
        if (u.avatar_url) {
          const img = document.createElement('img');
          img.src = u.avatar_url.startsWith('http') ? u.avatar_url : '../' + u.avatar_url;
          img.style.width = '100%';
          img.style.height = '100%';
          img.style.objectFit = 'cover';
          img.style.borderRadius = '50%';
          el.innerHTML = '';
          el.appendChild(img);
        } else {
          el.textContent = u.full_name.charAt(0).toUpperCase();
        }
      };

      applyAvatar(headAvatar);
      applyAvatar(headAvatarOther);
      
      // Update names if available
      const userNameEl = document.getElementById('userName');
      if (userNameEl) userNameEl.textContent = u.full_name;
    }
  }).catch(() => null);
}

/**
 * Applies UI filtering and page-level access control based on user role.
 */
function applyRolePermissions(user) {
  const role = user.role;
  const path = window.location.pathname;

  // 1. Setup Role-Specific Sidebar dynamically
  renderSidebar(role);

  // 2. Enforce page-level access
  const currentPage = path.split('/').pop().split('?')[0].split('#')[0] || 'index.html';
  const accessRules = {
    'dashboard.html': ['admin', 'clinical'],
    'patients.html': ['admin', 'receptionist', 'clinical'],
    'queue.html': ['admin', 'receptionist', 'clinical', 'lab', 'pharmacy', 'cashier'],
    'consultation.html': ['admin', 'clinical'],
    'visits.html': ['admin', 'clinical', 'receptionist'],
    'pharmacy.html': ['admin', 'pharmacy'],
    'lab.html': ['admin', 'lab', 'clinical'],
    'billing.html': ['admin', 'cashier'],
    'reports.html': ['admin'],
    'users.html': ['admin'],
    'profile.html': ['admin', 'receptionist', 'clinical', 'lab', 'pharmacy', 'cashier']
  };

  if (accessRules[currentPage]) {
    if (!accessRules[currentPage].includes(role)) {
      console.warn(`Access denied for role ${role} to ${currentPage}`);
      const target = getRoleRedirect(role);
      if (currentPage !== target) {
        window.location.href = target;
      }
    }
  }
}

function renderSimpleTable(headers, rows) {
  let html = '<table border="1" cellpadding="8" cellspacing="0" style="width:100%; border-collapse: collapse;">';
  html += '<tr>' + headers.map((h) => `<th>${h}</th>`).join('') + '</tr>';
  for (const row of rows) {
    html += '<tr>' + row.map((col) => `<td>${col ?? ''}</td>`).join('') + '</tr>';
  }
  html += '</table>';
  return html;
}

/**
 * Global Logout function
 */
async function logout() {
  try {
    await apiFetch('auth/logout', { method: 'POST' });
    window.location.href = 'login.html';
  } catch (err) {
    console.error('Logout failed:', err);
    // Force redirect even if API fails to ensure user can "leave" a broken state
    window.location.href = 'login.html';
  }
}

// Global Event Listener for Logout Buttons
document.addEventListener('click', (e) => {
  const btn = e.target.closest('#logoutBtn');
  if (btn) {
    e.preventDefault();
    logout();
  }
});


/**
 * Fetches clinic settings (logo, name, etc.) and applies them to the UI.
 */
async function loadClinicIdentity() {
  try {
    const res = await apiFetch('settings');
    if (res.settings) {
      const s = res.settings;
      // Update Sidebar Clinic Name
      const logoSpan = document.querySelector('.sidebar-logo span');
      if (logoSpan) logoSpan.textContent = s.clinic_name || 'Clinic HMIS';
      
      // Update Sidebar Logo Icon to Image if logo exists
      const logoIcon = document.querySelector('.sidebar-logo i');
      if (s.logo_url && logoIcon) {
        const logoImg = document.createElement('img');
        const logoSrc = s.logo_url.startsWith('http') ? s.logo_url : '../' + s.logo_url;
        logoImg.src = logoSrc;
        logoImg.style.width = '32px';
        logoImg.style.height = '32px';
        logoImg.style.objectFit = 'contain';
        logoImg.style.borderRadius = '4px';
        logoIcon.replaceWith(logoImg);
      }
      
      // Update Dashboard Title (if on dashboard)
      const dashTitle = document.querySelector('.top-navbar h1');
      if (dashTitle && window.location.pathname.includes('dashboard.html')) {
        dashTitle.textContent = `${s.clinic_name || 'Clinic'} Dashboard`;
      }
    }
  } catch (err) {
    console.warn('Clinic identity load failed, using defaults.');
  }
}

// Expose helpers explicitly to avoid any scope/caching edge cases.
window.apiFetch = apiFetch;
window.setError = setError;
window.requireAuth = requireAuth;
window.renderSimpleTable = renderSimpleTable;
window.logout = logout;
window.loadClinicIdentity = loadClinicIdentity;

// Auto-run if not on login/register pages
document.addEventListener('DOMContentLoaded', () => {
  const isAuthPage = window.location.pathname.includes('login.html') || window.location.pathname.includes('register.html');
  if (!isAuthPage) {
    loadClinicIdentity();
  }
});

