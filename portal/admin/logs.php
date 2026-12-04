<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/bootstrap.php';

$currentUser = require_permission('view_audit_logs');
$pdo = mwa_db();

$actionFilter = trim((string)($_GET['action_type'] ?? ''));
$sql = 'SELECT al.*, u.full_name, u.email
        FROM activity_logs al
        LEFT JOIN users u ON u.id = al.user_id';
$params = [];
if ($actionFilter !== '') {
    $sql .= ' WHERE al.action = :act';
    $params[':act'] = $actionFilter;
}
$sql .= ' ORDER BY al.created_at DESC LIMIT 200';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$logs = $stmt->fetchAll();

$actionTypes = $pdo->query('SELECT DISTINCT action FROM activity_logs ORDER BY action ASC')->fetchAll(PDO::FETCH_COLUMN);

$pageTitle = 'Audit & Activity Logs';
$activeNav = 'admin_logs';
$breadcrumbs = [['label' => 'System Admin', 'url' => 'admin/dashboard.php'], ['label' => 'Activity Logs']];
require PORTAL_ROOT . '/includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Security &amp; Activity Audit Trail</h1>
    <p class="page-subtitle">Immutable operational log recording sign-ins, failed attempts, document downloads, account changes, and administrative actions.</p>
  </div>
</div>

<section class="panel-card">
  <div class="panel-header">
    <h2>Recent Audit Events (<span class="tabular"><?php echo count($logs); ?></span>)</h2>
    <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
      <form method="get" action="" style="margin:0;">
        <select name="action_type" onchange="this.form.submit()" style="width:auto;">
          <option value="">All Event Types</option>
          <?php foreach ($actionTypes as $at): ?>
            <option value="<?php echo e($at); ?>" <?php echo $actionFilter === $at ? 'selected' : ''; ?>><?php echo e($at); ?></option>
          <?php endforeach; ?>
        </select>
      </form>
      <input type="search" placeholder="Filter logs..." data-table-filter="logsTable" style="width:210px;">
    </div>
  </div>
  <div class="panel-body">
    <div class="table-responsive">
      <table class="data-table" id="logsTable">
        <thead>
          <tr><th>Timestamp</th><th>Action</th><th>Actor</th><th>Target</th><th>Details</th><th>Client IP</th></tr>
        </thead>
        <tbody>
          <?php if (empty($logs)): ?>
            <tr><td colspan="6"><div class="empty-state"><strong>No audit entries recorded</strong></div></td></tr>
          <?php else: ?>
            <?php foreach ($logs as $lg): ?>
              <tr data-search="<?php echo e($lg['action'] . ' ' . ($lg['full_name'] ?? '') . ' ' . ($lg['email'] ?? '') . ' ' . ($lg['details'] ?? '') . ' ' . ($lg['ip_address'] ?? '')); ?>">
                <td class="tabular"><?php echo e(format_datetime($lg['created_at'])); ?></td>
                <td class="mono"><?php echo e($lg['action']); ?></td>
                <td>
                  <div><?php echo e($lg['full_name'] ?: 'Unauthenticated / System'); ?></div>
                  <?php if (!empty($lg['email'])): ?>
                    <div class="mono" style="color:var(--text-muted);"><?php echo e($lg['email']); ?></div>
                  <?php endif; ?>
                </td>
                <td class="mono"><?php echo e(($lg['entity_type'] ?: '—') . (!empty($lg['entity_id']) ? ' #' . $lg['entity_id'] : '')); ?></td>
                <td><?php echo e($lg['details'] ?: '—'); ?></td>
                <td class="mono"><?php echo e($lg['ip_address'] ?: '—'); ?></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</section>

<?php require PORTAL_ROOT . '/includes/footer.php'; ?>
