<?php
declare(strict_types=1);
require_once __DIR__ . '/config/bootstrap.php';

if (!mwa_is_installed()) {
    redirect('setup.php');
}

$rawToken = trim((string)($_GET['token'] ?? ($_POST['token'] ?? '')));
$tokenRow = $rawToken !== '' ? verify_account_token($rawToken, 'password_reset') : null;
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf('reset-password.php?token=' . urlencode($rawToken));

    if (!$tokenRow) {
        $error = 'This password reset link is invalid or has expired.';
    } else {
        $password = (string)($_POST['password'] ?? '');
        $confirm  = (string)($_POST['password_confirm'] ?? '');
        if ($password !== $confirm) {
            $error = 'Passwords do not match.';
        } else {
            $pwErr = validate_password_strength($password);
            if ($pwErr !== null) {
                $error = $pwErr;
            } else {
                consume_account_token((int)$tokenRow['token_id'], (int)$tokenRow['user_id'], $password, false);
                set_flash('success', 'Your password has been reset. You may now sign in.');
                redirect('login.php');
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex, nofollow">
  <title>Set New Password — MWA Employee Portal</title>
  <link rel="stylesheet" href="<?php echo e(portal_url('assets/css/style.css')); ?>">
</head>
<body class="auth-page">
  <div class="auth-card">
    <div class="auth-brand">
      <img src="<?php echo e(portal_url('assets/images/mwa-mark.svg')); ?>" alt="MWA Monogram">
      <div>
        <h1>Mwangi Wangondu &amp; Associates</h1>
        <p>Credential Security</p>
      </div>
    </div>

    <h2 class="auth-title">Set a New Password</h2>

    <?php if ($error !== ''): ?>
      <div class="alert alert-error"><span><?php echo e($error); ?></span></div>
    <?php endif; ?>

    <?php if (!$tokenRow): ?>
      <div class="alert alert-warning">
        <span>This password reset token is invalid, already used, or expired. Request a fresh reset link or contact your System Administrator.</span>
      </div>
      <a class="btn btn-primary" href="<?php echo e(portal_url('forgot-password.php')); ?>" style="width:100%;">Request New Link</a>
    <?php else: ?>
      <p class="auth-desc">Account: <strong><?php echo e($tokenRow['full_name']); ?></strong> (<span class="mono"><?php echo e($tokenRow['email']); ?></span>)</p>
      <form method="post" action="<?php echo e(portal_url('reset-password.php')); ?>">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="token" value="<?php echo e($rawToken); ?>">
        <div class="form-group">
          <label for="new_pw">New Password</label>
          <div class="password-wrap">
            <input type="password" id="new_pw" name="password" required minlength="10" autocomplete="new-password">
            <button type="button" class="password-toggle" data-toggle-password="new_pw">Show</button>
          </div>
          <span class="field-help">At least 10 characters with uppercase, lowercase, number, and symbol.</span>
        </div>
        <div class="form-group">
          <label for="confirm_pw">Confirm New Password</label>
          <div class="password-wrap">
            <input type="password" id="confirm_pw" name="password_confirm" required minlength="10" autocomplete="new-password">
            <button type="button" class="password-toggle" data-toggle-password="confirm_pw">Show</button>
          </div>
        </div>
        <button type="submit" class="btn btn-primary" style="width:100%;">Update Password</button>
      </form>
    <?php endif; ?>
  </div>
  <script src="<?php echo e(portal_url('assets/js/app.js')); ?>"></script>
</body>
</html>
