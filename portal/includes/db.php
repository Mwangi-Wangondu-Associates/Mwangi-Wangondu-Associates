<?php
/**
 * Mwangi Wangondu & Associates — PDO Database Connection & Settings Access
 */

declare(strict_types=1);

function mwa_db_config_path(): ?string
{
    $candidates = [
        dirname(PORTAL_ROOT, 1) . '/mwa_portal_config/database.php',
        dirname(PORTAL_ROOT, 2) . '/mwa_portal_config/database.php',
        PORTAL_ROOT . '/config/database.php',
    ];

    foreach ($candidates as $path) {
        if (@is_file($path)) {
            return $path;
        }
    }
    return null;
}

function mwa_db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $configPath = mwa_db_config_path();
    if ($configPath === null) {
        throw new RuntimeException('Database configuration file not found. Follow setup instructions to create config/database.php.');
    }

    $cfg = require $configPath;
    if (!is_array($cfg) || empty($cfg['database']) || empty($cfg['username'])) {
        throw new RuntimeException('Invalid database configuration structure.');
    }

    $host    = $cfg['host'] ?? 'localhost';
    $port    = $cfg['port'] ?? '3306';
    $dbname  = $cfg['database'];
    $charset = $cfg['charset'] ?? 'utf8mb4';

    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=%s', $host, $port, $dbname, $charset);

    $pdo = new PDO($dsn, (string)$cfg['username'], (string)($cfg['password'] ?? ''), [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::ATTR_TIMEOUT            => 5,
    ]);

    return $pdo;
}

function mwa_is_installed(): bool
{
    if (mwa_db_config_path() === null) {
        return false;
    }
    try {
        $pdo = mwa_db();
        $stmt = $pdo->query("SELECT COUNT(*) AS cnt FROM users u INNER JOIN roles r ON r.id = u.role_id WHERE r.is_system_admin = 1 AND u.status = 'active'");
        $row = $stmt->fetch();
        return $row && (int)$row['cnt'] > 0;
    } catch (Throwable $e) {
        return false;
    }
}

function mwa_get_all_settings(): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }

    $cache = [];
    try {
        $pdo = mwa_db();
        $stmt = $pdo->query('SELECT setting_key, setting_value FROM system_settings');
        foreach ($stmt->fetchAll() as $row) {
            $cache[(string)$row['setting_key']] = (string)($row['setting_value'] ?? '');
        }
    } catch (Throwable $e) {
        // Safe fallback when schema isn't seeded yet
    }
    return $cache;
}

function mwa_get_setting(string $key, string $default = ''): string
{
    $settings = mwa_get_all_settings();
    return array_key_exists($key, $settings) ? $settings[$key] : $default;
}
