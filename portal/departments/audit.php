<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/bootstrap.php';

$currentUser = require_permission('view_audit_workspace');
$pdo = mwa_db();
sync_overdue_tasks($pdo);

$deptStmt = $pdo->query("SELECT id, name FROM departments WHERE slug = 'audit' LIMIT 1");
$dept = $deptStmt->fetch();
$deptId = $dept ? (int)$dept['id'] : 0;

$tasksStmt = $pdo->prepare(
    "SELECT t.*,
            (SELECT GROUP_CONCAT(u.full_name ORDER BY u.full_name SEPARATOR ', ')
             FROM task_assignments ta
             INNER JOIN users u ON u.id = ta.user_id
             WHERE ta.task_id = t.id) AS assignees
     FROM tasks t
     WHERE t.department_id = :did
     ORDER BY FIELD(t.status,'Overdue','Under Review','In Progress','Pending','Completed'), t.due_date IS NULL, t.due_date ASC"
);
$tasksStmt->execute([':did' => $deptId]);
$auditTasks = $tasksStmt->fetchAll();

$openCnt = 0; $reviewCnt = 0; $overdueCnt = 0; $doneCnt = 0;
foreach ($auditTasks as $t) {
    if ($t['status'] === 'Completed') $doneCnt++;
    elseif ($t['status'] === 'Overdue') $overdueCnt++;
    elseif ($t['status'] === 'Under Review') $reviewCnt++;
    else $openCnt++;
}

$docsStmt = $pdo->prepare(
    "SELECT doc.*, u.full_name AS uploader_name
     FROM documents doc
     INNER JOIN users u ON u.id = doc.uploaded_by
     WHERE doc.department_id = :did OR doc.category = 'Audit Working Paper'
     ORDER BY doc.created_at DESC
     LIMIT 12"
);
$docsStmt->execute([':did' => $deptId]);
$auditDocs = array_values(array_filter($docsStmt->fetchAll(), static fn($d) => can_view_document($currentUser, $d)));

$annStmt = $pdo->prepare(
    'SELECT a.*, u.full_name AS author_name
     FROM announcements a
     INNER JOIN users u ON u.id = a.created_by
     WHERE (a.department_id = :did OR a.department_id IS NULL)
       AND (a.expires_at IS NULL OR a.expires_at >= CURDATE())
     ORDER BY a.is_pinned DESC, a.published_at DESC
     LIMIT 5'
);
$annStmt->execute([':did' => $deptId]);
$announcements = $annStmt->fetchAll();

$auditStaffStmt = $pdo->prepare("SELECT id, full_name FROM users WHERE department_id = :did AND status != 'inactive' ORDER BY full_name ASC");
$auditStaffStmt->execute([':did' => $deptId]);
$auditStaff = $auditStaffStmt->fetchAll();

$pageTitle = 'Audit Department Desk';
$activeNav = $currentUser['role_slug'] === 'audit_officer' ? 'dashboard' : 'dept_audit';
$breadcrumbs = [['label' => 'Departments'], ['label' => 'Audit Desk']];
require PORTAL_ROOT . '/includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Audit Department Workspace</h1>
    <p class="page-subtitle">Engagement deliverables, audit checklists, working paper files, and internal assurance reporting.</p>
  </div>
  <div class="page-actions">
    <a class="btn btn-secondary" href="<?php echo e(portal_url('employee/documents.php?category=Audit+Working+Paper')); ?>">All Working Papers</a>
    <a class="btn btn-primary" href="<?php echo e(portal_url('employee/tasks.php')); ?>">Full Task Board</a>
  </div>
</div>

<div class="kpi-grid">
  <div class="kpi-card">
    <div class="kpi-label">Active Engagements</div>
    <div class="kpi-value"><?php echo $openCnt + $reviewCnt; ?></div>
    <div class="kpi-meta"><?php echo $reviewCnt; ?> currently Under Review</div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Overdue Audit Items</div>
    <div class="kpi-value" style="color:<?php echo $overdueCnt > 0 ? 'var(--danger)' : 'var(--text-primary)'; ?>;"><?php echo $overdueCnt; ?></div>
    <div class="kpi-meta">Requires partner / lead attention</div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Completed Files</div>
    <div class="kpi-value" style="color:var(--success);"><?php echo $doneCnt; ?></div>
    <div class="kpi-meta">Signed-off audit tasks</div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Working Papers</div>
    <div class="kpi-value"><?php echo count($auditDocs); ?></div>
    <div class="kpi-meta">Protected audit repository</div>
  </div>
</div>

