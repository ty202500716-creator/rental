const BASE = (import.meta.env.VITE_API_URL || 'http://localhost:8000/index.php').replace(/\/$/, '');

export const photoUrl = (f) => (f ? `${BASE}?r=public/photo&f=${encodeURIComponent(f)}` : null);
export const fileUrl = (kind, id) => `${BASE}?r=file&kind=${kind}&id=${id}`;

export class ApiError extends Error {
  constructor(message, status, errors, code) { super(message); this.status = status; this.errors = errors || {}; this.code = code; }
}

function toFormData(data) {
  const fd = new FormData();
  Object.entries(data || {}).forEach(([k, v]) => {
    if (v === undefined || v === null) return;
    if (Array.isArray(v)) { v.forEach((x) => { if (x instanceof File) fd.append(`${k}[]`, x); else fd.append(`${k}[]`, String(x)); }); }
    else if (v instanceof File) fd.append(k, v);
    else if (typeof v === 'boolean') fd.append(k, v ? '1' : '0');
    else fd.append(k, String(v));
  });
  return fd;
}
const hasFile = (d) => d && Object.values(d).some((v) => v instanceof File || (Array.isArray(v) && v.some((x) => x instanceof File)));

async function call(method, route, data) {
  let url = `${BASE}?r=${route}`; const opt = { method, credentials: 'include', headers: { 'X-Requested-With': 'ARS' } };
  if (method === 'GET' && data) {
    Object.entries(data).forEach(([k, v]) => { if (v !== '' && v !== undefined && v !== null) url += `&${encodeURIComponent(k)}=${encodeURIComponent(v)}`; });
  } else if (method === 'POST') {
    if (hasFile(data) || data instanceof FormData) opt.body = data instanceof FormData ? data : toFormData(data);
    else { opt.headers['Content-Type'] = 'application/json'; opt.body = JSON.stringify(data || {}); }
  }
  let res;
  try { res = await fetch(url, opt); } catch { throw new ApiError('Cannot reach the server. Check that the PHP backend is running.', 0); }
  let json = null; try { json = await res.json(); } catch { /* not json */ }
  if (!res.ok || !json || json.ok === false) {
    const err = new ApiError((json && json.error) || `Request failed (${res.status}).`, res.status, json && json.errors, json && json.code);
    if (res.status === 401 && route !== 'auth/login') window.dispatchEvent(new Event('ars:unauthenticated'));
    throw err;
  }
  return json;
}
export const api = { get: (r, p) => call('GET', r, p), post: (r, d) => call('POST', r, d) };
