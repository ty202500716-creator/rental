import { createContext, useCallback, useContext, useEffect, useRef, useState } from 'react';
import { photoUrl } from './api';
import { initials, phoneDigits } from './utils';

/* ---------- icons (inline SVG, no emoji) ---------- */
const P = {
  home: 'M3 10.5 12 3l9 7.5V21H3z M9 21v-6h6v6',
  building: 'M4 21V4a1 1 0 0 1 1-1h9a1 1 0 0 1 1 1v17 M15 9h4a1 1 0 0 1 1 1v11 M3 21h18 M8 7h2 M8 11h2 M8 15h2',
  door: 'M5 21V4a1 1 0 0 1 1-1h12a1 1 0 0 1 1 1v17 M3 21h18 M15 12h.01',
  users: 'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2 M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8z M22 21v-2a4 4 0 0 0-3-3.87 M16 3.13a4 4 0 0 1 0 7.75',
  user: 'M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2 M12 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8z',
  file: 'M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z M14 3v5h5 M9 13h6 M9 17h6',
  card: 'M3 6h18v12H3z M3 10h18',
  bell: 'M6 8a6 6 0 1 1 12 0c0 7 3 9 3 9H3s3-2 3-9 M10.3 21a1.94 1.94 0 0 0 3.4 0',
  megaphone: 'M3 11v2a1 1 0 0 0 1 1h2l5 4V6L6 10H4a1 1 0 0 0-1 1z M15 9a4 4 0 0 1 0 6 M18 6a8 8 0 0 1 0 12',
  chart: 'M3 3v18h18 M7 15l4-4 3 3 5-6',
  check: 'M20 6 9 17l-5-5',
  x: 'M18 6 6 18 M6 6l12 12',
  search: 'M11 19a8 8 0 1 0 0-16 8 8 0 0 0 0 16z M21 21l-4.3-4.3',
  menu: 'M4 6h16 M4 12h16 M4 18h16',
  logout: 'M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4 M16 17l5-5-5-5 M21 12H9',
  sliders: 'M4 21v-7 M4 10V3 M12 21v-9 M12 8V3 M20 21v-5 M20 12V3 M1 14h6 M9 8h6 M17 16h6',
  shield: 'M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z M9 12l2 2 4-4',
  clock: 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18z M12 7v5l3 2',
  alert: 'M12 9v4 M12 17h.01 M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z',
  inbox: 'M22 12h-6l-2 3h-4l-2-3H2 M5.45 5.11 2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z',
  plus: 'M12 5v14 M5 12h14',
  edit: 'M12 20h9 M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z',
  trash: 'M3 6h18 M8 6V4h8v2 M19 6l-1 14H6L5 6 M10 11v6 M14 11v6',
  image: 'M3 5h18v14H3z M8.5 10a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3z M21 15l-5-5L5 19',
  calendar: 'M3 5h18v16H3z M3 10h18 M8 3v4 M16 3v4',
  back: 'M19 12H5 M12 19l-7-7 7-7',
  right: 'M9 6l6 6-6 6',
  down: 'M6 9l6 6 6-6',
  wallet: 'M20 7H5a2 2 0 0 1 0-4h13v4 M3 5v14a2 2 0 0 0 2 2h15V7 M16 14h.01',
  pin: 'M12 21s7-6.2 7-11a7 7 0 1 0-14 0c0 4.8 7 11 7 11z M12 12a2 2 0 1 0 0-4 2 2 0 0 0 0 4z',
  bed: 'M2 20V8 M2 14h20v6 M22 14v-2a4 4 0 0 0-4-4h-8v6 M6 11h.01',
  bath: 'M4 12h16v3a4 4 0 0 1-4 4H8a4 4 0 0 1-4-4z M6 12V6a2 2 0 0 1 4 0 M7 19l-1 2 M17 19l1 2',
  layers: 'M12 2 2 7l10 5 10-5z M2 17l10 5 10-5 M2 12l10 5 10-5',
  receipt: 'M5 3h14v18l-3-2-2 2-2-2-2 2-2-2-3 2z M9 8h6 M9 12h6',
  upload: 'M12 16V4 M7 9l5-5 5 5 M4 20h16',
  phone: 'M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2',
  mail: 'M3 5h18v14H3z M3 7l9 6 9-6',
  eye: 'M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12z M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6z',
  'eye-off': 'M3 3l18 18 M10.58 10.58a2 2 0 0 0 2.83 2.83 M9.88 5.09A10.94 10.94 0 0 1 12 5c6 0 10 7 10 7a15.7 15.7 0 0 1-3.17 3.94 M6.61 6.61C3.85 8.19 2 12 2 12s4 7 10 7a10.94 10.94 0 0 0 5.39-1.42',
  key: 'M21 2l-2 2 M15.5 7.5l3 3L22 7l-3-3 M11.4 11.6a5.5 5.5 0 1 1-7.8 7.8 5.5 5.5 0 0 1 7.8-7.8z M15.5 7.5 11.4 11.6',
  users2: 'M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2 M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8z',
  print: 'M6 9V3h12v6 M6 18H4a1 1 0 0 1-1-1v-6a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v6a1 1 0 0 1-1 1h-2 M6 14h12v7H6z',
  info: 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18z M12 16v-5 M12 8h.01',
  list: 'M8 6h13 M8 12h13 M8 18h13 M3 6h.01 M3 12h.01 M3 18h.01',
};
export function Icon({ name, size = 18, className = '' }) {
  return (
    <svg className={'icon ' + className} width={size} height={size} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
      {(P[name] || P.info).split(' M').map((d, i) => <path key={i} d={(i ? 'M' : '') + d} />)}
    </svg>
  );
}