<div class="grid-sidebar-split">
  <section class="panel-card">
    <div class="panel-header"><h2>Audit Engagements &amp; Checklists</h2></div>
    <div class="panel-body">
      <?php if (empty($auditTasks)): ?>
        <div class="empty-state"><strong>No audit assignments logged yet</strong>Create an audit engagement or checklist item on the right.</div>
      <?php else: ?>
        <div class="table-responsive">
          <table class="data-table">
            <thead><tr><th>Assignment</th><th>Category</th><th>Assigned</th><th>Status</th><th>Due Date</th><th class="num">Open</th></tr></thead>
            <tbody>
              <?php foreach ($auditTasks as $t): ?>
                <tr>
                  <td><strong><?php echo e($t['title']); ?></strong></td>
                  <td><?php echo e($t['category']); ?></td>
                  <td><?php echo e($t['assignees'] ?: 'Audit Team'); ?></td>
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
    <div class="panel-header"><h2>Log Audit Assignment</h2></div>
    <div class="panel-body">
      <form method="post" action="<?php echo e(portal_url('actions/task_action.php')); ?>">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="create_task">
        <input type="hidden" name="department_id" value="<?php echo $deptId; ?>">
        <input type="hidden" name="redirect_to" value="departments/audit.php">
        <div class="form-group">
          <label for="aud_title">Engagement / Checklist Item</label>
          <input type="text" id="aud_title" name="title" required placeholder="e.g. Statutory Audit Working Paper Review">
        </div>
        <div class="form-grid">
          <div class="form-group">
            <label for="aud_cat">Audit Stage</label>
            <select id="aud_cat" name="category">
              <option value="Audit Planning">Audit Planning</option>
              <option value="Fieldwork">Fieldwork</option>
              <option value="Working Paper Review">Working Paper Review</option>
              <option value="Audit Report">Audit Report</option>
            </select>
          </div>
          <div class="form-group">
            <label for="aud_prio">Priority</label>
            <select id="aud_prio" name="priority">
              <option value="Medium" selected>Medium</option>
              <option value="High">High</option>
              <option value="Urgent">Urgent</option>
              <option value="Low">Low</option>
            </select>
          </div>
          <div class="form-group full">
            <label for="aud_due">Target Completion Date</label>
            <input type="date" id="aud_due" name="due_date">
          </div>
        </div>
        <?php if (!empty($auditStaff)): ?>
          <div class="form-group" style="margin-top:12px;">
            <label for="aud_ass">Assign To</label>
            <select id="aud_ass" name="assignee_ids[]" multiple size="3">
              <?php foreach ($auditStaff as $as): ?>
                <option value="<?php echo (int)$as['id']; ?>" <?php echo (int)$as['id'] === (int)$currentUser['id'] ? 'selected' : ''; ?>><?php echo e($as['full_name']); ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        <?php endif; ?>
        <div class="form-group">
          <label for="aud_desc">Checklist / Scope Notes</label>
          <textarea id="aud_desc" name="description" style="min-height:70px;"></textarea>
        </div>
        <button type="submit" class="btn btn-primary" style="width:100%;">Create Audit Task</button>
      </form>
    </div>
  </section>
</div>

<div class="grid-2">
  <section class="panel-card">
    <div class="panel-header">
      <h2>Audit Working Papers &amp; Reports</h2>
      <a class="btn btn-secondary btn-sm" href="<?php echo e(portal_url('employee/documents.php')); ?>">Upload Working Paper</a>
    </div>
    <div class="panel-body">
      <?php if (empty($auditDocs)): ?>
        <div class="empty-state"><strong>No audit working papers uploaded</strong></div>
      <?php else: ?>
        <div class="table-responsive">
          <table class="data-table">
            <thead><tr><th>Document</th><th>Uploaded By</th><th>Date</th><th class="num">Download</th></tr></thead>
            <tbody>
              <?php foreach ($auditDocs as $doc): ?>
                <tr>
                  <td><strong><?php echo e($doc['title']); ?></strong><div class="mono" style="color:var(--text-muted);"><?php echo e($doc['original_filename']); ?></div></td>
                  <td><?php echo e($doc['uploader_name']); ?></td>
                  <td class="tabular"><?php echo e(format_date($doc['created_at'])); ?></td>
                  <td class="num"><a class="btn btn-secondary btn-sm" href="<?php echo e(portal_url('download.php?id=' . (int)$doc['id'])); ?>">Download</a></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </section>

  <section class="panel-card">
    <div class="panel-header"><h2>Audit &amp; Firm Notices</h2></div>
    <div class="panel-body">
      <?php if (empty($announcements)): ?>
        <div class="empty-state"><strong>No notices posted</strong></div>
      <?php else: ?>
        <div class="list-stack">
          <?php foreach ($announcements as $ann): ?>
            <div class="list-row">
              <div class="list-row-head">
                <span class="list-row-title"><?php echo e($ann['title']); ?></span>
                <span class="list-row-meta tabular"><?php echo e(format_date($ann['published_at'])); ?></span>
              </div>
              <div class="list-row-body"><?php echo nl2br(e($ann['body'])); ?></div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </section>
</div>

<?php require PORTAL_ROOT . '/includes/footer.php'; ?>
