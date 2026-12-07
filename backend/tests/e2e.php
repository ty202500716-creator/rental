<?php
/**
 * End-to-end API test. Runs the real workflows against a running backend and a freshly imported rent.sql.
 *   php backend/tests/e2e.php [http://localhost:8000/index.php]
 * Needs the PHP curl extension. It CREATES test records (tenant, landlord, booking, agreement, payments, photos),
 * so re-import rent.sql afterwards if you want a clean demo database.
 */
$BASE = $argv[1] ?? 'http://localhost:8000/index.php';
$pass = 0; $fail = 0;
function t(string $name, bool $ok, string $detail = ''): void { global $pass, $fail; if ($ok) { $pass++; echo "  PASS  $name\n"; } else { $fail++; echo "  FAIL  $name" . ($detail ? "  -> $detail" : '') . "\n"; } }
function section(string $s): void { echo "\n== $s ==\n"; }
const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

class Client {
  public $jar; public $base;
  function __construct($base) { $this->base = $base; $this->jar = tempnam(sys_get_temp_dir(), 'ars'); }
  function req(string $method, string $route, array $data = [], array $files = []): array {
    $url = $this->base . '?r=' . $route; $ch = curl_init();
    if ($method === 'GET' && $data) $url .= '&' . http_build_query($data);
    curl_setopt_array($ch, [CURLOPT_URL => $url, CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $this->jar, CURLOPT_COOKIEFILE => $this->jar, CURLOPT_HTTPHEADER => ['X-Requested-With: ARS'], CURLOPT_HEADER => true]);
    if ($method === 'POST') {
      $post = [];
      foreach ($data as $k => $v) { if (is_array($v)) foreach ($v as $i => $x) $post["{$k}[$i]"] = $x; else $post[$k] = $v; }
      foreach ($files as $k => $path) {
        if (is_array($path)) foreach ($path as $i => $p) $post["{$k}[$i]"] = new CURLFile($p, mime_content_type($p), basename($p)); else $post[$k] = new CURLFile($path, mime_content_type($path), basename($path));
      }
      curl_setopt($ch, CURLOPT_POST, true); curl_setopt($ch, CURLOPT_POSTFIELDS, $post);
    }
    $raw = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); $hs = curl_getinfo($ch, CURLINFO_HEADER_SIZE); curl_close($ch);
    $body = substr((string)$raw, $hs); $json = json_decode($body, true);
    return ['code' => $code, 'json' => $json, 'body' => $body, 'headers' => substr((string)$raw, 0, $hs)];
  }
  function get($r, $d = []) { return $this->req('GET', $r, $d); }
  function post($r, $d = [], $f = []) { return $this->req('POST', $r, $d, $f); }
}
function tmpfile_png(): string { $p = tempnam(sys_get_temp_dir(), 'png') . '.png'; file_put_contents($p, base64_decode(PNG)); return $p; }
function tmpfile_txt(): string { $p = tempnam(sys_get_temp_dir(), 'txt') . '.txt'; file_put_contents($p, 'not an image'); return $p; }
$png = tmpfile_png(); $rand = substr(md5((string)microtime(true)), 0, 6);
$location = ['region_code' => '100000000', 'province_code' => '103500000', 'city_code' => '103504000', 'barangay_code' => '103504016'];
$anon = new Client($BASE);

section('Public site (no login)');
$r = $anon->get('public/meta'); t('meta loads', $r['code'] === 200 && !empty($r['json']['unit_types']), (string)$r['code']);
$r = $anon->get('public/listings'); $items = $r['json']['items'] ?? [];
t('listings come from the database (3+ buildings)', count($items) >= 3, 'got ' . count($items));
t('each listing has a photo and a price', !array_filter($items, fn($b) => empty($b['photo']) || !$b['min_rent']));
$r = $anon->get('public/listings', ['q' => 'Dela Cruz']); t('search by name', count($r['json']['items'] ?? []) === 1);
$r = $anon->get('public/listings', ['min' => 9000, 'max' => 20000, 'sort' => 'price_desc']); t('price filter + sort', !empty($r['json']['items']));
$r = $anon->get('public/building', ['id' => $items[0]['building_id']]); $bd = $r['json']['building'] ?? [];
t('building details with units, photos, durations', !empty($bd['units']) && !empty($bd['photos']) && !empty($bd['units'][0]['durations']));
$ph = $anon->get('public/photo', ['f' => $bd['photos'][0]['file_name']]); t('photo is served WITHOUT login (image/*)', $ph['code'] === 200 && stripos($ph['headers'], 'image/') !== false);
$r = $anon->get('public/photo', ['f' => '../config/config.php']); t('photo route blocks path traversal', $r['code'] === 404);
$r = $anon->get('dashboard'); t('dashboard requires login', $r['code'] === 401);

