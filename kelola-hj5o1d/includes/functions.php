<?php
declare(strict_types=1);

define('DATA_DIR', realpath(__DIR__ . '/../../assets/data'));

function data_file(string $name): string
{
    return DATA_DIR . '/' . $name;
}

function read_json_file(string $path): array
{
    if (!file_exists($path)) {
        return [];
    }
    $raw = file_get_contents($path);
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

function write_json_file(string $path, array $data): bool
{
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if ($json === false) {
        return false;
    }

    // One writer at a time (the lock lives on a separate file because the data file itself is
    // swapped by rename), and a unique temp name so two saves can never share a half-written file.
    $lock = @fopen($path . '.lock', 'c');
    if (!$lock) {
        return false;
    }
    flock($lock, LOCK_EX);

    $tmp = $path . '.' . bin2hex(random_bytes(4)) . '.tmp';
    $ok = file_put_contents($tmp, $json . "\n") !== false && rename($tmp, $path);
    if (!$ok && is_file($tmp)) {
        @unlink($tmp);
    }

    flock($lock, LOCK_UN);
    fclose($lock);
    return $ok;
}

function read_articles(): array
{
    return read_json_file(data_file('articles.json'));
}

function write_articles(array $data): bool
{
    return write_json_file(data_file('articles.json'), $data);
}

function read_events(): array
{
    return read_json_file(data_file('events.json'));
}

function write_events(array $data): bool
{
    return write_json_file(data_file('events.json'), $data);
}

function read_employees(): array
{
    return read_json_file(data_file('employees.json'));
}

function write_employees(array $data): bool
{
    return write_json_file(data_file('employees.json'), $data);
}

function find_employee_by_username(array $employees, string $username): ?array
{
    foreach ($employees as $e) {
        if (strtolower((string) $e['username']) === strtolower($username)) {
            return $e;
        }
    }
    return null;
}

function read_memos(): array
{
    return read_json_file(data_file('memos.json'));
}

function write_memos(array $data): bool
{
    return write_json_file(data_file('memos.json'), $data);
}

define('MEMO_DIR', dirname(DATA_DIR, 2) . '/memo-storage');
const MEMO_ALLOWED_EXT = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'zip'];
const MEMO_MAX_BYTES = 25 * 1024 * 1024;

/**
 * Stores an uploaded memo file outside the public web-servable tree
 * (memo-storage/, blocked by .htaccess) under a random filename.
 * Returns ['stored_name', 'original_name'] on success, ['error' => ...] on failure,
 * or [] if no file was submitted.
 */
function handle_memo_upload(string $fieldName): array
{
    if (empty($_FILES[$fieldName]) || $_FILES[$fieldName]['error'] === UPLOAD_ERR_NO_FILE) {
        return [];
    }

    $file = $_FILES[$fieldName];

    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['error' => 'Upload gagal (kode error: ' . $file['error'] . '). Coba lagi atau pakai file yang lebih kecil.'];
    }

    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, MEMO_ALLOWED_EXT, true)) {
        return ['error' => 'Format file "' . $ext . '" tidak didukung. Pakai pdf/doc/docx/xls/xlsx/ppt/pptx/zip.'];
    }

    if ($file['size'] > MEMO_MAX_BYTES) {
        return ['error' => 'Ukuran file terlalu besar (maks 25MB).'];
    }

    if (!is_dir(MEMO_DIR)) {
        mkdir(MEMO_DIR, 0755, true);
    }

    $storedName = bin2hex(random_bytes(8)) . '.' . $ext;
    $destPath = MEMO_DIR . '/' . $storedName;

    if (!move_uploaded_file($file['tmp_name'], $destPath)) {
        return ['error' => 'Gagal menyimpan file yang di-upload ke server.'];
    }

    return ['stored_name' => $storedName, 'original_name' => $file['name']];
}

function delete_memo_file(string $storedName): void
{
    $path = MEMO_DIR . '/' . basename($storedName);
    if (is_file($path)) {
        unlink($path);
    }
}

function slugify(string $text): string
{
    $text = strtolower(trim($text));
    $text = preg_replace('/[^a-z0-9]+/', '-', $text);
    $text = trim($text, '-');
    return $text === '' ? 'item-' . substr(md5((string) microtime(true)), 0, 8) : $text;
}

