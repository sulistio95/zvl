<?php
declare(strict_types=1);

$root = dirname(__DIR__);

date_default_timezone_set('Asia/Jakarta');

$appConfigFile = $root . '/config/app.php';
$dbConfigFile = $root . '/config/database.php';

$appConfig = is_file($appConfigFile) ? require $appConfigFile : require $root . '/config/app.example.php';
$dbConfig = is_file($dbConfigFile) ? require $dbConfigFile : null;

if (!is_array($appConfig)) {
    throw new RuntimeException('Invalid application configuration.');
}

if (isset($appConfig['timezone']) && is_string($appConfig['timezone'])) {
    date_default_timezone_set($appConfig['timezone']);
}

$pdo = null;

if (is_array($dbConfig)) {
    $required = ['host', 'database', 'username', 'password'];
    foreach ($required as $key) {
        if (!array_key_exists($key, $dbConfig)) {
            throw new RuntimeException('Missing database configuration: ' . $key);
        }
    }

    $port = (int) ($dbConfig['port'] ?? 3306);
    $charset = (string) ($dbConfig['charset'] ?? 'utf8mb4');
    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=%s',
        $dbConfig['host'],
        $port,
        $dbConfig['database'],
        $charset
    );

    $pdo = new PDO($dsn, (string) $dbConfig['username'], (string) $dbConfig['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
}
