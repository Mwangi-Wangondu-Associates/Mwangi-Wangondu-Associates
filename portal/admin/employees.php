<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/bootstrap.php';

$currentUser = require_permission('manage_users');
$pdo = mwa_db();

$generatedLink = '';
$generatedEmail = '';
$editId = (int)($_GET['edit'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf('admin/employees.php');
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'create_user') {
        $fullName  = trim((string)($_POST['full_name'] ?? ''));
        $email     = strtolower(trim((string)($_POST['email'] ?? '')));
        $jobTitle  = trim((string)($_POST['job_title'] ?? ''));
        $roleId    = (int)($_POST['role_id'] ?? 0);
        $deptId    = (int)($_POST['department_id'] ?? 0);
        $phone     = trim((string)($_POST['phone'] ?? ''));
        $initMode  = (string)($_POST['onboarding_mode'] ?? 'activation_link');
        $manualPw  = (string)($_POST['initial_password'] ?? '');

        if ($fullName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $roleId <= 0 || $deptId <= 0) {
            set_flash('error', 'Full name, valid corporate email, role, and department are required.');
            redirect('admin/employees.php');
        }

        $dup = $pdo->prepare('SELECT id FROM users WHERE LOWER(email) = :email LIMIT 1');
        $dup->execute([':email' => $email]);
        if ($dup->fetch()) {
            set_flash('error', 'An employee account with that email address already exists.');
            redirect('admin/employees.php');
        }

        $pwHash = null;
        $status = 'pending_activation';
        $mustChange = 1;

        if ($initMode === 'manual_password') {
            $pwErr = validate_password_strength($manualPw);
            if ($pwErr !== null) {
                set_flash('error', $pwErr);
                redirect('admin/employees.php');
            }
            $pwHash = password_hash($manualPw, PASSWORD_DEFAULT);
            $status = 'active';
            $mustChange = 1;
        }

        $ins = $pdo->prepare(
            'INSERT INTO users (role_id, department_id, full_name, email, job_title, phone, password_hash, status, must_change_password, created_at)
             VALUES (:rid, :did, :name, :email, :title, :phone, :hash, :status, :mcp, UTC_TIMESTAMP())'
        );
        $ins->execute([
            ':rid'    => $roleId,
            ':did'    => $deptId,
            ':name'   => substr($fullName, 0, 150),
            ':email'  => substr($email, 0, 190),
            ':title'  => $jobTitle !== '' ? substr($jobTitle, 0, 150) : 'Staff Member',
            ':phone'  => $phone !== '' ? substr($phone, 0, 40) : null,
            ':hash'   => $pwHash,
            ':status' => $status,
            ':mcp'    => $mustChange,
        ]);
        $newUid = (int)$pdo->lastInsertId();

        log_activity((int)$currentUser['id'], 'user_created', 'user', $newUid, 'Created employee account for ' . $email);

        if ($initMode === 'activation_link') {
            $token = issue_account_token($newUid, 'account_activation', 4320);
            $generatedLink = portal_url('activate-account.php?token=' . urlencode($token));
            $generatedEmail = $email;

            $mailRes = mwa_send_mail(
                $email,
                $fullName,
                'Activate Your Mwangi Wangondu & Associates Portal Account',
                '<p>Hello ' . e($fullName) . ',</p><p>Your MWA Employee Portal account is ready. Use the link below within 72 hours to set your personal password:</p><p><a href="' . e($generatedLink) . '">' . e($generatedLink) . '</a></p>'
            );
            set_flash('success', 'Employee created. Activation link generated' . ($mailRes['ok'] ? ' and dispatched via email.' : ' (copy the one-time link shown below).'));
        } else {
            set_flash('success', 'Employee created as active and required to change password on first sign-in.');
            redirect('admin/employees.php');
        }
    } elseif ($action === 'update_user') {
        $uid      = (int)($_POST['user_id'] ?? 0);
        $fullName = trim((string)($_POST['full_name'] ?? ''));
        $jobTitle = trim((string)($_POST['job_title'] ?? ''));
        $roleId   = (int)($_POST['role_id'] ?? 0);
        $deptId   = (int)($_POST['department_id'] ?? 0);
        $phone    = trim((string)($_POST['phone'] ?? ''));
        $ext      = trim((string)($_POST['office_extension'] ?? ''));

        if ($uid <= 0 || $fullName === '' || $roleId <= 0 || $deptId <= 0) {
            set_flash('error', 'Missing required employee details.');
            redirect('admin/employees.php');
        }

        if ($uid === (int)$currentUser['id'] && $roleId !== (int)$currentUser['role_id']) {
            set_flash('error', 'You cannot downgrade or alter your own administrator role.');
            redirect('admin/employees.php');
        }

        $pdo->prepare(
            'UPDATE users SET full_name = :name, job_title = :title, role_id = :rid, department_id = :did, phone = :phone, office_extension = :ext, updated_at = UTC_TIMESTAMP() WHERE id = :id'
        )->execute([
            ':name'  => substr($fullName, 0, 150),
            ':title' => substr($jobTitle, 0, 150),
            ':rid'   => $roleId,
            ':did'   => $deptId,
            ':phone' => $phone !== '' ? substr($phone, 0, 40) : null,
            ':ext'   => $ext !== '' ? substr($ext, 0, 20) : null,
            ':id'    => $uid,
        ]);

        log_activity((int)$currentUser['id'], 'user_updated', 'user', $uid, 'Updated employee profile/role/department for ID #' . $uid);
        set_flash('success', 'Employee record updated.');
        redirect('admin/employees.php');
    } elseif ($action === 'toggle_status') {
        $uid = (int)($_POST['user_id'] ?? 0);
        $newStatus = (string)($_POST['new_status'] ?? '');
        if ($uid === (int)$currentUser['id']) {
            set_flash('error', 'You cannot deactivate your own active administrator account.');
            redirect('admin/employees.php');
        }
        if (!in_array($newStatus, ['active', 'inactive'], true)) {
            redirect('admin/employees.php');
        }
        $chkStmt = $pdo->prepare('SELECT id, status, password_hash FROM users WHERE id = :id LIMIT 1');
        $chkStmt->execute([':id' => $uid]);
        $targetUser = $chkStmt->fetch();
        if (!$targetUser) {
            set_flash('error', 'Employee account not found.');
            redirect('admin/employees.php');
        }
        if ($newStatus === 'active' && empty($targetUser['password_hash'])) {
            set_flash('error', 'Cannot mark this account Active until the employee sets a password. Click "Activation Link" to generate their onboarding link.');
            redirect('admin/employees.php');
        }
        $pdo->prepare('UPDATE users SET status = :st, updated_at = UTC_TIMESTAMP() WHERE id = :id')
            ->execute([':st' => $newStatus, ':id' => $uid]);
        log_activity((int)$currentUser['id'], 'user_status_changed', 'user', $uid, 'Set user #' . $uid . ' status to ' . $newStatus);
        set_flash('success', 'Account status updated to ' . $newStatus . '.');
        redirect('admin/employees.php');
    } elseif ($action === 'issue_link') {
        $uid = (int)($_POST['user_id'] ?? 0);
        $uStmt = $pdo->prepare('SELECT id, full_name, email, status FROM users WHERE id = :id LIMIT 1');
        $uStmt->execute([':id' => $uid]);
        $target = $uStmt->fetch();
        if ($target) {
            $type = $target['status'] === 'pending_activation' ? 'account_activation' : 'password_reset';
            $token = issue_account_token($uid, $type, 1440);
            $endpoint = $type === 'account_activation' ? 'activate-account.php' : 'reset-password.php';
            $generatedLink = portal_url($endpoint . '?token=' . urlencode($token));
            $generatedEmail = (string)$target['email'];

            mwa_send_mail(
                $generatedEmail,
                (string)$target['full_name'],
                'MWA Employee Portal Account Link',
                '<p>Hello ' . e($target['full_name']) . ',</p><p>Use this private link (valid 24 hours) to set your portal password:</p><p><a href="' . e($generatedLink) . '">' . e($generatedLink) . '</a></p>'
            );
            log_activity((int)$currentUser['id'], 'user_token_issued', 'user', $uid, 'Generated ' . $type . ' link for ' . $generatedEmail);
        }
    }
}

