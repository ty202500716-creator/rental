import { useEffect, useState } from 'react';

export function parseHash() {
  const h = window.location.hash.slice(1) || '/';
  const [p, q = ''] = h.split('?');
  const path = p.replace(/\/+$/, '') || '/';
  return { path, parts: path.split('/').filter(Boolean), query: Object.fromEntries(new URLSearchParams(q)) };
}
export function useRoute() {
  const [r, setR] = useState(parseHash());
  useEffect(() => { const f = () => setR(parseHash()); window.addEventListener('hashchange', f); return () => window.removeEventListener('hashchange', f); }, []);
  return r;
}
export const navigate = (to, replace = false) => { if (replace) window.location.replace('#' + to); else window.location.hash = to; };
export function Link({ to, children, ...p }) { return <a href={'#' + to} {...p}>{children}</a>; }
