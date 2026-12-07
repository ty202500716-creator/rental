import { useEffect, useState } from 'react';
import { api } from './api';
import { useAuth } from './auth';
import { Link, navigate, useRoute } from './router';
import { SITE } from './siteConfig';
import LocationFields from './LocationFields';
import { Badge, Btn, Empty, ErrorBox, Field, FileInput, Icon, Modal, PasswordInput, Photo, PhoneInput, Spinner, useDebounced, useForm, useLoad, useUi } from './ui';
import { ID_TYPES, addDays, fdate, formatAddress, formatPhone, phoneDigits, peso, pesoShort, todayStr, ymd } from './utils';

/* ---------- layout ---------- */
export function PublicLayout({ children, bare = false, home = false }) {
  const { user } = useAuth(); const [open, setOpen] = useState(false); const route = useRoute();
  useEffect(() => setOpen(false), [route.path]);
  const go = (to) => { setOpen(false); navigate(to); };
  const link = (to, label) => <a href={'#' + to} className={route.path === to ? 'on' : ''} onClick={() => setOpen(false)}>{label}</a>;
  return (
    <div className={'pub' + (home ? ' home-theme' : '') + (bare ? ' auth-theme' : '')}>
      <header className="pub-nav">
        <div className="wrap row">
          <Link to="/" className="brand light"><span className="logo"><Icon name="building" size={20} /></span><span><strong>{SITE.name}</strong><small>{SITE.fullName}</small></span></Link>
          <button className="icon-btn only-mobile light" onClick={() => setOpen(!open)} aria-label="Menu"><Icon name={open ? 'x' : 'menu'} /></button>
          <nav className={'pub-links' + (open ? ' open' : '')} aria-label="Primary">
            {link('/', 'Home')}{link('/properties', 'Properties')}{link('/about', 'About')}{link('/contact', 'Contact')}
            <span className="spacer" />
            {user
              ? <Btn tone="light" onClick={() => go('/app/dashboard')}>Dashboard</Btn>
              : <><a href="#/login" className="plain" onClick={() => setOpen(false)}>Login</a><Btn tone="light" onClick={() => go('/register')}>Create account</Btn></>}
          </nav>
        </div>
      </header>
      <div className="pub-body">{children}</div>
      <footer className="pub-foot">
        <div className="wrap foot-grid">
          <div><div className="brand light"><span className="logo"><Icon name="building" size={18} /></span><strong>{SITE.fullName}</strong></div><p>{SITE.tagline}.</p></div>
          <div><h4>Explore</h4><Link to="/properties">Browse properties</Link><Link to="/about">About</Link><Link to="/contact">Contact</Link></div>
          <div><h4>Account</h4><Link to="/login">Login</Link><Link to="/register">Register as tenant</Link><Link to="/register?role=Landlord">Register as landlord</Link></div>
          <div><h4>Contact</h4><span>{SITE.email}</span><span>{SITE.phone}</span><span>{SITE.address}</span></div>
        </div>
        <div className="wrap foot-b">© {new Date().getFullYear()} {SITE.fullName}. All rights reserved.</div>
      </footer>
    </div>
  );
}

/* ---------- property cards and gallery ---------- */
export function PropertyCard({ b }) {
  return (
    <article className="pcard">
      <Link to={'/property/' + b.building_id} className="pcard-img" aria-label={'View ' + b.name}><Photo file={b.photo} alt={b.name} icon="building" />
        <span className="pcard-tag"><Badge status={b.available_count > 0 ? 'Available' : 'Occupied'}>{b.available_count > 0 ? `${b.available_count} available` : 'Fully occupied'}</Badge></span></Link>
      <div className="pcard-b">
        <h3><Link to={'/property/' + b.building_id}>{b.name}</Link></h3>
        <p className="loc"><Icon name="pin" size={14} />{formatAddress(b.address_line, b.location, b.city, b.province)}</p>
        <p className="muted small">{b.types}</p>
        <div className="pcard-f"><div><span className="muted small">From</span><strong className="price">{pesoShort(b.min_rent)}</strong><span className="muted small"> / month</span></div><Link to={'/property/' + b.building_id} className="btn primary sm">View details</Link></div>
      </div>
    </article>
  );
}
export function Gallery({ photos, name }) {
  const [i, setI] = useState(0); const [big, setBig] = useState(false);
  useEffect(() => setI(0), [photos]);
  if (!photos?.length) return <Photo file={null} className="gal-main" alt={name} />;
  return (
    <div className="gal">
      <button className="gal-main-btn" onClick={() => setBig(true)} aria-label="Enlarge photo"><Photo file={photos[i]?.file_name} alt={photos[i]?.caption || name} className="gal-main" /></button>
      {photos.length > 1 && <div className="gal-thumbs">{photos.map((p, k) => <button key={p.photo_id} className={k === i ? 'on' : ''} onClick={() => setI(k)} aria-label={'Photo ' + (k + 1)}><Photo file={p.file_name} alt="" /></button>)}</div>}
      {big && <Modal title={photos[i]?.caption || name} onClose={() => setBig(false)} size="lg"><Photo file={photos[i]?.file_name} alt={name} className="gal-big" /></Modal>}
    </div>
  );
}

