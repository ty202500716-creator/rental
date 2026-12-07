import { useEffect, useRef, useState } from 'react';
import { api } from './api';
import { Field } from './ui';

const EMPTY = { region_code: '', province_code: '', city_code: '', barangay_code: '' };

export default function LocationFields({ value = EMPTY, onChange, errors = {}, required = false, legacyCity = '', legacyProvince = '' }) {
  const [regions, setRegions] = useState([]);
  const [provinces, setProvinces] = useState([]);
  const [cities, setCities] = useState([]);
  const [barangays, setBarangays] = useState([]);
  const [error, setError] = useState('');
  const matchedLegacy = useRef(false);
  const codes = { ...EMPTY, ...value };
  const codesRef = useRef(codes);
  codesRef.current = codes;

  useEffect(() => {
    let active = true;
    api.get('public/locations', { level: 'regions' }).then((result) => { if (active) setRegions(result.items); }).catch((e) => { if (active) setError(e.message); });
    if (!codes.region_code && legacyCity && legacyProvince && !matchedLegacy.current) {
      matchedLegacy.current = true;
      api.get('public/locations', { level: 'match', city: legacyCity, province: legacyProvince }).then(({ match }) => {
        if (active && !codesRef.current.region_code && match?.city_code) onChange({ ...EMPTY, ...match, barangay_code: '' });
      }).catch((e) => { if (active) setError(e.message); });
    }
    return () => { active = false; };
  }, []);

  useEffect(() => {
    if (!codes.region_code) { setProvinces([]); return; }
    let active = true;
    api.get('public/locations', { level: 'provinces', parent: codes.region_code }).then((result) => { if (active) setProvinces(result.items); }).catch((e) => { if (active) setError(e.message); });
    return () => { active = false; };
  }, [codes.region_code]);
  useEffect(() => {
    if (!codes.province_code) { setCities([]); return; }
    let active = true;
    api.get('public/locations', { level: 'cities', parent: codes.province_code }).then((result) => { if (active) setCities(result.items); }).catch((e) => { if (active) setError(e.message); });
    return () => { active = false; };
  }, [codes.province_code]);
  useEffect(() => {
    if (!codes.city_code) { setBarangays([]); return; }
    let active = true;
    api.get('public/locations', { level: 'barangays', parent: codes.city_code }).then((result) => { if (active) setBarangays(result.items); }).catch((e) => { if (active) setError(e.message); });
    return () => { active = false; };
  }, [codes.city_code]);

  const update = (patch) => onChange({ ...codes, ...patch });
  const select = (label, key, options, disabled, err, onSelect) => (
    <Field label={label} required={required} error={err}>
      <select value={codes[key]} disabled={disabled} onChange={(e) => onSelect(e.target.value)} aria-label={label}>
        <option value="">Select {label.toLowerCase()}</option>
        {options.map((item) => <option key={item.code} value={item.code}>{item.name}</option>)}
      </select>
    </Field>
  );
  return <>
    <div className="grid2">
      {select('Region', 'region_code', regions, false, errors.region_code, (region_code) => update({ region_code, province_code: '', city_code: '', barangay_code: '' }))}
      {select('Province', 'province_code', provinces, !codes.region_code, errors.province_code, (province_code) => update({ province_code, city_code: '', barangay_code: '' }))}
      {select('City / Municipality', 'city_code', cities, !codes.province_code, errors.city_code, (city_code) => update({ city_code, barangay_code: '' }))}
      {select('Barangay', 'barangay_code', barangays, !codes.city_code, errors.barangay_code, (barangay_code) => update({ barangay_code }))}
    </div>
    {error && <p className="field-err" role="alert">{error}</p>}
  </>;
}
