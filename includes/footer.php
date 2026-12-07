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
</body>
</html>
