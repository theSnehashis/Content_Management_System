</main>
<footer class="site-footer">
    <section class="newsletter-footer" id="newsletter">
        <div><p class="eyebrow">A thoughtful note, occasionally</p><h2>Stay in the know.</h2><p>Get new <?= h(site_setting('site_name', 'Fieldnotes')) ?> stories in your inbox. Confirm by email; unsubscribe whenever you like.</p></div>
        <form action="newsletter-subscribe.php" method="post" class="newsletter-form">
            <?= csrf_field() ?>
            <label class="sr-only" for="newsletter-email">Email address</label>
            <input id="newsletter-email" name="email" type="email" maxlength="190" placeholder="Your email address" required>
            <div class="honeypot" aria-hidden="true"><label>Leave this field empty<input type="text" name="fax" tabindex="-1" autocomplete="off"></label></div>
            <button class="button button-dark" type="submit">Subscribe <span aria-hidden="true">↗</span></button>
        </form>
    </section>
    <div class="footer-inner">
        <a class="brand footer-brand" href="index.php"><?php if (site_setting('logo_path') !== ''): ?><img class="brand-logo" src="<?= h(site_setting('logo_path')) ?>" alt=""><?php else: ?><span class="brand-mark">f.</span><?php endif; ?><span><?= h(site_setting('site_name', 'Fieldnotes')) ?><span class="brand-period">.</span></span></a>
        <p><?= h(site_setting('site_description', 'Thoughtful stories for curious minds.')) ?></p>
        <?php if (site_setting('contact_email') !== ''): ?><a href="mailto:<?= h(site_setting('contact_email')) ?>"><?= h(site_setting('contact_email')) ?></a><?php endif; ?>
        <?php if (site_setting('contact_phone') !== ''): ?><a href="tel:<?= rawurlencode(site_setting('contact_phone')) ?>"><?= h(site_setting('contact_phone')) ?></a><?php endif; ?>
        <span>© <?= date('Y') ?> <?= h(site_setting('site_name', 'Fieldnotes')) ?></span>
    </div>
</footer>
<script>
(() => {
    const themeToggle = document.querySelector('.theme-toggle');
    const themeColor = document.querySelector('meta[name="theme-color"]');

    if (themeToggle) {
        const syncThemeToggle = () => {
            const isDark = document.documentElement.dataset.theme === 'dark';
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
                themeColor.content = isDark ? '#171916' : '#f5f3ed';
            }
        };

        syncThemeToggle();
        themeToggle.addEventListener('click', () => {
            const nextTheme = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
            document.documentElement.dataset.theme = nextTheme;
            syncThemeToggle();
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
        const desktopLayout = window.matchMedia('(min-width: 701px)');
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
