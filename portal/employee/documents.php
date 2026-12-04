<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/bootstrap.php';

$currentUser = require_login();
$pdo = mwa_db();

$catFilter = trim((string)($_GET['category'] ?? ''));
$docStmt = $pdo->prepare(
    'SELECT doc.*, d.name AS department_name, u.full_name AS uploader_name
     FROM documents doc
     LEFT JOIN departments d ON d.id = doc.department_id
     INNER JOIN users u ON u.id = doc.uploaded_by
     WHERE doc.is_demo = :is_demo
     ORDER BY doc.created_at DESC'
);
$docStmt->execute([':is_demo' => mwa_is_demo_user($currentUser) ? 1 : 0]);
$allDocs = $docStmt->fetchAll();

$visibleDocs = [];
foreach ($allDocs as $doc) {
    if (!can_view_document($currentUser, $doc)) {
        continue;
    }
    if ($catFilter !== '' && $doc['category'] !== $catFilter) {
        continue;
    }
    $visibleDocs[] = $doc;
}

$departments = $pdo->query('SELECT id, name FROM departments WHERE is_active = 1 ORDER BY name ASC')->fetchAll();
$maxMb = max(1, min(25, (int)mwa_get_setting('max_upload_mb', '10')));

$pageTitle = 'Internal Documents';
$activeNav = 'documents';
$breadcrumbs = [['label' => 'Documents']];
require PORTAL_ROOT . '/includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Internal Document Library</h1>
    <p class="page-subtitle">Protected firm policies, departmental working papers, compliance filings, and executive reports.</p>
  </div>
</div>

