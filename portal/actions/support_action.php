<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/bootstrap.php';

$currentUser = require_login();
$redirectTo = mwa_safe_redirect_path($_POST['redirect_to'] ?? null, 'departments/it.php');

require_valid_csrf($redirectTo);
$pdo = mwa_db();
$action = (string)($_POST['action'] ?? '');

if ($action === 'create_ticket') {
    $subject  = trim((string)($_POST['subject'] ?? ''));
    $category = (string)($_POST['category'] ?? 'Portal Issue');
    $priority = (string)($_POST['priority'] ?? 'Medium');
    $desc     = trim((string)($_POST['description'] ?? ''));

    $allowedCats = ['Account Access', 'Email & Webmail', 'Portal Issue', 'Hardware & Network', 'Security'];
    if (!in_array($category, $allowedCats, true)) {
        $category = 'Portal Issue';
    }
    if (!in_array($priority, ['Low', 'Medium', 'High', 'Urgent'], true)) {
        $priority = 'Medium';
    }
    if ($subject === '' || $desc === '') {
        set_flash('error', 'Ticket subject and description are required.');
        redirect($redirectTo);
    }

    $ticketRef = 'IT-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(2)));
    $stmt = $pdo->prepare(
        "INSERT INTO support_tickets (ticket_ref, requester_id, department_id, subject, category, priority, status, description, created_at)
         VALUES (:ref, :req, :dept, :subj, :cat, :prio, 'Open', :descr, UTC_TIMESTAMP())"
    );
    $stmt->execute([
        ':ref'   => $ticketRef,
        ':req'   => (int)$currentUser['id'],
        ':dept'  => (int)$currentUser['department_id'],
        ':subj'  => substr($subject, 0, 180),
        ':cat'   => $category,
        ':prio'  => $priority,
        ':descr' => $desc,
    ]);
    $ticketId = (int)$pdo->lastInsertId();

    $itDeptStmt = $pdo->query("SELECT id FROM departments WHERE slug = 'it' LIMIT 1");
    $itDept = $itDeptStmt->fetch();
    if ($itDept) {
        notify_department((int)$itDept['id'], 'support_ticket', 'New IT Support Ticket: ' . $ticketRef, $subject . ' (' . $priority . ')', 'departments/it.php', (int)$currentUser['id']);
    }

    log_activity((int)$currentUser['id'], 'support_ticket_created', 'support_ticket', $ticketId, 'Submitted ticket ' . $ticketRef);
    set_flash('success', 'Support request ' . $ticketRef . ' submitted to IT.');
    redirect($redirectTo);
}

if ($action === 'update_ticket') {
    if (!has_permission($currentUser, 'manage_support_tickets')) {
        set_flash('error', 'Only IT Administrators or System Administrators can update support tickets.');
        redirect($redirectTo);
    }

    $ticketId   = (int)($_POST['ticket_id'] ?? 0);
    $status     = (string)($_POST['status'] ?? 'Open');
    $resolution = trim((string)($_POST['resolution_notes'] ?? ''));

    if (!in_array($status, ['Open', 'In Progress', 'Resolved', 'Closed'], true)) {
        $status = 'Open';
    }

    $tStmt = $pdo->prepare('SELECT * FROM support_tickets WHERE id = :id LIMIT 1');
    $tStmt->execute([':id' => $ticketId]);
    $ticket = $tStmt->fetch();
    if (!$ticket) {
        set_flash('error', 'Ticket not found.');
        redirect($redirectTo);
    }

    $upd = $pdo->prepare(
        'UPDATE support_tickets SET status = :status, assigned_to = :assignee, resolution_notes = :notes, updated_at = UTC_TIMESTAMP() WHERE id = :id'
    );
    $upd->execute([
        ':status'   => $status,
        ':assignee' => (int)$currentUser['id'],
        ':notes'    => $resolution !== '' ? $resolution : $ticket['resolution_notes'],
        ':id'       => $ticketId,
    ]);

    if ((int)$ticket['requester_id'] !== (int)$currentUser['id']) {
        create_notification(
            (int)$ticket['requester_id'],
            'support_ticket_updated',
            'IT Ticket ' . $ticket['ticket_ref'] . ': ' . $status,
            $currentUser['full_name'] . ' updated your support request.',
            'employee/profile.php'
        );
    }

    log_activity((int)$currentUser['id'], 'support_ticket_updated', 'support_ticket', $ticketId, 'Updated ' . $ticket['ticket_ref'] . ' -> ' . $status);
    set_flash('success', 'Ticket ' . $ticket['ticket_ref'] . ' updated.');
    redirect($redirectTo);
}

if ($action === 'create_asset') {
    if (!has_permission($currentUser, 'manage_it_assets')) {
        set_flash('error', 'You do not have permission to modify the IT Asset Register.');
        redirect($redirectTo);
    }

    $tag    = strtoupper(trim((string)($_POST['asset_tag'] ?? '')));
    $name   = trim((string)($_POST['asset_name'] ?? ''));
    $type   = (string)($_POST['asset_type'] ?? 'Laptop');
    $serial = trim((string)($_POST['serial_number'] ?? ''));
    $deptId = !empty($_POST['department_id']) ? (int)$_POST['department_id'] : null;
    $userId = !empty($_POST['assigned_to']) ? (int)$_POST['assigned_to'] : null;
    $status = (string)($_POST['status'] ?? 'Active');
    $notes  = trim((string)($_POST['notes'] ?? ''));

    if ($tag === '' || $name === '') {
        set_flash('error', 'Asset tag and asset name are required.');
        redirect($redirectTo);
    }

    $allowedTypes = ['Laptop', 'Desktop', 'Software License', 'Server / Domain', 'Network Device', 'Other'];
    if (!in_array($type, $allowedTypes, true)) {
        $type = 'Other';
    }
    if (!in_array($status, ['Active', 'Maintenance', 'Retired'], true)) {
        $status = 'Active';
    }

    try {
        $ins = $pdo->prepare(
            'INSERT INTO it_assets (asset_tag, asset_name, asset_type, assigned_to, department_id, serial_number, status, notes, created_at)
             VALUES (:tag, :name, :type, :uid, :did, :serial, :status, :notes, UTC_TIMESTAMP())'
        );
        $ins->execute([
            ':tag'    => substr($tag, 0, 50),
            ':name'   => substr($name, 0, 150),
            ':type'   => $type,
            ':uid'    => $userId,
            ':did'    => $deptId,
            ':serial' => $serial !== '' ? substr($serial, 0, 100) : null,
            ':status' => $status,
            ':notes'  => $notes !== '' ? $notes : null,
        ]);
        $assetId = (int)$pdo->lastInsertId();
        log_activity((int)$currentUser['id'], 'it_asset_created', 'it_asset', $assetId, 'Registered IT asset ' . $tag);
        set_flash('success', 'Asset ' . $tag . ' recorded in register.');
    } catch (Throwable $e) {
        set_flash('error', 'Could not save asset (ensure Asset Tag is unique).');
    }
    redirect($redirectTo);
}

set_flash('error', 'Unsupported IT support action.');
redirect($redirectTo);