section('Seeded accounts');
$admin = new Client($BASE); $r = $admin->post('auth/login', ['identifier' => 'admin@ars.test', 'password' => 'Admin@12345']); t('admin login', ($r['json']['user']['role'] ?? '') === 'Admin', json_encode($r['json']));
$l1 = new Client($BASE); $r = $l1->post('auth/login', ['identifier' => 'maria.santos@ars.test', 'password' => 'Landlord@123']); t('landlord 1 login (email)', ($r['json']['user']['landlord_approved'] ?? false) === true, json_encode($r['json']));
$l2 = new Client($BASE); $r = $l2->post('auth/login', ['identifier' => 'roberto.delacruz', 'password' => 'Landlord@456']); t('landlord 2 login (username)', ($r['json']['user']['landlord_approved'] ?? false) === true);
$r = $l1->get('buildings'); $b1 = $r['json']['items'] ?? []; t('landlord 1 sees only own buildings (2)', count($b1) === 2 && !array_filter($b1, fn($x) => $x['landlord_name'] !== 'Maria Santos'));
$r = $l2->get('buildings'); t('landlord 2 sees only own buildings (1)', count($r['json']['items'] ?? []) === 1);
$r = $admin->get('landlord-applications', ['status' => 'Approved']); t('seeded landlords appear as Approved (not pending)', count($r['json']['items'] ?? []) >= 2);
$r = $admin->get('dashboard'); $cards = array_column($r['json']['cards'] ?? [], 'value', 'key'); t('admin dashboard statistics', ($cards['buildings'] ?? 0) >= 3 && ($cards['units'] ?? 0) >= 12 && ($cards['pending_approvals'] ?? -1) == 0, json_encode($cards));
$r = $admin->post('auth/login', ['identifier' => 'admin', 'password' => 'wrong']); t('wrong password rejected', $r['code'] === 401);

section('Tenant registration (automatic activation)');
$tn = new Client($BASE); $email = "tenant.$rand@ars.test";
$r = $tn->post('auth/register', ['role' => 'Tenant', 'first_name' => 'Test', 'last_name' => 'Tenant', 'username' => "tenant$rand", 'email' => $email, 'contact_number' => '09170000000', 'password' => 'Passw0rd!', 'confirm_password' => 'Passw0rd!']);
t('tenant registers and is logged in immediately', ($r['json']['logged_in'] ?? false) === true && ($r['json']['user']['account_status'] ?? '') === 'Active', json_encode($r['json']));
$r = $tn->get('auth/me'); t('tenant session works', ($r['json']['user']['role'] ?? '') === 'Tenant');
$r = $tn->post('auth/register', ['role' => 'Tenant', 'first_name' => 'X', 'last_name' => 'Y', 'username' => "other$rand", 'email' => $email, 'contact_number' => '09170000000', 'password' => 'Passw0rd!', 'confirm_password' => 'Passw0rd!']);
t('duplicate email rejected with field error', $r['code'] === 422 && isset($r['json']['errors']['email']));
$r = $tn->get('users'); t('tenant cannot use admin API', $r['code'] === 403);
$r = $tn->post('buildings/save', ['name' => 'Hack']); t('tenant cannot create buildings', $r['code'] === 403);

