<?php
/**
 * Mwangi Wangondu & Associates — Secure First-Run Setup Wizard
 *
 * Automatically locks once an active System Administrator exists
 * or when storage/.installed is present.
 */
declare(strict_types=1);
require_once __DIR__ . '/config/bootstrap.php';

$lockFile = PORTAL_STORAGE_PATH . '/.installed';
if (@is_file($lockFile) || mwa_is_installed()) {
    http_response_code(403);
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
      <meta charset="UTF-8">
      <meta name="viewport" content="width=device-width, initial-scale=1.0">
      <title>Setup Locked — MWA Employee Portal</title>
      <link rel="stylesheet" href="<?php echo e(portal_url('assets/css/style.css')); ?>">
    </head>
    <body class="auth-page">
      <div class="auth-card">
        <div class="auth-brand">
          <img src="<?php echo e(portal_url('assets/images/mwa-mark.svg')); ?>" alt="MWA">
          <div><h1>Mwangi Wangondu &amp; Associates</h1><p>Initial Setup Completed</p></div>
        </div>
        <h2 class="auth-title">Installer Locked</h2>
        <p class="auth-desc">The MWA Employee Portal has already been initialized. For security, first-run setup cannot be executed again. You may also delete <code>setup.php</code> from your server.</p>
        <a class="btn btn-primary" href="<?php echo e(portal_url('login.php')); ?>">Proceed to Portal Sign In</a>
      </div>
    </body>
    </html>
    <?php
    exit;
}

$errors = [];
$dbReady = false;
$tablesExist = false;
$rolesSeeded = false;
$dbErrorMsg = '';
$activationSummary = [];
$setupCompleted = false;

$extChecks = [
    'pdo_mysql' => extension_loaded('pdo_mysql'),
    'fileinfo'  => extension_loaded('fileinfo'),
    'openssl'   => extension_loaded('openssl'),
    'mbstring'  => extension_loaded('mbstring'),
];
$uploadsWritable = is_dir(PORTAL_UPLOADS_PATH) && is_writable(PORTAL_UPLOADS_PATH);
$configDirWritable = is_dir(PORTAL_ROOT . '/config') && is_writable(PORTAL_ROOT . '/config');

$configExists = mwa_db_config_path() !== null;
if ($configExists) {
    try {
        $pdo = mwa_db();
        $dbReady = true;
        $chk = $pdo->query("SHOW TABLES LIKE 'users'");
        $tablesExist = (bool)$chk->fetch();
        if ($tablesExist) {
            $rCnt = (int)($pdo->query('SELECT COUNT(*) AS c FROM roles')->fetch()['c'] ?? 0);
            $rolesSeeded = $rCnt >= 6;
        }
    } catch (Throwable $e) {
        $dbErrorMsg = $e->getMessage();
    }
}

function mwa_execute_sql_file(PDO $pdo, string $filePath): void
{
    $sql = file_get_contents($filePath);
    if ($sql === false) {
        throw new RuntimeException('Unable to read SQL file: ' . basename($filePath));
    }
    $lines = preg_split('/\R/', $sql) ?: [];
    $clean = [];
    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || str_starts_with($trimmed, '--')) {
            continue;
        }
        $clean[] = $line;
    }
    $statements = preg_split('/;\s*(?:\R|$)/', implode("\n", $clean)) ?: [];
    foreach ($statements as $statement) {
        $statement = trim($statement);
        if ($statement !== '') {
            $pdo->exec($statement);
        }
    }
}

