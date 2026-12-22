<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$author = require_author();
$postId = filter_var($_GET['post_id'] ?? '', FILTER_VALIDATE_INT);
$revId = filter_var($_GET['revision_id'] ?? '', FILTER_VALIDATE_INT);
if (!$postId || !$revId) {
    http_response_code(400);
    exit('Invalid revision comparison parameters.');
}

$pdo = db();
$postStmt = $pdo->prepare('SELECT id, author_id, title, excerpt, content, updated_at FROM posts WHERE id = ? LIMIT 1');
$postStmt->execute([$postId]);
$post = $postStmt->fetch();
if (!$post || (!author_can_manage_posts($author['id']) && (int) $post['author_id'] !== (int) $author['id'])) {
    forbidden();
}

$revStmt = $pdo->prepare(
    'SELECT r.*, a.name AS editor_name FROM post_revisions r
     LEFT JOIN authors a ON a.id = r.editor_id WHERE r.id = ? AND r.post_id = ? LIMIT 1'
);
$revStmt->execute([$revId, $postId]);
$revision = $revStmt->fetch();
if (!$revision) {
    http_response_code(404);
    exit('Revision not found.');
}

function simple_word_diff(string $oldText, string $newText): string
{
    $a = preg_split('/\s+/', trim(strip_tags($oldText))) ?: [];
    $b = preg_split('/\s+/', trim(strip_tags($newText))) ?: [];
    $out = [];
    $i = 0; $j = 0;
    $lenA = count($a); $lenB = count($b);
    while ($i < $lenA && $j < $lenB) {
        if ($a[$i] === $b[$j]) {
            $out[] = h($b[$j]);
            $i++; $j++;
        } elseif (isset($b[$j + 1]) && $a[$i] === $b[$j + 1]) {
            $out[] = '<ins class="diff-ins">' . h($b[$j]) . '</ins>';
            $j++;
        } elseif (isset($a[$i + 1]) && $a[$i + 1] === $b[$j]) {
            $out[] = '<del class="diff-del">' . h($a[$i]) . '</del>';
            $i++;
        } else {
            $out[] = '<del class="diff-del">' . h($a[$i]) . '</del> <ins class="diff-ins">' . h($b[$j]) . '</ins>';
            $i++; $j++;
        }
    }
    while ($i < $lenA) $out[] = '<del class="diff-del">' . h($a[$i++]) . '</del>';
    while ($j < $lenB) $out[] = '<ins class="diff-ins">' . h($b[$j++]) . '</ins>';
    return implode(' ', $out);
}

$pageTitle = 'Revision diff';
$activePage = 'dashboard';
require __DIR__ . '/includes/header.php';
?>
<section class="dashboard">
    <a class="back-link" href="post-edit.php?id=<?= (int) $postId ?>">← Back to story editor</a>
    <div class="dashboard-list-heading">
        <div>
            <p class="eyebrow"><span class="eyebrow-line"></span>Revision comparison</p>
            <h1><?= h((string) $post['title']) ?></h1>
            <p class="dashboard-welcome">Comparing revision from <?= h(format_date((string) $revision['created_at'])) ?> by <?= h((string) ($revision['editor_name'] ?? 'Previous editor')) ?> against the current version.</p>
        </div>
        <form action="post-revision-action.php" method="post" onsubmit="return confirm('Restore this earlier version?');">
            <?= csrf_field() ?>
            <input type="hidden" name="post_id" value="<?= (int) $postId ?>">
            <input type="hidden" name="revision_id" value="<?= (int) $revId ?>">
            <button class="button button-dark" type="submit">Restore this revision</button>
        </form>
    </div>

    <div class="diff-grid">
        <section class="taxonomy-panel">
            <h2>Saved Revision</h2>
            <p><strong><?= h((string) $revision['title']) ?></strong></p>
            <div class="diff-body"><?= nl2br(h(trim(strip_tags((string) $revision['content'])))) ?></div>
        </section>
        <section class="taxonomy-panel">
            <h2>Current Version (Highlighted Changes)</h2>
            <p><strong><?= simple_word_diff((string) $revision['title'], (string) $post['title']) ?></strong></p>
            <div class="diff-body"><?= simple_word_diff((string) $revision['content'], (string) $post['content']) ?></div>
        </section>
    </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
