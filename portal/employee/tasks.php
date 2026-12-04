<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/bootstrap.php';

$currentUser = require_login();
$pdo = mwa_db();
sync_overdue_tasks($pdo);

$statusFilter = trim((string)($_GET['status'] ?? ''));
$selectedTaskId = (int)($_GET['task_id'] ?? 0);
$scopeAll = has_permission($currentUser, 'manage_all_tasks') || has_permission($currentUser, 'view_all_tasks');

$where = [];
$params = [];

if (!$scopeAll) {
    $where[] = '(t.department_id = :user_dept OR t.created_by = :uid1 OR EXISTS (SELECT 1 FROM task_assignments ta2 WHERE ta2.task_id = t.id AND ta2.user_id = :uid2))';
    $params[':user_dept'] = (int)$currentUser['department_id'];
    $params[':uid1']      = (int)$currentUser['id'];
    $params[':uid2']      = (int)$currentUser['id'];
}

if (in_array($statusFilter, ['Pending', 'In Progress', 'Under Review', 'Completed', 'Overdue'], true)) {
    $where[] = 't.status = :status_filter';
    $params[':status_filter'] = $statusFilter;
}

$sql = "SELECT t.*, d.name AS department_name, u.full_name AS creator_name,
               (SELECT GROUP_CONCAT(au.full_name ORDER BY au.full_name SEPARATOR ', ')
                FROM task_assignments ta
                INNER JOIN users au ON au.id = ta.user_id
                WHERE ta.task_id = t.id) AS assignee_names,
               (SELECT GROUP_CONCAT(ta.user_id)
                FROM task_assignments ta
                WHERE ta.task_id = t.id) AS assignee_id_csv
        FROM tasks t
        INNER JOIN departments d ON d.id = t.department_id
        INNER JOIN users u ON u.id = t.created_by";

if (!empty($where)) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}

$sql .= " ORDER BY FIELD(t.status, 'Overdue', 'In Progress', 'Pending', 'Under Review', 'Completed'), t.due_date IS NULL, t.due_date ASC, t.created_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$tasks = $stmt->fetchAll();

// Metrics
$counts = ['total' => count($tasks), 'open' => 0, 'completed' => 0, 'overdue' => 0];
foreach ($tasks as $t) {
    if ($t['status'] === 'Completed') {
        $counts['completed']++;
    } elseif ($t['status'] === 'Overdue') {
        $counts['overdue']++;
    } else {
        $counts['open']++;
    }
}

$selectedTask = null;
$taskNotes = [];
if ($selectedTaskId > 0) {
    foreach ($tasks as $t) {
        if ((int)$t['id'] === $selectedTaskId) {
            $selectedTask = $t;
            break;
        }
    }
    if ($selectedTask) {
        $nStmt = $pdo->prepare(
            'SELECT tn.*, u.full_name FROM task_notes tn INNER JOIN users u ON u.id = tn.user_id WHERE tn.task_id = :tid ORDER BY tn.created_at DESC'
        );
        $nStmt->execute([':tid' => $selectedTaskId]);
        $taskNotes = $nStmt->fetchAll();
    }
}

$departments = $pdo->query('SELECT id, name FROM departments WHERE is_active = 1 ORDER BY name ASC')->fetchAll();
$staffList   = $pdo->query("SELECT u.id, u.full_name, d.name AS dept_name FROM users u INNER JOIN departments d ON d.id = u.department_id WHERE u.status != 'inactive' ORDER BY u.full_name ASC")->fetchAll();

$pageTitle = 'Tasks & Assignments';
$activeNav = 'tasks';
$breadcrumbs = [['label' => 'Tasks & Assignments']];
require PORTAL_ROOT . '/includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Tasks &amp; Departmental Assignments</h1>
    <p class="page-subtitle">Track active deliverables, review workflows, due dates, and progress notes.</p>
  </div>
</div>

<div class="kpi-grid">
  <div class="kpi-card">
    <div class="kpi-label">Visible Tasks</div>
    <div class="kpi-value"><?php echo $counts['total']; ?></div>
    <div class="kpi-meta"><?php echo $scopeAll ? 'Firm-wide operational queue' : e($currentUser['department_name']) . ' & assigned work'; ?></div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Active / In Progress</div>
    <div class="kpi-value"><?php echo $counts['open']; ?></div>
    <div class="kpi-meta">Pending, In Progress &amp; Under Review</div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Completed</div>
    <div class="kpi-value" style="color:var(--success);"><?php echo $counts['completed']; ?></div>
    <div class="kpi-meta">Signed off and closed</div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Overdue</div>
    <div class="kpi-value" style="color:<?php echo $counts['overdue'] > 0 ? 'var(--danger)' : 'var(--text-primary)'; ?>;"><?php echo $counts['overdue']; ?></div>
    <div class="kpi-meta">Past target due date</div>
  </div>
</div>