function mwa_seed_test_workspace_items(PDO $pdo, int $adminId): void
{
    $existingTasks = (int)($pdo->query('SELECT COUNT(*) AS c FROM tasks')->fetch()['c'] ?? 0);
    if ($existingTasks > 0) {
        return;
    }

    $depts = $pdo->query('SELECT id, slug FROM departments')->fetchAll();
    $deptMap = [];
    foreach ($depts as $d) {
        $deptMap[$d['slug']] = (int)$d['id'];
    }

    $users = $pdo->query("SELECT u.id, r.slug FROM users u INNER JOIN roles r ON r.id = u.role_id")->fetchAll();
    $roleUserMap = [];
    foreach ($users as $u) {
        $roleUserMap[$u['slug']] = (int)$u['id'];
    }

    $starterTasks = [
        ['audit', 'audit_officer', '[Sample] Client Audit Readiness Checklist', 'Sample starter engagement checklist for verifying audit workspace permissions and workflows.', 'High', 'Audit Planning', 7],
        ['tax', 'tax_officer', '[Sample] Monthly VAT & Statutory Compliance Schedule', 'Sample starter statutory calendar reminder for testing the tax department queue.', 'Urgent', 'VAT Filing', 5],
        ['it', 'it_admin', '[Sample] Portal Backup & SMTP Verification Check', 'Sample IT operations item: confirm Truehost DAS127 TLS SMTP and MySQL export schedule.', 'Medium', 'Operations', 4],
        ['marketing', 'marketing_officer', '[Sample] Quarterly Advisory Newsletter Brief', 'Sample marketing workspace item for testing departmental task assignments.', 'Medium', 'Client Newsletter', 10],
    ];

    $insTask = $pdo->prepare(
        "INSERT INTO tasks (title, description, department_id, created_by, priority, status, category, due_date, created_at)
         VALUES (:title, :descr, :did, :creator, :prio, 'Pending', :cat, :due, UTC_TIMESTAMP())"
    );
    $insAssign = $pdo->prepare(
        'INSERT IGNORE INTO task_assignments (task_id, user_id, assigned_by, assigned_at) VALUES (:tid, :uid, :by, UTC_TIMESTAMP())'
    );

    foreach ($starterTasks as [$dSlug, $rSlug, $title, $descr, $prio, $cat, $days]) {
        if (empty($deptMap[$dSlug])) {
            continue;
        }
        $due = gmdate('Y-m-d', time() + ($days * 86400));
        $insTask->execute([
            ':title'   => $title,
            ':descr'   => $descr,
            ':did'     => $deptMap[$dSlug],
            ':creator' => $adminId,
            ':prio'    => $prio,
            ':cat'     => $cat,
            ':due'     => $due,
        ]);
        $tid = (int)$pdo->lastInsertId();
        $assignee = $roleUserMap[$rSlug] ?? $adminId;
        $insAssign->execute([':tid' => $tid, ':uid' => $assignee, ':by' => $adminId]);
    }

    $pdo->prepare(
        "INSERT INTO announcements (title, body, category, department_id, is_pinned, created_by, published_at, created_at)
         VALUES (:title, :body, 'Company-Wide', NULL, 1, :creator, UTC_TIMESTAMP(), UTC_TIMESTAMP())"
    )->execute([
        ':title'   => '[Sample Notice] Welcome to the MWA Internal Employee & Operations Portal',
        ':body'    => 'All MWA departments can track assignments, upload protected working papers, and review firm notices in one central workspace. Feel free to archive this sample notice after testing.',
        ':creator' => $adminId,
    ]);

    if (!empty($deptMap['it'])) {
        $pdo->prepare(
            "INSERT IGNORE INTO it_assets (asset_tag, asset_name, asset_type, department_id, status, notes, created_at)
             VALUES ('MWA-SRV-001', 'Truehost cPanel Hosting & Portal Subdomain (Sample)', 'Server / Domain', :did, 'Active', 'Non-sensitive starter IT register record for the PHP/MySQL portal environment.', UTC_TIMESTAMP())"
        )->execute([':did' => $deptMap['it']]);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf('setup.php');
    $action = $_POST['setup_action'] ?? 'create_admin';

    if ($action === 'save_db_config') {
        $dbHost = trim((string)($_POST['db_host'] ?? 'localhost'));
        $dbPort = trim((string)($_POST['db_port'] ?? '3306'));
        $dbName = trim((string)($_POST['db_name'] ?? ''));
        $dbUser = trim((string)($_POST['db_user'] ?? ''));
        $dbPass = (string)($_POST['db_pass'] ?? '');

        if (!ctype_digit($dbPort) || (int)$dbPort < 1 || (int)$dbPort > 65535) {
            $dbPort = '3306';
        }

        if ($dbHost === '' || $dbName === '' || $dbUser === '') {
            $errors[] = 'Database host, database name, and database username are required.';
        } else {
            try {
                $testDsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $dbHost, $dbPort, $dbName);
                new PDO($testDsn, $dbUser, $dbPass, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_TIMEOUT => 5,
                ]);

                if (!$configDirWritable) {
                    $errors[] = 'Connection succeeded, but portal/config/ is not writable. Copy config/database.example.php to config/database.php manually.';
                } else {
                    $configArray = [
                        'host'     => $dbHost,
                        'port'     => $dbPort,
                        'database' => $dbName,
                        'username' => $dbUser,
                        'password' => $dbPass,
                        'charset'  => 'utf8mb4',
                    ];
                    $phpOut = "<?php\n/** Auto-generated during MWA Portal setup. Do not commit to version control. */\nreturn " . var_export($configArray, true) . ";\n";
                    $targetCfg = PORTAL_ROOT . '/config/database.php';
                    if (@file_put_contents($targetCfg, $phpOut, LOCK_EX) === false) {
                        $errors[] = 'Connection succeeded, but unable to write config/database.php.';
                    } else {
                        @chmod($targetCfg, 0600);
                        set_flash('success', 'MySQL connection verified and config/database.php saved securely.');
                        redirect('setup.php');
                    }
                }
            } catch (Throwable $e) {
                $errors[] = 'MySQL connection failed: ' . $e->getMessage();
            }
        }
    } elseif ($action === 'initialize_schema' && $dbReady) {
        try {
            $pdo = mwa_db();
            mwa_execute_sql_file($pdo, PORTAL_ROOT . '/database/schema.sql');
            mwa_execute_sql_file($pdo, PORTAL_ROOT . '/database/seed.sql');
            set_flash('success', 'Database schema and core MWA roles/departments initialized successfully.');
            redirect('setup.php');
        } catch (Throwable $e) {
            $errors[] = 'Failed to initialize schema: ' . $e->getMessage();
        }
    } elseif ($action === 'create_admin') {
        $fullName      = trim((string)($_POST['full_name'] ?? ''));
        $email         = strtolower(trim((string)($_POST['email'] ?? '')));
        $jobTitle      = trim((string)($_POST['job_title'] ?? 'System Administrator'));
        $password      = (string)($_POST['password'] ?? '');
        $confirm       = (string)($_POST['password_confirm'] ?? '');
        $issueTokens   = !empty($_POST['issue_staff_tokens']);
        $seedSamples   = !empty($_POST['seed_sample_data']);

        if (!$dbReady || !$tablesExist || !$rolesSeeded) {
            $errors[] = 'Database tables and seed roles must be initialized before creating the administrator account.';
        }
        if ($fullName === '' || strlen($fullName) < 2) {
            $errors[] = 'Enter the System Administrator full name.';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Enter a valid corporate email address.';
        }
        if ($password !== $confirm) {
            $errors[] = 'Password confirmation does not match.';
        } else {
            $pwErr = validate_password_strength($password);
            if ($pwErr !== null) {
                $errors[] = $pwErr;
            }
        }

        if (empty($errors)) {
            try {
                $pdo = mwa_db();
                $roleId = (int)($pdo->query("SELECT id FROM roles WHERE slug = 'system_admin' LIMIT 1")->fetch()['id'] ?? 0);
                $deptId = (int)($pdo->query("SELECT id FROM departments WHERE slug = 'administration' LIMIT 1")->fetch()['id'] ?? 0);
                if ($roleId <= 0 || $deptId <= 0) {
                    throw new RuntimeException('Required system_admin role or administration department missing.');
                }

                $pdo->beginTransaction();
                $checkUser = $pdo->prepare('SELECT id FROM users WHERE LOWER(email) = :email LIMIT 1');
                $checkUser->execute([':email' => $email]);
                $existing = $checkUser->fetch();
                $hash = password_hash($password, PASSWORD_DEFAULT);

                if ($existing) {
                    $adminId = (int)$existing['id'];
                    $upd = $pdo->prepare(
                        "UPDATE users SET role_id = :rid, department_id = :did, full_name = :name, job_title = :title,
                         password_hash = :hash, status = 'active', must_change_password = 0 WHERE id = :id"
                    );
                    $upd->execute([
                        ':rid'   => $roleId,
                        ':did'   => $deptId,
                        ':name'  => $fullName,
                        ':title' => $jobTitle,
                        ':hash'  => $hash,
                        ':id'    => $adminId,
                    ]);
                } else {
                    $ins = $pdo->prepare(
                        "INSERT INTO users (role_id, department_id, full_name, email, job_title, password_hash, status, must_change_password, created_at)
                         VALUES (:rid, :did, :name, :email, :title, :hash, 'active', 0, UTC_TIMESTAMP())"
                    );
                    $ins->execute([
                        ':rid'   => $roleId,
                        ':did'   => $deptId,
                        ':name'  => $fullName,
                        ':email' => $email,
                        ':title' => $jobTitle,
                        ':hash'  => $hash,
                    ]);
                    $adminId = (int)$pdo->lastInsertId();
                }

                $pdo->prepare('UPDATE departments SET head_user_id = :uid WHERE id = :did AND head_user_id IS NULL')
                    ->execute([':uid' => $adminId, ':did' => $deptId]);

                if ($seedSamples) {
                    mwa_seed_test_workspace_items($pdo, $adminId);
                }

                $pdo->commit();

                log_activity($adminId, 'portal_initialized', 'system', $adminId, 'First-run setup completed for ' . $email);

                if ($issueTokens) {
                    $pendingStmt = $pdo->query("SELECT id, full_name, email FROM users WHERE status = 'pending_activation' ORDER BY id ASC");
                    $pendingRows = $pendingStmt->fetchAll();
                    foreach ($pendingRows as $staff) {
                        $token = issue_account_token((int)$staff['id'], 'account_activation', 4320); // 72 hours
                        $activationSummary[] = [
                            'name'  => $staff['full_name'],
                            'email' => $staff['email'],
                            'link'  => portal_url('activate-account.php?token=' . urlencode($token)),
                        ];
                    }
                    log_activity($adminId, 'onboarding_tokens_issued', 'user', null, 'Generated ' . count($pendingRows) . ' one-time activation links during setup');
                }

                @file_put_contents($lockFile, 'Installed UTC: ' . gmdate('c') . "\n");
                $setupCompleted = true;
            } catch (Throwable $e) {
                if (isset($pdo) && $pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $errors[] = 'Setup error: ' . $e->getMessage();
            }
        }
    }
}