/* ---------- small display pieces ---------- */
const TONES = {
  green: ['Active', 'Approved', 'Verified', 'Paid', 'Available', 'Converted to Rental', 'Completed'],
  amber: ['Pending', 'Under Review', 'Pending Verification', 'Partially Paid', 'Due', 'Expiring', 'Pending Agreement'],
  orange: ['Information Required'],
  red: ['Rejected', 'Overdue', 'Terminated', 'Suspended', 'Deactivated'],
  gray: ['Cancelled', 'Inactive', 'Upcoming', 'Unavailable', 'Unverified'],
  navy: ['Occupied'],
};
export const toneOf = (s) => Object.keys(TONES).find((t) => TONES[t].includes(s)) || 'gray';
export const Badge = ({ status, children }) => <span className={'badge ' + toneOf(status)}>{children || (status === 'Pending Agreement' ? 'Pending' : status)}</span>;

export function Avatar({ name, photo, size = 36 }) {
  const [bad, setBad] = useState(false);
  const url = photo && !bad ? photoUrl(photo) : null;
  return <span className="avatar" style={{ width: size, height: size, fontSize: size * 0.38 }}>{url ? <img src={url} alt="" onError={() => setBad(true)} /> : initials(name)}</span>;
}
export function Photo({ file, alt = '', className = '', icon = 'image' }) {
  const [bad, setBad] = useState(false);
  useEffect(() => setBad(false), [file]);
  const url = file && !bad ? photoUrl(file) : null;
  return url ? <img className={'photo ' + className} src={url} alt={alt} loading="lazy" onError={() => setBad(true)} /> : <div className={'photo photo-empty ' + className}><Icon name={icon} size={28} /></div>;
}
export const Spinner = ({ label = 'Loading' }) => <div className="state"><span className="spinner" /><span>{label}...</span></div>;
export const Empty = ({ icon = 'inbox', title, children }) => <div className="state"><Icon name={icon} size={30} /><strong>{title}</strong>{children && <span className="muted">{children}</span>}</div>;
export const ErrorBox = ({ error, onRetry }) => <div className="state error"><Icon name="alert" size={26} /><strong>Could not load this</strong><span className="muted">{error?.message || String(error)}</span>{onRetry && <button className="btn" onClick={onRetry}>Try again</button>}</div>;