$employees = $pdo->query(
    'SELECT u.id, u.role_id, u.department_id, u.full_name, u.email, u.job_title,
            u.phone, u.office_extension, u.status, u.must_change_password,
            u.last_login_at, u.created_at,
            (u.password_hash IS NOT NULL) AS has_password,
            r.name AS role_name, d.name AS dept_name
     FROM users u
     INNER JOIN roles r ON r.id = u.role_id
     INNER JOIN departments d ON d.id = u.department_id
     ORDER BY u.id ASC'
)->fetchAll();

$roles = $pdo->query('SELECT id, name FROM roles ORDER BY id ASC')->fetchAll();
$departments = $pdo->query('SELECT id, name FROM departments WHERE is_active = 1 ORDER BY name ASC')->fetchAll();

$editUser = null;
if ($editId > 0) {
    foreach ($employees as $emp) {
        if ((int)$emp['id'] === $editId) {
            $editUser = $emp;
            break;
        }
    }
}

$pageTitle = 'Manage Employees';
$activeNav = 'admin_employees';
$breadcrumbs = [['label' => 'System Admin', 'url' => 'admin/dashboard.php'], ['label' => 'Manage Employees']];
require PORTAL_ROOT . '/includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Employee Account Management</h1>
    <p class="page-subtitle">Provision MWA staff accounts, assign roles/departments, issue one-time activation links, and control access.</p>
  </div>
