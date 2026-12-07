<?php
class LocationData {
  private static $data;

  private static function data(): array {
    if (self::$data !== null) return self::$data;
    $file = BASE . '/data/psgc.json.gz';
    $compressed = file_get_contents($file);
    if ($compressed === false || ($json = gzdecode($compressed)) === false) throw new RuntimeException('The local PSGC catalog could not be read.');
    $data = json_decode($json, true);
    foreach (['regions', 'provinces', 'cities', 'barangays'] as $key) {
      if (!is_array($data[$key] ?? null)) throw new RuntimeException('The local PSGC catalog is incomplete.');
    }
    return self::$data = $data;
  }

  static function options(string $level, string $parent = ''): array {
    $data = self::data();
    if ($level === 'regions') return $data['regions'];
    if ($level === 'provinces') {
      if ($parent === '130000000') return [['code' => 'NCR', 'name' => 'Metro Manila']];
      if (!self::hasCode($data['regions'], $parent)) fail('Choose a valid region.', 422);
      return array_values(array_filter($data['provinces'], fn($x) => $x['regionCode'] === $parent));
    }
    if ($level === 'cities') {
      if ($parent === 'NCR') return array_values(array_filter($data['cities'], fn($x) => $x['regionCode'] === '130000000'));
      if (!self::hasCode($data['provinces'], $parent)) fail('Choose a valid province.', 422);
      return array_values(array_filter($data['cities'], fn($x) => $x['provinceCode'] === $parent));
    }
    if ($level === 'barangays') {
      if (!self::hasCode($data['cities'], $parent)) fail('Choose a valid city or municipality.', 422);
      return array_values(array_map(fn($x) => ['code' => $x['code'], 'name' => $x['name']],
        array_filter($data['barangays'], fn($x) => $x['parentCode'] === $parent)));
    }
    fail('Choose a valid location level.', 422);
  }

  static function match(string $cityName, string $provinceName): array {
    $data = self::data();
    $provinces = [];
    foreach ($data['provinces'] as $province) if (strcasecmp($province['name'], $provinceName) === 0) $provinces[$province['code']] = $province['regionCode'];
    if (strcasecmp($provinceName, 'Metro Manila') === 0) $provinces['NCR'] = '130000000';
    $matches = [];
    foreach ($data['cities'] as $city) {
      if (strcasecmp($city['name'], $cityName) !== 0) continue;
      $provinceCode = $city['provinceCode'] ?: ($city['regionCode'] === '130000000' ? 'NCR' : '');
      if (isset($provinces[$provinceCode])) {
        $matches[] = ['region_code' => $provinces[$provinceCode], 'province_code' => $provinceCode, 'city_code' => $city['code']];
      }
    }
    if (count($matches) !== 1) return [];
    $matched = $matches[0];
    foreach ($data['regions'] as $region) if ($region['code'] === $matched['region_code']) $matched['region_name'] = $region['name'];
    foreach (self::options('provinces', $matched['region_code']) as $province) if ($province['code'] === $matched['province_code']) $matched['province_name'] = $province['name'];
    foreach (self::options('cities', $matched['province_code']) as $city) if ($city['code'] === $matched['city_code']) $matched['city_name'] = $city['name'];
    return $matched;
  }

  private static function hasCode(array $items, string $code): bool {
    foreach ($items as $item) if ($item['code'] === $code) return true;
    return false;
  }

  static function validate(V $v, bool $required): array {
    $keys = ['region_code' => 'Region', 'province_code' => 'Province', 'city_code' => 'City / Municipality', 'barangay_code' => 'Barangay'];
    $codes = [];
    $present = false;
    foreach ($keys as $key => $label) {
      $present = $present || array_key_exists($key, $v->d);
      $codes[$key] = $v->str($key, $label, false, 10);
    }
    if (!$present && !$required) return array_fill_keys(array_keys($keys), null) + ['region_name' => null, 'province_name' => null, 'city_name' => null, 'barangay_name' => null];
    $provided = array_filter($codes, fn($code) => $code !== null);
    if (!$provided && !$required) return array_fill_keys(array_keys($keys), null) + ['region_name' => null, 'province_name' => null, 'city_name' => null, 'barangay_name' => null];
    foreach ($keys as $key => $label) {
      if ($codes[$key] === null) $v->err[$key] = "$label is required.";
    }
    if (count($provided) !== count($keys)) return $codes;

    $region = self::options('regions');
    $province = self::options('provinces', $codes['region_code']);
    $city = self::options('cities', $codes['province_code']);
    $barangay = self::options('barangays', $codes['city_code']);
    foreach ([
      'region_code' => $region,
      'province_code' => $province,
      'city_code' => $city,
      'barangay_code' => $barangay,
    ] as $key => $options) {
      if (!self::hasCode($options, $codes[$key])) $v->err[$key] = 'Choose a valid ' . strtolower($keys[$key]) . '.';
    }
    if ($v->err) return $codes;

    $find = static function (array $items, string $code): ?string {
      foreach ($items as $item) if ($item['code'] === $code) return $item['name'];
      return null;
    };
    return $codes + [
      'region_name' => $find($region, $codes['region_code']),
      'province_name' => $find($province, $codes['province_code']),
      'city_name' => $find($city, $codes['city_code']),
      'barangay_name' => $find($barangay, $codes['barangay_code']),
    ];
  }

  static function labels(array $codes): array {
    $labels = ['region_name' => null, 'province_name' => null, 'city_name' => null, 'barangay_name' => null];
    if (empty($codes['region_code']) || empty($codes['province_code']) || empty($codes['city_code']) || empty($codes['barangay_code'])) return $labels;
    $find = static function (array $items, string $code): ?string {
      foreach ($items as $item) if ($item['code'] === $code) return $item['name'];
      return null;
    };
    $data = self::data();
    $labels['region_name'] = $find($data['regions'], (string)$codes['region_code']);
    $labels['province_name'] = $codes['province_code'] === 'NCR' ? 'Metro Manila' : $find($data['provinces'], (string)$codes['province_code']);
    $labels['city_name'] = $find($data['cities'], (string)$codes['city_code']);
    $labels['barangay_name'] = $find($data['barangays'], (string)$codes['barangay_code']);
    return $labels;
  }
}
