<?php
$siteName = site_setting('site_name', 'Fieldnotes');
$pageTitle = $pageTitle ?? $siteName;
$activePage = $activePage ?? '';
$pageMetaDescription = $pageMetaDescription ?? site_setting('site_description', 'An independent journal for curious minds.');
$socialImage = $socialImage ?? '';
$logoPath = site_setting('logo_path');
$faviconPath = site_setting('favicon_path');
$styleVersion = (string) filemtime(__DIR__ . '/../assets/css/style.css');
$author = current_author();
$notice = take_flash();
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <base href="<?= h(rtrim(APP_BASE_URL, '/') . '/') ?>">
    <meta name="theme-color" content="#f3f0e8">
    <title><?= h($pageTitle) ?> · <?= h($siteName) ?></title>
    <?php if ($faviconPath !== ''): ?><link rel="icon" href="<?= h($faviconPath) ?>"><?php endif; ?>
    <meta name="description" content="<?= h($pageMetaDescription) ?>">
    <meta property="og:type" content="article">
    <meta property="og:title" content="<?= h($pageTitle) ?>">
    <meta property="og:description" content="<?= h($pageMetaDescription) ?>">
    <?php if ($socialImage !== ''): ?><meta property="og:image" content="<?= h($socialImage) ?>"><?php endif; ?>
    <meta name="twitter:card" content="<?= $socialImage !== '' ? 'summary_large_image' : 'summary' ?>">
    <meta name="twitter:title" content="<?= h($pageTitle) ?>">
    <meta name="twitter:description" content="<?= h($pageMetaDescription) ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=IBM+Plex+Mono:wght@400;500;600&family=Newsreader:opsz,wght@6..72,400;6..72,500;6..72,600&display=swap" rel="stylesheet">
    <script>
        document.documentElement.classList.add('js-enabled');
        try {
            const savedTheme = localStorage.getItem('fieldnotes-theme');
            if (savedTheme === 'dark' || savedTheme === 'light') {
                document.documentElement.dataset.theme = savedTheme;
                const themeColor = document.querySelector('meta[name="theme-color"]');
                if (themeColor) {
                    themeColor.content = savedTheme === 'dark' ? '#111815' : '#f3f0e8';
                }
            }
        } catch (error) {
            if (!(error instanceof DOMException) || error.name !== 'SecurityError') {
                throw error;
            }
        }
    </script>
    <link rel="stylesheet" href="assets/css/style.css?v=<?= h($styleVersion) ?>">
</head>
<body>
<header class="site-header">
    <div class="nav-shell">
        <a class="brand" href="index.php" aria-label="<?= h($siteName) ?> home">
            <?php if ($logoPath !== ''): ?><img class="brand-logo" src="<?= h($logoPath) ?>" alt=""><?php else: ?><span class="brand-mark">f.</span><?php endif; ?>
            <span><?= h($siteName) ?><span class="brand-period">.</span></span>
        </a>
        <button class="mobile-menu-toggle" type="button" aria-label="Open navigation menu" aria-expanded="false" aria-controls="main-navigation">
            <span aria-hidden="true"></span><span aria-hidden="true"></span><span aria-hidden="true"></span>
        </button>
        <nav class="main-nav" id="main-navigation" aria-label="Main navigation">
            <a class="<?= $activePage === 'home' ? 'is-active' : '' ?>" href="index.php">Stories</a>
            <button class="theme-toggle" type="button" aria-label="Switch to dark mode" title="Switch to dark mode" aria-pressed="false">
                <span class="theme-toggle-icon" aria-hidden="true">◐</span>
                <span class="theme-toggle-label">Dark mode</span>
            </button>
            <?php if ($author !== null): ?>
                <a class="<?= $activePage === 'dashboard' ? 'is-active' : '' ?>" href="<?= $author['role'] === 'super_admin' ? 'admin.php' : ($author['role'] === 'editor' ? 'editor.php' : 'dashboard.php') ?>">Workspace</a>
                <?php if ($author['role'] === 'super_admin'): ?><a class="<?= $activePage === 'admin' ? 'is-active' : '' ?>" href="admin.php">Admin</a><?php elseif ($author['role'] === 'editor'): ?><a class="<?= $activePage === 'admin' ? 'is-active' : '' ?>" href="editor.php">Editorial</a><?php endif; ?>
                <?php if ($author['role'] !== 'super_admin'): ?><a class="nav-admin" href="admin-login.php">Admin sign in</a><?php endif; ?>
                <?php if (in_array($author['role'], ['author', 'editor', 'super_admin'], true)): ?><a class="nav-write" href="post-edit.php">Write a story <span aria-hidden="true">↗</span></a><?php endif; ?>
                <?php if (in_array($author['role'], ['author', 'editor', 'super_admin'], true)): ?><a href="admin-media.php">Media</a><?php endif; ?>
                <?php
                $unreadCountQuery = db()->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = :user_id AND is_read = 0');
                $unreadCountQuery->execute(['user_id' => $author['id']]);
                $unreadCount = (int) $unreadCountQuery->fetchColumn();
                ?>
                <a href="notifications.php">Notifications<?= $unreadCount > 0 ? ' (' . $unreadCount . ')' : '' ?></a>
                <a href="profile.php">Profile</a>
                <span class="nav-author">Hi, <?= h($author['name']) ?></span>
                <form class="nav-form" action="logout.php" method="post">
                    <?= csrf_field() ?>
                    <button class="nav-link-button" type="submit">Sign out</button>
                </form>
            <?php else: ?>
                <a href="login.php">Author sign in</a>
                <a class="nav-admin" href="admin-login.php">Admin sign in</a>
                <a class="nav-write" href="register.php">Become an author <span aria-hidden="true">↗</span></a>
            <?php endif; ?>
        </nav>
    </div>
</header>
<main class="page-shell">
    <?php if ($notice !== null): ?>
        <div class="flash flash-<?= h($notice['type']) ?>" role="status"><?= h($notice['message']) ?></div>
    <?php endif; ?>
