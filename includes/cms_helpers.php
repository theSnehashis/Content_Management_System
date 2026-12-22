<?php
declare(strict_types=1);

/* ==========================================================================
   Fieldnotes CMS v3 Helpers
   Caching · Rate Limiting · TOTP 2FA · Sessions · Redirects · Avatars ·
   Media Optimization · Webhooks · API Keys · Static Pages & Menus
   ========================================================================== */

function cms_cache_dir(): string
{
    $dir = __DIR__ . '/../cache';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    return $dir;
}

function cache_get(string $key, int $ttlSeconds = 300): ?string
{
    $file = cms_cache_dir() . '/' . hash('sha256', $key) . '.cache';
    if (!is_file($file)) {
        return null;
    }
    if ((time() - (int) filemtime($file)) > $ttlSeconds) {
        @unlink($file);
        return null;
    }
    $content = @file_get_contents($file);
    return $content === false ? null : $content;
}

function cache_set(string $key, string $value): void
{
    $file = cms_cache_dir() . '/' . hash('sha256', $key) . '.cache';
    @file_put_contents($file, $value, LOCK_EX);
}

function cache_invalidate(string $prefix = ''): void
{
    $dir = cms_cache_dir();
    if ($prefix !== '') {
        @unlink($dir . '/' . hash('sha256', $prefix) . '.cache');
        return;
    }
    foreach (glob($dir . '/*.cache') ?: [] as $file) {
        @unlink($file);
    }
}

/* Rate limiting */
function client_ip_hash(): string
{
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    return hash('sha256', 'ip:' . $ip);
}

function client_ip_masked(): string
{
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
        $parts = explode('.', $ip);
        $parts[3] = 'xxx';
        return implode('.', $parts);
    }
    return substr($ip, 0, 12) . '…';
}

function rate_limit_allowed(string $rateKey, string $action, int $maxAttempts = 8, int $windowSeconds = 900): bool
{
    $pdo = db();
    $cutoff = date('Y-m-d H:i:s', time() - $windowSeconds);
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM rate_limits WHERE rate_key = :k AND action = :a AND created_at >= :c');
    $stmt->execute(['k' => $rateKey, 'a' => $action, 'c' => $cutoff]);
    return (int) $stmt->fetchColumn() < $maxAttempts;
}

function rate_limit_hit(string $rateKey, string $action): void
{
    $pdo = db();
    $pdo->prepare('INSERT INTO rate_limits (rate_key, action, ip_hash) VALUES (:k, :a, :ip)')
        ->execute(['k' => $rateKey, 'a' => $action, 'ip' => client_ip_hash()]);
    // Probabilistic cleanup
    if (random_int(1, 50) === 1) {
        $pdo->exec('DELETE FROM rate_limits WHERE created_at < DATE_SUB(NOW(), INTERVAL 2 DAY)');
    }
}

function rate_limit_clear(string $rateKey, string $action): void
{
    db()->prepare('DELETE FROM rate_limits WHERE rate_key = :k AND action = :a')
        ->execute(['k' => $rateKey, 'a' => $action]);
}

/* Active session tracking */
function track_current_session(int $userId): void
{
    $sid = session_id();
    if ($sid === '') {
        return;
    }
    $hash = hash('sha256', 'sess:' . $sid);
    $ua = substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? 'Unknown browser'), 0, 255);
    $ip = client_ip_masked();
    $stmt = db()->prepare(
        'INSERT INTO user_sessions (user_id, session_hash, user_agent, ip_masked, last_seen_at)
         VALUES (:uid, :h, :ua, :ip, NOW())
         ON DUPLICATE KEY UPDATE last_seen_at = NOW(), user_agent = VALUES(user_agent), ip_masked = VALUES(ip_masked)'
    );
    $stmt->execute(['uid' => $userId, 'h' => $hash, 'ua' => $ua, 'ip' => $ip]);
}

/* TOTP 2FA (RFC 6238, zero external libraries) */
function base32_encode_secret(string $bytes): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $binary = '';
    for ($i = 0, $len = strlen($bytes); $i < $len; $i++) {
        $binary .= str_pad(decbin(ord($bytes[$i])), 8, '0', STR_PAD_LEFT);
    }
    $out = '';
    foreach (str_split($binary, 5) as $chunk) {
        $out .= $alphabet[bindec(str_pad($chunk, 5, '0', STR_PAD_RIGHT))];
    }
    return $out;
}

