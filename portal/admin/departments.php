<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/bootstrap.php';

$currentUser = require_permission('manage_departments');
$pdo = mwa_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf('admin/departments.php');
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'create_dept') {
        $name = trim((string)($_POST['name'] ?? ''));
        $desc = trim((string)($_POST['description'] ?? ''));
        $head = !empty($_POST['head_user_id']) ? (int)$_POST['head_user_id'] : null;

        if ($name === '') {
            set_flash('error', 'Department name is required.');
            redirect('admin/departments.php');
        }

        $slug = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '-', $name), '-'));
        try {
            $ins = $pdo->prepare('INSERT INTO departments (slug, name, description, head_user_id, is_active, created_at) VALUES (:slug, :name, :desc, :head, 1, UTC_TIMESTAMP())');
            $ins->execute([
                ':slug' => substr($slug, 0, 50),
                ':name' => substr($name, 0, 120),
                ':desc' => $desc !== '' ? $desc : null,
                ':head' => $head,
            ]);
            log_activity((int)$currentUser['id'], 'department_created', 'department', (int)$pdo->lastInsertId(), 'Created department: ' . $name);
            set_flash('success', 'Department created.');
        } catch (Throwable $e) {
            set_flash('error', 'Department already exists or could not be saved.');
        }
        redirect('admin/departments.php');
    }

    if ($action === 'update_dept') {
        $did      = (int)($_POST['department_id'] ?? 0);
        $name     = trim((string)($_POST['name'] ?? ''));
        $desc     = trim((string)($_POST['description'] ?? ''));
        $head     = !empty($_POST['head_user_id']) ? (int)$_POST['head_user_id'] : null;
        $isActive = !empty($_POST['is_active']) ? 1 : 0;

        if ($did > 0 && $name !== '') {
            $pdo->prepare('UPDATE departments SET name = :name, description = :desc, head_user_id = :head, is_active = :act WHERE id = :id')
                ->execute([
                    ':name' => substr($name, 0, 120),
                    ':desc' => $desc !== '' ? $desc : null,
                    ':head' => $head,
                    ':act'  => $isActive,
                    ':id'   => $did,
                ]);
            log_activity((int)$currentUser['id'], 'department_updated', 'department', $did, 'Updated department: ' . $name);
            set_flash('success', 'Department updated.');
        }
        redirect('admin/departments.php');
    }
}

$departments = $pdo->query(
    "SELECT d.*, u.full_name AS head_name,
            (SELECT COUNT(*) FROM users us WHERE us.department_id = d.id AND us.status != 'inactive') AS staff_cnt,
            (SELECT COUNT(*) FROM tasks tk WHERE tk.department_id = d.id AND tk.status != 'Completed') AS open_tasks
     FROM departments d
     LEFT JOIN users u ON u.id = d.head_user_id
     ORDER BY d.name ASC"
)->fetchAll();

$staff = $pdo->query("SELECT id, full_name FROM users WHERE status != 'inactive' ORDER BY full_name ASC")->fetchAll();

$pageTitle = 'Departments';
$activeNav = 'admin_departments';
$breadcrumbs = [['label' => 'System Admin', 'url' => 'admin/dashboard.php'], ['label' => 'Departments']];
require PORTAL_ROOT . '/includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Department Management</h1>
    <p class="page-subtitle">Configure MWA operating divisions, assign department heads, and monitor staffing.</p>
  </div>
</div>

<div class="grid-sidebar-split">
  <section class="panel-card">
    <div class="panel-header"><h2>Firm Departments (<span class="tabular"><?php echo count($departments); ?></span>)</h2></div>
    <div class="panel-body">
      <div class="table-responsive">
        <table class="data-table">
          <thead><tr><th>Department</th><th>Department Lead</th><th class="num">Staff</th><th class="num">Open Tasks</th><th>Status</th><th>Update</th></tr></thead>
          <tbody>
            <?php foreach ($departments as $d): ?>
              <tr>
                <td>
                  <div><strong><?php echo e($d['name']); ?></strong></div>
                  <div style="font-size:11.5px;color:var(--text-muted);"><?php echo e($d['description'] ?: '—'); ?></div>
                </td>
                <td><?php echo e($d['head_name'] ?: 'Unassigned'); ?></td>
                <td class="num tabular"><?php echo (int)$d['staff_cnt']; ?></td>
                <td class="num tabular"><?php echo (int)$d['open_tasks']; ?></td>
                <td>
                  <span class="status-text <?php echo (int)$d['is_active'] === 1 ? 'tone-success' : 'tone-danger'; ?>">
                    <span class="status-marker"></span><?php echo (int)$d['is_active'] === 1 ? 'Active' : 'Inactive'; ?>
                  </span>
                </td>
                <td>
                  <form method="post" action="<?php echo e(portal_url('admin/departments.php')); ?>" style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="update_dept">
                    <input type="hidden" name="department_id" value="<?php echo (int)$d['id']; ?>">
                    <input type="hidden" name="name" value="<?php echo e($d['name']); ?>">
                    <input type="hidden" name="description" value="<?php echo e($d['description'] ?? ''); ?>">
                    <select name="head_user_id" style="width:150px;padding:4px 6px;font-size:12px;">
                      <option value="">No lead</option>
                      <?php foreach ($staff as $st): ?>
                        <option value="<?php echo (int)$st['id']; ?>" <?php echo (int)$d['head_user_id'] === (int)$st['id'] ? 'selected' : ''; ?>><?php echo e($st['full_name']); ?></option>
                      <?php endforeach; ?>
                    </select>
                    <label style="font-size:11.5px;font-weight:500;display:inline-flex;align-items:center;gap:4px;">
                      <input type="checkbox" name="is_active" value="1" <?php echo (int)$d['is_active'] === 1 ? 'checked' : ''; ?> style="width:auto;"> Active
                    </label>
                    <button type="submit" class="btn btn-secondary btn-sm">Save</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </section>

  <section class="panel-card">
    <div class="panel-header"><h2>Add Department</h2></div>
    <div class="panel-body">
      <form method="post" action="<?php echo e(portal_url('admin/departments.php')); ?>">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="create_dept">
        <div class="form-group">
          <label for="dp_name">Department Name</label>
          <input type="text" id="dp_name" name="name" required placeholder="e.g. Corporate Advisory">
        </div>
        <div class="form-group">
          <label for="dp_head">Department Head (optional)</label>
          <select id="dp_head" name="head_user_id">
            <option value="">Assign later</option>
            <?php foreach ($staff as $st): ?>
              <option value="<?php echo (int)$st['id']; ?>"><?php echo e($st['full_name']); ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label for="dp_desc">Mandate / Description</label>
          <textarea id="dp_desc" name="description"></textarea>
        </div>
        <button type="submit" class="btn btn-primary" style="width:100%;">Create Department</button>
      </form>
    </div>
  </section>
</div>

<?php require PORTAL_ROOT . '/includes/footer.php'; ?>
