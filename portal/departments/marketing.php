<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/bootstrap.php';

$currentUser = require_permission('view_marketing_workspace');
$pdo = mwa_db();
sync_overdue_tasks($pdo);

$dept = $pdo->query("SELECT id, name FROM departments WHERE slug = 'marketing' LIMIT 1")->fetch();
$deptId = $dept ? (int)$dept['id'] : 0;

$tasksStmt = $pdo->prepare(
    "SELECT t.*,
            (SELECT GROUP_CONCAT(u.full_name ORDER BY u.full_name SEPARATOR ', ')
             FROM task_assignments ta
             INNER JOIN users u ON u.id = ta.user_id
             WHERE ta.task_id = t.id) AS assignees
     FROM tasks t
     WHERE t.department_id = :did
     ORDER BY FIELD(t.status,'In Progress','Pending','Under Review','Overdue','Completed'), t.due_date IS NULL, t.due_date ASC"
);
$tasksStmt->execute([':did' => $deptId]);
$mktTasks = $tasksStmt->fetchAll();

$activeCampaigns = 0; $doneCampaigns = 0; $overdueCampaigns = 0;
foreach ($mktTasks as $t) {
    if ($t['status'] === 'Completed') $doneCampaigns++;
    elseif ($t['status'] === 'Overdue') $overdueCampaigns++;
    else $activeCampaigns++;
}

$docsStmt = $pdo->prepare(
    "SELECT doc.*, u.full_name AS uploader_name
     FROM documents doc
     INNER JOIN users u ON u.id = doc.uploaded_by
     WHERE doc.department_id = :did OR doc.category = 'Marketing Resource'
     ORDER BY doc.created_at DESC
     LIMIT 12"
);
$docsStmt->execute([':did' => $deptId]);
$mktDocs = array_values(array_filter($docsStmt->fetchAll(), static fn($d) => can_view_document($currentUser, $d)));

$mktStaffStmt = $pdo->prepare("SELECT id, full_name FROM users WHERE department_id = :did AND status != 'inactive' ORDER BY full_name ASC");
$mktStaffStmt->execute([':did' => $deptId]);
$mktStaff = $mktStaffStmt->fetchAll();

$pageTitle = 'Marketing Hub';
$activeNav = $currentUser['role_slug'] === 'marketing_officer' ? 'dashboard' : 'dept_marketing';
$breadcrumbs = [['label' => 'Departments'], ['label' => 'Marketing Hub']];
require PORTAL_ROOT . '/includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Marketing &amp; Communications Workspace</h1>
    <p class="page-subtitle">Campaign deliverables, publication schedules, brand collateral, and marketing department documentation.</p>
  </div>
  <div class="page-actions">
    <a class="btn btn-secondary" href="<?php echo e(portal_url('employee/documents.php?category=Marketing+Resource')); ?>">Brand Resources</a>
    <a class="btn btn-primary" href="<?php echo e(portal_url('employee/tasks.php')); ?>">All Tasks</a>
  </div>
</div>

<div class="kpi-grid">
  <div class="kpi-card">
    <div class="kpi-label">Active Campaigns &amp; Content</div>
    <div class="kpi-value"><?php echo $activeCampaigns; ?></div>
    <div class="kpi-meta">Scheduled publications &amp; outreach</div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Completed Initiatives</div>
    <div class="kpi-value" style="color:var(--success);"><?php echo $doneCampaigns; ?></div>
    <div class="kpi-meta">Published and archived</div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Overdue Milestones</div>
    <div class="kpi-value" style="color:<?php echo $overdueCampaigns > 0 ? 'var(--danger)' : 'var(--text-primary)'; ?>;"><?php echo $overdueCampaigns; ?></div>
    <div class="kpi-meta">Past target release date</div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Marketing Assets</div>
    <div class="kpi-value"><?php echo count($mktDocs); ?></div>
    <div class="kpi-meta">Approved brand &amp; media files</div>
  </div>
</div>