</div>

<?php if ($generatedLink !== ''): ?>
  <div class="alert alert-success" style="display:block;">
    <div><strong>One-time account link generated for <?php echo e($generatedEmail); ?></strong> (Copy &amp; deliver securely if email is not yet active):</div>
    <div class="mono" style="word-break:break-all;margin-top:6px;"><?php echo e($generatedLink); ?></div>
  </div>
<?php endif; ?>

<?php if ($editUser): ?>
  <section class="panel-card">
    <div class="panel-header">
      <h2>Edit Employee: <?php echo e($editUser['full_name']); ?></h2>
      <a class="btn btn-secondary btn-sm" href="<?php echo e(portal_url('admin/employees.php')); ?>">Cancel Edit</a>
    </div>
    <div class="panel-body">
      <form method="post" action="<?php echo e(portal_url('admin/employees.php')); ?>">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="update_user">
        <input type="hidden" name="user_id" value="<?php echo (int)$editUser['id']; ?>">
        <div class="form-grid">
          <div class="form-group">
            <label for="ed_name">Full Name</label>
            <input type="text" id="ed_name" name="full_name" required value="<?php echo e($editUser['full_name']); ?>">
          </div>
          <div class="form-group">
            <label for="ed_title">Job Title</label>
            <input type="text" id="ed_title" name="job_title" required value="<?php echo e($editUser['job_title']); ?>">
          </div>
          <div class="form-group">
            <label for="ed_role">Role</label>
            <select id="ed_role" name="role_id">
              <?php foreach ($roles as $r): ?>
                <option value="<?php echo (int)$r['id']; ?>" <?php echo (int)$editUser['role_id'] === (int)$r['id'] ? 'selected' : ''; ?>><?php echo e($r['name']); ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label for="ed_dept">Department</label>
            <select id="ed_dept" name="department_id">
              <?php foreach ($departments as $d): ?>
                <option value="<?php echo (int)$d['id']; ?>" <?php echo (int)$editUser['department_id'] === (int)$d['id'] ? 'selected' : ''; ?>><?php echo e($d['name']); ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label for="ed_phone">Phone</label>
            <input type="text" id="ed_phone" name="phone" value="<?php echo e($editUser['phone'] ?? ''); ?>">
          </div>
          <div class="form-group">
            <label for="ed_ext">Office Extension</label>
            <input type="text" id="ed_ext" name="office_extension" value="<?php echo e($editUser['office_extension'] ?? ''); ?>">
          </div>
        </div>
        <div style="margin-top:14px;">
          <button type="submit" class="btn btn-primary">Save Employee Changes</button>
        </div>
      </form>
    </div>
  </section>
<?php endif; ?>

