<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/bootstrap.php';

$currentUser = require_permission('view_tax_workspace');
$pdo = mwa_db();
sync_overdue_tasks($pdo);

$dept = $pdo->query("SELECT id, name FROM departments WHERE slug = 'tax' LIMIT 1")->fetch();
$deptId = $dept ? (int)$dept['id'] : 0;

$tasksStmt = $pdo->prepare(
    "SELECT t.*,
            (SELECT GROUP_CONCAT(u.full_name ORDER BY u.full_name SEPARATOR ', ')
             FROM task_assignments ta
             INNER JOIN users u ON u.id = ta.user_id
             WHERE ta.task_id = t.id) AS assignees
     FROM tasks t
     WHERE t.department_id = :did
     ORDER BY FIELD(t.status,'Overdue','Pending','In Progress','Under Review','Completed'), t.due_date IS NULL, t.due_date ASC"
);
$tasksStmt->execute([':did' => $deptId]);
$taxTasks = $tasksStmt->fetchAll();

$openCnt = 0; $dueSoonCnt = 0; $overdueCnt = 0; $doneCnt = 0;
$soonCutoff = (new DateTimeImmutable('+7 days'))->format('Y-m-d');
foreach ($taxTasks as $t) {
    if ($t['status'] === 'Completed') {
        $doneCnt++;
    } elseif ($t['status'] === 'Overdue') {
        $overdueCnt++;
    } else {
        $openCnt++;
        if (!empty($t['due_date']) && $t['due_date'] <= $soonCutoff) {
            $dueSoonCnt++;
        }
    }
}

$docsStmt = $pdo->prepare(
    "SELECT doc.*, u.full_name AS uploader_name
     FROM documents doc
     INNER JOIN users u ON u.id = doc.uploaded_by
     WHERE doc.department_id = :did OR doc.category = 'Tax Compliance'
     ORDER BY doc.created_at DESC
     LIMIT 12"
);
$docsStmt->execute([':did' => $deptId]);
$taxDocs = array_values(array_filter($docsStmt->fetchAll(), static fn($d) => can_view_document($currentUser, $d)));

$taxStaffStmt = $pdo->prepare("SELECT id, full_name FROM users WHERE department_id = :did AND status != 'inactive' ORDER BY full_name ASC");
$taxStaffStmt->execute([':did' => $deptId]);
$taxStaff = $taxStaffStmt->fetchAll();

$pageTitle = 'Tax Compliance Desk';
$activeNav = $currentUser['role_slug'] === 'tax_officer' ? 'dashboard' : 'dept_tax';
$breadcrumbs = [['label' => 'Departments'], ['label' => 'Tax Compliance']];
require PORTAL_ROOT . '/includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Tax Compliance &amp; Advisory Workspace</h1>
    <p class="page-subtitle">Statutory tax filings, KRA compliance deadlines, client tax working papers, and review workflows.</p>
  </div>
  <div class="page-actions">
    <a class="btn btn-secondary" href="<?php echo e(portal_url('employee/documents.php?category=Tax+Compliance')); ?>">Tax Document Vault</a>
    <a class="btn btn-primary" href="<?php echo e(portal_url('employee/tasks.php')); ?>">All Tasks</a>
  </div>
</div>

<div class="kpi-grid">
  <div class="kpi-card">
    <div class="kpi-label">Active Tax Filings</div>
    <div class="kpi-value"><?php echo $openCnt; ?></div>
    <div class="kpi-meta">VAT, PAYE, Corporate &amp; Advisory</div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Due Within 7 Days</div>
    <div class="kpi-value" style="color:<?php echo $dueSoonCnt > 0 ? 'var(--warning)' : 'var(--text-primary)'; ?>;"><?php echo $dueSoonCnt; ?></div>
    <div class="kpi-meta">Approaching statutory deadlines</div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Overdue Filings</div>
    <div class="kpi-value" style="color:<?php echo $overdueCnt > 0 ? 'var(--danger)' : 'var(--text-primary)'; ?>;"><?php echo $overdueCnt; ?></div>
    <div class="kpi-meta">Immediate escalation required</div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Completed Returns</div>
    <div class="kpi-value" style="color:var(--success);"><?php echo $doneCnt; ?></div>
    <div class="kpi-meta"><?php echo count($taxDocs); ?> tax compliance files stored</div>
  </div>
