import { useEffect, useState } from 'react';
import { api } from './api';
import { useAuth } from './auth';
import { Link, navigate } from './router';
import { Avatar, Icon, useUi } from './ui';
import { fullName } from './utils';
import { SITE } from './siteConfig';

const NAV = {
  Admin: [
    { g: 'Overview', i: [['dashboard', 'Dashboard', 'home']] },
    { g: 'People', i: [['users', 'User Management', 'users'], ['landlords', 'Landlords', 'key'], ['tenants', 'Tenants', 'user'], ['landlord-approvals', 'Landlord Approvals', 'shield']] },
    { g: 'Properties', i: [['buildings', 'Buildings', 'building'], ['units', 'Units', 'door']] },
    { g: 'Rentals', i: [['bookings', 'Bookings', 'calendar'], ['agreements', 'Rental Agreements', 'file']] },
    { g: 'Payments', i: [['bills', 'Rental Payments', 'card'], ['payments', 'Payment Verification', 'check'], ['receipts', 'Receipts', 'receipt']] },
    { g: 'System', i: [['announcements', 'Announcements', 'megaphone'], ['reports', 'Reports', 'chart'], ['notifications', 'Notifications', 'bell'], ['profile', 'Profile and Settings', 'sliders']] },
  ],
  Landlord: [
    { g: 'Overview', i: [['dashboard', 'Dashboard', 'home']] },
    { g: 'Properties', i: [['buildings', 'My Buildings', 'building'], ['units', 'My Units', 'door']] },
    { g: 'Rentals', i: [['bookings', 'Booking Applications', 'calendar'], ['tenants', 'Tenants', 'user'], ['agreements', 'Rental Agreements', 'file']] },
    { g: 'Payments', i: [['bills', 'Rental Bills', 'card'], ['payments', 'Payment Verification', 'check'], ['receipts', 'Receipts', 'receipt']] },
    { g: 'More', i: [['announcements', 'Announcements', 'megaphone'], ['reports', 'Reports', 'chart'], ['notifications', 'Notifications', 'bell'], ['profile', 'Profile and Settings', 'sliders']] },
  ],
  Tenant: [
    { g: 'Overview', i: [['dashboard', 'Dashboard', 'home'], ['browse-properties', 'Browse properties', 'search']] },
    { g: 'My Rental', i: [['bookings', 'My Bookings', 'calendar'], ['apartment', 'My Apartment', 'building'], ['agreement', 'Rental Agreement', 'file']] },
    { g: 'Payments', i: [['bills', 'Rental Payments', 'card'], ['payments', 'Payment History', 'clock'], ['receipts', 'Receipts', 'receipt']] },
    { g: 'More', i: [['notifications', 'Notifications', 'bell'], ['announcements', 'Announcements', 'megaphone'], ['profile', 'Profile and Settings', 'sliders']] },
  ],
};
const LIMITED = [{ g: 'Account', i: [['dashboard', 'Application Status', 'shield'], ['notifications', 'Notifications', 'bell'], ['profile', 'Profile and Settings', 'sliders']] }];

export function navFor(user) { return user.role === 'Landlord' && !user.landlord_approved ? LIMITED : NAV[user.role]; }
export const pageLabel = (user, key) => navFor(user).flatMap((g) => g.i).find((i) => i[0] === key)?.[1] || key;

export default function Shell({ user, page, detailId, children }) {
  const { logout } = useAuth(); const { toast } = useUi();
  const [open, setOpen] = useState(false); const [unread, setUnread] = useState(0); const [menu, setMenu] = useState(false);
  useEffect(() => { setOpen(false); setMenu(false); }, [page, detailId]);
  useEffect(() => {
    let live = true; const load = () => api.get('notifications').then((r) => live && setUnread(r.unread)).catch(() => {});
    load(); const t = setInterval(load, 60000); window.addEventListener('ars:notifications-changed', load);
    return () => { live = false; clearInterval(t); window.removeEventListener('ars:notifications-changed', load); };
  }, [page, detailId]);
  const name = fullName(user);
  const signOut = async () => { await logout(); toast('You have been logged out.'); navigate('/'); };
  return (
    <div className={'shell' + (user.role === 'Admin' ? ' admin-shell' : '')}>
      {open && <div className="backdrop" onClick={() => setOpen(false)} />}
      <aside className={'side' + (open ? ' open' : '')}>
        <Link to="/" className="brand"><span className="logo"><Icon name="building" size={20} /></span><span><strong>{SITE.name}</strong><small>{SITE.fullName}</small></span></Link>
        <nav aria-label="Main">
          {navFor(user).map((g) => (
            <div key={g.g} className="nav-g"><span className="nav-gl">{g.g}</span>
              {g.i.map(([key, label, icon]) => (
                <Link key={key} to={key === 'browse-properties' ? '/properties' : `/app/${key}`} className={'nav-i' + (page === key ? ' on' : '')} aria-current={page === key ? 'page' : undefined}>
                  <Icon name={icon} size={17} /><span>{label}</span>{key === 'notifications' && unread > 0 && <em className="count">{unread}</em>}
                </Link>))}
            </div>))}
        </nav>
      </aside>
      <div className="main">
        <header className="topbar">
          <button className="icon-btn only-mobile" onClick={() => setOpen(true)} aria-label="Open menu"><Icon name="menu" /></button>
          <nav className="crumbs" aria-label="Breadcrumb"><Link to="/app/dashboard">Home</Link><Icon name="right" size={12} /><span>{pageLabel(user, page)}</span>{detailId && <><Icon name="right" size={12} /><span>#{detailId}</span></>}</nav>
          <span className="spacer" />
          <Link to="/app/notifications" className="icon-btn bell" aria-label={`Notifications${unread ? `, ${unread} unread` : ''}`}><Icon name="bell" />{unread > 0 && <em className="count">{unread > 99 ? '99+' : unread}</em>}</Link>
          <div className="usermenu">
            <button className="user-btn" onClick={() => setMenu(!menu)} aria-expanded={menu}><Avatar name={name} photo={user.profile_photo} size={32} /><span className="un"><strong>{name}</strong><small>{user.role}</small></span><Icon name="down" size={14} /></button>
            {menu && <div className="menu" onMouseLeave={() => setMenu(false)}>
              <Link to="/app/profile"><Icon name="sliders" size={15} />Profile and Settings</Link>
              <button onClick={signOut}><Icon name="logout" size={15} />Log out</button>
            </div>}
          </div>
        </header>
        <main className="content">{children}</main>
      </div>
    </div>
  );
}