/* ---------- home ---------- */
export function Home({ section }) {
  const [q, setQ] = useState(''); const [type, setType] = useState('');
  const meta = useLoad(() => api.get('public/meta'), []); const feat = useLoad(() => api.get('public/listings', { sort: 'newest' }), []);
  useEffect(() => { if (section) setTimeout(() => document.getElementById(section)?.scrollIntoView({ behavior: 'smooth' }), 60); else window.scrollTo(0, 0); }, [section]);
  const search = (e) => { e.preventDefault(); navigate(`/properties?q=${encodeURIComponent(q)}${type ? '&type=' + type : ''}`); };
  return (
    <main className="home-page">
      <section className="hero"><div className="wrap hero-in">
        <div className="hero-t"><span className="eyebrow">Verified landlords - Online booking - Transparent billing</span>
          <h1>Find an apartment you can trust, and manage your rent in one place</h1>
          <p>Browse real listings from approved landlords, book a unit online, sign your agreement and pay your monthly rent with proof of payment. No more paperwork chasing.</p>
          <form className="hero-search" onSubmit={search}>
            <div className="search"><Icon name="search" size={18} /><input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Search by property name or location" aria-label="Search properties" /></div>
            <select value={type} onChange={(e) => setType(e.target.value)} aria-label="Unit type"><option value="">Any unit type</option>{(meta.data?.unit_types || []).map((t) => <option key={t.type_id} value={t.type_id}>{t.name}</option>)}</select>
            <Btn type="submit" tone="primary">Search</Btn>
          </form>
          <div className="row gap wrap"><Btn tone="light" onClick={() => navigate('/properties')}>Browse all properties</Btn><Btn tone="ghost-light" onClick={() => navigate('/register?role=Landlord')}>List your property</Btn></div>
        </div>
      </div></section>

      <section className="wrap block">
        <div className="block-h"><div><h2>Available properties</h2><p className="muted">The latest buildings from approved landlords.</p></div><Link to="/properties" className="btn">View all</Link></div>
        {feat.loading ? <Spinner /> : feat.error ? <ErrorBox error={feat.error} onRetry={feat.reload} /> : !feat.data.items.length ? <Empty icon="building" title="No properties listed yet">Check back soon.</Empty> :
          <div className="pgrid">{feat.data.items.slice(0, 6).map((b) => <PropertyCard key={b.building_id} b={b} />)}</div>}
      </section>

      <section className="band"><div className="wrap block">
        <div className="block-h"><div><h2>How it works</h2><p className="muted">From first search to your monthly receipt.</p></div></div>
        <div className="steps">
          {[['search', 'Find a unit', 'Search by location, price and unit type. Every listing shows real photos and the exact monthly rent.'],
            ['calendar', 'Book online', 'Create a free tenant account, submit the booking form with your ID, and the owner reviews it.'],
            ['file', 'Sign and move in', 'Approve the rental agreement online. Your deposit, advance rent and monthly bills are generated automatically.'],
            ['receipt', 'Pay and track', 'Submit payments with proof, see balances and download receipts once the landlord verifies.']]
            .map(([ic, t, d], i) => <div key={t} className="step"><span className="step-n">{i + 1}</span><Icon name={ic} size={22} /><h4>{t}</h4><p>{d}</p></div>)}
        </div>
      </div></section>

      <section id="about" className="wrap block two">
        <div><h2>About {SITE.fullName}</h2><p>{SITE.fullName} connects tenants with landlords through one connected system. Landlords are reviewed and approved by an administrator before they can publish a property, and every booking is reviewed by the owner of that specific unit.</p>
          <p>Rent bills are produced automatically from the signed agreement, payments are verified before balances change, and both sides keep a complete history of bookings, bills and receipts.</p></div>
        <ul className="ticks">{['Landlords verified before listing', 'Real photos and prices from the database', 'Automatic monthly rent billing', 'Partial payments and clear balances', 'Receipts for every verified payment'].map((t) => <li key={t}><Icon name="check" size={16} />{t}</li>)}</ul>
      </section>

      <section id="contact" className="band"><div className="wrap block two">
        <div><h2>Contact us</h2><p>Questions about a listing, your account or becoming a landlord? Reach the team using the details below.</p></div>
        <ul className="contact-list">
          <li><Icon name="mail" />{SITE.email}</li><li><Icon name="phone" />{SITE.phone}</li><li><Icon name="pin" />{SITE.address}</li><li><Icon name="clock" />{SITE.hours}</li>
        </ul>
      </div></section>
    </main>
  );
}

