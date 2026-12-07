<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/config/database.php';

$xamppRoot = dirname(PHP_BINARY, 2);
$dumpTool = realpath($xamppRoot . DIRECTORY_SEPARATOR . 'mysql' . DIRECTORY_SEPARATOR . 'bin' . DIRECTORY_SEPARATOR . 'mysqldump.exe');
if ($dumpTool === false) {
    throw new RuntimeException('mysqldump.exe was not found in the XAMPP MySQL installation.');
}
$backupDirectory = $xamppRoot . DIRECTORY_SEPARATOR . 'cms_blog_backups';
if (!is_dir($backupDirectory) && !mkdir($backupDirectory, 0700, true) && !is_dir($backupDirectory)) {
    throw new RuntimeException('The private database backup directory could not be created.');
}
$backupPath = $backupDirectory . DIRECTORY_SEPARATOR . 'cms_blog-' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.sql';
$command = [
    $dumpTool,
    '--single-transaction',
    '--routines',
    '--triggers',
    '--default-character-set=utf8mb4',
    '--host=' . DB_HOST,
    '--user=' . DB_USER,
    DB_NAME,
];
$environment = [
    'SystemRoot' => getenv('SystemRoot') ?: 'C:\\Windows',
    'PATH' => getenv('PATH') ?: '',
    'MYSQL_PWD' => DB_PASS,
];
$process = proc_open(
    $command,
    [0 => ['pipe', 'r'], 1 => ['file', $backupPath, 'wb'], 2 => ['pipe', 'w']],
    $pipes,
    null,
    $environment
);
if (!is_resource($process)) {
    throw new RuntimeException('The database backup process could not be started.');
}
fclose($pipes[0]);
$errorOutput = stream_get_contents($pipes[2]);
fclose($pipes[2]);
$exitCode = proc_close($process);
if ($exitCode !== 0 || !is_file($backupPath) || filesize($backupPath) === 0) {
    if (is_file($backupPath)) {
        unlink($backupPath);
    }
    throw new RuntimeException('Database backup failed: ' . trim((string) $errorOutput));
}
fwrite(STDOUT, "Backup created: $backupPath\n");
