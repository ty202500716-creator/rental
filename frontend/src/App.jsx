import { useEffect } from 'react';
import { useAuth } from './auth';
import Shell, { navFor } from './Shell';
import { navigate, useRoute } from './router';
import { Empty, Spinner } from './ui';
import { Approvals, UsersWorkspace } from './admin';
import { Announcements, ApplicationStatus, Dashboard, MyApartment, Notifications, Profile, Reports } from './pages';
import { Buildings, Units } from './properties';
import { BookingForm, Home, Login, Properties, PropertyDetail, PublicLayout, Register } from './public';
import { AgreementPage, Agreements, Bills, Bookings, Payments, Receipts, Tenants } from './workflow';

const A = ['Admin'], AL = ['Admin', 'Landlord'], T = ['Tenant'], ALL = ['Admin', 'Landlord', 'Tenant'];
const PAGES = {
  dashboard: [ALL, (u) => (u.role === 'Landlord' && !u.landlord_approved ? <ApplicationStatus /> : <Dashboard user={u} />)],
  users: [A, () => <UsersWorkspace page="users" title="User management" subtitle="Every account in the system. Select a person to see their full record." />],
  landlords: [A, () => <UsersWorkspace role="Landlord" page="landlords" title="Landlord management" subtitle="Verified landlords, their documents, approval history and properties." />],
  tenants: [AL, (u) => <Tenants user={u} />],
  'landlord-approvals': [A, () => <Approvals />],
  buildings: [AL, (u) => <Buildings user={u} />],
  units: [AL, (u) => <Units user={u} />],
  bookings: [ALL, (u) => <Bookings user={u} />],
  agreements: [AL, (u) => <Agreements user={u} />],
  agreement: [T, (u) => <AgreementPage user={u} />],
  apartment: [T, () => <MyApartment />],
  bills: [ALL, (u) => <Bills user={u} />],
  payments: [ALL, (u) => <Payments user={u} />],
  receipts: [ALL, (u) => <Receipts user={u} />],
  announcements: [ALL, (u) => <Announcements user={u} />],
  reports: [AL, (u) => <Reports user={u} />],
  notifications: [ALL, () => <Notifications />],
  profile: [ALL, (u) => <Profile user={u} />],
};

function Gate({ user, route, children }) {
  useEffect(() => { if (!user) { sessionStorage.setItem('ars_redirect', route.path); navigate('/login', true); } }, [user, route.path]);
  return user ? children : <Spinner />;
}

function AppArea({ user, route }) {
  const page = route.parts[1] || 'dashboard'; const id = route.parts[2];
  const allowedByNav = navFor(user).flatMap((g) => g.i.map((i) => i[0]));
  const entry = PAGES[page];
  const ok = entry && entry[0].includes(user.role) && allowedByNav.includes(page);
  return (
    <Shell user={user} page={page} detailId={id}>
      {ok ? <div key={page}>{entry[1](user)}</div> : <div className="page"><Empty icon="alert" title="Page not available">You do not have access to this page.</Empty></div>}
    </Shell>
  );
}

export default function App() {
  const { user, loading } = useAuth(); const route = useRoute(); const [a, b] = route.parts;
  if (loading) return <div className="boot"><Spinner label="Starting" /></div>;
  if (a === 'app') return <Gate user={user} route={route}><AppArea user={user} route={route} /></Gate>;
  let body;
  if (a === 'login') body = <Login />;
  else if (a === 'register') body = <Register />;
  else if (a === 'properties') body = <Properties />;
  else if (a === 'property' && b) body = <PropertyDetail id={b} />;
  else if (a === 'book' && b) body = (
    <Gate user={user} route={route}>{user && user.role === 'Tenant' ? <BookingForm key={b} unitId={b} /> : <div className="wrap block"><Empty icon="alert" title="Tenant account required">Only tenant accounts can book a unit. Log in with a tenant account.</Empty></div>}</Gate>);
  else if (a === 'about' || a === 'contact') body = <Home section={a} />;
  else body = <Home />;
  const bare = a === 'login' || a === 'register';
  return <PublicLayout bare={bare} home={route.path === '/'}>{body}</PublicLayout>;
}
