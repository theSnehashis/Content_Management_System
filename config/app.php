<?php
declare(strict_types=1);

$appBaseUrl = rtrim((string) (getenv('APP_BASE_URL') ?: 'http://localhost/cms_blog'), '/');
$appBaseScheme = strtolower((string) parse_url($appBaseUrl, PHP_URL_SCHEME));
if (!filter_var($appBaseUrl, FILTER_VALIDATE_URL) || !in_array($appBaseScheme, ['http', 'https'], true)) {
    throw new RuntimeException('APP_BASE_URL must be a valid HTTP or HTTPS URL.');
}
$mailFrom = (string) (getenv('MAIL_FROM') ?: 'Fieldnotes <no-reply@localhost>');
if ($mailFrom === '' || strlen($mailFrom) > 190 || preg_match('/[\r\n]/', $mailFrom)) {
    throw new RuntimeException('MAIL_FROM must be a valid single-line email header value.');
}
define('APP_BASE_URL', $appBaseUrl);
define('MAIL_FROM', $mailFrom);
