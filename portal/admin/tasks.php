<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/bootstrap.php';

$currentUser = require_permission('manage_all_tasks');
$pdo = mwa_db();
sync_overdue_tasks($pdo);

$deptFilter   = (int)($_GET['department_id'] ?? 0);
$statusFilter = trim((string)($_GET['status'] ?? ''));

$where = [];
$params = [];
if ($deptFilter > 0) {
    $where[] = 't.department_id = :did';
    $params[':did'] = $deptFilter;
}
if (in_array($statusFilter, ['Pending', 'In Progress', 'Under Review', 'Completed', 'Overdue'], true)) {
    $where[] = 't.status = :st';
    $params[':st'] = $statusFilter;
}

$sql = "SELECT t.*, d.name AS dept_name,
               (SELECT GROUP_CONCAT(au.full_name ORDER BY au.full_name SEPARATOR ', ')
                FROM task_assignments ta
                INNER JOIN users au ON au.id = ta.user_id
                WHERE ta.task_id = t.id) AS assignees
        FROM tasks t
        INNER JOIN departments d ON d.id = t.department_id";
if (!empty($where)) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= " ORDER BY FIELD(t.status,'Overdue','In Progress','Pending','Under Review','Completed'), t.due_date IS NULL, t.due_date ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$tasks = $stmt->fetchAll();

$departments = $pdo->query('SELECT id, name FROM departments WHERE is_active = 1 ORDER BY name ASC')->fetchAll();
$staff       = $pdo->query("SELECT u.id, u.full_name, d.name AS dept_name FROM users u INNER JOIN departments d ON d.id = u.department_id WHERE u.status != 'inactive' ORDER BY u.full_name ASC")->fetchAll();

$pageTitle = 'All Tasks & Assignments';
$activeNav = 'admin_tasks';
$breadcrumbs = [['label' => 'System Admin', 'url' => 'admin/dashboard.php'], ['label' => 'All Tasks']];
require PORTAL_ROOT . '/includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Firm-Wide Task Administration</h1>
    <p class="page-subtitle">Oversee assignments across all departments, update priorities, and review completion.</p>
  </div>
</div>

<div class="grid-sidebar-split">
  <section class="panel-card">
    <div class="panel-header">
      <h2>All Tasks (<span class="tabular"><?php echo count($tasks); ?></span>)</h2>
      <form method="get" action="" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
        <select name="department_id" onchange="this.form.submit()" style="width:auto;">
          <option value="0">All Departments</option>
          <?php foreach ($departments as $d): ?>
            <option value="<?php echo (int)$d['id']; ?>" <?php echo $deptFilter === (int)$d['id'] ? 'selected' : ''; ?>><?php echo e($d['name']); ?></option>
          <?php endforeach; ?>
        </select>
        <select name="status" onchange="this.form.submit()" style="width:auto;">
          <option value="">All Statuses</option>
          <?php foreach (['Pending', 'In Progress', 'Under Review', 'Completed', 'Overdue'] as $st): ?>
            <option value="<?php echo e($st); ?>" <?php echo $statusFilter === $st ? 'selected' : ''; ?>><?php echo e($st); ?></option>
          <?php endforeach; ?>
        </select>
      </form>
    </div>
    <div class="panel-body">
      <div class="table-responsive">
        <table class="data-table">
          <thead><tr><th>Task</th><th>Dept</th><th>Assignees</th><th>Status</th><th>Due</th><th class="num">Actions</th></tr></thead>
          <tbody>
            <?php if (empty($tasks)): ?>
              <tr><td colspan="6"><div class="empty-state"><strong>No tasks match this view</strong></div></td></tr>
            <?php else: ?>
              <?php foreach ($tasks as $t): ?>
                <tr>
                  <td><a href="<?php echo e(portal_url('employee/tasks.php?task_id=' . (int)$t['id'])); ?>"><strong><?php echo e($t['title']); ?></strong></a></td>
                  <td><?php echo e($t['dept_name']); ?></td>
                  <td><?php echo e($t['assignees'] ?: 'Unassigned'); ?></td>
                  <td><span class="status-text <?php echo status_tone_class($t['status']); ?>"><span class="status-marker"></span><?php echo e($t['status']); ?></span></td>
                  <td class="tabular"><?php echo e(format_date($t['due_date'])); ?></td>
                  <td class="num">
                    <div style="display:inline-flex;gap:6px;">
                      <a class="btn btn-secondary btn-sm" href="<?php echo e(portal_url('employee/tasks.php?task_id=' . (int)$t['id'])); ?>">Manage</a>
                      <form method="post" action="<?php echo e(portal_url('actions/task_action.php')); ?>" data-confirm="Delete this task permanently?" style="margin:0;">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="delete_task">
                        <input type="hidden" name="task_id" value="<?php echo (int)$t['id']; ?>">
                        <input type="hidden" name="redirect_to" value="admin/tasks.php">
                        <button type="submit" class="btn btn-secondary btn-sm">Delete</button>
                      </form>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </section>

  <section class="panel-card">
    <div class="panel-header"><h2>Assign Firm Deliverable</h2></div>
    <div class="panel-body">
      <form method="post" action="<?php echo e(portal_url('actions/task_action.php')); ?>">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="create_task">
        <input type="hidden" name="redirect_to" value="admin/tasks.php">
        <div class="form-group">
          <label for="at_title">Title</label>
          <input type="text" id="at_title" name="title" required>
        </div>
        <div class="form-grid">
          <div class="form-group">
            <label for="at_dept">Department</label>
            <select id="at_dept" name="department_id">
              <?php foreach ($departments as $d): ?>
                <option value="<?php echo (int)$d['id']; ?>"><?php echo e($d['name']); ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label for="at_prio">Priority</label>
            <select id="at_prio" name="priority">
              <option value="Low">Low</option>
              <option value="Medium" selected>Medium</option>
              <option value="High">High</option>
              <option value="Urgent">Urgent</option>
            </select>
          </div>
          <div class="form-group">
            <label for="at_cat">Category</label>
            <input type="text" id="at_cat" name="category" value="Operations">
          </div>
          <div class="form-group">
            <label for="at_due">Due Date</label>
            <input type="date" id="at_due" name="due_date">
          </div>
        </div>
        <div class="form-group" style="margin-top:12px;">
          <label for="at_ass">Assign Employees</label>
          <select id="at_ass" name="assignee_ids[]" multiple size="5">
            <?php foreach ($staff as $st): ?>
              <option value="<?php echo (int)$st['id']; ?>"><?php echo e($st['full_name'] . ' — ' . $st['dept_name']); ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label for="at_desc">Instructions</label>
          <textarea id="at_desc" name="description"></textarea>
        </div>
        <button type="submit" class="btn btn-primary" style="width:100%;">Create &amp; Assign</button>
      </form>
    </div>
  </section>
</div>

<?php require PORTAL_ROOT . '/includes/footer.php'; ?>
