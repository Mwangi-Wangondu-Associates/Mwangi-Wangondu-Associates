<?php
/**
 * Shared Authenticated Shell Header
 * Expected variables before require:
 *   $currentUser (array)
 *   $pageTitle (string)
 *   $activeNav (string)
 *   $breadcrumbs (optional array of ['label' => ..., 'url' => ...])
 */
declare(strict_types=1);

$portalTitle = mwa_get_setting('portal_title', 'MWA Employee & Operations Portal');
$unreadNotifications = [];
$unreadCount = 0;

if (!empty($currentUser['id'])) {
    try {
        $pdo = mwa_db();
        $stmtCnt = $pdo->prepare('SELECT COUNT(*) AS c FROM notifications WHERE user_id = :uid AND is_read = 0');
        $stmtCnt->execute([':uid' => (int)$currentUser['id']]);
        $unreadCount = (int)($stmtCnt->fetch()['c'] ?? 0);

        $stmtList = $pdo->prepare(
            'SELECT id, title, message, link_url, is_read, created_at
             FROM notifications
             WHERE user_id = :uid
             ORDER BY created_at DESC
             LIMIT 6'
        );
        $stmtList->execute([':uid' => (int)$currentUser['id']]);
        $unreadNotifications = $stmtList->fetchAll();
    } catch (Throwable $e) {
        // Ignore gracefully if notifications unavailable
    }
}

$flashes = consume_flash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex, nofollow">
  <title><?php echo e($pageTitle ?? 'Portal'); ?> — <?php echo e($portalTitle); ?></title>
  <link rel="stylesheet" href="<?php echo e(portal_url('assets/css/style.css')); ?>">
</head>
<body>
<div class="sidebar-backdrop" id="sidebarBackdrop"></div>
<div class="portal-shell">
  <?php require PORTAL_ROOT . '/includes/sidebar.php'; ?>
  <div class="portal-main">
    <?php if (mwa_is_demo_mode() || mwa_is_demo_user($currentUser)): ?>
      <div class="demo-mode-banner" role="status">
        <strong>DEMO MODE — NOT PRODUCTION</strong>
        <span>Isolated testing session (<code>.demo@</code> accounts and <code>[SAMPLE]</code> records only). Production company files are blocked.</span>
      </div>
    <?php endif; ?>
    <header class="portal-topbar">
      <div class="topbar-left">
        <button type="button" class="mobile-menu-btn" id="mobileMenuBtn" aria-label="Toggle navigation" aria-expanded="false">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
        </button>
        <nav class="breadcrumbs" aria-label="Breadcrumb">
          <span>MWA Portal</span>
          <?php if (!empty($breadcrumbs) && is_array($breadcrumbs)): ?>
            <?php foreach ($breadcrumbs as $crumb): ?>
              <span>/</span>
              <?php if (!empty($crumb['url'])): ?>
                <a href="<?php echo e(portal_url($crumb['url'])); ?>"><?php echo e($crumb['label']); ?></a>
              <?php else: ?>
                <strong><?php echo e($crumb['label']); ?></strong>
              <?php endif; ?>
            <?php endforeach; ?>
          <?php else: ?>
            <span>/</span>
            <strong><?php echo e($pageTitle ?? 'Workspace'); ?></strong>
          <?php endif; ?>
        </nav>
      </div>

      <div class="topbar-right">
        <div class="notif-wrapper">
          <button type="button" class="icon-btn" id="notifToggleBtn" aria-label="Notifications" aria-expanded="false">
            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
            <?php if ($unreadCount > 0): ?>
              <span class="notif-counter"><?php echo $unreadCount > 99 ? '99+' : $unreadCount; ?></span>
            <?php endif; ?>
          </button>
          <div class="notif-popover" id="notifPopover" role="region" aria-label="Notifications">
            <div class="notif-popover-header">
              <span>Notifications (<?php echo $unreadCount; ?> unread)</span>
              <a href="<?php echo e(portal_url('employee/notifications.php')); ?>">View all</a>
            </div>
            <div class="notif-popover-list">
              <?php if (empty($unreadNotifications)): ?>
                <div style="padding:18px 14px;color:var(--text-muted);font-size:12.5px;text-align:center;">No notifications yet.</div>
              <?php else: ?>
                <?php foreach ($unreadNotifications as $n): ?>
                  <a class="notif-item <?php echo (int)$n['is_read'] === 0 ? 'unread' : ''; ?>"
                     href="<?php echo e(!empty($n['link_url']) ? portal_url($n['link_url']) : portal_url('employee/notifications.php')); ?>">
                    <div class="notif-item-title"><?php echo e($n['title']); ?></div>
                    <div class="notif-item-msg"><?php echo e($n['message']); ?></div>
                    <div class="notif-item-time tabular"><?php echo e(format_datetime($n['created_at'])); ?></div>
                  </a>
                <?php endforeach; ?>
              <?php endif; ?>
            </div>
            <?php if ($unreadCount > 0): ?>
              <div class="notif-popover-footer">
                <form method="post" action="<?php echo e(portal_url('actions/notification_action.php')); ?>" style="margin:0;">
                  <?php echo csrf_field(); ?>
                  <input type="hidden" name="action" value="mark_all_read">
                  <input type="hidden" name="redirect_to" value="<?php echo e($_SERVER['REQUEST_URI'] ?? ''); ?>">
                  <button type="submit" class="btn btn-secondary btn-sm">Mark all read</button>
                </form>
                <a href="<?php echo e(portal_url('employee/notifications.php')); ?>">Open inbox</a>
              </div>
            <?php endif; ?>
          </div>
        </div>

        <a href="<?php echo e(portal_url('employee/profile.php')); ?>" class="user-chip" style="text-decoration:none;">
          <span class="avatar-box"><?php echo e(user_initials($currentUser['full_name'])); ?></span>
          <span class="user-chip-info">
            <span class="user-chip-name" style="display:block;"><?php echo e($currentUser['full_name']); ?></span>
            <span class="user-chip-role" style="display:block;"><?php echo e($currentUser['role_name']); ?> &middot; <?php echo e($currentUser['department_name']); ?></span>
          </span>
        </a>

        <form method="post" action="<?php echo e(portal_url('logout.php')); ?>" style="margin:0;">
          <?php echo csrf_field(); ?>
          <button type="submit" class="btn btn-secondary btn-sm">Sign Out</button>
        </form>
      </div>
    </header>

    <main class="portal-content">
      <?php foreach ($flashes as $flash): ?>
        <?php
          $fType = match ($flash['type']) {
              'success' => 'alert-success',
              'error'   => 'alert-error',
              'warning' => 'alert-warning',
              default   => 'alert-info',
          };
        ?>
        <div class="alert <?php echo $fType; ?>" role="status">
          <span><?php echo e($flash['message']); ?></span>
          <button type="button" class="btn btn-secondary btn-sm" data-dismiss-alert aria-label="Dismiss">&times;</button>
        </div>
      <?php endforeach; ?>
