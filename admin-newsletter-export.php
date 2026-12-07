<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

require_admin();
$subscribers = db()->query(
    "SELECT email, status, created_at, confirmed_at FROM newsletter_subscribers WHERE status = 'active' ORDER BY created_at DESC"
)->fetchAll(PDO::FETCH_ASSOC);
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="fieldnotes-subscribers-' . date('Y-m-d') . '.csv"');
$output = fopen('php://output', 'wb');
if ($output === false) {
    throw new RuntimeException('The subscriber export stream could not be opened.');
}
fputcsv($output, ['email', 'status', 'created_at', 'confirmed_at']);
foreach ($subscribers as $subscriber) {
    fputcsv($output, array_map('csv_safe_cell', array_values($subscriber)), ',', '"', '');
}
fclose($output);