section('Landlord registration and admin approval workflow');
$ll = new Client($BASE); $lemail = "landlord.$rand@ars.test";
$r = $ll->post('auth/register', $location + ['role' => 'Landlord', 'first_name' => 'New', 'last_name' => 'Owner', 'username' => "owner$rand", 'email' => $lemail, 'contact_number' => '09171112222', 'address' => 'Test street', 'id_type' => 'UMID', 'id_number' => '123-456', 'password' => 'Passw0rd!', 'confirm_password' => 'Passw0rd!'], ['id_file' => $png]);
t('landlord registers as Pending (no auto approval)', ($r['json']['logged_in'] ?? true) === false && $r['code'] === 200, json_encode($r['json']));
$r = $ll->post('auth/register', $location + ['role' => 'Landlord', 'first_name' => 'No', 'last_name' => 'Id', 'username' => "noid$rand", 'email' => "noid$rand@ars.test", 'contact_number' => '09171112222', 'address' => 'x', 'id_type' => 'UMID', 'id_number' => '1', 'password' => 'Passw0rd!', 'confirm_password' => 'Passw0rd!']);
t('landlord registration requires an ID document', $r['code'] === 422 && isset($r['json']['errors']['id_file']));
$r = $ll->post('auth/login', ['identifier' => $lemail, 'password' => 'Passw0rd!']); t('pending landlord can log in (limited)', ($r['json']['user']['landlord_approved'] ?? true) === false);
$r = $ll->get('buildings'); t('pending landlord blocked from property management (backend)', $r['code'] === 403 && ($r['json']['code'] ?? '') === 'landlord_not_approved');
$r = $ll->post('buildings/save', ['name' => 'Sneaky', 'address_line' => 'x', 'city' => 'x', 'province' => 'x', 'floors' => 1]); t('pending landlord cannot create building', $r['code'] === 403);
$r = $admin->get('landlord-applications', ['status' => 'Pending']); $app = null; foreach ($r['json']['items'] ?? [] as $a) if ($a['email'] === $lemail) $app = $a;
t('application visible to admin in Pending', $app !== null); $aid = $app['application_id'] ?? 0;
$r = $admin->get('landlord-applications/detail', ['id' => $aid]); t('admin sees documents and history', !empty($r['json']['user']['documents']) && !empty($r['json']['user']['history']));
$doc = $r['json']['user']['documents'][0]['document_id'] ?? 0; $d = $admin->get('file', ['kind' => 'doc', 'id' => $doc]); t('admin can open the ID document', $d['code'] === 200);
$d = $l1->get('file', ['kind' => 'doc', 'id' => $doc]); t('other landlord cannot open that ID document', $d['code'] === 403);
$r = $tn->post('landlord-applications/decide', ['application_id' => $aid, 'action' => 'approve']); t('tenant cannot approve landlords', $r['code'] === 403);
$r = $ll->post('landlord-applications/decide', ['application_id' => $aid, 'action' => 'approve']); t('landlord cannot approve themselves', $r['code'] === 403);
$r = $admin->post('landlord-applications/decide', ['application_id' => $aid, 'action' => 'request_info']); t('reason is required to request information', $r['code'] === 422);
$r = $admin->post('landlord-applications/decide', ['application_id' => $aid, 'action' => 'request_info', 'reason' => 'ID photo is blurry, please re-upload']); t('admin requests information', ($r['json']['user']['application']['status'] ?? '') === 'Information Required', json_encode($r['json']));
$r = $ll->get('application/me'); t('landlord sees the request', ($r['json']['application']['status'] ?? '') === 'Information Required');
$r = $ll->post('application/resubmit', $location + ['id_type' => 'UMID', 'id_number' => '123-456', 'address' => 'Test street 2', 'contact_number' => '09171112222', 'note' => 'new photo'], ['id_file' => $png]); t('landlord resubmits corrected information', $r['code'] === 200, json_encode($r['json']));
$r = $admin->get('landlord-applications/detail', ['id' => $aid]); t('application returns to Pending for re-review', ($r['json']['user']['application']['status'] ?? '') === 'Pending');
$r = $admin->post('landlord-applications/decide', ['application_id' => $aid, 'action' => 'approve']); $u = $r['json']['user'] ?? [];
t('admin approves: Verified + Active + approving admin recorded', ($u['verification_status'] ?? '') === 'Verified' && ($u['account_status'] ?? '') === 'Active' && !empty($u['application']['reviewer']), json_encode($r['json']));
$r = $ll->get('auth/me'); t('landlord now approved', ($r['json']['user']['landlord_approved'] ?? false) === true);
$r = $ll->get('buildings'); t('approved landlord can manage properties', $r['code'] === 200);
$r = $admin->post('landlord-applications/decide', ['application_id' => $aid, 'action' => 'approve']); t('invalid status transition is rejected', $r['code'] === 409);

section('Photo upload, replace and display');
$r = $ll->post('buildings/save', $location + ['name' => "Test Tower $rand", 'description' => 'Test', 'address_line' => '1 Test St', 'city' => 'Iligan City', 'province' => 'Lanao del Norte', 'floors' => 3, 'status' => 'Active', 'amenity_ids' => [1, 2]], ['photos' => [$png]]);
$nb = $r['json']['building'] ?? []; t('landlord adds building with a photo', !empty($nb['building_id']) && count($nb['photos'] ?? []) === 1, json_encode($r['json']));
$f1 = $nb['photos'][0]['file_name'] ?? ''; $p = $anon->get('public/photo', ['f' => $f1]); t('uploaded photo is displayable publicly', $p['code'] === 200);
$bad = tmpfile_txt(); $r = $ll->post('buildings/save', ['building_id' => $nb['building_id']] + $location + ['name' => "Test Tower $rand", 'address_line' => '1 Test St', 'city' => 'Iligan City', 'province' => 'LDN', 'floors' => 3], ['photos' => [$bad]]);
t('invalid file type is rejected with a clear message', $r['code'] === 422, $r['json']['error'] ?? '');
$r = $ll->post('buildings/save', ['building_id' => $nb['building_id']] + $location + ['name' => "Test Tower $rand", 'address_line' => '1 Test St', 'city' => 'Iligan City', 'province' => 'LDN', 'floors' => 3, 'remove_photo_ids' => [$nb['photos'][0]['photo_id']]], ['photos' => [$png]]);
$nb2 = $r['json']['building'] ?? []; $f2 = $nb2['photos'][0]['file_name'] ?? '';
t('photo replaced (new file saved, old row removed)', count($nb2['photos'] ?? []) === 1 && $f2 !== $f1 && $f2 !== '');
$p = $anon->get('public/photo', ['f' => $f1]); t('replaced photo file deleted from disk', $p['code'] === 404); $p = $anon->get('public/photo', ['f' => $f2]); t('new photo displays', $p['code'] === 200);
$r = $ll->post('units/save', ['building_id' => $nb['building_id'], 'unit_number' => 'T1', 'type_id' => 2, 'floor_number' => 1, 'monthly_rent' => 7000, 'bedrooms' => 1, 'bathrooms' => 1, 'capacity' => 2, 'availability_status' => 'Available', 'duration_ids' => [1, 4, 6], 'amenity_ids' => [11]], ['photos' => [$png]]);
$nu = $r['json']['unit'] ?? []; t('landlord adds unit with photo, price and durations', !empty($nu['unit_id']) && count($nu['photos']) === 1 && count($nu['durations']) === 3, json_encode($r['json']));
$r = $anon->get('public/listings', ['q' => "Test Tower $rand"]); t('new building + unit appear on the public homepage listing', count($r['json']['items'] ?? []) === 1);
$r = $l1->post('units/save', ['unit_id' => $nu['unit_id'], 'building_id' => $nb['building_id'], 'unit_number' => 'T1', 'type_id' => 2, 'floor_number' => 1, 'monthly_rent' => 1, 'bedrooms' => 1, 'bathrooms' => 1, 'capacity' => 2, 'duration_ids' => [1]]);
t("landlord 1 cannot modify landlord's new unit", $r['code'] === 404);
$r = $l2->get('buildings/detail', ['id' => $b1[0]['building_id']]); t("landlord 2 cannot read landlord 1's building", $r['code'] === 404);

