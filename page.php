<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$slug = trim((string) ($_GET['slug'] ?? ''));
$stmt = db()->prepare("SELECT id, title, slug, content, meta_description, updated_at FROM pages WHERE slug = :slug AND status = 'published' LIMIT 1");
$stmt->execute(['slug' => $slug]);
$pageRow = $stmt->fetch();

if (!$pageRow) {
    $redir = lookup_redirect('/page/' . $slug . '/');
    if ($redir) {
        header('Location: ' . $redir['target_path'], true, (int) $redir['status_code']);
        exit;
    }
    http_response_code(404);
    require __DIR__ . '/404.php';
    exit;
}

$pageTitle = (string) $pageRow['title'];
$pageMetaDescription = (string) ($pageRow['meta_description'] !== '' ? $pageRow['meta_description'] : site_setting('site_description', ''));
$canonicalUrl = page_url((string) $pageRow['slug']);
$activePage = 'page-' . $pageRow['slug'];
require __DIR__ . '/includes/header.php';
?>
<article class="article-page static-page">
    <a class="back-link" href="index.php">← Back to the journal</a>
    <header class="article-header">
        <p class="eyebrow"><span class="eyebrow-line"></span><?= h(site_setting('site_name', 'Fieldnotes')) ?></p>
        <h1><?= h((string) $pageRow['title']) ?></h1>
        <p class="field-help">Last updated <?= h(format_date((string) $pageRow['updated_at'])) ?></p>
    </header>
    <div class="article-content static-page-content"><?= sanitize_article_html((string) $pageRow['content']) ?></div>
</article>
<?php require __DIR__ . '/includes/footer.php'; ?>
