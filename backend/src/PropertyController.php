<?php
// Buildings, units and photos. Landlords see/modify only their own; Admin can view everything and edit/deactivate.
class PropertyController {
  const MAX_PHOTOS = 10;

  // ---------- shared photo handling ----------
  private static function applyPhotos(string $col, int $oid, array $remove, array $files, ?int $primary, array &$newSaved): array {
    $del = [];
    if ($remove) {
      $in = implode(',', array_fill(0, count($remove), '?'));
      foreach (Db::rows("SELECT photo_id, file_name FROM property_photo WHERE $col = ? AND photo_id IN ($in)", array_merge([$oid], $remove)) as $r) {
        $del[] = $r['file_name']; Db::q('DELETE FROM property_photo WHERE photo_id = ?', [$r['photo_id']]);
      }
    }
    $count = (int)Db::val("SELECT COUNT(*) FROM property_photo WHERE $col = ?", [$oid]);
    if ($count + count($files) > self::MAX_PHOTOS) fail('You can keep at most ' . self::MAX_PHOTOS . ' photos.', 422, ['photos' => 'At most ' . self::MAX_PHOTOS . ' photos.']);
    $next = (int)Db::val("SELECT COALESCE(MAX(sort_order), -1) + 1 FROM property_photo WHERE $col = ?", [$oid]);
    foreach ($files as $f) {
      $name = Upload::photo($f, $col === 'building_id' ? 'building' : 'unit'); $newSaved[] = $name;
      Db::q("INSERT INTO property_photo ($col, file_name, caption, sort_order) VALUES (?,?,?,?)", [$oid, $name, null, $next++]);
    }
    if ($primary) {
      $own = Db::val("SELECT 1 FROM property_photo WHERE photo_id = ? AND $col = ?", [$primary, $oid]);
      if ($own) { $min = (int)Db::val("SELECT MIN(sort_order) FROM property_photo WHERE $col = ?", [$oid]); Db::q('UPDATE property_photo SET sort_order = ? WHERE photo_id = ?', [$min - 1, $primary]); }
    }
    return $del;
  }
  private static function photos(string $col, int $id): array { return Db::rows("SELECT photo_id, file_name, caption FROM property_photo WHERE $col = ? ORDER BY sort_order, photo_id", [$id]); }
  private static function checkAmenities(array $ids, string $scope): array {
    if (!$ids) return [];
    $in = implode(',', array_fill(0, count($ids), '?'));
    return array_map('intval', array_column(Db::rows("SELECT amenity_id FROM amenity WHERE applies_to = ? AND amenity_id IN ($in)", array_merge([$scope], $ids)), 'amenity_id'));
  }
  private static function cleanup(array $newSaved): void { foreach ($newSaved as $n) Upload::delete($n); }

