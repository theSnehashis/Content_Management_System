<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/config/database.php';

$filename = $argv[1] ?? '';
$targetDatabase = $argv[2] ?? DB_NAME;
$confirmation = $argv[3] ?? '';
if (!preg_match('/^cms_blog-\d{8}-\d{6}-[a-f0-9]{8}\.sql$/', $filename)
    || !preg_match('/^[A-Za-z0-9_]{1,64}$/', $targetDatabase)
    || $confirmation !== '--confirm-restore=' . $targetDatabase) {
    fwrite(STDERR, "Usage: php restore-database.php <backup-filename.sql> [target-database] --confirm-restore=<target-database>\n");
    exit(2);
}
$xamppRoot = dirname(PHP_BINARY, 2);
$backupDirectory = $xamppRoot . DIRECTORY_SEPARATOR . 'cms_blog_backups';
$backupPath = realpath($backupDirectory . DIRECTORY_SEPARATOR . $filename);
$allowedPrefix = realpath($backupDirectory) . DIRECTORY_SEPARATOR;
if ($backupPath === false || !str_starts_with(strtolower($backupPath), strtolower($allowedPrefix)) || !is_file($backupPath)) {
    throw new RuntimeException('The requested backup file is not in the protected backup directory.');
}
$mysqlTool = realpath($xamppRoot . DIRECTORY_SEPARATOR . 'mysql' . DIRECTORY_SEPARATOR . 'bin' . DIRECTORY_SEPARATOR . 'mysql.exe');
if ($mysqlTool === false) {
    throw new RuntimeException('mysql.exe was not found in the XAMPP MySQL installation.');
}
$command = [$mysqlTool, '--default-character-set=utf8mb4', '--host=' . DB_HOST, '--user=' . DB_USER, $targetDatabase];
$environment = [
    'SystemRoot' => getenv('SystemRoot') ?: 'C:\\Windows',
    'PATH' => getenv('PATH') ?: '',
    'MYSQL_PWD' => DB_PASS,
];
$process = proc_open(
    $command,
    [0 => ['file', $backupPath, 'rb'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
    $pipes,
    null,
    $environment
);
if (!is_resource($process)) {
    throw new RuntimeException('The database restore process could not be started.');
}
$output = stream_get_contents($pipes[1]);
$errorOutput = stream_get_contents($pipes[2]);
fclose($pipes[1]);
fclose($pipes[2]);
$exitCode = proc_close($process);
if ($exitCode !== 0) {
    throw new RuntimeException('Database restore failed: ' . trim((string) $errorOutput));
}
fwrite(STDOUT, "Database restored from $filename into $targetDatabase\n" . (string) $output);
