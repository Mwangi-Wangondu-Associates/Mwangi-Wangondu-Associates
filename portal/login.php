<?php
declare(strict_types=1);
require_once __DIR__ . '/config/bootstrap.php';

if (!mwa_is_installed()) {
    redirect('setup.php');
}

$existing = current_user();
if ($existing && $existing['status'] === 'active') {
    redirect(default_dashboard_path($existing));
}

$error = '';
$rememberedEmail = $_COOKIE['mwa_remember_email'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf('login.php');

    $email       = trim((string)($_POST['email'] ?? ''));
    $password    = (string)($_POST['password'] ?? '');
    $remember    = !empty($_POST['remember_email']);

    $result = attempt_login($email, $password, $remember);
    if ($result['ok']) {
        $user = $result['user'];
        if ((int)$user['must_change_password'] === 1) {
            set_flash('warning', 'Please update your personal password before continuing.');
            redirect('employee/profile.php?force_password=1');
        }
        redirect(default_dashboard_path($user));
    } else {
        $error = $result['error'] ?? 'Unable to sign in.';
        $rememberedEmail = $email;
    }
}

$flashes = consume_flash();
$portalTitle = mwa_get_setting('portal_title', 'MWA Employee & Operations Portal');
$isDemoMode = mwa_is_demo_mode();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex, nofollow">
  <title>Employee Portal — <?php echo e($portalTitle); ?></title>
  <link rel="stylesheet" href="<?php echo e(portal_url('assets/css/style.css')); ?>">
</head>
<body class="auth-page">
  <?php if ($isDemoMode): ?>
    <div class="demo-mode-banner auth-demo-banner" role="status">
      <strong>DEMO MODE — NOT PRODUCTION</strong>
      <span>Opt-in test environment active in <code>config/app.php</code>. Use <code>.demo@</code> test accounts only.</span>
    </div>
  <?php endif; ?>

  <div class="auth-card">
    <div class="auth-brand">
      <img src="<?php echo e(portal_url('assets/images/mwa-mark.svg')); ?>" alt="MWA Monogram">
      <div>
        <h1>Mwangi Wangondu &amp; Associates</h1>
        <p>Certified Public Accountants (K)</p>
      </div>
    </div>

    <h2 class="auth-title">Employee Portal</h2>
    <p class="auth-desc">Authorized personnel only. Sign in with your MWA company email and personal password.</p>

    <?php foreach ($flashes as $f): ?>
      <div class="alert alert-<?php echo e($f['type'] === 'error' ? 'error' : ($f['type'] === 'warning' ? 'warning' : ($f['type'] === 'success' ? 'success' : 'info'))); ?>">
        <span><?php echo e($f['message']); ?></span>
      </div>
    <?php endforeach; ?>

    <?php if ($error !== ''): ?>
      <div class="alert alert-error" role="alert">
        <span><?php echo e($error); ?></span>
      </div>
    <?php endif; ?>

    <div class="alert alert-error" id="authClientError" role="alert" style="display:none;">
      <span id="authClientErrorMsg"></span>
    </div>

    <form method="post" action="<?php echo e(portal_url('login.php')); ?>" data-auth-form="login" novalidate>
      <?php echo csrf_field(); ?>
      <div class="form-group">
        <label for="email">Company Email</label>
        <input type="email" id="email" name="email" required autocomplete="username" placeholder="name@mwangiwangonduandassociates.co.ke" value="<?php echo e($rememberedEmail); ?>">
      </div>

      <div class="form-group">
        <label for="login_password">Password</label>
        <div class="password-wrap">
          <input type="password" id="login_password" name="password" required autocomplete="current-password" placeholder="Enter your password">
          <button type="button" class="password-toggle" data-toggle-password="login_password" aria-label="Show or hide password">Show</button>
        </div>
      </div>

      <label class="checkbox-row">
        <input type="checkbox" name="remember_email" value="1" <?php echo $rememberedEmail !== '' ? 'checked' : ''; ?>>
        <span>Remember my company email on this device</span>
      </label>

      <button type="submit" class="btn btn-primary" data-submit-btn style="width:100%;">
        <span data-submit-label>Sign In to Employee Portal</span>
      </button>
    </form>

    <div class="auth-footer-links">
      <a href="<?php echo e(portal_url('forgot-password.php')); ?>">Forgot or reset password?</a>
      <a href="https://mwangiwangonduandassociates.co.ke">Return to Main Website</a>
    </div>

    <div class="auth-support-footer">
      <div>Account provisioning is managed by the MWA System Administrator.</div>
      <div>Support: <a href="mailto:admin@mwangiwangonduandassociates.co.ke">admin@mwangiwangonduandassociates.co.ke</a> &middot; <span class="tabular">+254 723606653</span></div>
      <div>&copy; <?php echo date('Y'); ?> Mwangi Wangondu &amp; Associates</div>
    </div>
  </div>
  <script src="<?php echo e(portal_url('assets/js/app.js')); ?>"></script>
</body>
</html>
