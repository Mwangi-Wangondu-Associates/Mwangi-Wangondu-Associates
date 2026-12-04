<?php
declare(strict_types=1);
require_once __DIR__ . '/config/bootstrap.php';

if (!mwa_is_installed()) {
    redirect('setup.php');
}

$user = current_user();
if ($user && $user['status'] === 'active') {
    redirect(default_dashboard_path($user));
}

redirect('login.php');
