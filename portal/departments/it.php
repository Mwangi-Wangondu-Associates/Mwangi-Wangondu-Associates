<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/bootstrap.php';

$currentUser = require_permission('view_it_workspace');
$pdo = mwa_db();

// IT Admin / System Admin can issue one-time reset links for non-sysadmin employees when assisting account lockouts
$generatedLink = '';
$generatedUserEmail = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'issue_staff_reset') {
    require_valid_csrf('departments/it.php');
    if (!has_permission($currentUser, 'assist_user_accounts') && !is_system_admin($currentUser)) {
        set_flash('error', 'You do not have permission to issue account recovery links.');
        redirect('departments/it.php');
    }

    $targetId = (int)($_POST['target_user_id'] ?? 0);
    $uStmt = $pdo->prepare(
        'SELECT u.id, u.full_name, u.email, u.status, r.is_system_admin
         FROM users u INNER JOIN roles r ON r.id = u.role_id WHERE u.id = :id LIMIT 1'
    );
    $uStmt->execute([':id' => $targetId]);
    $targetUser = $uStmt->fetch();

    if (!$targetUser) {
        set_flash('error', 'Employee account not found.');
        redirect('departments/it.php');
    }
    if ((int)$targetUser['is_system_admin'] === 1 && !is_system_admin($currentUser)) {
        set_flash('error', 'IT Administrators cannot reset System Administrator credentials.');
        redirect('departments/it.php');
    }

    $tokenType = $targetUser['status'] === 'pending_activation' ? 'account_activation' : 'password_reset';
    $token = issue_account_token((int)$targetUser['id'], $tokenType, 1440);
    $endpoint = $tokenType === 'account_activation' ? 'activate-account.php' : 'reset-password.php';
    $generatedLink = portal_url($endpoint . '?token=' . urlencode($token));
    $generatedUserEmail = (string)$targetUser['email'];

    log_activity((int)$currentUser['id'], 'it_account_assist_link', 'user', (int)$targetUser['id'], 'Issued ' . $tokenType . ' link for ' . $targetUser['email']);
}

$tickets = $pdo->query(
    'SELECT st.*, req.full_name AS requester_name, req.email AS requester_email, d.name AS dept_name
     FROM support_tickets st
     INNER JOIN users req ON req.id = st.requester_id
     INNER JOIN departments d ON d.id = st.department_id
     ORDER BY FIELD(st.status, "Open", "In Progress", "Resolved", "Closed"), st.created_at DESC
     LIMIT 30'
)->fetchAll();

$assets = $pdo->query(
    'SELECT a.*, u.full_name AS assignee_name, d.name AS dept_name
     FROM it_assets a
     LEFT JOIN users u ON u.id = a.assigned_to
     LEFT JOIN departments d ON d.id = a.department_id
     ORDER BY a.status ASC, a.asset_tag ASC'
)->fetchAll();

$assistUsers = $pdo->query(
    'SELECT u.id, u.full_name, u.email, u.status, r.is_system_admin, d.name AS dept_name
     FROM users u
     INNER JOIN roles r ON r.id = u.role_id
     INNER JOIN departments d ON d.id = u.department_id
     WHERE u.status != "inactive"
     ORDER BY u.full_name ASC'
)->fetchAll();

$departments = $pdo->query('SELECT id, name FROM departments WHERE is_active = 1 ORDER BY name ASC')->fetchAll();

$openTickets = 0;
foreach ($tickets as $tk) {
    if (in_array($tk['status'], ['Open', 'In Progress'], true)) {
        $openTickets++;
    }
}

$pageTitle = 'IT Operations Desk';
$activeNav = $currentUser['role_slug'] === 'it_admin' ? 'dashboard' : 'dept_it';
$breadcrumbs = [['label' => 'Departments'], ['label' => 'IT Operations']];
require PORTAL_ROOT . '/includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">IT Systems &amp; Support Operations</h1>
    <p class="page-subtitle">Employee technical support queue, staff account recovery assistance, IT asset register, and infrastructure overview.</p>
  </div>
  <div class="page-actions">
    <a class="btn btn-secondary" href="<?php echo e(portal_url('employee/documents.php?category=IT+Documentation')); ?>">IT Documentation</a>
    <a class="btn btn-primary" href="<?php echo e(portal_url('employee/tasks.php')); ?>">IT Tasks</a>
  </div>
</div>