</div>

<div class="grid-sidebar-split">
  <section class="panel-card">
    <div class="panel-header"><h2>Tax Compliance Deadlines &amp; Tasks</h2></div>
    <div class="panel-body">
      <?php if (empty($taxTasks)): ?>
        <div class="empty-state"><strong>No tax compliance tasks scheduled</strong>Log a tax return or advisory deadline on the right.</div>
      <?php else: ?>
        <div class="table-responsive">
          <table class="data-table">
            <thead><tr><th>Deliverable / Filing</th><th>Type</th><th>Assigned</th><th>Status</th><th>Due Date</th><th class="num">Open</th></tr></thead>
            <tbody>
              <?php foreach ($taxTasks as $t): ?>
                <tr>
                  <td><strong><?php echo e($t['title']); ?></strong></td>
                  <td><?php echo e($t['category']); ?></td>
                  <td><?php echo e($t['assignees'] ?: 'Tax Team'); ?></td>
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
    <div class="panel-header"><h2>Schedule Tax Deliverable</h2></div>
    <div class="panel-body">
      <form method="post" action="<?php echo e(portal_url('actions/task_action.php')); ?>">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="create_task">
        <input type="hidden" name="department_id" value="<?php echo $deptId; ?>">
        <input type="hidden" name="redirect_to" value="departments/tax.php">
        <div class="form-group">
          <label for="tax_title">Filing / Advisory Task</label>
          <input type="text" id="tax_title" name="title" required placeholder="e.g. Monthly VAT Return Verification (20th)">
        </div>
        <div class="form-grid">
          <div class="form-group">
            <label for="tax_cat">Compliance Type</label>
            <select id="tax_cat" name="category">
              <option value="VAT Filing">VAT Filing</option>
              <option value="PAYE / Statutory">PAYE / Statutory</option>
              <option value="Corporate Income Tax">Corporate Income Tax</option>
              <option value="Withholding Tax">Withholding Tax</option>
              <option value="Tax Advisory">Tax Advisory</option>
            </select>
          </div>
          <div class="form-group">
            <label for="tax_prio">Priority</label>
            <select id="tax_prio" name="priority">
              <option value="Medium">Medium</option>
              <option value="High" selected>High</option>
              <option value="Urgent">Urgent</option>
              <option value="Low">Low</option>
            </select>
          </div>
          <div class="form-group full">
            <label for="tax_due">Statutory Due Date</label>
            <input type="date" id="tax_due" name="due_date">
          </div>
        </div>
        <?php if (!empty($taxStaff)): ?>
          <div class="form-group" style="margin-top:12px;">
            <label for="tax_ass">Assign To</label>
            <select id="tax_ass" name="assignee_ids[]" multiple size="3">
              <?php foreach ($taxStaff as $ts): ?>
                <option value="<?php echo (int)$ts['id']; ?>" <?php echo (int)$ts['id'] === (int)$currentUser['id'] ? 'selected' : ''; ?>><?php echo e($ts['full_name']); ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        <?php endif; ?>
        <div class="form-group">
          <label for="tax_desc">Compliance Notes</label>
          <textarea id="tax_desc" name="description" style="min-height:70px;"></textarea>
        </div>
        <button type="submit" class="btn btn-primary" style="width:100%;">Add Tax Deliverable</button>
      </form>
    </div>
  </section>
</div>

<section class="panel-card">
  <div class="panel-header">
    <h2>Tax Working Papers &amp; Compliance Documents</h2>
    <a class="btn btn-secondary btn-sm" href="<?php echo e(portal_url('employee/documents.php')); ?>">Upload Tax File</a>
  </div>
  <div class="panel-body">
    <?php if (empty($taxDocs)): ?>
      <div class="empty-state"><strong>No tax compliance files uploaded yet</strong></div>
    <?php else: ?>
      <div class="table-responsive">
        <table class="data-table">
          <thead><tr><th>Title</th><th>Uploaded By</th><th>Date</th><th class="num">Size</th><th class="num">Download</th></tr></thead>
          <tbody>
            <?php foreach ($taxDocs as $doc): ?>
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
