<?php
declare(strict_types=1);
http_response_code(404);
require_once __DIR__ . '/includes/bootstrap.php';
$pageTitle = 'Page not found';
require __DIR__ . '/includes/header.php';
?>
<section class="empty-state not-found">
    <span class="empty-icon">↗</span>
    <p class="eyebrow">404 · Page not found</p>
    <h1>This page seems to have wandered off.</h1>
    <p>The address may be outdated, or the page may have moved.</p>
    <a class="button button-dark" href="index.php">Back to the journal</a>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
