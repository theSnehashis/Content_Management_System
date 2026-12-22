<?php
declare(strict_types=1);
http_response_code(404);
require_once __DIR__ . '/includes/bootstrap.php';
$pageTitle = 'Page not found';
require __DIR__ . '/includes/header.php';
?>
<section class="empty-state not-found editorial-error-state">
    <svg class="error-illustration" viewBox="0 0 220 140" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
        <rect x="24" y="22" width="172" height="96" rx="14" stroke="currentColor" stroke-width="1.4" opacity="0.28"/>
        <circle cx="88" cy="64" r="24" stroke="var(--orange)" stroke-width="1.6"/>
        <path d="M52 104C68 78 96 76 124 94C144 106 164 84 180 68" stroke="var(--green)" stroke-width="1.6" stroke-linecap="round"/>
        <circle cx="152" cy="48" r="6" fill="var(--orange)" opacity="0.7"/>
        <path d="M38 38H58M38 46H50" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" opacity="0.4"/>
    </svg>
    <p class="eyebrow">404 · Page not found</p>
    <h1>This page seems to have wandered off.</h1>
    <p>The address may be outdated, or the page may have moved.</p>
    <div class="form-actions-inline" style="justify-content:center;margin-top:10px;">
        <a class="button button-dark" href="index.php">Back to the journal ↗</a>
        <button class="button button-outline" type="button" onclick="document.getElementById('open-command-palette')?.click()">Search stories</button>
    </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