function base32_decode_secret(string $secret): string
{
    $alphabet = array_flip(str_split('ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'));
    $clean = strtoupper((string) preg_replace('/[^A-Z2-7]/', '', $secret));
    $binary = '';
    for ($i = 0, $len = strlen($clean); $i < $len; $i++) {
        if (!isset($alphabet[$clean[$i]])) {
            continue;
        }
        $binary .= str_pad(decbin($alphabet[$clean[$i]]), 5, '0', STR_PAD_LEFT);
    }
    $bytes = '';
    foreach (str_split($binary, 8) as $byte) {
        if (strlen($byte) === 8) {
            $bytes .= chr((int) bindec($byte));
        }
    }
    return $bytes;
}

function totp_generate_secret(int $byteLength = 20): string
{
    return base32_encode_secret(random_bytes($byteLength));
}

function totp_code(string $secret, ?int $timestamp = null, int $period = 30): string
{
    $key = base32_decode_secret($secret);
    $counter = intdiv($timestamp ?? time(), $period);
    $binCounter = pack('N*', 0) . pack('N*', $counter);
    $hash = hash_hmac('sha1', $binCounter, $key, true);
    $offset = ord($hash[19]) & 0x0F;
    $truncated = (
        ((ord($hash[$offset]) & 0x7F) << 24) |
        ((ord($hash[$offset + 1]) & 0xFF) << 16) |
        ((ord($hash[$offset + 2]) & 0xFF) << 8) |
        (ord($hash[$offset + 3]) & 0xFF)
    );
    return str_pad((string) ($truncated % 1000000), 6, '0', STR_PAD_LEFT);
}

function totp_verify(string $secret, string $code, int $window = 1): bool
{
    $clean = preg_replace('/\s+/', '', $code) ?? '';
    if (!preg_match('/^\d{6}$/', $clean)) {
        return false;
    }
    $now = time();
    for ($i = -$window; $i <= $window; $i++) {
        if (hash_equals(totp_code($secret, $now + ($i * 30)), $clean)) {
            return true;
        }
    }
    return false;
}

function totp_provisioning_uri(string $secret, string $accountEmail, string $issuer = 'Fieldnotes'): string
{
    return 'otpauth://totp/' . rawurlencode($issuer . ':' . $accountEmail)
        . '?secret=' . rawurlencode($secret)
        . '&issuer=' . rawurlencode($issuer)
        . '&digits=6&period=30';
}

/* URLs & Avatars */
function page_url(string $slug): string
{
    return rtrim(APP_BASE_URL, '/') . '/page/' . rawurlencode($slug) . '/';
}

function author_profile_url(string $slug): string
{
    return rtrim(APP_BASE_URL, '/') . '/author/' . rawurlencode($slug) . '/';
}

function avatar_html(string $name, string $avatarPath = '', bool $large = false): string
{
    $cls = 'author-avatar' . ($large ? ' author-avatar-large' : '');
    if ($avatarPath !== '') {
        return '<img class="' . $cls . ' author-avatar-img" src="' . h($avatarPath) . '" alt="' . h($name) . '">';
    }
    return '<span class="' . $cls . '">' . h(strtoupper(substr($name, 0, 1))) . '</span>';
}

/* Redirect lookup & recording */
function record_redirect(string $sourcePath, string $targetPath, int $statusCode = 301): void
{
    $source = '/' . ltrim($sourcePath, '/');
    $target = str_starts_with($targetPath, 'http') ? $targetPath : '/' . ltrim($targetPath, '/');
    if ($source === $target) {
        return;
    }
    $stmt = db()->prepare(
        'INSERT INTO redirects (source_path, target_path, status_code)
         VALUES (:s, :t, :c)
         ON DUPLICATE KEY UPDATE target_path = VALUES(target_path), status_code = VALUES(status_code)'
    );
    $stmt->execute(['s' => $source, 't' => $target, 'c' => $statusCode]);
}

function lookup_redirect(string $sourcePath): ?array
{
    $source = '/' . ltrim($sourcePath, '/');
    $stmt = db()->prepare('SELECT id, target_path, status_code FROM redirects WHERE source_path = :s LIMIT 1');
    $stmt->execute(['s' => $source]);
    $row = $stmt->fetch();
    if (!$row) {
        return null;
    }
    db()->prepare('UPDATE redirects SET hit_count = hit_count + 1 WHERE id = :id')->execute(['id' => $row['id']]);
    return $row;
}

