<?php
$siteName = site_setting('site_name', 'Fieldnotes');
$siteDescription = site_setting('site_description', 'An independent journal for curious minds.');
$pageTitle = $pageTitle ?? $siteName;
$activePage = $activePage ?? '';
$pageMetaDescription = $pageMetaDescription ?? $siteDescription;
$ogType = $ogType ?? 'website';
$canonicalUrl = $canonicalUrl ?? '';
$socialImage = $socialImage ?? '';
$structuredData = $structuredData ?? null;
$logoPath = site_setting('logo_path');
$faviconPath = site_setting('favicon_path');
$styleVersion = (string) filemtime(__DIR__ . '/../assets/css/style.css');
$author = current_author();
$notice = take_flash();
$unreadCount = $author !== null ? unread_notification_count((int) $author['id']) : 0;
$workspaceHref = 'dashboard.php';
$workspaceLabel = 'Workspace';
if ($author !== null) {
    if ($author['role'] === 'super_admin') {
        $workspaceHref = 'admin.php';
        $workspaceLabel = 'Admin';
    } elseif ($author['role'] === 'editor') {
        $workspaceHref = 'editor.php';
        $workspaceLabel = 'Editorial';
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= h(csrf_token()) ?>">
    <base href="<?= h(rtrim(APP_BASE_URL, '/') . '/') ?>">
    <meta name="theme-color" content="#f3f0e8">
    <link rel="manifest" href="manifest.json">
    <?php if (!empty($preloadHeroImage)): ?><link rel="preload" as="image" href="<?= h($preloadHeroImage) ?>" fetchpriority="high"><?php endif; ?>
    <title><?= h($pageTitle) ?> · <?= h($siteName) ?></title>
    <?php if ($faviconPath !== ''): ?><link rel="icon" href="<?= h($faviconPath) ?>"><?php endif; ?>
    <?php if ($canonicalUrl !== ''): ?><link rel="canonical" href="<?= h($canonicalUrl) ?>"><?php endif; ?>
    <link rel="alternate" type="application/rss+xml" title="<?= h($siteName) ?> RSS Feed" href="<?= h(absolute_url('feed.xml')) ?>">
    <meta name="description" content="<?= h($pageMetaDescription) ?>">
    <meta property="og:site_name" content="<?= h($siteName) ?>">
    <meta property="og:type" content="<?= h($ogType) ?>">
    <meta property="og:title" content="<?= h($pageTitle) ?>">
    <meta property="og:description" content="<?= h($pageMetaDescription) ?>">
    <?php if ($canonicalUrl !== ''): ?><meta property="og:url" content="<?= h($canonicalUrl) ?>"><?php endif; ?>
    <?php if ($socialImage !== ''): ?><meta property="og:image" content="<?= h($socialImage) ?>"><?php endif; ?>
    <meta name="twitter:card" content="<?= $socialImage !== '' ? 'summary_large_image' : 'summary' ?>">
    <meta name="twitter:title" content="<?= h($pageTitle) ?>">
    <meta name="twitter:description" content="<?= h($pageMetaDescription) ?>">
    <?php if ($socialImage !== ''): ?><meta name="twitter:image" content="<?= h($socialImage) ?>"><?php endif; ?>
    <?php if (is_array($structuredData)): ?>
    <script type="application/ld+json"><?= json_encode($structuredData, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
    <?php endif; ?>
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
    <?php
    $tokensVersion = (string) @filemtime(__DIR__ . '/../assets/css/tokens.css');
    $finalCssVersion = (string) @filemtime(__DIR__ . '/../assets/css/frontend-final.css');
    ?>
    <link rel="stylesheet" href="assets/css/tokens.css?v=<?= h($tokensVersion) ?>">
    <link rel="stylesheet" href="assets/css/style.css?v=<?= h($styleVersion) ?>">
    <link rel="stylesheet" href="assets/css/frontend-final.css?v=<?= h($finalCssVersion) ?>">
</head>
<body>
<a class="skip-link" href="#main-content">Skip to content</a>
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
            <?php $headerMenu = get_menu_items('header'); ?>
            <?php if ($headerMenu !== []): ?>
                <?php foreach ($headerMenu as $mItem): ?>
                    <a class="<?= ($mItem['url'] === 'index.php' && $activePage === 'home') ? 'is-active' : '' ?>" href="<?= h((string) $mItem['url']) ?>"<?= !empty($mItem['open_new_tab']) ? ' target="_blank" rel="noopener noreferrer"' : '' ?>><?= h((string) $mItem['label']) ?></a>
                <?php endforeach; ?>
            <?php else: ?>
                <a class="<?= $activePage === 'home' ? 'is-active' : '' ?>" href="index.php">Stories</a>
            <?php endif; ?>
            <button class="nav-search-trigger" type="button" id="open-command-palette" aria-label="Search stories" title="Search stories (Ctrl+K)">
                <span aria-hidden="true">⌕</span>
                <span>Search</span>
                <kbd>⌘K</kbd>
            </button>
            <?php if ($author !== null): ?>
                <a class="<?= $activePage === 'bookmarks' ? 'is-active' : '' ?>" href="bookmarks.php">Saved</a>
                <a class="<?= in_array($activePage, ['dashboard', 'admin'], true) ? 'is-active' : '' ?>" href="<?= h($workspaceHref) ?>"><?= h($workspaceLabel) ?></a>
                <?php if (in_array($author['role'], ['author', 'editor', 'super_admin'], true)): ?>
                    <a class="<?= $activePage === 'media' ? 'is-active' : '' ?>" href="admin-media.php">Media</a>
                <?php endif; ?>
                <a class="nav-notifications<?= $activePage === 'notifications' ? ' is-active' : '' ?>" href="notifications.php">
                    Alerts<?php if ($unreadCount > 0): ?><span class="nav-badge" aria-label="<?= $unreadCount ?> unread notifications"><?= $unreadCount ?></span><?php endif; ?>
                </a>
                <a class="<?= $activePage === 'profile' ? 'is-active' : '' ?>" href="profile.php">Profile</a>
                <?php if (in_array($author['role'], ['author', 'editor', 'super_admin'], true)): ?>
                    <a class="nav-write" href="post-edit.php">Write <span aria-hidden="true">↗</span></a>
                <?php endif; ?>
                <form class="nav-form" action="logout.php" method="post">
                    <?= csrf_field() ?>
                    <button class="nav-link-button" type="submit">Sign out</button>
                </form>
            <?php else: ?>
                <a href="login.php">Sign in</a>
                <a class="nav-admin" href="admin-login.php">Admin</a>
                <a class="nav-write" href="register.php">Become an author <span aria-hidden="true">↗</span></a>
            <?php endif; ?>
            <button class="theme-toggle" type="button" aria-label="Switch to dark mode" title="Switch to dark mode" aria-pressed="false">
                <span class="theme-toggle-icon" aria-hidden="true">◐</span>
                <span class="theme-toggle-label">Dark</span>
            </button>
        </nav>
    </div>
</header>
<main class="page-shell" id="main-content" tabindex="-1">
    <?php if ($notice !== null): ?>
        <div class="flash flash-<?= h($notice['type']) ?>" role="status">
            <span><?= h($notice['message']) ?></span>
            <button class="flash-dismiss" type="button" aria-label="Dismiss notification">×</button>
        </div>
    <?php endif; ?>
