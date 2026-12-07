import { useEffect, useState } from 'react';
import { api, fileUrl } from './api';
import { useAuth } from './auth';
import { Link, navigate } from './router';
import LocationFields from './LocationFields';
import { Avatar, Badge, Btn, Empty, ErrorBox, Field, FileInput, History, Icon, Info, Modal, PasswordInput, Photo, PhoneInput, Section, Spinner, StatCard, Tabs, useForm, useLoad, useUi } from './ui';
import { ID_TYPES, fdate, fdatetime, formatAddress, formatPhone, fullName, peso, phoneDigits, todayStr } from './utils';

/* ================= dashboard ================= */
const ICONS = { users: 'users', landlords: 'key', tenants: 'user', pending_approvals: 'shield', buildings: 'building', units: 'door', available: 'door', occupied: 'building', pending_bookings: 'calendar', active_rentals: 'file', pending_payments: 'check', collections: 'wallet', overdue: 'alert', active_tenants: 'users', monthly_collection: 'wallet', current: 'building', rent: 'wallet', next_due: 'calendar', outstanding: 'card', pay_status: 'clock' };
const show = (c) => (c.format === 'money' ? peso(c.value) : c.format === 'int' ? Number(c.value).toLocaleString() : c.value);

export function Dashboard({ user }) {
  const d = useLoad(() => api.get('dashboard'), []); const n = useLoad(() => api.get('notifications'), []); const a = useLoad(() => api.get('announcements'), []);
  const desc = { Admin: 'System-wide overview. Select a card to open the related records.', Landlord: 'Your properties, tenants and payments at a glance.', Tenant: 'Your rental, bills and bookings at a glance.' }[user.role];
  const tenant = user.role === 'Tenant';
  return (
    <div className={'page' + (tenant ? ' tenant-dashboard' : '')}>
      <div className="page-h"><div><h1>Welcome back, {tenant ? fullName(user) : user.first_name}</h1><p className="muted">{desc}</p></div>
        {user.role === 'Tenant' && <Btn tone="primary" icon="search" onClick={() => navigate('/properties')}>Browse properties</Btn>}</div>
      {d.loading ? <Spinner /> : d.error ? <ErrorBox error={d.error} onRetry={d.reload} /> : (
        <div className="stats">{d.data.cards.map((c) => (
          <StatCard key={c.key} label={c.label} value={show(c)} icon={ICONS[c.key]} hint={c.hint}
            tone={(c.hint === 'Needs review' && Number(c.value) > 0) || (c.key === 'overdue' && Number(c.value) > 0) ? 'attention' : ''} onClick={() => navigate(c.link)} />))}</div>)}
      <div className="cols2">
        <Section title="Recent notifications" actions={<Link to="/app/notifications" className="btn sm">View all</Link>}>
          {n.loading ? <Spinner /> : !n.data?.items.length ? <Empty icon="bell" title="No notifications yet" /> : tenant
            ? <ul className="plain-list dashboard-notifications">{n.data.items.slice(0, 5).map((x) => (
              <li key={x.notification_id} className={x.is_read ? '' : 'unread'}>
                <div className="dashboard-note-copy"><strong>{x.title}</strong><span className="muted small">{x.message}</span></div>
                <div className="dashboard-note-meta"><span className="muted small">{fdatetime(x.created_at)}</span><span className={'read-status' + (x.is_read ? '' : ' unread')}>{x.is_read ? 'Read' : 'Unread'}</span></div>
              </li>))}</ul>
            : <ul className="plain-list">{n.data.items.slice(0, 5).map((x) => <li key={x.notification_id} className={x.is_read ? '' : 'unread'}><strong>{x.title}</strong><span className="muted small">{fdatetime(x.created_at)}</span></li>)}</ul>}
        </Section>
        <Section title="Announcements" actions={<Link to="/app/announcements" className="btn sm">View all</Link>}>
          {a.loading ? <Spinner /> : !a.data?.items.length ? <Empty icon="megaphone" title="No announcements" /> : tenant
            ? <ul className="plain-list dashboard-announcements">{a.data.items.filter((x) => x.is_active).slice(0, 3).map((x) => (
              <li key={x.announcement_id}><div><strong>{x.title}</strong><p className="muted small">{x.body}</p></div><span className="muted small">{fdate(x.created_at)}</span></li>))}</ul>
            : <ul className="plain-list">{a.data.items.filter((x) => x.is_active).slice(0, 3).map((x) => <li key={x.announcement_id}><strong>{x.title}</strong><span className="muted small">{fdate(x.created_at)}</span></li>)}</ul>}
        </Section>
      </div>
    </div>
  );
}

