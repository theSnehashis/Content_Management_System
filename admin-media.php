<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$author = require_author();
$connection = db();
$errors = [];
$uploadDirectory = __DIR__ . DIRECTORY_SEPARATOR . 'uploads';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'upload') {
        $file = $_FILES['media_file'] ?? null;
        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
            || !is_uploaded_file((string) ($file['tmp_name'] ?? '')) || (int) $file['size'] > 5242880) {
            $errors[] = 'Choose a valid image file no larger than 5 MB.';
        } else {
            $allowedTypes = ['image/jpeg', 'image/png', 'image/webp'];
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
            $image = in_array($mime, $allowedTypes, true) ? @getimagesize($file['tmp_name']) : false;
            if (!$image || $image[0] < 1 || $image[1] < 1 || $image[0] > 8000 || $image[1] > 8000 || $image['mime'] !== $mime) {
                $errors[] = 'Only verified JPEG, PNG, or WebP images up to 8000 × 8000 pixels are supported.';
            } else {
                if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0755, true) && !is_dir($uploadDirectory)) {
                    throw new RuntimeException('The media upload directory could not be created.');
                }
                $extension = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime];
                $fileName = bin2hex(random_bytes(16)) . '.' . $extension;
                $relativePath = 'uploads/' . $fileName;
                $absolutePath = $uploadDirectory . DIRECTORY_SEPARATOR . $fileName;
                if (!move_uploaded_file($file['tmp_name'], $absolutePath)) {
                    throw new RuntimeException('The media file could not be saved.');
                }
                $connection->beginTransaction();
                try {
                    $insert = $connection->prepare(
                        'INSERT INTO media_files (uploaded_by, file_path, original_name, mime_type, file_size, width, height)
                         VALUES (:uploaded_by, :file_path, :original_name, :mime_type, :file_size, :width, :height)'
                    );
                    $insert->execute([
                        'uploaded_by' => $author['id'],
                        'file_path' => $relativePath,
                        'original_name' => basename((string) $file['name']),
                        'mime_type' => $mime,
                        'file_size' => (int) $file['size'],
                        'width' => $image[0],
                        'height' => $image[1],
                    ]);
                    $mediaId = (int) $connection->lastInsertId();
                    log_activity($connection, (int) $author['id'], 'media_uploaded', 'media', $mediaId, ['name' => basename((string) $file['name'])]);
                    $connection->commit();
                } catch (Throwable $exception) {
                    if ($connection->inTransaction()) {
                        $connection->rollBack();
                    }
                    if (is_file($absolutePath)) {
                        unlink($absolutePath);
                    }
                    throw $exception;
                }
                flash('success', 'Image added to the media library.');
                redirect('admin-media.php');
            }
        }
    } elseif ($action === 'update_meta') {
        $mediaId = filter_var($_POST['id'] ?? '', FILTER_VALIDATE_INT);
        if (!$mediaId || $mediaId < 1) {
            flash('error', 'Choose a media file first.');
            redirect('admin-media.php');
        }
        $title = substr(trim((string) ($_POST['title'] ?? '')), 0, 180);
        $alt = substr(trim((string) ($_POST['alt_text'] ?? '')), 0, 255);
        $caption = substr(trim((string) ($_POST['caption'] ?? '')), 0, 320);
        $folder = substr(trim((string) ($_POST['folder'] ?? 'general')), 0, 60) ?: 'general';
        $fx = max(0, min(100, (int) ($_POST['focal_x'] ?? 50)));
        $fy = max(0, min(100, (int) ($_POST['focal_y'] ?? 50)));
        $connection->prepare('UPDATE media_files SET title = ?, alt_text = ?, caption = ?, folder = ?, focal_x = ?, focal_y = ? WHERE id = ?')
            ->execute([$title, $alt, $caption, $folder, $fx, $fy, $mediaId]);
        flash('success', 'Media metadata and focal point saved.');
        redirect('admin-media.php');
    } elseif ($action === 'delete') {
        $mediaId = filter_var($_POST['id'] ?? '', FILTER_VALIDATE_INT);
        if (!$mediaId || $mediaId < 1) {
            flash('error', 'Choose a media file to delete.');
            redirect('admin-media.php');
        }
        $connection->beginTransaction();
        $find = $connection->prepare('SELECT * FROM media_files WHERE id = :id FOR UPDATE');
        $find->execute(['id' => $mediaId]);
        $media = $find->fetch();
        if (!$media) {
            $connection->rollBack();
            flash('error', 'That media file no longer exists.');
            redirect('admin-media.php');
        }
        if ($author['role'] === 'author' && (int) $media['uploaded_by'] !== (int) $author['id']) {
            $connection->rollBack();
            forbidden();
        }
        $reference = $connection->prepare(
            'SELECT
                (SELECT COUNT(*) FROM posts WHERE featured_image = :post_path) +
                (SELECT COUNT(*) FROM post_revisions WHERE featured_image = :revision_path)'
        );
        $reference->execute(['post_path' => $media['file_path'], 'revision_path' => $media['file_path']]);
        if ((int) $reference->fetchColumn() > 0) {
            $connection->rollBack();
            flash('error', 'This image is still used by a story or revision and cannot be deleted.');
            redirect('admin-media.php');
        }
        if (!preg_match('/^uploads\/[a-f0-9]{32}\.(jpg|png|webp)$/i', (string) $media['file_path'])) {
            $connection->rollBack();
            throw new RuntimeException('The media record contains an unexpected file path.');
        }
        $delete = $connection->prepare('DELETE FROM media_files WHERE id = :id');
        $delete->execute(['id' => $mediaId]);
        log_activity($connection, (int) $author['id'], 'media_deleted', 'media', $mediaId, ['name' => $media['original_name']]);
        $connection->commit();
        $absolutePath = $uploadDirectory . DIRECTORY_SEPARATOR . basename((string) $media['file_path']);
        if (is_file($absolutePath) && !unlink($absolutePath)) {
            throw new RuntimeException('The media record was deleted, but its file could not be removed from disk.');
        }
        flash('success', 'Media file deleted.');
        redirect('admin-media.php');
    } else {
        flash('error', 'That media action is not supported.');
        redirect('admin-media.php');
    }
}