<div class="grid-sidebar-split">
  <section class="panel-card">
    <div class="panel-header"><h2>Campaign &amp; Content Calendar</h2></div>
    <div class="panel-body">
      <?php if (empty($mktTasks)): ?>
        <div class="empty-state"><strong>No campaigns scheduled yet</strong>Add a marketing deliverable or content calendar item on the right.</div>
      <?php else: ?>
        <div class="table-responsive">
          <table class="data-table">
            <thead><tr><th>Campaign / Content Item</th><th>Channel / Type</th><th>Status</th><th>Target Date</th><th class="num">Open</th></tr></thead>
            <tbody>
              <?php foreach ($mktTasks as $t): ?>
                <tr>
                  <td><strong><?php echo e($t['title']); ?></strong></td>
                  <td><?php echo e($t['category']); ?></td>
                  <td><span class="status-text <?php echo status_tone_class($t['status']); ?>"><span class="status-marker"></span><?php echo e($t['status']); ?></span></td>
                  <td class="tabular"><?php echo e(format_date($t['due_date'])); ?></td>
                  <td class="num"><a class="btn btn-secondary btn-sm" href="<?php echo e(portal_url('employee/tasks.php?task_id=' . (int)$t['id'])); ?>">Open</a></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </section>

  <section class="panel-card">
    <div class="panel-header"><h2>Plan Campaign Deliverable</h2></div>
    <div class="panel-body">
      <form method="post" action="<?php echo e(portal_url('actions/task_action.php')); ?>">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="create_task">
        <input type="hidden" name="department_id" value="<?php echo $deptId; ?>">
        <input type="hidden" name="redirect_to" value="departments/marketing.php">
        <div class="form-group">
          <label for="mkt_title">Campaign / Publication Title</label>
          <input type="text" id="mkt_title" name="title" required placeholder="e.g. Finance Act Client Advisory Newsletter">
        </div>
        <div class="form-grid">
          <div class="form-group">
            <label for="mkt_cat">Channel / Category</label>
            <select id="mkt_cat" name="category">
              <option value="Digital Campaign">Digital Campaign</option>
              <option value="Website Content">Website Content</option>
              <option value="Client Newsletter">Client Newsletter</option>
              <option value="Social Media">Social Media</option>
              <option value="Brand Collateral">Brand Collateral</option>
            </select>
          </div>
          <div class="form-group">
            <label for="mkt_prio">Priority</label>
            <select id="mkt_prio" name="priority">
              <option value="Low">Low</option>
              <option value="Medium" selected>Medium</option>
              <option value="High">High</option>
              <option value="Urgent">Urgent</option>
            </select>
          </div>
          <div class="form-group full">
            <label for="mkt_due">Publish / Launch Date</label>
            <input type="date" id="mkt_due" name="due_date">
          </div>
        </div>
        <?php if (!empty($mktStaff)): ?>
          <div class="form-group" style="margin-top:12px;">
            <label for="mkt_ass">Assign To</label>
            <select id="mkt_ass" name="assignee_ids[]" multiple size="3">
              <?php foreach ($mktStaff as $ms): ?>
                <option value="<?php echo (int)$ms['id']; ?>" <?php echo (int)$ms['id'] === (int)$currentUser['id'] ? 'selected' : ''; ?>><?php echo e($ms['full_name']); ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        <?php endif; ?>
        <div class="form-group">
          <label for="mkt_desc">Brief &amp; Target Audience</label>
          <textarea id="mkt_desc" name="description" style="min-height:70px;"></textarea>
        </div>
        <button type="submit" class="btn btn-primary" style="width:100%;">Create Campaign Task</button>
      </form>
    </div>
  </section>
</div>

<section class="panel-card">
  <div class="panel-header">
    <h2>Marketing Resource Library</h2>
    <a class="btn btn-secondary btn-sm" href="<?php echo e(portal_url('employee/documents.php')); ?>">Upload Resource</a>
  </div>
  <div class="panel-body">
    <?php if (empty($mktDocs)): ?>
      <div class="empty-state"><strong>No marketing collateral uploaded yet</strong></div>
    <?php else: ?>
      <div class="table-responsive">
        <table class="data-table">
          <thead><tr><th>Title</th><th>Uploaded By</th><th>Date</th><th class="num">Size</th><th class="num">Download</th></tr></thead>
          <tbody>
            <?php foreach ($mktDocs as $doc): ?>
              <tr>
                <td><strong><?php echo e($doc['title']); ?></strong><div class="mono" style="color:var(--text-muted);"><?php echo e($doc['original_filename']); ?></div></td>
                <td><?php echo e($doc['uploader_name']); ?></td>
                <td class="tabular"><?php echo e(format_date($doc['created_at'])); ?></td>
                <td class="num tabular"><?php echo e(format_bytes((int)$doc['file_size'])); ?></td>
                <td class="num"><a class="btn btn-secondary btn-sm" href="<?php echo e(portal_url('download.php?id=' . (int)$doc['id'])); ?>">Download</a></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</section>

<?php require PORTAL_ROOT . '/includes/footer.php'; ?>
