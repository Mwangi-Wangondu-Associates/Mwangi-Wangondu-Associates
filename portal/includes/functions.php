<?php
/**
 * Mwangi Wangondu & Associates — Common Security, Formatting & Utility Helpers
 */

declare(strict_types=1);

function e(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function portal_url(string $path = ''): string
{
    $clean = ltrim($path, '/');
    return $clean === '' ? PORTAL_BASE_URL . '/' : PORTAL_BASE_URL . '/' . $clean;
}

function mwa_safe_redirect_path(?string $candidate, string $fallback): string
{
    $clean = trim(str_replace(["\r", "\n", "\0", '\\'], '', (string)$candidate));
    if (
        $clean === ''
        || str_starts_with($clean, '/')
        || str_contains($clean, '://')
        || preg_match('/^[a-z][a-z0-9+.-]*:/i', $clean)
        || str_contains($clean, '..')
        || !preg_match('#^[a-zA-Z0-9_./?=&%-]+$#', $clean)
    ) {
        return $fallback;
    }
    return $clean;
}

function redirect(string $path): never
{
    $cleanPath = str_replace(["\r", "\n", "\0"], '', $path);
    $target = preg_match('#^https?://#i', $cleanPath) ? $cleanPath : portal_url($cleanPath);
    header('Location: ' . $target, true, 302);
    exit;
}

function set_flash(string $type, string $message): void
{
    if (!isset($_SESSION['flash_messages']) || !is_array($_SESSION['flash_messages'])) {
        $_SESSION['flash_messages'] = [];
    }
    $_SESSION['flash_messages'][] = [
        'type'    => $type,
        'message' => $message,
    ];
}

function consume_flash(): array
{
    $messages = $_SESSION['flash_messages'] ?? [];
    unset($_SESSION['flash_messages']);
    return is_array($messages) ? $messages : [];
}

function client_ip(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
}

function format_date(?string $date): string
{
    if ($date === null || trim($date) === '') {
        return '—';
    }
    try {
        $dt = new DateTimeImmutable($date);
        return $dt->format('d M Y');
    } catch (Throwable $e) {
        return e($date);
    }
}

function format_datetime(?string $dtString): string
{
    if ($dtString === null || trim($dtString) === '') {
        return '—';
    }
    try {
        $dt = new DateTimeImmutable($dtString, new DateTimeZone('UTC'));
        $localTz = new DateTimeZone(date_default_timezone_get());
        return $dt->setTimezone($localTz)->format('d M Y, H:i');
    } catch (Throwable $e) {
        return e($dtString);
    }
}

function format_bytes(int $bytes): string
{
    if ($bytes < 1024) {
        return $bytes . ' B';
    }
    $units = ['KB', 'MB', 'GB'];
    $size = $bytes / 1024;
    foreach ($units as $idx => $unit) {
        if ($size < 1024 || $idx === count($units) - 1) {
            return number_format($size, 1) . ' ' . $unit;
        }
        $size /= 1024;
    }
    return number_format($bytes / 1024, 1) . ' KB';
}

function validate_password_strength(string $password): ?string
{
    if (strlen($password) < 10) {
        return 'Password must be at least 10 characters long.';
    }
    if (!preg_match('/[A-Z]/', $password)) {
        return 'Password must include at least one uppercase letter.';
    }
    if (!preg_match('/[a-z]/', $password)) {
        return 'Password must include at least one lowercase letter.';
    }
    if (!preg_match('/[0-9]/', $password)) {
        return 'Password must include at least one number.';
    }
    if (!preg_match('/[^A-Za-z0-9]/', $password)) {
        return 'Password must include at least one special character.';
    }
    return null;
}

function log_activity(
    ?int $userId,
    string $action,
    ?string $entityType = null,
    ?int $entityId = null,
    ?string $details = null
): void {
    try {
        $pdo = mwa_db();
        $stmt = $pdo->prepare(
            'INSERT INTO activity_logs (user_id, action, entity_type, entity_id, details, ip_address, user_agent, created_at)
             VALUES (:user_id, :action, :entity_type, :entity_id, :details, :ip, :ua, UTC_TIMESTAMP())'
        );
        $ua = substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 250);
        $stmt->execute([
            ':user_id'     => $userId,
            ':action'      => substr($action, 0, 100),
            ':entity_type' => $entityType !== null ? substr($entityType, 0, 80) : null,
            ':entity_id'   => $entityId,
            ':details'     => $details,
            ':ip'          => client_ip(),
            ':ua'          => $ua,
        ]);
    } catch (Throwable $e) {
        error_log('Activity log insert failed: ' . $e->getMessage());
    }
}