function unique_slug(array $items, string $baseSlug, ?string $excludeSlug = null): string
{
    $slug = $baseSlug;
    $i = 2;
    while (true) {
        $clash = false;
        foreach ($items as $item) {
            if ($item['slug'] === $slug && $item['slug'] !== $excludeSlug) {
                $clash = true;
                break;
            }
        }
        if (!$clash) {
            return $slug;
        }
        $slug = $baseSlug . '-' . $i;
        $i++;
    }
}

function find_by_slug(array $items, string $slug): ?array
{
    foreach ($items as $item) {
        if ($item['slug'] === $slug) {
            return $item;
        }
    }
    return null;
}

const MEDIA_IMAGE_EXT = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
const MEDIA_VIDEO_EXT = ['mp4', 'webm', 'mov'];
const MEDIA_IMAGE_MIME = [
    'jpg' => ['image/jpeg'],
    'jpeg' => ['image/jpeg'],
    'png' => ['image/png'],
    'webp' => ['image/webp'],
    'gif' => ['image/gif'],
];
const MEDIA_IMAGE_MAX_BYTES = 8 * 1024 * 1024;
const MEDIA_VIDEO_MAX_BYTES = 60 * 1024 * 1024;

/**
 * Checks the real content of an upload, not just its extension: a photo must be a decodable image of
 * the type its extension claims, a video must be detected as video. When PHP's fileinfo extension is
 * missing the check is skipped and the extension allow-list is all that applies.
 */
function media_content_matches(string $tmpPath, string $ext, bool $isImage): bool
{
    if (!function_exists('finfo_open')) {
        return true;
    }
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    if (!$finfo) {
        return true;
    }
    $mime = finfo_file($finfo, $tmpPath);
    finfo_close($finfo);
    if (!is_string($mime)) {
        return false;
    }

    if ($isImage) {
        return in_array($mime, MEDIA_IMAGE_MIME[$ext] ?? [], true) && @getimagesize($tmpPath) !== false;
    }
    // Some libmagic builds label unusual MP4/MOV brands as octet-stream, so allow that too.
    return strpos($mime, 'video/') === 0 || $mime === 'application/octet-stream';
}

/**
 * Handles an optional uploaded file for $_FILES[$fieldName].
 * Returns ['path' => 'assets/gallery/xxx.jpg'] on success, ['error' => '...'] on failure,
 * or [] if no file was submitted for that field.
 */
function handle_media_upload(string $fieldName, string $slugHint): array
{
    if (empty($_FILES[$fieldName]) || $_FILES[$fieldName]['error'] === UPLOAD_ERR_NO_FILE) {
        return [];
    }

    $file = $_FILES[$fieldName];

    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['error' => 'Upload gagal (kode error: ' . $file['error'] . '). Coba lagi atau pakai file yang lebih kecil.'];
    }

    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $isImage = in_array($ext, MEDIA_IMAGE_EXT, true);
    $isVideo = in_array($ext, MEDIA_VIDEO_EXT, true);

    if (!$isImage && !$isVideo) {
        return ['error' => 'Format file "' . $ext . '" tidak didukung. Pakai foto (jpg/png/webp/gif) atau video (mp4/webm/mov).'];
    }

    if (!media_content_matches($file['tmp_name'], $ext, $isImage)) {
        return ['error' => 'Isi file tidak cocok dengan formatnya (.' . $ext . '). Pakai foto/video asli, bukan file yang diganti ekstensinya.'];
    }

    $maxBytes = $isImage ? MEDIA_IMAGE_MAX_BYTES : MEDIA_VIDEO_MAX_BYTES;
    if ($file['size'] > $maxBytes) {
        $maxMb = (int) ($maxBytes / 1024 / 1024);
        return ['error' => 'Ukuran file terlalu besar (maks ' . $maxMb . 'MB untuk ' . ($isImage ? 'foto' : 'video') . ').'];
    }

    $destDir = $isImage ? 'gallery' : 'video';
    $destAbsDir = dirname(DATA_DIR) . '/' . $destDir;
    if (!is_dir($destAbsDir)) {
        mkdir($destAbsDir, 0755, true);
    }

    $filename = slugify($slugHint) . '-' . substr(md5(uniqid('', true)), 0, 8) . '.' . $ext;
    $destAbsPath = $destAbsDir . '/' . $filename;

    if (!move_uploaded_file($file['tmp_name'], $destAbsPath)) {
        return ['error' => 'Gagal menyimpan file yang di-upload ke server.'];
    }

    return ['path' => 'assets/' . $destDir . '/' . $filename];
}

function h(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

function redirect(string $path): void
{
    header('Location: ' . $path);
    exit;
}