export function Btn({ tone = 'default', icon, busy, children, className = '', ...p }) {
  return <button {...p} disabled={p.disabled || busy} className={`btn ${tone} ${className}`}>{busy ? <span className="spinner sm" /> : icon ? <Icon name={icon} size={16} /> : null}{children}</button>;
}
export const Section = ({ title, actions, children, className = '' }) => (
  <section className={'section ' + className}>{(title || actions) && <header className="section-h"><h3>{title}</h3><div className="row gap">{actions}</div></header>}{children}</section>
);
export function Info({ items, cols = 2 }) {
  return <dl className="info" style={{ '--cols': cols }}>{items.filter(Boolean).map(([k, v], i) => <div key={i}><dt>{k}</dt><dd>{v === null || v === undefined || v === '' ? '-' : v}</dd></div>)}</dl>;
}
export function StatCard({ label, value, icon, hint, tone, onClick }) {
  return (
    <button className={'stat ' + (tone || '')} onClick={onClick} disabled={!onClick}>
      <span className="stat-ic"><Icon name={icon || 'chart'} size={18} /></span>
      <span className="stat-v">{value}</span><span className="stat-l">{label}</span>{hint && <span className="stat-h">{hint}</span>}
    </button>
  );
}
export function Tabs({ tabs, value, onChange }) {
  return <div className="tabs" role="tablist">{tabs.map((t) => <button key={t.key} role="tab" aria-selected={value === t.key} className={value === t.key ? 'on' : ''} onClick={() => onChange(t.key)}>{t.label}{t.count != null && <em>{t.count}</em>}</button>)}</div>;
}
export function History({ items, noteKey = 'note' }) {
  if (!items?.length) return <Empty icon="clock" title="No history yet" />;
  return <ol className="timeline">{items.map((h, i) => (
    <li key={i}><span className="dot" /><div><strong>{h.from_status ? `${h.from_status} to ${h.to_status}` : h.to_status}</strong>
      <span className="muted"> {h.actor ? `by ${h.actor} - ` : ''}{new Date(String(h.created_at).replace(' ', 'T')).toLocaleString('en-PH', { dateStyle: 'medium', timeStyle: 'short' })}</span>
      {h[noteKey] && <p>{h[noteKey]}</p>}</div></li>))}</ol>;
}

/* ---------- data loading ---------- */
export function useLoad(fn, deps = []) {
  const [s, setS] = useState({ data: null, loading: true, error: null });
  const seq = useRef(0);
  const run = useCallback(() => {
    const id = ++seq.current; setS((p) => ({ ...p, loading: true, error: null }));
    Promise.resolve().then(fn).then((d) => { if (id === seq.current) setS({ data: d, loading: false, error: null }); }).catch((e) => { if (id === seq.current) setS({ data: null, loading: false, error: e }); });
  // eslint-disable-next-line react-hooks/exhaustive-deps
  }, deps);
  useEffect(() => { run(); }, [run]);
  return { ...s, reload: run };
}
export function useDebounced(value, ms = 250) {
  const [v, setV] = useState(value);
  useEffect(() => { const t = setTimeout(() => setV(value), ms); return () => clearTimeout(t); }, [value, ms]);
  return v;
}
export function usePaged(items, size = 20) {
  const [page, setPage] = useState(1);
  const pages = Math.max(1, Math.ceil(items.length / size));
  useEffect(() => { if (page > pages) setPage(1); }, [pages, page]);
  return { page, setPage, pages, slice: items.slice((page - 1) * size, page * size), total: items.length };
}
export function Pager({ page, pages, setPage, total }) {
  if (pages <= 1) return null;
  return <div className="pager"><span className="muted">{total} records</span><div className="row gap"><button className="btn sm" disabled={page <= 1} onClick={() => setPage(page - 1)}>Previous</button><span>Page {page} of {pages}</span><button className="btn sm" disabled={page >= pages} onClick={() => setPage(page + 1)}>Next</button></div></div>;
}

/* ---------- forms ---------- */
export function useForm(initial) {
  const [v, setV] = useState(initial); const [errors, setErrors] = useState({});
  const set = (k, val) => { setV((p) => ({ ...p, [k]: val })); setErrors((p) => (p[k] ? { ...p, [k]: undefined } : p)); };
  const bind = (k) => ({ value: v[k] ?? '', onChange: (e) => set(k, e.target.value) });
  return { v, set, bind, errors, setErrors, setV };
}
export function Field({ label, required, optional, hint, error, children, className = '' }) {
  return <label className={'field ' + className}><span className="field-l">{label}{required && <b className="req"> *</b>}{optional && <i className="opt"> (optional)</i>}</span>{children}{hint && !error && <span className="hint">{hint}</span>}{error && <span className="field-err">{error}</span>}</label>;
}
export function PhoneInput({ value, onChange, ...props }) {
  const raw = String(value || '');
  const normalized = phoneDigits(raw);
  const digits = /^9\d{0,9}$/.test(normalized) ? normalized : raw.replace(/\D/g, '').slice(0, 10);
  const shown = digits.length > 6 ? `${digits.slice(0, 3)} ${digits.slice(3, 6)} ${digits.slice(6)}` : digits.length > 3 ? `${digits.slice(0, 3)} ${digits.slice(3)}` : digits;
  return <span className="phone-input"><span aria-hidden="true">+63</span><input {...props} type="tel" inputMode="numeric" autoComplete="tel-national" value={shown}
    placeholder="9XX XXX XXXX" onChange={(e) => {
      let next = e.target.value.replace(/\D/g, '');
      if (next.startsWith('63')) next = next.slice(2);
      if (next.length === 11 && next.startsWith('09')) next = next.slice(1);
      onChange({ target: { value: next.slice(0, 10) } });
    }} /></span>;
}
export function PasswordInput(props) {
    const [visible, setVisible] = useState(false);
    const label = visible ? 'Hide Password' : 'Show Password';
    return <span className="password-input">
      <input {...props} type={visible ? 'text' : 'password'} />
      <button type="button" className="password-toggle" aria-label={label} aria-pressed={visible} title={label} onClick={() => setVisible((shown) => !shown)}>
        <Icon name={visible ? 'eye-off' : 'eye'} size={18} />
      </button>
    </span>;
}
export function FileInput({ accept, multiple, onFiles, label = 'Choose file', files = [] }) {
  const ref = useRef();
  return (
    <div className="filein">
      <input ref={ref} type="file" accept={accept} multiple={multiple} hidden onChange={(e) => onFiles(Array.from(e.target.files || []))} />
      <Btn type="button" icon="upload" onClick={() => ref.current.click()}>{label}</Btn>
      <span className="muted">{files.length ? files.map((f) => f.name).join(', ') : 'No file selected'}</span>
    </div>
  );
}