/* ---------- property list ---------- */
export function Properties() {
  const route = useRoute(); const meta = useLoad(() => api.get('public/meta'), []);
  const f = useForm({ q: route.query.q || '', min: '', max: '', type: route.query.type || '', availability: '', sort: 'newest' });
  const params = useDebounced(f.v, 300);
  const res = useLoad(() => api.get('public/listings', params), [JSON.stringify(params)]);
  const items = res.data?.items || [];
  const clear = () => f.setV({ q: '', min: '', max: '', type: '', availability: '', sort: 'newest' });
  return (
    <div className="wrap block">
      <div className="block-h"><div><h1 className="h1s">Browse properties</h1><p className="muted">Search real listings from approved landlords. No account needed to browse.</p></div></div>
      <div className="filterbar">
        <div className="search wide"><Icon name="search" size={16} /><input {...f.bind('q')} placeholder="Property name or location" aria-label="Search" /></div>
        <input type="number" min="0" {...f.bind('min')} placeholder="Min price" aria-label="Minimum price" />
        <input type="number" min="0" {...f.bind('max')} placeholder="Max price" aria-label="Maximum price" />
        <select {...f.bind('type')} aria-label="Unit type"><option value="">Any unit type</option>{(meta.data?.unit_types || []).map((t) => <option key={t.type_id} value={t.type_id}>{t.name}</option>)}</select>
        <select {...f.bind('availability')} aria-label="Availability"><option value="">Any availability</option><option value="Available">Available</option><option value="Occupied">Occupied</option></select>
        <select {...f.bind('sort')} aria-label="Sort"><option value="newest">Newest</option><option value="price_asc">Price: low to high</option><option value="price_desc">Price: high to low</option><option value="name">Name</option></select>
        <Btn onClick={clear}>Clear</Btn>
      </div>
      <p className="muted small">{res.loading ? 'Searching...' : `${items.length} ${items.length === 1 ? 'property' : 'properties'} found`}</p>
      {res.error ? <ErrorBox error={res.error} onRetry={res.reload} /> : res.loading && !items.length ? <Spinner /> : !items.length ? <Empty icon="search" title="No properties match your search">Try removing some filters.</Empty> :
        <div className="pgrid">{items.map((b) => <PropertyCard key={b.building_id} b={b} />)}</div>}
    </div>
  );
}

