<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

header('Content-Type: application/rss+xml; charset=UTF-8');

$siteName = site_setting('site_name', 'Fieldnotes');
$siteDescription = site_setting('site_description', 'An independent journal for curious minds.');
$baseUrl = rtrim(APP_BASE_URL, '/');

$stories = db()->query(
    "SELECT p.title, p.slug, p.excerpt, p.content, p.category, p.published_at, a.name AS author_name
     FROM posts p
     JOIN authors a ON a.id = p.author_id
     WHERE p.status = 'published' AND p.published_at <= NOW()
     ORDER BY p.published_at DESC, p.id DESC
     LIMIT 20"
)->fetchAll();

$xml = static function (string $value): string {
    return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
};

$lastBuildDate = $stories !== []
    ? date(DATE_RSS, strtotime((string) $stories[0]['published_at']))
    : date(DATE_RSS);

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom">' . "\n";
echo '<channel>' . "\n";
echo '<title>' . $xml($siteName) . '</title>' . "\n";
echo '<link>' . $xml($baseUrl . '/') . '</link>' . "\n";
echo '<description>' . $xml($siteDescription) . '</description>' . "\n";
echo '<language>en</language>' . "\n";
echo '<lastBuildDate>' . $xml($lastBuildDate) . '</lastBuildDate>' . "\n";
echo '<atom:link href="' . $xml(absolute_url('feed.xml')) . '" rel="self" type="application/rss+xml" />' . "\n";

foreach ($stories as $story) {
    $link = article_url((string) $story['slug']);
    $summary = trim((string) $story['excerpt']);
    if ($summary === '') {
        $summary = excerpt(strip_tags((string) $story['content']), 200);
    }
    echo '<item>' . "\n";
    echo '<title>' . $xml((string) $story['title']) . '</title>' . "\n";
    echo '<link>' . $xml($link) . '</link>' . "\n";
    echo '<guid isPermaLink="true">' . $xml($link) . '</guid>' . "\n";
    echo '<pubDate>' . $xml(date(DATE_RSS, strtotime((string) $story['published_at']))) . '</pubDate>' . "\n";
    if (!empty($story['category'])) {
        echo '<category>' . $xml((string) $story['category']) . '</category>' . "\n";
    }
    echo '<description>' . $xml($summary) . '</description>' . "\n";
    echo '</item>' . "\n";
}

echo '</channel>' . "\n";
echo '</rss>' . "\n";
