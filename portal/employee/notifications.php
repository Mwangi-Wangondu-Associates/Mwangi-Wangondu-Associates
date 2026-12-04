<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/bootstrap.php';

$currentUser = require_login();
$pdo = mwa_db();

$stmt = $pdo->prepare('SELECT * FROM notifications WHERE user_id = :uid ORDER BY is_read ASC, created_at DESC LIMIT 60');
$stmt->execute([':uid' => (int)$currentUser['id']]);
$notifications = $stmt->fetchAll();

$unreadTotal = 0;
foreach ($notifications as $n) {
    if ((int)$n['is_read'] === 0) {
        $unreadTotal++;
    }
}

$pageTitle = 'Notifications';
$activeNav = 'notifications';
$breadcrumbs = [['label' => 'Notifications']];
require PORTAL_ROOT . '/includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Notifications Center</h1>
    <p class="page-subtitle">Task assignments, document updates, announcements, and IT ticket alerts.</p>
  </div>
  <?php if ($unreadTotal > 0): ?>
    <div class="page-actions">
      <form method="post" action="<?php echo e(portal_url('actions/notification_action.php')); ?>" style="margin:0;">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="mark_all_read">
        <input type="hidden" name="redirect_to" value="employee/notifications.php">
        <button type="submit" class="btn btn-primary">Mark All as Read (<?php echo $unreadTotal; ?>)</button>
      </form>
    </div>
  <?php endif; ?>
</div>

<section class="panel-card">
  <div class="panel-header"><h2>Recent Alerts (<span class="tabular"><?php echo count($notifications); ?></span>)</h2></div>
  <div class="panel-body">
    <?php if (empty($notifications)): ?>
      <div class="empty-state"><strong>No notifications yet</strong>You are completely caught up.</div>
    <?php else: ?>
      <div class="list-stack">
        <?php foreach ($notifications as $n): ?>
          <div class="list-row" style="<?php echo (int)$n['is_read'] === 0 ? 'background:#f8fbff;padding:12px;border-radius:6px;margin-bottom:6px;' : ''; ?>">
            <div class="list-row-head">
              <div>
                <span class="list-row-title"><?php echo e($n['title']); ?></span>
                <?php if ((int)$n['is_read'] === 0): ?>
                  <span class="status-text tone-info" style="margin-left:8px;"><span class="status-marker"></span>Unread</span>
                <?php endif; ?>
              </div>
              <span class="list-row-meta tabular"><?php echo e(format_datetime($n['created_at'])); ?></span>
            </div>
            <div class="list-row-body"><?php echo e($n['message']); ?></div>
            <div style="margin-top:8px;display:flex;gap:8px;align-items:center;">
              <?php if (!empty($n['link_url'])): ?>
                <a class="btn btn-secondary btn-sm" href="<?php echo e(portal_url($n['link_url'])); ?>">Open Workspace</a>
              <?php endif; ?>
              <?php if ((int)$n['is_read'] === 0): ?>
                <form method="post" action="<?php echo e(portal_url('actions/notification_action.php')); ?>" style="margin:0;">
                  <?php echo csrf_field(); ?>
                  <input type="hidden" name="action" value="mark_read">
                  <input type="hidden" name="notification_id" value="<?php echo (int)$n['id']; ?>">
                  <input type="hidden" name="redirect_to" value="employee/notifications.php">
                  <button type="submit" class="btn btn-secondary btn-sm">Mark Read</button>
                </form>
              <?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</section>

<?php require PORTAL_ROOT . '/includes/footer.php'; ?>