/* ---------- property details ---------- */
function UnitCard({ u, onRent }) {
  const avail = u.availability_status === 'Available';
  const later = !avail && u.availability_status === 'Occupied' && !!u.occupied_until;   // can be booked for after the current rental ends
  return (
    <article className="ucard">
      <Gallery photos={u.photos} name={'Unit ' + u.unit_number} />
      <div className="ucard-b">
        <div className="row between"><h3>Unit {u.unit_number}</h3><Badge status={u.availability_status} /></div>
        <p className="muted">{u.type_name} - Floor {u.floor_number}{u.area_sqm ? ` - ${Number(u.area_sqm)} sqm` : ''}</p>
        <div className="specs"><span><Icon name="bed" size={15} />{u.bedrooms} bed</span><span><Icon name="bath" size={15} />{u.bathrooms} bath</span><span><Icon name="users" size={15} />Up to {u.capacity}</span></div>
        {u.description && <p className="small">{u.description}</p>}
        {u.amenities.length > 0 && <div className="chips">{u.amenities.map((a) => <span key={a.amenity_id} className="chip">{a.name}</span>)}</div>}
        <p className="small muted">Rental durations: {u.durations.map((d) => d.label).join(', ')}</p>
        <div className="ucard-f"><div><strong className="price">{peso(u.monthly_rent)}</strong><span className="muted small"> / month</span></div>
          <Btn tone="primary" disabled={!avail && !later} onClick={() => onRent(u)}>{avail ? 'Rent now' : later ? `Book from ${fdate(addDays(u.occupied_until, 1))}` : 'Occupied'}</Btn></div>
      </div>
    </article>
  );
}
export function PropertyDetail({ id }) {
  const { user } = useAuth(); const { toast } = useUi();
  const { data, loading, error, reload } = useLoad(() => api.get('public/building', { id }), [id]);
  const rent = (u) => {
    const target = '/book/' + u.unit_id;
    if (!user) { sessionStorage.setItem('ars_redirect', target); toast('Please log in or register to book this unit. We will bring you back here.', 'info'); navigate('/login'); return; }
    if (user.role !== 'Tenant') { toast('Only tenant accounts can book a unit.', 'error'); return; }
    navigate(target);
  };
  if (loading) return <div className="wrap block"><Spinner /></div>;
  if (error) return <div className="wrap block"><ErrorBox error={error} onRetry={reload} /><Link to="/properties" className="btn">Back to properties</Link></div>;
  const b = data.building;
  return (
    <div className="wrap block">
      <nav className="crumbs pubcrumbs"><Link to="/">Home</Link><Icon name="right" size={12} /><Link to="/properties">Properties</Link><Icon name="right" size={12} /><span>{b.name}</span></nav>
      <div className="detail-top">
        <Gallery photos={b.photos} name={b.name} />
        <div className="detail-info">
          <h1 className="h1s">{b.name}</h1>
          <p className="loc"><Icon name="pin" size={15} />{formatAddress(b.address_line, b.location, b.city, b.province)}</p>
          <p>{b.description}</p>
          <div className="specs"><span><Icon name="layers" size={15} />{b.floors} floors</span><span><Icon name="door" size={15} />{b.units.length} units listed</span></div>
          {b.amenities.length > 0 && <><h4>Building amenities</h4><div className="chips">{b.amenities.map((a) => <span key={a.amenity_id} className="chip">{a.name}</span>)}</div></>}
          <div className="owner"><Icon name="user" size={16} /><div><strong>Managed by {b.landlord_first} {b.landlord_last}</strong><span className="muted small">Verified landlord</span></div></div>
        </div>
      </div>
      <h2 className="sec-t">Units</h2>
      {!b.units.length ? <Empty icon="door" title="No units listed yet" /> : <div className="ugrid">{b.units.map((u) => <UnitCard key={u.unit_id} u={u} onRent={rent} />)}</div>}
    </div>
  );
}

/* ---------- login / register ---------- */
export function afterAuthPath() { const r = sessionStorage.getItem('ars_redirect'); sessionStorage.removeItem('ars_redirect'); return r || '/app/dashboard'; }

function AuthVisual({ register = false }) {
  return <aside className="auth-visual" aria-label="Sunlit apartment living room">
    <div className="auth-visual-copy">
      <span className="auth-kicker">A place to feel at home</span>
      <h2>{register ? 'Your next chapter starts here.' : 'Welcome home.'}</h2>
      <p>{register ? 'Create an account to find a place that fits your life, or share your property with future residents.' : 'Find a thoughtfully listed apartment and manage your rental with confidence.'}</p>
      <div className="auth-photo-caption"><Icon name="home" size={16} /> Thoughtful renting, made simpler</div>
    </div>
  </aside>;
}

export function Login() {
  const { login, user } = useAuth(); const f = useForm({ identifier: '', password: '' }); const [err, setErr] = useState(''); const [busy, setBusy] = useState(false);
  const pending = sessionStorage.getItem('ars_redirect');
  useEffect(() => { if (user) navigate(afterAuthPath(), true); }, [user]);
  const submit = async (e) => {
    e.preventDefault(); setBusy(true); setErr('');
    try { await login(f.v.identifier, f.v.password); } catch (x) { setErr(x.message); setBusy(false); }
  };
  return (
    <div className="auth">
      <AuthVisual />
      <div className="auth-panel"><form className="auth-card" onSubmit={submit} noValidate>
        <span className="auth-kicker">Apartment Rental System</span>
        <h1>Log in</h1><p className="muted">{pending ? 'Log in to continue with your booking.' : 'Welcome back. Enter your details to continue.'}</p>
        {err && <div className="alert error" role="alert"><Icon name="alert" size={16} />{err}</div>}
        <Field label="Email or username" required><input {...f.bind('identifier')} autoComplete="username" autoFocus /></Field>
        <Field label="Password" required><PasswordInput {...f.bind('password')} autoComplete="current-password" /></Field>
        <Btn type="submit" tone="primary" busy={busy} className="block-btn">Log in</Btn>
        <p className="muted center">New here? <Link to="/register">Create an account</Link></p>
      </form></div>
    </div>
  );
}

