<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/bootstrap.php';

$allowForced = isset($_GET['force_password']) || ($_POST['action'] ?? '') === 'change_password';
$currentUser = require_login($allowForced);
$pdo = mwa_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf('employee/profile.php');
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'update_profile') {
        $fullName  = trim((string)($_POST['full_name'] ?? ''));
        $phone     = trim((string)($_POST['phone'] ?? ''));
        $extension = trim((string)($_POST['office_extension'] ?? ''));

        if ($fullName === '' || strlen($fullName) < 2) {
            set_flash('error', 'Full name cannot be empty.');
            redirect('employee/profile.php');
        }

        $upd = $pdo->prepare(
            'UPDATE users SET full_name = :name, phone = :phone, office_extension = :ext, updated_at = UTC_TIMESTAMP() WHERE id = :id'
        );
        $upd->execute([
            ':name'  => substr($fullName, 0, 150),
            ':phone' => $phone !== '' ? substr($phone, 0, 40) : null,
            ':ext'   => $extension !== '' ? substr($extension, 0, 20) : null,
            ':id'    => (int)$currentUser['id'],
        ]);

        log_activity((int)$currentUser['id'], 'profile_updated', 'user', (int)$currentUser['id'], 'Updated own profile contact details');
        set_flash('success', 'Profile information updated.');
        redirect('employee/profile.php');
    }

    if ($action === 'change_password') {
        $currentPw = (string)($_POST['current_password'] ?? '');
        $newPw     = (string)($_POST['new_password'] ?? '');
        $confirmPw = (string)($_POST['confirm_password'] ?? '');

        $stmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => (int)$currentUser['id']]);
        $row = $stmt->fetch();

        if (!$row || empty($row['password_hash']) || !password_verify($currentPw, (string)$row['password_hash'])) {
            set_flash('error', 'Your current password is incorrect.');
            redirect('employee/profile.php');
        }
        if ($newPw !== $confirmPw) {
            set_flash('error', 'New password confirmation does not match.');
            redirect('employee/profile.php');
        }
        $pwErr = validate_password_strength($newPw);
        if ($pwErr !== null) {
            set_flash('error', $pwErr);
            redirect('employee/profile.php');
        }
        if (password_verify($newPw, (string)$row['password_hash'])) {
            set_flash('error', 'Your new password must differ from your current password.');
            redirect('employee/profile.php');
        }

        $newHash = password_hash($newPw, PASSWORD_DEFAULT);
        $pdo->prepare('UPDATE users SET password_hash = :hash, must_change_password = 0, updated_at = UTC_TIMESTAMP() WHERE id = :id')
            ->execute([':hash' => $newHash, ':id' => (int)$currentUser['id']]);

        session_regenerate_id(true);
        log_activity((int)$currentUser['id'], 'password_changed', 'user', (int)$currentUser['id'], 'Changed personal password');
        set_flash('success', 'Your password has been updated securely.');
        redirect('employee/profile.php');
    }
}

$myTicketsStmt = $pdo->prepare('SELECT * FROM support_tickets WHERE requester_id = :uid ORDER BY created_at DESC LIMIT 8');
$myTicketsStmt->execute([':uid' => (int)$currentUser['id']]);
$myTickets = $myTicketsStmt->fetchAll();

$pageTitle = 'My Profile & Security';
$activeNav = 'profile';
$breadcrumbs = [['label' => 'Profile & Password']];
require PORTAL_ROOT . '/includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">My Profile &amp; Account Security</h1>
    <p class="page-subtitle">Manage your MWA contact details, personal password, and IT support requests.</p>
  </div>
</div>