$search = trim((string) ($_GET['q'] ?? ''));
if (strlen($search) > 120) {
    $search = substr($search, 0, 120);
}
$folderFilter = trim((string) ($_GET['folder'] ?? ''));
$unusedOnly = isset($_GET['unused']) && $_GET['unused'] === '1';
$page = max(1, (int) ($_GET['page'] ?? 1));
$pageSize = 24;
$clauses = [];
$params = [];
if ($search !== '') {
    $clauses[] = '(m.original_name LIKE :search_name OR m.file_path LIKE :search_path OR m.alt_text LIKE :search_alt)';
    $params['search_name'] = '%' . $search . '%';
    $params['search_path'] = '%' . $search . '%';
    $params['search_alt'] = '%' . $search . '%';
}
if ($folderFilter !== '') {
    $clauses[] = 'm.folder = :folder';
    $params['folder'] = $folderFilter;
}
if ($unusedOnly) {
    $clauses[] = '((SELECT COUNT(*) FROM posts p WHERE p.featured_image = m.file_path) + (SELECT COUNT(*) FROM post_revisions r WHERE r.featured_image = m.file_path)) = 0';
}
$where = $clauses === [] ? '' : ' WHERE ' . implode(' AND ', $clauses);
$countQuery = $connection->prepare('SELECT COUNT(*) FROM media_files m' . $where);
$countQuery->execute($params);
$total = (int) $countQuery->fetchColumn();
$pageCount = max(1, (int) ceil($total / $pageSize));
$page = min($page, $pageCount);
$mediaQuery = $connection->prepare(
    'SELECT m.*, a.name AS uploader_name,
        ((SELECT COUNT(*) FROM posts p WHERE p.featured_image = m.file_path) +
         (SELECT COUNT(*) FROM post_revisions r WHERE r.featured_image = m.file_path)) AS reference_count
     FROM media_files m LEFT JOIN authors a ON a.id = m.uploaded_by' . $where . '
     ORDER BY m.created_at DESC, m.id DESC LIMIT :limit OFFSET :offset'
);
foreach ($params as $pk => $pv) {
    $mediaQuery->bindValue(':' . $pk, $pv, PDO::PARAM_STR);
}
$mediaQuery->bindValue(':limit', $pageSize, PDO::PARAM_INT);
$mediaQuery->bindValue(':offset', ($page - 1) * $pageSize, PDO::PARAM_INT);
$mediaQuery->execute();
$mediaFiles = $mediaQuery->fetchAll();
$folders = $connection->query('SELECT DISTINCT folder FROM media_files ORDER BY folder')->fetchAll(PDO::FETCH_COLUMN);

