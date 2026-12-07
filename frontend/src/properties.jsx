import { useEffect, useMemo, useState } from 'react';
import { api } from './api';
import MasterDetail, { DetailHeader } from './MasterDetail';
import { Link } from './router';
import { Tbl } from './pages';
import { Gallery } from './public';
import LocationFields from './LocationFields';
import { Badge, Btn, Empty, Field, Icon, Info, Modal, Photo, Section, Tabs, useForm, useLoad, useUi } from './ui';
import { formatAddress, peso } from './utils';

const Row = ({ top, sub, right }) => <span className="md-row"><span className="md-t"><strong>{top}</strong><small>{sub}</small></span><span className="md-r">{right}</span></span>;

/* photo manager used by both forms: keep/remove/primary existing photos, add new files (preview only; the server stores the real file) */
function PhotoEditor({ photos = [], state, setState }) {
  const previews = useMemo(() => state.files.map((f) => URL.createObjectURL(f)), [state.files]);
  useEffect(() => () => previews.forEach((u) => URL.revokeObjectURL(u)), [previews]);
  const kept = photos.filter((p) => !state.remove.includes(p.photo_id));
  return (
    <div className="pe">
      <div className="pe-grid">
        {kept.map((p, i) => (
          <div key={p.photo_id} className={'pe-item' + ((state.primary ? state.primary === p.photo_id : i === 0) ? ' primary' : '')}>
            <Photo file={p.file_name} />
            <div className="pe-act"><button type="button" onClick={() => setState({ ...state, primary: p.photo_id })}>{(state.primary ? state.primary === p.photo_id : i === 0) ? 'Main photo' : 'Make main'}</button>
              <button type="button" className="del" onClick={() => setState({ ...state, remove: [...state.remove, p.photo_id] })} aria-label="Remove photo"><Icon name="trash" size={14} /></button></div>
          </div>))}
        {previews.map((u, i) => (
          <div key={u} className="pe-item new"><img className="photo" src={u} alt="" /><div className="pe-act"><span>New</span><button type="button" className="del" onClick={() => setState({ ...state, files: state.files.filter((_, k) => k !== i) })} aria-label="Remove new photo"><Icon name="trash" size={14} /></button></div></div>))}
        <label className="pe-add"><Icon name="plus" size={20} /><span>Add photos</span><input type="file" hidden multiple accept="image/jpeg,image/png,image/webp" onChange={(e) => { setState({ ...state, files: [...state.files, ...Array.from(e.target.files || [])] }); e.target.value = ''; }} /></label>
      </div>
      <p className="muted small">JPG, PNG or WebP, up to 5 MB each, 10 photos maximum. Removed photos are deleted when you save.</p>
      {state.remove.length > 0 && <button type="button" className="linkbtn" onClick={() => setState({ ...state, remove: [] })}>Undo removals</button>}
    </div>
  );
}
const AmenityPick = ({ list, value, onChange }) => (
  <div className="chips pick">{list.map((a) => { const on = value.includes(a.amenity_id); return <button type="button" key={a.amenity_id} className={'chip' + (on ? ' on' : '')} aria-pressed={on} onClick={() => onChange(on ? value.filter((x) => x !== a.amenity_id) : [...value, a.amenity_id])}>{on && <Icon name="check" size={12} />}{a.name}</button>; })}</div>
);