export function Register() {
  const route = useRoute(); const { refresh, user } = useAuth();
  const [role, setRole] = useState(route.query.role === 'Landlord' ? 'Landlord' : 'Tenant');
  const f = useForm({ first_name: '', middle_name: '', last_name: '', username: '', email: '', contact_number: '', date_of_birth: '', gender: '', address: '', occupation: '', emergency_contact_number: '', region_code: '', province_code: '', city_code: '', barangay_code: '', postal_code: '', password: '', confirm_password: '', id_type: '', id_number: '', ownership_doc_type: '' });
  const [file, setFile] = useState(null); const [ownershipFile, setOwnershipFile] = useState(null); const [busy, setBusy] = useState(false); const [err, setErr] = useState(''); const [done, setDone] = useState(null);
  useEffect(() => { if (user && !done) navigate(afterAuthPath(), true); }, [user, done]);
  const submit = async (e) => {
    e.preventDefault(); setErr('');
    const errors = {};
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
    if (role === 'Landlord') {
      if (!f.v.ownership_doc_type) errors.ownership_doc_type = 'Choose a property ownership document type.';
      if (!ownershipFile) errors.ownership_file = 'Upload proof of property ownership.';
    }
    if (Object.keys(errors).length) { f.setErrors(errors); return; }
    setBusy(true);
    try {
      const payload = { ...f.v, role, id_file: file };
      if (role === 'Landlord') payload.ownership_file = ownershipFile;
      else delete payload.ownership_doc_type;
      const r = await api.post('auth/register', payload);
      if (r.logged_in) { await refresh(); navigate(afterAuthPath(), true); } else setDone(r.message);
    } catch (x) { f.setErrors(x.errors || {}); setErr(x.message); setBusy(false); window.scrollTo(0, 0); }
  };
  if (done) return <div className="auth">
    <AuthVisual register />
    <div className="auth-panel"><div className="auth-card"><div className="done-ic"><Icon name="check" size={28} /></div><h1>Application submitted</h1><p>{done}</p><Btn tone="primary" onClick={() => navigate('/login')}>Go to login</Btn></div></div>
  </div>;
  const E = f.errors; const L = role === 'Landlord';
  return (
    <div className="auth">
      <AuthVisual register />
      <div className="auth-panel"><form className="auth-card wide" onSubmit={submit} noValidate>
      <span className="auth-kicker">Join our community</span>
      <h1>Create your account</h1>
      <div className="seg account-type" role="tablist" aria-label="Choose account type">
        <button type="button" role="tab" aria-selected={!L} className={!L ? 'on' : ''} onClick={() => setRole('Tenant')}><Icon name="key" size={18} /><span><strong>I want to rent</strong><small>Find and book a home</small></span></button>
        <button type="button" role="tab" aria-selected={L} className={L ? 'on' : ''} onClick={() => setRole('Landlord')}><Icon name="building" size={18} /><span><strong>I own property</strong><small>List and manage rentals</small></span></button>
      </div>
      <p className="muted">{L ? 'Landlord accounts are reviewed by an administrator before you can publish properties. You will need a valid ID.' : 'Tenant accounts are active immediately. You can browse and book right after registering.'}</p>
      {err && <div className="alert error" role="alert"><Icon name="alert" size={16} />{err}</div>}
      <h3 className="fs">Personal information</h3>
      <div className="grid3">
        <Field label="First name" required error={E.first_name}><input {...f.bind('first_name')} autoComplete="given-name" /></Field>
        <Field label="Middle name" optional error={E.middle_name}><input {...f.bind('middle_name')} /></Field>
        <Field label="Last name" required error={E.last_name}><input {...f.bind('last_name')} autoComplete="family-name" /></Field>
      </div>
      <div className="grid2">
        <Field label="Date of Birth" required error={E.date_of_birth}><input type="date" max={todayStr()} {...f.bind('date_of_birth')} autoComplete="bday" /></Field>
        <Field label="Gender" required error={E.gender}><select {...f.bind('gender')}><option value="">Select gender</option><option value="Male">Male</option><option value="Female">Female</option></select></Field>
      </div>
      <Field label="Occupation" required error={E.occupation}><input {...f.bind('occupation')} autoComplete="organization-title" /></Field>
      <h3 className="fs">Contact information</h3>
      <div className="grid2">
        <Field label="Email" required error={E.email}><input type="email" {...f.bind('email')} autoComplete="email" /></Field>
        <Field label="Contact number" required error={E.contact_number} hint="Enter 10 digits after +63."><PhoneInput {...f.bind('contact_number')} /></Field>
        <Field label="Emergency Contact Number" required error={E.emergency_contact_number} hint="Enter 10 digits after +63."><PhoneInput {...f.bind('emergency_contact_number')} /></Field>
      </div>
      <h3 className="fs">Place details</h3>
      <Field label="Street / House Number" required error={E.address} hint="Include the street name and house or building number."><input {...f.bind('address')} autoComplete="street-address" /></Field>
      <LocationFields value={f.v} onChange={(changes) => Object.entries(changes).forEach(([key, value]) => { if (['region_code', 'province_code', 'city_code', 'barangay_code'].includes(key)) f.set(key, value); })} errors={E} required />
      <Field label="Postal Code" required error={E.postal_code}><input {...f.bind('postal_code')} autoComplete="postal-code" maxLength={20} /></Field>
      <h3 className="fs">Account information</h3>
      <div className="grid2">
        <Field label="Username" required error={E.username} hint="Letters, numbers, dots, dashes, underscores"><input {...f.bind('username')} autoComplete="username" /></Field>
        <Field label="Password" required error={E.password} hint="At least 8 characters with a letter and a number"><PasswordInput {...f.bind('password')} autoComplete="new-password" /></Field>
        <Field label="Confirm password" required error={E.confirm_password}><PasswordInput {...f.bind('confirm_password')} autoComplete="new-password" /></Field>
      </div>
      {L && <>
        <h3 className="fs">Identity verification</h3>
        <div className="grid2">
          <Field label="ID type" required error={E.id_type}><select {...f.bind('id_type')}><option value="">Select ID type</option>{ID_TYPES.map((t) => <option key={t}>{t}</option>)}</select></Field>
          <Field label="ID number" required error={E.id_number}><input {...f.bind('id_number')} /></Field>
        </div>
        <Field label="Upload valid ID" required error={E.id_file} hint="JPG, PNG or PDF, up to 5 MB. Stored privately; only administrators can view it."><FileInput accept="image/jpeg,image/png,application/pdf" files={file ? [file] : []} onFiles={(fl) => setFile(fl[0] || null)} /></Field>
        <h3 className="fs">Property Verification</h3>
        <Field label="Type of Property Ownership Document" required error={E.ownership_doc_type}>
          <select {...f.bind('ownership_doc_type')}>
            <option value="">Select document type</option>
            <option value="land_title">Land Title (TCT/CCT) – Preferred</option>
            <option value="tax_declaration">Tax Declaration</option>
            <option value="deed_of_sale">Deed of Sale</option>
            <option value="other_supporting_document">Other Supporting Document</option>
          </select>
        </Field>
        <Field label="Upload Proof of Property Ownership" required error={E.ownership_file} hint="PDF, JPG or PNG, up to 5 MB. Stored privately; only administrators can view it.">
          <FileInput accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" files={ownershipFile ? [ownershipFile] : []} onFiles={(fl) => {
            const selected = fl[0] || null; setOwnershipFile(selected);
            if (selected) f.setErrors((prev) => ({ ...prev, ownership_file: undefined }));
          }} />
        </Field>
      </>}
      <div className="row gap end"><Btn type="button" onClick={() => navigate('/')}>Cancel</Btn><Btn type="submit" tone="primary" busy={busy}>{L ? 'Submit application' : 'Create account'}</Btn></div>
      <p className="muted center">Already registered? <Link to="/login">Log in</Link></p>
      </form></div>
    </div>
  );
}

