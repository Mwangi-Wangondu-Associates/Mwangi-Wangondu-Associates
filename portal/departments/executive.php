<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/bootstrap.php';

$currentUser = require_permission('view_executive_overview');
$pdo = mwa_db();
sync_overdue_tasks($pdo);

$empCounts = $pdo->query("SELECT COUNT(*) AS total, SUM(status = 'active') AS active_cnt FROM users")->fetch();
$deptCount = (int)($pdo->query('SELECT COUNT(*) AS c FROM departments WHERE is_active = 1')->fetch()['c'] ?? 0);
$taskAgg   = $pdo->query(
    "SELECT COUNT(*) AS total,
            SUM(status IN ('Pending','In Progress','Under Review')) AS open_cnt,
            SUM(status = 'Completed') AS completed_cnt,
            SUM(status = 'Overdue') AS overdue_cnt
     FROM tasks"
)->fetch();
$docCount  = (int)($pdo->query('SELECT COUNT(*) AS c FROM documents')->fetch()['c'] ?? 0);

$deptSummary = $pdo->query(
    "SELECT d.id, d.slug, d.name,
            (SELECT COUNT(*) FROM users u WHERE u.department_id = d.id AND u.status != 'inactive') AS staff_count,
            (SELECT COUNT(*) FROM tasks t WHERE t.department_id = d.id AND t.status IN ('Pending','In Progress','Under Review')) AS open_tasks,
            (SELECT COUNT(*) FROM tasks t WHERE t.department_id = d.id AND t.status = 'Overdue') AS overdue_tasks,
            (SELECT COUNT(*) FROM tasks t WHERE t.department_id = d.id AND t.status = 'Completed') AS completed_tasks
     FROM departments d
     WHERE d.is_active = 1
     ORDER BY d.name ASC"
)->fetchAll();

$priorityTasks = $pdo->query(
    "SELECT t.*, d.name AS department_name
     FROM tasks t
     INNER JOIN departments d ON d.id = t.department_id
     WHERE t.status != 'Completed'
     ORDER BY FIELD(t.status, 'Overdue', 'Under Review', 'In Progress', 'Pending'), t.due_date IS NULL, t.due_date ASC
     LIMIT 10"
)->fetchAll();

$announcements = $pdo->query(
    'SELECT a.*, u.full_name AS author_name, d.name AS department_name
     FROM announcements a
     INNER JOIN users u ON u.id = a.created_by
     LEFT JOIN departments d ON d.id = a.department_id
     WHERE (a.expires_at IS NULL OR a.expires_at >= CURDATE())
     ORDER BY a.is_pinned DESC, a.published_at DESC
     LIMIT 5'
)->fetchAll();

$recentDocs = $pdo->query(
    'SELECT doc.*, d.name AS department_name
     FROM documents doc
     LEFT JOIN departments d ON d.id = doc.department_id
     ORDER BY doc.created_at DESC
     LIMIT 6'
)->fetchAll();

$pageTitle = 'Executive Overview';
$activeNav = $currentUser['role_slug'] === 'ceo' ? 'dashboard' : 'executive';
$breadcrumbs = [['label' => 'Executive Overview']];
require PORTAL_ROOT . '/includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Chief Executive Overview</h1>
    <p class="page-subtitle">Firm-wide operational summary, departmental progress, announcements, and key deliverables across MWA.</p>
  </div>
  <div class="page-actions">
    <a class="btn btn-secondary" href="<?php echo e(portal_url('employee/directory.php')); ?>">Employee Directory</a>
    <a class="btn btn-primary" href="<?php echo e(portal_url('employee/tasks.php')); ?>">Assign Deliverable</a>
  </div>
</div>

<div class="kpi-grid">
  <div class="kpi-card">
    <div class="kpi-label">Active Staff / Total</div>
    <div class="kpi-value"><?php echo (int)($empCounts['active_cnt'] ?? 0); ?> <span style="font-size:15px;color:var(--text-muted);font-weight:500;">/ <?php echo (int)($empCounts['total'] ?? 0); ?></span></div>
    <div class="kpi-meta"><?php echo $deptCount; ?> operational departments</div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Active Deliverables</div>
    <div class="kpi-value"><?php echo (int)($taskAgg['open_cnt'] ?? 0); ?></div>
    <div class="kpi-meta"><?php echo (int)($taskAgg['completed_cnt'] ?? 0); ?> completed overall</div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Overdue Items</div>
    <div class="kpi-value" style="color:<?php echo ((int)($taskAgg['overdue_cnt'] ?? 0) > 0) ? 'var(--danger)' : 'var(--text-primary)'; ?>;">
      <?php echo (int)($taskAgg['overdue_cnt'] ?? 0); ?>
    </div>
    <div class="kpi-meta">Across all firm departments</div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Protected Documents</div>
    <div class="kpi-value"><?php echo $docCount; ?></div>
    <div class="kpi-meta">Company &amp; departmental records</div>
  </div>
</div>

