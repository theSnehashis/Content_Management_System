</main>
<footer class="site-footer">
    <section class="newsletter-footer" id="newsletter">
        <div><p class="eyebrow">The <?= h(site_setting('site_name', 'Fieldnotes')) ?> letter</p><h2>Stories, occasionally.</h2><p>New writing and notes from the journal, delivered by email. Confirm your address to join; unsubscribe whenever you like.</p></div>
        <form action="newsletter-subscribe.php" method="post" class="newsletter-form">
            <?= csrf_field() ?>
            <label class="sr-only" for="newsletter-email">Email address</label>
            <input id="newsletter-email" name="email" type="email" maxlength="190" placeholder="Your email address" required>
            <div class="honeypot" aria-hidden="true"><label>Leave this field empty<input type="text" name="fax" tabindex="-1" autocomplete="off"></label></div>
            <button class="button button-dark" type="submit">Subscribe <span aria-hidden="true">↗</span></button>
        </form>
    </section>
    <div class="footer-grid">
        <div class="footer-brand-col">
            <a class="brand footer-brand" href="index.php"><?php if (site_setting('logo_path') !== ''): ?><img class="brand-logo" src="<?= h(site_setting('logo_path')) ?>" alt=""><?php else: ?><span class="brand-mark">f.</span><?php endif; ?><span><?= h(site_setting('site_name', 'Fieldnotes')) ?><span class="brand-period">.</span></span></a>
            <p><?= h(site_setting('site_description', 'Thoughtful stories for curious minds.')) ?></p>
        </div>
        <nav class="footer-col" aria-label="Journal links">
            <span class="footer-col-title">Journal</span>
            <?php $footerMenu = get_menu_items('footer'); ?>
            <?php if ($footerMenu !== []): ?>
                <?php foreach ($footerMenu as $fm): ?>
                    <a href="<?= h((string) $fm['url']) ?>"<?= !empty($fm['open_new_tab']) ? ' target="_blank" rel="noopener noreferrer"' : '' ?>><?= h((string) $fm['label']) ?></a>
                <?php endforeach; ?>
            <?php else: ?>
                <a href="index.php">All stories</a>
                <a href="index.php#latest">Search archive</a>
                <a href="feed.xml">RSS feed</a>
                <a href="sitemap.xml">Sitemap</a>
            <?php endif; ?>
        </nav>
        <nav class="footer-col" aria-label="Contributor links">
            <span class="footer-col-title">Contributors</span>
            <a href="register.php">Become an author</a>
            <a href="login.php">Author sign in</a>
            <a href="admin-login.php">Admin sign in</a>
            <?php if (site_setting('contact_email') !== ''): ?><a href="mailto:<?= h(site_setting('contact_email')) ?>"><?= h(site_setting('contact_email')) ?></a><?php endif; ?>
            <?php if (site_setting('contact_phone') !== ''): ?><a href="tel:<?= rawurlencode(site_setting('contact_phone')) ?>"><?= h(site_setting('contact_phone')) ?></a><?php endif; ?>
        </nav>
    </div>
    <div class="footer-inner footer-bottom-bar">
        <span>© <?= date('Y') ?> <?= h(site_setting('site_name', 'Fieldnotes')) ?>. All rights reserved.</span>
        <span>Built for calm, thoughtful reading.</span>
    </div>
</footer>
<button class="back-to-top" id="back-to-top" type="button" aria-label="Back to top" title="Back to top">↑</button>
<div class="toast-stack" id="toast-stack" aria-live="polite" aria-atomic="true"></div>
<div class="fn-lightbox" id="fn-lightbox" role="dialog" aria-modal="true" aria-label="Image viewer" hidden>
    <button type="button" class="fn-lightbox-close" id="fn-lightbox-close" aria-label="Close image">×</button>
    <figure style="margin:0;text-align:center;">
        <img id="fn-lightbox-img" src="" alt="">
        <figcaption class="fn-lightbox-caption" id="fn-lightbox-caption"></figcaption>
    </figure>