/* ---------- modal, toast, confirm ---------- */
export function Modal({ title, onClose, children, footer, size = 'md' }) {
  useEffect(() => { const f = (e) => e.key === 'Escape' && onClose(); window.addEventListener('keydown', f); document.body.classList.add('noscroll'); return () => { window.removeEventListener('keydown', f); document.body.classList.remove('noscroll'); }; }, [onClose]);
  return (
    <div className="overlay" onMouseDown={(e) => e.target === e.currentTarget && onClose()}>
      <div className={'modal ' + size} role="dialog" aria-modal="true" aria-label={title}>
        <header><h3>{title}</h3><button className="icon-btn" onClick={onClose} aria-label="Close"><Icon name="x" /></button></header>
        <div className="modal-b">{children}</div>
        {footer && <footer>{footer}</footer>}
      </div>
    </div>
  );
}

const UiCtx = createContext(null);
export const useUi = () => useContext(UiCtx);
export function UiProvider({ children }) {
  const [toasts, setToasts] = useState([]); const [dlg, setDlg] = useState(null);
  const toast = useCallback((message, tone = 'success') => { const id = Math.random(); setToasts((t) => [...t, { id, message, tone }]); setTimeout(() => setToasts((t) => t.filter((x) => x.id !== id)), 4500); }, []);
  const confirm = useCallback((o) => new Promise((res) => setDlg({ ...o, res })), []);
  const close = (v) => { dlg.res(v); setDlg(null); };
  return (
    <UiCtx.Provider value={{ toast, confirm }}>
      {children}
      <div className="toasts" aria-live="polite">{toasts.map((t) => <div key={t.id} className={'toast ' + t.tone}><Icon name={t.tone === 'error' ? 'alert' : 'check'} size={16} />{t.message}</div>)}</div>
      {dlg && <Modal title={dlg.title || 'Please confirm'} onClose={() => close(false)} size="sm" footer={<><Btn onClick={() => close(false)}>Cancel</Btn><Btn tone={dlg.tone === 'danger' ? 'danger' : 'primary'} onClick={() => close(true)}>{dlg.confirmText || 'Confirm'}</Btn></>}><p>{dlg.message}</p></Modal>}
    </UiCtx.Provider>
  );
}

// Modal asking for a written reason (reject / request information / terminate).
export function ReasonModal({ title, label = 'Reason', confirmText = 'Submit', tone = 'danger', onSubmit, onClose, hint }) {
  const [text, setText] = useState(''); const [busy, setBusy] = useState(false); const [err, setErr] = useState('');
  const go = async () => {
    if (text.trim().length < 5) { setErr('Please write at least 5 characters.'); return; }
    setBusy(true); setErr('');
    try { await onSubmit(text.trim()); onClose(); } catch (e) { setErr(e.errors?.reason || e.message); setBusy(false); }
  };
  return (
    <Modal title={title} onClose={onClose} size="sm" footer={<><Btn onClick={onClose}>Cancel</Btn><Btn tone={tone} busy={busy} onClick={go}>{confirmText}</Btn></>}>
      <Field label={label} required hint={hint} error={err}><textarea rows={4} value={text} onChange={(e) => { setText(e.target.value); setErr(''); }} autoFocus /></Field>
    </Modal>
  );
}
