# Fieldnotes — PHP & MySQL blog CMS

A responsive editorial blog and author CMS built for PHP, MySQL, and XAMPP. Anyone can register as an author, save private drafts, and submit stories for editorial review. Editors and super-administrators control publication. The public site includes searchable, category-filtered story listings and individual article pages.

## Run locally with XAMPP

1. Copy this folder into `C:\xampp\htdocs\cms_blog` if it is not already there.
2. Open the XAMPP Control Panel and start **Apache** and **MySQL**.
3. Visit `http://localhost/phpmyadmin`, choose **Import**, select this project's `database.sql`, and run the import. The script creates the `cms_blog` database and its tables.
4. If your local MySQL credentials differ from the XAMPP defaults, set the `DB_HOST`, `DB_NAME`, `DB_USER`, and `DB_PASS` environment variables for Apache and PHP. Defaults are provided in `config/database.php` for XAMPP.
5. Open `http://localhost/cms_blog/` and use **Become an author** to create your author account.

### Set up an administrator

1. Register an author account and sign in.
2. In phpMyAdmin, select the `cms_blog` database and open the **SQL** tab.
3. Promote your account to Super Administrator with this statement, replacing the email with the address you registered:

   ```sql
   UPDATE authors SET role = 'super_admin' WHERE email = 'you@example.com';
   ```

4. Sign out, then open `http://localhost/cms_blog/admin-login.php` and use the same credentials. The public navigation also shows **Admin sign in**; protected administration pages send signed-out visitors to this portal. Authors and editors continue to use `http://localhost/cms_blog/login.php`.

For an existing database, back it up first. Apply the legacy SQL migrations only when needed: `upgrade_admin.sql` (only if there is no role column), `upgrade_accounts.sql`, `upgrade_moderation.sql` (if the pending review state is missing), and `upgrade_editorial.sql`. Then run these CLI migrations once, in order, from an elevated or otherwise permitted Windows account:

```powershell
C:\xampp\php\php.exe C:\xampp\htdocs\cms_blog\upgrade_taxonomy.php
C:\xampp\php\php.exe C:\xampp\htdocs\cms_blog\upgrade_community.php
C:\xampp\php\php.exe C:\xampp\htdocs\cms_blog\upgrade_analytics.php
C:\xampp\php\php.exe C:\xampp\htdocs\cms_blog\upgrade_newsletter.php
C:\xampp\php\php.exe C:\xampp\htdocs\cms_blog\upgrade_operations.php
C:\xampp\php\php.exe C:\xampp\htdocs\cms_blog\upgrade_reading_time.php
```

The operations migration also adds the featured-story flag and index, and indexes existing top-level featured-image uploads in the media library. New installations should import `database.sql` only; do not rerun legacy SQL migrations unnecessarily.

Password reset and newsletter confirmation links use PHP `mail()`. Configure a working SMTP/sendmail transport in XAMPP and set the `APP_BASE_URL` and `MAIL_FROM` environment variables for Apache and PHP before using password recovery or newsletter subscriptions. Defaults are provided in `config/app.php`. Successful local form submission does not guarantee delivery; verify the SMTP transport.

### Database backup and restore

The CLI backup utility writes timestamped SQL dumps outside the web root to `C:\xampp\cms_blog_backups`:

```powershell
C:\xampp\php\php.exe C:\xampp\htdocs\cms_blog\backup-database.php
```

Restore only after confirming the selected backup is correct; restoring replaces matching database tables and can discard newer data:

```powershell
C:\xampp\php\php.exe C:\xampp\htdocs\cms_blog\restore-database.php cms_blog-YYYYMMDD-HHMMSS-xxxxxxxx.sql cms_blog --confirm-restore=cms_blog
```

The optional target database must already exist and defaults to `cms_blog`. To verify recovery without overwriting production data, create an empty staging schema and supply its name as the second argument; the confirmation value must exactly match that target:

