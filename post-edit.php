<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$author = require_author();
$editorialAccess = author_can_manage_posts($author['id']);
$rawPostId = $_GET['id'] ?? null;
if ($rawPostId !== null && filter_var($rawPostId, FILTER_VALIDATE_INT) === false) {
    http_response_code(400);
    exit('Invalid story identifier.');
}
$postId = $rawPostId !== null ? (int) $rawPostId : null;
$post = null;

if ($postId !== null) {
    $statement = $editorialAccess
        ? db()->prepare('SELECT * FROM posts WHERE id = :id LIMIT 1')
        : db()->prepare('SELECT * FROM posts WHERE id = :id AND author_id = :author_id LIMIT 1');
    $statement->execute($editorialAccess
        ? ['id' => $postId]
        : ['id' => $postId, 'author_id' => $author['id']]);
    $post = $statement->fetch();
    if (!$post) {
        flash('error', 'That story could not be found in your studio.');
        redirect('dashboard.php');
    }
}

$title = (string) ($post['title'] ?? '');
$category = (string) ($post['category'] ?? '');
$categoryIds = [];
$tagIds = [];
$categoryOptions = db()->query(
    'SELECT c.id, c.name, p.name AS parent_name FROM categories c
     LEFT JOIN categories p ON p.id = c.parent_id ORDER BY COALESCE(p.name, c.name), c.parent_id IS NOT NULL, c.name'
)->fetchAll();
$tagOptions = db()->query('SELECT id, name FROM tags ORDER BY name')->fetchAll();
$mediaOptions = db()->query('SELECT id, file_path, original_name FROM media_files ORDER BY created_at DESC LIMIT 100')->fetchAll();
$excerptText = (string) ($post['excerpt'] ?? '');
$content = (string) ($post['content'] ?? '');
$contentFormat = (string) ($post['content_format'] ?? 'plain');
$featuredImage = $post['featured_image'] ?? null;
$featuredMediaId = '';
if ($featuredImage !== null) {
    $currentMediaQuery = db()->prepare('SELECT id FROM media_files WHERE file_path = :path LIMIT 1');
    $currentMediaQuery->execute(['path' => $featuredImage]);
    $featuredMediaId = (string) ($currentMediaQuery->fetchColumn() ?: '');
}
$seoTitle = (string) ($post['seo_title'] ?? '');
$metaDescription = (string) ($post['meta_description'] ?? '');
$scheduledInput = !empty($post['scheduled_at']) ? date('Y-m-d\TH:i', strtotime((string) $post['scheduled_at'])) : '';
$status = (string) ($post['status'] ?? 'draft');
$isFeatured = !empty($post['is_featured']);
if ($post !== null) {
    $selectedCategories = db()->prepare('SELECT category_id FROM post_categories WHERE post_id = :post_id');
    $selectedCategories->execute(['post_id' => $postId]);
    $categoryIds = array_map('intval', $selectedCategories->fetchAll(PDO::FETCH_COLUMN));
    if ($categoryIds === []) {
        foreach ($categoryOptions as $option) {
            if ((string) $option['name'] === $category) {
                $categoryIds[] = (int) $option['id'];
                break;
            }
        }
    }
    $selectedTags = db()->prepare('SELECT tag_id FROM post_tags WHERE post_id = :post_id');
    $selectedTags->execute(['post_id' => $postId]);
    $tagIds = array_map('intval', $selectedTags->fetchAll(PDO::FETCH_COLUMN));
}
if (!$editorialAccess && in_array($status, ['published', 'scheduled'], true)) {
    $status = 'pending';
}
$errors = [];
$uploadTemporaryPath = null;
$savedUploadPath = null;
$uploadMetadata = null;
$selectedMediaPath = null;
$removeFeaturedImage = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $title = trim((string) ($_POST['title'] ?? ''));
    $categoryIds = positive_id_list($_POST['categories'] ?? []);
    $tagIds = positive_id_list($_POST['tags'] ?? []);
    $excerptText = trim((string) ($_POST['excerpt'] ?? ''));
    $content = sanitize_article_html((string) ($_POST['content'] ?? ''));
    $contentFormat = 'html';
    $seoTitle = trim((string) ($_POST['seo_title'] ?? ''));
    $metaDescription = trim((string) ($_POST['meta_description'] ?? ''));
    $scheduledInput = trim((string) ($_POST['scheduled_at'] ?? ''));
    $status = (string) ($_POST['status'] ?? 'draft');
    $isFeatured = $editorialAccess ? isset($_POST['is_featured']) : !empty($post['is_featured']);
    $removeFeaturedImage = isset($_POST['remove_featured_image']);
    $featuredMediaId = trim((string) ($_POST['featured_media_id'] ?? ''));
    if ($removeFeaturedImage) {
        $featuredMediaId = '';
    }
    $scheduledAt = null;

    if ($featuredMediaId !== '') {
        $selectedMediaId = filter_var($featuredMediaId, FILTER_VALIDATE_INT);
        if ($selectedMediaId === false || $selectedMediaId < 1) {
            $errors[] = 'Choose a valid image from the media library.';
        } else {
            $selectedMediaQuery = db()->prepare('SELECT file_path FROM media_files WHERE id = :id LIMIT 1');
            $selectedMediaQuery->execute(['id' => $selectedMediaId]);
            $selectedMediaPath = $selectedMediaQuery->fetchColumn() ?: null;
            if ($selectedMediaPath === null) {
                $errors[] = 'The selected media file no longer exists.';
            }
        }
    }

    if ($title === '' || strlen($title) > 180) {
        $errors[] = 'Your title must be between 1 and 180 characters.';
    }
    $selectedCategoryNames = [];
    foreach ($categoryIds as $categoryId) {
        $categoryLookup = db()->prepare('SELECT name FROM categories WHERE id = :id LIMIT 1');
        $categoryLookup->execute(['id' => $categoryId]);
        $categoryName = $categoryLookup->fetchColumn();
        if ($categoryName === false) {
            $errors[] = 'One of the selected categories no longer exists.';
            break;
        }
        $selectedCategoryNames[] = (string) $categoryName;
    }
    if ($categoryIds === []) {
        $errors[] = 'Select at least one category.';
    } elseif (strlen($selectedCategoryNames[0]) > 60) {
        $errors[] = 'The selected category name is too long for this story.';
    } else {
        $category = $selectedCategoryNames[0];
    }
    foreach ($tagIds as $tagId) {
        $tagLookup = db()->prepare('SELECT id FROM tags WHERE id = :id LIMIT 1');
        $tagLookup->execute(['id' => $tagId]);
        if (!$tagLookup->fetchColumn()) {
            $errors[] = 'One of the selected tags no longer exists.';
            break;
        }
    }
    if (strlen($excerptText) > 320) {
        $errors[] = 'Keep the story summary under 320 characters.';
    }
    if (strlen($seoTitle) > 180 || strlen($metaDescription) > 320) {
        $errors[] = 'SEO title must be under 180 characters and description under 320 characters.';
    }
    if (trim(strip_tags($content)) === '') {
        $errors[] = 'Write a little something before saving your story.';
    }
    $allowedStatuses = $editorialAccess
        ? ['draft', 'pending', 'published', 'scheduled']
        : ['draft', 'pending'];
    if (!in_array($status, $allowedStatuses, true)) {
        $errors[] = $editorialAccess
            ? 'Choose a valid story status.'
            : 'Authors can save drafts or submit stories for administrator review.';
    }
    if ($status === 'scheduled') {
        $scheduleDate = DateTime::createFromFormat('Y-m-d\TH:i', $scheduledInput);
        $dateErrors = DateTime::getLastErrors();
        if (!$scheduleDate || ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0))
            || $scheduleDate->getTimestamp() <= time()) {
            $errors[] = 'Choose a valid future date and time to schedule this story.';
        } else {
            $scheduledAt = $scheduleDate->format('Y-m-d H:i:s');
        }
    }

    if (isset($_FILES['featured_image']) && $_FILES['featured_image']['error'] !== UPLOAD_ERR_NO_FILE) {
        $file = $_FILES['featured_image'];
        if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name']) || $file['size'] > 5242880) {
            $errors[] = 'The featured image could not be uploaded or exceeds the 5 MB limit.';
        } else {
            $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
            $imageInfo = isset($extensions[$mime]) ? @getimagesize($file['tmp_name']) : false;
            if (!$imageInfo || $imageInfo[0] < 1 || $imageInfo[1] < 1 || $imageInfo[0] > 8000 || $imageInfo[1] > 8000) {
                $errors[] = 'Use a valid JPEG, PNG, or WebP image no larger than 8000 × 8000 pixels.';
            } elseif ($imageInfo['mime'] !== $mime) {
                $errors[] = 'The uploaded file type could not be verified.';
            } else {
                $uploadTemporaryPath = $file['tmp_name'];
                $uploadMetadata = [
                    'original_name' => function_exists('mb_substr')
                        ? mb_substr(basename((string) $file['name']), 0, 255, 'UTF-8')
                        : substr(basename((string) $file['name']), 0, 255),
                    'mime_type' => $mime,
                    'file_size' => (int) $file['size'],
                    'width' => (int) $imageInfo[0],
                    'height' => (int) $imageInfo[1],
                ];
            }
        }
    }
    if ($uploadTemporaryPath !== null && $selectedMediaPath !== null) {
        $errors[] = 'Choose either a new upload or a library image, not both.';
    }

    if ($errors === []) {
        if ($excerptText === '') {
            $excerptText = excerpt(strip_tags($content), 220);
        }

        $baseSlug = slugify($title);
        $slug = $baseSlug;
        $suffix = 2;
        while (true) {
            $slugQuery = 'SELECT id FROM posts WHERE slug = :slug';
            $slugParams = ['slug' => $slug];
            if ($postId !== null) {
                $slugQuery .= ' AND id <> :post_id';
                $slugParams['post_id'] = $postId;
            }
            $slugCheck = db()->prepare($slugQuery . ' LIMIT 1');
            $slugCheck->execute($slugParams);
            if (!$slugCheck->fetch()) {
                break;
            }
            $slug = $baseSlug . '-' . $suffix;
            $suffix++;
        }

        if ($uploadTemporaryPath !== null) {
            $uploadDirectory = __DIR__ . DIRECTORY_SEPARATOR . 'uploads';
            if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0755, true) && !is_dir($uploadDirectory)) {
                throw new RuntimeException('The media upload directory could not be created.');
            }
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($uploadTemporaryPath);
            $extension = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime];
            $fileName = bin2hex(random_bytes(16)) . '.' . $extension;
            $savedUploadPath = $uploadDirectory . DIRECTORY_SEPARATOR . $fileName;
            if (!move_uploaded_file($uploadTemporaryPath, $savedUploadPath)) {
                throw new RuntimeException('The featured image could not be saved.');
            }
            $featuredImage = 'uploads/' . $fileName;
        } elseif ($selectedMediaPath !== null) {
            $featuredImage = (string) $selectedMediaPath;
        } elseif ($removeFeaturedImage) {
            $featuredImage = null;
        }

        $publishedAt = $status === 'published'
            ? (($post !== null && $post['status'] === 'published' && $post['published_at'] !== null)
                ? (string) $post['published_at']
                : date('Y-m-d H:i:s'))
            : null;
        if ($status === 'scheduled') {
            $publishedAt = null;
        } else {
            $scheduledAt = null;
        }

        $connection = db();
        try {
        $connection->beginTransaction();
        if ($postId === null) {
            $save = $connection->prepare(
                'INSERT INTO posts (author_id, title, slug, excerpt, content, content_format, category, status, is_featured,
                    featured_image, seo_title, meta_description, scheduled_at, published_at)
                 VALUES (:author_id, :title, :slug, :excerpt, :content, :content_format, :category, :status, :is_featured,
                    :featured_image, :seo_title, :meta_description, :scheduled_at, :published_at)'
            );
            $save->execute([
                'author_id' => $author['id'], 'title' => $title, 'slug' => $slug, 'excerpt' => $excerptText,
                'content' => $content, 'content_format' => $contentFormat, 'category' => $category, 'status' => $status,
                'is_featured' => (int) $isFeatured,
                'featured_image' => $featuredImage, 'seo_title' => $seoTitle, 'meta_description' => $metaDescription,
                'scheduled_at' => $scheduledAt, 'published_at' => $publishedAt,
            ]);
            $postId = (int) $connection->lastInsertId();
        } else {
            record_post_revision($connection, $post, (int) $author['id']);

            $updateSql = 'UPDATE posts SET title = :title, slug = :slug, excerpt = :excerpt, content = :content,
                    content_format = :content_format, category = :category, status = :status, is_featured = :is_featured,
                    published_at = :published_at,
                    featured_image = :featured_image, seo_title = :seo_title, meta_description = :meta_description,
                    scheduled_at = :scheduled_at WHERE id = :id';
            $updateParams = [
                'title' => $title, 'slug' => $slug, 'excerpt' => $excerptText, 'content' => $content,
                'content_format' => $contentFormat, 'category' => $category, 'status' => $status,
                'is_featured' => (int) $isFeatured,
                'published_at' => $publishedAt, 'featured_image' => $featuredImage, 'seo_title' => $seoTitle,
                'meta_description' => $metaDescription, 'scheduled_at' => $scheduledAt, 'id' => $postId,
            ];
            if (!$editorialAccess) {
                $updateSql .= ' AND author_id = :author_id';
                $updateParams['author_id'] = $author['id'];
            }
            $update = $connection->prepare($updateSql);
            $update->execute($updateParams);
        }
        if ($uploadMetadata !== null) {
            $registerMedia = $connection->prepare(
                'INSERT INTO media_files (uploaded_by, file_path, original_name, mime_type, file_size, width, height)
                 VALUES (:uploaded_by, :file_path, :original_name, :mime_type, :file_size, :width, :height)'
            );
            $registerMedia->execute([
                'uploaded_by' => $author['id'],
                'file_path' => $featuredImage,
                'original_name' => $uploadMetadata['original_name'],
                'mime_type' => $uploadMetadata['mime_type'],
                'file_size' => $uploadMetadata['file_size'],
                'width' => $uploadMetadata['width'],
                'height' => $uploadMetadata['height'],
            ]);
            log_activity(
                $connection,
                (int) $author['id'],
                'media_uploaded',
                'media',
                (int) $connection->lastInsertId(),
                ['name' => $uploadMetadata['original_name']]
            );
        }
        save_post_taxonomy($connection, $postId, $categoryIds, $tagIds);
        $postAuthorId = $post !== null ? (int) $post['author_id'] : (int) $author['id'];
        $previousStatus = (string) ($post['status'] ?? '');
        if ($status === 'pending' && $previousStatus !== 'pending') {
            notify_editors($connection, 'article_submitted', 'A story is waiting for editorial review.', 'admin-posts.php?status=pending');
        } elseif ($status === 'published' && $previousStatus !== 'published') {
            notify_user($connection, $postAuthorId, 'article_published', 'Your story is now published.', article_url($slug));
        } elseif ($status === 'scheduled' && $previousStatus !== 'scheduled') {
            notify_user($connection, $postAuthorId, 'article_scheduled', 'Your story has been scheduled.', 'admin-posts.php?status=scheduled');
        } elseif ($editorialAccess && $status === 'draft' && $previousStatus === 'pending') {
            notify_user($connection, $postAuthorId, 'article_rejected', 'An editor requested changes to your submitted story.', 'dashboard.php');
        }
        log_activity(
            $connection,
            (int) $author['id'],
            $post === null ? 'post_created' : 'post_updated',
            'post',
            $postId,
            ['title' => $title, 'status' => $status]
        );
        $connection->commit();
        } catch (Throwable $exception) {
            if ($connection->inTransaction()) {
                $connection->rollBack();
            }
            if ($savedUploadPath !== null && is_file($savedUploadPath)) {
                unlink($savedUploadPath);
            }
            throw $exception;
        }

        $successMessage = $status === 'published'
            ? 'Your story is live in the journal.'
            : ($status === 'scheduled'
                ? 'Your story has been scheduled for publication.'
                : ($status === 'pending'
                    ? 'Your story has been submitted for administrator review.'
                    : 'Your draft has been saved.'));
        flash('success', $successMessage);
        redirect($editorialAccess ? 'admin-posts.php' : 'dashboard.php');
    }
}