function create_notification(
    int $userId,
    string $type,
    string $title,
    string $message,
    ?string $linkUrl = null
): void {
    try {
        $pdo = mwa_db();
        $stmt = $pdo->prepare(
            'INSERT INTO notifications (user_id, type, title, message, link_url, created_at)
             VALUES (:user_id, :type, :title, :message, :link_url, UTC_TIMESTAMP())'
        );
        $stmt->execute([
            ':user_id'  => $userId,
            ':type'     => substr($type, 0, 50),
            ':title'    => substr($title, 0, 180),
            ':message'  => substr($message, 0, 500),
            ':link_url' => $linkUrl !== null ? substr($linkUrl, 0, 255) : null,
        ]);
    } catch (Throwable $e) {
        error_log('Notification creation failed: ' . $e->getMessage());
    }
}

function notify_department(
    int $departmentId,
    string $type,
    string $title,
    string $message,
    ?string $linkUrl = null,
    ?int $excludeUserId = null
): void {
    try {
        $pdo = mwa_db();
        $stmt = $pdo->prepare("SELECT id FROM users WHERE department_id = :dept AND status = 'active'");
        $stmt->execute([':dept' => $departmentId]);
        foreach ($stmt->fetchAll() as $row) {
            $uid = (int)$row['id'];
            if ($excludeUserId !== null && $uid === $excludeUserId) {
                continue;
            }
            create_notification($uid, $type, $title, $message, $linkUrl);
        }
    } catch (Throwable $e) {
        error_log('Department notification failed: ' . $e->getMessage());
    }
}

function notify_all_active_users(
    string $type,
    string $title,
    string $message,
    ?string $linkUrl = null,
    ?int $excludeUserId = null
): void {
    try {
        $pdo = mwa_db();
        $stmt = $pdo->query("SELECT id FROM users WHERE status = 'active'");
        foreach ($stmt->fetchAll() as $row) {
            $uid = (int)$row['id'];
            if ($excludeUserId !== null && $uid === $excludeUserId) {
                continue;
            }
            create_notification($uid, $type, $title, $message, $linkUrl);
        }
    } catch (Throwable $e) {
        error_log('Broadcast notification failed: ' . $e->getMessage());
    }
}

function sync_overdue_tasks(PDO $pdo): void
{
    try {
        $today = (new DateTimeImmutable('now'))->format('Y-m-d');
        $stmt = $pdo->prepare(
            "UPDATE tasks
             SET status = 'Overdue', updated_at = UTC_TIMESTAMP()
             WHERE due_date IS NOT NULL
               AND due_date < :today
               AND status IN ('Pending', 'In Progress', 'Under Review')"
        );
        $stmt->execute([':today' => $today]);
    } catch (Throwable $e) {
        error_log('Overdue task sync skipped: ' . $e->getMessage());
    }
}

function status_tone_class(string $status): string
{
    return match ($status) {
        'Completed', 'Active', 'active', 'Resolved', 'Closed', 'Low' => 'tone-success',
        'In Progress', 'Under Review', 'Open', 'Medium', 'pending_activation' => 'tone-info',
        'Pending', 'High', 'Maintenance' => 'tone-warning',
        'Overdue', 'Urgent', 'inactive', 'Retired' => 'tone-danger',
        default => 'tone-neutral',
    };
}

function user_initials(string $fullName): string
{
    $parts = preg_split('/\s+/', trim($fullName)) ?: [];
    $initials = '';
    foreach (array_slice($parts, 0, 2) as $part) {
        if ($part !== '') {
            $initials .= strtoupper(substr($part, 0, 1));
        }
    }
    return $initials !== '' ? $initials : 'MW';
}
