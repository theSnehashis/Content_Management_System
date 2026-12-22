<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../includes/bootstrap.php';

$cases = [
    '=1+1' => "'=1+1",
    '+SUM(A1:A2)' => "'+SUM(A1:A2)",
    '-2+3' => "'-2+3",
    '@SUM(A1)' => "'@SUM(A1)",
    " \t=HYPERLINK(\"https://example.invalid\")" => "' \t=HYPERLINK(\"https://example.invalid\")",
    'Ordinary article text' => 'Ordinary article text',
    '' => '',
];

foreach ($cases as $input => $expected) {
    if (csv_safe_cell($input) !== $expected) {
        fwrite(STDERR, "CSV formula-safety check failed.\n");
        exit(1);
    }
}

fwrite(STDOUT, sprintf("CSV formula-safety checks passed (%d cases).\n", count($cases)));

$durationCases = [
    0 => '0 sec',
    59 => '59 sec',
    60 => '1 min',
    125 => '2 min 5 sec',
    3600 => '1 hr',
    3665 => '1 hr 1 min',
];
foreach ($durationCases as $seconds => $expected) {
    if (format_read_duration($seconds) !== $expected) {
        fwrite(STDERR, "Reading-time formatting check failed.\n");
        exit(1);
    }
}

fwrite(STDOUT, sprintf("Reading-time formatting checks passed (%d cases).\n", count($durationCases)));

if (reading_time_minutes('') !== 1 || reading_time_minutes(str_repeat('word ', 441)) !== 3) {
    fwrite(STDERR, "Reading-time estimate check failed.\n");
    exit(1);
}
fwrite(STDOUT, "Reading-time estimate checks passed.\n");

if (format_activity_details('{}') !== '—'
    || format_activity_details('{"status":"published","featured":true}') !== 'Status: published · Featured: Yes') {
    fwrite(STDERR, "Activity details formatting check failed.\n");
    exit(1);
}
fwrite(STDOUT, "Activity details formatting checks passed.\n");

// TOTP 2FA round-trip check
$secret = totp_generate_secret();
$code = totp_code($secret);
if (!totp_verify($secret, $code) || totp_verify($secret, '000000')) {
    fwrite(STDERR, "TOTP 2FA check failed.\n");
    exit(1);
}
fwrite(STDOUT, "TOTP 2FA checks passed.\n");

// Cache round-trip check
cache_set('qg_test', 'hello-cache');
if (cache_get('qg_test', 60) !== 'hello-cache') {
    fwrite(STDERR, "Cache check failed.\n");
    exit(1);
}
cache_invalidate('qg_test');
if (cache_get('qg_test', 60) !== null) {
    fwrite(STDERR, "Cache invalidation check failed.\n");
    exit(1);
}
fwrite(STDOUT, "Cache checks passed.\n");
