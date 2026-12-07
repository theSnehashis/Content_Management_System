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
