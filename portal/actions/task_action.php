<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/bootstrap.php';

$currentUser = require_login();
$redirectTo = mwa_safe_redirect_path($_POST['redirect_to'] ?? null, 'employee/tasks.php');

require_valid_csrf($redirectTo);
$pdo = mwa_db();
$action = (string)($_POST['action'] ?? '');

if ($action === 'create_task') {
    if (!has_permission($currentUser, 'create_tasks') && !has_permission($currentUser, 'manage_all_tasks')) {
        set_flash('error', 'You do not have permission to create tasks.');
        redirect($redirectTo);
    }

    $title       = trim((string)($_POST['title'] ?? ''));
    $description = trim((string)($_POST['description'] ?? ''));
    $deptId      = (int)($_POST['department_id'] ?? $currentUser['department_id']);
    $priority    = (string)($_POST['priority'] ?? 'Medium');
    $category    = trim((string)($_POST['category'] ?? 'General'));
    $dueDate     = trim((string)($_POST['due_date'] ?? ''));
    $assignees   = $_POST['assignee_ids'] ?? [];

    if (!has_permission($currentUser, 'manage_all_tasks') && !is_executive($currentUser)) {
        $deptId = (int)$currentUser['department_id'];
    } else {
        $dChk = $pdo->prepare('SELECT id FROM departments WHERE id = :did AND is_active = 1 LIMIT 1');
        $dChk->execute([':did' => $deptId]);
        if (!$dChk->fetch()) {
            $deptId = (int)$currentUser['department_id'];
        }
    }

    if ($title === '' || strlen($title) > 200) {
        set_flash('error', 'Provide a valid task title (1 to 200 characters).');
        redirect($redirectTo);
    }

    if (!in_array($priority, ['Low', 'Medium', 'High', 'Urgent'], true)) {
        $priority = 'Medium';
    }

    $validDueDate = null;
    if ($dueDate !== '') {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dueDate)) {
            set_flash('error', 'Invalid due date format.');
            redirect($redirectTo);
        }
        $validDueDate = $dueDate;
    }

    if (!is_array($assignees)) {
        $assignees = [];
    }
    $cleanAssignees = array_values(array_unique(array_filter(array_map('intval', $assignees), static fn($id) => $id > 0)));
    if (!empty($cleanAssignees)) {
        $placeholders = implode(',', array_fill(0, count($cleanAssignees), '?'));
        $vStmt = $pdo->prepare("SELECT id FROM users WHERE id IN ($placeholders) AND status != 'inactive'");
        $vStmt->execute($cleanAssignees);
        $cleanAssignees = array_map('intval', array_column($vStmt->fetchAll(), 'id'));
    }
    if (empty($cleanAssignees)) {
        $cleanAssignees = [(int)$currentUser['id']];
    }

    $pdo->beginTransaction();
    try {
        $ins = $pdo->prepare(
            "INSERT INTO tasks (title, description, department_id, created_by, priority, status, category, due_date, created_at)
             VALUES (:title, :desc, :dept, :creator, :prio, 'Pending', :cat, :due, UTC_TIMESTAMP())"
        );
        $ins->execute([
            ':title'   => $title,
            ':desc'    => $description !== '' ? $description : null,
            ':dept'    => $deptId,
            ':creator' => (int)$currentUser['id'],
            ':prio'    => $priority,
            ':cat'     => $category !== '' ? substr($category, 0, 100) : 'General',
            ':due'     => $validDueDate,
        ]);
        $taskId = (int)$pdo->lastInsertId();

        $insAssign = $pdo->prepare(
            'INSERT IGNORE INTO task_assignments (task_id, user_id, assigned_by, assigned_at) VALUES (:tid, :uid, :by, UTC_TIMESTAMP())'
        );
        foreach ($cleanAssignees as $uid) {
            $insAssign->execute([
                ':tid' => $taskId,
                ':uid' => $uid,
                ':by'  => (int)$currentUser['id'],
            ]);
            if ($uid !== (int)$currentUser['id']) {
                create_notification(
                    $uid,
                    'task_assigned',
                    'New Task Assigned: ' . $title,
                    'Assigned by ' . $currentUser['full_name'] . ($validDueDate ? ' (Due ' . $validDueDate . ')' : ''),
                    'employee/tasks.php?task_id=' . $taskId
                );
            }
        }

        $pdo->commit();
        log_activity((int)$currentUser['id'], 'task_created', 'task', $taskId, 'Created task: ' . $title);
        set_flash('success', 'Task created and assigned successfully.');
    } catch (Throwable $e) {
        $pdo->rollBack();
        error_log('Task creation error: ' . $e->getMessage());
        set_flash('error', 'Failed to create task.');
    }
    redirect($redirectTo);
}

