<?php
// Public (no login) endpoints: listings, property details, photos and reference data.
class PublicController {
  private static function visibleBuildingSql(): string {
    return "b.status = 'Active' AND lu.account_status = 'Active' AND lp.verification_status = 'Verified'";
  }
  const JOIN_LL = 'JOIN landlord_profile lp ON lp.landlord_id = b.landlord_id JOIN users lu ON lu.user_id = lp.user_id';

  static function meta(array $b): void {
    Http::ok([
      'unit_types' => Db::rows('SELECT type_id, name FROM unit_type ORDER BY type_id'),
      'durations' => Db::rows('SELECT duration_id, label, months, is_custom FROM rental_duration ORDER BY duration_id'),
      'amenities' => Db::rows('SELECT amenity_id, name, applies_to FROM amenity ORDER BY name'),
      'stats' => ['buildings' => (int)Db::val("SELECT COUNT(*) FROM building b " . self::JOIN_LL . " WHERE " . self::visibleBuildingSql()),
                  'available_units' => (int)Db::val("SELECT COUNT(*) FROM unit u JOIN building b ON b.building_id = u.building_id " . self::JOIN_LL . " WHERE u.availability_status = 'Available' AND " . self::visibleBuildingSql())],
    ]);
  }

  static function locations(array $b): void {
    $level = (string)($_GET['level'] ?? '');
    if ($level === 'match') {
      Http::ok(['match' => LocationData::match((string)($_GET['city'] ?? ''), (string)($_GET['province'] ?? ''))]);
    }
    $parent = (string)($_GET['parent'] ?? '');
    Http::ok(['items' => LocationData::options($level, $parent)]);
  }

  static function listings(array $b): void {
    $g = $_GET; $w = [self::visibleBuildingSql(), "u.availability_status <> 'Unavailable'"]; $p = [];
    $q = trim((string)($g['q'] ?? ''));
    if ($q !== '') { $w[] = '(b.name LIKE ? OR b.address_line LIKE ? OR b.city LIKE ?)'; $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $q) . '%'; array_push($p, $like, $like, $like); }
    if (isset($g['min']) && is_numeric($g['min'])) { $w[] = 'u.monthly_rent >= ?'; $p[] = (float)$g['min']; }
    if (isset($g['max']) && is_numeric($g['max']) && (float)$g['max'] > 0) { $w[] = 'u.monthly_rent <= ?'; $p[] = (float)$g['max']; }
    if (!empty($g['type']) && is_numeric($g['type'])) { $w[] = 'u.type_id = ?'; $p[] = (int)$g['type']; }
    if (in_array($g['availability'] ?? '', ['Available', 'Occupied'], true)) { $w[] = 'u.availability_status = ?'; $p[] = $g['availability']; }
    $order = ['price_asc' => 'min_rent ASC', 'price_desc' => 'min_rent DESC', 'name' => 'b.name ASC', 'newest' => 'b.created_at DESC'][$g['sort'] ?? 'newest'] ?? 'b.created_at DESC';
    $rows = Db::rows("SELECT b.building_id, b.name, b.description, b.address_line, b.city, b.province, b.region_code, b.province_code, b.city_code, b.barangay_code, b.floors,
        COUNT(u.unit_id) AS unit_count, SUM(u.availability_status = 'Available') AS available_count, MIN(u.monthly_rent) AS min_rent, MAX(u.monthly_rent) AS max_rent,
        GROUP_CONCAT(DISTINCT t.name ORDER BY t.type_id SEPARATOR ', ') AS types,
        (SELECT file_name FROM property_photo WHERE building_id = b.building_id ORDER BY sort_order, photo_id LIMIT 1) AS photo
      FROM building b " . self::JOIN_LL . " JOIN unit u ON u.building_id = b.building_id JOIN unit_type t ON t.type_id = u.type_id
      WHERE " . implode(' AND ', $w) . " GROUP BY b.building_id ORDER BY $order, b.building_id", $p);
    foreach ($rows as &$r) { $r['unit_count'] = (int)$r['unit_count']; $r['available_count'] = (int)$r['available_count']; $r['location'] = LocationData::labels($r); }
    Http::ok(['items' => $rows]);
  }