if ($contentFormat === 'plain') {
    $content = plain_content_html($content);
}
$revisions = [];
if ($postId !== null) {
    $revisionQuery = db()->prepare(
        'SELECT r.id, r.created_at, a.name AS editor_name
         FROM post_revisions r JOIN authors a ON a.id = r.editor_id
         WHERE r.post_id = :post_id ORDER BY r.created_at DESC LIMIT 20'
    );
    $revisionQuery->execute(['post_id' => $postId]);
    $revisions = $revisionQuery->fetchAll();
}

$pageTitle = $postId === null ? 'Write a story' : 'Edit story';
$activePage = 'dashboard';
require __DIR__ . '/includes/header.php';
?>
<section class="editor-page">
    <a class="back-link" href="<?= $editorialAccess && $post !== null ? 'admin-posts.php' : 'dashboard.php' ?>">← Back to <?= $editorialAccess && $post !== null ? 'all stories' : 'your studio' ?></a>
    <div class="editor-heading">
        <div><p class="eyebrow"><span class="eyebrow-line"></span><?= $postId === null ? 'A new beginning' : 'Make it even better' ?></p>
            <h1><?= $postId === null ? 'Write a story.' : 'Edit your story.' ?></h1>
            <p><?= $editorialAccess ? 'Save a draft, schedule it, or publish when it is ready.' : 'Save a private draft or submit it for an editor to review.' ?></p>
        </div>
        <?php if ($post !== null): ?><span class="status-pill status-<?= h((string) $post['status']) ?>"><?= h(ucfirst((string) $post['status'])) ?></span><?php endif; ?>
    </div>
    <?php if ($errors !== []): ?>
        <div class="form-errors editor-errors" role="alert"><strong>There are a few things to revisit</strong><ul><?php foreach ($errors as $error): ?><li><?= h($error) ?></li><?php endforeach; ?></ul></div>
    <?php endif; ?>
    <form method="post" enctype="multipart/form-data" action="post-edit.php<?= $postId !== null ? '?id=' . (int) $postId : '' ?>" class="editor-form" id="story-form">
        <?= csrf_field() ?>
        <input type="hidden" name="featured_image_existing" value="<?= h((string) $featuredImage) ?>">
        <div class="editor-main">
            <label class="editor-label">
                <span class="label-row">Story title <span class="char-counter" data-for="story-title" data-max="180">0 / 180</span></span>
                <input class="title-input" id="story-title" name="title" type="text" value="<?= h($title) ?>" maxlength="180" placeholder="Give your story a thoughtful title…" required>
            </label>
            <div class="editor-label">
                <span class="label-row">The story <span class="editor-metrics" id="editor-metrics">0 words · 1 min read</span></span>
                <div class="rich-toolbar pro-toolbar" role="toolbar" aria-label="Text formatting">
                    <button type="button" data-command="formatBlock" data-value="h2" title="Heading 2" aria-label="Heading 2">H2</button>
                    <button type="button" data-command="formatBlock" data-value="h3" title="Heading 3" aria-label="Heading 3">H3</button>
                    <span class="toolbar-sep" aria-hidden="true"></span>
                    <button type="button" data-command="bold" title="Bold (Ctrl+B)" aria-label="Bold"><strong>B</strong></button>
                    <button type="button" data-command="italic" title="Italic (Ctrl+I)" aria-label="Italic"><em>I</em></button>
                    <button type="button" data-command="underline" title="Underline (Ctrl+U)" aria-label="Underline"><u>U</u></button>
                    <span class="toolbar-sep" aria-hidden="true"></span>
                    <button type="button" data-command="formatBlock" data-value="blockquote" title="Blockquote" aria-label="Quote">“ Quote</button>
                    <button type="button" data-command="insertUnorderedList" title="Bulleted list" aria-label="Bulleted list">• List</button>
                    <button type="button" data-command="insertOrderedList" title="Numbered list" aria-label="Numbered list">1. List</button>
                    <span class="toolbar-sep" aria-hidden="true"></span>
                    <button type="button" data-action="link" title="Insert link" aria-label="Insert link">Link</button>
                    <button type="button" data-action="image" title="Insert inline image" aria-label="Insert image">Image</button>
                    <button type="button" data-action="code" title="Inline code" aria-label="Inline code">&lt;/&gt;</button>
                    <button type="button" data-command="insertHorizontalRule" title="Divider line" aria-label="Insert divider">—</button>
                    <button type="button" data-command="formatBlock" data-value="p" title="Normal paragraph" aria-label="Paragraph">¶</button>
                    <span class="autosave-pill" id="autosave-status" aria-live="polite">Ready</span>
                </div>
                <div class="content-input rich-editor" id="rich-editor" contenteditable="true" role="textbox" aria-multiline="true" aria-label="Story content"><?= $content ?></div>
                <textarea class="sr-only" name="content" id="story-content" aria-hidden="true" tabindex="-1"><?= h($content) ?></textarea>
                <span class="field-help">Use H2/H3 headings to automatically generate a Table of Contents on the article page. Unsafe HTML is sanitized on save.</span>
            </div>
            <div class="editor-panel">
                <p class="eyebrow">Search appearance</p>
                <label class="editor-label"><span class="label-row">SEO title <span class="char-counter" data-for="seo-title-input" data-max="180">0 / 180</span></span><input id="seo-title-input" name="seo_title" type="text" value="<?= h($seoTitle) ?>" maxlength="180" placeholder="Defaults to your story title"></label>
                <label class="editor-label"><span class="label-row">Meta description <span class="char-counter" data-for="meta-desc-input" data-max="320">0 / 320</span></span><textarea id="meta-desc-input" name="meta_description" rows="3" maxlength="320" placeholder="Defaults to your short summary"><?= h($metaDescription) ?></textarea></label>
                <div class="serp-preview" aria-label="Search result preview">
                    <span class="serp-eyebrow">Search engine preview</span>
                    <div class="serp-url"><?= h(rtrim(APP_BASE_URL, '/')) ?>/story/your-story/</div>
                    <div class="serp-title" id="serp-preview-title"><?= h($seoTitle !== '' ? $seoTitle : ($title !== '' ? $title : 'Your story title')) ?> · <?= h(site_setting('site_name', 'Fieldnotes')) ?></div>
                    <div class="serp-desc" id="serp-preview-desc"><?= h($metaDescription !== '' ? $metaDescription : ($excerptText !== '' ? $excerptText : 'A thoughtful preview of how your story will appear in search results.')) ?></div>
                </div>
            </div>
        </div>
        <aside class="editor-sidebar">
            <div class="editor-panel">
                <p class="eyebrow">Story details</p>
                <fieldset class="taxonomy-fieldset"><legend>Categories <span class="optional-label">Choose one or more</span></legend>
                    <?php foreach ($categoryOptions as $option): $optionId = (int) $option['id']; ?>
                        <label class="taxonomy-choice"><input type="checkbox" name="categories[]" value="<?= $optionId ?>" <?= in_array($optionId, $categoryIds, true) ? 'checked' : '' ?>><span><?= !empty($option['parent_name']) ? h((string) $option['parent_name']) . ' / ' : '' ?><?= h((string) $option['name']) ?></span></label>
                    <?php endforeach; ?>
                    <?php if ($categoryOptions === []): ?><span class="field-help">An administrator must create a category before stories can be saved.</span><?php endif; ?>
                </fieldset>
                <?php if ($tagOptions !== []): ?><fieldset class="taxonomy-fieldset"><legend>Tags <span class="optional-label">Optional</span></legend>
                    <?php foreach ($tagOptions as $option): $optionId = (int) $option['id']; ?><label class="taxonomy-choice"><input type="checkbox" name="tags[]" value="<?= $optionId ?>" <?= in_array($optionId, $tagIds, true) ? 'checked' : '' ?>><span><?= h((string) $option['name']) ?></span></label><?php endforeach; ?>
                </fieldset><?php endif; ?>
                <label class="editor-label"><span class="label-row">Short summary <span class="char-counter" data-for="excerpt-input" data-max="320">0 / 320</span></span><textarea id="excerpt-input" name="excerpt" rows="4" maxlength="320" placeholder="A few lines to invite readers in…"><?= h($excerptText) ?></textarea><span class="field-help">Shown on story cards and social previews.</span></label>
                <label class="editor-label">Choose from media library <span class="optional-label">Optional</span>
                    <select name="featured_media_id"><option value="">Keep current image</option><?php foreach ($mediaOptions as $mediaOption): ?><option value="<?= (int) $mediaOption['id'] ?>" <?= $featuredMediaId === (string) $mediaOption['id'] ? 'selected' : '' ?>><?= h((string) $mediaOption['original_name']) ?></option><?php endforeach; ?></select>
                </label>
                <a class="text-link" href="admin-media.php" target="_blank" rel="noopener">Open full media library ↗</a>
                <label class="editor-label">Upload a new featured image <span class="optional-label">JPEG, PNG or WebP · 5 MB max</span><input id="featured-image-input" name="featured_image" type="file" accept="image/jpeg,image/png,image/webp"></label>
                <img class="featured-image-preview" id="live-image-preview" src="<?= $featuredImage ? h((string) $featuredImage) : '' ?>" alt="Featured image preview" <?= $featuredImage ? '' : 'hidden' ?>>
                <?php if ($featuredImage): ?><label class="checkbox-label"><input type="checkbox" name="remove_featured_image" value="1"> Remove featured image</label><?php endif; ?>
            </div>
            <div class="editor-panel publish-panel">
                <p class="eyebrow">Ready to share?</p>
                <?php if ($editorialAccess): ?><label class="checkbox-label"><input type="checkbox" name="is_featured" value="1" <?= $isFeatured ? 'checked' : '' ?>> Feature this story on the homepage</label><?php endif; ?>
                <?php if (!$editorialAccess && $post !== null && $post['status'] === 'published'): ?><p class="review-notice">Saving changes submits the story for review, keeping it private until an editor approves it.</p><?php endif; ?>
                <label class="editor-label">Publishing status
                    <select name="status">
                        <option value="draft" <?= $status === 'draft' ? 'selected' : '' ?>>Save as draft</option>
                        <option value="pending" <?= $status === 'pending' ? 'selected' : '' ?>><?= $editorialAccess ? 'Pending review' : 'Submit for review' ?></option>
                        <?php if ($editorialAccess): ?><option value="published" <?= $status === 'published' ? 'selected' : '' ?>>Publish to journal</option><option value="scheduled" <?= $status === 'scheduled' ? 'selected' : '' ?>>Schedule publication</option><?php endif; ?>
                    </select>
                </label>
                <?php if ($editorialAccess): ?><label class="editor-label">Publish at <input type="datetime-local" name="scheduled_at" value="<?= h($scheduledInput) ?>"><span class="field-help">Required when scheduling; uses the server's local time zone.</span></label><?php endif; ?>
                <button class="button button-dark button-wide" type="submit"><span id="save-story-label"></span><span aria-hidden="true">↗</span></button>
                <button class="button button-outline button-wide" type="submit" formaction="post-preview.php" formtarget="_blank">Preview story</button>
                <p class="publish-note"><?= $editorialAccess ? 'Scheduled stories are published by the configured scheduler.' : 'Drafts are private. Submitted stories stay private until an editor approves them.' ?></p>
            </div>
        </aside>
    </form>
    <?php if ($revisions !== []): ?>
        <section class="revision-panel" aria-labelledby="revision-heading">
            <h2 id="revision-heading">Revision history</h2>
            <?php foreach ($revisions as $revision): ?>
                <div class="revision-row"><span><?= h(format_date((string) $revision['created_at'])) ?> · <?= h((string) $revision['editor_name']) ?></span>
                    <div class="table-actions">
                        <a class="icon-action" href="post-revision-diff.php?post_id=<?= (int) $postId ?>&amp;revision_id=<?= (int) $revision['id'] ?>">Compare diff</a>
                        <form action="post-revision-action.php" method="post" onsubmit="return confirm('Restore this earlier version? The current version will be saved as a revision.');"><?= csrf_field() ?><input type="hidden" name="post_id" value="<?= (int) $postId ?>"><input type="hidden" name="revision_id" value="<?= (int) $revision['id'] ?>"><button class="icon-action" type="submit">Restore</button></form>
                    </div>
                </div>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>
    <?php if ($postId !== null):
        $notesStmt = db()->prepare(
            'SELECT n.*, a.name AS author_name FROM post_review_notes n
             LEFT JOIN authors a ON a.id = n.author_id WHERE n.post_id = ? ORDER BY n.created_at DESC'
        );
        $notesStmt->execute([$postId]);
        $reviewNotes = $notesStmt->fetchAll();
    ?>
        <section class="revision-panel" id="review-notes" style="margin-top:20px;">
            <h2>Editorial review notes</h2>
            <p class="field-help">Private feedback visible only to the author and editorial team.</p>
            <?php if ($editorialAccess): ?>
                <form method="post" action="post-review-note.php" class="form-stack" style="margin-bottom:18px;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="post_id" value="<?= (int) $postId ?>">
                    <label>Decision<select name="decision"><option value="comment">Internal comment</option><option value="changes_requested">Request changes</option><option value="approved">Editorial approval note</option></select></label>
                    <label>Feedback note<textarea name="note" rows="3" maxlength="2000" placeholder="Leave constructive editorial feedback…" required></textarea></label>
                    <button class="button button-dark" type="submit">Add review note</button>
                </form>
            <?php endif; ?>
            <?php if ($reviewNotes === []): ?>
                <p class="field-help">No editorial notes yet.</p>
            <?php else: ?>
                <?php foreach ($reviewNotes as $rn): ?>
                    <div class="revision-row" style="align-items:flex-start;flex-direction:column;gap:4px;">
                        <span><strong><?= h((string) ($rn['author_name'] ?? 'Editor')) ?></strong> · <?= h(format_date((string) $rn['created_at'])) ?> · <span class="status-pill"><?= h(str_replace('_', ' ', (string) $rn['decision'])) ?></span></span>
                        <p style="margin:0;color:var(--ink);font-size:13px;"><?= nl2br(h((string) $rn['note'])) ?></p>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</section>
