<?php
declare(strict_types=1);
require_once __DIR__ . '/config/bootstrap.php';

if (!mwa_is_installed()) {
    redirect('setup.php');
}

$messageSent = false;
$mailNotice  = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf('forgot-password.php');
    $email = strtolower(trim((string)($_POST['email'] ?? '')));

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        set_flash('error', 'Please enter a valid company email address.');
        redirect('forgot-password.php');
    }

    try {
        $pdo = mwa_db();
        $stmt = $pdo->prepare("SELECT id, full_name, email, status FROM users WHERE LOWER(email) = :email AND status = 'active' LIMIT 1");
        $stmt->execute([':email' => $email]);
        $user = $stmt->fetch();

        if ($user) {
            $token = issue_account_token((int)$user['id'], 'password_reset', 60);
            $resetUrl = portal_url('reset-password.php?token=' . urlencode($token));

            $html = '<p>Hello ' . e($user['full_name']) . ',</p>'
                  . '<p>A password reset was requested for your Mwangi Wangondu &amp; Associates Employee Portal account.</p>'
                  . '<p><a href="' . e($resetUrl) . '">Click here to set a new password</a> (valid for 60 minutes).</p>'
                  . '<p>If you did not request this change, notify IT or your System Administrator immediately.</p>';

            $mailRes = mwa_send_mail((string)$user['email'], (string)$user['full_name'], 'MWA Portal Password Reset Request', $html);
            log_activity((int)$user['id'], 'password_reset_requested', 'user', (int)$user['id'], 'Password reset token issued; mail status: ' . ($mailRes['ok'] ? 'dispatched' : 'mail_unavailable'));

            if (!$mailRes['ok']) {
                error_log('MWA password reset email warning: ' . ($mailRes['error'] ?? 'unknown'));
            }
        }
    } catch (Throwable $e) {
        error_log('Forgot password error: ' . $e->getMessage());
    }

    $messageSent = true;
    $mailNotice  = 'If that company email belongs to an active MWA employee account, password reset instructions have been processed. If SMTP email is not yet configured on the server, ask your System Administrator or IT Administrator to generate a reset link from Manage Employees.';
}

$flashes = consume_flash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex, nofollow">
  <title>Password Recovery — MWA Employee Portal</title>
  <link rel="stylesheet" href="<?php echo e(portal_url('assets/css/style.css')); ?>">
</head>
<body class="auth-page">
  <div class="auth-card">
    <div class="auth-brand">
      <img src="<?php echo e(portal_url('assets/images/mwa-mark.svg')); ?>" alt="MWA Monogram">
      <div>
        <h1>Mwangi Wangondu &amp; Associates</h1>
        <p>Password Recovery</p>
      </div>
    </div>

    <h2 class="auth-title">Reset Your Password</h2>
    <p class="auth-desc">Enter your MWA corporate email address to receive a one-time password reset link.</p>

    <?php foreach ($flashes as $f): ?>
      <div class="alert alert-<?php echo e($f['type'] === 'error' ? 'error' : 'info'); ?>">
        <span><?php echo e($f['message']); ?></span>
      </div>
    <?php endforeach; ?>

    <?php if ($messageSent): ?>
      <div class="alert alert-success">
        <span><?php echo e($mailNotice); ?></span>
      </div>
      <a class="btn btn-primary" href="<?php echo e(portal_url('login.php')); ?>" style="width:100%;">Return to Sign In</a>
    <?php else: ?>
      <form method="post" action="<?php echo e(portal_url('forgot-password.php')); ?>">
        <?php echo csrf_field(); ?>
        <div class="form-group">
          <label for="email">Company Email</label>
          <input type="email" id="email" name="email" required placeholder="employee@mwangiwangonduandassociates.co.ke">
        </div>
        <button type="submit" class="btn btn-primary" style="width:100%;">Send Reset Link</button>
      </form>
      <div class="auth-footer-links">
        <a href="<?php echo e(portal_url('login.php')); ?>">Back to Sign In</a>
      </div>
    <?php endif; ?>
  </div>
</body>
</html>
