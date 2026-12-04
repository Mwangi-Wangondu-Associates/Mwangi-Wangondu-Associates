<?php
/**
 * Mwangi Wangondu & Associates — Opt-In Isolated Demo / Test Provisioning Helpers
 *
 * Completely inactive unless `'demo_mode' => true` is explicitly configured in
 * `config/app.php` (never active by default in production).
 */

declare(strict_types=1);

function mwa_demo_accounts_blueprint(): array
{
    return [
        [
            'role_slug' => 'system_admin',
            'dept_slug' => 'administration',
            'full_name' => '[Demo] System Administrator',
            'email'     => 'admin.demo@mwangiwangonduandassociates.co.ke',
            'job_title' => 'Demo System Administrator',
        ],
        [
            'role_slug' => 'ceo',
            'dept_slug' => 'executive',
            'full_name' => '[Demo] Managing Partner / CEO',
            'email'     => 'ceo.demo@mwangiwangonduandassociates.co.ke',
            'job_title' => 'Demo Chief Executive Partner',
        ],
        [
            'role_slug' => 'audit_officer',
            'dept_slug' => 'audit',
            'full_name' => '[Demo] Audit Officer',
            'email'     => 'audit.demo@mwangiwangonduandassociates.co.ke',
            'job_title' => 'Demo Senior Audit Associate',
        ],
        [
            'role_slug' => 'tax_officer',
            'dept_slug' => 'tax',
            'full_name' => '[Demo] Tax Officer',
            'email'     => 'tax.demo@mwangiwangonduandassociates.co.ke',
            'job_title' => 'Demo Tax Advisory Officer',
        ],
        [
            'role_slug' => 'it_admin',
            'dept_slug' => 'it',
            'full_name' => '[Demo] IT Officer',
            'email'     => 'it.demo@mwangiwangonduandassociates.co.ke',
            'job_title' => 'Demo IT Operations Officer',
        ],
        [
            'role_slug' => 'marketing_officer',
            'dept_slug' => 'marketing',
            'full_name' => '[Demo] Marketing Officer',
            'email'     => 'marketing.demo@mwangiwangonduandassociates.co.ke',
            'job_title' => 'Demo Marketing & Communications Officer',
        ],
    ];
}

