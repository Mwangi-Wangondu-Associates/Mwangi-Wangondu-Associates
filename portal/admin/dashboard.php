<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/bootstrap.php';

$currentUser = require_roles(['system_admin']);
$pdo = mwa_db();
sync_overdue_tasks($pdo);

$userStats = $pdo->query(
    "SELECT COUNT(*) AS total,
            SUM(status = 'active') AS active_cnt,
            SUM(status = 'pending_activation') AS pending_cnt
     FROM users"
)->fetch();

$taskStats = $pdo->query(
    "SELECT COUNT(*) AS total,
            SUM(status IN ('Pending','In Progress','Under Review')) AS open_cnt,
            SUM(status = 'Overdue') AS overdue_cnt,
            SUM(status = 'Completed') AS completed_cnt
     FROM tasks"
)->fetch();

$docCount     = (int)($pdo->query('SELECT COUNT(*) AS c FROM documents')->fetch()['c'] ?? 0);
$openTickets  = (int)($pdo->query("SELECT COUNT(*) AS c FROM support_tickets WHERE status IN ('Open','In Progress')")->fetch()['c'] ?? 0);

$recentLogs = $pdo->query(
    'SELECT al.*, u.full_name, u.email
     FROM activity_logs al
     LEFT JOIN users u ON u.id = al.user_id
     ORDER BY al.created_at DESC
     LIMIT 10'
)->fetchAll();

$pendingStaff = $pdo->query(
    "SELECT u.id, u.full_name, u.email, r.name AS role_name, d.name AS dept_name
     FROM users u
     INNER JOIN roles r ON r.id = u.role_id
     INNER JOIN departments d ON d.id = u.department_id
     WHERE u.status = 'pending_activation'
     ORDER BY u.id ASC"
)->fetchAll();

$recentTasks = $pdo->query(
    'SELECT t.*, d.name AS dept_name
     FROM tasks t
     INNER JOIN departments d ON d.id = t.department_id
     ORDER BY t.updated_at DESC
     LIMIT 8'
)->fetchAll();

$pageTitle = 'System Admin Dashboard';
$activeNav = 'dashboard';
$breadcrumbs = [['label' => 'System Administration'], ['label' => 'Dashboard']];
require PORTAL_ROOT . '/includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">System Administration Console</h1>
    <p class="page-subtitle">Firm-wide user governance, security logs, departmental operations, and hosting mail configuration.</p>
  </div>
  <div class="page-actions">
    <a class="btn btn-secondary" href="<?php echo e(portal_url('admin/settings.php')); ?>">SMTP &amp; Settings</a>
    <a class="btn btn-primary" href="<?php echo e(portal_url('admin/employees.php')); ?>">Manage Employees</a>
  </div>
</div>

<?php if (!empty($pendingStaff)): ?>
  <div class="alert alert-warning">
    <span><strong><?php echo count($pendingStaff); ?> employee account(s)</strong> are awaiting activation. Generate one-time onboarding links in <a href="<?php echo e(portal_url('admin/employees.php')); ?>"><strong>Manage Employees</strong></a>.</span>
  </div>
<?php endif; ?>

<div class="kpi-grid">
  <div class="kpi-card">
    <div class="kpi-label">Active Employees</div>
    <div class="kpi-value"><?php echo (int)($userStats['active_cnt'] ?? 0); ?> <span style="font-size:14px;color:var(--text-muted);font-weight:500;">/ <?php echo (int)($userStats['total'] ?? 0); ?></span></div>
    <div class="kpi-meta"><?php echo (int)($userStats['pending_cnt'] ?? 0); ?> pending activation</div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Open Tasks</div>
    <div class="kpi-value"><?php echo (int)($taskStats['open_cnt'] ?? 0); ?></div>
    <div class="kpi-meta"><?php echo (int)($taskStats['overdue_cnt'] ?? 0); ?> overdue &middot; <?php echo (int)($taskStats['completed_cnt'] ?? 0); ?> completed</div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Protected Documents</div>
    <div class="kpi-value"><?php echo $docCount; ?></div>
    <div class="kpi-meta">Private authenticated storage</div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">IT Support Queue</div>
    <div class="kpi-value"><?php echo $openTickets; ?></div>
    <div class="kpi-meta">Open staff support requests</div>
  </div>
</div>

<div class="grid-2">
  <section class="panel-card">
    <div class="panel-header">
      <h2>Recent System Activity</h2>
      <a href="<?php echo e(portal_url('admin/logs.php')); ?>" style="font-size:12.5px;">Full Audit Log</a>
    </div>
    <div class="panel-body">
      <?php if (empty($recentLogs)): ?>
        <div class="empty-state"><strong>No events logged yet</strong></div>
      <?php else: ?>
        <div class="table-responsive">
          <table class="data-table">
            <thead><tr><th>Event</th><th>User</th><th>IP</th><th>Timestamp</th></tr></thead>
            <tbody>
              <?php foreach ($recentLogs as $lg): ?>
                <tr>
                  <td>
                    <div class="mono" style="font-weight:600;"><?php echo e($lg['action']); ?></div>
                    <?php if (!empty($lg['details'])): ?>
                      <div style="font-size:11.5px;color:var(--text-secondary);"><?php echo e($lg['details']); ?></div>
                    <?php endif; ?>
                  </td>
                  <td><?php echo e($lg['full_name'] ?: 'System / Guest'); ?></td>
                  <td class="mono"><?php echo e($lg['ip_address'] ?: '—'); ?></td>
                  <td class="tabular"><?php echo e(format_datetime($lg['created_at'])); ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </section>

  <section class="panel-card">
    <div class="panel-header">
      <h2>Recent Task Updates</h2>
      <a href="<?php echo e(portal_url('admin/tasks.php')); ?>" style="font-size:12.5px;">All Tasks</a>
    </div>
    <div class="panel-body">
      <?php if (empty($recentTasks)): ?>
        <div class="empty-state"><strong>No tasks created yet</strong>Create departmental deliverables in All Tasks.</div>
      <?php else: ?>
        <div class="table-responsive">
          <table class="data-table">
            <thead><tr><th>Task</th><th>Department</th><th>Status</th><th>Due</th></tr></thead>
            <tbody>
              <?php foreach ($recentTasks as $rt): ?>
                <tr>
                  <td><a href="<?php echo e(portal_url('employee/tasks.php?task_id=' . (int)$rt['id'])); ?>"><?php echo e($rt['title']); ?></a></td>
                  <td><?php echo e($rt['dept_name']); ?></td>
                  <td><span class="status-text <?php echo status_tone_class($rt['status']); ?>"><span class="status-marker"></span><?php echo e($rt['status']); ?></span></td>
                  <td class="tabular"><?php echo e(format_date($rt['due_date'])); ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </section>
</div>

<?php require PORTAL_ROOT . '/includes/footer.php'; ?>