if ($action === 'update_status') {
    $taskId    = (int)($_POST['task_id'] ?? 0);
    $newStatus = (string)($_POST['status'] ?? '');
    $noteText  = trim((string)($_POST['note'] ?? ''));

    $allowedStatuses = ['Pending', 'In Progress', 'Under Review', 'Completed', 'Overdue'];
    if ($taskId <= 0 || !in_array($newStatus, $allowedStatuses, true)) {
        set_flash('error', 'Invalid task update request.');
        redirect($redirectTo);
    }

    $tStmt = $pdo->prepare('SELECT * FROM tasks WHERE id = :id LIMIT 1');
    $tStmt->execute([':id' => $taskId]);
    $task = $tStmt->fetch();

    if (!$task) {
        set_flash('error', 'Task not found.');
        redirect($redirectTo);
    }

    $aStmt = $pdo->prepare('SELECT user_id FROM task_assignments WHERE task_id = :tid');
    $aStmt->execute([':tid' => $taskId]);
    $assigneeIds = array_column($aStmt->fetchAll(), 'user_id');

    if (!can_manage_task($currentUser, $task, $assigneeIds)) {
        set_flash('error', 'You are not authorized to update this task.');
        redirect($redirectTo);
    }

    $completedAtSql = $newStatus === 'Completed' ? 'UTC_TIMESTAMP()' : 'NULL';
    $upd = $pdo->prepare("UPDATE tasks SET status = :status, completed_at = $completedAtSql, updated_at = UTC_TIMESTAMP() WHERE id = :id");
    $upd->execute([':status' => $newStatus, ':id' => $taskId]);

    if ($noteText !== '') {
        $insNote = $pdo->prepare('INSERT INTO task_notes (task_id, user_id, note, created_at) VALUES (:tid, :uid, :note, UTC_TIMESTAMP())');
        $insNote->execute([
            ':tid'  => $taskId,
            ':uid'  => (int)$currentUser['id'],
            ':note' => $noteText,
        ]);
    }

    if ((int)$task['created_by'] !== (int)$currentUser['id']) {
        create_notification(
            (int)$task['created_by'],
            'task_updated',
            'Task Status Updated: ' . $task['title'],
            $currentUser['full_name'] . ' changed status to ' . $newStatus,
            'employee/tasks.php?task_id=' . $taskId
        );
    }

    log_activity((int)$currentUser['id'], 'task_updated', 'task', $taskId, 'Updated status to ' . $newStatus);
    set_flash('success', 'Task status updated to ' . $newStatus . '.');
    redirect($redirectTo);
}

if ($action === 'add_note') {
    $taskId   = (int)($_POST['task_id'] ?? 0);
    $noteText = trim((string)($_POST['note'] ?? ''));

    if ($taskId <= 0 || $noteText === '') {
        set_flash('error', 'Progress note cannot be empty.');
        redirect($redirectTo);
    }

    $tStmt = $pdo->prepare('SELECT * FROM tasks WHERE id = :id LIMIT 1');
    $tStmt->execute([':id' => $taskId]);
    $task = $tStmt->fetch();
    if (!$task) {
        set_flash('error', 'Task not found.');
        redirect($redirectTo);
    }

    $aStmt = $pdo->prepare('SELECT user_id FROM task_assignments WHERE task_id = :tid');
    $aStmt->execute([':tid' => $taskId]);
    $assigneeIds = array_column($aStmt->fetchAll(), 'user_id');

    if (!can_manage_task($currentUser, $task, $assigneeIds)) {
        set_flash('error', 'You are not authorized to comment on this task.');
        redirect($redirectTo);
    }

    $pdo->prepare('INSERT INTO task_notes (task_id, user_id, note, created_at) VALUES (:tid, :uid, :note, UTC_TIMESTAMP())')
        ->execute([':tid' => $taskId, ':uid' => (int)$currentUser['id'], ':note' => $noteText]);

    log_activity((int)$currentUser['id'], 'task_note_added', 'task', $taskId, 'Added progress note on task #' . $taskId);
    set_flash('success', 'Progress note added.');
    redirect($redirectTo);
}

if ($action === 'delete_task') {
    $taskId = (int)($_POST['task_id'] ?? 0);
    $tStmt = $pdo->prepare('SELECT * FROM tasks WHERE id = :id LIMIT 1');
    $tStmt->execute([':id' => $taskId]);
    $task = $tStmt->fetch();

    if (!$task || (!has_permission($currentUser, 'manage_all_tasks') && (int)$task['created_by'] !== (int)$currentUser['id'])) {
        set_flash('error', 'You do not have permission to delete this task.');
        redirect($redirectTo);
    }

    $pdo->prepare('DELETE FROM tasks WHERE id = :id')->execute([':id' => $taskId]);
    log_activity((int)$currentUser['id'], 'task_deleted', 'task', $taskId, 'Deleted task: ' . $task['title']);
    set_flash('success', 'Task removed.');
    redirect($redirectTo);
}

set_flash('error', 'Unsupported task operation.');
redirect($redirectTo);