<div class="grid-2">
  <section class="panel-card">
    <div class="panel-header">
      <h2>Employee Profile</h2>
      <span class="status-text tone-success"><span class="status-marker"></span>Active Account</span>
    </div>
    <div class="panel-body">
      <form method="post" action="<?php echo e(portal_url('employee/profile.php')); ?>">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="update_profile">
        <div class="form-grid">
          <div class="form-group full">
            <label for="prof_name">Full Name</label>
            <input type="text" id="prof_name" name="full_name" required value="<?php echo e($currentUser['full_name']); ?>">
          </div>
          <div class="form-group full">
            <label>Corporate Email (Managed by System Admin)</label>
            <input type="email" value="<?php echo e($currentUser['email']); ?>" disabled>
          </div>
          <div class="form-group">
            <label>Role</label>
            <input type="text" value="<?php echo e($currentUser['role_name']); ?>" disabled>
          </div>
          <div class="form-group">
            <label>Department</label>
            <input type="text" value="<?php echo e($currentUser['department_name']); ?>" disabled>
          </div>
          <div class="form-group">
            <label for="prof_phone">Direct Phone</label>
            <input type="text" id="prof_phone" name="phone" value="<?php echo e($currentUser['phone'] ?? ''); ?>" placeholder="+254 7XX XXX XXX">
          </div>
          <div class="form-group">
            <label for="prof_ext">Office Extension</label>
            <input type="text" id="prof_ext" name="office_extension" value="<?php echo e($currentUser['office_extension'] ?? ''); ?>" placeholder="e.g. 104">
          </div>
        </div>
        <div style="margin-top:16px;">
          <button type="submit" class="btn btn-primary">Save Contact Details</button>
        </div>
      </form>
    </div>
  </section>

  <section class="panel-card">
    <div class="panel-header">
      <h2>Change Personal Password</h2>
      <span class="mono" style="color:var(--text-muted);">Last login: <?php echo e(format_datetime($currentUser['last_login_at'])); ?></span>
    </div>
    <div class="panel-body">
      <form method="post" action="<?php echo e(portal_url('employee/profile.php')); ?>">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="change_password">
        <div class="form-group">
          <label for="cur_pw">Current Password</label>
          <div class="password-wrap">
            <input type="password" id="cur_pw" name="current_password" required autocomplete="current-password">
            <button type="button" class="password-toggle" data-toggle-password="cur_pw">Show</button>
          </div>
        </div>
        <div class="form-group">
          <label for="new_pw">New Password</label>
          <div class="password-wrap">
            <input type="password" id="new_pw" name="new_password" required minlength="10" autocomplete="new-password">
            <button type="button" class="password-toggle" data-toggle-password="new_pw">Show</button>
          </div>
          <span class="field-help">Minimum 10 characters: uppercase, lowercase, number, and symbol.</span>
        </div>
        <div class="form-group">
          <label for="conf_pw">Confirm New Password</label>
          <div class="password-wrap">
            <input type="password" id="conf_pw" name="confirm_password" required minlength="10" autocomplete="new-password">
            <button type="button" class="password-toggle" data-toggle-password="conf_pw">Show</button>
          </div>
        </div>
        <button type="submit" class="btn btn-primary">Update Password</button>
      </form>
    </div>
  </section>
</div>

<div class="grid-2">
  <section class="panel-card">
    <div class="panel-header"><h2>Submit IT Support Request</h2></div>
    <div class="panel-body">
      <form method="post" action="<?php echo e(portal_url('actions/support_action.php')); ?>">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="create_ticket">
        <input type="hidden" name="redirect_to" value="employee/profile.php">
        <div class="form-grid">
          <div class="form-group full">
            <label for="t_subj">Issue Summary</label>
            <input type="text" id="t_subj" name="subject" required placeholder="e.g. Webmail signature configuration or access issue">
          </div>
          <div class="form-group">
            <label for="t_cat">Category</label>
            <select id="t_cat" name="category">
              <option value="Portal Issue">Portal Issue</option>
              <option value="Email & Webmail">Email &amp; Webmail</option>
              <option value="Account Access">Account Access</option>
              <option value="Hardware & Network">Hardware &amp; Network</option>
              <option value="Security">Security</option>
            </select>
          </div>
          <div class="form-group">
            <label for="t_prio">Priority</label>
            <select id="t_prio" name="priority">
              <option value="Low">Low</option>
              <option value="Medium" selected>Medium</option>
              <option value="High">High</option>
              <option value="Urgent">Urgent</option>
            </select>
          </div>
          <div class="form-group full">
            <label for="t_desc">Details</label>
            <textarea id="t_desc" name="description" required placeholder="Describe the issue clearly for the IT team..."></textarea>
          </div>
        </div>
        <div style="margin-top:14px;">
          <button type="submit" class="btn btn-secondary">Submit Support Ticket</button>
        </div>
      </form>
    </div>
  </section>

  <section class="panel-card">
    <div class="panel-header"><h2>My Support Requests</h2></div>
    <div class="panel-body">
      <?php if (empty($myTickets)): ?>
        <div class="empty-state"><strong>No support tickets submitted</strong>Your submitted IT requests and resolutions will appear here.</div>
      <?php else: ?>
        <div class="table-responsive">
          <table class="data-table">
            <thead>
              <tr><th>Reference</th><th>Subject</th><th>Status</th><th>Updated</th></tr>
            </thead>
            <tbody>
              <?php foreach ($myTickets as $tk): ?>
                <tr>
                  <td class="mono"><?php echo e($tk['ticket_ref']); ?></td>
                  <td>
                    <div style="font-weight:600;"><?php echo e($tk['subject']); ?></div>
                    <?php if (!empty($tk['resolution_notes'])): ?>
                      <div style="font-size:12px;color:var(--text-secondary);">Resolution: <?php echo e($tk['resolution_notes']); ?></div>
                    <?php endif; ?>
                  </td>
                  <td><span class="status-text <?php echo status_tone_class($tk['status']); ?>"><span class="status-marker"></span><?php echo e($tk['status']); ?></span></td>
                  <td class="tabular"><?php echo e(format_datetime($tk['updated_at'])); ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </section>
</div>

<?php require PORTAL_ROOT . '/includes/footer.php'; ?>
