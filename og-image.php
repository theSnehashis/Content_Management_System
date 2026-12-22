<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$slug = trim((string) ($_GET['slug'] ?? ''));
$siteName = site_setting('site_name', 'Fieldnotes');
$title = $siteName;
$category = 'Journal';
$authorName = '';

if ($slug !== '') {
    $stmt = db()->prepare("SELECT p.title, p.category, a.name AS author_name FROM posts p JOIN authors a ON a.id = p.author_id WHERE p.slug = :s AND p.status = 'published' LIMIT 1");
    $stmt->execute(['s' => $slug]);
    if ($row = $stmt->fetch()) {
        $title = (string) $row['title'];
        $category = (string) $row['category'];
        $authorName = (string) $row['author_name'];
    }
}

$x = static fn (string $v): string => htmlspecialchars($v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
$lines = explode("\n", wordwrap($title, 28, "\n", true));
$lines = array_slice($lines, 0, 3);

header('Content-Type: image/svg+xml; charset=UTF-8');
header('Cache-Control: public, max-age=86400');

echo '<svg xmlns="http://www.w3.org/2000/svg" width="1200" height="630" viewBox="0 0 1200 630">';
echo '<defs><linearGradient id="bg" x1="0" y1="0" x2="1" y2="1"><stop offset="0%" stop-color="#16211c"/><stop offset="100%" stop-color="#28382f"/></linearGradient></defs>';
echo '<rect width="1200" height="630" fill="url(#bg)"/>';
echo '<circle cx="1050" cy="120" r="240" fill="#d6ad66" opacity="0.1"/>';
echo '<rect x="64" y="64" width="1072" height="502" rx="22" fill="none" stroke="#d6ad66" stroke-opacity="0.32" stroke-width="1.5"/>';
echo '<text x="110" y="138" fill="#d6ad66" font-family="monospace" font-size="22" letter-spacing="4">' . $x(strtoupper($siteName . ' · ' . $category)) . '</text>';
$y = 260;
foreach ($lines as $line) {
    echo '<text x="110" y="' . $y . '" fill="#f3f0e8" font-family="Georgia, serif" font-size="68" font-weight="500">' . $x($line) . '</text>';
    $y += 82;
}
if ($authorName !== '') {
    echo '<text x="110" y="510" fill="#d6ad66" font-family="sans-serif" font-size="26">By ' . $x($authorName) . '</text>';
}
echo '<text x="1090" y="510" text-anchor="end" fill="#f3f0e8" opacity="0.6" font-family="Georgia, serif" font-style="italic" font-size="30">f.</text>';
echo '</svg>';
