<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/bootstrap.php';

$currentUser = require_permission('manage_settings');
$pdo = mwa_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf('admin/settings.php');
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'save_settings') {
        $pairs = [
            'company_name'            => trim((string)($_POST['company_name'] ?? 'Mwangi Wangondu & Associates')),
            'portal_title'            => trim((string)($_POST['portal_title'] ?? 'MWA Employee & Operations Portal')),
            'session_timeout_minutes' => (string)max(10, min(240, (int)($_POST['session_timeout_minutes'] ?? 45))),
            'max_upload_mb'           => (string)max(1, min(25, (int)($_POST['max_upload_mb'] ?? 10))),
            'smtp_enabled'            => !empty($_POST['smtp_enabled']) ? '1' : '0',
            'smtp_host'               => trim((string)($_POST['smtp_host'] ?? 'das127.truehost.cloud')),
            'smtp_port'               => (string)max(1, min(65535, (int)($_POST['smtp_port'] ?? 587))),
            'smtp_encryption'         => in_array($_POST['smtp_encryption'] ?? 'tls', ['tls', 'ssl', 'none'], true) ? (string)$_POST['smtp_encryption'] : 'tls',
            'smtp_username'           => trim((string)($_POST['smtp_username'] ?? '')),
            'smtp_from_email'         => trim((string)($_POST['smtp_from_email'] ?? 'admin@mwangiwangonduandassociates.co.ke')),
            'smtp_from_name'          => trim((string)($_POST['smtp_from_name'] ?? 'Mwangi Wangondu & Associates Portal')),
        ];

        $upd = $pdo->prepare(
            'INSERT INTO system_settings (setting_key, setting_value, is_sensitive, updated_by, updated_at)
             VALUES (:k, :v, 0, :uid, UTC_TIMESTAMP())
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by), updated_at = UTC_TIMESTAMP()'
        );

        foreach ($pairs as $k => $v) {
            $upd->execute([':k' => $k, ':v' => $v, ':uid' => (int)$currentUser['id']]);
        }

        // Only replace stored SMTP mailbox password when admin enters a new value
        $newSmtpPass = (string)($_POST['smtp_password'] ?? '');
        if ($newSmtpPass !== '') {
            $updSecret = $pdo->prepare(
                'INSERT INTO system_settings (setting_key, setting_value, is_sensitive, updated_by, updated_at)
                 VALUES (\'smtp_password\', :v, 1, :uid, UTC_TIMESTAMP())
                 ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by), updated_at = UTC_TIMESTAMP()'
            );
            $updSecret->execute([':v' => $newSmtpPass, ':uid' => (int)$currentUser['id']]);
        }

        log_activity((int)$currentUser['id'], 'settings_updated', 'system_settings', null, 'Updated portal and SMTP configuration');
        set_flash('success', 'System and SMTP settings saved.');
        redirect('admin/settings.php');
    }

    if ($action === 'send_test_email') {
        $recipient = trim((string)($_POST['test_recipient'] ?? $currentUser['email']));
        $res = mwa_send_mail(
            $recipient,
            $currentUser['full_name'],
            'MWA Portal SMTP Verification Test',
            '<p>This message confirms that your Mwangi Wangondu &amp; Associates Employee Portal email configuration is operational.</p><p>Sent UTC: ' . e(gmdate('Y-m-d H:i:s')) . '</p>'
        );
        if ($res['ok']) {
            log_activity((int)$currentUser['id'], 'smtp_test_succeeded', 'system_settings', null, 'Test email dispatched to ' . $recipient);
            set_flash('success', 'Test email accepted by mail transport for delivery to ' . $recipient . '.');
        } else {
            log_activity((int)$currentUser['id'], 'smtp_test_failed', 'system_settings', null, 'Test email failed: ' . ($res['error'] ?? 'unknown'));
            set_flash('error', 'Test email failed: ' . ($res['error'] ?? 'Check SMTP settings.'));
        }
        redirect('admin/settings.php');
    }
}

