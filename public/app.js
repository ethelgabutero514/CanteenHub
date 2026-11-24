const API = '/api';

function getAuth() {
  try {
    return JSON.parse(sessionStorage.getItem('auth')) || null;
  } catch (e) {
    return null;
  }
}

function setAuth(token, user) {
  sessionStorage.setItem('auth', JSON.stringify({ token, user }));
}

function logout() {
  sessionStorage.removeItem('auth');
  window.location.href = '/login.html';
}

// Call at the top of each protected page: requireRole(['student'])
function requireRole(roles) {
  const auth = getAuth();
  if (!auth || !roles.includes(auth.user.role)) {
    window.location.href = '/login.html';
    return null;
  }
  return auth;
}

// Wrapper for API calls: adds the token, parses JSON, logs out on 401
async function api(path, options = {}) {
  const auth = getAuth();
  const headers = { Accept: 'application/json', ...(options.headers || {}) };
  if (options.body) headers['Content-Type'] = 'application/json';
  if (auth) headers['Authorization'] = 'Bearer ' + auth.token;

  const res = await fetch(API + path, { ...options, headers });
  const data = await res.json().catch(() => ({}));

  if (res.status === 401 && auth) {
    logout();
  }
  if (!res.ok) {
    const err = new Error(data.message || 'Request failed (' + res.status + ')');
    err.status = res.status;
    throw err;
  }
  return data;
}

function homeFor(role) {
  if (role === 'student') return '/student_UI.html';
  if (role === 'staff') return '/staff_UI.html';
  if (role === 'admin') return '/admin_UI.html';
  return '/login.html';
}

function esc(s) {
  return String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
}
function money(n) {
  return 'PHP ' + Number(n).toFixed(2);
}
function badge(status) {
  return '<span class="badge ' + esc(status) + '">' + esc(status) + '</span>';
}
function say(el, text, ok) {
  el.textContent = text;
  el.className = 'msg ' + (ok ? 'ok' : 'err');
}