/* ================= buildings ================= */
export function Buildings({ user }) {
  const [form, setForm] = useState(null); const [bump, setBump] = useState(0); const L = user.role === 'Landlord';
  return (
    <>
      <MasterDetail page="buildings" title={L ? 'My buildings' : 'Buildings'} subtitle={L ? 'Add and manage your buildings and their photos.' : 'All buildings across landlords.'} listRoute="buildings" detailRoute="buildings/detail" idKey="building_id" reloadKey={bump}
        searchPlaceholder="Search by name or city" filters={[{ key: 'status', label: 'Status', options: ['Active', 'Inactive'] }]} emptyTitle="No buildings yet" emptyText={L ? 'Add your first building to start listing units.' : undefined}
        headerActions={() => L && <Btn tone="primary" icon="plus" onClick={() => setForm({})}>Add building</Btn>}
        renderItem={(b) => <><Photo file={b.photo} className="thumb" icon="building" /><Row top={b.name} sub={`${b.city}${L ? '' : ' - ' + b.landlord_name} - ${b.occupied_count}/${b.unit_count} occupied`} right={<Badge status={b.status} />} /></>}
        renderDetail={(d, ctx) => <BuildingDetail b={d.building} user={user} ctx={ctx} onEdit={() => setForm(d.building)} />} />
      {form && <BuildingForm b={form} onClose={() => setForm(null)} onSaved={() => { setForm(null); setBump((x) => x + 1); }} />}
    </>
  );
}
function BuildingDetail({ b, ctx, onEdit }) {
  const { toast, confirm } = useUi(); const [tab, setTab] = useState('overview'); const meta = useLoad(() => api.get('public/meta'), []);
  const names = (meta.data?.amenities || []).filter((a) => b.amenity_ids.includes(a.amenity_id));
  const toggle = async () => { const to = b.status === 'Active' ? 'Inactive' : 'Active'; if (await confirm({ title: `${to === 'Inactive' ? 'Deactivate' : 'Activate'} building`, message: to === 'Inactive' ? 'The building and its units will be hidden from the public listings.' : 'The building will appear on the public listings again.', confirmText: to === 'Inactive' ? 'Deactivate' : 'Activate' })) { try { await api.post('buildings/status', { building_id: b.building_id, status: to }); toast('Building updated.'); ctx.refresh(); } catch (e) { toast(e.message, 'error'); } } };
  const del = async () => { if (await confirm({ title: 'Delete building', message: 'Delete this building, its units and photos permanently? This is only possible when there is no booking history.', tone: 'danger', confirmText: 'Delete' })) { try { await api.post('buildings/delete', { building_id: b.building_id }); toast('Building deleted.'); ctx.close(); ctx.reloadList(); } catch (e) { toast(e.message, 'error'); } } };
  return (
    <div className="detail">
      <DetailHeader media={<Photo file={b.photos[0]?.file_name} className="dh-img" icon="building" />} title={b.name} subtitle={formatAddress(b.address_line, b.location, b.city, b.province)} badges={<Badge status={b.status} />}
        actions={<><Btn icon="edit" onClick={onEdit}>Edit</Btn><Btn onClick={toggle}>{b.status === 'Active' ? 'Deactivate' : 'Activate'}</Btn><Btn tone="danger" icon="trash" onClick={del}>Delete</Btn></>} />
      <Tabs tabs={[{ key: 'overview', label: 'Overview' }, { key: 'photos', label: 'Photos', count: b.photos.length }, { key: 'units', label: 'Units', count: b.units.length }]} value={tab} onChange={setTab} />
      {tab === 'overview' && <><Section title="Building information"><Info items={[['Name', b.name], ['Status', <Badge status={b.status} />], ['Address', formatAddress(b.address_line, b.location, b.city, b.province)], ['Floors', b.floors], ['Landlord', b.landlord_name]]} />{b.description && <p>{b.description}</p>}</Section>
        <Section title="Amenities">{names.length ? <div className="chips">{names.map((a) => <span className="chip" key={a.amenity_id}>{a.name}</span>)}</div> : <p className="muted">No amenities selected.</p>}</Section></>}
      {tab === 'photos' && <Section title="Photos">{b.photos.length ? <Gallery photos={b.photos} name={b.name} /> : <Empty icon="image" title="No photos yet">Use Edit to upload building photos.</Empty>}</Section>}
      {tab === 'units' && <Section title="Units in this building"><Tbl cols={['Unit', 'Type', 'Rent', 'Status']} empty="No units yet" rows={b.units.map((u) => [<Link to={'/app/units/' + u.unit_id}>Unit {u.unit_number}</Link>, u.type_name, peso(u.monthly_rent), <Badge status={u.availability_status} />])} /></Section>}
    </div>
  );
}
function BuildingForm({ b, onClose, onSaved }) {
  const { toast } = useUi(); const meta = useLoad(() => api.get('public/meta'), []);
  const f = useForm({ name: b.name || '', description: b.description || '', address_line: b.address_line || '', city: b.city || '', province: b.province || '', region_code: b.region_code || '', province_code: b.province_code || '', city_code: b.city_code || '', barangay_code: b.barangay_code || '', floors: b.floors || 1, status: b.status || 'Active' });
  const [amen, setAmen] = useState(b.amenity_ids || []); const [ph, setPh] = useState({ remove: [], primary: null, files: [] }); const [busy, setBusy] = useState(false); const [err, setErr] = useState('');
  const save = async () => {
    setBusy(true); setErr('');
    try { await api.post('buildings/save', { ...f.v, building_id: b.building_id, amenity_ids: amen, remove_photo_ids: ph.remove, primary_photo_id: ph.primary, photos: ph.files }); toast(b.building_id ? 'Building saved.' : 'Building added.'); onSaved(); }
    catch (e) { f.setErrors(e.errors || {}); setErr(e.message); setBusy(false); }
  };
  const E = f.errors;
  return <Modal title={b.building_id ? 'Edit building' : 'Add building'} size="lg" onClose={onClose} footer={<><Btn onClick={onClose}>Cancel</Btn><Btn tone="primary" busy={busy} onClick={save}>Save building</Btn></>}>
    {err && <div className="alert error"><Icon name="alert" size={16} />{err}</div>}
    <fieldset className="fs-box"><legend>Basic information</legend>
      <div className="grid2"><Field label="Building name" required error={E.name}><input {...f.bind('name')} /></Field><Field label="Number of floors" required error={E.floors}><input type="number" min="1" {...f.bind('floors')} /></Field></div>
      <Field label="Description" optional error={E.description}><textarea rows={3} {...f.bind('description')} /></Field>
      <Field label="Status" required error={E.status} hint="Inactive buildings are hidden from the public site."><select {...f.bind('status')}><option>Active</option><option>Inactive</option></select></Field></fieldset>
    <fieldset className="fs-box"><legend>Location</legend><Field label="Street address" required error={E.address_line}><input {...f.bind('address_line')} /></Field>
      <LocationFields value={f.v} onChange={(changes) => Object.entries(changes).forEach(([key, value]) => { if (['region_code', 'province_code', 'city_code', 'barangay_code'].includes(key)) f.set(key, value); })} errors={E} required legacyCity={b.city} legacyProvince={b.province} /></fieldset>
    <fieldset className="fs-box"><legend>Amenities</legend><AmenityPick list={(meta.data?.amenities || []).filter((a) => a.applies_to === 'Building')} value={amen} onChange={setAmen} /></fieldset>
    <fieldset className="fs-box"><legend>Photos</legend>{E.photos && <p className="field-err">{E.photos}</p>}<PhotoEditor photos={b.photos || []} state={ph} setState={setPh} /></fieldset></Modal>;
}

