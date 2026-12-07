<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

header('Content-Type: application/xml; charset=UTF-8');
$baseUrl = rtrim(APP_BASE_URL, '/');
$stories = db()->query(
    "SELECT slug, updated_at FROM posts WHERE status = 'published' AND published_at <= NOW() ORDER BY published_at DESC"
)->fetchAll();
$xml = static function (string $value): string {
    return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
};
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
echo '<url><loc>' . $xml($baseUrl . '/index.php') . '</loc></url>' . "\n";
foreach ($stories as $story) {
    echo '<url><loc>' . $xml(article_url((string) $story['slug'])) . '</loc><lastmod>'
        . $xml(date('Y-m-d', strtotime((string) $story['updated_at']))) . '</lastmod></url>' . "\n";
}
echo '</urlset>';