<section class="panel-card">
  <div class="panel-header">
    <h2>Department Performance Matrix</h2>
    <a class="btn btn-secondary btn-sm" href="<?php echo e(portal_url('employee/announcements.php')); ?>">Publish Executive Notice</a>
  </div>
  <div class="panel-body">
    <div class="table-responsive">
      <table class="data-table">
        <thead>
          <tr>
            <th>Department</th>
            <th class="num">Staff</th>
            <th class="num">Active Tasks</th>
            <th class="num">Overdue</th>
            <th class="num">Completed</th>
            <th class="num">Workspace</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($deptSummary as $ds): ?>
            <?php
              $deptPage = match ($ds['slug']) {
                  'audit'     => 'departments/audit.php',
                  'tax'       => 'departments/tax.php',
                  'it'        => 'departments/it.php',
                  'marketing' => 'departments/marketing.php',
                  default     => 'employee/tasks.php',
              };
            ?>
            <tr>
              <td><strong><?php echo e($ds['name']); ?></strong></td>
              <td class="num tabular"><?php echo (int)$ds['staff_count']; ?></td>
              <td class="num tabular"><?php echo (int)$ds['open_tasks']; ?></td>
              <td class="num tabular" style="color:<?php echo (int)$ds['overdue_tasks'] > 0 ? 'var(--danger)' : 'inherit'; ?>;font-weight:<?php echo (int)$ds['overdue_tasks'] > 0 ? '700' : '400'; ?>;">
                <?php echo (int)$ds['overdue_tasks']; ?>
              </td>
              <td class="num tabular" style="color:var(--success);"><?php echo (int)$ds['completed_tasks']; ?></td>
              <td class="num"><a class="btn btn-secondary btn-sm" href="<?php echo e(portal_url($deptPage)); ?>">Inspect</a></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</section>

<div class="grid-2">
  <section class="panel-card">
    <div class="panel-header">
      <h2>Priority Firm Deliverables</h2>
      <a href="<?php echo e(portal_url('employee/tasks.php')); ?>" style="font-size:12.5px;">View all</a>
    </div>
    <div class="panel-body">
      <?php if (empty($priorityTasks)): ?>
        <div class="empty-state"><strong>No active tasks</strong>Open firm deliverables will appear here.</div>
      <?php else: ?>
        <div class="table-responsive">
          <table class="data-table">
            <thead><tr><th>Deliverable</th><th>Dept</th><th>Status</th><th>Due</th></tr></thead>
            <tbody>
              <?php foreach ($priorityTasks as $pt): ?>
                <tr>
                  <td><a href="<?php echo e(portal_url('employee/tasks.php?task_id=' . (int)$pt['id'])); ?>"><?php echo e($pt['title']); ?></a></td>
                  <td><?php echo e($pt['department_name']); ?></td>
                  <td><span class="status-text <?php echo status_tone_class($pt['status']); ?>"><span class="status-marker"></span><?php echo e($pt['status']); ?></span></td>
                  <td class="tabular"><?php echo e(format_date($pt['due_date'])); ?></td>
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
      <h2>Recent Announcements &amp; Briefs</h2>
      <a href="<?php echo e(portal_url('employee/announcements.php')); ?>" style="font-size:12.5px;">Manage</a>
    </div>
    <div class="panel-body">
      <?php if (empty($announcements)): ?>
        <div class="empty-state"><strong>No announcements published</strong>Publish an executive or company-wide notice anytime.</div>
      <?php else: ?>
        <div class="list-stack">
          <?php foreach ($announcements as $ann): ?>
            <div class="list-row">
              <div class="list-row-head">
                <span class="list-row-title"><?php echo e($ann['title']); ?></span>
                <span class="list-row-meta tabular"><?php echo e(format_date($ann['published_at'])); ?></span>
              </div>
              <div class="list-row-meta"><?php echo e($ann['category']); ?> &middot; <?php echo e($ann['department_name'] ?: 'Company-Wide'); ?></div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </section>
</div>

<section class="panel-card">
  <div class="panel-header">
    <h2>Recent Protected Documents</h2>
    <a href="<?php echo e(portal_url('employee/documents.php')); ?>" style="font-size:12.5px;">Open Library</a>
  </div>
  <div class="panel-body">
    <?php if (empty($recentDocs)): ?>
      <div class="empty-state"><strong>No documents uploaded yet</strong></div>
    <?php else: ?>
      <div class="table-responsive">
        <table class="data-table">
          <thead><tr><th>Title</th><th>Category</th><th>Scope</th><th>Uploaded</th><th class="num">Download</th></tr></thead>
          <tbody>
            <?php foreach ($recentDocs as $rd): ?>
              <tr>
                <td><strong><?php echo e($rd['title']); ?></strong></td>
                <td><?php echo e($rd['category']); ?></td>
                <td><?php echo e($rd['department_name'] ?: 'Company-Wide'); ?></td>
                <td class="tabular"><?php echo e(format_datetime($rd['created_at'])); ?></td>
                <td class="num"><a class="btn btn-secondary btn-sm" href="<?php echo e(portal_url('download.php?id=' . (int)$rd['id'])); ?>">Download</a></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</section>

<?php require PORTAL_ROOT . '/includes/footer.php'; ?>
