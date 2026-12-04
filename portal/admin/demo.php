<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/bootstrap.php';
require_once PORTAL_ROOT . '/includes/demo_seed.php';

$currentUser = require_roles(['system_admin']);
$pdo = mwa_db();
mwa_ensure_demo_columns($pdo);

$demoModeEnabled = mwa_is_demo_mode();
$issuedCredentials = [];
$purgeSummary = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf('admin/demo.php');
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'purge_demo') {
        $purgeSummary = mwa_purge_demo_environment($pdo, (int)$currentUser['id']);
        set_flash('success', 'All isolated demo accounts and [SAMPLE] records have been purged.');
    } elseif ($action === 'provision_links' || $action === 'provision_temp_passwords') {
        if (!$demoModeEnabled) {
            set_flash('error', 'Demo Mode is disabled in config/app.php. Set \'demo_mode\' => true before provisioning test accounts.');
            redirect('admin/demo.php');
        }
        $mode = $action === 'provision_temp_passwords' ? 'temp_passwords' : 'activation_links';
        $issuedCredentials = mwa_provision_demo_environment($pdo, (int)$currentUser['id'], $mode);
        set_flash('success', 'Isolated demo environment provisioned (' . count($issuedCredentials) . ' demo accounts). Copy the one-time credentials below.');
    }
}

$demoUsersCount = (int)($pdo->query("SELECT COUNT(*) AS c FROM users WHERE is_demo = 1 OR LOWER(email) LIKE '%.demo@mwangiwangonduandassociates.co.ke'")->fetch()['c'] ?? 0);
$demoTasksCount = (int)($pdo->query('SELECT COUNT(*) AS c FROM tasks WHERE is_demo = 1')->fetch()['c'] ?? 0);
$demoDocsCount  = (int)($pdo->query('SELECT COUNT(*) AS c FROM documents WHERE is_demo = 1')->fetch()['c'] ?? 0);

$pageTitle = 'Demo & Test Environment';
$activeNav = 'admin_demo';
$breadcrumbs = [['label' => 'System Admin', 'url' => 'admin/dashboard.php'], ['label' => 'Demo Environment']];
require PORTAL_ROOT . '/includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Opt-In Demo &amp; Test Environment</h1>
    <p class="page-subtitle">Provision isolated <code>.demo@mwangiwangonduandassociates.co.ke</code> accounts and <code>[SAMPLE]</code> records safely, or purge them before production launch.</p>
  </div>
</div>

<?php if (!$demoModeEnabled): ?>
  <div class="alert alert-info">
    <div>
      <strong>Demo Mode is DISABLED (Production Default)</strong> — Set <code>'demo_mode' =&gt; true</code> inside <code>config/app.php</code> (or outside webroot in <code>mwa_portal_config/app.php</code>) only on a staging instance if you want to generate <code>.demo@</code> accounts.
    </div>
  </div>
<?php endif; ?>

<?php if (!empty($issuedCredentials)): ?>
  <section class="panel-card" style="border-color:#f59e0b;">
    <div class="panel-header" style="background:#fffbeb;">
      <h2>Generated Demo Credentials (Displayed Once — Runtime Random)</h2>
    </div>
    <div class="panel-body">
      <p class="field-help" style="margin-top:0;">These credentials are generated randomly at runtime and are never stored in plaintext. Save them for this test session or re-run provisioning to rotate them.</p>
      <div class="table-responsive">
        <table class="data-table">
          <thead><tr><th>Role</th><th>Email</th><th>Mode</th><th>Temporary Credential / Activation Link</th></tr></thead>
          <tbody>
            <?php foreach ($issuedCredentials as $item): ?>
              <tr>
                <td><strong><?php echo e($item['name']); ?></strong></td>
                <td class="mono"><?php echo e($item['email']); ?></td>
                <td><?php echo e($item['mode']); ?></td>
                <td class="mono" style="word-break:break-all;color:var(--navy);"><?php echo e($item['credential']); ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </section>
<?php endif; ?>

<div class="kpi-grid">
  <div class="kpi-card">
    <div class="kpi-label">Config Flag</div>
    <div class="kpi-value"><?php echo $demoModeEnabled ? 'ENABLED' : 'OFF'; ?></div>
    <div class="kpi-meta">Controlled by <code>config/app.php</code></div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Demo Accounts</div>
    <div class="kpi-value"><?php echo $demoUsersCount; ?></div>
    <div class="kpi-meta"><code>*.demo@mwangiwangonduandassociates.co.ke</code></div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Sample Tasks</div>
    <div class="kpi-value"><?php echo $demoTasksCount; ?></div>
    <div class="kpi-meta">Isolated with <code>is_demo = 1</code></div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Sample Documents</div>
    <div class="kpi-value"><?php echo $demoDocsCount; ?></div>
    <div class="kpi-meta">Blocked from reading production docs</div>
  </div>
</div>

<div class="grid-2">
  <section class="panel-card">
    <div class="panel-header"><h2>Provision or Reset Demo Accounts</h2></div>
    <div class="panel-body">
      <p class="field-help" style="margin-top:0;">Creates or resets all 6 role-aligned demo accounts (<code>admin.demo@</code>, <code>ceo.demo@</code>, <code>audit.demo@</code>, <code>tax.demo@</code>, <code>it.demo@</code>, <code>marketing.demo@</code>) with <code>must_change_password = 1</code> and isolated <code>[SAMPLE]</code> records.</p>
      <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:14px;">
        <form method="post" action="<?php echo e(portal_url('admin/demo.php')); ?>" style="margin:0;">
          <?php echo csrf_field(); ?>
          <input type="hidden" name="action" value="provision_links">
          <button type="submit" class="btn btn-primary" <?php echo !$demoModeEnabled ? 'disabled' : ''; ?>>Generate One-Time Activation Links</button>
        </form>
        <form method="post" action="<?php echo e(portal_url('admin/demo.php')); ?>" style="margin:0;">
          <?php echo csrf_field(); ?>
          <input type="hidden" name="action" value="provision_temp_passwords">
          <button type="submit" class="btn btn-secondary" <?php echo !$demoModeEnabled ? 'disabled' : ''; ?>>Generate Random Temporary Passwords</button>
        </form>
      </div>
    </div>
  </section>

  <section class="panel-card">
    <div class="panel-header"><h2>Clean Up &amp; Disable Before Production</h2></div>
    <div class="panel-body">
      <p class="field-help" style="margin-top:0;">Removes every <code>is_demo = 1</code> task, announcement, ticket, IT asset, demo file upload, and non-current <code>.demo@</code> account without affecting real company data. Afterward set <code>'demo_mode' =&gt; false</code> in <code>config/app.php</code>.</p>
      <form method="post" action="<?php echo e(portal_url('admin/demo.php')); ?>" data-confirm="Purge all demo accounts and [SAMPLE] workspace records permanently?" style="margin-top:14px;">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="purge_demo">
        <button type="submit" class="btn btn-danger">Purge All Demo Accounts &amp; Sample Data</button>
      </form>
    </div>
  </section>
</div>

<?php require PORTAL_ROOT . '/includes/footer.php'; ?>
