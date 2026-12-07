import { useState } from 'react';
import { api, fileUrl } from './api';
import MasterDetail, { DetailHeader } from './MasterDetail';
import { Link } from './router';
import { Tbl } from './pages';
import { Avatar, Badge, Btn, Empty, History, Icon, Info, Photo, ReasonModal, Section, Tabs, useUi } from './ui';
import { fdate, fdatetime, formatAddress, formatPhone, fullName, peso } from './utils';

const Row = ({ top, sub, right }) => <span className="md-row"><span className="md-t"><strong>{top}</strong><small>{sub}</small></span><span className="md-r">{right}</span></span>;
const DocList = ({ docs }) => (docs?.length ? <ul className="plain-list">{docs.map((d) => <li key={d.document_id}><a className="btn sm" href={fileUrl('doc', d.document_id)} target="_blank" rel="noreferrer"><Icon name="eye" size={14} />View {d.original_name}</a><span className="muted small">{d.doc_type} - {fdatetime(d.uploaded_at)}</span></li>)}</ul> : <Empty icon="file" title="No documents uploaded" />);

/* ================= user management / landlords ================= */
export function UsersWorkspace({ role, page, title, subtitle }) {
  return (
    <MasterDetail page={page} title={title} subtitle={subtitle} listRoute="users" detailRoute="users/detail" idKey="user_id" fixedParams={role ? { role } : {}} searchPlaceholder="Search by name, email or username"
      filters={[...(role ? [] : [{ key: 'role', label: 'Role', options: ['Admin', 'Landlord', 'Tenant'] }]), { key: 'status', label: 'Status', options: ['Active', 'Pending', 'Rejected', 'Suspended', 'Deactivated'] }]}
      emptyTitle="No accounts found"
      renderItem={(u) => <><Avatar name={fullName(u)} photo={u.profile_photo} size={38} /><Row top={fullName(u)} sub={role ? u.email : `${u.role} - ${u.email}`} right={<Badge status={u.account_status} />} /></>}
      renderDetail={(d, ctx) => <UserDetail u={d.user} ctx={ctx} />} />
  );
}
function UserDetail({ u, ctx }) {
  const { toast, confirm } = useUi(); const [tab, setTab] = useState('profile'); const L = u.role === 'Landlord'; const T = u.role === 'Tenant';
  const dateOfBirth = L ? u.landlord_date_of_birth : T ? u.tenant_date_of_birth : null;
  const gender = L ? u.landlord_gender : T ? u.tenant_gender : null;
  const postalCode = L ? u.landlord_postal_code : T ? u.tenant_postal_code : null;
  const occupation = L ? u.landlord_occupation : T ? u.tenant_occupation : null;
  const emergencyContactName = T ? u.tenant_emergency_contact_name : null;
  const emergencyContactNumber = L ? u.landlord_emergency_contact_number : T ? u.tenant_emergency_contact_number : null;
  const personalItems = [
    ['Full name', [u.first_name, u.middle_name, u.last_name].filter(Boolean).join(' ')],
    ...(L || T ? [['Date of Birth', dateOfBirth ? fdate(dateOfBirth) : null], ['Gender', gender]] : []),
    ['Address', formatAddress(u.landlord_address || u.tenant_address, u.landlord_location || u.tenant_location)],
    ...(L || T ? [['Postal Code', postalCode]] : []),
    ['Occupation', occupation],
    ['About', u.bio],
  ];
  const contactItems = [['Email', u.email], ['Contact number', formatPhone(u.contact_number)], ['Emergency contact', emergencyContactName], ['Emergency number', formatPhone(emergencyContactNumber)]];
  const setStatus = async (status) => {
    const verb = { Suspended: 'suspend', Deactivated: 'deactivate', Active: 'activate' }[status];
    if (!(await confirm({ title: `${verb[0].toUpperCase() + verb.slice(1)} account`, message: `Do you want to ${verb} ${fullName(u)}'s account?${status !== 'Active' ? ' They will no longer be able to log in' + (L ? ' and their listings will be hidden from the public site.' : '.') : ''}`, tone: status === 'Active' ? 'primary' : 'danger', confirmText: verb[0].toUpperCase() + verb.slice(1) }))) return;
    try { await api.post('users/status', { user_id: u.user_id, status }); toast('Account updated.'); ctx.refresh(); } catch (e) { toast(e.message, 'error'); }
  };
  const tabs = [{ key: 'profile', label: 'Profile' }, ...(L ? [{ key: 'verification', label: 'Verification' }, { key: 'properties', label: 'Properties', count: u.buildings?.length }] : []), ...(T ? [{ key: 'rentals', label: 'Rentals', count: u.agreements?.length }, { key: 'bookings', label: 'Bookings', count: u.bookings?.length }, { key: 'payments', label: 'Payments' }] : [])];
  const actions = u.role === 'Admin' ? null : <>
    {u.account_status === 'Active' && <Btn tone="danger" onClick={() => setStatus('Suspended')}>Suspend</Btn>}
    {u.account_status === 'Active' && <Btn onClick={() => setStatus('Deactivated')}>Deactivate</Btn>}
    {['Suspended', 'Deactivated'].includes(u.account_status) && <Btn tone="primary" onClick={() => setStatus('Active')}>Reactivate</Btn>}
    {L && ['Pending', 'Rejected'].includes(u.account_status) && u.application && <Link className="btn primary" to={'/app/landlord-approvals/' + u.application.application_id}>Open approval</Link>}</>;
  return (
    <div className="detail">
      <DetailHeader media={<Avatar name={fullName(u)} photo={u.profile_photo} size={56} />} title={fullName(u)} subtitle={`@${u.username} - ${u.email}`} badges={<><span className="chip">{u.role}</span><Badge status={u.account_status} />{L && <Badge status={u.verification_status} />}</>} actions={actions} />
      <Tabs tabs={tabs} value={tab} onChange={setTab} />
      {tab === 'profile' && <><Section title="Personal information"><Info items={personalItems} /></Section>
        <Section title="Contact"><Info items={contactItems} /></Section>
        <Section title="Account"><Info items={[['Username', u.username], ['Role', u.role], ['Status', <Badge status={u.account_status} />], ['Registered', fdatetime(u.created_at)], ['Last login', fdatetime(u.last_login_at)]]} /></Section></>}
      {L && tab === 'verification' && <ApplicationPanel u={u} />}
      {L && tab === 'properties' && <Section title="Buildings">{u.buildings?.length ? <div className="mini-grid">{u.buildings.map((b) => <Link key={b.building_id} to={'/app/buildings/' + b.building_id} className="mini"><Photo file={b.photo} icon="building" /><strong>{b.name}</strong><span className="muted small">{b.city} - {b.occupied_count}/{b.unit_count} occupied</span><Badge status={b.status} /></Link>)}</div> : <Empty icon="building" title="No buildings" />}</Section>}
      {T && tab === 'rentals' && <Section title="Rental agreements"><Tbl cols={['Agreement', 'Unit', 'Period', 'Rent', 'Status']} empty="No rentals" rows={u.agreements.map((a) => [<Link to={'/app/agreements/' + a.agreement_id}>#{a.agreement_id}</Link>, `${a.building_name} - ${a.unit_number}`, `${fdate(a.start_date)} - ${fdate(a.end_date)}`, peso(a.monthly_rent), <Badge status={a.status} />])} /></Section>}
      {T && tab === 'bookings' && <Section title="Booking history"><Tbl cols={['Booking', 'Unit', 'Move-in', 'Status']} empty="No bookings" rows={u.bookings.map((b) => [<Link to={'/app/bookings/' + b.booking_id}>#{b.booking_id}</Link>, `${b.building_name} - ${b.unit_number}`, fdate(b.move_in_date), <Badge status={b.status} />])} /></Section>}
      {T && tab === 'payments' && <Section title="Payments"><p>Outstanding balance: <strong>{peso(u.outstanding)}</strong></p><Tbl cols={['Payment', 'Type', 'Amount', 'Date', 'Status']} empty="No payments" rows={u.payments.map((p) => [<Link to={'/app/payments/' + p.payment_id}>#{p.payment_id}</Link>, p.bill_type, peso(p.amount), fdate(p.paid_on), <Badge status={p.status} />])} /></Section>}
    </div>
  );
}
function ApplicationPanel({ u }) {
  const a = u.application; if (!a) return <Empty icon="shield" title="No application record" />;
  return <>
    <Section title="Approval status"><Info items={[['Application', <Badge status={a.status} />], ['Verification', <Badge status={u.verification_status} />], ['ID type', a.id_type], ['ID number', a.id_number], ['Submitted', fdatetime(a.submitted_at)], ['Reviewed by', a.reviewer], ['Reviewed on', fdatetime(a.reviewed_at)], ['Admin note', a.decision_reason]]} /></Section>
    <Section title="Submitted documents"><DocList docs={u.documents} /></Section>
    <Section title="Approval history"><History items={u.history || []} /></Section></>;
}

/* ================= landlord approvals ================= */
export function Approvals() {
  return (
    <MasterDetail page="landlord-approvals" title="Landlord approvals" subtitle="Review identity documents before landlords can publish properties." listRoute="landlord-applications" detailRoute="landlord-applications/detail" idKey="application_id"
      searchPlaceholder="Search applicants" filters={[{ key: 'status', label: 'Status', options: ['Pending', 'Under Review', 'Information Required', 'Approved', 'Rejected'] }]} emptyTitle="No applications"
      renderItem={(a) => <><Avatar name={fullName(a)} photo={a.profile_photo} size={38} /><Row top={fullName(a)} sub={`${a.email} - ${fdate(a.submitted_at)}`} right={<Badge status={a.status} />} /></>}
      renderDetail={(d, ctx) => <ApprovalDetail u={d.user} ctx={ctx} />} />
  );
}
function ApprovalDetail({ u, ctx }) {
  const { toast, confirm } = useUi(); const a = u.application; const [tab, setTab] = useState('applicant'); const [modal, setModal] = useState(null);
  const decide = async (action, reason) => { await api.post('landlord-applications/decide', { application_id: a.application_id, action, reason }); ctx.refresh(); };
  const can = { Pending: ['start_review', 'approve', 'request_info', 'reject'], 'Under Review': ['approve', 'request_info', 'reject'], 'Information Required': ['reject'] }[a.status] || [];
  const go = async (action, msg) => { try { await decide(action); toast(msg); } catch (e) { toast(e.message, 'error'); } };
  return (
    <div className="detail">
      <DetailHeader media={<Avatar name={fullName(u)} photo={u.profile_photo} size={56} />} title={fullName(u)} subtitle={`${u.email} - ${formatPhone(u.contact_number)}`} badges={<><Badge status={a.status} /><Badge status={u.verification_status} /></>}
        actions={<>
          {can.includes('start_review') && <Btn icon="eye" onClick={() => go('start_review', 'Application marked as under review.')}>Start review</Btn>}
          {can.includes('approve') && <Btn tone="primary" icon="check" onClick={async () => { if (await confirm({ title: 'Approve landlord', message: `Approve ${fullName(u)}? They become verified and active and can publish properties. This is recorded with your admin ID.`, confirmText: 'Approve' })) go('approve', 'Landlord approved.'); }}>Approve</Btn>}
          {can.includes('request_info') && <Btn onClick={() => setModal('info')}>Request information</Btn>}
          {can.includes('reject') && <Btn tone="danger" onClick={() => setModal('reject')}>Reject</Btn>}</>} />
      {a.status === 'Information Required' && <div className="alert warn"><Icon name="clock" size={16} />Waiting for the landlord to update their information. The application returns to Pending when they resubmit.</div>}
      <Tabs tabs={[{ key: 'applicant', label: 'Applicant' }, { key: 'documents', label: 'Documents', count: u.documents?.length }, { key: 'history', label: 'History', count: u.history?.length }, { key: 'properties', label: 'Properties', count: u.buildings?.length }]} value={tab} onChange={setTab} />
      {tab === 'applicant' && <><Section title="Personal information"><Info items={ [['Full name', [u.first_name, u.middle_name, u.last_name].filter(Boolean).join(' ')], ['Date of Birth', u.landlord_date_of_birth ? fdate(u.landlord_date_of_birth) : null], ['Gender', u.landlord_gender], ['Occupation', u.landlord_occupation], ['Address', formatAddress(u.landlord_address, u.landlord_location)], ['Postal Code', u.landlord_postal_code], ['Email', u.email], ['Contact number', formatPhone(u.contact_number)], ['Emergency Contact Number', formatPhone(u.landlord_emergency_contact_number)]]} /></Section>
        <Section title="Application"><Info items={[['ID type', a.id_type], ['ID number', a.id_number], ['Submitted', fdatetime(a.submitted_at)], ['Last decision by', a.reviewer], ['Decided on', fdatetime(a.reviewed_at)], ['Reason / note', a.decision_reason]]} /></Section></>}
      {tab === 'documents' && <Section title="Submitted documents"><DocList docs={u.documents} /></Section>}
      {tab === 'history' && <Section title="Approval history"><History items={u.history || []} /></Section>}
      {tab === 'properties' && <Section title="Buildings"><Tbl cols={['Building', 'City', 'Units', 'Status']} empty="No buildings yet" rows={(u.buildings || []).map((b) => [b.name, b.city, b.unit_count, <Badge status={b.status} />])} /></Section>}
      {modal === 'info' && <ReasonModal title="Request more information" tone="primary" confirmText="Send request" label="What is needed?" onClose={() => setModal(null)} onSubmit={async (r) => { await decide('request_info', r); toast('Request sent to the landlord.'); }} />}
      {modal === 'reject' && <ReasonModal title="Reject application" confirmText="Reject application" hint="The landlord sees this reason and can update and resubmit." onClose={() => setModal(null)} onSubmit={async (r) => { await decide('reject', r); toast('Application rejected.'); }} />}
    </div>
  );
}
