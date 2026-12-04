<?php
declare(strict_types=1);
require_once __DIR__ . '/config/bootstrap.php';

if (!mwa_is_installed()) {
    redirect('setup.php');
}

$rawToken = trim((string)($_GET['token'] ?? ($_POST['token'] ?? '')));
$tokenRow = $rawToken !== '' ? verify_account_token($rawToken, 'account_activation') : null;
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf('activate-account.php?token=' . urlencode($rawToken));

    if (!$tokenRow) {
        $error = 'This account activation link is invalid or has expired.';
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
                consume_account_token((int)$tokenRow['token_id'], (int)$tokenRow['user_id'], $password, true);
                set_flash('success', 'Your MWA Portal account is now active. Sign in with your company email and new password.');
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
  <title>Activate Account — MWA Employee Portal</title>
  <link rel="stylesheet" href="<?php echo e(portal_url('assets/css/style.css')); ?>">
</head>
<body class="auth-page">
  <div class="auth-card">
    <div class="auth-brand">
      <img src="<?php echo e(portal_url('assets/images/mwa-mark.svg')); ?>" alt="MWA Monogram">
      <div>
        <h1>Mwangi Wangondu &amp; Associates</h1>
        <p>Employee Onboarding</p>
      </div>
    </div>

    <h2 class="auth-title">Activate Your Employee Account</h2>

    <?php if ($error !== ''): ?>
      <div class="alert alert-error"><span><?php echo e($error); ?></span></div>
    <?php endif; ?>

    <?php if (!$tokenRow): ?>
      <div class="alert alert-warning">
        <span>This activation link is invalid, already used, or expired. Ask your System Administrator or IT Administrator to issue a fresh activation link.</span>
      </div>
      <a class="btn btn-secondary" href="<?php echo e(portal_url('login.php')); ?>" style="width:100%;">Go to Sign In</a>
    <?php else: ?>
      <p class="auth-desc">
        Welcome, <strong><?php echo e($tokenRow['full_name']); ?></strong><br>
        <span class="mono"><?php echo e($tokenRow['email']); ?></span> &middot; <?php echo e($tokenRow['role_name']); ?> (<?php echo e($tokenRow['department_name']); ?>)
      </p>
      <form method="post" action="<?php echo e(portal_url('activate-account.php')); ?>">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="token" value="<?php echo e($rawToken); ?>">
        <div class="form-group">
          <label for="act_pw">Choose Your Password</label>
          <div class="password-wrap">
            <input type="password" id="act_pw" name="password" required minlength="10" autocomplete="new-password">
            <button type="button" class="password-toggle" data-toggle-password="act_pw">Show</button>
          </div>
          <span class="field-help">Minimum 10 characters with uppercase, lowercase, number, and symbol.</span>
        </div>
        <div class="form-group">
          <label for="act_pw_confirm">Confirm Password</label>
          <div class="password-wrap">
            <input type="password" id="act_pw_confirm" name="password_confirm" required minlength="10" autocomplete="new-password">
            <button type="button" class="password-toggle" data-toggle-password="act_pw_confirm">Show</button>
          </div>
        </div>
        <button type="submit" class="btn btn-primary" style="width:100%;">Activate Account &amp; Continue</button>
      </form>
    <?php endif; ?>
  </div>
  <script src="<?php echo e(portal_url('assets/js/app.js')); ?>"></script>
</body>
</html>
