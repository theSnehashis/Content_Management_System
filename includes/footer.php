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
            <a href="index.php">All stories</a>
            <a href="index.php#latest">Search archive</a>
            <a href="feed.xml">RSS feed</a>
            <a href="sitemap.xml">Sitemap</a>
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
