<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';

header('Content-Type: application/json; charset=UTF-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed.']);
    exit;
}

$author = current_author();
if ($author === null || !in_array($author['role'], ['author', 'editor', 'super_admin'], true)) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Sign in as an author to upload images.']);
    exit;
}

$token = (string) ($_POST['csrf_token'] ?? '');
if (!hash_equals(csrf_token(), $token)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Session expired. Refresh and try again.']);
    exit;
}

if (empty($_FILES['image']) || !is_array($_FILES['image']) || ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'No image received or upload failed.']);
    exit;
}

$file = $_FILES['image'];
$maxBytes = 5 * 1024 * 1024;
if ((int) $file['size'] <= 0 || (int) $file['size'] > $maxBytes) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Image must be smaller than 5 MB.']);
    exit;
}

$tmp = (string) $file['tmp_name'];
$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = (string) $finfo->file($tmp);
$extMap = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
if (!isset($extMap[$mime])) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Only JPEG, PNG, and WebP images are allowed.']);
    exit;
}

$uploadsDir = __DIR__ . '/../uploads/inline';
if (!is_dir($uploadsDir)) {
    @mkdir($uploadsDir, 0755, true);
}
$filename = 'inline-' . date('Ymd-His') . '-' . bin2hex(random_bytes(5)) . '.' . $extMap[$mime];
$destAbs = $uploadsDir . '/' . $filename;
if (!move_uploaded_file($tmp, $destAbs)) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Could not store uploaded image.']);
    exit;
}

$opt = optimize_uploaded_image($destAbs, $destAbs, 1400, 82);
$finalAbs = (string) $opt['path'];
$finalRel = 'uploads/inline/' . basename($finalAbs);
$finalMime = (string) ($opt['mime'] ?: $mime);
$finalSize = (int) (@filesize($finalAbs) ?: $file['size']);
$altText = trim((string) ($_POST['alt_text'] ?? ''));
$caption = trim((string) ($_POST['caption'] ?? ''));

db()->prepare(
    'INSERT INTO media_files (uploaded_by, file_path, original_name, title, alt_text, caption, folder, mime_type, file_size, width, height)
     VALUES (:uid, :path, :orig, :title, :alt, :cap, "inline", :mime, :size, :w, :h)'
)->execute([
    'uid' => $author['id'],
    'path' => $finalRel,
    'orig' => substr(basename((string) $file['name']), 0, 255),
    'title' => substr($altText, 0, 180),
    'alt' => substr($altText, 0, 255),
    'cap' => substr($caption, 0, 320),
    'mime' => $finalMime,
    'size' => $finalSize,
    'w' => (int) $opt['width'],
    'h' => (int) $opt['height'],
]);

echo json_encode([
    'ok' => true,
    'url' => $finalRel,
    'alt' => $altText,
    'caption' => $caption,
    'optimized' => (bool) $opt['optimized'],
]);