section('Booking -> correct landlord only');
$unit = 3; $off = rand(5, 3000); $in = date('Y-m-d', strtotime("+$off days")); $in2 = date('Y-m-d', strtotime("+" . ($off + 60) . " days"));
$form = ['unit_id' => $unit, 'first_name' => 'Test', 'last_name' => 'Tenant', 'contact_number' => '09170000000', 'move_in_date' => $in, 'duration_id' => 4, 'occupants' => 2, 'id_type' => 'UMID', 'id_number' => 'ABC123'];
$r = $tn->post('bookings/create', array_diff_key($form, ['id_type' => 1]) ); t('booking requires ID details', $r['code'] === 422);
$r = $tn->post('bookings/create', ['occupants' => 9] + $form, ['id_file' => $png]); t('occupants above capacity rejected', $r['code'] === 422 && isset($r['json']['errors']['occupants']));
$r = $tn->post('bookings/create', ['duration_id' => 6] + $form, ['id_file' => $png]); t('custom duration requires months', $r['code'] === 422 && isset($r['json']['errors']['custom_months']));
$r = $tn->post('bookings/create', ['monthly_rent_snapshot' => 1, 'monthly_rent' => 1] + $form, ['id_file' => $png]); $bk = $r['json']['booking_id'] ?? 0;
t('tenant submits booking', $bk > 0, json_encode($r['json']));
$r = $tn->get('bookings/detail', ['id' => $bk]); $B = $r['json']['booking'] ?? []; t('rent snapshot comes from the server (not the request)', (float)($B['monthly_rent_snapshot'] ?? 0) === 12000.0, (string)($B['monthly_rent_snapshot'] ?? ''));
t('booking status Pending; unit NOT marked occupied', ($B['status'] ?? '') === 'Pending' && ($B['availability_status'] ?? '') !== 'Occupied');
$r = $l1->get('bookings'); t('responsible landlord (1) receives the booking', in_array($bk, array_column($r['json']['items'] ?? [], 'booking_id')));
$r = $l2->get('bookings'); t('unrelated landlord (2) does NOT see it', !in_array($bk, array_column($r['json']['items'] ?? [], 'booking_id')));
$r = $l2->get('bookings/detail', ['id' => $bk]); t('unrelated landlord cannot open it by id', $r['code'] === 404);
$r = $l2->post('bookings/decide', ['booking_id' => $bk, 'action' => 'approve']); t('unrelated landlord cannot approve it', $r['code'] === 404);
$r = $tn->post('bookings/decide', ['booking_id' => $bk, 'action' => 'approve']); t('tenant cannot approve own booking', $r['code'] === 403);
$r = $l1->get('notifications'); t('landlord was notified', !empty(array_filter($r['json']['items'] ?? [], fn($n) => $n['type'] === 'booking_submitted')));
$tn2 = new Client($BASE); $tn2->post('auth/register', ['role' => 'Tenant', 'first_name' => 'Second', 'last_name' => 'Tenant', 'username' => "tenantb$rand", 'email' => "tenantb$rand@ars.test", 'contact_number' => '09170000001', 'password' => 'Passw0rd!', 'confirm_password' => 'Passw0rd!']);
$r = $tn2->post('bookings/create', ['move_in_date' => date('Y-m-d', strtotime("+" . ($off + 30) . " days"))] + $form, ['id_file' => $png]); $bk2 = $r['json']['booking_id'] ?? 0; t('second tenant may also apply (pending, overlapping)', $bk2 > 0);
$r = $tn->post('bookings/create', $form, ['id_file' => $png]); t('same tenant cannot double-submit the same unit', $r['code'] === 409);
$r = $l1->post('bookings/decide', ['booking_id' => $bk, 'action' => 'request_info', 'reason' => 'Please confirm your employer']); t('landlord requests information', ($r['json']['booking']['status'] ?? '') === 'Information Required');
$r = $tn->post('bookings/resubmit', ['booking_id' => $bk, 'contact_number' => '09170000000', 'move_in_date' => $in, 'duration_id' => 4, 'occupants' => 2, 'id_type' => 'UMID', 'id_number' => 'ABC123', 'note' => 'Employed at X']); t('tenant updates and resubmits', ($r['json']['booking']['status'] ?? '') === 'Pending', json_encode($r['json']));
$r = $l1->post('bookings/decide', ['booking_id' => $bk, 'action' => 'approve']); t('landlord approves booking', ($r['json']['booking']['status'] ?? '') === 'Approved', json_encode($r['json']));
$r = $l1->post('bookings/decide', ['booking_id' => $bk2, 'action' => 'approve']); t('CONFLICTING booking cannot be approved (double booking blocked)', $r['code'] === 409, json_encode($r['json']));
$r = $l1->post('bookings/decide', ['booking_id' => $bk2, 'action' => 'reject']); t('rejection requires a reason', $r['code'] === 422);
$r = $l1->post('bookings/decide', ['booking_id' => $bk2, 'action' => 'reject', 'reason' => 'Dates no longer available']); t('landlord rejects the conflicting booking', ($r['json']['booking']['status'] ?? '') === 'Rejected');
$r = $tn2->post('bookings/create', ['move_in_date' => date('Y-m-d', strtotime("+" . ($off + 20) . " days"))] + $form, ['id_file' => $png]); t('new overlapping application blocked at submission', $r['code'] === 409);