</div>
<nav class="mobile-bottom-dock" aria-label="Mobile quick navigation">
    <a class="<?= ($activePage ?? '') === 'home' ? 'is-active' : '' ?>" href="index.php"><span aria-hidden="true">⌂</span><span>Home</span></a>
    <button type="button" id="mobile-dock-search" aria-label="Search stories"><span aria-hidden="true">⌕</span><span>Search</span></button>
    <a class="<?= ($activePage ?? '') === 'bookmarks' ? 'is-active' : '' ?>" href="bookmarks.php"><span aria-hidden="true">◇</span><span>Saved</span></a>
    <a class="<?= in_array($activePage ?? '', ['profile', 'dashboard', 'admin'], true) ? 'is-active' : '' ?>" href="<?= current_author() !== null ? 'post-edit.php' : 'login.php' ?>"><span aria-hidden="true"><?= current_author() !== null ? '✎' : '♙' ?></span><span><?= current_author() !== null ? 'Write' : 'Sign in' ?></span></a>
</nav>
<div class="command-palette" id="command-palette" role="dialog" aria-modal="true" aria-label="Search the journal" hidden>
    <div class="command-palette-backdrop" data-close-palette></div>
    <div class="command-palette-panel">
        <div class="command-palette-input-row">
            <span class="command-palette-icon" aria-hidden="true">⌕</span>
            <input type="search" id="command-palette-input" placeholder="Search stories, topics, or authors…" autocomplete="off" spellcheck="false">
            <button type="button" class="command-palette-close" data-close-palette aria-label="Close search">ESC</button>
        </div>
        <div class="command-palette-results" id="command-palette-results" role="listbox" aria-label="Search results"></div>
        <div class="command-palette-footer">
            <span><kbd>↑</kbd> <kbd>↓</kbd> navigate</span>
            <span><kbd>↵</kbd> open story</span>
            <span><kbd>ESC</kbd> close</span>
        </div>
    </div>
</div>
<div class="command-palette" id="shortcuts-modal" role="dialog" aria-modal="true" aria-label="Keyboard shortcuts" hidden>
    <div class="command-palette-backdrop" data-close-shortcuts></div>
    <div class="command-palette-panel" style="max-width:460px;">
        <div class="command-palette-input-row">
            <strong style="font-family:var(--serif);font-size:20px;flex:1;">Keyboard shortcuts</strong>
            <button type="button" class="command-palette-close" data-close-shortcuts aria-label="Close shortcuts">ESC</button>
        </div>
        <div class="shortcuts-list">
            <div><span>Open live search</span><kbd>Ctrl / ⌘</kbd> <kbd>K</kbd></div>
            <div><span>Focus journal search</span><kbd>/</kbd></div>
            <div><span>Go to homepage</span><kbd>g</kbd> <kbd>h</kbd></div>
            <div><span>Go to saved reading list</span><kbd>g</kbd> <kbd>s</kbd></div>
            <div><span>Go to admin / workspace</span><kbd>g</kbd> <kbd>a</kbd></div>
            <div><span>Write a new story</span><kbd>n</kbd></div>
            <div><span>Show this guide</span><kbd>?</kbd></div>
        </div>
    </div>
