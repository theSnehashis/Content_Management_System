<?php
declare(strict_types=1);
http_response_code(403);
require_once __DIR__ . '/includes/bootstrap.php';
$pageTitle = 'Access restricted';
require __DIR__ . '/includes/header.php';
?>
<section class="empty-state not-found editorial-error-state">
    <svg class="error-illustration" viewBox="0 0 220 140" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
        <rect x="24" y="22" width="172" height="96" rx="14" stroke="currentColor" stroke-width="1.4" opacity="0.28"/>
        <rect x="86" y="64" width="48" height="36" rx="8" stroke="var(--green)" stroke-width="1.6"/>
        <path d="M96 64V54C96 46.268 102.268 40 110 40C117.732 40 124 46.268 124 54V64" stroke="var(--orange)" stroke-width="1.6" stroke-linecap="round"/>
        <circle cx="110" cy="82" r="4" fill="var(--green)"/>
    </svg>
    <p class="eyebrow">403 · Restricted area</p>
    <h1>This desk is private.</h1>
    <p>You don't have permission to view this page with your current account.</p>
    <div class="form-actions-inline" style="justify-content:center;margin-top:10px;">
        <a class="button button-dark" href="index.php">Back to the journal ↗</a>
        <a class="button button-outline" href="login.php">Sign in</a>
    </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