section('Rental agreement -> activation -> automatic billing');
$r = $l1->post('agreements/create', ['booking_id' => $bk, 'monthly_rent' => 1, 'security_deposit' => 12000, 'advance_months' => 1, 'due_day' => 5]); $ag = $r['json']['agreement'] ?? [];
t('agreement created; rent copied from booking snapshot, ignoring request', (float)($ag['monthly_rent'] ?? 0) === 12000.0 && ($ag['status'] ?? '') === 'Pending Agreement', json_encode($r['json']));
$aid2 = $ag['agreement_id'] ?? 0;
$r = $tn->get('notifications'); t('tenant is notified when the agreement is sent', !empty(array_filter($r['json']['items'] ?? [], fn($n) => $n['type'] === 'agreement_ready')));
$r = $l1->get('agreements', ['status' => 'Pending']); t('landlord can filter newly sent agreements as Pending', in_array($aid2, array_column($r['json']['items'] ?? [], 'agreement_id')));
$r = $l1->post('agreements/activate', ['agreement_id' => $aid2]); t('cannot activate before the tenant accepts', $r['code'] === 409);
$r = $tn->post('agreements/accept', ['agreement_id' => $aid2]); $ag = $r['json']['agreement'] ?? [];
t('tenant acceptance immediately activates agreement and records timestamps', ($ag['status'] ?? '') === 'Active' && !empty($ag['tenant_accepted_at']) && !empty($ag['activated_at']), json_encode($r['json']));
$types = array_count_values(array_column($ag['bills'] ?? [], 'bill_type')); t('acceptance generates deposit, advance rent and first monthly bill', ($types['Security Deposit'] ?? 0) === 1 && ($types['Advance Rent'] ?? 0) === 1 && ($types['Monthly Rent'] ?? 0) >= 1, json_encode($types));
$r = $tn->post('agreements/accept', ['agreement_id' => $aid2]); t('duplicate acceptance is blocked', $r['code'] === 409);
$r = $l2->post('agreements/activate', ['agreement_id' => $aid2]); t('other landlord cannot activate', $r['code'] === 404);
$r = $l1->post('agreements/activate', ['agreement_id' => $aid2]); t('landlord cannot activate an already active agreement', $r['code'] === 409);
$r = $l1->get('agreements/detail', ['id' => $aid2]); t('landlord sees Active status without an activation action', ($r['json']['agreement']['status'] ?? '') === 'Active' && !in_array('activate', $r['json']['agreement']['actions'] ?? [], true));
$r = $admin->get('units/detail', ['id' => $unit]); t('unit is now Occupied', ($r['json']['unit']['availability_status'] ?? '') === 'Occupied');
$r = $tn->get('bookings/detail', ['id' => $bk]); t('booking status is Converted to Rental', ($r['json']['booking']['status'] ?? '') === 'Converted to Rental');
$r = $l1->get('notifications'); t('landlord is notified of acceptance and automatic activation', !empty(array_filter($r['json']['items'] ?? [], fn($n) => $n['type'] === 'agreement_accepted')));
$r = $tn->get('notifications'); t('tenant is notified that the rental is active', !empty(array_filter($r['json']['items'] ?? [], fn($n) => $n['type'] === 'rental_active')));
require_once __DIR__ . '/../src/bootstrap.php';
$before = (int)Db::val('SELECT COUNT(*) FROM rental_bill WHERE agreement_id = ?', [$aid2]); Billing::generateRecurring(); Billing::generateRecurring(); $after = (int)Db::val('SELECT COUNT(*) FROM rental_bill WHERE agreement_id = ?', [$aid2]);
t('running the generator repeatedly creates NO duplicate bills', $before === $after, "$before vs $after");
$r = $tn->get('bills'); $rent = null; foreach ($r['json']['items'] ?? [] as $b) if ($b['bill_type'] === 'Monthly Rent' && (int)$b['agreement_id'] === $aid2) $rent = $b; t('tenant sees the bills', $rent !== null);
$r = $l1->get('bills'); t('landlord sees the same bills', in_array($rent['bill_id'] ?? 0, array_column($r['json']['items'] ?? [], 'bill_id')));
$r = $l2->get('bills'); t('other landlord does not see them', !in_array($rent['bill_id'] ?? 0, array_column($r['json']['items'] ?? [], 'bill_id')));