</div>
<script>
(() => {
    const themeToggle = document.querySelector('.theme-toggle');
    const themeColor = document.querySelector('meta[name="theme-color"]');

    if (themeToggle) {
        const root = document.documentElement;
        const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');

        const syncThemeToggle = () => {
            const isDark = root.dataset.theme === 'dark';
            const nextTheme = isDark ? 'light' : 'dark';
            const label = `Switch to ${nextTheme} mode`;
            themeToggle.setAttribute('aria-label', label);
            themeToggle.setAttribute('title', label);
            themeToggle.setAttribute('aria-pressed', String(isDark));
            const visibleLabel = themeToggle.querySelector('.theme-toggle-label');
            if (visibleLabel) {
                visibleLabel.textContent = `${isDark ? 'Light' : 'Dark'} mode`;
            }
            if (themeColor) {
                themeColor.content = isDark ? '#111815' : '#f3f0e8';
            }
        };

        syncThemeToggle();
        themeToggle.addEventListener('click', () => {
            const nextTheme = root.dataset.theme === 'dark' ? 'light' : 'dark';
            const applyTheme = () => {
                root.dataset.theme = nextTheme;
                syncThemeToggle();
            };

            if (!reducedMotion.matches && typeof document.startViewTransition === 'function') {
                const bounds = themeToggle.getBoundingClientRect();
                const x = bounds.left + bounds.width / 2;
                const y = bounds.top + bounds.height / 2;
                const radius = Math.max(
                    Math.hypot(x, y),
                    Math.hypot(window.innerWidth - x, y),
                    Math.hypot(x, window.innerHeight - y),
                    Math.hypot(window.innerWidth - x, window.innerHeight - y)
                );
                root.style.setProperty('--theme-transition-x', `${x}px`);
                root.style.setProperty('--theme-transition-y', `${y}px`);
                root.style.setProperty('--theme-transition-radius', `${radius}px`);

                const transition = document.startViewTransition(applyTheme);
                transition.finished.then(
                    () => {
                        root.style.removeProperty('--theme-transition-x');
                        root.style.removeProperty('--theme-transition-y');
                        root.style.removeProperty('--theme-transition-radius');
                    },
                    () => {
                        root.style.removeProperty('--theme-transition-x');
                        root.style.removeProperty('--theme-transition-y');
                        root.style.removeProperty('--theme-transition-radius');
                    }
                );
            } else if (reducedMotion.matches) {
                applyTheme();
            } else {
                root.classList.add('theme-changing');
                applyTheme();
                window.setTimeout(() => root.classList.remove('theme-changing'), 480);
            }

            try {
                localStorage.setItem('fieldnotes-theme', nextTheme);
            } catch (error) {
                if (!(error instanceof DOMException) || !['SecurityError', 'QuotaExceededError'].includes(error.name)) {
                    throw error;
                }
            }
        });
    }

    const menuToggle = document.querySelector('.mobile-menu-toggle');
    const navigation = document.querySelector('#main-navigation');
    const navShell = document.querySelector('.nav-shell');

    if (menuToggle && navigation && navShell) {
        const setMenuOpen = (isOpen) => {
            menuToggle.setAttribute('aria-expanded', String(isOpen));
            menuToggle.setAttribute('aria-label', isOpen ? 'Close navigation menu' : 'Open navigation menu');
            navShell.classList.toggle('is-menu-open', isOpen);
        };

        menuToggle.addEventListener('click', () => {
            setMenuOpen(menuToggle.getAttribute('aria-expanded') !== 'true');
        });
        navigation.addEventListener('click', (event) => {
            if (event.target instanceof Element && event.target.closest('a, button')) {
                setMenuOpen(false);
            }
        });
        document.addEventListener('click', (event) => {
            if (!navShell.contains(event.target)) {
                setMenuOpen(false);
            }
        });
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && menuToggle.getAttribute('aria-expanded') === 'true') {
                setMenuOpen(false);
                menuToggle.focus();
            }
        });
        const desktopLayout = window.matchMedia('(min-width: 1025px)');
        const closeOnDesktop = (event) => {
            if (event.matches) {
                setMenuOpen(false);
            }
        };
        if (typeof desktopLayout.addEventListener === 'function') {
            desktopLayout.addEventListener('change', closeOnDesktop);
        } else {
            desktopLayout.addListener(closeOnDesktop);
        }
    }

    document.querySelectorAll('.flash-dismiss').forEach((button) => {
        button.addEventListener('click', () => {
            const flash = button.closest('.flash');
            if (flash) {
                flash.remove();
            }
        });
    });

    const searchInput = document.getElementById('journal-search-input');
    if (searchInput) {
        document.addEventListener('keydown', (event) => {
            if (event.key !== '/' || event.ctrlKey || event.metaKey || event.altKey) {
                return;
            }
            const target = event.target;
            if (target instanceof HTMLElement && (
                target.isContentEditable
                || ['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName)
            )) {
                return;
            }
            event.preventDefault();
            searchInput.focus();
            searchInput.scrollIntoView({ behavior: 'smooth', block: 'center' });
        });
    }

    document.querySelectorAll('input[type="password"]').forEach((input) => {
        const wrapper = document.createElement('span');
        wrapper.className = 'password-field-wrap';
        input.parentNode.insertBefore(wrapper, input);
        wrapper.appendChild(input);

        const toggle = document.createElement('button');
        toggle.type = 'button';
        toggle.className = 'password-toggle-btn';
        toggle.textContent = 'Show';
        toggle.setAttribute('aria-label', 'Show password');
        toggle.addEventListener('click', () => {
            const isHidden = input.type === 'password';
            input.type = isHidden ? 'text' : 'password';
            toggle.textContent = isHidden ? 'Hide' : 'Show';
            toggle.setAttribute('aria-label', isHidden ? 'Hide password' : 'Show password');
        });
        wrapper.appendChild(toggle);
    });

    const palette = document.getElementById('command-palette');
    const paletteInput = document.getElementById('command-palette-input');
    const paletteResults = document.getElementById('command-palette-results');
    const openPaletteBtn = document.getElementById('open-command-palette');

    if (palette && paletteInput && paletteResults) {
        let searchTimer = null;
        let activeIndex = -1;
        let lastTrigger = null;

        const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (char) => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
        }[char]));

        const renderPaletteItems = (items) => {
            activeIndex = -1;
            if (!items || items.length === 0) {
                paletteResults.innerHTML = '<div class="command-palette-empty">No matching stories found. Try another keyword.</div>';
                return;
            }
            paletteResults.innerHTML = items.map((item) => `
                <a class="command-palette-item" role="option" href="${escapeHtml(item.url)}">
                    ${item.image
                        ? `<img class="palette-thumb" src="${escapeHtml(item.image)}" alt="">`
                        : `<span class="palette-thumb palette-thumb-fallback" aria-hidden="true">f.</span>`}
                    <span class="palette-item-body">
                        <strong>${escapeHtml(item.title)}</strong>
                        <small>${escapeHtml(item.category)} · ${escapeHtml(item.author)} · ${escapeHtml(item.date)}</small>
                    </span>
                    <span class="palette-arrow" aria-hidden="true">↗</span>
                </a>
            `).join('');
        };

        const showSkeleton = () => {
            paletteResults.innerHTML = Array.from({ length: 4 }, () => `
                <div class="skeleton-row" aria-hidden="true">
                    <span class="skeleton-thumb"></span>
                    <span class="skeleton-copy">
                        <span class="skeleton-line"></span>
                        <span class="skeleton-line is-short"></span>
                    </span>
                </div>
            `).join('');
        };

        const runPaletteSearch = async (query) => {
            showSkeleton();
            try {
                const res = await fetch('api/search.php?q=' + encodeURIComponent(query));
                const data = await res.json();
                if (data.ok) {
                    renderPaletteItems(data.results);
                }
            } catch (error) {
                paletteResults.innerHTML = '<div class="command-palette-empty">Search is temporarily unavailable.</div>';
            }
        };

        const openPalette = () => {
            lastTrigger = document.activeElement;
            palette.hidden = false;
            document.body.classList.add('palette-open');
            paletteInput.focus();
            paletteInput.select();
            runPaletteSearch(paletteInput.value.trim());
        };

        const closePalette = () => {
            palette.hidden = true;
            document.body.classList.remove('palette-open');
            if (lastTrigger instanceof HTMLElement) {
                lastTrigger.focus();
            }
        };

        if (openPaletteBtn) {
            openPaletteBtn.addEventListener('click', openPalette);
        }
        palette.querySelectorAll('[data-close-palette]').forEach((el) => {
            el.addEventListener('click', closePalette);
        });
        paletteInput.addEventListener('input', () => {
            window.clearTimeout(searchTimer);
            searchTimer = window.setTimeout(() => runPaletteSearch(paletteInput.value.trim()), 150);
        });
        palette.addEventListener('keydown', (event) => {
            const items = Array.from(paletteResults.querySelectorAll('.command-palette-item'));
            if (event.key === 'Escape') {
                event.preventDefault();
                closePalette();
            } else if (event.key === 'ArrowDown' && items.length > 0) {
                event.preventDefault();
                activeIndex = (activeIndex + 1) % items.length;
                items.forEach((el, idx) => el.classList.toggle('is-selected', idx === activeIndex));
                items[activeIndex].scrollIntoView({ block: 'nearest' });
            } else if (event.key === 'ArrowUp' && items.length > 0) {
                event.preventDefault();
                activeIndex = (activeIndex - 1 + items.length) % items.length;
                items.forEach((el, idx) => el.classList.toggle('is-selected', idx === activeIndex));
                items[activeIndex].scrollIntoView({ block: 'nearest' });
            } else if (event.key === 'Enter' && activeIndex >= 0 && items[activeIndex]) {
                event.preventDefault();
                items[activeIndex].click();
            }
        });
        document.addEventListener('keydown', (event) => {
            if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'k') {
                event.preventDefault();
                if (palette.hidden) {
                    openPalette();
                } else {
                    closePalette();
                }
            }
        });
    }

    const backToTop = document.getElementById('back-to-top');
    if (backToTop) {
        const syncBackToTop = () => {
            backToTop.classList.toggle('is-visible', window.scrollY > 480);
        };
        window.addEventListener('scroll', syncBackToTop, { passive: true });
        syncBackToTop();
        backToTop.addEventListener('click', () => {
            window.scrollTo({
                top: 0,
                behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth',
            });
        });
    }

    if (window.matchMedia('(pointer: fine)').matches && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        document.querySelectorAll('.featured-editorial-card, .archive-story.magazine-card, .popular-story, .stat-card').forEach((card) => {
            card.addEventListener('pointermove', (event) => {
                const rect = card.getBoundingClientRect();
                card.style.setProperty('--spot-x', `${event.clientX - rect.left}px`);
                card.style.setProperty('--spot-y', `${event.clientY - rect.top}px`);
            });
        });
    }

    // Keyboard shortcuts guide (?) + vim-style navigation
    const shortcutsModal = document.getElementById('shortcuts-modal');
    if (shortcutsModal) {
        let awaitingG = false;
        let gTimer = null;
        const closeShortcuts = () => { shortcutsModal.hidden = true; };
        shortcutsModal.querySelectorAll('[data-close-shortcuts]').forEach((el) => el.addEventListener('click', closeShortcuts));
        document.addEventListener('keydown', (e) => {
            const t = e.target;
            if (t instanceof HTMLElement && (t.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(t.tagName))) return;
            if (e.ctrlKey || e.metaKey || e.altKey) return;
            if (e.key === '?') {
                e.preventDefault();
                shortcutsModal.hidden = !shortcutsModal.hidden;
            } else if (e.key === 'Escape' && !shortcutsModal.hidden) {
                closeShortcuts();
            } else if (e.key.toLowerCase() === 'g') {
                awaitingG = true;
                window.clearTimeout(gTimer);
                gTimer = window.setTimeout(() => { awaitingG = false; }, 1200);
            } else if (awaitingG) {
                awaitingG = false;
                if (e.key.toLowerCase() === 'h') window.location.href = 'index.php';
                if (e.key.toLowerCase() === 's') window.location.href = 'bookmarks.php';
                if (e.key.toLowerCase() === 'a') window.location.href = 'admin.php';
            } else if (e.key.toLowerCase() === 'n') {
                window.location.href = 'post-edit.php';
            }
        });
    }

    // Register PWA Service Worker
    if ('serviceWorker' in navigator) {
        window.addEventListener('load', () => {
            navigator.serviceWorker.register('/cms_blog/sw.js').catch(() => {});
        });
    }

    // Mobile dock search trigger
    const dockSearch = document.getElementById('mobile-dock-search');
    const desktopSearchTrigger = document.getElementById('open-command-palette');
    if (dockSearch && desktopSearchTrigger) {
        dockSearch.addEventListener('click', () => desktopSearchTrigger.click());
    }

    // Scrolled sticky header shrink + Hero manifesto subtle parallax
    const siteHeader = document.querySelector('.site-header');
    const heroImg = document.querySelector('.masthead-manifesto.has-hero-image .manifesto-image');
    const prefersReduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const onScrollPolish = () => {
        const y = window.scrollY || 0;
        if (siteHeader) siteHeader.classList.toggle('is-scrolled', y > 80);
        if (heroImg && !prefersReduced && y < 700) {
            heroImg.style.setProperty('--hero-parallax', `${(y * 0.14).toFixed(1)}px`);
        }
    };
    window.addEventListener('scroll', onScrollPolish, { passive: true });
    onScrollPolish();

    // Auto-promote flash banners into sleek floating toasts
    const toastStack = document.getElementById('toast-stack');
    if (toastStack) {
        document.querySelectorAll('main > .flash').forEach((banner) => {
            const text = (banner.querySelector('span')?.textContent || banner.textContent || '').replace('×', '').trim();
            if (!text) return;
            const isError = banner.classList.contains('flash-error');
            const toast = document.createElement('div');
            toast.className = 'toast-item ' + (isError ? 'toast-error' : 'toast-success');
            toast.setAttribute('role', 'status');
            const msg = document.createElement('span');
            msg.textContent = text;
            const closeBtn = document.createElement('button');
            closeBtn.type = 'button';
            closeBtn.className = 'flash-dismiss';
            closeBtn.textContent = '×';
            closeBtn.setAttribute('aria-label', 'Dismiss');
            closeBtn.addEventListener('click', () => toast.remove());
            const bar = document.createElement('span');
            bar.className = 'toast-progress';
            toast.append(msg, closeBtn, bar);
            toastStack.appendChild(toast);
            banner.remove();
            window.setTimeout(() => toast.remove(), 5200);
        });
    }

    // Fluid full-screen image lightbox
    const lightbox = document.getElementById('fn-lightbox');
    const lightboxImg = document.getElementById('fn-lightbox-img');
    const lightboxCap = document.getElementById('fn-lightbox-caption');
    const lightboxClose = document.getElementById('fn-lightbox-close');
    if (lightbox && lightboxImg && lightboxClose) {
        const closeLb = () => { lightbox.hidden = true; lightboxImg.src = ''; };
        document.querySelectorAll('.article-featured-image, .inline-figure img').forEach((img) => {
            img.addEventListener('click', () => {
                lightboxImg.src = img.currentSrc || img.src;
                lightboxImg.alt = img.alt || '';
                const figCap = img.closest('figure')?.querySelector('figcaption')?.textContent || img.alt || '';
                if (lightboxCap) lightboxCap.textContent = figCap;
                lightbox.hidden = false;
            });
        });
        lightboxClose.addEventListener('click', closeLb);
        lightbox.addEventListener('click', (e) => { if (e.target === lightbox) closeLb(); });
        document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !lightbox.hidden) closeLb(); });
    }

    // Pull-quote hover Copy button
    document.querySelectorAll('.article-content blockquote').forEach((bq) => {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'copy-quote-btn';
        btn.textContent = 'Copy quote';
        btn.addEventListener('click', async () => {
            const raw = (bq.textContent || '').replace('Copy quote', '').trim();
            try {
                if (navigator.clipboard) await navigator.clipboard.writeText(`“${raw}”`);
                btn.textContent = 'Copied ✓';
                window.setTimeout(() => { btn.textContent = 'Copy quote'; }, 1800);
            } catch (e) {}
        });
        bq.appendChild(btn);
    });

    // Active Table of Contents ScrollSpy
    const tocLinks = Array.from(document.querySelectorAll('.article-toc a[href*="#"]'));
    if (tocLinks.length > 0 && 'IntersectionObserver' in window) {
        const headingMap = new Map();
        tocLinks.forEach((link) => {
            const hash = link.getAttribute('href').split('#')[1];
            const heading = hash ? document.getElementById(hash) : null;
            if (heading) headingMap.set(heading, link);
        });
        if (headingMap.size > 0) {
            const spy = new IntersectionObserver((entries) => {
                entries.forEach((entry) => {
                    if (entry.isIntersecting) {
                        tocLinks.forEach((l) => l.classList.remove('is-active'));
                        const activeLink = headingMap.get(entry.target);
                        if (activeLink) activeLink.classList.add('is-active');
                    }
                });
            }, { rootMargin: '-15% 0px -70% 0px' });
            headingMap.forEach((_, heading) => spy.observe(heading));
        }
    }

    // Haptic-style magnetic hover on primary CTAs (desktop pointer only)
    if (window.matchMedia('(pointer: fine)').matches && !prefersReduced) {
        document.querySelectorAll('.masthead-cta, .newsletter-footer .button-dark, .nav-write').forEach((el) => {
            el.addEventListener('pointermove', (e) => {
                const r = el.getBoundingClientRect();
                const dx = ((e.clientX - (r.left + r.width / 2)) / (r.width / 2)) * 3;
                const dy = ((e.clientY - (r.top + r.height / 2)) / (r.height / 2)) * 2.5;
                el.style.transform = `translate(${dx.toFixed(1)}px, ${dy.toFixed(1)}px)`;
            });
            el.addEventListener('pointerleave', () => {
                el.style.transform = '';
            });
        });
    }

    // AJAX instant filtering for Topic pills & filter bar dropdowns on homepage
    const latestSection = document.getElementById('latest');
    const swapLatestFromUrl = async (targetUrl, push = true) => {
        if (!latestSection) return;
        latestSection.classList.add('is-filtering');
        try {
            const res = await fetch(targetUrl, { headers: { 'X-Requested-With': 'fetch' } });
            const html = await res.text();
            const doc = new DOMParser().parseFromString(html, 'text/html');
            const newLatest = doc.getElementById('latest');
            const newTopics = doc.querySelector('.quick-topics');
            const curTopics = document.querySelector('.quick-topics');
            if (newLatest) {
                latestSection.innerHTML = newLatest.innerHTML;
                if (newTopics && curTopics) curTopics.innerHTML = newTopics.innerHTML;
                if (push) history.pushState({}, '', targetUrl);
                latestSection.scrollIntoView({ behavior: prefersReduced ? 'auto' : 'smooth', block: 'start' });
                bindFilterListeners();
            }
        } catch (e) {
            window.location.href = targetUrl;
        } finally {
            latestSection.classList.remove('is-filtering');
        }
    };
    const bindFilterListeners = () => {
        document.querySelectorAll('.quick-topics a.topic-pill, .active-filters a').forEach((link) => {
            if (link.dataset.ajaxBound) return;
            link.dataset.ajaxBound = '1';
            link.addEventListener('click', (e) => {
                if (e.metaKey || e.ctrlKey || e.shiftKey) return;
                e.preventDefault();
                swapLatestFromUrl(link.href);
            });
        });
        const filterForm = document.querySelector('#latest form.discovery-filter');
        if (filterForm && !filterForm.dataset.ajaxBound) {
            filterForm.dataset.ajaxBound = '1';
            filterForm.querySelectorAll('select, input[type="date"]').forEach((ctrl) => {
                ctrl.addEventListener('change', () => filterForm.requestSubmit());
            });
            filterForm.addEventListener('submit', (e) => {
                e.preventDefault();
                const params = new URLSearchParams(new FormData(filterForm));
                swapLatestFromUrl('index.php?' + params.toString() + '#latest');
            });
        }
    };
    if (latestSection) {
        bindFilterListeners();
        window.addEventListener('popstate', () => swapLatestFromUrl(window.location.href, false));
    }

    // Inline Footnote hover citation popovers
    const footnoteRefs = document.querySelectorAll('a[href^="#fn-"], a[href^="#footnote-"]');
    if (footnoteRefs.length > 0) {
        const popover = document.createElement('div');
        popover.className = 'fn-popover';
        popover.hidden = true;
        document.body.appendChild(popover);
        footnoteRefs.forEach((ref) => {
            const targetId = (ref.getAttribute('href') || '').slice(1);
            const note = document.getElementById(targetId);
            if (!note) return;
            const showPop = () => {
                const r = ref.getBoundingClientRect();
                popover.textContent = (note.textContent || '').trim();
                popover.hidden = false;
                popover.style.left = `${Math.min(window.innerWidth - 316, Math.max(12, r.left))}px`;
                popover.style.top = `${Math.max(12, r.top - popover.offsetHeight - 10)}px`;
            };
            ref.addEventListener('mouseenter', showPop);
            ref.addEventListener('focus', showPop);
            ref.addEventListener('mouseleave', () => { popover.hidden = true; });
            ref.addEventListener('blur', () => { popover.hidden = true; });
        });
    }

    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches || !('IntersectionObserver' in window)) {
        return;
    }

    const revealTargets = document.querySelectorAll(
        'main > section, main > article, .story-card, .popular-story, .related-story, .auth-card, ' +
        '.stat-card, .admin-shortcut, .editor-panel, .taxonomy-panel, .settings-form, .media-card, ' +
        '.comment-form, .post-table-wrap, .notification-item, .newsletter-footer'
    );
    if (revealTargets.length === 0) {
        return;
    }

    document.documentElement.classList.add('motion-ready');
    const observer = new IntersectionObserver((entries, currentObserver) => {
        entries.forEach((entry) => {
            if (entry.isIntersecting) {
                entry.target.classList.add('is-visible');
                currentObserver.unobserve(entry.target);
            }
        });
    }, { threshold: 0.12, rootMargin: '0px 0px -32px 0px' });

    revealTargets.forEach((element) => {
        element.classList.add('reveal');
        observer.observe(element);
    });
})();
</script>
</body>
</html>
