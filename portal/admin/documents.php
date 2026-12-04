<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/bootstrap.php';

$currentUser = require_permission('manage_all_documents');
$pdo = mwa_db();

$docStmt = $pdo->prepare(
    'SELECT doc.*, d.name AS dept_name, u.full_name AS uploader_name
     FROM documents doc
     LEFT JOIN departments d ON d.id = doc.department_id
     INNER JOIN users u ON u.id = doc.uploaded_by
     WHERE doc.is_demo = :is_demo
     ORDER BY doc.created_at DESC'
);
$docStmt->execute([':is_demo' => mwa_is_demo_user($currentUser) ? 1 : 0]);
$docs = $docStmt->fetchAll();

$departments = $pdo->query('SELECT id, name FROM departments WHERE is_active = 1 ORDER BY name ASC')->fetchAll();
$maxMb = max(1, min(25, (int)mwa_get_setting('max_upload_mb', '10')));

$pageTitle = 'Document Vault';
$activeNav = 'admin_documents';
$breadcrumbs = [['label' => 'System Admin', 'url' => 'admin/dashboard.php'], ['label' => 'Document Vault']];
require PORTAL_ROOT . '/includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Document Vault Administration</h1>
    <p class="page-subtitle">Manage all protected portal documents, access scopes, and departmental file storage.</p>
  </div>
</div>

<div class="grid-sidebar-split">
  <section class="panel-card">
    <div class="panel-header">
      <h2>Stored Files (<span class="tabular"><?php echo count($docs); ?></span>)</h2>
      <input type="search" placeholder="Search files..." data-table-filter="vaultTable" style="width:200px;">
    </div>
    <div class="panel-body">
      <div class="table-responsive">
        <table class="data-table" id="vaultTable">
          <thead><tr><th>Document</th><th>Category</th><th>Scope</th><th>Uploader</th><th class="num">Size</th><th class="num">Actions</th></tr></thead>
          <tbody>
            <?php if (empty($docs)): ?>
              <tr><td colspan="6"><div class="empty-state"><strong>Document vault is empty</strong></div></td></tr>
            <?php else: ?>
              <?php foreach ($docs as $doc): ?>
                <tr data-search="<?php echo e($doc['title'] . ' ' . $doc['original_filename'] . ' ' . $doc['category'] . ' ' . $doc['uploader_name']); ?>">
                  <td><strong><?php echo e($doc['title']); ?></strong><div class="mono" style="color:var(--text-muted);"><?php echo e($doc['original_filename']); ?></div></td>
                  <td><?php echo e($doc['category']); ?></td>
                  <td><?php echo e(ucfirst($doc['visibility']) . (!empty($doc['dept_name']) ? ' (' . $doc['dept_name'] . ')' : '')); ?></td>
                  <td><?php echo e($doc['uploader_name']); ?></td>
                  <td class="num tabular"><?php echo e(format_bytes((int)$doc['file_size'])); ?></td>
                  <td class="num">
                    <div style="display:inline-flex;gap:6px;">
                      <a class="btn btn-secondary btn-sm" href="<?php echo e(portal_url('download.php?id=' . (int)$doc['id'])); ?>">Download</a>
                      <form method="post" action="<?php echo e(portal_url('actions/document_action.php')); ?>" data-confirm="Delete this file permanently?" style="margin:0;">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="document_id" value="<?php echo (int)$doc['id']; ?>">
                        <input type="hidden" name="redirect_to" value="admin/documents.php">
                        <button type="submit" class="btn btn-secondary btn-sm">Delete</button>
                      </form>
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

  <section class="panel-card">
    <div class="panel-header"><h2>Upload Protected File</h2></div>
    <div class="panel-body">
      <form method="post" action="<?php echo e(portal_url('actions/document_action.php')); ?>" enctype="multipart/form-data">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="upload">
        <input type="hidden" name="redirect_to" value="admin/documents.php">
        <div class="form-group">
          <label for="ad_title">Title</label>
          <input type="text" id="ad_title" name="title" required>
        </div>
        <div class="form-group">
          <label for="ad_cat">Category</label>
          <select id="ad_cat" name="category">
            <option value="Policy">Policy</option>
            <option value="Executive Report">Executive Report</option>
            <option value="Audit Working Paper">Audit Working Paper</option>
            <option value="Tax Compliance">Tax Compliance</option>
            <option value="IT Documentation">IT Documentation</option>
            <option value="Marketing Resource">Marketing Resource</option>
            <option value="General">General</option>
          </select>
        </div>
        <div class="form-group">
          <label for="ad_vis">Visibility</label>
          <select id="ad_vis" name="visibility">
            <option value="company">Company-Wide</option>
            <option value="department">Departmental</option>
            <option value="restricted">Restricted (Executive &amp; Admin Only)</option>
          </select>
        </div>
        <div class="form-group">
          <label for="ad_dept">Department (if departmental)</label>
          <select id="ad_dept" name="department_id">
            <option value="">None / Global</option>
            <?php foreach ($departments as $d): ?>
              <option value="<?php echo (int)$d['id']; ?>"><?php echo e($d['name']); ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label for="ad_file">File (Max <?php echo $maxMb; ?> MB)</label>
          <input type="file" id="ad_file" name="document_file" required>
        </div>
        <button type="submit" class="btn btn-primary" style="width:100%;">Upload to Vault</button>
      </form>
    </div>
  </section>
</div>

<?php require PORTAL_ROOT . '/includes/footer.php'; ?>
