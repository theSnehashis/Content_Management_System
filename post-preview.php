<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

require_author();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Use the story editor to preview a story.');
}
verify_csrf();

$title = trim((string) ($_POST['title'] ?? ''));
$category = trim((string) ($_POST['category'] ?? ''));
$excerptText = trim((string) ($_POST['excerpt'] ?? ''));
$content = sanitize_rich_html((string) ($_POST['content'] ?? ''));
$featuredImage = (string) ($_POST['featured_image_existing'] ?? '');
if (!preg_match('#^uploads/[a-f0-9]{32}\.(jpg|png|webp)$#', $featuredImage)) {
    $featuredImage = '';
}
if ($title === '' || strlen($title) > 180 || $content === '') {
    http_response_code(422);
    exit('Add a title and story content before previewing.');
}

$pageTitle = $title . ' · Preview';
$estimatedReadMinutes = max(1, (int) ceil(str_word_count(strip_tags($content)) / 220));
$activePage = '';
require __DIR__ . '/includes/header.php';
?>
<article class="article-page">
    <p class="review-notice">Preview only — this story is not public.</p>
    <header class="article-header">
        <p class="eyebrow"><span class="eyebrow-line"></span><?= h($category) ?></p>
        <h1><?= h($title) ?></h1>
        <?php if ($excerptText !== ''): ?><p class="article-deck"><?= h($excerptText) ?></p><?php endif; ?>
        <div class="article-byline"><span class="reading-time"><?= $estimatedReadMinutes ?> min read</span></div>
    </header>
    <?php if ($featuredImage !== ''): ?><img class="article-featured-image" src="<?= h($featuredImage) ?>" alt="Featured image for <?= h($title) ?>"><?php endif; ?>
    <div class="article-layout"><div class="article-content"><?= $content ?></div></div>
</article>
<?php require __DIR__ . '/includes/footer.php'; ?>