<script>
const storyForm = document.getElementById('story-form');
const richEditor = document.getElementById('rich-editor');
const storyContent = document.getElementById('story-content');
const storyStatus = document.querySelector('select[name="status"]');
const saveStoryLabel = document.getElementById('save-story-label');
const editorMetrics = document.getElementById('editor-metrics');
const autosaveStatus = document.getElementById('autosave-status');
const titleInput = document.getElementById('story-title');
const excerptInput = document.getElementById('excerpt-input');
const seoTitleInput = document.getElementById('seo-title-input');
const metaDescInput = document.getElementById('meta-desc-input');
const serpTitle = document.getElementById('serp-preview-title');
const serpDesc = document.getElementById('serp-preview-desc');
const imageInput = document.getElementById('featured-image-input');
const imagePreview = document.getElementById('live-image-preview');
const siteBrandName = <?= json_encode(site_setting('site_name', 'Fieldnotes')) ?>;
const isEditorialUser = <?= $editorialAccess ? 'true' : 'false' ?>;
const draftKey = 'fieldnotes-draft:' + <?= json_encode($postId !== null ? (string) $postId : 'new') ?>;

document.querySelectorAll('.rich-toolbar button').forEach((button) => {
    button.addEventListener('click', () => {
        richEditor.focus();
        if (button.dataset.action === 'image') {
            const picker = document.createElement('input');
            picker.type = 'file';
            picker.accept = 'image/jpeg,image/png,image/webp';
            picker.addEventListener('change', async () => {
                const file = picker.files && picker.files[0];
                if (!file) return;
                const alt = window.prompt('Image alt text (for accessibility & SEO):', '') || '';
                const caption = window.prompt('Optional caption:', '') || '';
                const fd = new FormData();
                fd.append('image', file);
                fd.append('alt_text', alt);
                fd.append('caption', caption);
                fd.append('csrf_token', (document.querySelector('meta[name="csrf-token"]') || {}).content || '');
                try {
                    const res = await fetch('api/upload-inline-image.php', { method: 'POST', body: fd });
                    const data = await res.json();
                    if (!data.ok) { window.alert(data.error || 'Upload failed.'); return; }
                    const esc = (s) => String(s).replace(/[&<>"']/g, (c) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
                    const fig = `<figure class="inline-figure"><img src="${esc(data.url)}" alt="${esc(data.alt)}" loading="lazy">${data.caption ? `<figcaption>${esc(data.caption)}</figcaption>` : ''}</figure><p></p>`;
                    richEditor.focus();
                    document.execCommand('insertHTML', false, fig);
                    updateEditorMetrics();
                    scheduleAutosave();
                } catch (e) { window.alert('Image upload failed.'); }
            });
            picker.click();
            return;
        }
        if (button.dataset.action === 'link') {
            const url = window.prompt('Enter link URL (https://...)');
            if (url && /^(https?:\/\/|\/|#)/i.test(url.trim())) {
                document.execCommand('createLink', false, url.trim());
            }
            return;
        }
        if (button.dataset.action === 'code') {
            const selection = window.getSelection();
            const text = selection ? selection.toString() : '';
            if (text) {
                document.execCommand('insertHTML', false, '<code>' + text.replace(/[<>&]/g, (c) => ({'<':'&lt;','>':'&gt;','&':'&amp;'}[c])) + '</code>');
            }
            return;
        }
        const command = button.dataset.command;
        if (command) {
            document.execCommand(command, false, button.dataset.value || null);
        }
        updateEditorMetrics();
        scheduleAutosave();
    });
});

const updateEditorMetrics = () => {
    const text = (richEditor.innerText || '').trim();
    const words = text === '' ? 0 : text.split(/\s+/).filter(Boolean).length;
    const minutes = Math.max(1, Math.ceil(words / 220));
    if (editorMetrics) {
        editorMetrics.textContent = `${words.toLocaleString()} ${words === 1 ? 'word' : 'words'} · ${minutes} min read`;
    }
};

const syncCountersAndSerp = () => {
    document.querySelectorAll('.char-counter').forEach((el) => {
        const input = document.getElementById(el.dataset.for || '');
        if (input) {
            const len = input.value.length;
            const max = el.dataset.max || '';
            el.textContent = `${len} / ${max}`;
            el.classList.toggle('is-near-limit', max && len > Number(max) * 0.85);
        }
    });
    if (serpTitle) {
        const t = (seoTitleInput?.value || '').trim() || (titleInput?.value || '').trim() || 'Your story title';
        serpTitle.textContent = `${t} · ${siteBrandName}`;
    }
    if (serpDesc) {
        serpDesc.textContent = (metaDescInput?.value || '').trim()
            || (excerptInput?.value || '').trim()
            || 'A thoughtful preview of how your story will appear in search results.';
    }
};

let autosaveTimer = null;
const scheduleAutosave = () => {
    if (!autosaveStatus) return;
    autosaveStatus.textContent = 'Saving…';
    window.clearTimeout(autosaveTimer);
    autosaveTimer = window.setTimeout(() => {
        try {
            localStorage.setItem(draftKey, JSON.stringify({
                title: titleInput?.value || '',
                content: richEditor.innerHTML,
                excerpt: excerptInput?.value || '',
                savedAt: Date.now()
            }));
            autosaveStatus.textContent = 'Saved locally';
        } catch (e) {
            autosaveStatus.textContent = 'Autosave off';
        }
    }, 650);
};

if (imageInput && imagePreview) {
    imageInput.addEventListener('change', () => {
        const file = imageInput.files && imageInput.files[0];
        if (!file) return;
        const reader = new FileReader();
        reader.onload = (event) => {
            if (typeof event.target?.result === 'string') {
                imagePreview.src = event.target.result;
                imagePreview.hidden = false;
            }
        };
        reader.readAsDataURL(file);
    });
}

[titleInput, excerptInput, seoTitleInput, metaDescInput].forEach((input) => {
    if (input) {
        input.addEventListener('input', () => {
            syncCountersAndSerp();
            scheduleAutosave();
        });
    }
});
richEditor.addEventListener('input', () => {
    updateEditorMetrics();
    scheduleAutosave();
});

storyForm.addEventListener('submit', () => {
    storyContent.value = richEditor.innerHTML;
    try { localStorage.removeItem(draftKey); } catch (e) {}
});

const updateSaveLabel = () => {
    saveStoryLabel.textContent = storyStatus.value === 'published' ? 'Publish story'
        : storyStatus.value === 'scheduled' ? 'Schedule story'
        : storyStatus.value === 'pending' ? (isEditorialUser ? 'Save for review' : 'Submit for review')
        : 'Save as draft';
};
storyStatus.addEventListener('change', updateSaveLabel);
updateSaveLabel();
updateEditorMetrics();
syncCountersAndSerp();

// Collaborative edit-lock heartbeat (prevents overwriting another editor)
const activeEditPostId = <?= json_encode($postId) ?>;
if (activeEditPostId) {
    const pingLock = async () => {
        try {
            const res = await fetch('api/edit-lock.php?post_id=' + encodeURIComponent(activeEditPostId));
            const data = await res.json();
            let banner = document.getElementById('edit-lock-banner');
            if (data.locked) {
                if (!banner) {
                    banner = document.createElement('div');
                    banner.id = 'edit-lock-banner';
                    banner.className = 'flash flash-error';
                    banner.setAttribute('role', 'alert');
                    storyForm.parentNode.insertBefore(banner, storyForm);
                }
                banner.textContent = `${data.locked_by} is currently editing this story. Coordinate before saving to avoid overwriting changes.`;
            } else if (banner) {
                banner.remove();
            }
        } catch (e) {}
    };
    pingLock();
    window.setInterval(pingLock, 25000);
}
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
