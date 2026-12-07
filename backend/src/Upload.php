<?php
// File handling. Public property photos -> storage/uploads/photos (served by public/photo).
// Private documents (IDs, payment proofs) -> storage/private (served only after an authorization check).
class Upload {
  const MAX = 5 * 1024 * 1024;
  static function present(string $key): bool {
    if (empty($_FILES[$key])) return false;
    $e = $_FILES[$key]['error']; $e = is_array($e) ? $e : [$e];
    foreach ($e as $x) if ($x !== UPLOAD_ERR_NO_FILE) return true;
    return false;
  }
  static function files(string $key): array {
    if (empty($_FILES[$key])) return [];
    $f = $_FILES[$key]; $out = [];
    if (is_array($f['name'])) { foreach ($f['name'] as $i => $n) $out[] = ['name' => $n, 'tmp_name' => $f['tmp_name'][$i], 'error' => $f['error'][$i], 'size' => $f['size'][$i]]; }
    else $out[] = $f;
    return array_values(array_filter($out, fn($x) => $x['error'] !== UPLOAD_ERR_NO_FILE));
  }
  private static function check(array $f, array $mimes): string {
    $msgs = [UPLOAD_ERR_INI_SIZE => 'The file is larger than the server upload limit.', UPLOAD_ERR_FORM_SIZE => 'The file is too large.',
      UPLOAD_ERR_PARTIAL => 'The upload was interrupted. Please try again.', UPLOAD_ERR_NO_TMP_DIR => 'Server upload folder is missing.',
      UPLOAD_ERR_CANT_WRITE => 'The server could not save the file.', UPLOAD_ERR_EXTENSION => 'The upload was blocked by the server.'];
    if ($f['error'] !== UPLOAD_ERR_OK) fail($msgs[$f['error']] ?? 'Upload failed.', 422);
    if ($f['size'] > self::MAX) fail('Each file must be 5 MB or smaller.', 422);
    if (!is_uploaded_file($f['tmp_name'])) fail('Invalid upload.', 422);
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    if (!isset($mimes[$mime])) fail('Unsupported file type. Allowed: ' . implode(', ', array_unique(array_values($mimes))) . '.', 422);
    return $mime;
  }
  private static function save(array $f, string $dir, array $mimes, string $prefix): array {
    $mime = self::check($f, $mimes);
    if (!is_dir($dir) && !mkdir($dir, 0775, true)) fail('Upload folder is not writable.', 500);
    $name = $prefix . '-' . bin2hex(random_bytes(10)) . '.' . $mimes[$mime];
    if (!move_uploaded_file($f['tmp_name'], $dir . '/' . $name)) fail('Could not store the uploaded file.', 500);
    return ['stored' => $name, 'original' => mb_substr(basename((string)$f['name']), 0, 180), 'mime' => $mime, 'size' => (int)$f['size']];
  }
  static function photo(array $f, string $prefix = 'photo'): string {
    $m = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $r = self::save($f, PHOTO_DIR, $m, $prefix);
    if (!@getimagesize(PHOTO_DIR . '/' . $r['stored'])) { @unlink(PHOTO_DIR . '/' . $r['stored']); fail('The file is not a valid image.', 422); }
    return $r['stored'];
  }
  static function document(array $f, string $prefix = 'doc'): array {
    return self::save($f, PRIVATE_DIR, ['image/jpeg' => 'jpg', 'image/png' => 'png', 'application/pdf' => 'pdf'], $prefix);
  }
  static function delete(?string $name, bool $private = false): void {
    if (!$name || $name !== basename($name)) return;
    $p = ($private ? PRIVATE_DIR : PHOTO_DIR) . '/' . $name; if (is_file($p)) @unlink($p);
  }
  static function serve(string $path, string $name = '', bool $inline = true): void {
    if (!is_file($path)) fail('File not found.', 404);
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
    header('Content-Type: ' . $mime); header('Content-Length: ' . filesize($path));
    header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . str_replace('"', '', $name ?: basename($path)) . '"');
    readfile($path); exit;
  }
}
