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
  if (!auth || !auth.user || !roles.includes(auth.user.role)) {
    window.location.href = '/login.html';
    return null;
  }
  return auth;
}

// Wrapper for API calls: adds the token, parses JSON, logs out on 401
async function api(path, options = {}) {
  const auth = getAuth();
  const headers = {
    Accept: 'application/json',
    // Tells Microsoft dev tunnels not to answer API calls with its notice page
    'X-Tunnel-Skip-AntiPhishing-Page': 'true',
    ...(options.headers || {}),
  };
  if (options.body) headers['Content-Type'] = 'application/json';
  if (auth) headers['Authorization'] = 'Bearer ' + auth.token;

  // Do not wait forever if the server or tunnel stalls
  const ctrl = new AbortController();
  const timer = setTimeout(() => ctrl.abort(), 30000);

  let res, text;
  try {
    res = await fetch(API + path, { ...options, headers, signal: ctrl.signal });
    text = await res.text();
  } catch (e) {
    clearTimeout(timer);
    throw new Error(e.name === 'AbortError'
      ? 'The server took too long to respond. Please try again.'
      : 'Could not reach the server. Check your connection.');
  }
  clearTimeout(timer);

  let data = {};
  if (text) {
    try {
      data = JSON.parse(text);
    } catch (e) {
      if (res.ok) {
        throw new Error('Unexpected response from the server (not JSON). If you are using a dev tunnel, open the link once and click Continue.');
      }
    }
  }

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