$pageTitle = 'Media library';
$activePage = 'admin';
require __DIR__ . '/includes/header.php';
?>
<section class="dashboard admin-dashboard">
    <a class="back-link" href="<?= $author['role'] === 'super_admin' ? 'admin.php' : 'dashboard.php' ?>">← Back to workspace</a>
    <div class="dashboard-list-heading"><div><p class="eyebrow">Shared images</p><h1>Media library</h1></div><span class="status-pill"><?= number_format($total) ?> files</span></div>
    <?php if ($errors !== []): ?><div class="form-errors" role="alert"><ul><?php foreach ($errors as $error): ?><li><?= h($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
    <form class="settings-form media-upload-form" method="post" enctype="multipart/form-data">
        <?= csrf_field() ?><input type="hidden" name="action" value="upload">
        <label>Add an image<input type="file" name="media_file" accept="image/jpeg,image/png,image/webp" required><small>Verified JPEG, PNG, or WebP · 5 MB maximum · 8000 × 8000 pixels maximum</small></label>
        <button class="button button-dark" type="submit">Upload to library</button>
    </form>
    <form class="media-search" method="get" role="search">
        <label for="media-search-input">Search</label><input id="media-search-input" type="search" name="q" value="<?= h($search) ?>" maxlength="120" placeholder="File name or alt text">
        <select name="folder"><option value="">All folders</option><?php foreach ($folders as $fld): ?><option value="<?= h((string) $fld) ?>" <?= $folderFilter === $fld ? 'selected' : '' ?>><?= h(ucfirst((string) $fld)) ?></option><?php endforeach; ?></select>
        <label class="checkbox-label"><input type="checkbox" name="unused" value="1" <?= $unusedOnly ? 'checked' : '' ?>> Unused only</label>
        <button class="button button-outline" type="submit">Filter</button>
    </form>
    <?php if ($mediaFiles === []): ?><div class="empty-state dashboard-empty"><h3>No matching media files.</h3><p>Upload an image or try a different search.</p></div><?php else: ?>
        <div class="media-grid">
        <?php foreach ($mediaFiles as $media): ?>
            <article class="media-card">
                <img src="<?= h((string) $media['file_path']) ?>" alt="<?= h((string) ($media['alt_text'] ?? '')) ?>" style="object-position: <?= (int) ($media['focal_x'] ?? 50) ?>% <?= (int) ($media['focal_y'] ?? 50) ?>%;" loading="lazy">
                <div class="media-card-info"><strong title="<?= h((string) $media['original_name']) ?>"><?= h((string) $media['original_name']) ?></strong>
                    <span><?= (int) $media['width'] ?> × <?= (int) $media['height'] ?> · <?= number_format((int) $media['file_size'] / 1024) ?> KB · <?= h((string) ($media['folder'] ?? 'general')) ?></span>
                    <span>Added by <?= h((string) ($media['uploader_name'] ?? 'Previous account')) ?> · <?= h(format_date((string) $media['created_at'])) ?></span>
                    <details class="media-meta-details">
                        <summary>Edit alt text, caption &amp; focal point</summary>
                        <form method="post" class="form-stack" style="margin-top:8px;">
                            <?= csrf_field() ?><input type="hidden" name="action" value="update_meta"><input type="hidden" name="id" value="<?= (int) $media['id'] ?>">
                            <input name="title" placeholder="Title" value="<?= h((string) ($media['title'] ?? '')) ?>">
                            <input name="alt_text" placeholder="Alt text for accessibility" value="<?= h((string) ($media['alt_text'] ?? '')) ?>">
                            <input name="caption" placeholder="Caption" value="<?= h((string) ($media['caption'] ?? '')) ?>">
                            <input name="folder" placeholder="Folder (e.g. editorial)" value="<?= h((string) ($media['folder'] ?? 'general')) ?>">
                            <div style="display:flex;gap:6px;"><input type="number" name="focal_x" min="0" max="100" value="<?= (int) ($media['focal_x'] ?? 50) ?>" title="Focal X %"><input type="number" name="focal_y" min="0" max="100" value="<?= (int) ($media['focal_y'] ?? 50) ?>" title="Focal Y %"></div>
                            <button class="button button-outline" type="submit">Save metadata</button>
                        </form>
                    </details>
                    <?php if ((int) $media['reference_count'] > 0): ?><span class="media-in-use">Used by <?= (int) $media['reference_count'] ?> story or revision<?= (int) $media['reference_count'] === 1 ? '' : 's' ?></span><?php else: ?>
                        <form method="post" onsubmit="return confirm('Permanently delete this media file?');"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $media['id'] ?>"><button class="text-link" type="submit">Delete file</button></form>
                    <?php endif; ?>
                </div>
            </article>
        <?php endforeach; ?>
        </div>
        <?php if ($pageCount > 1): ?><nav class="pagination" aria-label="Media pages"><?php for ($number = 1; $number <= $pageCount; $number++): ?><a class="<?= $number === $page ? 'is-active' : '' ?>" href="?<?= http_build_query(['q' => $search, 'page' => $number]) ?>"><?= $number ?></a><?php endfor; ?></nav><?php endif; ?>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