/* Dynamic menus */
function get_menu_items(string $location): array
{
    static $cache = [];
    if (isset($cache[$location])) {
        return $cache[$location];
    }
    try {
        $stmt = db()->prepare(
            'SELECT label, url, open_new_tab FROM menu_items
             WHERE location = :loc AND is_visible = 1 ORDER BY sort_order ASC, id ASC'
        );
        $stmt->execute(['loc' => $location]);
        $cache[$location] = $stmt->fetchAll();
    } catch (Throwable $e) {
        $cache[$location] = [];
    }
    return $cache[$location];
}

/* Image optimization (uses GD + WebP when installed, graceful fallback otherwise) */
function optimize_uploaded_image(string $sourcePath, string $destPath, int $maxWidth = 1600, int $quality = 82): array
{
    $info = @getimagesize($sourcePath);
    $origWidth = $info ? (int) $info[0] : 0;
    $origHeight = $info ? (int) $info[1] : 0;
    $mime = $info ? (string) ($info['mime'] ?? '') : '';

    if (!extension_loaded('gd') || $origWidth <= 0 || $origHeight <= 0) {
        return ['optimized' => false, 'path' => $destPath, 'width' => $origWidth, 'height' => $origHeight, 'mime' => $mime];
    }

    $src = match ($mime) {
        'image/jpeg' => @imagecreatefromjpeg($sourcePath),
        'image/png' => @imagecreatefrompng($sourcePath),
        'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($sourcePath) : false,
        default => false,
    };
    if (!$src) {
        return ['optimized' => false, 'path' => $destPath, 'width' => $origWidth, 'height' => $origHeight, 'mime' => $mime];
    }

    $newWidth = $origWidth > $maxWidth ? $maxWidth : $origWidth;
    $newHeight = $origWidth > $maxWidth ? (int) round(($origHeight / $origWidth) * $maxWidth) : $origHeight;
    $canvas = imagecreatetruecolor($newWidth, $newHeight);
    imagealphablending($canvas, false);
    imagesavealpha($canvas, true);
    imagecopyresampled($canvas, $src, 0, 0, 0, 0, $newWidth, $newHeight, $origWidth, $origHeight);

    $webpTarget = preg_replace('/\.(jpe?g|png)$/i', '.webp', $destPath) ?: $destPath;
    if (function_exists('imagewebp') && @imagewebp($canvas, $webpTarget, $quality)) {
        $variants = [];
        foreach ([640, 1080] as $vw) {
            if ($newWidth > $vw) {
                $vh = (int) round(($newHeight / $newWidth) * $vw);
                $vCanvas = imagecreatetruecolor($vw, $vh);
                imagealphablending($vCanvas, false);
                imagesavealpha($vCanvas, true);
                imagecopyresampled($vCanvas, $src, 0, 0, 0, 0, $vw, $vh, $origWidth, $origHeight);
                $vPath = preg_replace('/\.webp$/i', "-{$vw}w.webp", $webpTarget) ?: '';
                if ($vPath !== '' && @imagewebp($vCanvas, $vPath, $quality)) {
                    $variants[$vw] = $vPath;
                }
                imagedestroy($vCanvas);
            }
        }
        if ($webpTarget !== $destPath && is_file($destPath)) {
            @unlink($destPath);
        }
        imagedestroy($src);
        imagedestroy($canvas);
        return ['optimized' => true, 'path' => $webpTarget, 'width' => $newWidth, 'height' => $newHeight, 'mime' => 'image/webp', 'variants' => $variants];
    }

    imagedestroy($src);
    imagedestroy($canvas);
    return ['optimized' => false, 'path' => $destPath, 'width' => $origWidth, 'height' => $origHeight, 'mime' => $mime];
}

