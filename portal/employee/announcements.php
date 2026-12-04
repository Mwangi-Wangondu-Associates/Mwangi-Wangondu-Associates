<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/bootstrap.php';

$currentUser = require_login();
$pdo = mwa_db();

$canSeeAll = is_executive($currentUser) || is_system_admin($currentUser);
$sql = 'SELECT a.*, d.name AS department_name, u.full_name AS author_name
        FROM announcements a
        LEFT JOIN departments d ON d.id = a.department_id
        INNER JOIN users u ON u.id = a.created_by
        WHERE (a.expires_at IS NULL OR a.expires_at >= CURDATE())';
$params = [];
if (!$canSeeAll) {
    $sql .= ' AND (a.department_id IS NULL OR a.department_id = :dept_id)';
    $params[':dept_id'] = (int)$currentUser['department_id'];
}
$sql .= ' ORDER BY a.is_pinned DESC, a.published_at DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$announcements = $stmt->fetchAll();

$departments = $pdo->query('SELECT id, name FROM departments WHERE is_active = 1 ORDER BY name ASC')->fetchAll();
$canPostGlobal = has_permission($currentUser, 'manage_announcements');
$canPostDept   = has_permission($currentUser, 'create_department_announcements');

$pageTitle = 'Internal Announcements';
$activeNav = 'announcements';
$breadcrumbs = [['label' => 'Announcements']];
require PORTAL_ROOT . '/includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Internal Announcements &amp; Memos</h1>
    <p class="page-subtitle">Firm-wide directives, compliance reminders, IT maintenance notices, and departmental updates.</p>
  </div>
</div>

<div class="<?php echo ($canPostGlobal || $canPostDept) ? 'grid-sidebar-split' : ''; ?>">
  <section class="panel-card">
    <div class="panel-header"><h2>Active Notices (<span class="tabular"><?php echo count($announcements); ?></span>)</h2></div>
    <div class="panel-body">
      <?php if (empty($announcements)): ?>
        <div class="empty-state"><strong>No active announcements</strong>Firm circulars and departmental notices will appear here once published.</div>
      <?php else: ?>
        <div class="list-stack">
          <?php foreach ($announcements as $ann): ?>
            <article class="list-row">
              <div class="list-row-head">
                <div>
                  <span class="list-row-title"><?php echo e($ann['title']); ?></span>
                  <?php if ((int)$ann['is_pinned'] === 1): ?>
                    <span class="status-text tone-warning" style="margin-left:8px;"><span class="status-marker"></span>Pinned</span>
                  <?php endif; ?>
                </div>
                <span class="list-row-meta tabular"><?php echo e(format_datetime($ann['published_at'])); ?></span>
              </div>
              <div class="list-row-meta">
                <?php echo e($ann['category']); ?>
                &middot; <?php echo e($ann['department_name'] ?: 'All Departments'); ?>
                &middot; By <?php echo e($ann['author_name']); ?>
              </div>
              <div class="list-row-body"><?php echo nl2br(e($ann['body'])); ?></div>
              <?php if ($canPostGlobal || (int)$ann['created_by'] === (int)$currentUser['id']): ?>
                <div style="margin-top:8px;">
                  <form method="post" action="<?php echo e(portal_url('actions/announcement_action.php')); ?>" data-confirm="Remove this announcement?" style="display:inline;">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="announcement_id" value="<?php echo (int)$ann['id']; ?>">
                    <input type="hidden" name="redirect_to" value="employee/announcements.php">
                    <button type="submit" class="btn btn-secondary btn-sm">Delete</button>
                  </form>
                </div>
              <?php endif; ?>
            </article>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </section>

  <?php if ($canPostGlobal || $canPostDept): ?>
    <section class="panel-card">
      <div class="panel-header"><h2>Publish Notice</h2></div>
      <div class="panel-body">
        <form method="post" action="<?php echo e(portal_url('actions/announcement_action.php')); ?>">
          <?php echo csrf_field(); ?>
          <input type="hidden" name="action" value="create">
          <input type="hidden" name="redirect_to" value="employee/announcements.php">
          <div class="form-group">
            <label for="ann_title">Headline</label>
            <input type="text" id="ann_title" name="title" required placeholder="e.g. Monthly Tax Compliance Filing Schedule">
          </div>
          <?php if ($canPostGlobal): ?>
            <div class="form-grid">
              <div class="form-group">
                <label for="ann_cat">Category</label>
                <select id="ann_cat" name="category">
                  <option value="Company-Wide">Company-Wide</option>
                  <option value="Executive">Executive</option>
                  <option value="Compliance">Compliance</option>
                  <option value="IT Notice">IT Notice</option>
                  <option value="Department">Department</option>
                </select>
              </div>
              <div class="form-group">
                <label for="ann_dept">Audience</label>
                <select id="ann_dept" name="department_id">
                  <option value="">All Departments</option>
                  <?php foreach ($departments as $d): ?>
                    <option value="<?php echo (int)$d['id']; ?>"><?php echo e($d['name']); ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
            </div>
            <label class="checkbox-row" style="margin-top:12px;">
              <input type="checkbox" name="is_pinned" value="1">
              <span>Pin this notice to the top</span>
            </label>
          <?php else: ?>
            <input type="hidden" name="category" value="Department">
            <input type="hidden" name="department_id" value="<?php echo (int)$currentUser['department_id']; ?>">
          <?php endif; ?>
          <div class="form-group">
            <label for="ann_exp">Expiry Date (optional)</label>
            <input type="date" id="ann_exp" name="expires_at">
          </div>
          <div class="form-group">
            <label for="ann_body">Message</label>
            <textarea id="ann_body" name="body" required placeholder="Write the official notice content..."></textarea>
          </div>
          <button type="submit" class="btn btn-primary" style="width:100%;">Publish Announcement</button>
        </form>
      </div>
    </section>
  <?php endif; ?>
</div>

<?php require PORTAL_ROOT . '/includes/footer.php'; ?>
