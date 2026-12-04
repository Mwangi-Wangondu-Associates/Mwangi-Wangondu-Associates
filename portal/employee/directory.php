<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/bootstrap.php';

$currentUser = require_permission('view_directory');
$pdo = mwa_db();

$deptFilter = (int)($_GET['department_id'] ?? 0);
$depts = $pdo->query('SELECT id, name FROM departments WHERE is_active = 1 ORDER BY name ASC')->fetchAll();

$sql = 'SELECT u.id, u.full_name, u.email, u.job_title, u.phone, u.office_extension, u.status, u.last_login_at,
               r.name AS role_name, d.id AS dept_id, d.name AS department_name
        FROM users u
        INNER JOIN roles r ON r.id = u.role_id
        INNER JOIN departments d ON d.id = u.department_id';
$params = [];
if ($deptFilter > 0) {
    $sql .= ' WHERE u.department_id = :dept_id';
    $params[':dept_id'] = $deptFilter;
}
$sql .= ' ORDER BY d.name ASC, u.full_name ASC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$employees = $stmt->fetchAll();

$pageTitle = 'Employee Directory';
$activeNav = 'directory';
$breadcrumbs = [['label' => 'Employee Directory']];
require PORTAL_ROOT . '/includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Firm Employee Directory</h1>
    <p class="page-subtitle">Official staff roster, departmental assignments, and corporate email contacts at Mwangi Wangondu &amp; Associates.</p>
  </div>
  <?php if (is_system_admin($currentUser)): ?>
    <div class="page-actions">
      <a class="btn btn-primary" href="<?php echo e(portal_url('admin/employees.php')); ?>">Manage Accounts</a>
    </div>
  <?php endif; ?>
</div>

<section class="panel-card">
  <div class="panel-header">
    <h2>Staff Roster (<span class="tabular"><?php echo count($employees); ?></span>)</h2>
    <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
      <form method="get" action="" style="display:flex;gap:8px;align-items:center;">
        <select name="department_id" onchange="this.form.submit()" aria-label="Filter by department" style="width:auto;">
          <option value="0">All Departments</option>
          <?php foreach ($depts as $d): ?>
            <option value="<?php echo (int)$d['id']; ?>" <?php echo $deptFilter === (int)$d['id'] ? 'selected' : ''; ?>><?php echo e($d['name']); ?></option>
          <?php endforeach; ?>
        </select>
      </form>
      <input type="search" placeholder="Filter directory..." data-table-filter="directoryTable" style="width:220px;">
    </div>
  </div>
  <div class="panel-body">
    <div class="table-responsive">
      <table class="data-table" id="directoryTable">
        <thead>
          <tr>
            <th>Employee</th>
            <th>Role / Job Title</th>
            <th>Department</th>
            <th>Corporate Email</th>
            <th>Phone / Ext</th>
            <th>Account Status</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($employees)): ?>
            <tr><td colspan="6"><div class="empty-state"><strong>No employees match this filter</strong></div></td></tr>
          <?php else: ?>
            <?php foreach ($employees as $emp): ?>
              <?php $searchHay = $emp['full_name'] . ' ' . $emp['email'] . ' ' . $emp['department_name'] . ' ' . $emp['job_title']; ?>
              <tr data-search="<?php echo e($searchHay); ?>">
                <td><strong><?php echo e($emp['full_name']); ?></strong></td>
                <td>
                  <div><?php echo e($emp['job_title']); ?></div>
                  <div style="font-size:11.5px;color:var(--text-muted);"><?php echo e($emp['role_name']); ?></div>
                </td>
                <td><?php echo e($emp['department_name']); ?></td>
                <td class="mono"><a href="mailto:<?php echo e($emp['email']); ?>"><?php echo e($emp['email']); ?></a></td>
                <td class="tabular">
                  <?php echo e($emp['phone'] ?: '—'); ?>
                  <?php if (!empty($emp['office_extension'])): ?>
                    <span style="color:var(--text-muted);"> (Ext <?php echo e($emp['office_extension']); ?>)</span>
                  <?php endif; ?>
                </td>
                <td>
                  <?php
                    $label = match ($emp['status']) {
                        'active'             => 'Active',
                        'pending_activation' => 'Pending Activation',
                        default              => 'Inactive',
                    };
                  ?>
                  <span class="status-text <?php echo status_tone_class($emp['status']); ?>"><span class="status-marker"></span><?php echo e($label); ?></span>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</section>

<?php require PORTAL_ROOT . '/includes/footer.php'; ?>