<?php if ($selectedTask): ?>
  <?php $selAssignees = array_filter(explode(',', (string)($selectedTask['assignee_id_csv'] ?? ''))); ?>
  <section class="panel-card">
    <div class="panel-header">
      <h2>Task #<?php echo (int)$selectedTask['id']; ?>: <?php echo e($selectedTask['title']); ?></h2>
      <a class="btn btn-secondary btn-sm" href="<?php echo e(portal_url('employee/tasks.php')); ?>">Close Detail</a>
    </div>
    <div class="panel-body">
      <div class="grid-2" style="margin-bottom:0;">
        <div>
          <p style="margin-top:0;color:var(--text-secondary);"><?php echo nl2br(e($selectedTask['description'] ?: 'No detailed description provided.')); ?></p>
          <div style="font-size:12.5px;color:var(--text-muted);display:flex;gap:16px;flex-wrap:wrap;">
            <span>Department: <strong><?php echo e($selectedTask['department_name']); ?></strong></span>
            <span>Priority: <strong><?php echo e($selectedTask['priority']); ?></strong></span>
            <span>Due: <strong class="tabular"><?php echo e(format_date($selectedTask['due_date'])); ?></strong></span>
            <span>Assigned: <strong><?php echo e($selectedTask['assignee_names'] ?: 'Unassigned'); ?></strong></span>
          </div>

          <?php if (can_manage_task($currentUser, $selectedTask, $selAssignees)): ?>
            <form method="post" action="<?php echo e(portal_url('actions/task_action.php')); ?>" style="margin-top:16px;">
              <?php echo csrf_field(); ?>
              <input type="hidden" name="action" value="update_status">
              <input type="hidden" name="task_id" value="<?php echo (int)$selectedTask['id']; ?>">
              <input type="hidden" name="redirect_to" value="<?php echo e('employee/tasks.php?task_id=' . (int)$selectedTask['id']); ?>">
              <div class="form-grid">
                <div class="form-group">
                  <label for="st_sel">Update Status</label>
                  <select id="st_sel" name="status">
                    <?php foreach (['Pending', 'In Progress', 'Under Review', 'Completed', 'Overdue'] as $stOpt): ?>
                      <option value="<?php echo e($stOpt); ?>" <?php echo $selectedTask['status'] === $stOpt ? 'selected' : ''; ?>><?php echo e($stOpt); ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="form-group">
                  <label for="st_note">Status Note (optional)</label>
                  <input type="text" id="st_note" name="note" placeholder="Brief summary of progress">
                </div>
              </div>
              <div style="margin-top:12px;">
                <button type="submit" class="btn btn-primary btn-sm">Update Task Status</button>
              </div>
            </form>
          <?php endif; ?>
        </div>

        <div>
          <h3 style="margin-top:0;font-size:14px;">Progress Notes</h3>
          <?php if (can_manage_task($currentUser, $selectedTask, $selAssignees)): ?>
            <form method="post" action="<?php echo e(portal_url('actions/task_action.php')); ?>" style="margin-bottom:14px;">
              <?php echo csrf_field(); ?>
              <input type="hidden" name="action" value="add_note">
              <input type="hidden" name="task_id" value="<?php echo (int)$selectedTask['id']; ?>">
              <input type="hidden" name="redirect_to" value="<?php echo e('employee/tasks.php?task_id=' . (int)$selectedTask['id']); ?>">
              <div class="form-group">
                <textarea name="note" required placeholder="Add a working update or handoff note..." style="min-height:64px;"></textarea>
              </div>
              <button type="submit" class="btn btn-secondary btn-sm">Post Note</button>
            </form>
          <?php endif; ?>

          <?php if (empty($taskNotes)): ?>
            <div style="color:var(--text-muted);font-size:12.5px;">No progress notes recorded yet.</div>
          <?php else: ?>
            <div class="list-stack">
              <?php foreach ($taskNotes as $tn): ?>
                <div class="list-row">
                  <div class="list-row-head">
                    <span class="list-row-title" style="font-size:13px;"><?php echo e($tn['full_name']); ?></span>
                    <span class="list-row-meta tabular"><?php echo e(format_datetime($tn['created_at'])); ?></span>
                  </div>
                  <div class="list-row-body"><?php echo nl2br(e($tn['note'])); ?></div>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </section>
<?php endif; ?>

