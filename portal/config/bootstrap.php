<?php
/**
 * Mwangi Wangondu & Associates — Core Application Bootstrap
 */

declare(strict_types=1);

if (defined('MWA_PORTAL_BOOTSTRAPPED')) {
    return;
}
define('MWA_PORTAL_BOOTSTRAPPED', true);
define('PORTAL_ROOT', dirname(__DIR__));

// Load optional app config (prefer outside document root when present; guard against open_basedir)
$appConfigCandidates = [
    dirname(PORTAL_ROOT, 1) . '/mwa_portal_config/app.php',
    dirname(PORTAL_ROOT, 2) . '/mwa_portal_config/app.php',
    PORTAL_ROOT . '/config/app.php',
];
$appConfig = [];

foreach ($appConfigCandidates as $candidateAppCfg) {
    if (@is_file($candidateAppCfg)) {
        $loaded = require $candidateAppCfg;
        if (is_array($loaded)) {
            $appConfig = $loaded;
            break;
        }
    }
}

$environment = $appConfig['environment'] ?? 'production';
define('PORTAL_ENV', $environment);
define('PORTAL_DEMO_MODE', !empty($appConfig['demo_mode']));

$timezone = $appConfig['timezone'] ?? 'Africa/Nairobi';
date_default_timezone_set($timezone);

$storagePath = $appConfig['storage_path'] ?? (PORTAL_ROOT . '/storage');
define('PORTAL_STORAGE_PATH', rtrim((string)$storagePath, '/\\'));
define('PORTAL_UPLOADS_PATH', PORTAL_STORAGE_PATH . '/uploads');
define('PORTAL_LOGS_PATH', PORTAL_STORAGE_PATH . '/logs');

if (!is_dir(PORTAL_LOGS_PATH)) {
    @mkdir(PORTAL_LOGS_PATH, 0750, true);
}
if (!is_dir(PORTAL_UPLOADS_PATH)) {
    @mkdir(PORTAL_UPLOADS_PATH, 0750, true);
}

// Configure safe PHP error handling
if ($environment === 'development') {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_STRICT);
}
ini_set('log_errors', '1');
ini_set('error_log', PORTAL_LOGS_PATH . '/portal_php_errors.log');

// Resolve base URL reliably for both subdomain roots (https://portal.domain)
// and subdirectories (https://domain/portal), even across symlinked CageFS paths.
function mwa_detect_base_url(array $appConfig): string
{
    if (!empty($appConfig['base_url'])) {
        return rtrim((string)$appConfig['base_url'], '/');
    }

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
        || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');

    $scheme = $isHttps ? 'https' : 'http';
    $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';

    $portalRaw  = str_replace('\\', '/', rtrim(PORTAL_ROOT, '/\\'));
    $portalReal = str_replace('\\', '/', (string)(@realpath(PORTAL_ROOT) ?: $portalRaw));
    $docRaw     = isset($_SERVER['DOCUMENT_ROOT']) ? str_replace('\\', '/', rtrim((string)$_SERVER['DOCUMENT_ROOT'], '/\\')) : '';
    $docReal    = $docRaw !== '' ? str_replace('\\', '/', (string)(@realpath($docRaw) ?: $docRaw)) : '';

    $relativePath = null;
    if ($docReal !== '' && strpos($portalReal, $docReal) === 0) {
        $relativePath = substr($portalReal, strlen($docReal));
    } elseif ($docRaw !== '' && strpos($portalRaw, $docRaw) === 0) {
        $relativePath = substr($portalRaw, strlen($docRaw));
    }

    if ($relativePath === null && !empty($_SERVER['SCRIPT_FILENAME']) && !empty($_SERVER['SCRIPT_NAME'])) {
        $scriptDirFs = str_replace('\\', '/', dirname((string)(@realpath($_SERVER['SCRIPT_FILENAME']) ?: $_SERVER['SCRIPT_FILENAME'])));
        $depth = 0;
        if (strpos($scriptDirFs, $portalReal) === 0) {
            $sub = trim(substr($scriptDirFs, strlen($portalReal)), '/');
            $depth = $sub === '' ? 0 : count(explode('/', $sub));
        }
        $scriptDirUrl = trim(str_replace('\\', '/', dirname((string)$_SERVER['SCRIPT_NAME'])), '/');
        $segments = $scriptDirUrl === '' ? [] : explode('/', $scriptDirUrl);
        if ($depth > 0 && count($segments) >= $depth) {
            $segments = array_slice($segments, 0, count($segments) - $depth);
        } elseif ($depth > 0) {
            $segments = [];
        }
        $relativePath = empty($segments) ? '' : '/' . implode('/', $segments);
    }

    $relativePath = '/' . ltrim((string)($relativePath ?? ''), '/');
    $relativePath = rtrim($relativePath, '/');

    return $scheme . '://' . $host . $relativePath;
}

define('PORTAL_BASE_URL', mwa_detect_base_url($appConfig));

function mwa_is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
        || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
}

// Security Headers
if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
}

// Start hardened PHP session
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => mwa_is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_name('MWA_PORTAL_SESS');
    session_start();
}

require_once PORTAL_ROOT . '/includes/db.php';
require_once PORTAL_ROOT . '/includes/functions.php';
require_once PORTAL_ROOT . '/includes/csrf.php';
require_once PORTAL_ROOT . '/includes/permissions.php';
require_once PORTAL_ROOT . '/includes/auth.php';
require_once PORTAL_ROOT . '/includes/mailer.php';

function mwa_is_demo_mode(): bool
{
    return defined('PORTAL_DEMO_MODE') && PORTAL_DEMO_MODE === true;
}

function mwa_is_demo_user(?array $user): bool
{
    if (!$user) {
        return false;
    }
    $email = strtolower((string)($user['email'] ?? ''));
    return ((int)($user['is_demo'] ?? 0) === 1)
        || str_ends_with($email, '.demo@mwangiwangonduandassociates.co.ke');
}