section('Payments: partial payment, verification, rejection, receipts');
$bill = $rent['bill_id'] ?? 0; $key = bin2hex(random_bytes(8));
$r = $tn->post('payments/submit', ['bill_id' => $bill, 'amount' => 999999, 'method' => 'GCash', 'reference_number' => "R$rand", 'paid_on' => date('Y-m-d'), 'idempotency_key' => bin2hex(random_bytes(8))], ['proof' => $png]); t('overpayment is rejected by the backend', $r['code'] === 422);
$r = $tn->post('payments/submit', ['bill_id' => $bill, 'amount' => 2000, 'method' => 'GCash', 'paid_on' => date('Y-m-d'), 'idempotency_key' => bin2hex(random_bytes(8))], ['proof' => $png]); t('GCash payment requires a reference number', $r['code'] === 422);
$r = $tn->post('payments/submit', ['bill_id' => $bill, 'amount' => 2000, 'method' => 'GCash', 'reference_number' => "R$rand", 'paid_on' => date('Y-m-d'), 'idempotency_key' => $key], ['proof' => $png]); $pay = $r['json']['payment_id'] ?? 0; t('tenant submits a partial payment of 2,000', $pay > 0, json_encode($r['json']));
$r = $tn->post('payments/submit', ['bill_id' => $bill, 'amount' => 2000, 'method' => 'GCash', 'reference_number' => "R$rand", 'paid_on' => date('Y-m-d'), 'idempotency_key' => $key], ['proof' => $png]); t('double-clicked duplicate submission creates no second payment', ($r['json']['duplicate'] ?? false) === true && ($r['json']['payment_id'] ?? 0) === $pay);
$r = $tn->post('payments/submit', ['bill_id' => $bill, 'amount' => 500, 'method' => 'GCash', 'reference_number' => "R$rand", 'paid_on' => date('Y-m-d'), 'idempotency_key' => bin2hex(random_bytes(8))], ['proof' => $png]); t('same reference number cannot be reused on the bill', $r['code'] === 409);
$r = $tn->get('bills/detail', ['id' => $bill]); t('bill unchanged while payment is pending verification', (float)$r['json']['bill']['amount_paid'] === 0.0 && (float)$r['json']['bill']['pending_amount'] === 2000.0);
$r = $l1->get('notifications'); t('landlord notified of the payment', !empty(array_filter($r['json']['items'] ?? [], fn($n) => $n['type'] === 'payment_submitted')));
$r = $l2->post('payments/verify', ['payment_id' => $pay, 'decision' => 'verify']); t('other landlord cannot verify', $r['code'] === 404);
$r = $tn->post('payments/verify', ['payment_id' => $pay, 'decision' => 'verify']); t('tenant cannot verify own payment', $r['code'] === 403);
$pf = $l1->get('file', ['kind' => 'proof', 'id' => $pay]); t('landlord can open proof', $pf['code'] === 200); $pf = $l2->get('file', ['kind' => 'proof', 'id' => $pay]); t('other landlord cannot open proof', $pf['code'] === 404 || $pf['code'] === 403);
$r = $l1->post('payments/verify', ['payment_id' => $pay, 'decision' => 'verify']); $P = $r['json']['payment'] ?? []; t('landlord verifies; receipt issued', ($P['status'] ?? '') === 'Verified' && !empty($P['receipt_number']), json_encode($r['json']));
$r = $tn->get('bills/detail', ['id' => $bill]); $Bl = $r['json']['bill'] ?? []; t('bill is Partially Paid: due 12,000 / paid 2,000 / balance 10,000', ($Bl['status'] ?? '') === 'Partially Paid' && (float)$Bl['amount_paid'] === 2000.0 && (float)$Bl['balance'] === 10000.0, json_encode($Bl));
$r = $l1->post('payments/verify', ['payment_id' => $pay, 'decision' => 'verify']); t('verifying twice is blocked (no double credit)', $r['code'] === 409);
$r = $tn->post('payments/submit', ['bill_id' => $bill, 'amount' => 3000, 'method' => 'Cash', 'paid_on' => date('Y-m-d'), 'idempotency_key' => bin2hex(random_bytes(8))]); $pay2 = $r['json']['payment_id'] ?? 0; t('tenant submits a second payment (cash, proof optional)', $pay2 > 0);
$r = $l1->post('payments/verify', ['payment_id' => $pay2, 'decision' => 'reject']); t('rejection requires a reason', $r['code'] === 422);
$r = $l1->post('payments/verify', ['payment_id' => $pay2, 'decision' => 'reject', 'reason' => 'No cash was received']); t('landlord rejects payment with a reason', ($r['json']['payment']['status'] ?? '') === 'Rejected');
$r = $tn->get('bills/detail', ['id' => $bill]); t('rejected payment kept in history; balance unchanged', (float)$r['json']['bill']['amount_paid'] === 2000.0 && count($r['json']['bill']['payments']) === 2);
$r = $tn->get('payments/detail', ['id' => $pay2]); t('tenant sees the rejection reason', ($r['json']['payment']['rejection_reason'] ?? '') === 'No cash was received');
$r = $tn->post('payments/submit', ['bill_id' => $bill, 'amount' => 10000, 'method' => 'Cash', 'paid_on' => date('Y-m-d'), 'idempotency_key' => bin2hex(random_bytes(8))]); $pay3 = $r['json']['payment_id'] ?? 0;
$r = $l1->post('payments/verify', ['payment_id' => $pay3, 'decision' => 'verify']); t('paying the rest marks the bill Paid', ($r['json']['payment']['bill_status'] ?? '') === 'Paid', json_encode($r['json']));
$r = $tn->get('receipts'); t('tenant has receipts', count($r['json']['items'] ?? []) === 2);
$r = $tn->get('receipts/detail', ['id' => $r['json']['items'][0]['receipt_id'] ?? 0]); t('receipt detail', !empty($r['json']['receipt']['receipt_number']));
$r = $tn->get('dashboard'); $c = array_column($r['json']['cards'] ?? [], 'value', 'key'); t('tenant dashboard reflects rental and rent', str_contains((string)($c['current'] ?? ''), 'Unit') && (float)($c['rent'] ?? 0) === 12000.0, json_encode($c));
$r = $l1->get('dashboard'); $c = array_column($r['json']['cards'] ?? [], 'value', 'key'); t('landlord dashboard: occupied units + collections', ($c['occupied'] ?? 0) >= 1 && ($c['monthly_collection'] ?? 0) >= 12000, json_encode($c));
$r = $admin->get('dashboard'); $c = array_column($r['json']['cards'] ?? [], 'value', 'key'); t('admin dashboard: active rentals + collections match database', ($c['active_rentals'] ?? 0) >= 1 && (float)($c['collections'] ?? 0) === (float)Db::val("SELECT COALESCE(SUM(amount),0) FROM payment WHERE status = 'Verified'"));