<div class="grid-sidebar-split">
  <section class="panel-card">
    <div class="panel-header">
      <h2>Accessible Documents (<span class="tabular"><?php echo count($visibleDocs); ?></span>)</h2>
      <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
        <form method="get" action="" style="margin:0;">
          <select name="category" onchange="this.form.submit()" aria-label="Filter by category" style="width:auto;">
            <option value="">All Categories</option>
            <?php foreach (['Policy', 'Audit Working Paper', 'Tax Compliance', 'IT Documentation', 'Marketing Resource', 'Executive Report', 'General'] as $cat): ?>
              <option value="<?php echo e($cat); ?>" <?php echo $catFilter === $cat ? 'selected' : ''; ?>><?php echo e($cat); ?></option>
            <?php endforeach; ?>
          </select>
        </form>
        <input type="search" placeholder="Search documents..." data-table-filter="docsTable" style="width:190px;">
      </div>
    </div>
    <div class="panel-body">
      <div class="table-responsive">
        <table class="data-table" id="docsTable">
          <thead>
            <tr>
              <th>Title &amp; File</th>
              <th>Category</th>
              <th>Scope</th>
              <th>Uploaded By</th>
              <th class="num">Size</th>
              <th class="num">Action</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($visibleDocs)): ?>
              <tr><td colspan="6"><div class="empty-state"><strong>No documents available</strong>Upload internal working papers or policies using the upload panel.</div></td></tr>
            <?php else: ?>
              <?php foreach ($visibleDocs as $doc): ?>
                <tr data-search="<?php echo e($doc['title'] . ' ' . $doc['original_filename'] . ' ' . $doc['category'] . ' ' . ($doc['department_name'] ?? 'Company')); ?>">
                  <td>
                    <div style="font-weight:600;"><?php echo e($doc['title']); ?></div>
                    <div class="mono" style="color:var(--text-muted);"><?php echo e($doc['original_filename']); ?></div>
                  </td>
                  <td><?php echo e($doc['category']); ?></td>
                  <td>
                    <?php
                      echo e(match ($doc['visibility']) {
                          'company'    => 'Company-Wide',
                          'restricted' => 'Executive / Admin Only',
                          default      => ($doc['department_name'] ?: 'Department'),
                      });
                    ?>
                  </td>
                  <td>
                    <div><?php echo e($doc['uploader_name']); ?></div>
                    <div class="tabular" style="font-size:11.5px;color:var(--text-muted);"><?php echo e(format_datetime($doc['created_at'])); ?></div>
                  </td>
                  <td class="num tabular"><?php echo e(format_bytes((int)$doc['file_size'])); ?></td>
                  <td class="num">
                    <div style="display:inline-flex;gap:6px;">
                      <a class="btn btn-primary btn-sm" href="<?php echo e(portal_url('download.php?id=' . (int)$doc['id'])); ?>">Download</a>
                      <?php if (has_permission($currentUser, 'manage_all_documents') || (int)$doc['uploaded_by'] === (int)$currentUser['id']): ?>
                        <form method="post" action="<?php echo e(portal_url('actions/document_action.php')); ?>" data-confirm="Delete this document permanently?" style="margin:0;">
                          <?php echo csrf_field(); ?>
                          <input type="hidden" name="action" value="delete">
                          <input type="hidden" name="document_id" value="<?php echo (int)$doc['id']; ?>">
                          <input type="hidden" name="redirect_to" value="employee/documents.php">
                          <button type="submit" class="btn btn-secondary btn-sm">Delete</button>
                        </form>
                      <?php endif; ?>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </section>

  <?php if (has_permission($currentUser, 'upload_documents') || has_permission($currentUser, 'manage_all_documents')): ?>
    <section class="panel-card">
      <div class="panel-header"><h2>Upload Protected Document</h2></div>
      <div class="panel-body">
        <form method="post" action="<?php echo e(portal_url('actions/document_action.php')); ?>" enctype="multipart/form-data">
          <?php echo csrf_field(); ?>
          <input type="hidden" name="action" value="upload">
          <input type="hidden" name="redirect_to" value="employee/documents.php">
          <div class="form-group">
            <label for="doc_title">Document Title</label>
            <input type="text" id="doc_title" name="title" required placeholder="e.g. FY2026 Audit Engagement Checklist">
          </div>
          <div class="form-group">
            <label for="doc_cat">Category</label>
            <select id="doc_cat" name="category">
              <option value="General">General</option>
              <option value="Policy">Policy</option>
              <option value="Audit Working Paper">Audit Working Paper</option>
              <option value="Tax Compliance">Tax Compliance</option>
              <option value="IT Documentation">IT Documentation</option>
              <option value="Marketing Resource">Marketing Resource</option>
              <option value="Executive Report">Executive Report</option>
            </select>
          </div>
          <div class="form-group">
            <label for="doc_vis">Access Scope</label>
            <select id="doc_vis" name="visibility">
              <option value="department" selected>My Department (<?php echo e($currentUser['department_name']); ?>)</option>
              <option value="company">Company-Wide (All MWA Staff)</option>
              <?php if (is_executive($currentUser) || is_system_admin($currentUser)): ?>
                <option value="restricted">Restricted (Executive &amp; System Admin)</option>
              <?php endif; ?>
            </select>
          </div>
          <?php if (is_executive($currentUser) || is_system_admin($currentUser)): ?>
            <div class="form-group">
              <label for="doc_dept">Department (when scoped to department)</label>
              <select id="doc_dept" name="department_id">
                <?php foreach ($departments as $d): ?>
                  <option value="<?php echo (int)$d['id']; ?>" <?php echo (int)$currentUser['department_id'] === (int)$d['id'] ? 'selected' : ''; ?>><?php echo e($d['name']); ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          <?php endif; ?>
          <div class="form-group">
            <label for="doc_file">Select File</label>
            <input type="file" id="doc_file" name="document_file" required>
            <span class="field-help">Max <?php echo $maxMb; ?> MB. Allowed: PDF, Word, Excel, PowerPoint, CSV, TXT, PNG, JPG.</span>
          </div>
          <div class="form-group">
            <label for="doc_desc">Notes (optional)</label>
            <textarea id="doc_desc" name="description" style="min-height:68px;"></textarea>
          </div>
          <button type="submit" class="btn btn-primary" style="width:100%;">Upload Document</button>
        </form>
      </div>
    </section>
  <?php endif; ?>
</div>

<?php require PORTAL_ROOT . '/includes/footer.php'; ?>
