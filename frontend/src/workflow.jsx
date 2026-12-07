import { useRef, useState } from 'react';
import { api, fileUrl } from './api';
import MasterDetail, { DetailHeader } from './MasterDetail';
import { Link, navigate } from './router';
import { Avatar, Badge, Btn, Empty, Field, FileInput, History, Icon, Info, Modal, PhoneInput, Photo, ReasonModal, Section, StatCard, Tabs, useForm, useLoad, useUi } from './ui';
import { Tbl } from './pages';
import { ID_TYPES, addDays, fdate, fdatetime, formatAddress, formatPhone, fullName, peso, todayStr, uid } from './utils';

const BOOKING_ST = ['Pending', 'Under Review', 'Information Required', 'Approved', 'Rejected', 'Converted to Rental', 'Cancelled'];
const AGR_ST = ['Pending', 'Active', 'Expiring', 'Completed', 'Terminated'];
const BILL_ST = ['Upcoming', 'Due', 'Partially Paid', 'Paid', 'Overdue'];
const PAY_ST = ['Pending Verification', 'Verified', 'Rejected'];
const Row = ({ top, sub, right }) => <span className="md-row"><span className="md-t"><strong>{top}</strong><small>{sub}</small></span><span className="md-r">{right}</span></span>;

/* ================= bookings ================= */
export function Bookings({ user }) {
  const T = user.role === 'Tenant';
  return (
    <MasterDetail page="bookings" title={T ? 'My bookings' : 'Booking applications'} subtitle={T ? 'Track your applications and respond to requests for information.' : user.role === 'Admin' ? 'Monitor every booking. Property owners make the approval decisions.' : 'Review tenant applications for your units.'}
      listRoute="bookings" detailRoute="bookings/detail" idKey="booking_id" searchPlaceholder={T ? 'Search by building or unit' : 'Search by tenant, unit or building'}
      filters={[{ key: 'status', label: 'Status', options: BOOKING_ST }]} emptyTitle="No bookings found" emptyText={T ? 'Find a unit and submit your first application.' : 'Applications will appear here.'}
      renderItem={(b) => <><Avatar name={T ? b.building_name : `${b.first_name} ${b.last_name}`} size={38} /><Row top={T ? `${b.building_name} - ${b.unit_number}` : `${b.first_name} ${b.last_name}`} sub={T ? `Move-in ${fdate(b.move_in_date)}` : `${b.building_name} - ${b.unit_number}`} right={<Badge status={b.status} />} /></>}
      renderDetail={(d, ctx) => <BookingDetail b={d.booking} user={user} ctx={ctx} />} />
  );
}