  // ---------- buildings ----------
  static function buildings(array $b): void {
    $u = Auth::user(); [$c, $p] = Scope::cond($u, 'b.landlord_id'); $w = [$c];
    $q = trim((string)($_GET['q'] ?? '')); if ($q !== '') { $w[] = '(b.name LIKE ? OR b.city LIKE ? OR b.address_line LIKE ?)'; $l = "%$q%"; array_push($p, $l, $l, $l); }
    if (in_array($_GET['status'] ?? '', ['Active', 'Inactive'], true)) { $w[] = 'b.status = ?'; $p[] = $_GET['status']; }
    $rows = Db::rows("SELECT b.building_id, b.landlord_id, b.name, b.address_line, b.city, b.province, b.region_code, b.province_code, b.city_code, b.barangay_code, b.floors, b.status, b.created_at,
        CONCAT(lu.first_name, ' ', lu.last_name) AS landlord_name,
        (SELECT COUNT(*) FROM unit x WHERE x.building_id = b.building_id) AS unit_count,
        (SELECT COUNT(*) FROM unit x WHERE x.building_id = b.building_id AND x.availability_status = 'Available') AS available_count,
        (SELECT COUNT(*) FROM unit x WHERE x.building_id = b.building_id AND x.availability_status = 'Occupied') AS occupied_count,
        (SELECT file_name FROM property_photo WHERE building_id = b.building_id ORDER BY sort_order, photo_id LIMIT 1) AS photo
      FROM building b JOIN landlord_profile lp ON lp.landlord_id = b.landlord_id JOIN users lu ON lu.user_id = lp.user_id
      WHERE " . implode(' AND ', $w) . ' ORDER BY b.created_at DESC, b.building_id DESC', $p);
    foreach ($rows as &$row) $row['location'] = LocationData::labels($row);
    Http::ok(['items' => $rows]);
  }
  private static function ownBuilding(int $id): array {
    $u = Auth::user(); [$c, $p] = Scope::cond($u, 'b.landlord_id');
    $r = Db::row("SELECT b.*, CONCAT(lu.first_name, ' ', lu.last_name) AS landlord_name, lu.contact_number AS landlord_contact FROM building b
      JOIN landlord_profile lp ON lp.landlord_id = b.landlord_id JOIN users lu ON lu.user_id = lp.user_id WHERE b.building_id = ? AND $c", array_merge([$id], $p));
    if (!$r) fail('Building not found.', 404); return $r;
  }
  static function buildingDetail(array $b): void {
    $r = self::ownBuilding((int)($_GET['id'] ?? 0)); $id = (int)$r['building_id'];
    $r['location'] = LocationData::labels($r);
    $r['photos'] = self::photos('building_id', $id);
    $r['amenity_ids'] = array_map('intval', array_column(Db::rows('SELECT amenity_id FROM building_amenity WHERE building_id = ?', [$id]), 'amenity_id'));
    $r['units'] = Db::rows('SELECT u.unit_id, u.unit_number, t.name AS type_name, u.monthly_rent, u.availability_status,
        (SELECT file_name FROM property_photo WHERE unit_id = u.unit_id ORDER BY sort_order, photo_id LIMIT 1) AS photo
      FROM unit u JOIN unit_type t ON t.type_id = u.type_id WHERE u.building_id = ? ORDER BY u.floor_number, u.unit_number', [$id]);
    Http::ok(['building' => $r]);
  }
  static function saveBuilding(array $b): void {
    $u = Auth::user(); $v = new V($b); $id = $v->int('building_id', 'Building', false, 1);
    $ex = null;
    if ($id) $ex = self::ownBuilding($id); elseif ($u['role'] !== 'Landlord') fail('Only landlords can add buildings.', 403);
    $lid = $ex ? (int)$ex['landlord_id'] : (int)$u['landlord_id'];
    $name = $v->str('name', 'Building name', true, 150); $desc = $v->str('description', 'Description', false, 3000);
    $addr = $v->str('address_line', 'Street address', true, 255);
    $location = LocationData::validate($v, true);
    $city = $location['city_name']; $prov = $location['province_name'];
    $floors = $v->int('floors', 'Number of floors', true, 1, 100); $status = $v->enum('status', 'Status', ['Active', 'Inactive'], false) ?: 'Active';
    $lat = isset($b['latitude']) && $b['latitude'] !== '' && is_numeric($b['latitude']) ? round((float)$b['latitude'], 7) : null;
    $lng = isset($b['longitude']) && $b['longitude'] !== '' && is_numeric($b['longitude']) ? round((float)$b['longitude'], 7) : null;
    $amen = self::checkAmenities($v->ids('amenity_ids'), 'Building'); $remove = $v->ids('remove_photo_ids'); $primary = (int)($b['primary_photo_id'] ?? 0);
    $v->done();
    if (Db::val('SELECT 1 FROM building WHERE landlord_id = ? AND name = ? AND building_id <> ?', [$lid, $name, $id ?: 0])) fail('You already have a building with this name.', 422, ['name' => 'You already have a building with this name.']);
    $files = Upload::files('photos'); $saved = []; $del = [];
    try {
      $bid = Db::tx(function () use ($ex, $id, $lid, $name, $desc, $addr, $city, $prov, $location, $floors, $status, $lat, $lng, $amen, $remove, $files, $primary, &$saved, &$del) {
        if ($ex) {
          Db::q('UPDATE building SET name=?, description=?, address_line=?, city=?, province=?, region_code=?, province_code=?, city_code=?, barangay_code=?, floors=?, status=?, latitude=?, longitude=? WHERE building_id=?',
            [$name, $desc, $addr, $city, $prov, $location['region_code'], $location['province_code'], $location['city_code'], $location['barangay_code'], $floors, $status, $lat, $lng, $id]);
          $bid = $id;
        } else {
          Db::q('INSERT INTO building (landlord_id, name, description, address_line, city, province, region_code, province_code, city_code, barangay_code, floors, status, latitude, longitude) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
            [$lid, $name, $desc, $addr, $city, $prov, $location['region_code'], $location['province_code'], $location['city_code'], $location['barangay_code'], $floors, $status, $lat, $lng]);
          $bid = Db::id();
        }
        Db::q('DELETE FROM building_amenity WHERE building_id = ?', [$bid]);
        foreach ($amen as $a) Db::q('INSERT INTO building_amenity (building_id, amenity_id) VALUES (?,?)', [$bid, $a]);
        $del = self::applyPhotos('building_id', $bid, $remove, $files, $primary ?: null, $saved);
        return $bid;
      });
    } catch (Throwable $e) { self::cleanup($saved); throw $e; }
    foreach ($del as $f) Upload::delete($f);
    Audit::log($ex ? 'building_updated' : 'building_created', 'building', $bid, $name);
    $_GET['id'] = $bid; self::buildingDetail([]);
  }
  static function setBuildingStatus(array $b): void {
    $r = self::ownBuilding((int)($b['building_id'] ?? 0)); $s = $b['status'] ?? '';
    if (!in_array($s, ['Active', 'Inactive'], true)) fail('Invalid status.', 422);
    Db::q('UPDATE building SET status = ? WHERE building_id = ?', [$s, $r['building_id']]);
    Audit::log('building_status', 'building', (int)$r['building_id'], $s); Http::ok();
  }
  static function deleteBuilding(array $b): void {
    $r = self::ownBuilding((int)($b['building_id'] ?? 0)); $id = (int)$r['building_id'];
    if (Db::val('SELECT 1 FROM booking bk JOIN unit u ON u.unit_id = bk.unit_id WHERE u.building_id = ? LIMIT 1', [$id]))
      fail('This building has booking or rental history and cannot be deleted. Set it to Inactive to hide it instead.', 409);
    $files = array_column(Db::rows('SELECT file_name FROM property_photo WHERE building_id = ? OR unit_id IN (SELECT unit_id FROM unit WHERE building_id = ?)', [$id, $id]), 'file_name');
    Db::tx(fn() => Db::q('DELETE FROM building WHERE building_id = ?', [$id]));
    foreach ($files as $f) Upload::delete($f);
    Audit::log('building_deleted', 'building', $id, $r['name']); Http::ok();
  }

  // ---------- units ----------
  static function units(array $b): void {
    $u = Auth::user(); [$c, $p] = Scope::cond($u, 'bd.landlord_id'); $w = [$c];
    $q = trim((string)($_GET['q'] ?? '')); if ($q !== '') { $w[] = '(un.unit_number LIKE ? OR bd.name LIKE ?)'; $l = "%$q%"; array_push($p, $l, $l); }
    if (!empty($_GET['building_id'])) { $w[] = 'un.building_id = ?'; $p[] = (int)$_GET['building_id']; }
    if (in_array($_GET['status'] ?? '', ['Available', 'Occupied', 'Unavailable'], true)) { $w[] = 'un.availability_status = ?'; $p[] = $_GET['status']; }
    $rows = Db::rows("SELECT un.unit_id, un.building_id, un.unit_number, t.name AS type_name, un.monthly_rent, un.bedrooms, un.bathrooms, un.capacity, un.availability_status,
        bd.name AS building_name, CONCAT(lu.first_name, ' ', lu.last_name) AS landlord_name,
        (SELECT file_name FROM property_photo WHERE unit_id = un.unit_id ORDER BY sort_order, photo_id LIMIT 1) AS photo,
        (SELECT COUNT(*) FROM booking k WHERE k.unit_id = un.unit_id AND k.status IN ('Pending','Under Review','Information Required')) AS open_bookings
      FROM unit un JOIN unit_type t ON t.type_id = un.type_id JOIN building bd ON bd.building_id = un.building_id
      JOIN landlord_profile lp ON lp.landlord_id = bd.landlord_id JOIN users lu ON lu.user_id = lp.user_id
      WHERE " . implode(' AND ', $w) . ' ORDER BY bd.name, un.floor_number, un.unit_number', $p);
    Http::ok(['items' => $rows]);
  }
  private static function ownUnit(int $id): array {
    $u = Auth::user(); [$c, $p] = Scope::cond($u, 'bd.landlord_id');
    $r = Db::row("SELECT un.*, bd.name AS building_name, bd.landlord_id FROM unit un JOIN building bd ON bd.building_id = un.building_id WHERE un.unit_id = ? AND $c", array_merge([$id], $p));
    if (!$r) fail('Unit not found.', 404); return $r;
  }
  static function unitDetail(array $b): void {
    $r = self::ownUnit((int)($_GET['id'] ?? 0)); $id = (int)$r['unit_id'];
    $x = PublicController::unitsOf('u.unit_id = ?', [$id])[0];
    $x['building_name'] = $r['building_name']; $x['landlord_id'] = (int)$r['landlord_id'];
    $x['amenity_ids'] = array_map('intval', array_column($x['amenities'], 'amenity_id'));
    $x['duration_ids'] = array_map('intval', array_column($x['durations'], 'duration_id'));
    $x['current_rental'] = Db::row("SELECT a.agreement_id, a.status, a.start_date, a.end_date, a.monthly_rent, CONCAT(tu.first_name, ' ', tu.last_name) AS tenant_name
      FROM rental_agreement a JOIN tenant_profile tp ON tp.tenant_id = a.tenant_id JOIN users tu ON tu.user_id = tp.user_id
      WHERE a.unit_id = ? AND a.status IN ('Active','Expiring','Pending Agreement') ORDER BY a.agreement_id DESC LIMIT 1", [$id]);
    $x['bookings'] = Db::rows("SELECT k.booking_id, k.status, k.move_in_date, CONCAT(k.first_name, ' ', k.last_name) AS tenant_name FROM booking k WHERE k.unit_id = ? ORDER BY k.created_at DESC LIMIT 8", [$id]);
    Http::ok(['unit' => $x]);
  }
  static function saveUnit(array $b): void {
    $u = Auth::user(); $v = new V($b); $id = $v->int('unit_id', 'Unit', false, 1); $ex = $id ? self::ownUnit($id) : null;
    $bid = $v->int('building_id', 'Building', true, 1);
    if ($bid) { $bd = Db::row('SELECT * FROM building WHERE building_id = ?', [$bid]); if (!$bd || ($u['role'] === 'Landlord' && (int)$bd['landlord_id'] !== (int)$u['landlord_id'])) fail('Choose one of your buildings.', 422, ['building_id' => 'Choose one of your buildings.']);
      if ($ex && (int)$ex['building_id'] !== $bid) fail('A unit cannot be moved to another building.', 422); }
    if (!$ex && $u['role'] !== 'Landlord') fail('Only landlords can add units.', 403);
    $no = $v->str('unit_number', 'Unit number', true, 30); $type = $v->int('type_id', 'Unit type', true, 1);
    if ($type && !Db::val('SELECT 1 FROM unit_type WHERE type_id = ?', [$type])) $v->err['type_id'] = 'Choose a valid unit type.';
    $floor = $v->int('floor_number', 'Floor', true, 0, 100); $desc = $v->str('description', 'Description', false, 3000);
    $rent = $v->money('monthly_rent', 'Monthly rent', true, 1); $bed = $v->int('bedrooms', 'Bedrooms', true, 0, 20); $bath = $v->int('bathrooms', 'Bathrooms', true, 0, 20);
    $cap = $v->int('capacity', 'Occupancy capacity', true, 1, 30); $area = $v->money('area_sqm', 'Floor area', false, 0, 100000);
    $status = $v->enum('availability_status', 'Availability', ['Available', 'Unavailable', 'Occupied'], false);
    $amen = self::checkAmenities($v->ids('amenity_ids'), 'Unit'); $remove = $v->ids('remove_photo_ids'); $primary = (int)($b['primary_photo_id'] ?? 0);
    $durs = $v->ids('duration_ids');
    if ($durs) { $in = implode(',', array_fill(0, count($durs), '?')); $durs = array_map('intval', array_column(Db::rows("SELECT duration_id FROM rental_duration WHERE duration_id IN ($in)", $durs), 'duration_id')); }
    if (!$durs) $v->err['duration_ids'] = 'Select at least one rental duration.';
    $v->done();
    // Occupied is controlled by agreements only.
    if ($ex && $ex['availability_status'] === 'Occupied') $status = 'Occupied';
    elseif ($status === 'Occupied' || !$status) $status = $ex ? $ex['availability_status'] : 'Available';
    if (Db::val('SELECT 1 FROM unit WHERE building_id = ? AND unit_number = ? AND unit_id <> ?', [$bid, $no, $id ?: 0])) fail('This unit number already exists in the building.', 422, ['unit_number' => 'This unit number already exists in the building.']);
    $files = Upload::files('photos'); $saved = []; $del = [];
    try {
      $uid = Db::tx(function () use ($ex, $id, $bid, $no, $type, $floor, $desc, $rent, $bed, $bath, $cap, $area, $status, $amen, $durs, $remove, $files, $primary, &$saved, &$del) {
        if ($ex) { Db::q('UPDATE unit SET unit_number=?, type_id=?, floor_number=?, description=?, monthly_rent=?, bedrooms=?, bathrooms=?, capacity=?, area_sqm=?, availability_status=? WHERE unit_id=?', [$no, $type, $floor, $desc, $rent, $bed, $bath, $cap, $area, $status, $id]); $uid = $id; }
        else { Db::q('INSERT INTO unit (building_id, unit_number, type_id, floor_number, description, monthly_rent, bedrooms, bathrooms, capacity, area_sqm, availability_status) VALUES (?,?,?,?,?,?,?,?,?,?,?)', [$bid, $no, $type, $floor, $desc, $rent, $bed, $bath, $cap, $area, $status]); $uid = Db::id(); }
        Db::q('DELETE FROM unit_amenity WHERE unit_id = ?', [$uid]); foreach ($amen as $a) Db::q('INSERT INTO unit_amenity (unit_id, amenity_id) VALUES (?,?)', [$uid, $a]);
        Db::q('DELETE FROM unit_rental_duration WHERE unit_id = ?', [$uid]); foreach ($durs as $d) Db::q('INSERT INTO unit_rental_duration (unit_id, duration_id) VALUES (?,?)', [$uid, $d]);
        $del = self::applyPhotos('unit_id', $uid, $remove, $files, $primary ?: null, $saved);
        return $uid;
      });
    } catch (Throwable $e) { self::cleanup($saved); throw $e; }
    foreach ($del as $f) Upload::delete($f);
    Audit::log($ex ? 'unit_updated' : 'unit_created', 'unit', $uid, $no);
    $_GET['id'] = $uid; self::unitDetail([]);
  }
  static function setUnitStatus(array $b): void {
    $r = self::ownUnit((int)($b['unit_id'] ?? 0)); $s = $b['status'] ?? '';
    if (!in_array($s, ['Available', 'Unavailable'], true)) fail('Invalid status.', 422);
    if ($r['availability_status'] === 'Occupied') fail('This unit is occupied. Its status changes when the rental agreement ends.', 409);
    Db::q('UPDATE unit SET availability_status = ? WHERE unit_id = ?', [$s, $r['unit_id']]); Audit::log('unit_status', 'unit', (int)$r['unit_id'], $s); Http::ok();
  }
  static function deleteUnit(array $b): void {
    $r = self::ownUnit((int)($b['unit_id'] ?? 0)); $id = (int)$r['unit_id'];
    if (Db::val('SELECT 1 FROM booking WHERE unit_id = ? LIMIT 1', [$id])) fail('This unit has booking or rental history and cannot be deleted. Mark it Unavailable instead.', 409);
    $files = array_column(Db::rows('SELECT file_name FROM property_photo WHERE unit_id = ?', [$id]), 'file_name');
    Db::tx(fn() => Db::q('DELETE FROM unit WHERE unit_id = ?', [$id])); foreach ($files as $f) Upload::delete($f);
    Audit::log('unit_deleted', 'unit', $id, $r['unit_number']); Http::ok();
  }
}
