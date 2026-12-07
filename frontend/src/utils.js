export const peso = (n) => '₱' + Number(n || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
export const pesoShort = (n) => '₱' + Number(n || 0).toLocaleString('en-PH', { maximumFractionDigits: 0 });
const pad2 = (n) => String(n).padStart(2, '0');
// Local calendar date as YYYY-MM-DD. (toISOString() is UTC, which is the wrong day in the Philippines before 8 AM.)
export const ymd = (d) => `${d.getFullYear()}-${pad2(d.getMonth() + 1)}-${pad2(d.getDate())}`;
const parseDate = (d) => {
  if (d instanceof Date) return d;
  const s = String(d); const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(s);
  return m ? new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3])) : new Date(s.replace(' ', 'T'));
};
export const addDays = (iso, n) => { const [y, m, d] = String(iso).slice(0, 10).split('-').map(Number); return ymd(new Date(y, m - 1, d + n)); };
export const fdate = (d) => (d ? parseDate(d).toLocaleDateString('en-PH', { year: 'numeric', month: 'short', day: 'numeric' }) : '-');
export const fdatetime = (d) => (d ? new Date(String(d).replace(' ', 'T')).toLocaleString('en-PH', { year: 'numeric', month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' }) : '-');
export const fullName = (o, p = '') => [o?.[p + 'first_name'], o?.[p + 'last_name']].filter(Boolean).join(' ');
export const initials = (name) => (name || '?').split(' ').filter(Boolean).slice(0, 2).map((s) => s[0].toUpperCase()).join('');
export const phoneDigits = (value) => {
  const raw = String(value || '');
  let digits = raw.replace(/\D/g, '');
  if (digits.startsWith('63')) digits = digits.slice(2);
  if (digits.length === 11 && digits.startsWith('09')) digits = digits.slice(1);
  return /^9\d{9}$/.test(digits) ? digits : raw;
};
export const formatPhone = (value) => {
  const digits = phoneDigits(value);
  return /^9\d{9}$/.test(digits) ? `+63 ${digits.slice(0, 3)} ${digits.slice(3, 6)} ${digits.slice(6)}` : (String(value || '').trim() || '-');
};
export const formatAddress = (address, location = {}, legacyCity = '', legacyProvince = '') => [
  address,
  location.barangay_name && `Barangay ${location.barangay_name}`,
  location.city_name || legacyCity,
  location.province_name || legacyProvince,
  location.region_name,
].filter(Boolean).join(', ') || '-';
export const todayStr = () => ymd(new Date());
export const uid = () => (crypto.randomUUID ? crypto.randomUUID().replace(/-/g, '') : String(Date.now()) + Math.random().toString(16).slice(2)).slice(0, 40);
export const ID_TYPES = ["Philippine National ID (PhilSys)", "Driver's License", 'Passport', 'UMID', 'SSS ID', 'PRC ID', "Voter's ID", 'Postal ID', 'TIN ID', 'School ID', 'Company ID'];
