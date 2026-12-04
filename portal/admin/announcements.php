<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/bootstrap.php';

$currentUser = require_roles(['system_admin']);
$pdo = mwa_db();

$announcements = $pdo->query(
    'SELECT a.*, d.name AS dept_name, u.full_name AS author_name
     FROM announcements a
     LEFT JOIN departments d ON d.id = a.department_id
     INNER JOIN users u ON u.id = a.created_by
     ORDER BY a.is_pinned DESC, a.published_at DESC'
)->fetchAll();

$departments = $pdo->query('SELECT id, name FROM departments WHERE is_active = 1 ORDER BY name ASC')->fetchAll();

$pageTitle = 'Manage Notices';
$activeNav = 'admin_announcements';
$breadcrumbs = [['label' => 'System Admin', 'url' => 'admin/dashboard.php'], ['label' => 'Manage Notices']];
require PORTAL_ROOT . '/includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Internal Notice &amp; Announcement Management</h1>
    <p class="page-subtitle">Broadcast company-wide policies, compliance schedules, and IT maintenance notices.</p>
  </div>
</div>

<div class="grid-sidebar-split">
  <section class="panel-card">
    <div class="panel-header"><h2>Published Notices (<span class="tabular"><?php echo count($announcements); ?></span>)</h2></div>
    <div class="panel-body">
      <?php if (empty($announcements)): ?>
        <div class="empty-state"><strong>No announcements published</strong></div>
      <?php else: ?>
        <div class="list-stack">
          <?php foreach ($announcements as $ann): ?>
            <div class="list-row">
              <div class="list-row-head">
                <span class="list-row-title"><?php echo e($ann['title']); ?></span>
                <span class="list-row-meta tabular"><?php echo e(format_datetime($ann['published_at'])); ?></span>
              </div>
              <div class="list-row-meta">
                <?php echo e($ann['category']); ?> &middot; <?php echo e($ann['dept_name'] ?: 'Company-Wide'); ?> &middot; By <?php echo e($ann['author_name']); ?>
                <?php if ((int)$ann['is_pinned'] === 1): ?> &middot; <strong>Pinned</strong><?php endif; ?>
              </div>
              <div class="list-row-body"><?php echo nl2br(e($ann['body'])); ?></div>
              <div style="margin-top:8px;">
                <form method="post" action="<?php echo e(portal_url('actions/announcement_action.php')); ?>" data-confirm="Delete this announcement?" style="display:inline;">
                  <?php echo csrf_field(); ?>
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="announcement_id" value="<?php echo (int)$ann['id']; ?>">
                  <input type="hidden" name="redirect_to" value="admin/announcements.php">
                  <button type="submit" class="btn btn-secondary btn-sm">Delete</button>
                </form>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </section>

  <section class="panel-card">
    <div class="panel-header"><h2>Publish Firm Notice</h2></div>
    <div class="panel-body">
      <form method="post" action="<?php echo e(portal_url('actions/announcement_action.php')); ?>">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="create">
        <input type="hidden" name="redirect_to" value="admin/announcements.php">
        <div class="form-group">
          <label for="aa_title">Headline</label>
          <input type="text" id="aa_title" name="title" required>
        </div>
        <div class="form-grid">
          <div class="form-group">
            <label for="aa_cat">Category</label>
            <select id="aa_cat" name="category">
              <option value="Company-Wide">Company-Wide</option>
              <option value="Executive">Executive</option>
              <option value="Compliance">Compliance</option>
              <option value="IT Notice">IT Notice</option>
              <option value="Department">Department</option>
            </select>
          </div>
          <div class="form-group">
            <label for="aa_dept">Department Audience</label>
            <select id="aa_dept" name="department_id">
              <option value="">All Departments</option>
              <?php foreach ($departments as $d): ?>
                <option value="<?php echo (int)$d['id']; ?>"><?php echo e($d['name']); ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
        <label class="checkbox-row" style="margin-top:12px;">
          <input type="checkbox" name="is_pinned" value="1">
          <span>Pin notice to top</span>
        </label>
        <div class="form-group">
          <label for="aa_exp">Expires On (optional)</label>
          <input type="date" id="aa_exp" name="expires_at">
        </div>
        <div class="form-group">
          <label for="aa_body">Message</label>
          <textarea id="aa_body" name="body" required></textarea>
        </div>
        <button type="submit" class="btn btn-primary" style="width:100%;">Publish Notice</button>
      </form>
    </div>
  </section>
</div>

<?php require PORTAL_ROOT . '/includes/footer.php'; ?>