$settings = mwa_get_all_settings();
$hasSmtpPass = !empty($settings['smtp_password']);

$pageTitle = 'System Settings & SMTP';
$activeNav = 'admin_settings';
$breadcrumbs = [['label' => 'System Admin', 'url' => 'admin/dashboard.php'], ['label' => 'System Settings']];
require PORTAL_ROOT . '/includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">System Settings &amp; Truehost SMTP</h1>
    <p class="page-subtitle">Configure firm identity, session security thresholds, upload limits, and Truehost company email delivery.</p>
  </div>
</div>

<div class="grid-sidebar-split">
  <section class="panel-card">
    <div class="panel-header"><h2>Portal &amp; Mail Configuration</h2></div>
    <div class="panel-body">
      <form method="post" action="<?php echo e(portal_url('admin/settings.php')); ?>">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="save_settings">

        <h3 style="margin-top:0;font-size:14px;">General &amp; Security Policy</h3>
        <div class="form-grid">
          <div class="form-group">
            <label for="s_comp">Company Name</label>
            <input type="text" id="s_comp" name="company_name" required value="<?php echo e($settings['company_name'] ?? 'Mwangi Wangondu & Associates'); ?>">
          </div>
          <div class="form-group">
            <label for="s_title">Portal Title</label>
            <input type="text" id="s_title" name="portal_title" required value="<?php echo e($settings['portal_title'] ?? 'MWA Employee & Operations Portal'); ?>">
          </div>
          <div class="form-group">
            <label for="s_sess">Session Idle Timeout (minutes)</label>
            <input type="number" id="s_sess" name="session_timeout_minutes" min="10" max="240" value="<?php echo e($settings['session_timeout_minutes'] ?? '45'); ?>">
          </div>
          <div class="form-group">
            <label for="s_up">Max Document Upload Size (MB)</label>
            <input type="number" id="s_up" name="max_upload_mb" min="1" max="25" value="<?php echo e($settings['max_upload_mb'] ?? '10'); ?>">
          </div>
        </div>

        <hr style="border:0;border-top:1px solid var(--border);margin:20px 0;">
        <h3 style="margin-top:0;font-size:14px;">Outgoing Email (Truehost SMTP — DAS127 Reference)</h3>
        <p class="field-help" style="margin-top:0;">Create the corporate mailbox in cPanel &rarr; Email Accounts first, then verify SMTP host/port inside Connect Devices (recommended: <code>das127.truehost.cloud</code>, port <code>587</code>, TLS).</p>

        <label class="checkbox-row">
          <input type="checkbox" name="smtp_enabled" value="1" <?php echo ($settings['smtp_enabled'] ?? '0') === '1' ? 'checked' : ''; ?>>
          <span>Use authenticated SMTP (recommended over PHP <code>mail()</code> fallback)</span>
        </label>

        <div class="form-grid">
          <div class="form-group">
            <label for="smtp_host">SMTP Server / Host</label>
            <input type="text" id="smtp_host" name="smtp_host" value="<?php echo e($settings['smtp_host'] ?? 'das127.truehost.cloud'); ?>">
          </div>
          <div class="form-group">
            <label for="smtp_port">SMTP Port</label>
            <input type="number" id="smtp_port" name="smtp_port" value="<?php echo e($settings['smtp_port'] ?? '587'); ?>">
          </div>
          <div class="form-group">
            <label for="smtp_enc">Encryption</label>
            <select id="smtp_enc" name="smtp_encryption">
              <option value="tls" <?php echo ($settings['smtp_encryption'] ?? 'tls') === 'tls' ? 'selected' : ''; ?>>TLS / STARTTLS (Port 587)</option>
              <option value="ssl" <?php echo ($settings['smtp_encryption'] ?? '') === 'ssl' ? 'selected' : ''; ?>>SSL (Port 465)</option>
              <option value="none" <?php echo ($settings['smtp_encryption'] ?? '') === 'none' ? 'selected' : ''; ?>>None</option>
            </select>
          </div>
          <div class="form-group">
            <label for="smtp_user">SMTP Username (Full Company Email)</label>
            <input type="email" id="smtp_user" name="smtp_username" value="<?php echo e($settings['smtp_username'] ?? ''); ?>" placeholder="admin@mwangiwangonduandassociates.co.ke">
          </div>
          <div class="form-group">
            <label for="smtp_pass">SMTP Mailbox Password</label>
            <div class="password-wrap">
              <input type="password" id="smtp_pass" name="smtp_password" autocomplete="new-password" placeholder="<?php echo $hasSmtpPass ? 'Configured (leave blank to keep unchanged)' : 'Enter mailbox password'; ?>">
              <button type="button" class="password-toggle" data-toggle-password="smtp_pass">Show</button>
            </div>
          </div>
          <div class="form-group">
            <label for="smtp_from">From Email Address</label>
            <input type="email" id="smtp_from" name="smtp_from_email" value="<?php echo e($settings['smtp_from_email'] ?? 'admin@mwangiwangonduandassociates.co.ke'); ?>">
          </div>
          <div class="form-group full">
            <label for="smtp_fname">From Display Name</label>
            <input type="text" id="smtp_fname" name="smtp_from_name" value="<?php echo e($settings['smtp_from_name'] ?? 'Mwangi Wangondu & Associates Portal'); ?>">
          </div>
        </div>

        <div style="margin-top:16px;">
          <button type="submit" class="btn btn-primary">Save Settings</button>
        </div>
      </form>
    </div>
  </section>

  <section class="panel-card">
    <div class="panel-header"><h2>Verify Email Delivery</h2></div>
    <div class="panel-body">
      <p class="field-help" style="margin-top:0;">After saving your mailbox credentials, dispatch a live test email to verify TLS handshake, SPF/DKIM delivery, and inbox placement.</p>
      <form method="post" action="<?php echo e(portal_url('admin/settings.php')); ?>">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="send_test_email">
        <div class="form-group">
          <label for="test_rcpt">Test Recipient Email</label>
          <input type="email" id="test_rcpt" name="test_recipient" required value="<?php echo e($currentUser['email']); ?>">
        </div>
        <button type="submit" class="btn btn-secondary" style="width:100%;">Send Test Email</button>
      </form>

      <hr style="border:0;border-top:1px solid var(--border);margin:18px 0;">
      <div style="font-size:12.5px;color:var(--text-secondary);">
        <div><strong>Storage Path:</strong></div>
        <div class="mono" style="word-break:break-all;margin:4px 0 10px;"><?php echo e(PORTAL_STORAGE_PATH); ?></div>
        <div><strong>Database Config Source:</strong></div>
        <div class="mono" style="word-break:break-all;margin:4px 0 10px;"><?php echo e(mwa_db_config_path() ?: 'Not configured'); ?></div>
        <div><strong>Installer Hygiene:</strong></div>
        <div style="margin:4px 0 10px;">
          <?php if (is_file(PORTAL_ROOT . '/setup.php')): ?>
            <span class="status-text tone-warning"><span class="status-marker"></span><code>setup.php</code> present (locked by <code>.installed</code>; delete file in File Manager)</span>
          <?php else: ?>
            <span class="status-text tone-success"><span class="status-marker"></span><code>setup.php</code> removed</span>
          <?php endif; ?>
        </div>
        <div class="field-help" style="margin:0;">Note: Employee portal accounts operate in MySQL independently of cPanel mailbox limits. One primary SMTP mailbox (such as <code>admin@mwangiwangonduandassociates.co.ke</code>) can dispatch notifications for all staff, or admins can share one-time activation links directly from Manage Employees.</div>
      </div>
    </div>
  </section>
</div>

<?php require PORTAL_ROOT . '/includes/footer.php'; ?>
