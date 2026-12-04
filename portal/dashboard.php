<?php
declare(strict_types=1);
require_once __DIR__ . '/config/bootstrap.php';

$user = require_login();
redirect(default_dashboard_path($user));
