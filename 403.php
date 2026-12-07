<?php
declare(strict_types=1);
http_response_code(403);
require_once __DIR__ . '/includes/bootstrap.php';
$pageTitle = 'Access denied';
require __DIR__ . '/includes/header.php';
?>
<section class="empty-state not-found">
    <span class="empty-icon">⊘</span>
    <p class="eyebrow">403 · Access denied</p>
    <h1>This area is for authorized members.</h1>
    <p>You do not have permission to view this page.</p>
    <a class="button button-dark" href="index.php">Back to the journal</a>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
