<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/bootstrap.php';

$currentUser = require_login();
require_valid_csrf('employee/notifications.php');

$action = (string)($_POST['action'] ?? '');
$redirectTo = (string)($_POST['redirect_to'] ?? 'employee/notifications.php');
if (str_starts_with($redirectTo, '/')) {
    $basePath = rtrim((string)(parse_url(PORTAL_BASE_URL, PHP_URL_PATH) ?: ''), '/');
    if ($basePath !== '' && str_starts_with($redirectTo, $basePath . '/')) {
        $redirectTo = substr($redirectTo, strlen($basePath) + 1);
    } elseif ($basePath === '') {
        $redirectTo = ltrim($redirectTo, '/');
    } else {
        $redirectTo = 'employee/notifications.php';
    }
}
$redirectTo = mwa_safe_redirect_path($redirectTo, 'employee/notifications.php');

$pdo = mwa_db();
if ($action === 'mark_read') {
    $notifId = (int)($_POST['notification_id'] ?? 0);
    if ($notifId > 0) {
        $stmt = $pdo->prepare('UPDATE notifications SET is_read = 1, read_at = UTC_TIMESTAMP() WHERE id = :id AND user_id = :uid');
        $stmt->execute([':id' => $notifId, ':uid' => (int)$currentUser['id']]);
    }
} elseif ($action === 'mark_all_read') {
    $stmt = $pdo->prepare('UPDATE notifications SET is_read = 1, read_at = UTC_TIMESTAMP() WHERE user_id = :uid AND is_read = 0');
    $stmt->execute([':uid' => (int)$currentUser['id']]);
    set_flash('success', 'All notifications marked as read.');
}

redirect($redirectTo);