<div class="grid-sidebar-split">
  <section class="panel-card">
    <div class="panel-header">
      <h2>Staff Accounts (<span class="tabular"><?php echo count($employees); ?></span>)</h2>
      <input type="search" placeholder="Filter staff..." data-table-filter="adminUsersTable" style="width:200px;">
    </div>
    <div class="panel-body">
      <div class="table-responsive">
        <table class="data-table" id="adminUsersTable">
          <thead>
            <tr><th>Employee</th><th>Role / Dept</th><th>Status</th><th>Last Login</th><th class="num">Actions</th></tr>
          </thead>
          <tbody>
            <?php foreach ($employees as $emp): ?>
              <tr data-search="<?php echo e($emp['full_name'] . ' ' . $emp['email'] . ' ' . $emp['role_name'] . ' ' . $emp['dept_name']); ?>">
                <td>
                  <div><strong><?php echo e($emp['full_name']); ?></strong></div>
                  <div class="mono" style="color:var(--text-muted);"><?php echo e($emp['email']); ?></div>
                </td>
                <td>
                  <div><?php echo e($emp['role_name']); ?></div>
                  <div style="font-size:11.5px;color:var(--text-muted);"><?php echo e($emp['dept_name']); ?></div>
                </td>
                <td>
                  <span class="status-text <?php echo status_tone_class($emp['status']); ?>"><span class="status-marker"></span><?php echo e($emp['status'] === 'pending_activation' ? 'Pending' : ucfirst($emp['status'])); ?></span>
                </td>
                <td class="tabular"><?php echo e(format_datetime($emp['last_login_at'])); ?></td>
                <td class="num">
                  <div style="display:inline-flex;gap:6px;flex-wrap:wrap;justify-content:flex-end;">
                    <a class="btn btn-secondary btn-sm" href="<?php echo e(portal_url('admin/employees.php?edit=' . (int)$emp['id'])); ?>">Edit</a>
                    <form method="post" action="<?php echo e(portal_url('admin/employees.php')); ?>" style="margin:0;">
                      <?php echo csrf_field(); ?>
                      <input type="hidden" name="action" value="issue_link">
                      <input type="hidden" name="user_id" value="<?php echo (int)$emp['id']; ?>">
                      <button type="submit" class="btn btn-secondary btn-sm"><?php echo !empty($emp['has_password']) ? 'Reset Link' : 'Activation Link'; ?></button>
                    </form>
                    <?php if ((int)$emp['id'] !== (int)$currentUser['id']): ?>
                      <?php if ($emp['status'] === 'active' || !empty($emp['has_password'])): ?>
                        <form method="post" action="<?php echo e(portal_url('admin/employees.php')); ?>" style="margin:0;">
                          <?php echo csrf_field(); ?>
                          <input type="hidden" name="action" value="toggle_status">
                          <input type="hidden" name="user_id" value="<?php echo (int)$emp['id']; ?>">
                          <input type="hidden" name="new_status" value="<?php echo $emp['status'] === 'active' ? 'inactive' : 'active'; ?>">
                          <button type="submit" class="btn btn-secondary btn-sm"><?php echo $emp['status'] === 'active' ? 'Deactivate' : 'Activate'; ?></button>
                        </form>
                      <?php endif; ?>
                    <?php endif; ?>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </section>

  <section class="panel-card">
    <div class="panel-header"><h2>Add New Employee</h2></div>
    <div class="panel-body">
      <form method="post" action="<?php echo e(portal_url('admin/employees.php')); ?>">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="create_user">
        <div class="form-group">
          <label for="nu_name">Full Name</label>
          <input type="text" id="nu_name" name="full_name" required>
        </div>
        <div class="form-group">
          <label for="nu_email">Company Email</label>
          <input type="email" id="nu_email" name="email" required placeholder="staff@mwangiwangonduandassociates.co.ke">
        </div>
        <div class="form-grid">
          <div class="form-group">
            <label for="nu_role">Role</label>
            <select id="nu_role" name="role_id" required>
              <?php foreach ($roles as $r): ?>
                <option value="<?php echo (int)$r['id']; ?>"><?php echo e($r['name']); ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label for="nu_dept">Department</label>
            <select id="nu_dept" name="department_id" required>
              <?php foreach ($departments as $d): ?>
                <option value="<?php echo (int)$d['id']; ?>"><?php echo e($d['name']); ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label for="nu_title">Job Title</label>
            <input type="text" id="nu_title" name="job_title" required placeholder="e.g. Junior Associate">
          </div>
          <div class="form-group">
            <label for="nu_phone">Phone (optional)</label>
            <input type="text" id="nu_phone" name="phone">
          </div>
        </div>
        <div class="form-group" style="margin-top:12px;">
          <label for="nu_mode">Credential Onboarding</label>
          <select id="nu_mode" name="onboarding_mode">
            <option value="activation_link" selected>Generate one-time activation link (Recommended)</option>
            <option value="manual_password">Set strong initial password (Force change at login)</option>
          </select>
        </div>
        <div class="form-group">
          <label for="nu_pw">Initial Password (only if manual selected)</label>
          <div class="password-wrap">
            <input type="password" id="nu_pw" name="initial_password" autocomplete="new-password">
            <button type="button" class="password-toggle" data-toggle-password="nu_pw">Show</button>
          </div>
        </div>
        <button type="submit" class="btn btn-primary" style="width:100%;">Create Employee Account</button>
      </form>
    </div>
  </section>
</div>

<?php require PORTAL_ROOT . '/includes/footer.php'; ?>