<?php if ($generatedLink !== ''): ?>
  <div class="alert alert-success" style="display:block;">
    <div><strong>One-time link generated for <?php echo e($generatedUserEmail); ?></strong> (Valid 24 hours; displayed once):</div>
    <div class="mono" style="word-break:break-all;margin-top:6px;"><?php echo e($generatedLink); ?></div>
  </div>
<?php endif; ?>

<div class="kpi-grid">
  <div class="kpi-card">
    <div class="kpi-label">Open Support Tickets</div>
    <div class="kpi-value" style="color:<?php echo $openTickets > 0 ? 'var(--warning)' : 'var(--text-primary)'; ?>;"><?php echo $openTickets; ?></div>
    <div class="kpi-meta"><?php echo count($tickets); ?> recent requests logged</div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Registered IT Assets</div>
    <div class="kpi-value"><?php echo count($assets); ?></div>
    <div class="kpi-meta">Workstations, licenses &amp; domain assets</div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">PHP Runtime</div>
    <div class="kpi-value mono" style="font-size:20px;"><?php echo e(PHP_VERSION); ?></div>
    <div class="kpi-meta">Shared Linux / cPanel compatible</div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">SMTP Mail Transport</div>
    <div class="kpi-value" style="font-size:18px;"><?php echo mwa_get_setting('smtp_enabled', '0') === '1' ? 'Configured (TLS)' : 'PHP mail() fallback'; ?></div>
    <div class="kpi-meta mono"><?php echo e(mwa_get_setting('smtp_host', 'das127.truehost.cloud')); ?>:<?php echo e(mwa_get_setting('smtp_port', '587')); ?></div>
  </div>
</div>

<section class="panel-card">
  <div class="panel-header"><h2>Employee Support Ticket Queue</h2></div>
  <div class="panel-body">
    <?php if (empty($tickets)): ?>
      <div class="empty-state"><strong>No support tickets in queue</strong>Staff can submit requests from My Profile or IT Operations.</div>
    <?php else: ?>
      <div class="table-responsive">
        <table class="data-table">
          <thead>
            <tr><th>Ref</th><th>Requester</th><th>Subject &amp; Details</th><th>Priority</th><th>Status</th><th>Update Ticket</th></tr>
          </thead>
          <tbody>
            <?php foreach ($tickets as $tk): ?>
              <tr>
                <td class="mono"><?php echo e($tk['ticket_ref']); ?></td>
                <td>
                  <div><strong><?php echo e($tk['requester_name']); ?></strong></div>
                  <div style="font-size:11.5px;color:var(--text-muted);"><?php echo e($tk['dept_name']); ?></div>
                </td>
                <td>
                  <div style="font-weight:600;"><?php echo e($tk['subject']); ?> <span style="font-weight:400;color:var(--text-muted);">(<?php echo e($tk['category']); ?>)</span></div>
                  <div style="font-size:12px;color:var(--text-secondary);"><?php echo e($tk['description']); ?></div>
                </td>
                <td><span class="status-text <?php echo status_tone_class($tk['priority']); ?>"><span class="status-marker"></span><?php echo e($tk['priority']); ?></span></td>
                <td><span class="status-text <?php echo status_tone_class($tk['status']); ?>"><span class="status-marker"></span><?php echo e($tk['status']); ?></span></td>
                <td>
                  <?php if (has_permission($currentUser, 'manage_support_tickets')): ?>
                    <form method="post" action="<?php echo e(portal_url('actions/support_action.php')); ?>" style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;">
                      <?php echo csrf_field(); ?>
                      <input type="hidden" name="action" value="update_ticket">
                      <input type="hidden" name="ticket_id" value="<?php echo (int)$tk['id']; ?>">
                      <input type="hidden" name="redirect_to" value="departments/it.php">
                      <select name="status" style="width:auto;padding:5px 8px;font-size:12px;">
                        <?php foreach (['Open', 'In Progress', 'Resolved', 'Closed'] as $st): ?>
                          <option value="<?php echo e($st); ?>" <?php echo $tk['status'] === $st ? 'selected' : ''; ?>><?php echo e($st); ?></option>
                        <?php endforeach; ?>
                      </select>
                      <input type="text" name="resolution_notes" placeholder="Note..." value="<?php echo e($tk['resolution_notes'] ?? ''); ?>" style="width:140px;padding:5px 8px;font-size:12px;">
                      <button type="submit" class="btn btn-secondary btn-sm">Save</button>
                    </form>
                  <?php else: ?>
                    <span style="color:var(--text-muted);font-size:12px;">Read-only</span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</section>

