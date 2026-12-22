<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

header('Content-Type: application/xml; charset=UTF-8');

$cached = cache_get('sitemap_xml', 300);
if ($cached !== null) {
    echo $cached;
    exit;
}

ob_start();
$baseUrl = rtrim(APP_BASE_URL, '/');
$pdo = db();
$stories = $pdo->query("SELECT slug, updated_at FROM posts WHERE status = 'published' AND published_at <= NOW() ORDER BY published_at DESC")->fetchAll();
$categories = $pdo->query(
    "SELECT DISTINCT c.slug FROM categories c JOIN post_categories pc ON pc.category_id = c.id
     JOIN posts p ON p.id = pc.post_id WHERE p.status = 'published' AND p.published_at <= NOW() ORDER BY c.slug"
)->fetchAll();
$staticPages = $pdo->query("SELECT slug, updated_at FROM pages WHERE status = 'published' ORDER BY slug")->fetchAll();
$authors = $pdo->query("SELECT slug FROM authors WHERE is_active = 1 AND slug IS NOT NULL AND slug <> '' ORDER BY name")->fetchAll();
$xml = static fn (string $value): string => htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
echo '<url><loc>' . $xml($baseUrl . '/') . '</loc><changefreq>daily</changefreq><priority>1.0</priority></url>' . "\n";
foreach ($staticPages as $sp) {
    echo '<url><loc>' . $xml(page_url((string) $sp['slug'])) . '</loc><lastmod>' . $xml(date('Y-m-d', strtotime((string) $sp['updated_at']))) . '</lastmod><changefreq>monthly</changefreq><priority>0.5</priority></url>' . "\n";
}
foreach ($categories as $category) {
    echo '<url><loc>' . $xml($baseUrl . '/index.php?category=' . urlencode((string) $category['slug'])) . '</loc><changefreq>weekly</changefreq><priority>0.6</priority></url>' . "\n";
}
foreach ($authors as $a) {
    echo '<url><loc>' . $xml(author_profile_url((string) $a['slug'])) . '</loc><changefreq>weekly</changefreq><priority>0.5</priority></url>' . "\n";
}
foreach ($stories as $story) {
    echo '<url><loc>' . $xml(article_url((string) $story['slug'])) . '</loc><lastmod>' . $xml(date('Y-m-d', strtotime((string) $story['updated_at']))) . '</lastmod><changefreq>monthly</changefreq><priority>0.8</priority></url>' . "\n";
}
echo '</urlset>';
$output = (string) ob_get_clean();
cache_set('sitemap_xml', $output);
echo $output;
