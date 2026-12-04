<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/bootstrap.php';

$currentUser = require_login();
$redirectTo = mwa_safe_redirect_path($_POST['redirect_to'] ?? null, 'employee/announcements.php');

require_valid_csrf($redirectTo);
$pdo = mwa_db();
$action = (string)($_POST['action'] ?? '');

if ($action === 'create') {
    $canGlobal = has_permission($currentUser, 'manage_announcements');
    $canDept   = has_permission($currentUser, 'create_department_announcements');
    if (!$canGlobal && !$canDept) {
        set_flash('error', 'You do not have permission to post announcements.');
        redirect($redirectTo);
    }

    $title     = trim((string)($_POST['title'] ?? ''));
    $body      = trim((string)($_POST['body'] ?? ''));
    $category  = (string)($_POST['category'] ?? 'Department');
    $deptId    = isset($_POST['department_id']) && $_POST['department_id'] !== '' ? (int)$_POST['department_id'] : null;
    $isPinned  = !empty($_POST['is_pinned']) && $canGlobal ? 1 : 0;
    $expiresAt = trim((string)($_POST['expires_at'] ?? ''));

    if (!$canGlobal) {
        $category = 'Department';
        $deptId   = (int)$currentUser['department_id'];
    }

    $allowedCats = ['Company-Wide', 'Department', 'Executive', 'Compliance', 'IT Notice'];
    if (!in_array($category, $allowedCats, true)) {
        $category = 'Company-Wide';
    }

    if ($title === '' || $body === '') {
        set_flash('error', 'Announcement title and message are required.');
        redirect($redirectTo);
    }

    $validExpires = null;
    if ($expiresAt !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $expiresAt)) {
        $validExpires = $expiresAt;
    }

    $stmt = $pdo->prepare(
        'INSERT INTO announcements (title, body, category, department_id, is_pinned, created_by, published_at, expires_at, created_at)
         VALUES (:title, :body, :cat, :dept, :pinned, :creator, UTC_TIMESTAMP(), :exp, UTC_TIMESTAMP())'
    );
    $stmt->execute([
        ':title'   => substr($title, 0, 200),
        ':body'    => $body,
        ':cat'     => $category,
        ':dept'    => $deptId,
        ':pinned'  => $isPinned,
        ':creator' => (int)$currentUser['id'],
        ':exp'     => $validExpires,
    ]);
    $annId = (int)$pdo->lastInsertId();

    log_activity((int)$currentUser['id'], 'announcement_published', 'announcement', $annId, 'Published: ' . $title);

    if ($deptId === null) {
        notify_all_active_users('announcement', 'Announcement: ' . $title, 'Posted by ' . $currentUser['full_name'], 'employee/announcements.php', (int)$currentUser['id']);
    } else {
        notify_department($deptId, 'announcement', 'Department Notice: ' . $title, 'Posted by ' . $currentUser['full_name'], 'employee/announcements.php', (int)$currentUser['id']);
    }

    set_flash('success', 'Announcement published.');
    redirect($redirectTo);
}

if ($action === 'delete') {
    $annId = (int)($_POST['announcement_id'] ?? 0);
    $stmt = $pdo->prepare('SELECT * FROM announcements WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $annId]);
    $ann = $stmt->fetch();

    if (!$ann || (!has_permission($currentUser, 'manage_announcements') && (int)$ann['created_by'] !== (int)$currentUser['id'])) {
        set_flash('error', 'You do not have permission to delete this announcement.');
        redirect($redirectTo);
    }

    $pdo->prepare('DELETE FROM announcements WHERE id = :id')->execute([':id' => $annId]);
    log_activity((int)$currentUser['id'], 'announcement_deleted', 'announcement', $annId, 'Removed announcement: ' . $ann['title']);
    set_flash('success', 'Announcement deleted.');
    redirect($redirectTo);
}

set_flash('error', 'Unsupported announcement action.');
redirect($redirectTo);