  static function building(array $b): void {
    $id = (int)($_GET['id'] ?? 0);
    $bd = Db::row("SELECT b.building_id, b.name, b.description, b.address_line, b.city, b.province, b.region_code, b.province_code, b.city_code, b.barangay_code, b.latitude, b.longitude, b.floors,
        lu.first_name AS landlord_first, lu.last_name AS landlord_last, lu.contact_number AS landlord_contact, lu.email AS landlord_email, lp.landlord_id
      FROM building b " . self::JOIN_LL . " WHERE b.building_id = ? AND " . self::visibleBuildingSql(), [$id]);
    if (!$bd) fail('This property is not available.', 404);
    $bd['location'] = LocationData::labels($bd);
    $bd['photos'] = Db::rows('SELECT photo_id, file_name, caption FROM property_photo WHERE building_id = ? ORDER BY sort_order, photo_id', [$id]);
    $bd['amenities'] = Db::rows('SELECT a.amenity_id, a.name FROM building_amenity ba JOIN amenity a ON a.amenity_id = ba.amenity_id WHERE ba.building_id = ? ORDER BY a.name', [$id]);
    $bd['units'] = self::unitsOf("u.building_id = ? AND u.availability_status <> 'Unavailable'", [$id]);
    Http::ok(['building' => $bd]);
  }

  static function unit(array $b): void {
    $id = (int)($_GET['id'] ?? 0);
    $u = self::unitsOf('u.unit_id = ?', [$id]);
    if (!$u) fail('Unit not found.', 404);
    $x = $u[0];
    $bd = Db::row("SELECT b.building_id, b.name AS building_name, b.address_line, b.city, b.province, b.region_code, b.province_code, b.city_code, b.barangay_code FROM building b " . self::JOIN_LL . " WHERE b.building_id = ? AND " . self::visibleBuildingSql(), [$x['building_id']]);
    if (!$bd) fail('This unit is not available.', 404);
    $bd['location'] = LocationData::labels($bd);
    Http::ok(['unit' => $x + $bd]);
  }

  // Units with their photos, amenities and offered durations (shared by building details and booking).
  static function unitsOf(string $where, array $p): array {
    $rows = Db::rows("SELECT u.unit_id, u.building_id, u.unit_number, u.type_id, t.name AS type_name, u.floor_number, u.description, u.monthly_rent, u.bedrooms, u.bathrooms,
        u.capacity, u.area_sqm, u.availability_status,
        (SELECT MAX(a.end_date) FROM rental_agreement a WHERE a.unit_id = u.unit_id AND a.status IN ('Active','Expiring')) AS occupied_until
      FROM unit u JOIN unit_type t ON t.type_id = u.type_id WHERE $where ORDER BY u.floor_number, u.unit_number", $p);
    foreach ($rows as &$r) {
      $uid = (int)$r['unit_id'];
      $r['photos'] = Db::rows('SELECT photo_id, file_name, caption FROM property_photo WHERE unit_id = ? ORDER BY sort_order, photo_id', [$uid]);
      $r['amenities'] = Db::rows('SELECT a.amenity_id, a.name FROM unit_amenity ua JOIN amenity a ON a.amenity_id = ua.amenity_id WHERE ua.unit_id = ? ORDER BY a.name', [$uid]);
      $r['durations'] = Db::rows('SELECT d.duration_id, d.label, d.months, d.is_custom FROM unit_rental_duration x JOIN rental_duration d ON d.duration_id = x.duration_id WHERE x.unit_id = ? ORDER BY d.duration_id', [$uid]);
    }
    return $rows;
  }

  static function photo(array $b): void {
    $f = (string)($_GET['f'] ?? '');
    if (!preg_match('/^[A-Za-z0-9._-]+$/', $f) || strpos($f, '..') !== false) fail('Not found.', 404);
    header('Cache-Control: public, max-age=86400');
    Upload::serve(PHOTO_DIR . '/' . $f, $f);
  }
}