```powershell
C:\xampp\mysql\bin\mysql.exe -uroot -e "CREATE DATABASE cms_blog_restore_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
C:\xampp\php\php.exe C:\xampp\htdocs\cms_blog\restore-database.php cms_blog-YYYYMMDD-HHMMSS-xxxxxxxx.sql cms_blog_restore_test --confirm-restore=cms_blog_restore_test
```

Keep the backup directory restricted to trusted operating-system accounts, copy backups to an independent secure location, and periodically test recovery against a separate test database. The tool requires the XAMPP `mysqldump.exe` and `mysql.exe` utilities and configured database credentials.

## Features

- Public journal home page with search, category filters, pagination, and story cards.
- Article pages with author attribution, estimated reading time, and total visible time spent per reader. Reading time is saved per browser and survives reloads and revisits.
- Reader, author, editor, and super-administrator roles with active-account checks.
- Author registration, sign-in, profile editing, password changes, and expiring one-time password reset tokens.
- Separate author and administrator sign-in portals; admin sign-in accepts only active super-administrator accounts, while authors and editors use the author portal.
- Separate reader, author, editor, and super-administrator workspaces.
- Private author studio with draft/review/published status, post counts, and post management.
- Authors can create and edit their own drafts, submit work for approval, and delete their own stories.
- Editors and super-administrators can publish or unpublish stories; the public journal displays published stories only.
- Editors and super-administrators can feature published stories from the story editor or management list; featured selections appear on the public homepage and are included in revision restores.
- Story editor includes a basic rich-text toolbar with server-side HTML allow-list sanitization, private preview, SEO title/description, and validated featured-image uploads.
- Editors can schedule publishing, review previous content revisions, restore versions, and move stories to Trash and restore them.
- Admins can create, edit, nest, and delete categories and tags. Authors can assign multiple managed categories/tags, while visitors can filter by taxonomy and publication date.
- The public site provides related stories, social metadata, SEO-friendly `/story/{slug}/` pages, and `/sitemap.xml`.
- Uploaded images are limited to JPEG, PNG, and WebP, capped at 5 MB, and stored under a non-executable uploads directory.
- Administrator dashboard with a prioritized review queue, global post editing/moderation, author search, role management, and account removal.
- Shared media library with validated image uploads, search, featured-image reuse, reference-aware deletion, and upload metadata.
- Website branding/contact settings, an independently managed homepage hero image, administrative activity trail, analytics CSV export, newsletter double opt-in, and CLI database backup/recovery.
- Admin role is assigned explicitly in MySQL; public registration cannot grant administrator access.
- Prepared SQL statements, HTML output escaping, CSRF checks, and ownership checks.
- A modern editorial interface across public and workspace pages, with saved light/dark themes and reduced-motion-aware transitions.
- Responsive layouts for mobile, tablet, and desktop.

### Scheduled publishing

Scheduled stories are published by `cron/publish-scheduled.php`; the public site does not run scheduler updates during visitor requests. For local XAMPP on Windows, create a Windows Task Scheduler task that runs `C:\xampp\php\php.exe` with argument `C:\xampp\htdocs\cms_blog\cron\publish-scheduled.php` every few minutes. The command is CLI-only.

## Requirements

- PHP 8.1+ with PDO MySQL, DOM, and Fileinfo extensions enabled.
- MySQL 5.7+ or MariaDB 10.4+.

### Local quality checks

Run the PHP syntax and focused CSV-formula-safety checks from PowerShell:

```powershell
Get-ChildItem C:\xampp\htdocs\cms_blog -Filter *.php -Recurse | ForEach-Object { C:\xampp\php\php.exe -l $_.FullName }
C:\xampp\php\php.exe C:\xampp\htdocs\cms_blog\tests\quality-gates.php
```

This project is an actively developed application, not a certified or independently audited commercial release. Before public deployment, configure HTTPS and SMTP, use least-privilege database credentials, protect application configuration and backups, and perform security, accessibility, load, privacy, and recovery testing in the intended hosting environment.