function BookingDetail({ b, user, ctx }) {
  const { toast, confirm } = useUi(); const [tab, setTab] = useState('application'); const [modal, setModal] = useState(null); const T = user.role === 'Tenant';
  const act = async (action, extra = {}) => { await api.post('bookings/decide', { booking_id: b.booking_id, action, ...extra }); ctx.refresh(); };
  const run = async (fn, msg) => { try { await fn(); if (msg) toast(msg); } catch (e) { toast(e.message, 'error'); } };
  const has = (a) => b.actions.includes(a);
  const actions = <>
    {has('review') && <Btn icon="eye" onClick={() => run(() => act('review'), 'Marked as under review.')}>Start review</Btn>}
    {has('approve') && <Btn tone="primary" icon="check" onClick={() => setModal('approve')}>Approve</Btn>}
    {has('request_info') && <Btn onClick={() => setModal('info')}>Request information</Btn>}
    {has('reject') && <Btn tone="danger" onClick={() => setModal('reject')}>Reject</Btn>}
    {has('create_agreement') && <Btn tone="primary" icon="file" onClick={() => setModal('agreement')}>Create rental agreement</Btn>}
    {has('resubmit') && <Btn tone="primary" icon="edit" onClick={() => setModal('resubmit')}>Update and resubmit</Btn>}
    {has('cancel') && <Btn tone="danger" onClick={async () => { if (await confirm({ title: 'Cancel application', message: 'Cancel this booking application?', tone: 'danger', confirmText: 'Cancel application' })) run(async () => { await api.post('bookings/cancel', { booking_id: b.booking_id }); ctx.refresh(); }, 'Application cancelled.'); }}>Cancel application</Btn>}
  </>;
  const name = `${b.first_name} ${b.last_name}`;
  return (
    <div className="detail">
      <DetailHeader media={T ? <Photo file={b.unit_photo} className="dh-img" icon="door" /> : <Avatar name={name} photo={b.tenant_photo} size={56} />}
        title={T ? `${b.building_name} - Unit ${b.unit_number}` : name} subtitle={T ? `Application #${b.booking_id}` : `Applied for ${b.building_name} - Unit ${b.unit_number}`}
        badges={<><Badge status={b.status} />{b.is_custom ? <span className="chip">Custom duration</span> : null}</>} actions={actions} />
      {b.status === 'Information Required' && <div className="alert warn"><Icon name="alert" size={16} /><div><strong>{T ? 'The landlord needs more information' : 'Waiting for the tenant'}</strong><p>{b.decision_reason}</p></div></div>}
      {b.status === 'Rejected' && <div className="alert error"><Icon name="alert" size={16} /><div><strong>Application rejected</strong><p>{b.decision_reason}</p></div></div>}
      {b.conflict && !T && <div className="alert warn"><Icon name="alert" size={16} />Another approved booking or rental already covers part of these dates. This application cannot be approved.</div>}
      {b.status === 'Approved' && !b.agreement && <div className="alert info"><Icon name="info" size={16} />{T ? 'Approved. The landlord will prepare your rental agreement next.' : 'Approved. Create the rental agreement to continue.'}</div>}
      {b.agreement && <div className="alert info"><Icon name="file" size={16} />Rental agreement #{b.agreement.agreement_id} is {b.agreement.status === 'Pending Agreement' ? 'Pending' : b.agreement.status}. <Link to={T ? '/app/agreement' : '/app/agreements/' + b.agreement.agreement_id}>Open agreement</Link></div>}
      <Tabs tabs={[{ key: 'application', label: 'Application' }, { key: 'property', label: 'Property' }, { key: 'documents', label: 'Documents', count: b.documents.length }, { key: 'history', label: 'History' }]} value={tab} onChange={setTab} />
      {tab === 'application' && <><Section title="Applicant"><Info items={[['Full name', [b.first_name, b.middle_name, b.last_name].filter(Boolean).join(' ')], ['Email', b.tenant_email], ['Contact number', formatPhone(b.contact_number)], ['Occupants', b.occupants]]} /></Section>
        <Section title="Requested rental"><Info items={[['Preferred move-in', fdate(b.move_in_date)], ['Rental duration', b.is_custom ? `Custom - ${b.custom_months} months` : b.duration_label], ['Estimated end', fdate(addDays(b.move_out_date, -1))], ['Monthly rent', peso(b.monthly_rent_snapshot)], ['Submitted', fdatetime(b.created_at)], ['Additional requests', b.additional_requests]]} /></Section></>}
      {tab === 'property' && <Section title="Selected property"><Info items={[['Building', b.building_name], ['Address', formatAddress(b.address_line, b.location, b.city, b.province)], ['Unit', b.unit_number], ['Monthly rent at application', peso(b.monthly_rent_snapshot)], ['Current advertised rent', peso(b.current_unit_rent)], ['Landlord', b.landlord_name]]} /></Section>}
      {tab === 'documents' && <Section title="Identification"><Info items={[['ID type', b.id_type], ['ID number', b.id_number]]} />
        {b.documents.length ? <ul className="plain-list">{b.documents.map((d) => <li key={d.document_id}><a className="btn sm" href={fileUrl('doc', d.document_id)} target="_blank" rel="noreferrer"><Icon name="eye" size={14} />View {d.original_name}</a><span className="muted small">{fdatetime(d.uploaded_at)}</span></li>)}</ul> : <Empty icon="file" title="No documents" />}</Section>}
      {tab === 'history' && <Section title="Status history"><History items={b.history} /></Section>}
      {modal === 'approve' && <ApproveModal b={b} onClose={() => setModal(null)} onDone={(m) => run(() => act('approve', m ? { approved_months: m } : {}), 'Application approved.')} />}
      {modal === 'info' && <ReasonModal title="Request more information" tone="primary" confirmText="Send request" label="What is needed?" hint="The tenant is notified and can update the application." onClose={() => setModal(null)} onSubmit={async (r) => { await act('request_info', { reason: r }); toast('Request sent to the tenant.'); }} />}
      {modal === 'reject' && <ReasonModal title="Reject application" confirmText="Reject application" onClose={() => setModal(null)} onSubmit={async (r) => { await act('reject', { reason: r }); toast('Application rejected.'); }} />}
      {modal === 'agreement' && <AgreementForm booking={b} onClose={() => setModal(null)} onDone={(id) => { toast('Rental agreement sent to the tenant.'); navigate('/app/agreements/' + id); }} />}
      {modal === 'resubmit' && <ResubmitModal b={b} onClose={() => setModal(null)} onDone={() => { toast('Updated application submitted.'); ctx.refresh(); }} />}
    </div>
  );
}
function ApproveModal({ b, onClose, onDone }) {
  const [m, setM] = useState(b.custom_months || ''); const [busy, setBusy] = useState(false);
  return <Modal title="Approve application" onClose={onClose} size="sm" footer={<><Btn onClick={onClose}>Cancel</Btn><Btn tone="primary" busy={busy} onClick={async () => { setBusy(true); await onDone(b.is_custom ? m : null); onClose(); }}>Approve</Btn></>}>
    <p>Approve {b.first_name} {b.last_name} for unit {b.unit_number}? Availability is re-checked when you confirm, and the tenant is notified.</p>
    {b.is_custom ? <Field label="Approved duration (months)" required hint="The tenant asked for a custom duration. You can adjust it."><input type="number" min="1" max="60" value={m} onChange={(e) => setM(e.target.value)} /></Field> : null}</Modal>;
}
function AgreementForm({ booking, agreement, onClose, onDone }) {
  const f = useForm({ security_deposit: agreement?.security_deposit ?? (booking ? booking.monthly_rent_snapshot : 0), advance_months: agreement?.advance_months ?? 1, due_day: agreement?.due_day ?? 5, terms: agreement?.terms ?? '' }); const [busy, setBusy] = useState(false); const [err, setErr] = useState('');
  const rent = agreement?.monthly_rent ?? booking.monthly_rent_snapshot;
  const save = async () => { setBusy(true); setErr(''); try { const r = agreement ? await api.post('agreements/update', { ...f.v, agreement_id: agreement.agreement_id }) : await api.post('agreements/create', { ...f.v, booking_id: booking.booking_id }); onDone(r.agreement.agreement_id); onClose(); } catch (e) { f.setErrors(e.errors || {}); setErr(e.message); setBusy(false); } };
  return <Modal title={agreement ? 'Edit rental agreement' : 'Create rental agreement'} size="lg" onClose={onClose} footer={<><Btn onClick={onClose}>Cancel</Btn><Btn tone="primary" busy={busy} onClick={save}>{agreement ? 'Save changes' : 'Create and send agreement'}</Btn></>}>
    {err && <div className="alert error"><Icon name="alert" size={16} />{err}</div>}
    <div className="alert info"><Icon name="info" size={16} />Monthly rent is fixed at <strong>{peso(rent)}</strong> from the approved booking. It cannot be typed in or changed here; bills are generated automatically from it.</div>
    <div className="grid3"><Field label="Security deposit (PHP)" required error={f.errors.security_deposit} hint="Billed separately from rent"><input type="number" min="0" step="0.01" {...f.bind('security_deposit')} /></Field>
      <Field label="Advance rent (months)" required error={f.errors.advance_months} hint="Applied to the last month(s) of the term"><input type="number" min="0" max="3" {...f.bind('advance_months')} /></Field>
      <Field label="Rent due day of month" required error={f.errors.due_day} hint="1 to 28"><input type="number" min="1" max="28" {...f.bind('due_day')} /></Field></div>
    <Field label="Terms and conditions" optional hint="Leave blank to use the standard terms."><textarea rows={8} {...f.bind('terms')} /></Field></Modal>;
}
function ResubmitModal({ b, onClose, onDone }) {
  const u = useLoad(() => api.get('public/unit', { id: b.unit_id }), [b.unit_id]);
  const f = useForm({ contact_number: b.contact_number, move_in_date: b.move_in_date, duration_id: b.duration_id, custom_months: b.custom_months || '', occupants: b.occupants, additional_requests: b.additional_requests || '', id_type: b.id_type, id_number: b.id_number, note: '' });
  const [file, setFile] = useState(null); const [busy, setBusy] = useState(false); const [err, setErr] = useState(''); const durs = u.data?.unit.durations || []; const dur = durs.find((d) => String(d.duration_id) === String(f.v.duration_id));
  const save = async () => { setBusy(true); setErr(''); try { await api.post('bookings/resubmit', { ...f.v, booking_id: b.booking_id, id_file: file }); onDone(); onClose(); } catch (e) { f.setErrors(e.errors || {}); setErr(e.message); setBusy(false); } };
  return <Modal title="Update and resubmit application" size="lg" onClose={onClose} footer={<><Btn onClick={onClose}>Cancel</Btn><Btn tone="primary" busy={busy} onClick={save}>Resubmit</Btn></>}>
    <div className="alert warn"><Icon name="alert" size={16} /><div><strong>Requested by the landlord</strong><p>{b.decision_reason}</p></div></div>
    {err && <div className="alert error"><Icon name="alert" size={16} />{err}</div>}
    <div className="grid2"><Field label="Contact number" required error={f.errors.contact_number} hint="Enter 10 digits after +63."><PhoneInput {...f.bind('contact_number')} /></Field>
      <Field label="Preferred move-in date" required error={f.errors.move_in_date}><input type="date" min={todayStr()} {...f.bind('move_in_date')} /></Field>
      <Field label="Rental duration" required error={f.errors.duration_id}><select {...f.bind('duration_id')}>{durs.map((d) => <option key={d.duration_id} value={d.duration_id}>{d.label}</option>)}</select></Field>
      {dur?.is_custom ? <Field label="Custom months" required error={f.errors.custom_months}><input type="number" min="1" max="60" {...f.bind('custom_months')} /></Field> : null}
      <Field label="Occupants" required error={f.errors.occupants}><input type="number" min="1" {...f.bind('occupants')} /></Field>
      <Field label="ID type" required error={f.errors.id_type}><select {...f.bind('id_type')}>{[...new Set([f.v.id_type, ...ID_TYPES])].map((t) => <option key={t}>{t}</option>)}</select></Field>
      <Field label="ID number" required error={f.errors.id_number}><input {...f.bind('id_number')} /></Field></div>
    <Field label="Upload a new ID" optional><FileInput accept="image/jpeg,image/png,application/pdf" files={file ? [file] : []} onFiles={(x) => setFile(x[0] || null)} /></Field>
    <Field label="Additional requests" optional><textarea rows={2} {...f.bind('additional_requests')} /></Field>
    <Field label="Message to the landlord" optional><textarea rows={2} {...f.bind('note')} /></Field></Modal>;
}

/* ================= agreements ================= */
export function Agreements({ user }) {
  const T = user.role === 'Tenant';
  return (
    <MasterDetail page="agreements" title="Rental agreements" subtitle="Agreements are created from approved bookings. Tenant acceptance starts the rental and its automatic monthly billing."
      listRoute="agreements" detailRoute="agreements/detail" idKey="agreement_id" searchPlaceholder="Search by tenant, unit or building" filters={[{ key: 'status', label: 'Status', options: AGR_ST }]}
      emptyTitle="No agreements yet" emptyText="Approve a booking to create the first agreement."
      renderItem={(a) => <><Avatar name={a.tenant_name} photo={a.tenant_photo} size={38} /><Row top={T ? `${a.building_name} - ${a.unit_number}` : a.tenant_name} sub={`${a.building_name} - ${a.unit_number} - ${fdate(a.start_date)}`} right={<Badge status={a.status} />} /></>}
      renderDetail={(d, ctx) => <AgreementView a={d.agreement} user={user} ctx={ctx} />} />
  );
}
export function AgreementPage({ user }) {
  const { data, loading, error, reload } = useLoad(() => api.get('agreements/mine'), []);
  if (loading) return <div className="page"><div className="state"><span className="spinner" /></div></div>;
  if (error) return <div className="page"><Empty icon="alert" title={error.message} /></div>;
  if (!data.agreement) return <div className="page"><div className="page-h"><div><h1>Rental agreement</h1></div></div><Empty icon="file" title="No rental agreement yet">Your agreement appears here after the landlord approves your booking.</Empty></div>;
  return <div className="page"><div className="page-h"><div><h1>Rental agreement</h1><p className="muted">Review and accept your agreement, and see your deposit and billing.</p></div></div><div className="card"><AgreementView a={data.agreement} user={user} ctx={{ refresh: reload, reload }} /></div></div>;
}
function AgreementView({ a, user, ctx }) {
  const { toast, confirm } = useUi(); const [tab, setTab] = useState('overview'); const [modal, setModal] = useState(null); const T = user.role === 'Tenant';
  const run = async (fn, msg) => { try { await fn(); if (msg) toast(msg); ctx.refresh(); } catch (e) { toast(e.message, 'error'); } };
  const has = (x) => a.actions.includes(x);
  const post = (r) => api.post('agreements/' + r, { agreement_id: a.agreement_id });
  const actions = <>
    {has('accept') && <Btn tone="primary" icon="check" onClick={async () => { if (await confirm({ title: 'Accept agreement', message: 'By accepting you agree to the rent, deposit, advance rent, dates and terms shown in this agreement. Your rental will become active immediately.', confirmText: 'I accept' })) run(() => post('accept'), 'Agreement accepted. Your rental is now active and bills were generated.'); }}>Accept Agreement</Btn>}
    {has('edit') && <Btn icon="edit" onClick={() => setModal('edit')}>Edit terms</Btn>}
    {has('terminate') && <Btn tone="danger" onClick={() => setModal('terminate')}>{a.status === 'Pending Agreement' ? 'Cancel agreement' : 'Terminate rental'}</Btn>}
  </>;
  const adv = Number(a.advance_months);
  return (
    <div className="detail">
      <DetailHeader media={<span className="dh-ic"><Icon name="file" size={26} /></span>} title={`Agreement #${a.agreement_id}`} subtitle={`${a.building_name} - Unit ${a.unit_number}`} badges={<><Badge status={a.status} />{a.status === 'Pending Agreement' && <span className="chip">{a.tenant_accepted_at ? 'Accepted by tenant' : 'Awaiting tenant acceptance'}</span>}</>} actions={actions} />
      {a.status === 'Pending Agreement' && T && !a.tenant_accepted_at && <div className="alert info"><Icon name="info" size={16} />Please review the terms below and accept the agreement. Your rental becomes active immediately after you accept.</div>}
      {a.status === 'Terminated' && <div className="alert error"><Icon name="alert" size={16} />Terminated: {a.ended_reason}</div>}
      <Tabs tabs={[{ key: 'overview', label: 'Overview' }, { key: 'billing', label: 'Billing', count: a.bills.length }, { key: 'terms', label: 'Terms' }]} value={tab} onChange={setTab} />
      {tab === 'overview' && <>
        <div className="cols2"><Section title="Tenant"><Info cols={1} items={[['Name', a.tenant_name], ['Email', a.tenant_email], ['Contact', formatPhone(a.tenant_contact)]]} /></Section>
          <Section title="Landlord"><Info cols={1} items={[['Name', a.landlord_name], ['Email', a.landlord_email], ['Contact', formatPhone(a.landlord_contact)]]} /></Section></div>
        <Section title="Property"><Info items={[['Building', a.building_name], ['Address', formatAddress(a.address_line, a.location, a.city, a.province)], ['Unit', `${a.unit_number} (${a.unit_type})`], ['Capacity', a.capacity + ' occupants']]} /></Section>
        <Section title="Rental terms"><Info items={[['Agreed monthly rent', <strong>{peso(a.monthly_rent)}</strong>], ['Rental duration', a.duration_months + ' months'], ['Start date', fdate(a.start_date)], ['End date', fdate(a.end_date)], ['Rent due day', `Day ${a.due_day} of each month`], ['Activated', fdatetime(a.activated_at)], ['Accepted by tenant', fdatetime(a.tenant_accepted_at)]]} />
          <p className="muted small">The agreed rent is a snapshot. Later changes to the advertised unit price do not affect it.</p></Section></>}
      {tab === 'billing' && <>
        <div className="stats small">
          <StatCard label={`Security deposit (${peso(a.security_deposit)})`} value={peso(a.deposit_paid)} icon="wallet" hint="Paid and verified" />
          <StatCard label={`Advance rent (${adv} mo, ${peso(a.advance_required)})`} value={peso(a.advance_paid)} icon="wallet" hint="Paid and verified" />
          <StatCard label="Monthly rent balance" value={peso(a.balance)} icon="card" tone={a.balance > 0 ? 'attention' : ''} />
        </div>
        <Section title="Bills"><p className="muted small">Deposit and advance rent are separate bills and are never mixed with monthly rent. {adv > 0 ? `Advance rent covers the last ${adv} month(s), so those months are not billed again.` : ''}</p>
          <Tbl cols={['Bill', 'Period', 'Due', 'Amount', 'Paid', 'Status']} empty={a.status === 'Pending Agreement' ? 'Bills are generated when the tenant accepts the agreement.' : 'No bills yet'}
            rows={a.bills.map((b) => [<Link to={'/app/bills/' + b.bill_id}>{b.bill_type}</Link>, `${fdate(b.period_start)} - ${fdate(b.period_end)}`, fdate(b.due_date), peso(b.amount_due), peso(b.amount_paid), <Badge status={b.status} />])} /></Section></>}
      {tab === 'terms' && <Section title="Terms and conditions"><p className="pre">{a.terms}</p></Section>}
      {modal === 'edit' && <AgreementForm agreement={a} onClose={() => setModal(null)} onDone={() => { toast('Agreement updated.'); ctx.refresh(); }} />}
      {modal === 'terminate' && <ReasonModal title={a.status === 'Pending Agreement' ? 'Cancel agreement' : 'Terminate rental'} confirmText="Confirm" hint="Future unpaid bills are removed. Paid history is kept." onClose={() => setModal(null)} onSubmit={async (r) => { await api.post('agreements/terminate', { agreement_id: a.agreement_id, reason: r }); toast('Agreement closed.'); ctx.refresh(); }} />}
    </div>
  );
}

/* ================= bills ================= */
export function Bills({ user }) {
  const T = user.role === 'Tenant';
  return (
    <MasterDetail page="bills" title="Rental payments" subtitle="Bills are generated automatically from active agreements. Nobody has to type in the monthly rent." listRoute="bills" detailRoute="bills/detail" idKey="bill_id"
      searchPlaceholder="Search by tenant, unit or building" filters={[{ key: 'status', label: 'Status', options: BILL_ST }, { key: 'type', label: 'Type', options: ['Monthly Rent', 'Advance Rent', 'Security Deposit'] }]}
      emptyTitle="No bills yet" emptyText="Bills appear after a rental agreement is activated."
      renderItem={(b) => <Row top={T ? b.bill_type : `${b.tenant_name} - ${b.bill_type}`} sub={`${b.building_name} - ${b.unit_number} - due ${fdate(b.due_date)}`} right={<><strong>{peso(b.amount_due)}</strong><Badge status={b.status} /></>} />}
      renderDetail={(d, ctx) => <BillDetail b={d.bill} user={user} ctx={ctx} />} />
  );
}
function BillDetail({ b, user, ctx }) {
  const [pay, setPay] = useState(false); const { toast } = useUi(); const T = user.role === 'Tenant';
  return (
    <div className="detail">
      <DetailHeader media={<span className="dh-ic"><Icon name="card" size={26} /></span>} title={`${b.bill_type} - due ${fdate(b.due_date)}`} subtitle={`${b.building_name} - Unit ${b.unit_number}${T ? '' : ' - ' + b.tenant_name}`} badges={<Badge status={b.status} />}
        actions={b.can_pay ? <Btn tone="primary" icon="wallet" onClick={() => setPay(true)}>Pay this bill</Btn> : null} />
      <div className="stats small"><StatCard label="Total amount" value={peso(b.amount_due)} icon="receipt" /><StatCard label="Amount paid" value={peso(b.amount_paid)} icon="check" /><StatCard label="Outstanding balance" value={peso(b.balance)} icon="card" tone={Number(b.balance) > 0 && b.status === 'Overdue' ? 'attention' : ''} /><StatCard label="Due date" value={fdate(b.due_date)} icon="calendar" /></div>
      {Number(b.pending_amount) > 0 && <div className="alert info"><Icon name="clock" size={16} />{peso(b.pending_amount)} is awaiting verification. It will reduce the balance once verified.</div>}
      <Section title="Details"><Info items={[['Bill type', b.bill_type], ['Period', `${fdate(b.period_start)} - ${fdate(b.period_end)}`], ['Agreement', <Link to={T ? '/app/agreement' : '/app/agreements/' + b.agreement_id}>#{b.agreement_id}</Link>], ['Landlord', b.landlord_name]]} /></Section>
      {T && b.payment_instructions && <Section title="Where to pay"><p className="pre">{b.payment_instructions}</p></Section>}
      <Section title="Payments on this bill"><Tbl cols={['Date', 'Amount', 'Method', 'Reference', 'Status', '']} empty="No payments submitted yet"
        rows={b.payments.map((p) => [fdate(p.paid_on), peso(p.amount), p.method, p.reference_number || '-', <><Badge status={p.status} />{p.rejection_reason && <small className="muted db">{p.rejection_reason}</small>}</>, <Link to={'/app/payments/' + p.payment_id} className="btn sm">{p.status === 'Pending Verification' && !T ? 'Review' : 'Open'}</Link>])} /></Section>
      {pay && <PaymentForm bill={b} onClose={() => setPay(false)} onDone={() => { toast('Payment submitted for verification.'); ctx.refresh(); }} />}
    </div>
  );
}
function PaymentForm({ bill, onClose, onDone }) {
  const key = useRef(uid()); const f = useForm({ amount: bill.payable, method: 'GCash', reference_number: '', paid_on: todayStr() }); const [file, setFile] = useState(null); const [busy, setBusy] = useState(false); const [err, setErr] = useState('');
  const submit = async () => {
    setBusy(true); setErr('');
    try { await api.post('payments/submit', { ...f.v, bill_id: bill.bill_id, proof: file, idempotency_key: key.current }); onDone(); onClose(); }
    catch (e) { f.setErrors(e.errors || {}); setErr(e.message); setBusy(false); }
  };
  const part = Number(f.v.amount) > 0 && Number(f.v.amount) < Number(bill.payable);
  return <Modal title="Submit a payment" onClose={onClose} footer={<><Btn onClick={onClose}>Cancel</Btn><Btn tone="primary" busy={busy} onClick={submit}>Submit payment</Btn></>}>
    {err && <div className="alert error"><Icon name="alert" size={16} />{err}</div>}
    <div className="alert info"><Icon name="info" size={16} />Payable balance: <strong>{peso(bill.payable)}</strong>. Your payment is verified by the landlord before the balance changes. You are not charged by this form.</div>
    {bill.payment_instructions && <div className="paybox"><strong>Where to pay</strong><p className="pre small">{bill.payment_instructions}</p></div>}
    <div className="grid2"><Field label="Amount paid (PHP)" required error={f.errors.amount} hint={part ? 'Partial payment: the rest stays as balance.' : 'You can pay in full or in part.'}><input type="number" min="1" step="0.01" max={bill.payable} {...f.bind('amount')} /></Field>
      <Field label="Payment method" required error={f.errors.method}><select {...f.bind('method')}><option>GCash</option><option>Bank Transfer</option><option>Cash</option></select></Field>
      <Field label="Reference number" required={f.v.method !== 'Cash'} optional={f.v.method === 'Cash'} error={f.errors.reference_number}><input {...f.bind('reference_number')} /></Field>
      <Field label="Date paid" required error={f.errors.paid_on}><input type="date" max={todayStr()} {...f.bind('paid_on')} /></Field></div>
    <Field label="Proof of payment" required={f.v.method !== 'Cash'} optional={f.v.method === 'Cash'} error={f.errors.proof} hint="Screenshot, receipt photo or PDF, up to 5 MB."><FileInput accept="image/jpeg,image/png,application/pdf" files={file ? [file] : []} onFiles={(x) => setFile(x[0] || null)} /></Field></Modal>;
}

/* ================= payments ================= */
export function Payments({ user }) {
  const T = user.role === 'Tenant';
  return (
    <MasterDetail page="payments" title={T ? 'Payment history' : 'Payment verification'} subtitle={T ? 'Every payment you submitted and its verification result.' : 'Review submitted proof and verify or reject payments. Balances change only after verification.'}
      listRoute="payments" detailRoute="payments/detail" idKey="payment_id" searchPlaceholder="Search by tenant, unit or reference" filters={[{ key: 'status', label: 'Status', options: PAY_ST }]}
      emptyTitle="No payments found" renderItem={(p) => <Row top={T ? `${p.bill_type} - ${peso(p.amount)}` : `${p.tenant_name} - ${peso(p.amount)}`} sub={`${p.building_name} - ${p.unit_number} - ${p.method}`} right={<Badge status={p.status} />} />}
      renderDetail={(d, ctx) => <PaymentDetail p={d.payment} user={user} ctx={ctx} />} />
  );
}
function PaymentDetail({ p, user, ctx }) {
  const { toast, confirm } = useUi(); const [reject, setReject] = useState(false); const T = user.role === 'Tenant'; const [imgBad, setImgBad] = useState(false);
  const verify = async () => { if (await confirm({ title: 'Verify payment', message: `Confirm that ${peso(p.amount)} was received. The bill balance will be updated and a receipt issued.`, confirmText: 'Verify payment' })) { try { await api.post('payments/verify', { payment_id: p.payment_id, decision: 'verify' }); toast('Payment verified. Receipt issued.'); ctx.refresh(); } catch (e) { toast(e.message, 'error'); } } };
  return (
    <div className="detail">
      <DetailHeader media={<span className="dh-ic"><Icon name="wallet" size={26} /></span>} title={`${peso(p.amount)} - ${p.method}`} subtitle={`Payment #${p.payment_id} - ${p.building_name} - Unit ${p.unit_number}`} badges={<Badge status={p.status} />}
        actions={<>{p.can_verify && <Btn tone="primary" icon="check" onClick={verify}>Verify payment</Btn>}{p.can_verify && <Btn tone="danger" onClick={() => setReject(true)}>Reject</Btn>}{p.receipt_id && <Link className="btn" to={'/app/receipts/' + p.receipt_id}><Icon name="receipt" size={16} />View receipt</Link>}</>} />
      {p.status === 'Rejected' && <div className="alert error"><Icon name="alert" size={16} /><div><strong>Payment rejected</strong><p>{p.rejection_reason}</p></div></div>}
      {p.status === 'Pending Verification' && T && <div className="alert info"><Icon name="clock" size={16} />Waiting for the landlord to verify your payment.</div>}
      <Section title="Payment"><Info items={[['Amount', peso(p.amount)], ['Method', p.method], ['Reference number', p.reference_number], ['Date paid', fdate(p.paid_on)], ['Submitted', fdatetime(p.created_at)], ['Reviewed', p.verified_at ? `${fdatetime(p.verified_at)}${p.verified_by ? ' by ' + p.verified_by : ''}` : null]]} /></Section>
      <Section title="Related bill"><Info items={[['Bill', <Link to={'/app/bills/' + p.bill_id}>{p.bill_type}</Link>], ['Period', `${fdate(p.period_start)} - ${fdate(p.period_end)}`], ['Due date', fdate(p.due_date)], ['Bill total', peso(p.amount_due)], ['Paid so far', peso(p.amount_paid)], ['Remaining balance', peso(p.bill_balance)], ['Bill status', <Badge status={p.bill_status} />], ['Tenant', p.tenant_name]]} /></Section>
      {p.has_proof && <Section title="Proof of payment"><a className="btn" href={fileUrl('proof', p.payment_id)} target="_blank" rel="noreferrer"><Icon name="eye" size={16} />Open proof ({p.proof_original_name})</a>
        {!imgBad && !String(p.proof_original_name).toLowerCase().endsWith('.pdf') && <img className="proof" src={fileUrl('proof', p.payment_id)} alt="Proof of payment" onError={() => setImgBad(true)} />}</Section>}
      {reject && <ReasonModal title="Reject payment" confirmText="Reject payment" hint="The tenant sees this reason. The payment record is kept." onClose={() => setReject(false)} onSubmit={async (r) => { await api.post('payments/verify', { payment_id: p.payment_id, decision: 'reject', reason: r }); toast('Payment rejected.'); ctx.refresh(); }} />}
    </div>
  );
}

/* ================= receipts ================= */
export function Receipts({ user }) {
  return (
    <MasterDetail page="receipts" title="Receipts" subtitle="Issued automatically when a payment is verified." listRoute="receipts" detailRoute="receipts/detail" idKey="receipt_id" searchPlaceholder="Search by receipt number, tenant or unit"
      emptyTitle="No receipts yet" emptyText="Receipts appear after payments are verified."
      renderItem={(r) => <Row top={r.receipt_number} sub={`${user.role === 'Tenant' ? r.building_name : r.tenant_name} - ${fdate(r.issued_at)}`} right={<strong>{peso(r.amount)}</strong>} />}
      renderDetail={(d) => { const r = d.receipt; return (
        <div className="detail"><div className="row between no-print"><h2>Receipt {r.receipt_number}</h2><Btn icon="print" onClick={() => window.print()}>Print</Btn></div>
          <div className="receipt"><header><div><h3>Official payment receipt</h3><p className="muted">{r.building_name}, {formatAddress(r.address_line, r.location, r.city, r.province)}</p></div><div className="right"><strong>{r.receipt_number}</strong><p className="muted">{fdatetime(r.issued_at)}</p></div></header>
            <Info items={[['Received from', r.tenant_name], ['Landlord', r.landlord_name], ['Unit', `${r.building_name} - ${r.unit_number}`], ['For', `${r.bill_type} (${fdate(r.period_start)} - ${fdate(r.period_end)})`], ['Payment method', r.method], ['Reference', r.reference_number], ['Date paid', fdate(r.paid_on)], ['Verified by', r.verified_by]]} />
            <div className="receipt-total"><span>Amount received</span><strong>{peso(r.amount)}</strong></div>
            <div className="receipt-sub"><span>Bill total {peso(r.amount_due)}</span><span>Balance after payment {peso(r.balance_after)}</span></div></div></div>); }} />
  );
}

/* ================= tenants (admin and landlord) ================= */
export function Tenants({ user }) {
  return (
    <MasterDetail page="tenants" title="Tenants" subtitle={user.role === 'Admin' ? 'All registered tenants.' : 'Tenants who applied to or rent from your properties.'} listRoute="tenants" detailRoute="tenants/detail" idKey="tenant_id"
      searchPlaceholder="Search by name or email" emptyTitle="No tenants found" emptyText={user.role === 'Landlord' ? 'Tenants appear after they apply for one of your units.' : undefined}
      renderItem={(t) => <><Avatar name={fullName(t)} photo={t.profile_photo} size={38} /><Row top={fullName(t)} sub={t.current_unit || `${t.bookings} booking${t.bookings === 1 ? '' : 's'}`} right={<Badge status={t.account_status} />} /></>}
      renderDetail={(d, ctx) => <TenantDetail t={d.tenant} user={user} ctx={ctx} />} />
  );
}
function TenantDetail({ t, user, ctx }) {
  const { toast, confirm } = useUi();
  const [tab, setTab] = useState('profile');
  const setStatus = async (status) => {
    const deactivate = status === 'Deactivated';
    if (!(await confirm({
      title: `${deactivate ? 'Deactivate' : 'Reactivate'} tenant account`,
      message: deactivate
        ? `Deactivate ${fullName(t)}'s account? They will not be able to log in. Their rental agreements and financial records will be preserved.`
        : `Reactivate ${fullName(t)}'s account and allow them to log in again?`,
      tone: deactivate ? 'danger' : 'primary',
      confirmText: deactivate ? 'Deactivate' : 'Reactivate',
    }))) return;
    try {
      await api.post('tenants/status', { tenant_id: t.tenant_id, status });
      toast('Tenant account updated.');
      ctx.refresh();
    } catch (e) { toast(e.message, 'error'); }
  };
  const actions = user.role === 'Landlord' && (t.account_status === 'Active'
    ? <Btn tone="danger" onClick={() => setStatus('Deactivated')}>Deactivate</Btn>
    : t.account_status === 'Deactivated'
      ? <Btn tone="primary" onClick={() => setStatus('Active')}>Reactivate</Btn>
      : null);
  const personalItems = [
    ['Full name', [t.first_name, t.middle_name, t.last_name].filter(Boolean).join(' ')],
    ...(user.role === 'Admin' ? [
      ['Date of Birth', t.date_of_birth ? fdate(t.date_of_birth) : null],
      ['Gender', t.gender],
    ] : []),
    ['Address', formatAddress(t.address, t.location)],
    ...(user.role === 'Admin' ? [['Postal Code', t.postal_code]] : []),
    ['Occupation', t.occupation],
    ['Member since', fdate(t.created_at)],
  ];
  return (
    <div className="detail">
      <DetailHeader media={<Avatar name={fullName(t)} photo={t.profile_photo} size={56} />} title={fullName(t)} subtitle={t.email} badges={<Badge status={t.account_status} />} actions={actions} />
      <Tabs tabs={[{ key: 'profile', label: 'Profile' }, { key: 'rentals', label: 'Rentals', count: t.agreements.length }, { key: 'bookings', label: 'Bookings', count: t.bookings.length }, { key: 'payments', label: 'Payments' }]} value={tab} onChange={setTab} />
      {tab === 'profile' && <><Section title="Personal information"><Info items={personalItems} /></Section>
        <Section title="Contact"><Info items={[['Email', t.email], ['Contact number', formatPhone(t.contact_number)], ['Emergency contact', t.emergency_contact_name], ['Emergency number', formatPhone(t.emergency_contact_number)]]} /></Section></>}
      {tab === 'rentals' && <Section title="Rental agreements"><Tbl cols={['Agreement', 'Unit', 'Period', 'Rent', 'Status']} empty="No rentals yet" rows={t.agreements.map((a) => [<Link to={'/app/agreements/' + a.agreement_id}>#{a.agreement_id}</Link>, `${a.building_name} - ${a.unit_number}`, `${fdate(a.start_date)} - ${fdate(a.end_date)}`, peso(a.monthly_rent), <Badge status={a.status} />])} /></Section>}
      {tab === 'bookings' && <Section title="Booking history"><Tbl cols={['Booking', 'Unit', 'Move-in', 'Status']} empty="No bookings" rows={t.bookings.map((b) => [<Link to={'/app/bookings/' + b.booking_id}>#{b.booking_id}</Link>, `${b.building_name} - ${b.unit_number}`, fdate(b.move_in_date), <Badge status={b.status} />])} /></Section>}
      {tab === 'payments' && <Section title="Payments"><p>Outstanding balance: <strong>{peso(t.outstanding)}</strong></p><Tbl cols={['Payment', 'Type', 'Amount', 'Date', 'Status']} empty="No payments" rows={t.payments.map((p) => [<Link to={'/app/payments/' + p.payment_id}>#{p.payment_id}</Link>, p.bill_type, peso(p.amount), fdate(p.paid_on), <Badge status={p.status} />])} /></Section>}
    </div>
  );
}
