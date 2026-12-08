<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$admin = require_admin();
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $siteName = trim((string) ($_POST['site_name'] ?? ''));
    $description = trim((string) ($_POST['site_description'] ?? ''));
    $contactEmail = strtolower(trim((string) ($_POST['contact_email'] ?? '')));
    $contactPhone = trim((string) ($_POST['contact_phone'] ?? ''));
    if ($siteName === '' || strlen($siteName) > 80 || $description === '' || strlen($description) > 320) {
        $errors[] = 'Enter a site name (up to 80 characters) and description (up to 320 characters).';
    }
    if ($contactEmail !== '' && (!filter_var($contactEmail, FILTER_VALIDATE_EMAIL) || strlen($contactEmail) > 190)) {
        $errors[] = 'Enter a valid contact email address.';
    }
    if (strlen($contactPhone) > 40) {
        $errors[] = 'Contact phone must be no more than 40 characters.';
    }

    $removeLogo = isset($_POST['remove_logo']);
    $removeFavicon = isset($_POST['remove_favicon']);
    $removeHeroImage = isset($_POST['remove_hero_image']);
    $uploads = [];
    foreach ([
        'logo' => ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'],
        'favicon' => ['image/png' => 'png', 'image/x-icon' => 'ico', 'image/vnd.microsoft.icon' => 'ico'],
        'hero_image' => ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'],
    ] as $field => $mimeTypes) {
        if (($field === 'logo' && $removeLogo) || ($field === 'favicon' && $removeFavicon)
            || ($field === 'hero_image' && $removeHeroImage)) {
            continue;
        }
        if (!isset($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $file = $_FILES[$field];
        $maximumSize = $field === 'favicon' ? 524288 : ($field === 'hero_image' ? 5242880 : 2097152);
        if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name']) || $file['size'] > $maximumSize) {
            $errors[] = ucfirst($field) . ' upload failed or exceeded its size limit.';
            continue;
        }
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        $imageInfo = isset($mimeTypes[$mime]) ? @getimagesize($file['tmp_name']) : false;
        if (!$imageInfo || $imageInfo[0] > 8000 || $imageInfo[1] > 8000 || $imageInfo['mime'] !== $mime) {
            $errors[] = 'Choose a valid supported ' . $field . ' image file.';
            continue;
        }
        $uploads[$field] = ['tmp_name' => $file['tmp_name'], 'extension' => $mimeTypes[$mime]];
    }

    if ($errors === []) {
        $uploadDirectory = __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'branding';
        $savedFiles = [];
        $previousBrandPaths = [
            'logo_path' => site_setting('logo_path'),
            'favicon_path' => site_setting('favicon_path'),
            'hero_image_path' => site_setting('hero_image_path'),
        ];
        try {
            foreach ($uploads as $field => $upload) {
                if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0755, true) && !is_dir($uploadDirectory)) {
                    throw new RuntimeException('The branding image directory could not be created.');
                }
                $fileName = bin2hex(random_bytes(16)) . '.' . $upload['extension'];
                if (!move_uploaded_file($upload['tmp_name'], $uploadDirectory . DIRECTORY_SEPARATOR . $fileName)) {
                    throw new RuntimeException('The ' . $field . ' image could not be saved.');
                }
                $savedFiles[] = $uploadDirectory . DIRECTORY_SEPARATOR . $fileName;
                $uploads[$field] = 'uploads/branding/' . $fileName;
            }
        } catch (Throwable $exception) {
            foreach ($savedFiles as $savedFile) {
                if (is_file($savedFile)) {
                    unlink($savedFile);
                }
            }
            throw $exception;
        }
        $values = [
            'site_name' => $siteName,
            'site_description' => $description,
            'contact_email' => $contactEmail,
            'contact_phone' => $contactPhone,
        ];
        if (isset($uploads['logo'])) {
            $values['logo_path'] = $uploads['logo'];
        }
        if (isset($uploads['favicon'])) {
            $values['favicon_path'] = $uploads['favicon'];
        }
        if (isset($uploads['hero_image'])) {
            $values['hero_image_path'] = $uploads['hero_image'];
        }
        if ($removeLogo) {
            $values['logo_path'] = '';
        }
        if ($removeFavicon) {
            $values['favicon_path'] = '';
        }
        if ($removeHeroImage) {
            $values['hero_image_path'] = '';
        }
        $connection = db();
        try {
            $connection->beginTransaction();
            $save = $connection->prepare(
                'INSERT INTO site_settings (setting_key, setting_value, updated_by)
                 VALUES (:key, :value, :updated_by)
                 ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by)'
            );
            foreach ($values as $key => $value) {
                $save->execute(['key' => $key, 'value' => $value, 'updated_by' => $admin['id']]);
            }
            log_activity($connection, (int) $admin['id'], 'settings_updated', 'site_settings', null, ['keys' => array_keys($values)]);
            $connection->commit();
        } catch (Throwable $exception) {
            if ($connection->inTransaction()) {
                $connection->rollBack();
            }
            foreach ($savedFiles as $savedFile) {
                if (is_file($savedFile)) {
                    unlink($savedFile);
                }
            }
            throw $exception;
        }
        $currentBrandPaths = array_values(array_filter([
            (string) ($values['logo_path'] ?? $previousBrandPaths['logo_path']),
            (string) ($values['favicon_path'] ?? $previousBrandPaths['favicon_path']),
            (string) ($values['hero_image_path'] ?? $previousBrandPaths['hero_image_path']),
        ]));
        foreach (array_unique(array_values($previousBrandPaths)) as $oldPath) {
            if ($oldPath === '' || in_array($oldPath, $currentBrandPaths, true)
                || !preg_match('#^uploads/branding/[a-f0-9]{32}\.(png|jpg|webp|ico)$#i', $oldPath)) {
                continue;
            }
            $oldFile = __DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $oldPath);
            if (is_file($oldFile) && !unlink($oldFile)) {
                throw new RuntimeException('Settings were saved, but an unused previous branding file could not be removed.');
            }
        }
        flash('success', 'Website settings saved.');
        redirect('admin-settings.php');
    }
}