/* Outbound Webhook Dispatcher */
function dispatch_webhooks(string $eventName, array $payload): void
{
    try {
        $stmt = db()->prepare('SELECT id, target_url, secret FROM webhooks WHERE is_active = 1 AND event_name = :ev');
        $stmt->execute(['ev' => $eventName]);
        $hooks = $stmt->fetchAll();
    } catch (Throwable $e) {
        return;
    }

    $body = json_encode(['event' => $eventName, 'timestamp' => gmdate('c'), 'data' => $payload], JSON_UNESCAPED_SLASHES);
    if ($body === false) {
        return;
    }
    foreach ($hooks as $hook) {
        $url = (string) $hook['target_url'];
        if (!preg_match('/^https?:\/\//i', $url)) {
            continue;
        }
        $headers = "Content-Type: application/json\r\nUser-Agent: Fieldnotes-Webhook/1.0\r\n";
        if (!empty($hook['secret'])) {
            $sig = hash_hmac('sha256', $body, (string) $hook['secret']);
            $headers .= "X-Fieldnotes-Signature: sha256={$sig}\r\n";
        }
        $ctx = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => $headers,
                'content' => $body,
                'timeout' => 3,
                'ignore_errors' => true,
            ],
        ]);
        @file_get_contents($url, false, $ctx);
        $statusCode = 0;
        if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) {
            $statusCode = (int) $m[1];
        }
        db()->prepare('UPDATE webhooks SET last_status = ?, last_triggered_at = NOW() WHERE id = ?')->execute([$statusCode ?: null, $hook['id']]);
    }
}

/* REST API Key Verification */
function verify_api_key(): ?array
{
    $header = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? '');
    $key = '';
    if (preg_match('/^Bearer\s+(.+)$/i', $header, $m)) {
        $key = trim($m[1]);
    } elseif (isset($_GET['api_key'])) {
        $key = trim((string) $_GET['api_key']);
    }
    if ($key === '' || strlen($key) < 20) {
        return null;
    }
    $hash = hash('sha256', $key);
    $stmt = db()->prepare('SELECT id, name FROM api_keys WHERE key_hash = :h AND is_active = 1 LIMIT 1');
    $stmt->execute(['h' => $hash]);
    $row = $stmt->fetch();
    if (!$row) {
        return null;
    }
    db()->prepare('UPDATE api_keys SET last_used_at = NOW() WHERE id = ?')->execute([$row['id']]);
    return $row;
}

/* Safe rich HTML allowlist expanded with img & figure/figcaption for inline editor uploads */
function sanitize_article_html(string $html): string
{
    $safe = sanitize_rich_html($html);
    // Preserve safe inline figure/img/figcaption if present in raw input via DOM pass
    if (!str_contains($html, '<img') && !str_contains($html, '<figure')) {
        return $safe;
    }
    $document = new DOMDocument('1.0', 'UTF-8');
    $prev = libxml_use_internal_errors(true);
    $loaded = $document->loadHTML('<?xml encoding="UTF-8"><div id="rich-root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
    libxml_clear_errors();
    libxml_use_internal_errors($prev);
    if (!$loaded || !($root = $document->getElementById('rich-root'))) {
        return $safe;
    }
    $allowed = ['p','br','strong','b','em','i','u','ul','ol','li','blockquote','h2','h3','a','code','pre','hr','figure','figcaption','img'];
    $remove = ['script','style','iframe','object','embed','svg','math','form'];
    $clean = static function (DOMNode $parent) use (&$clean, $allowed, $remove): void {
        $nodes = iterator_to_array($parent->childNodes);
        foreach ($nodes as $child) {
            if (!$child instanceof DOMElement) continue;
            $tag = strtolower($child->tagName);
            if (in_array($tag, $remove, true)) { $parent->removeChild($child); continue; }
            if (!in_array($tag, $allowed, true)) {
                $clean($child);
                while ($child->firstChild) $parent->insertBefore($child->firstChild, $child);
                $parent->removeChild($child);
                continue;
            }
            $attrs = [];
            if ($tag === 'a') {
                $href = trim($child->getAttribute('href'));
                if ($href !== '' && preg_match('/^(https?:\/\/|\/|#)/i', $href)) {
                    $attrs = ['href' => $href, 'rel' => 'noopener noreferrer'];
                }
            } elseif ($tag === 'img') {
                $src = trim($child->getAttribute('src'));
                $alt = trim($child->getAttribute('alt'));
                if ($src !== '' && preg_match('/^(https?:\/\/|\/|uploads\/)/i', $src)) {
                    $attrs = ['src' => $src, 'alt' => $alt, 'loading' => 'lazy'];
                } else {
                    $parent->removeChild($child);
                    continue;
                }
            } elseif ($tag === 'figure') {
                $attrs = ['class' => 'inline-figure'];
            }
            while ($child->attributes->length > 0) $child->removeAttributeNode($child->attributes->item(0));
            foreach ($attrs as $k => $v) $child->setAttribute($k, $v);
            $clean($child);
        }
    };
    $clean($root);
    $out = '';
    foreach ($root->childNodes as $c) $out .= $document->saveHTML($c);
    return $out;
}