function mwa_generate_demo_password(int $length = 14): string
{
    $upper  = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
    $lower  = 'abcdefghijkmnpqrstuvwxyz';
    $digits = '23456789';
    $sym    = '!@#$%&*-_';
    $all    = $upper . $lower . $digits . $sym;

    $chars = [
        $upper[random_int(0, strlen($upper) - 1)],
        $lower[random_int(0, strlen($lower) - 1)],
        $digits[random_int(0, strlen($digits) - 1)],
        $sym[random_int(0, strlen($sym) - 1)],
    ];

    $targetLen = max(12, $length);
    for ($i = count($chars); $i < $targetLen; $i++) {
        $chars[] = $all[random_int(0, strlen($all) - 1)];
    }

    for ($i = count($chars) - 1; $i > 0; $i--) {
        $j = random_int(0, $i);
        [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
    }

    return implode('', $chars);
}

function mwa_ensure_demo_columns(PDO $pdo): void
{
    $tables = ['users', 'tasks', 'announcements', 'documents', 'support_tickets', 'it_assets'];
    foreach ($tables as $table) {
        $colChk = $pdo->query("SHOW COLUMNS FROM `{$table}` LIKE 'is_demo'");
        if (!$colChk->fetch()) {
            $pdo->exec("ALTER TABLE `{$table}` ADD COLUMN `is_demo` TINYINT(1) NOT NULL DEFAULT 0");
        }
    }
}

function mwa_purge_demo_environment(PDO $pdo, int $actorId): array
{
    mwa_ensure_demo_columns($pdo);

    $deletedCounts = [
        'documents'       => 0,
        'tasks'           => 0,
        'announcements'   => 0,
        'support_tickets' => 0,
        'it_assets'       => 0,
        'users'           => 0,
    ];

    $docRows = $pdo->query('SELECT id, stored_filename FROM documents WHERE is_demo = 1')->fetchAll();
    foreach ($docRows as $d) {
        $path = PORTAL_UPLOADS_PATH . '/' . basename((string)$d['stored_filename']);
        if (is_file($path)) {
            @unlink($path);
        }
    }

    $pdo->beginTransaction();
    try {
        $deletedCounts['documents']       = (int)$pdo->exec('DELETE FROM documents WHERE is_demo = 1');
        $deletedCounts['support_tickets'] = (int)$pdo->exec('DELETE FROM support_tickets WHERE is_demo = 1');
        $deletedCounts['tasks']           = (int)$pdo->exec('DELETE FROM tasks WHERE is_demo = 1');
        $deletedCounts['announcements']   = (int)$pdo->exec('DELETE FROM announcements WHERE is_demo = 1');
        $deletedCounts['it_assets']       = (int)$pdo->exec('DELETE FROM it_assets WHERE is_demo = 1');

        $demoUsersStmt = $pdo->prepare(
            "SELECT id FROM users
             WHERE (is_demo = 1 OR LOWER(email) LIKE '%.demo@mwangiwangonduandassociates.co.ke')
               AND id <> :actor_id"
        );
        $demoUsersStmt->execute([':actor_id' => $actorId]);
        $demoIds = array_map('intval', array_column($demoUsersStmt->fetchAll(), 'id'));

        if (!empty($demoIds)) {
            $placeholders = implode(',', array_fill(0, count($demoIds), '?'));
            $pdo->prepare("DELETE FROM notifications WHERE user_id IN ({$placeholders})")->execute($demoIds);
            $pdo->prepare("DELETE FROM password_resets WHERE user_id IN ({$placeholders})")->execute($demoIds);
            $pdo->prepare("DELETE FROM task_assignments WHERE user_id IN ({$placeholders})")->execute($demoIds);
            $pdo->prepare("DELETE FROM users WHERE id IN ({$placeholders})")->execute($demoIds);
            $deletedCounts['users'] = count($demoIds);
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    log_activity($actorId, 'demo_environment_purged', 'system', null, 'Purged isolated demo accounts and [SAMPLE] workspace records');
    return $deletedCounts;
}

function mwa_provision_demo_environment(PDO $pdo, int $actorId, string $credentialMode = 'activation_links'): array
{
    mwa_ensure_demo_columns($pdo);
    mwa_purge_demo_environment($pdo, $actorId);

    $roles = [];
    foreach ($pdo->query('SELECT id, slug FROM roles')->fetchAll() as $r) {
        $roles[$r['slug']] = (int)$r['id'];
    }

    $depts = [];
    foreach ($pdo->query('SELECT id, slug FROM departments')->fetchAll() as $d) {
        $depts[$d['slug']] = (int)$d['id'];
    }

    $issuedCredentials = [];
    $demoUserIdsByRole = [];

    foreach (mwa_demo_accounts_blueprint() as $account) {
        $roleId = $roles[$account['role_slug']] ?? 0;
        $deptId = $depts[$account['dept_slug']] ?? 0;
        if ($roleId <= 0 || $deptId <= 0) {
            continue;
        }

        $existingStmt = $pdo->prepare('SELECT id FROM users WHERE LOWER(email) = :email LIMIT 1');
        $existingStmt->execute([':email' => strtolower($account['email'])]);
        $existing = $existingStmt->fetch();

        $tempPlaintext = $credentialMode === 'temp_passwords' ? mwa_generate_demo_password(14) : null;
        $pwHash        = $tempPlaintext !== null ? password_hash($tempPlaintext, PASSWORD_DEFAULT) : null;
        $status        = $tempPlaintext !== null ? 'active' : 'pending_activation';

        if ($existing) {
            $uid = (int)$existing['id'];
            $pdo->prepare(
                'UPDATE users
                 SET role_id = :rid, department_id = :did, full_name = :name, job_title = :title,
                     password_hash = :hash, status = :status, must_change_password = 1, is_demo = 1, updated_at = UTC_TIMESTAMP()
                 WHERE id = :id'
            )->execute([
                ':rid'    => $roleId,
                ':did'    => $deptId,
                ':name'   => $account['full_name'],
                ':title'  => $account['job_title'],
                ':hash'   => $pwHash,
                ':status' => $status,
                ':id'     => $uid,
            ]);
        } else {
            $pdo->prepare(
                'INSERT INTO users (role_id, department_id, full_name, email, job_title, password_hash, status, must_change_password, is_demo, created_at)
                 VALUES (:rid, :did, :name, :email, :title, :hash, :status, 1, 1, UTC_TIMESTAMP())'
            )->execute([
                ':rid'    => $roleId,
                ':did'    => $deptId,
                ':name'   => $account['full_name'],
                ':email'  => $account['email'],
                ':title'  => $account['job_title'],
                ':hash'   => $pwHash,
                ':status' => $status,
            ]);
            $uid = (int)$pdo->lastInsertId();
        }

        $demoUserIdsByRole[$account['role_slug']] = $uid;

        if ($tempPlaintext !== null) {
            $issuedCredentials[] = [
                'role'       => $account['role_slug'],
                'name'       => $account['full_name'],
                'email'      => $account['email'],
                'mode'       => 'Temporary Password (Change Required)',
                'credential' => $tempPlaintext,
            ];
        } else {
            $token = issue_account_token($uid, 'account_activation', 4320);
            $issuedCredentials[] = [
                'role'       => $account['role_slug'],
                'name'       => $account['full_name'],
                'email'      => $account['email'],
                'mode'       => 'One-Time Activation Link (72h)',
                'credential' => portal_url('activate-account.php?token=' . urlencode($token)),
            ];
        }
    }

    $demoCreatorId = $demoUserIdsByRole['system_admin'] ?? $actorId;

    $sampleTasks = [
        ['audit', 'audit_officer', '[SAMPLE] FY2026 Audit Readiness Checklist', 'Sample demo engagement item for verifying Audit department workflow and progress notes.', 'High', 'Audit Planning', 7],
        ['tax', 'tax_officer', '[SAMPLE] Monthly VAT & PAYE Filing Schedule', 'Sample demo compliance schedule for reviewing Tax department deadlines.', 'Urgent', 'VAT Compliance', 4],
        ['it', 'it_admin', '[SAMPLE] Verify Truehost DAS127 SMTP TLS Delivery', 'Sample demo IT operations check covering STARTTLS port 587 connectivity and portal backups.', 'Medium', 'Infrastructure', 5],
        ['marketing', 'marketing_officer', '[SAMPLE] Prepare Q2 Firm Advisory Brief', 'Sample demo marketing campaign deliverable for testing the Marketing workspace.', 'Medium', 'Client Newsletter', 9],
    ];

    $insTask = $pdo->prepare(
        "INSERT INTO tasks (title, description, department_id, created_by, priority, status, category, due_date, is_demo, created_at)
         VALUES (:title, :descr, :did, :creator, :prio, 'Pending', :cat, :due, 1, UTC_TIMESTAMP())"
    );
    $insAssign = $pdo->prepare(
        'INSERT IGNORE INTO task_assignments (task_id, user_id, assigned_by, assigned_at) VALUES (:tid, :uid, :by, UTC_TIMESTAMP())'
    );

    foreach ($sampleTasks as [$deptSlug, $roleSlug, $title, $descr, $prio, $cat, $days]) {
        if (empty($depts[$deptSlug])) {
            continue;
        }
        $insTask->execute([
            ':title'   => $title,
            ':descr'   => $descr,
            ':did'     => $depts[$deptSlug],
            ':creator' => $demoCreatorId,
            ':prio'    => $prio,
            ':cat'     => $cat,
            ':due'     => gmdate('Y-m-d', time() + ($days * 86400)),
        ]);
        $tid = (int)$pdo->lastInsertId();
        $assigneeId = $demoUserIdsByRole[$roleSlug] ?? $demoCreatorId;
        $insAssign->execute([':tid' => $tid, ':uid' => $assigneeId, ':by' => $demoCreatorId]);
    }

    $pdo->prepare(
        "INSERT INTO announcements (title, body, category, department_id, is_pinned, created_by, published_at, is_demo, created_at)
         VALUES (:title, :body, 'Company-Wide', NULL, 1, :creator, UTC_TIMESTAMP(), 1, UTC_TIMESTAMP())"
    )->execute([
        ':title'   => '[SAMPLE NOTICE] Demo Workspace Active — Not Production Data',
        ':body'    => 'This sample announcement belongs strictly to the opt-in Demo Mode workspace and can be purged anytime from System Admin -> Demo Mode.',
        ':creator' => $demoCreatorId,
    ]);

    if (!empty($depts['it']) && !empty($demoUserIdsByRole['audit_officer'])) {
        $pdo->prepare(
            "INSERT INTO support_tickets (ticket_ref, requester_id, department_id, subject, category, priority, status, description, assigned_to, is_demo, created_at)
             VALUES (:ref, :req, :did, '[SAMPLE] Test Webmail Access Verification', 'Email & Webmail', 'Medium', 'Open', 'Sample IT support ticket seeded for testing IT Officer queue updates.', :assignee, 1, UTC_TIMESTAMP())"
        )->execute([
            ':ref'      => 'DEMO-TKT-' . random_int(1000, 9999),
            ':req'      => $demoUserIdsByRole['audit_officer'],
            ':did'      => $depts['audit'] ?? $depts['it'],
            ':assignee' => $demoUserIdsByRole['it_admin'] ?? $demoCreatorId,
        ]);

        $pdo->prepare(
            "INSERT INTO it_assets (asset_tag, asset_name, asset_type, department_id, status, notes, is_demo, created_at)
             VALUES (:tag, 'Truehost cPanel Staging Node [SAMPLE]', 'Server / Domain', :did, 'Active', 'Non-sensitive demo IT asset entry.', 1, UTC_TIMESTAMP())"
        )->execute([
            ':tag' => 'DEMO-SRV-' . random_int(100, 999),
            ':did' => $depts['it'],
        ]);
    }

    // Seed one safe [SAMPLE] plain-text document so demo document viewing/downloading stays 100% isolated from production files
    if (!is_dir(PORTAL_UPLOADS_PATH)) {
        @mkdir(PORTAL_UPLOADS_PATH, 0750, true);
    }
    $sampleStoredName = bin2hex(random_bytes(16)) . '.txt';
    $sampleBody = "MWANGI WANGONDU & ASSOCIATES — DEMO MODE SAMPLE DOCUMENT\nStatus: NON-PRODUCTION [SAMPLE]\nGenerated UTC: " . gmdate('c') . "\nThis file is isolated from real production documents.\n";
    if (@file_put_contents(PORTAL_UPLOADS_PATH . '/' . $sampleStoredName, $sampleBody) !== false) {
        @chmod(PORTAL_UPLOADS_PATH . '/' . $sampleStoredName, 0640);
        $pdo->prepare(
            "INSERT INTO documents (title, description, category, department_id, visibility, original_filename, stored_filename, mime_type, file_size, uploaded_by, is_demo, created_at)
             VALUES ('[SAMPLE] Demo Portal Quick Reference', 'Isolated non-sensitive sample file for Demo Mode testing.', 'Policy', NULL, 'company', 'mwa_demo_sample_reference.txt', :stored, 'text/plain', :sz, :uid, 1, UTC_TIMESTAMP())"
        )->execute([
            ':stored' => $sampleStoredName,
            ':sz'     => strlen($sampleBody),
            ':uid'    => $demoCreatorId,
        ]);
    }

    log_activity($actorId, 'demo_environment_provisioned', 'system', null, 'Provisioned 6 .demo@ accounts (' . $credentialMode . ') and [SAMPLE] workspace items');

    return $issuedCredentials;
}
