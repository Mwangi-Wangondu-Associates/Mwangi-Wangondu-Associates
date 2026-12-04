<?php
/**
 * Mwangi Wangondu & Associates — Database Configuration Template
 *
 * DEPLOYMENT INSTRUCTIONS (Truehost cPanel):
 * 1. Copy this file to `config/database.php` (or place outside `public_html`
 *    at `/home/<cpanel_username>/mwa_portal_config/database.php` for maximum isolation).
 * 2. Fill in the MySQL database name, username, and password you created in cPanel -> MySQL Databases.
 * 3. NEVER commit `config/database.php` with real passwords to Git.
 */

return [
    'host' => 'localhost',
    'port' => '3306',
    'database' => 'CPANEL_USER_mwa_portal',
    'username' => 'CPANEL_USER_portal_user',
    'password' => 'REPLACE_WITH_STRONG_DB_PASSWORD',
    'charset' => 'utf8mb4',
];