$flashes = consume_flash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex, nofollow">
  <title>First-Run Setup — Mwangi Wangondu &amp; Associates Portal</title>
  <link rel="stylesheet" href="<?php echo e(portal_url('assets/css/style.css')); ?>">
</head>
<body class="auth-page">
  <div class="auth-card auth-card-wide">
    <div class="auth-brand">
      <img src="<?php echo e(portal_url('assets/images/mwa-mark.svg')); ?>" alt="MWA Monogram">
      <div>
        <h1>Mwangi Wangondu &amp; Associates</h1>
        <p>Internal Portal First-Run Configuration</p>
      </div>
    </div>

    <?php foreach ($flashes as $f): ?>
      <div class="alert alert-<?php echo e($f['type'] === 'error' ? 'error' : 'success'); ?>">
        <span><?php echo e($f['message']); ?></span>
      </div>
    <?php endforeach; ?>

    <?php if (!empty($errors)): ?>
      <div class="alert alert-error">
        <div>
          <?php foreach ($errors as $err): ?>
            <div><?php echo e($err); ?></div>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endif; ?>

    <?php if ($setupCompleted): ?>
      <h2 class="auth-title">Portal Initialized Successfully</h2>
      <p class="auth-desc">The primary System Administrator account is active and the installer is now locked (<code>storage/.installed</code>).</p>

      <?php if (!empty($activationSummary)): ?>
        <div class="panel-card" style="margin-bottom:18px;">
          <div class="panel-header"><h3>Employee Activation Links (Displayed Once — Valid 72 Hours)</h3></div>
          <div class="panel-body">
            <p class="field-help" style="margin-top:0;">Save or send each private one-time link to the matching employee so they can activate their account and choose a personal password. You can regenerate links anytime in <strong>Manage Employees</strong>.</p>
            <div class="list-stack">
              <?php foreach ($activationSummary as $item): ?>
                <div class="list-row">
                  <div class="list-row-title"><?php echo e($item['name']); ?> (<span class="mono"><?php echo e($item['email']); ?></span>)</div>
                  <div class="mono" style="word-break:break-all;margin-top:4px;color:var(--navy);"><?php echo e($item['link']); ?></div>
                </div>
              <?php endforeach; ?>
            </div>
          </div>
        </div>
      <?php endif; ?>

      <div style="display:flex;gap:10px;flex-wrap:wrap;">
        <a class="btn btn-primary" href="<?php echo e(portal_url('login.php')); ?>">Sign In to Admin Dashboard</a>
      </div>
    <?php else: ?>
      <h2 class="auth-title">System Pre-Flight &amp; Administrator Setup</h2>
      <p class="auth-desc">Verify server compatibility, connect MySQL, import tables, and register the primary System Administrator credentials. No default passwords are shipped with this portal.</p>

      <div class="panel-card">
        <div class="panel-header"><h3>1. Server &amp; Database Pre-Flight Checks</h3></div>
        <div class="panel-body">
          <table class="data-table">
            <tbody>
              <tr>
                <td>PHP Version (Required 8.0+)</td>
                <td class="num mono"><?php echo e(PHP_VERSION); ?></td>
                <td><span class="status-text <?php echo version_compare(PHP_VERSION, '8.0.0', '>=') ? 'tone-success' : 'tone-danger'; ?>"><span class="status-marker"></span><?php echo version_compare(PHP_VERSION, '8.0.0', '>=') ? 'Ready' : 'Upgrade Required'; ?></span></td>
              </tr>
              <tr>
                <td>Required Extensions (pdo_mysql, fileinfo, openssl, mbstring)</td>
                <td class="num mono"><?php echo (!in_array(false, $extChecks, true)) ? 'All Loaded' : 'Check Missing'; ?></td>
                <td><span class="status-text <?php echo (!in_array(false, $extChecks, true)) ? 'tone-success' : 'tone-warning'; ?>"><span class="status-marker"></span><?php echo (!in_array(false, $extChecks, true)) ? 'Ready' : 'Enable in PHP Selector'; ?></span></td>
              </tr>
              <tr>
                <td>Storage Directory Writable</td>
                <td class="num mono"><?php echo $uploadsWritable ? 'Writable' : 'Check 0750'; ?></td>
                <td><span class="status-text <?php echo $uploadsWritable ? 'tone-success' : 'tone-warning'; ?>"><span class="status-marker"></span><?php echo $uploadsWritable ? 'Ready' : 'Check Permissions'; ?></span></td>
              </tr>
              <tr>
                <td>Database Config (<code>database.php</code>)</td>
                <td class="num mono"><?php echo $configExists ? 'Found' : 'Not Yet Saved'; ?></td>
                <td><span class="status-text <?php echo $configExists ? 'tone-success' : 'tone-warning'; ?>"><span class="status-marker"></span><?php echo $configExists ? 'Configured' : 'Configure Below'; ?></span></td>
              </tr>
              <tr>
                <td>MySQL / MariaDB Connection</td>
                <td class="num mono"><?php echo $dbReady ? 'Connected' : 'Pending'; ?></td>
                <td><span class="status-text <?php echo $dbReady ? 'tone-success' : 'tone-danger'; ?>"><span class="status-marker"></span><?php echo $dbReady ? 'Online' : 'Pending DB Setup'; ?></span></td>
              </tr>
              <tr>
                <td>Schema &amp; Core Roles/Departments</td>
                <td class="num mono"><?php echo ($tablesExist && $rolesSeeded) ? 'Ready' : 'Not Seeded'; ?></td>
                <td><span class="status-text <?php echo ($tablesExist && $rolesSeeded) ? 'tone-success' : 'tone-warning'; ?>"><span class="status-marker"></span><?php echo ($tablesExist && $rolesSeeded) ? 'Seeded' : 'Action Needed'; ?></span></td>
              </tr>
            </tbody>
          </table>

          <?php if ($dbErrorMsg !== ''): ?>
            <div class="alert alert-error" style="margin-top:12px;margin-bottom:0;">
              <span>Connection detail: <?php echo e($dbErrorMsg); ?></span>
            </div>
          <?php endif; ?>

          <?php if ($dbReady && (!$tablesExist || !$rolesSeeded)): ?>
            <form method="post" action="<?php echo e(portal_url('setup.php')); ?>" style="margin-top:14px;">
              <?php echo csrf_field(); ?>
              <input type="hidden" name="setup_action" value="initialize_schema">
              <button type="submit" class="btn btn-primary">Import Schema &amp; Seed Roles/Employees Now</button>
            </form>
          <?php endif; ?>
        </div>
      </div>

      <?php if (!$configExists || !$dbReady): ?>
        <div class="panel-card">
          <div class="panel-header"><h3>2. Configure MySQL Database Connection</h3></div>
          <div class="panel-body">
            <p class="field-help" style="margin-top:0;">Enter the database details created in <strong>cPanel &rarr; MySQL&reg; Databases</strong>. This tests the connection first and writes <code>config/database.php</code> (chmod <code>0600</code>).</p>
            <form method="post" action="<?php echo e(portal_url('setup.php')); ?>">
              <?php echo csrf_field(); ?>
              <input type="hidden" name="setup_action" value="save_db_config">
              <div class="form-grid">
                <div class="form-group">
                  <label for="db_host">MySQL Host</label>
                  <input type="text" id="db_host" name="db_host" required value="<?php echo e($_POST['db_host'] ?? 'localhost'); ?>">
                </div>
                <div class="form-group">
                  <label for="db_port">Port</label>
                  <input type="text" id="db_port" name="db_port" required value="<?php echo e($_POST['db_port'] ?? '3306'); ?>">
                </div>
                <div class="form-group">
                  <label for="db_name">Database Name</label>
                  <input type="text" id="db_name" name="db_name" required placeholder="cpaneluser_mwa_portal" value="<?php echo e($_POST['db_name'] ?? ''); ?>">
                </div>
                <div class="form-group">
                  <label for="db_user">Database Username</label>
                  <input type="text" id="db_user" name="db_user" required placeholder="cpaneluser_portal_usr" value="<?php echo e($_POST['db_user'] ?? ''); ?>">
                </div>
                <div class="form-group full">
                  <label for="db_pass">Database Password</label>
                  <div class="password-wrap">
                    <input type="password" id="db_pass" name="db_pass" autocomplete="new-password">
                    <button type="button" class="password-toggle" data-toggle-password="db_pass">Show</button>
                  </div>
                </div>
              </div>
              <div style="margin-top:14px;">
                <button type="submit" class="btn btn-primary">Test Connection &amp; Save Config</button>
              </div>
            </form>
          </div>
        </div>
      <?php endif; ?>

      <?php if ($dbReady && $tablesExist && $rolesSeeded): ?>
        <form method="post" action="<?php echo e(portal_url('setup.php')); ?>">
          <?php echo csrf_field(); ?>
          <input type="hidden" name="setup_action" value="create_admin">
          <div class="form-grid">
            <div class="form-group">
              <label for="full_name">Administrator Full Name</label>
              <input type="text" id="full_name" name="full_name" required value="<?php echo e($_POST['full_name'] ?? 'MWA Portal Administrator'); ?>">
            </div>
            <div class="form-group">
              <label for="job_title">Job Title</label>
              <input type="text" id="job_title" name="job_title" required value="<?php echo e($_POST['job_title'] ?? 'System Administrator'); ?>">
            </div>
            <div class="form-group full">
              <label for="email">Administrator Company Email</label>
              <input type="email" id="email" name="email" required value="<?php echo e($_POST['email'] ?? 'admin@mwangiwangonduandassociates.co.ke'); ?>">
            </div>
            <div class="form-group">
              <label for="setup_password">Administrator Password</label>
              <div class="password-wrap">
                <input type="password" id="setup_password" name="password" required minlength="10" autocomplete="new-password">
                <button type="button" class="password-toggle" data-toggle-password="setup_password">Show</button>
              </div>
              <span class="field-help">Minimum 10 characters with uppercase, lowercase, number, and symbol.</span>
            </div>
            <div class="form-group">
              <label for="setup_password_confirm">Confirm Password</label>
              <div class="password-wrap">
                <input type="password" id="setup_password_confirm" name="password_confirm" required minlength="10" autocomplete="new-password">
                <button type="button" class="password-toggle" data-toggle-password="setup_password_confirm">Show</button>
              </div>
            </div>
          </div>

          <label class="checkbox-row" style="margin-top:14px;">
            <input type="checkbox" name="issue_staff_tokens" value="1" checked>
            <span>Generate one-time activation links for the 5 pre-listed departmental staff accounts (<code>audit@</code>, <code>tax@</code>, <code>ceo.cpamichael@</code>, <code>it@</code>, <code>marketing@</code>)</span>
          </label>

          <label class="checkbox-row">
            <input type="checkbox" name="seed_sample_data" value="1" checked>
            <span>Initialize starter tasks, welcome notice, and IT asset template across departments for immediate portal testing</span>
          </label>

          <button type="submit" class="btn btn-primary">Complete Portal Setup &amp; Lock Installer</button>
        </form>
      <?php endif; ?>
    <?php endif; ?>
  </div>
  <script src="<?php echo e(portal_url('assets/js/app.js')); ?>"></script>
</body>
</html>
