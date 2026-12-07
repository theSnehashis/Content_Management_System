<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

require_admin();
$report = (string) ($_GET['report'] ?? '');
$queries = [
    'monthly' => "SELECT DATE_FORMAT(published_at, '%Y-%m') AS month, COUNT(*) AS articles FROM posts WHERE status = 'published' GROUP BY month ORDER BY month DESC",
    'authors' => "SELECT a.name AS author, COUNT(p.id) AS articles, SUM(p.status = 'published') AS published FROM authors a LEFT JOIN posts p ON p.author_id = a.id AND p.status <> 'trash' GROUP BY a.id, a.name ORDER BY articles DESC",
    'categories' => "SELECT c.name AS category, COUNT(DISTINCT p.id) AS articles FROM categories c LEFT JOIN post_categories pc ON pc.category_id = c.id LEFT JOIN posts p ON p.id = pc.post_id AND p.status = 'published' GROUP BY c.id, c.name ORDER BY articles DESC",
    'popular' => "SELECT p.title, COUNT(DISTINCT v.id) AS views, COUNT(DISTINCT c.id) AS comments FROM posts p LEFT JOIN post_views v ON v.post_id = p.id LEFT JOIN comments c ON c.post_id = p.id AND c.status = 'approved' WHERE p.status = 'published' GROUP BY p.id ORDER BY views DESC, comments DESC",
];
if (!isset($queries[$report])) {
    http_response_code(400);
    exit('Choose a supported report type.');
}
$rows = db()->query($queries[$report])->fetchAll(PDO::FETCH_ASSOC);
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="fieldnotes-' . $report . '-' . date('Y-m-d') . '.csv"');
$output = fopen('php://output', 'wb');
if ($output === false) {
    throw new RuntimeException('The report export stream could not be opened.');
}
if ($rows !== []) {
    fputcsv($output, array_keys($rows[0]));
    foreach ($rows as $row) {
        $safeRow = array_map(static function ($value): string {
            $cell = (string) $value;
            return preg_match('/^[=+\-@]/', $cell) ? "'" . $cell : $cell;
        }, array_values($row));
        fputcsv($output, $safeRow);
    }
}
fclose($output);
