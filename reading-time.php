<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$sendJson = static function (int $status, array $payload): never {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    exit;
};

$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    $sendJson(405, ['ok' => false, 'error' => 'Method not allowed.']);
}

if ($method === 'GET') {
    $postId = filter_var($_GET['post_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $readingSession = $_GET['reading_session'] ?? '';
    if (!is_int($postId) || !is_string($readingSession) || !preg_match('/\A[a-f0-9]{32}\z/i', $readingSession)) {
        $sendJson(400, ['ok' => false, 'error' => 'Invalid reading-time request.']);
    }
    $payload = ['post_id' => $postId, 'reading_session' => $readingSession];
} else {
    $contentType = strtolower(trim(explode(';', (string) ($_SERVER['CONTENT_TYPE'] ?? ''))[0]));
    if ($contentType !== 'application/json') {
        $sendJson(415, ['ok' => false, 'error' => 'JSON requests are required.']);
    }
    $origin = strtolower((string) ($_SERVER['HTTP_ORIGIN'] ?? ''));
    $baseParts = parse_url(APP_BASE_URL);
    $expectedOrigin = strtolower((string) $baseParts['scheme'] . '://' . (string) $baseParts['host']
        . (isset($baseParts['port']) ? ':' . $baseParts['port'] : ''));
    if ($origin !== '' && !hash_equals($expectedOrigin, $origin)) {
        $sendJson(403, ['ok' => false, 'error' => 'Cross-origin reading-time updates are not allowed.']);
    }
    if (($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') === 'cross-site') {
        $sendJson(403, ['ok' => false, 'error' => 'Cross-origin reading-time updates are not allowed.']);
    }
    $requestBody = file_get_contents('php://input');
    $decodedPayload = is_string($requestBody) ? json_decode($requestBody, true) : null;
    if (!is_array($decodedPayload)) {
        $sendJson(400, ['ok' => false, 'error' => 'Invalid reading-time request.']);
    }
    $postId = filter_var($decodedPayload['post_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $readingSession = $decodedPayload['reading_session'] ?? '';
    $seconds = $decodedPayload['seconds'] ?? null;
    if (!is_int($postId) || !is_string($readingSession) || !preg_match('/\A[a-f0-9]{32}\z/i', $readingSession)
        || !is_int($seconds) || $seconds < 0 || $seconds > 31536000) {
        $sendJson(400, ['ok' => false, 'error' => 'Invalid reading-time request.']);
    }
    $payload = ['post_id' => $postId, 'reading_session' => $readingSession, 'seconds' => $seconds];
}

$postQuery = db()->prepare(
    "SELECT id FROM posts WHERE id = :post_id AND status = 'published' AND published_at <= NOW() LIMIT 1"
);
$postQuery->execute(['post_id' => $payload['post_id']]);
if (!$postQuery->fetchColumn()) {
    $sendJson(404, ['ok' => false, 'error' => 'Story not found.']);
}

$viewerKey = reading_time_viewer_key();
if ($method === 'POST') {
    $saveQuery = db()->prepare(
        'INSERT INTO post_read_sessions (viewer_key, post_id, reading_session, seconds_read)
         VALUES (:viewer_key, :post_id, :reading_session, :seconds_read)
         ON DUPLICATE KEY UPDATE seconds_read = GREATEST(seconds_read, VALUES(seconds_read))'
    );
    $saveQuery->execute([
        'viewer_key' => $viewerKey,
        'post_id' => $payload['post_id'],
        'reading_session' => $payload['reading_session'],
        'seconds_read' => $payload['seconds'],
    ]);
}

$totalsQuery = db()->prepare(
    'SELECT COALESCE(SUM(seconds_read), 0) AS total_seconds,
            COALESCE(MAX(CASE WHEN reading_session = :reading_session THEN seconds_read END), 0) AS session_seconds
     FROM post_read_sessions
     WHERE viewer_key = :viewer_key AND post_id = :post_id'
);
$totalsQuery->execute([
    'reading_session' => $payload['reading_session'],
    'viewer_key' => $viewerKey,
    'post_id' => $payload['post_id'],
]);
$totals = $totalsQuery->fetch();
$sendJson(200, [
    'ok' => true,
    'total_seconds' => (int) $totals['total_seconds'],
    'session_seconds' => (int) $totals['session_seconds'],
]);