<div class="grid-sidebar-split">
  <section class="panel-card">
    <div class="panel-header">
      <h2>Task Queue</h2>
      <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
        <form method="get" action="" style="margin:0;">
          <select name="status" onchange="this.form.submit()" aria-label="Filter tasks by status" style="width:auto;">
            <option value="">All Statuses</option>
            <?php foreach (['Pending', 'In Progress', 'Under Review', 'Completed', 'Overdue'] as $stOpt): ?>
              <option value="<?php echo e($stOpt); ?>" <?php echo $statusFilter === $stOpt ? 'selected' : ''; ?>><?php echo e($stOpt); ?></option>
            <?php endforeach; ?>
          </select>
        </form>
        <input type="search" placeholder="Search tasks..." data-table-filter="tasksTable" style="width:190px;">
      </div>
    </div>
    <div class="panel-body">
      <div class="table-responsive">
        <table class="data-table" id="tasksTable">
          <thead>
            <tr>
              <th>Task</th>
              <th>Department</th>
              <th>Assigned To</th>
              <th>Priority</th>
              <th>Status</th>
              <th>Due Date</th>
              <th class="num">Action</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($tasks)): ?>
              <tr><td colspan="7"><div class="empty-state"><strong>No tasks found</strong>Create an assignment or adjust the status filter.</div></td></tr>
            <?php else: ?>
              <?php foreach ($tasks as $t): ?>
                <tr data-search="<?php echo e($t['title'] . ' ' . $t['department_name'] . ' ' . ($t['assignee_names'] ?? '') . ' ' . $t['category']); ?>">
                  <td>
                    <a href="<?php echo e(portal_url('employee/tasks.php?task_id=' . (int)$t['id'])); ?>" style="font-weight:600;"><?php echo e($t['title']); ?></a>
                    <div style="font-size:11.5px;color:var(--text-muted);"><?php echo e($t['category']); ?></div>
                  </td>
                  <td><?php echo e($t['department_name']); ?></td>
                  <td><?php echo e($t['assignee_names'] ?: 'Unassigned'); ?></td>
                  <td><span class="status-text <?php echo status_tone_class($t['priority']); ?>"><span class="status-marker"></span><?php echo e($t['priority']); ?></span></td>
                  <td><span class="status-text <?php echo status_tone_class($t['status']); ?>"><span class="status-marker"></span><?php echo e($t['status']); ?></span></td>
                  <td class="tabular"><?php echo e(format_date($t['due_date'])); ?></td>
                  <td class="num">
                    <a class="btn btn-secondary btn-sm" href="<?php echo e(portal_url('employee/tasks.php?task_id=' . (int)$t['id'])); ?>">Open</a>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </section>

  <?php if (has_permission($currentUser, 'create_tasks') || has_permission($currentUser, 'manage_all_tasks')): ?>
    <section class="panel-card">
      <div class="panel-header"><h2>Create &amp; Assign Task</h2></div>
      <div class="panel-body">
        <form method="post" action="<?php echo e(portal_url('actions/task_action.php')); ?>">
          <?php echo csrf_field(); ?>
          <input type="hidden" name="action" value="create_task">
          <input type="hidden" name="redirect_to" value="employee/tasks.php">
          <div class="form-group">
            <label for="tk_title">Task Title</label>
            <input type="text" id="tk_title" name="title" required placeholder="e.g. Monthly VAT reconciliation review">
          </div>
          <div class="form-grid">
            <div class="form-group">
              <label for="tk_dept">Department</label>
              <select id="tk_dept" name="department_id" <?php echo (!$scopeAll) ? 'disabled' : ''; ?>>
                <?php foreach ($departments as $d): ?>
                  <option value="<?php echo (int)$d['id']; ?>" <?php echo (int)$currentUser['department_id'] === (int)$d['id'] ? 'selected' : ''; ?>><?php echo e($d['name']); ?></option>
                <?php endforeach; ?>
              </select>
              <?php if (!$scopeAll): ?>
                <input type="hidden" name="department_id" value="<?php echo (int)$currentUser['department_id']; ?>">
              <?php endif; ?>
            </div>
            <div class="form-group">
              <label for="tk_prio">Priority</label>
              <select id="tk_prio" name="priority">
                <option value="Low">Low</option>
                <option value="Medium" selected>Medium</option>
                <option value="High">High</option>
                <option value="Urgent">Urgent</option>
              </select>
            </div>
            <div class="form-group">
              <label for="tk_cat">Category</label>
              <input type="text" id="tk_cat" name="category" value="General" placeholder="Audit / Tax / Operations">
            </div>
            <div class="form-group">
              <label for="tk_due">Due Date</label>
              <input type="date" id="tk_due" name="due_date">
            </div>
          </div>
          <div class="form-group" style="margin-top:12px;">
            <label for="tk_assignees">Assign Employee(s)</label>
            <select id="tk_assignees" name="assignee_ids[]" multiple size="5">
              <?php foreach ($staffList as $st): ?>
                <option value="<?php echo (int)$st['id']; ?>" <?php echo (int)$st['id'] === (int)$currentUser['id'] ? 'selected' : ''; ?>>
                  <?php echo e($st['full_name'] . ' — ' . $st['dept_name']); ?>
                </option>
              <?php endforeach; ?>
            </select>
            <span class="field-help">Hold Ctrl/Cmd to assign multiple employees.</span>
          </div>
          <div class="form-group">
            <label for="tk_desc">Instructions &amp; Scope</label>
            <textarea id="tk_desc" name="description" placeholder="Specify deliverables, review expectations, or references..."></textarea>
          </div>
          <button type="submit" class="btn btn-primary" style="width:100%;">Create &amp; Assign Task</button>
        </form>
      </div>
    </section>
  <?php endif; ?>
</div>

<?php require PORTAL_ROOT . '/includes/footer.php'; ?>
