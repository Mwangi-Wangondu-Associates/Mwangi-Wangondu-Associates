<?php
/**
 * Mwangi Wangondu & Associates — Authentication, Rate Limiting & Password Reset Logic
 */

declare(strict_types=1);

function fetch_authenticated_user(int $userId): ?array
{
    try {
        $pdo = mwa_db();
        $stmt = $pdo->prepare(
            'SELECT u.id, u.role_id, u.department_id, u.full_name, u.email, u.job_title,
                    u.phone, u.office_extension, u.status, u.must_change_password,
                    u.is_demo, u.last_login_at, u.created_at,
                    r.slug AS role_slug, r.name AS role_name, r.is_system_admin,
                    d.slug AS department_slug, d.name AS department_name
             FROM users u
             INNER JOIN roles r ON r.id = u.role_id
             INNER JOIN departments d ON d.id = u.department_id
             WHERE u.id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $userId]);
        $row = $stmt->fetch();
        return $row ?: null;
    } catch (Throwable $e) {
        error_log('fetch_authenticated_user error: ' . $e->getMessage());
        return null;
    }
}

function current_user(): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }
    return fetch_authenticated_user((int)$_SESSION['user_id']);
}

function is_login_rate_limited(PDO $pdo, string $email, string $ip): bool
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) AS fail_count
         FROM login_attempts
         WHERE success = 0
           AND attempted_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 15 MINUTE)
           AND (email = :email OR ip_address = :ip)'
    );
    $stmt->execute([
        ':email' => strtolower($email),
        ':ip'    => $ip,
    ]);
    $row = $stmt->fetch();
    return $row && (int)$row['fail_count'] >= 5;
}

function record_login_attempt(PDO $pdo, string $email, string $ip, bool $success): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO login_attempts (email, ip_address, success, attempted_at)
         VALUES (:email, :ip, :success, UTC_TIMESTAMP())'
    );
    $stmt->execute([
        ':email'   => strtolower(substr($email, 0, 190)),
        ':ip'      => $ip,
        ':success' => $success ? 1 : 0,
    ]);
}