/* ================= units ================= */
export function Units({ user }) {
  const [form, setForm] = useState(null); const [bump, setBump] = useState(0); const L = user.role === 'Landlord';
  const bl = useLoad(() => api.get('buildings'), []); const opts = (bl.data?.items || []).map((b) => ({ value: b.building_id, label: b.name }));
  return (
    <>
      <MasterDetail page="units" title={L ? 'My units' : 'Units'} subtitle={L ? 'Manage prices, rental durations, availability and photos.' : 'All units across buildings.'} listRoute="units" detailRoute="units/detail" idKey="unit_id" reloadKey={bump}
        searchPlaceholder="Search by unit or building" filters={[{ key: 'building_id', label: 'Building', options: opts }, { key: 'status', label: 'Status', options: ['Available', 'Occupied', 'Unavailable'] }]}
        emptyTitle="No units yet" emptyText={L ? 'Add a building first, then add its units.' : undefined} pageSize={6} naturalScroll
        headerActions={() => L && <Btn tone="primary" icon="plus" disabled={!opts.length} onClick={() => setForm({})}>Add unit</Btn>}
        renderItem={(u) => <><Photo file={u.photo} className="thumb" icon="door" /><Row top={`Unit ${u.unit_number} - ${u.type_name}`} sub={`${u.building_name} - ${peso(u.monthly_rent)}`} right={<><Badge status={u.availability_status} />{u.open_bookings > 0 && <small className="muted">{u.open_bookings} open</small>}</>} /></>}
        renderDetail={(d, ctx) => <UnitDetail u={d.unit} ctx={ctx} onEdit={() => setForm(d.unit)} />} />
      {form && <UnitForm u={form} buildings={bl.data?.items || []} onClose={() => setForm(null)} onSaved={() => { setForm(null); setBump((x) => x + 1); }} />}
    </>
  );
}
function UnitDetail({ u, ctx, onEdit }) {
  const { toast, confirm } = useUi(); const [tab, setTab] = useState('overview');
  const setStatus = async (status) => { try { await api.post('units/status', { unit_id: u.unit_id, status }); toast('Availability updated.'); ctx.refresh(); } catch (e) { toast(e.message, 'error'); } };
  const del = async () => { if (await confirm({ title: 'Delete unit', message: 'Delete this unit and its photos permanently? Only possible when it has no booking history.', tone: 'danger', confirmText: 'Delete' })) { try { await api.post('units/delete', { unit_id: u.unit_id }); toast('Unit deleted.'); ctx.close(); ctx.reloadList(); } catch (e) { toast(e.message, 'error'); } } };
  return (
    <div className="detail">
      <DetailHeader media={<Photo file={u.photos[0]?.file_name} className="dh-img" icon="door" />} title={`Unit ${u.unit_number}`} subtitle={`${u.building_name} - ${u.type_name}`} badges={<Badge status={u.availability_status} />}
        actions={<><Btn icon="edit" onClick={onEdit}>Edit</Btn>{u.availability_status === 'Available' && <Btn onClick={() => setStatus('Unavailable')}>Mark unavailable</Btn>}{u.availability_status === 'Unavailable' && <Btn tone="primary" onClick={() => setStatus('Available')}>Mark available</Btn>}<Btn tone="danger" icon="trash" onClick={del}>Delete</Btn></>} />
      <Tabs tabs={[{ key: 'overview', label: 'Overview' }, { key: 'photos', label: 'Photos', count: u.photos.length }, { key: 'rental', label: 'Rental and bookings' }]} value={tab} onChange={setTab} />
      {tab === 'overview' && <><Section title="Unit details"><Info items={[['Monthly rent (advertised)', <strong>{peso(u.monthly_rent)}</strong>], ['Type', u.type_name], ['Floor', u.floor_number], ['Bedrooms / bathrooms', `${u.bedrooms} / ${u.bathrooms}`], ['Capacity', u.capacity + ' occupants'], ['Floor area', u.area_sqm ? Number(u.area_sqm) + ' sqm' : null]]} />{u.description && <p>{u.description}</p>}
        <p className="muted small">Changing the price affects new bookings only. Existing agreements keep their agreed rent.</p></Section>
        <Section title="Rental durations offered"><div className="chips">{u.durations.map((d) => <span className="chip" key={d.duration_id}>{d.label}</span>)}</div></Section>
        <Section title="Amenities">{u.amenities.length ? <div className="chips">{u.amenities.map((a) => <span className="chip" key={a.amenity_id}>{a.name}</span>)}</div> : <p className="muted">None selected.</p>}</Section></>}
      {tab === 'photos' && <Section title="Photos">{u.photos.length ? <Gallery photos={u.photos} name={'Unit ' + u.unit_number} /> : <Empty icon="image" title="No photos yet">Use Edit to upload unit photos.</Empty>}</Section>}
      {tab === 'rental' && <><Section title="Current rental">{u.current_rental ? <Info items={[['Tenant', u.current_rental.tenant_name], ['Status', <Badge status={u.current_rental.status} />], ['Rent', peso(u.current_rental.monthly_rent)], ['Agreement', <Link to={'/app/agreements/' + u.current_rental.agreement_id}>#{u.current_rental.agreement_id}</Link>]]} /> : <p className="muted">No active rental.</p>}</Section>
        <Section title="Recent bookings"><Tbl cols={['Booking', 'Applicant', 'Move-in', 'Status']} empty="No bookings" rows={u.bookings.map((b) => [<Link to={'/app/bookings/' + b.booking_id}>#{b.booking_id}</Link>, b.tenant_name, b.move_in_date, <Badge status={b.status} />])} /></Section></>}
    </div>
  );
}
function UnitForm({ u, buildings, onClose, onSaved }) {
  const { toast } = useUi(); const meta = useLoad(() => api.get('public/meta'), []);
  const f = useForm({ building_id: u.building_id || (buildings[0]?.building_id ?? ''), unit_number: u.unit_number || '', type_id: u.type_id || '', floor_number: u.floor_number ?? 1, description: u.description || '', monthly_rent: u.monthly_rent || '', bedrooms: u.bedrooms ?? 1, bathrooms: u.bathrooms ?? 1, capacity: u.capacity ?? 2, area_sqm: u.area_sqm || '', availability_status: u.availability_status || 'Available' });
  const [amen, setAmen] = useState(u.amenity_ids || []); const [durs, setDurs] = useState(u.duration_ids || [1, 2, 3, 4, 5, 6]); const [ph, setPh] = useState({ remove: [], primary: null, files: [] }); const [busy, setBusy] = useState(false); const [err, setErr] = useState('');
  const save = async () => {
    setBusy(true); setErr('');
    try { await api.post('units/save', { ...f.v, unit_id: u.unit_id, amenity_ids: amen, duration_ids: durs, remove_photo_ids: ph.remove, primary_photo_id: ph.primary, photos: ph.files }); toast(u.unit_id ? 'Unit saved.' : 'Unit added.'); onSaved(); }
    catch (e) { f.setErrors(e.errors || {}); setErr(e.message); setBusy(false); }
  };
  const E = f.errors; const occupied = u.availability_status === 'Occupied';
  return <Modal title={u.unit_id ? `Edit unit ${u.unit_number}` : 'Add unit'} size="lg" onClose={onClose} footer={<><Btn onClick={onClose}>Cancel</Btn><Btn tone="primary" busy={busy} onClick={save}>Save unit</Btn></>}>
    {err && <div className="alert error"><Icon name="alert" size={16} />{err}</div>}
    <fieldset className="fs-box"><legend>Basic information</legend>
      <div className="grid3"><Field label="Building" required error={E.building_id}><select {...f.bind('building_id')} disabled={!!u.unit_id}>{buildings.map((b) => <option key={b.building_id} value={b.building_id}>{b.name}</option>)}</select></Field>
        <Field label="Unit number" required error={E.unit_number}><input {...f.bind('unit_number')} /></Field>
        <Field label="Unit type" required error={E.type_id}><select {...f.bind('type_id')}><option value="">Select type</option>{(meta.data?.unit_types || []).map((t) => <option key={t.type_id} value={t.type_id}>{t.name}</option>)}</select></Field></div>
      <Field label="Description" optional error={E.description}><textarea rows={3} {...f.bind('description')} /></Field></fieldset>
    <fieldset className="fs-box"><legend>Rent and capacity</legend>
      <div className="grid3"><Field label="Monthly rent (PHP)" required error={E.monthly_rent} hint="Applies to new bookings only"><input type="number" min="1" step="0.01" {...f.bind('monthly_rent')} /></Field>
        <Field label="Floor" required error={E.floor_number}><input type="number" min="0" {...f.bind('floor_number')} /></Field>
        <Field label="Floor area (sqm)" optional error={E.area_sqm}><input type="number" min="0" step="0.01" {...f.bind('area_sqm')} /></Field>
        <Field label="Bedrooms" required error={E.bedrooms}><input type="number" min="0" {...f.bind('bedrooms')} /></Field>
        <Field label="Bathrooms" required error={E.bathrooms}><input type="number" min="0" {...f.bind('bathrooms')} /></Field>
        <Field label="Occupancy capacity" required error={E.capacity}><input type="number" min="1" {...f.bind('capacity')} /></Field></div>
      <Field label="Availability" required error={E.availability_status} hint={occupied ? 'Occupied units change automatically when the agreement ends.' : undefined}><select {...f.bind('availability_status')} disabled={occupied}>{occupied ? <option>Occupied</option> : <><option>Available</option><option>Unavailable</option></>}</select></Field></fieldset>
    <fieldset className="fs-box"><legend>Available rental durations</legend>{E.duration_ids && <p className="field-err">{E.duration_ids}</p>}
      <div className="chips pick">{(meta.data?.durations || []).map((d) => { const on = durs.includes(d.duration_id); return <button type="button" key={d.duration_id} className={'chip' + (on ? ' on' : '')} aria-pressed={on} onClick={() => setDurs(on ? durs.filter((x) => x !== d.duration_id) : [...durs, d.duration_id])}>{on && <Icon name="check" size={12} />}{d.label}</button>; })}</div>
      <p className="muted small">Custom Duration lets tenants request any length; you approve it when you review the booking.</p></fieldset>
    <fieldset className="fs-box"><legend>Amenities</legend><AmenityPick list={(meta.data?.amenities || []).filter((a) => a.applies_to === 'Unit')} value={amen} onChange={setAmen} /></fieldset>
    <fieldset className="fs-box"><legend>Photos</legend>{E.photos && <p className="field-err">{E.photos}</p>}<PhotoEditor photos={u.photos || []} state={ph} setState={setPh} /></fieldset></Modal>;
}