$pageTitle = 'Website settings';
$activePage = 'admin';
require __DIR__ . '/includes/header.php';
?>
<section class="dashboard admin-dashboard">
    <a class="back-link" href="admin.php">← Back to admin dashboard</a>
    <div class="dashboard-list-heading"><div><p class="eyebrow">Brand and contact</p><h1>Website settings</h1></div></div>
    <?php if ($errors !== []): ?><div class="form-errors" role="alert"><ul><?php foreach ($errors as $error): ?><li><?= h($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
    <form class="settings-form" method="post" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <label>Website name<input name="site_name" value="<?= h(site_setting('site_name', 'Fieldnotes')) ?>" maxlength="80" required></label>
        <label>Website description<textarea name="site_description" maxlength="320" rows="3" required><?= h(site_setting('site_description')) ?></textarea></label>
        <label>Contact email<input name="contact_email" type="email" value="<?= h(site_setting('contact_email')) ?>" maxlength="190"></label>
        <label>Contact phone<input name="contact_phone" value="<?= h(site_setting('contact_phone')) ?>" maxlength="40"></label>
        <label>Logo image<input name="logo" type="file" accept="image/png,image/jpeg,image/webp"><small>PNG, JPEG or WebP, up to 2 MB. Leave blank to keep current.</small></label>
        <?php if (site_setting('logo_path') !== ''): ?><img class="settings-image-preview" src="<?= h(site_setting('logo_path')) ?>" alt="Current logo"><label class="checkbox-label"><input type="checkbox" name="remove_logo" value="1"> Remove current logo</label><?php endif; ?>
        <label>Favicon<input name="favicon" type="file" accept="image/png,image/x-icon"><small>PNG or ICO, up to 512 KB. Leave blank to keep current.</small></label>
        <?php if (site_setting('favicon_path') !== ''): ?><img class="settings-favicon-preview" src="<?= h(site_setting('favicon_path')) ?>" alt="Current favicon"><label class="checkbox-label"><input type="checkbox" name="remove_favicon" value="1"> Remove current favicon</label><?php endif; ?>
        <label>Homepage hero image<input name="hero_image" type="file" accept="image/png,image/jpeg,image/webp"><small>PNG, JPEG or WebP, up to 5 MB. Leave blank to keep current.</small></label>
        <?php if (site_setting('hero_image_path') !== ''): ?><img class="settings-image-preview homepage-image-preview" src="<?= h(site_setting('hero_image_path')) ?>" alt="Current homepage hero image"><label class="checkbox-label"><input type="checkbox" name="remove_hero_image" value="1"> Remove current homepage image</label><?php endif; ?>
        <button class="button button-dark" type="submit">Save website settings</button>
    </form>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