function attempt_login(string $email, string $password, bool $rememberEmail = false): array
{
    $normalizedEmail = strtolower(trim($email));
    $ip = client_ip();

    if ($normalizedEmail === '' || $password === '') {
        return ['ok' => false, 'error' => 'Please enter both your company email and password.'];
    }

    $pdo = mwa_db();

    if (is_login_rate_limited($pdo, $normalizedEmail, $ip)) {
        log_activity(null, 'login_rate_limited', 'auth', null, 'Blocked excessive failed login attempts for ' . $normalizedEmail);
        return ['ok' => false, 'error' => 'Too many failed sign-in attempts. Please wait 15 minutes or reset your password.'];
    }

    $stmt = $pdo->prepare(
        'SELECT u.id, u.email, u.password_hash, u.status, u.full_name, u.role_id, r.slug AS role_slug
         FROM users u
         INNER JOIN roles r ON r.id = u.role_id
         WHERE LOWER(u.email) = :email
         LIMIT 1'
    );
    $stmt->execute([':email' => $normalizedEmail]);
    $user = $stmt->fetch();

    if (!$user || empty($user['password_hash']) || $user['status'] !== 'active' || !password_verify($password, (string)$user['password_hash'])) {
        record_login_attempt($pdo, $normalizedEmail, $ip, false);
        log_activity($user ? (int)$user['id'] : null, 'login_failed', 'auth', $user ? (int)$user['id'] : null, 'Failed sign-in attempt for ' . $normalizedEmail);
        return ['ok' => false, 'error' => 'Invalid email address or password.'];
    }

    // Rehash transparently if PHP upgrades default algorithm cost
    if (password_needs_rehash((string)$user['password_hash'], PASSWORD_DEFAULT)) {
        $newHash = password_hash($password, PASSWORD_DEFAULT);
        $updHash = $pdo->prepare('UPDATE users SET password_hash = :hash WHERE id = :id');
        $updHash->execute([':hash' => $newHash, ':id' => (int)$user['id']]);
    }

    record_login_attempt($pdo, $normalizedEmail, $ip, true);

    session_regenerate_id(true);
    $_SESSION['user_id']          = (int)$user['id'];
    $_SESSION['last_activity_ts'] = time();
    $_SESSION['csrf_token']       = bin2hex(random_bytes(32));

    $upd = $pdo->prepare('UPDATE users SET last_login_at = UTC_TIMESTAMP() WHERE id = :id');
    $upd->execute([':id' => (int)$user['id']]);

    if ($rememberEmail) {
        setcookie('mwa_remember_email', $normalizedEmail, [
            'expires'  => time() + (86400 * 30),
            'path'     => '/',
            'secure'   => mwa_is_https(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    } else {
        setcookie('mwa_remember_email', '', [
            'expires'  => time() - 3600,
            'path'     => '/',
            'secure'   => mwa_is_https(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    log_activity((int)$user['id'], 'login_success', 'user', (int)$user['id'], 'Signed in to portal');

    $freshUser = fetch_authenticated_user((int)$user['id']);
    return ['ok' => true, 'user' => $freshUser];
}

function logout_user(): void
{
    $uid = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
    if ($uid !== null) {
        log_activity($uid, 'logout', 'user', $uid, 'Signed out of portal');
    }

    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires'  => time() - 42000,
            'path'     => $params['path'],
            'domain'   => $params['domain'],
            'secure'   => $params['secure'],
            'httponly' => $params['httponly'],
            'samesite' => $params['samesite'] ?? 'Lax',
        ]);
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}

function issue_account_token(int $userId, string $tokenType = 'password_reset', int $ttlMinutes = 60): string
{
    $pdo = mwa_db();
    $rawToken  = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $rawToken);

    $pdo->prepare('UPDATE password_resets SET used_at = UTC_TIMESTAMP() WHERE user_id = :uid AND token_type = :ttype AND used_at IS NULL')
        ->execute([':uid' => $userId, ':ttype' => $tokenType]);

    $expiresAt = gmdate('Y-m-d H:i:s', time() + (max(10, $ttlMinutes) * 60));

    $stmt = $pdo->prepare(
        'INSERT INTO password_resets (user_id, token_hash, token_type, expires_at, created_at)
         VALUES (:uid, :hash, :ttype, :expires_at, UTC_TIMESTAMP())'
    );
    $stmt->bindValue(':uid', $userId, PDO::PARAM_INT);
    $stmt->bindValue(':hash', $tokenHash, PDO::PARAM_STR);
    $stmt->bindValue(':ttype', $tokenType, PDO::PARAM_STR);
    $stmt->bindValue(':expires_at', $expiresAt, PDO::PARAM_STR);
    $stmt->execute();

    return $rawToken;
}

function verify_account_token(string $rawToken, string $tokenType): ?array
{
    if (!preg_match('/^[a-f0-9]{64}$/i', $rawToken)) {
        return null;
    }
    $pdo = mwa_db();
    $stmt = $pdo->prepare(
        'SELECT pr.id AS token_id, pr.user_id, pr.token_type, pr.expires_at,
                u.full_name, u.email, u.status, r.name AS role_name, d.name AS department_name
         FROM password_resets pr
         INNER JOIN users u ON u.id = pr.user_id
         INNER JOIN roles r ON r.id = u.role_id
         INNER JOIN departments d ON d.id = u.department_id
         WHERE pr.token_hash = :hash
           AND pr.token_type = :ttype
           AND pr.used_at IS NULL
           AND pr.expires_at > UTC_TIMESTAMP()
         LIMIT 1'
    );
    $stmt->execute([
        ':hash'  => hash('sha256', $rawToken),
        ':ttype' => $tokenType,
    ]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function consume_account_token(int $tokenId, int $userId, string $newPassword, bool $activateAccount = false): void
{
    $pdo = mwa_db();
    $hash = password_hash($newPassword, PASSWORD_DEFAULT);

    $pdo->beginTransaction();
    try {
        if ($activateAccount) {
            $stmt = $pdo->prepare(
                "UPDATE users
                 SET password_hash = :hash, status = 'active', must_change_password = 0, updated_at = UTC_TIMESTAMP()
                 WHERE id = :uid"
            );
        } else {
            $stmt = $pdo->prepare(
                'UPDATE users
                 SET password_hash = :hash, must_change_password = 0, updated_at = UTC_TIMESTAMP()
                 WHERE id = :uid'
            );
        }
        $stmt->execute([':hash' => $hash, ':uid' => $userId]);

        $pdo->prepare('UPDATE password_resets SET used_at = UTC_TIMESTAMP() WHERE id = :tid')
            ->execute([':tid' => $tokenId]);

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    log_activity(
        $userId,
        $activateAccount ? 'account_activated' : 'password_reset_completed',
        'user',
        $userId,
        $activateAccount ? 'Employee activated account and set initial password' : 'Password updated via secure reset token'
    );
}
