<?php
declare(strict_types=1);

define('DB_HOST', (string) (getenv('DB_HOST') ?: '127.0.0.1'));
define('DB_NAME', (string) (getenv('DB_NAME') ?: 'cms_blog'));
define('DB_USER', (string) (getenv('DB_USER') ?: 'root'));
define('DB_PASS', (string) (getenv('DB_PASS') ?: ''));

function db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    } catch (PDOException $exception) {
        throw new RuntimeException(
            'Could not connect to MySQL. Start MySQL in XAMPP, import database.sql, and check config/database.php.',
            0,
            $exception
        );
    }

    return $pdo;
}