section('Account deactivation preserves rental and payment records');
$tenantUser = $tn->get('auth/me')['json']['user'] ?? [];
$tenantUserId = (int)($tenantUser['user_id'] ?? 0);
$tenantId = (int)($tenantUser['tenant_id'] ?? 0);
$r = $tn->post('tenants/status', ['tenant_id' => $tenantId, 'status' => 'Deactivated']); t('tenant cannot change own account status', $r['code'] === 403);
$r = $admin->post('tenants/status', ['tenant_id' => $tenantId, 'status' => 'Deactivated']); t('admin keeps using existing user status workflow', $r['code'] === 403);
$r = $l1->get('tenants'); $listedTenant = array_values(array_filter($r['json']['items'] ?? [], fn($x) => (int)$x['tenant_id'] === $tenantId));
t('landlord sees associated tenant account status', count($listedTenant) === 1 && ($listedTenant[0]['account_status'] ?? '') === 'Active');
$r = $l1->post('tenants/status', ['tenant_id' => $tenantId, 'status' => 'Deactivated']);
t('landlord deactivates associated tenant', ($r['json']['tenant']['account_status'] ?? '') === 'Deactivated');
$r = $l2->post('tenants/status', ['tenant_id' => $tenantId, 'status' => 'Active']); t('other landlord cannot reactivate tenant', $r['code'] === 404);
$r = $l1->get('tenants/detail', ['id' => $tenantId]); t('unauthorized attempt leaves tenant deactivated', ($r['json']['tenant']['account_status'] ?? '') === 'Deactivated');
$r = $admin->get('agreements', ['status' => 'Active']); t('landlord deactivation preserves active rental agreement', in_array($aid2, array_column($r['json']['items'] ?? [], 'agreement_id')));
$r = $admin->get('payments'); t('landlord deactivation preserves payment history', !empty(array_filter($r['json']['items'] ?? [], fn($p) => (int)$p['payment_id'] === (int)$pay)));
$r = $anon->get('public/listings'); t('public listings remain available while tenant is deactivated', $r['code'] === 200 && !empty($r['json']['items']));
$r = $tn->post('auth/login', ['identifier' => $email, 'password' => 'Passw0rd!']); t('landlord-deactivated tenant cannot log in', $r['code'] === 403);
$r = $l1->post('tenants/status', ['tenant_id' => $tenantId, 'status' => 'Active']); t('landlord reactivates associated tenant', ($r['json']['tenant']['account_status'] ?? '') === 'Active');
$r = $tn->post('auth/login', ['identifier' => $email, 'password' => 'Passw0rd!']); t('landlord-reactivated tenant can log in', $r['code'] === 200 && ($r['json']['user']['account_status'] ?? '') === 'Active');
$r = $admin->post('users/status', ['user_id' => $tenantUserId, 'status' => 'Deactivated']);
t('admin deactivates tenant while preserving profile', ($r['json']['user']['account_status'] ?? '') === 'Deactivated' && ($r['json']['user']['first_name'] ?? '') === ($tenantUser['first_name'] ?? null));
$r = $tn->get('auth/me'); t('deactivated tenant session loses access', $r['code'] === 401);
$r = $tn->post('auth/login', ['identifier' => $email, 'password' => 'Passw0rd!']); t('deactivated tenant cannot log in', $r['code'] === 403);
$r = $admin->get('agreements', ['status' => 'Active']); t('tenant deactivation preserves active rental agreement', in_array($aid2, array_column($r['json']['items'] ?? [], 'agreement_id')));
$r = $admin->get('payments'); t('tenant deactivation preserves payment history', !empty(array_filter($r['json']['items'] ?? [], fn($p) => (int)$p['payment_id'] === (int)$pay)));
$r = $admin->post('users/status', ['user_id' => $tenantUserId, 'status' => 'Active']); t('admin reactivates tenant', ($r['json']['user']['account_status'] ?? '') === 'Active');
$r = $tn->post('auth/login', ['identifier' => $email, 'password' => 'Passw0rd!']); t('reactivated tenant can log in', $r['code'] === 200 && ($r['json']['user']['account_status'] ?? '') === 'Active');

