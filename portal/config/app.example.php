<?php
/**
 * Mwangi Wangondu & Associates — Application Configuration Template
 *
 * Optional overrides. Copy to `config/app.php` if you want to move
 * the private upload/storage path outside `public_html/portal/`.
 */

return [
    // Public base URL without trailing slash, e.g. 'https://portal.mwangiwangonduandassociates.co.ke'
    // Leave empty to auto-detect from HTTP host and script directory.
    'base_url' => '',

    // Recommended on Truehost: set to dirname(__DIR__, 2) . '/mwa_portal_storage'
    // (outside public_html) once you create that folder with 0750 permissions.
    'storage_path' => dirname(__DIR__) . '/storage',

    // Application environment: 'production' on live cPanel, 'development' during local debug.
    'environment' => 'production',

    // Display timezone (database timestamps remain UTC).
    'timezone' => 'Africa/Nairobi',

    // Opt-in isolated Demo / Test Mode. MUST remain false on live production sites.
    // Enable ONLY in staging/test environments to allow .demo@ sample provisioning via admin/demo.php.
    'demo_mode' => false,
];