<div class="grid-2">
  <section class="panel-card">
    <div class="panel-header"><h2>Staff Account Support (Password / Activation Link)</h2></div>
    <div class="panel-body">
      <p class="field-help" style="margin-top:0;">IT Administrators may issue one-time activation or password recovery links for departmental employees without viewing or modifying System Administrator settings.</p>
      <?php if (has_permission($currentUser, 'assist_user_accounts') || is_system_admin($currentUser)): ?>
        <form method="post" action="<?php echo e(portal_url('departments/it.php')); ?>">
          <?php echo csrf_field(); ?>
          <input type="hidden" name="action" value="issue_staff_reset">
          <div class="form-group">
            <label for="assist_uid">Select Employee Account</label>
            <select id="assist_uid" name="target_user_id" required>
              <?php foreach ($assistUsers as $au): ?>
                <?php if ((int)$au['is_system_admin'] === 1 && !is_system_admin($currentUser)) continue; ?>
                <option value="<?php echo (int)$au['id']; ?>">
                  <?php echo e($au['full_name'] . ' (' . $au['email'] . ') — ' . $au['status']); ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <button type="submit" class="btn btn-primary">Generate Secure One-Time Link</button>
        </form>
      <?php endif; ?>
    </div>
  </section>

  <section class="panel-card">
    <div class="panel-header"><h2>Register IT Asset</h2></div>
    <div class="panel-body">
      <?php if (has_permission($currentUser, 'manage_it_assets')): ?>
        <form method="post" action="<?php echo e(portal_url('actions/support_action.php')); ?>">
          <?php echo csrf_field(); ?>
          <input type="hidden" name="action" value="create_asset">
          <input type="hidden" name="redirect_to" value="departments/it.php">
          <div class="form-grid">
            <div class="form-group">
              <label for="ast_tag">Asset Tag</label>
              <input type="text" id="ast_tag" name="asset_tag" required placeholder="MWA-IT-001">
            </div>
            <div class="form-group">
              <label for="ast_type">Type</label>
              <select id="ast_type" name="asset_type">
                <option value="Laptop">Laptop</option>
                <option value="Desktop">Desktop</option>
                <option value="Software License">Software License</option>
                <option value="Server / Domain">Server / Domain</option>
                <option value="Network Device">Network Device</option>
                <option value="Other">Other</option>
              </select>
            </div>
            <div class="form-group full">
              <label for="ast_name">Asset Description</label>
              <input type="text" id="ast_name" name="asset_name" required placeholder="e.g. Audit Senior ThinkPad T14 / Microsoft 365 Seat">
            </div>
            <div class="form-group">
              <label for="ast_dept">Department</label>
              <select id="ast_dept" name="department_id">
                <option value="">Firm Infrastructure</option>
                <?php foreach ($departments as $d): ?>
                  <option value="<?php echo (int)$d['id']; ?>"><?php echo e($d['name']); ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="form-group">
              <label for="ast_serial">Serial / Reference</label>
              <input type="text" id="ast_serial" name="serial_number" placeholder="Optional serial number">
            </div>
          </div>
          <div style="margin-top:14px;">
            <button type="submit" class="btn btn-secondary">Add to IT Asset Register</button>
          </div>
        </form>
      <?php endif; ?>
    </div>
  </section>
</div>

<section class="panel-card">
  <div class="panel-header"><h2>IT Asset Register (<span class="tabular"><?php echo count($assets); ?></span>)</h2></div>
  <div class="panel-body">
    <?php if (empty($assets)): ?>
      <div class="empty-state"><strong>No IT assets recorded yet</strong>Register company workstations, hosting accounts, or licenses above.</div>
    <?php else: ?>
      <div class="table-responsive">
        <table class="data-table">
          <thead><tr><th>Asset Tag</th><th>Description</th><th>Type</th><th>Department</th><th>Serial / Ref</th><th>Status</th></tr></thead>
          <tbody>
            <?php foreach ($assets as $as): ?>
              <tr>
                <td class="mono"><?php echo e($as['asset_tag']); ?></td>
                <td><strong><?php echo e($as['asset_name']); ?></strong></td>
                <td><?php echo e($as['asset_type']); ?></td>
                <td><?php echo e($as['dept_name'] ?: 'Shared Infrastructure'); ?></td>
                <td class="mono"><?php echo e($as['serial_number'] ?: '—'); ?></td>
                <td><span class="status-text <?php echo status_tone_class($as['status']); ?>"><span class="status-marker"></span><?php echo e($as['status']); ?></span></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</section>

<?php require PORTAL_ROOT . '/includes/footer.php'; ?>