/* ================= landlord awaiting approval ================= */
export function ApplicationStatus() {
  const { user, profile, refresh } = useAuth(); const { toast } = useUi();
  const { data, loading, error, reload } = useLoad(() => api.get('application/me'), []);
  const f = useForm({ id_type: '', id_number: '', address: '', contact_number: user.contact_number || '', region_code: '', province_code: '', city_code: '', barangay_code: '', note: '' }); const [file, setFile] = useState(null); const [busy, setBusy] = useState(false); const [err, setErr] = useState('');
  // Start the resubmission form from what the landlord already submitted instead of an empty form.
  useEffect(() => {
    const a = data?.application; if (!a) return;
    f.setV((p) => ({ ...p, id_type: p.id_type || a.id_type || '', id_number: p.id_number || a.id_number || '', address: p.address || profile?.address || '',
      region_code: p.region_code || profile?.region_code || '', province_code: p.province_code || profile?.province_code || '', city_code: p.city_code || profile?.city_code || '', barangay_code: p.barangay_code || profile?.barangay_code || '' }));
  // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [data, profile]);
  if (loading) return <div className="page"><Spinner /></div>; if (error) return <div className="page"><ErrorBox error={error} onRetry={reload} /></div>;
  const a = data.application; const editable = ['Information Required', 'Rejected'].includes(a.status);
  const info = { 'Pending': ['info', 'Your application is waiting for administrator review.', 'You will be notified here as soon as it is reviewed. You cannot manage or publish properties until you are approved.'],
    'Under Review': ['info', 'An administrator is reviewing your application.', 'Please check back soon. You cannot publish properties until you are approved.'],
    'Information Required': ['warn', 'The administrator needs more information.', a.decision_reason],
    'Rejected': ['error', 'Your application was rejected.', a.decision_reason],
    'Approved': ['ok', 'Your application was approved.', 'Reload to start managing your properties.'] }[a.status];
  const submit = async (e) => {
    e.preventDefault(); setBusy(true); setErr('');
    try { await api.post('application/resubmit', { ...f.v, id_file: file }); toast('Updated information submitted for review.'); setFile(null); await refresh(); reload(); }
    catch (x) { f.setErrors(x.errors || {}); setErr(x.message); }
    setBusy(false);
  };
  return (
    <div className="page"><div className="page-h"><div><h1>Landlord application</h1><p className="muted">Track the status of your verification.</p></div></div>
      <div className={'alert ' + info[0]}><Icon name={info[0] === 'ok' ? 'check' : info[0] === 'info' ? 'clock' : 'alert'} size={18} /><div><strong>{info[1]}</strong>{info[2] && <p>{info[2]}</p>}</div></div>
      {a.status === 'Approved' && <Btn tone="primary" onClick={async () => { await refresh(); navigate('/app/dashboard'); }}>Continue to dashboard</Btn>}
      <div className="cols2">
        <Section title="Submitted details"><Info items={[['Status', <Badge status={a.status} />], ['ID type', a.id_type], ['ID number', a.id_number], ['Submitted', fdatetime(a.submitted_at)], ['Last reviewed', fdatetime(a.reviewed_at)]]} />
          <h4>Documents</h4>{a.documents.length ? <ul className="plain-list">{a.documents.map((d) => <li key={d.document_id}><a href={fileUrl('doc', d.document_id)} target="_blank" rel="noreferrer"><Icon name="file" size={14} /> {d.original_name}</a><span className="muted small">{fdate(d.uploaded_at)}</span></li>)}</ul> : <p className="muted">No documents.</p>}</Section>
        <Section title="History"><History items={a.history.map((h) => ({ ...h }))} /></Section>
      </div>
      {editable && <Section title={a.status === 'Rejected' ? 'Update and resubmit' : 'Provide the requested information'}>
        <form onSubmit={submit} noValidate>{err && <div className="alert error"><Icon name="alert" size={16} />{err}</div>}
          <div className="grid2">
            <Field label="ID type" required error={f.errors.id_type}><select {...f.bind('id_type')}><option value="">Select ID type</option>{ID_TYPES.map((t) => <option key={t}>{t}</option>)}</select></Field>
            <Field label="ID number" required error={f.errors.id_number}><input {...f.bind('id_number')} /></Field>
            <Field label="Street / house details" required error={f.errors.address}><input {...f.bind('address')} /></Field>
            <Field label="Contact number" required error={f.errors.contact_number} hint="Enter 10 digits after +63."><PhoneInput {...f.bind('contact_number')} /></Field>
          </div>
          <LocationFields value={f.v} onChange={(changes) => Object.entries(changes).forEach(([key, value]) => { if (['region_code', 'province_code', 'city_code', 'barangay_code'].includes(key)) f.set(key, value); })} errors={f.errors} required />
          <Field label="New ID document" optional hint="Upload a new file only if the previous one was unclear or incorrect."><FileInput accept="image/jpeg,image/png,application/pdf" files={file ? [file] : []} onFiles={(x) => setFile(x[0] || null)} /></Field>
          <Field label="Note to the administrator" optional><textarea rows={3} {...f.bind('note')} /></Field>
          <div className="row end"><Btn type="submit" tone="primary" busy={busy}>Submit for review</Btn></div></form></Section>}
    </div>
  );
}

/* ================= notifications ================= */
export function Notifications() {
  const { data, loading, error, reload } = useLoad(() => api.get('notifications'), []);
  const ping = () => window.dispatchEvent(new Event('ars:notifications-changed'));
  const open = async (n) => { if (!n.is_read) { await api.post('notifications/read', { id: n.notification_id }).catch(() => {}); ping(); } if (n.link) navigate(n.link); else reload(); };
  return (
    <div className="page"><div className="page-h"><div><h1>Notifications</h1><p className="muted">Updates about your bookings, bills and account.</p></div>
      <Btn icon="check" onClick={async () => { await api.post('notifications/read', { all: true }); ping(); reload(); }}>Mark all as read</Btn></div>
      {loading ? <Spinner /> : error ? <ErrorBox error={error} onRetry={reload} /> : !data.items.length ? <Empty icon="bell" title="You are all caught up">New notifications will appear here.</Empty> :
        <div className="card flush">{data.items.map((n) => (
          <button key={n.notification_id} className={'note' + (n.is_read ? '' : ' unread')} onClick={() => open(n)}>
            <span className="note-dot" /><span className="note-b"><strong>{n.title}</strong><span>{n.message}</span><small className="muted">{fdatetime(n.created_at)}</small></span>{n.link && <Icon name="right" size={14} />}</button>))}</div>}
    </div>
  );
}

/* ================= announcements ================= */
export function Announcements({ user }) {
  const { data, loading, error, reload } = useLoad(() => api.get('announcements'), []); const { toast, confirm } = useUi();
  const [edit, setEdit] = useState(null); const admin = user.role === 'Admin';
  const toggle = async (a) => { await api.post('announcements/toggle', { announcement_id: a.announcement_id }); reload(); };
  const del = async (a) => { if (await confirm({ title: 'Delete announcement', message: 'This removes the announcement for everyone.', tone: 'danger', confirmText: 'Delete' })) { await api.post('announcements/delete', { announcement_id: a.announcement_id }); toast('Announcement deleted.'); reload(); } };
  return (
    <div className="page"><div className="page-h"><div><h1>Announcements</h1><p className="muted">{admin ? 'Publish notices to landlords and tenants.' : 'Notices from the administrator.'}</p></div>
      {admin && <Btn tone="primary" icon="plus" onClick={() => setEdit({})}>New announcement</Btn>}</div>
      {loading ? <Spinner /> : error ? <ErrorBox error={error} onRetry={reload} /> : !data.items.length ? <Empty icon="megaphone" title="No announcements" /> :
        <div className="stack">{data.items.map((a) => (
          <article key={a.announcement_id} className={'card ann' + (a.is_active ? '' : ' muted-card')}>
            <header className="row between wrap"><h3>{a.title}</h3><div className="row gap">{admin && <Badge status={a.is_active ? 'Active' : 'Inactive'} />}<span className="chip">{a.audience}</span></div></header>
            <p className="pre">{a.body}</p><footer className="row between wrap"><span className="muted small">{a.author || 'Administrator'} - {fdate(a.created_at)}</span>
              {admin && <div className="row gap"><Btn size="sm" onClick={() => setEdit(a)} icon="edit">Edit</Btn><Btn onClick={() => toggle(a)}>{a.is_active ? 'Hide' : 'Show'}</Btn><Btn tone="danger" icon="trash" onClick={() => del(a)}>Delete</Btn></div>}</footer></article>))}</div>}
      {edit && <AnnouncementForm a={edit} onClose={() => setEdit(null)} onSaved={() => { setEdit(null); reload(); toast('Announcement saved.'); }} />}
    </div>
  );
}
function AnnouncementForm({ a, onClose, onSaved }) {
  const f = useForm({ title: a.title || '', body: a.body || '', audience: a.audience || 'All' }); const [busy, setBusy] = useState(false);
  const save = async () => { setBusy(true); try { await api.post('announcements/save', { ...f.v, announcement_id: a.announcement_id }); onSaved(); } catch (e) { f.setErrors(e.errors || { title: e.message }); setBusy(false); } };
  return <Modal title={a.announcement_id ? 'Edit announcement' : 'New announcement'} onClose={onClose} footer={<><Btn onClick={onClose}>Cancel</Btn><Btn tone="primary" busy={busy} onClick={save}>Save</Btn></>}>
    <Field label="Title" required error={f.errors.title}><input {...f.bind('title')} maxLength={150} /></Field>
    <Field label="Audience" required error={f.errors.audience}><select {...f.bind('audience')}><option value="All">Everyone</option><option value="Landlords">Landlords</option><option value="Tenants">Tenants</option></select></Field>
    <Field label="Message" required error={f.errors.body} hint={a.announcement_id ? 'Editing does not re-send notifications.' : 'Recipients get an in-system notification.'}><textarea rows={6} {...f.bind('body')} /></Field></Modal>;
}

/* ================= profile ================= */
export function Profile({ user }) {
  const { profile, refresh } = useAuth(); const { toast } = useUi(); const [tab, setTab] = useState('profile');
  const p = profile || {};
  const f = useForm({ first_name: user.first_name, middle_name: user.middle_name || '', last_name: user.last_name, contact_number: user.contact_number || '', date_of_birth: p.date_of_birth || '', gender: p.gender || '', address: p.address || '', region_code: p.region_code || '', province_code: p.province_code || '', city_code: p.city_code || '', barangay_code: p.barangay_code || '', postal_code: p.postal_code || '', bio: p.bio || '', payment_instructions: p.payment_instructions || '', occupation: p.occupation || '', emergency_contact_name: p.emergency_contact_name || '', emergency_contact_number: p.emergency_contact_number || '' });
  const pw = useForm({ current_password: '', new_password: '', confirm_password: '' }); const [busy, setBusy] = useState(false);
  const save = async (e) => {
    e.preventDefault();
    const errors = {};
    if (user.role !== 'Admin') {
      if (!String(f.v.date_of_birth || '').trim()) errors.date_of_birth = 'Date of Birth is required.';
      else if (f.v.date_of_birth > todayStr()) errors.date_of_birth = 'Date of Birth cannot be in the future.';
      if (!String(f.v.gender || '').trim()) errors.gender = 'Gender is required.';
      if (!String(f.v.occupation || '').trim()) errors.occupation = 'Occupation is required.';
      if (!String(f.v.address || '').trim()) errors.address = 'Street / House Number is required.';
      const emergencyDigits = phoneDigits(f.v.emergency_contact_number);
      if (!String(f.v.emergency_contact_number || '').trim()) errors.emergency_contact_number = 'Emergency Contact Number is required.';
      else if (!/^9\d{9}$/.test(emergencyDigits)) errors.emergency_contact_number = 'Enter 10 digits starting with 9 after the +63 country code.';
      if (!String(f.v.postal_code || '').trim()) errors.postal_code = 'Postal Code is required.';
      for (const [key, label] of [['region_code', 'Region'], ['province_code', 'Province'], ['city_code', 'City / Municipality'], ['barangay_code', 'Barangay']]) {
        if (!String(f.v[key] || '').trim()) errors[key] = `${label} is required.`;
      }
    }
    if (Object.keys(errors).length) { f.setErrors(errors); return; }
    setBusy(true);
    try { await api.post('me/profile', f.v); await refresh(); toast('Profile updated.'); f.setErrors({}); } catch (x) { f.setErrors(x.errors || {}); toast(x.message, 'error'); }
    setBusy(false);
  };
  const changePw = async (e) => { e.preventDefault(); setBusy(true); try { await api.post('me/password', pw.v); toast('Password changed.'); pw.setV({ current_password: '', new_password: '', confirm_password: '' }); } catch (x) { pw.setErrors(x.errors || {}); toast(x.message, 'error'); } setBusy(false); };
  const photo = async (files) => { if (!files[0]) return; try { await api.post('me/photo', { photo: files[0] }); await refresh(); toast('Profile photo updated.'); } catch (x) { toast(x.message, 'error'); } };
  const E = f.errors; const name = fullName(user);
  return (
    <div className="page"><div className="page-h"><div><h1>Profile and settings</h1><p className="muted">Manage your personal information and password.</p></div></div>
      <div className="card prof-head"><Avatar name={name} photo={user.profile_photo} size={64} /><div><h2>{name}</h2><p className="muted">{user.email} - {user.role}</p></div><FileInput accept="image/jpeg,image/png,image/webp" label="Change photo" onFiles={photo} /></div>
      <Tabs tabs={[{ key: 'profile', label: 'Personal information' }, { key: 'security', label: 'Password' }]} value={tab} onChange={setTab} />
      {tab === 'profile' ? (
        <form className="card" onSubmit={save} noValidate>
          <div className="grid3"><Field label="First name" required error={E.first_name}><input {...f.bind('first_name')} /></Field><Field label="Middle name" optional><input {...f.bind('middle_name')} /></Field><Field label="Last name" required error={E.last_name}><input {...f.bind('last_name')} /></Field></div>
          <div className="grid2"><Field label="Email" hint="Email is your login and cannot be changed here."><input value={user.email} disabled /></Field><Field label="Contact number" required error={E.contact_number} hint="Enter 10 digits after +63."><PhoneInput {...f.bind('contact_number')} /></Field></div>
          {user.role !== 'Admin' && <>
            <div className="grid2">
              <Field label="Date of Birth" required error={E.date_of_birth}><input type="date" max={todayStr()} {...f.bind('date_of_birth')} autoComplete="bday" /></Field>
              <Field label="Gender" required error={E.gender}><select {...f.bind('gender')}><option value="">Select gender</option><option value="Male">Male</option><option value="Female">Female</option></select></Field>
            </div>
            <Field label="Occupation" required error={E.occupation}><input {...f.bind('occupation')} autoComplete="organization-title" /></Field>
            <h3 className="fs">Place details</h3>
            <Field label="Street / House Number" required error={E.address}><input {...f.bind('address')} autoComplete="street-address" /></Field>
            <LocationFields value={f.v} onChange={(changes) => Object.entries(changes).forEach(([key, value]) => { if (['region_code', 'province_code', 'city_code', 'barangay_code'].includes(key)) f.set(key, value); })} errors={E} required />
            <Field label="Postal Code" required error={E.postal_code}><input {...f.bind('postal_code')} autoComplete="postal-code" maxLength={20} /></Field>
            <div className="grid2">
              {user.role === 'Tenant' && <Field label="Emergency contact" optional><input {...f.bind('emergency_contact_name')} /></Field>}
              <Field label="Emergency Contact Number" required error={E.emergency_contact_number} hint="Enter 10 digits after +63."><PhoneInput {...f.bind('emergency_contact_number')} /></Field>
            </div>
          </>}
          {user.role === 'Landlord' && <><Field label="About you" optional><textarea rows={3} {...f.bind('bio')} /></Field><Field label="Payment instructions" optional hint="Shown to your tenants when they pay (GCash number, bank account, etc.)."><textarea rows={3} {...f.bind('payment_instructions')} /></Field></>}
          <div className="row end"><Btn type="submit" tone="primary" busy={busy}>Save changes</Btn></div>
        </form>
      ) : (
        <form className="card narrow" onSubmit={changePw} noValidate>
          <Field label="Current password" required error={pw.errors.current_password}><PasswordInput {...pw.bind('current_password')} autoComplete="current-password" /></Field>
          <Field label="New password" required error={pw.errors.new_password} hint="At least 8 characters with a letter and a number"><PasswordInput {...pw.bind('new_password')} autoComplete="new-password" /></Field>
          <Field label="Confirm new password" required error={pw.errors.confirm_password}><PasswordInput {...pw.bind('confirm_password')} autoComplete="new-password" /></Field>
          <div className="row end"><Btn type="submit" tone="primary" busy={busy}>Change password</Btn></div>
        </form>)}
    </div>
  );
}

/* ================= reports ================= */
export function Reports({ user }) {
  const { data, loading, error, reload } = useLoad(() => api.get('reports'), []);
  if (loading) return <div className="page"><Spinner /></div>; if (error) return <div className="page"><ErrorBox error={error} onRetry={reload} /></div>;
  const m = data.monthly_collection; const max = Math.max(1, ...m.map((x) => Number(x.total)));
  const total = m.reduce((s, x) => s + Number(x.total), 0); const un = Object.fromEntries(data.units.map((x) => [x.status, Number(x.units)])); const all = Object.values(un).reduce((a, b) => a + b, 0);
  const rate = all ? Math.round(((un.Occupied || 0) / all) * 100) : 0;
  return (
    <div className="page"><div className="page-h"><div><h1>Reports</h1><p className="muted">{user.role === 'Admin' ? 'System-wide figures' : 'Figures for your properties'}, computed live from the database.</p></div><Btn icon="print" onClick={() => window.print()}>Print</Btn></div>
      <div className="stats"><StatCard label="Collected (last 12 months)" value={peso(total)} icon="wallet" /><StatCard label="Occupancy rate" value={rate + '%'} icon="building" hint={`${un.Occupied || 0} of ${all} units`} /><StatCard label="Overdue bills" value={data.overdue.length} icon="alert" tone={data.overdue.length ? 'attention' : ''} /></div>
      <Section title="Monthly rental collection (verified payments)">
        {!m.length ? <Empty icon="chart" title="No verified payments yet" /> : <div className="bars" role="img" aria-label="Monthly collection chart">{m.map((x) => <div key={x.month} className="bar"><span className="bar-v">{peso(x.total)}</span><span className="bar-f" style={{ height: Math.max(4, (Number(x.total) / max) * 100) + '%' }} /><span className="bar-l">{x.month}</span></div>)}</div>}
      </Section>
      <div className="cols2">
        <Section title="Bills by status"><Tbl cols={['Status', 'Bills', 'Billed', 'Collected']} rows={data.bills.map((b) => [<Badge status={b.status} />, b.bills, peso(b.amount_due), peso(b.amount_paid)])} empty="No bills yet" /></Section>
        <Section title="Bookings by status"><Tbl cols={['Status', 'Bookings']} rows={data.bookings.map((b) => [<Badge status={b.status} />, b.bookings])} empty="No bookings yet" /></Section>
      </div>
      <Section title="Buildings"><Tbl cols={['Building', 'Units', 'Occupied', 'Collected']} rows={data.buildings.map((b) => [b.name, b.units, b.occupied, peso(b.collected)])} empty="No buildings" /></Section>
      <Section title="Overdue payments"><Tbl cols={['Tenant', 'Unit', 'Bill', 'Due date', 'Days late', 'Balance']} rows={data.overdue.map((o) => [o.tenant_name, `${o.building_name} - ${o.unit_number}`, <Link to={'/app/bills/' + o.bill_id}>{o.bill_type}</Link>, fdate(o.due_date), o.days_overdue, peso(o.balance)])} empty="No overdue payments" /></Section>
    </div>
  );
}
export function Tbl({ cols, rows, empty }) {
  if (!rows.length) return <Empty icon="inbox" title={empty || 'No records'} />;
  return <div className="table-wrap"><table className="tbl"><thead><tr>{cols.map((c) => <th key={c}>{c}</th>)}</tr></thead><tbody>{rows.map((r, i) => <tr key={i}>{r.map((c, j) => <td key={j}>{c}</td>)}</tr>)}</tbody></table></div>;
}

/* ================= tenant: my apartment ================= */
export function MyApartment() {
  const ag = useLoad(() => api.get('agreements/mine'), []);
  const a = ag.data?.agreement; const unit = useLoad(() => (a ? api.get('public/unit', { id: a.unit_id }).catch(() => null) : Promise.resolve(null)), [a?.unit_id]);
  if (ag.loading) return <div className="page"><Spinner /></div>; if (ag.error) return <div className="page"><ErrorBox error={ag.error} onRetry={ag.reload} /></div>;
  if (!a) return <div className="page"><div className="page-h"><div><h1>My apartment</h1></div></div><Empty icon="building" title="You do not have a rental yet">Browse available units and submit a booking.</Empty><Btn tone="primary" onClick={() => navigate('/properties')}>Browse properties</Btn></div>;
  const u = unit.data?.unit; const next = a.bills.find((b) => b.status !== 'Paid');
  return (
    <div className="page"><div className="page-h"><div><h1>My apartment</h1><p className="muted">{a.building_name} - Unit {a.unit_number}</p></div><Link to="/app/agreement" className="btn">View agreement</Link></div>
      <div className="apt">
        <Photo file={u?.photos?.[0]?.file_name} alt="" className="apt-img" icon="building" />
        <div className="card"><div className="row between"><h2>{a.building_name}, Unit {a.unit_number}</h2><Badge status={a.status} /></div><p className="loc"><Icon name="pin" size={14} />{formatAddress(a.address_line, a.location, a.city, a.province)}</p>
          <Info items={[['Unit type', a.unit_type], ['Monthly rent', peso(a.monthly_rent)], ['Rental period', `${fdate(a.start_date)} to ${fdate(a.end_date)}`], ['Rent due day', `Day ${a.due_day} of each month`], ['Landlord', a.landlord_name], ['Landlord contact', formatPhone(a.landlord_contact)]]} />
          {next && <div className="alert info"><Icon name="calendar" size={16} />Next bill: {next.bill_type}, {peso(next.amount_due - next.amount_paid)} due {fdate(next.due_date)}. <Link to={'/app/bills/' + next.bill_id}>Open bill</Link></div>}</div>
      </div>
    </div>
  );
}