$landlordUser = $l1->get('auth/me')['json']['user'] ?? [];
$landlordUserId = (int)($landlordUser['user_id'] ?? 0);
$r = $admin->post('users/status', ['user_id' => $landlordUserId, 'status' => 'Deactivated']);
t('admin deactivates landlord while preserving profile', ($r['json']['user']['account_status'] ?? '') === 'Deactivated' && ($r['json']['user']['first_name'] ?? '') === ($landlordUser['first_name'] ?? null));
$r = $l1->get('dashboard'); t('deactivated landlord session loses access', $r['code'] === 401);
$r = $l1->post('auth/login', ['identifier' => 'maria.santos@ars.test', 'password' => 'Landlord@123']); t('deactivated landlord cannot log in', $r['code'] === 403);
$r = $admin->get('agreements', ['status' => 'Active']); t('landlord deactivation preserves tenant agreement', in_array($aid2, array_column($r['json']['items'] ?? [], 'agreement_id')));
$r = $admin->get('payments'); t('landlord deactivation preserves payment history', !empty(array_filter($r['json']['items'] ?? [], fn($p) => (int)$p['payment_id'] === (int)$pay)));
$r = $admin->post('users/status', ['user_id' => $landlordUserId, 'status' => 'Active']); t('admin reactivates landlord', ($r['json']['user']['account_status'] ?? '') === 'Active');
$r = $l1->post('auth/login', ['identifier' => 'maria.santos@ars.test', 'password' => 'Landlord@123']); t('reactivated landlord can log in', $r['code'] === 200 && ($r['json']['user']['account_status'] ?? '') === 'Active');

section('Agreement termination stops billing');
$r = $l1->post('agreements/terminate', ['agreement_id' => $aid2, 'reason' => 'Test termination']); t('landlord terminates agreement', ($r['json']['agreement']['status'] ?? '') === 'Terminated');
$r = $admin->get('units/detail', ['id' => $unit]); t('unit released after termination', ($r['json']['unit']['availability_status'] ?? '') === 'Available');
$cnt = (int)Db::val("SELECT COUNT(*) FROM rental_bill WHERE agreement_id = ? AND amount_paid = 0 AND due_date > CURDATE()", [$aid2]); t('future unpaid bills removed', $cnt === 0);

echo "\n----------------------------------------\nPASSED: $pass   FAILED: $fail\n";
exit($fail ? 1 : 0);
