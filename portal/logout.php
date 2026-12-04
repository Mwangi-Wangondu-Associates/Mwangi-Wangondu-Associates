<?php
declare(strict_types=1);
require_once __DIR__ . '/config/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf('login.php');
    logout_user();
    set_flash('success', 'You have signed out securely.');
    redirect('login.php');
}

// Redirect safely without mutating state on bare GET
redirect(current_user() ? default_dashboard_path(current_user()) : 'login.php');