/* ---------- booking form ---------- */
// Same rule as the server (Billing::addMonths): same day number, clamped to the last day of a shorter month.
const addMonths = (iso, m) => {
  const [y, mo, day] = iso.split('-').map(Number); const first = new Date(y, mo - 1 + m, 1);
  const last = new Date(first.getFullYear(), first.getMonth() + 1, 0).getDate();
  return ymd(new Date(first.getFullYear(), first.getMonth(), Math.min(day, last)));
};

export function BookingForm({ unitId }) {
  const { user } = useAuth(); const { toast } = useUi();
  const { data, loading, error, reload } = useLoad(() => api.get('public/unit', { id: unitId }), [unitId]);
  const f = useForm({ first_name: user.first_name || '', middle_name: user.middle_name || '', last_name: user.last_name || '', contact_number: user.contact_number || '', move_in_date: '', duration_id: '', custom_months: '', occupants: 1, additional_requests: '', id_type: '', id_number: '' });
  const [file, setFile] = useState(null); const [step, setStep] = useState('form'); const [busy, setBusy] = useState(false); const [err, setErr] = useState('');
  if (loading) return <div className="wrap block"><Spinner /></div>;
  if (error) return <div className="wrap block"><ErrorBox error={error} onRetry={reload} /></div>;
  const u = data.unit; const E = f.errors; const dur = u.durations.find((d) => String(d.duration_id) === String(f.v.duration_id));
  const busyUntil = u.availability_status === 'Occupied' && u.occupied_until ? u.occupied_until : null;
  const minMove = busyUntil ? addDays(busyUntil, 1) : todayStr();
  const months = dur ? (dur.is_custom ? Number(f.v.custom_months) || 0 : dur.months) : 0;
  const review = (e) => {
    e.preventDefault(); const er = {}; const v = f.v;
    ['first_name', 'last_name', 'contact_number', 'move_in_date', 'duration_id', 'id_type', 'id_number'].forEach((k) => { if (!String(v[k]).trim()) er[k] = 'This field is required.'; });
    if (v.move_in_date && v.move_in_date < todayStr()) er.move_in_date = 'Move-in date cannot be in the past.';
    else if (v.move_in_date && v.move_in_date < minMove) er.move_in_date = `This unit is occupied until ${fdate(busyUntil)}. Choose ${fdate(minMove)} or later.`;
    if (dur?.is_custom && !(Number(v.custom_months) >= 1)) er.custom_months = 'Enter the number of months.';
    if (!(Number(v.occupants) >= 1)) er.occupants = 'At least 1 occupant.'; else if (Number(v.occupants) > u.capacity) er.occupants = `This unit allows at most ${u.capacity} occupants.`;
    if (!file) er.id_file = 'Upload a clear photo or PDF of your valid ID.';
    f.setErrors(er); if (Object.keys(er).length) { setErr('Please correct the highlighted fields.'); window.scrollTo(0, 0); return; }
    setErr(''); setStep('confirm'); window.scrollTo(0, 0);
  };
  const submit = async () => {
    setBusy(true); setErr('');
    try { const r = await api.post('bookings/create', { ...f.v, unit_id: u.unit_id, id_file: file }); toast('Booking submitted. The property owner will review it.'); navigate('/app/bookings/' + r.booking_id); }
    catch (x) { f.setErrors(x.errors || {}); setErr(x.message); setStep('form'); setBusy(false); window.scrollTo(0, 0); }
  };
  const summary = (
    <aside className="book-side">
      <Photo file={u.photos[0]?.file_name} alt="" className="book-img" />
      <h3>{u.building_name}</h3><p className="muted">Unit {u.unit_number} - {u.type_name}</p><p className="loc small"><Icon name="pin" size={14} />{formatAddress(u.address_line, u.location, u.city, u.province)}</p>
      <div className="rent-line"><span>Monthly rent</span><strong>{peso(u.monthly_rent)}</strong></div>
      <p className="muted small">The price is set by the property and cannot be edited. Your agreed rent is locked in when the agreement is created.</p>
    </aside>
  );
  if (u.availability_status === 'Unavailable') return <div className="wrap block"><Empty icon="alert" title="This unit is not available">Choose another unit.</Empty><Link to="/properties" className="btn">Browse properties</Link></div>;
  return (
    <div className="wrap block">
      <nav className="crumbs pubcrumbs"><Link to="/properties">Properties</Link><Icon name="right" size={12} /><Link to={'/property/' + u.building_id}>{u.building_name}</Link><Icon name="right" size={12} /><span>Book unit {u.unit_number}</span></nav>
      <h1 className="h1s">{step === 'form' ? 'Booking application' : 'Review your application'}</h1>
      <div className="book">
        <div className="book-main">
          {err && <div className="alert error" role="alert"><Icon name="alert" size={16} />{err}</div>}
          {busyUntil && <div className="alert info"><Icon name="info" size={16} />This unit is currently rented until {fdate(busyUntil)}. You can apply for a move-in date after that.</div>}
          {step === 'form' ? (
            <form onSubmit={review} noValidate>
              <Section2 title="Applicant information" note={`Email on your account: ${user.email}`}>
                <div className="grid3"><Field label="First name" required error={E.first_name}><input {...f.bind('first_name')} /></Field><Field label="Middle name" optional><input {...f.bind('middle_name')} /></Field><Field label="Last name" required error={E.last_name}><input {...f.bind('last_name')} /></Field></div>
                <Field label="Contact number" required error={E.contact_number} hint="Enter 10 digits after +63."><PhoneInput {...f.bind('contact_number')} /></Field>
              </Section2>
              <Section2 title="Rental details">
                <div className="grid2">
                  <Field label="Preferred move-in date" required error={E.move_in_date}><input type="date" min={minMove} {...f.bind('move_in_date')} /></Field>
                  <Field label="Rental duration" required error={E.duration_id}><select {...f.bind('duration_id')}><option value="">Select duration</option>{u.durations.map((d) => <option key={d.duration_id} value={d.duration_id}>{d.label}</option>)}</select></Field>
                  {dur?.is_custom && <Field label="Custom duration (months)" required error={E.custom_months} hint="Custom durations need the landlord's approval."><input type="number" min="1" max="60" {...f.bind('custom_months')} /></Field>}
                  <Field label="Number of occupants" required error={E.occupants} hint={`Maximum ${u.capacity}`}><input type="number" min="1" max={u.capacity} {...f.bind('occupants')} /></Field>
                </div>
                <Field label="Additional requests" optional error={E.additional_requests}><textarea rows={3} {...f.bind('additional_requests')} maxLength={1000} /></Field>
              </Section2>
              <Section2 title="Identification" note="Your ID is stored privately and shown only to the property owner and administrators.">
                <div className="grid2"><Field label="Valid ID type" required error={E.id_type}><select {...f.bind('id_type')}><option value="">Select ID type</option>{ID_TYPES.map((t) => <option key={t}>{t}</option>)}</select></Field>
                  <Field label="ID number" required error={E.id_number}><input {...f.bind('id_number')} /></Field></div>
                <Field label="Upload ID" required error={E.id_file} hint="JPG, PNG or PDF, up to 5 MB."><FileInput accept="image/jpeg,image/png,application/pdf" files={file ? [file] : []} onFiles={(fl) => setFile(fl[0] || null)} /></Field>
              </Section2>
              <div className="row gap end"><Btn type="button" onClick={() => navigate('/property/' + u.building_id)}>Cancel</Btn><Btn type="submit" tone="primary">Review application</Btn></div>
            </form>
          ) : (
            <div className="confirm">
              <dl className="info" style={{ '--cols': 2 }}>
                <div><dt>Applicant</dt><dd>{[f.v.first_name, f.v.middle_name, f.v.last_name].filter(Boolean).join(' ')}</dd></div>
                <div><dt>Email</dt><dd>{user.email}</dd></div><div><dt>Contact number</dt><dd>{formatPhone(f.v.contact_number)}</dd></div><div><dt>Occupants</dt><dd>{f.v.occupants}</dd></div>
                <div><dt>Building</dt><dd>{u.building_name}</dd></div><div><dt>Unit</dt><dd>{u.unit_number} ({u.type_name})</dd></div>
                <div><dt>Monthly rent</dt><dd>{peso(u.monthly_rent)}</dd></div><div><dt>Preferred move-in</dt><dd>{fdate(f.v.move_in_date)}</dd></div>
                <div><dt>Rental duration</dt><dd>{dur?.is_custom ? `Custom: ${months} months (needs landlord approval)` : dur?.label}</dd></div>
                <div><dt>Estimated end date</dt><dd>{months ? fdate(addDays(addMonths(f.v.move_in_date, months), -1)) : '-'}</dd></div>
                <div><dt>ID</dt><dd>{f.v.id_type} - {f.v.id_number}</dd></div><div><dt>Uploaded file</dt><dd>{file?.name}</dd></div>
              </dl>
              <p className="muted small">Submitting sends this application to the owner of this unit. The unit is not reserved until the owner approves it and the rental agreement is activated.</p>
              <div className="row gap end"><Btn onClick={() => setStep('form')}>Edit details</Btn><Btn tone="primary" busy={busy} onClick={submit}>Confirm and submit</Btn></div>
            </div>
          )}
        </div>
        {summary}
      </div>
    </div>
  );
}
function Section2({ title, note, children }) { return <fieldset className="fs-box"><legend>{title}</legend>{note && <p className="muted small">{note}</p>}{children}</fieldset>; }
