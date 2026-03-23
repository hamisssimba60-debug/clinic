// Shared frontend helpers for the prototype.
const API_BASE = '/clinic-hamis/backend/api';

async function apiFetch(path, { method = 'GET', body = null } = {}) {
  const url = `${API_BASE}/${path}`;

  const res = await fetch(url, {
    method,
    credentials: 'include', // Needed for session cookies
    headers: {
      'Content-Type': 'application/json',
    },
    body: body ? JSON.stringify(body) : null,
  });

  const data = await res.json().catch(() => ({}));
  if (!res.ok) {
    const parts = [];
    if (data?.error) parts.push(data.error);
    if (data?.details?.exception) parts.push(data.details.exception);
    else if (data?.exception) parts.push(data.exception);
    else if (typeof data?.details === 'string') parts.push(data.details);
    const msg = parts.join(' - ') || `Request failed (${res.status})`;
    throw new Error(msg);
  }
  return data;
}

function setError(el, message) {
  el.textContent = message;
  el.style.display = message ? 'block' : 'none';
}

async function requireAuth() {
  try {
    const res = await apiFetch('auth/me', { method: 'GET' });
    return res.user;
  } catch (err) {
    window.location.href = 'login.html';
    throw err;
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

// Expose helpers explicitly to avoid any scope/caching edge cases.
window.apiFetch = apiFetch;
window.setError = setError;
window.requireAuth = requireAuth;
window.renderSimpleTable = renderSimpleTable;

