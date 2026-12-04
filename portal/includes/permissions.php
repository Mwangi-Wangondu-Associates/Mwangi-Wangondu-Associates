<?php
/**
 * Mwangi Wangondu & Associates — Role-Based Access Control (RBAC) Matrix & Guards
 */

declare(strict_types=1);

function role_permissions_map(): array
{
    return [
        'system_admin' => [
            'manage_users',
            'manage_departments',
            'manage_settings',
            'view_audit_logs',
            'manage_all_tasks',
            'create_tasks',
            'manage_all_documents',
            'upload_documents',
            'manage_announcements',
            'view_executive_overview',
            'view_all_departments',
            'view_directory',
            'manage_support_tickets',
            'manage_it_assets',
            'view_audit_workspace',
            'view_tax_workspace',
            'view_it_workspace',
            'view_marketing_workspace',
        ],
        'ceo' => [
            'view_executive_overview',
            'view_all_departments',
            'view_directory',
            'view_all_tasks',
            'create_tasks',
            'manage_announcements',
            'upload_documents',
            'view_company_documents',
            'view_audit_workspace',
            'view_tax_workspace',
            'view_it_workspace',
            'view_marketing_workspace',
        ],
        'audit_officer' => [
            'view_audit_workspace',
            'view_directory',
            'create_tasks',
            'upload_documents',
            'create_department_announcements',
        ],
        'tax_officer' => [
            'view_tax_workspace',
            'view_directory',
            'create_tasks',
            'upload_documents',
            'create_department_announcements',
        ],
        'it_admin' => [
            'view_it_workspace',
            'view_directory',
            'manage_support_tickets',
            'manage_it_assets',
            'assist_user_accounts',
            'create_tasks',
            'upload_documents',
            'create_department_announcements',
        ],
        'marketing_officer' => [
            'view_marketing_workspace',
            'view_directory',
            'create_tasks',
            'upload_documents',
            'create_department_announcements',
        ],
    ];
}

function has_permission(?array $user, string $permission): bool
{
    if (!$user || empty($user['role_slug'])) {
        return false;
    }
    $map = role_permissions_map();
    $perms = $map[$user['role_slug']] ?? [];
    return in_array($permission, $perms, true);
}

function is_system_admin(?array $user): bool
{
    return $user !== null && ($user['role_slug'] ?? '') === 'system_admin' && (int)($user['is_system_admin'] ?? 0) === 1;
}

function is_executive(?array $user): bool
{
    return $user !== null && in_array($user['role_slug'] ?? '', ['system_admin', 'ceo'], true);
}

function default_dashboard_path(array $user): string
{
    return match ($user['role_slug'] ?? '') {
        'system_admin'      => 'admin/dashboard.php',
        'ceo'               => 'departments/executive.php',
        'audit_officer'     => 'departments/audit.php',
        'tax_officer'       => 'departments/tax.php',
        'it_admin'          => 'departments/it.php',
        'marketing_officer' => 'departments/marketing.php',
        default             => 'employee/tasks.php',
    };
}

function can_view_document(array $user, array $doc): bool
{
    $userIsDemo = function_exists('mwa_is_demo_user')
        ? mwa_is_demo_user($user)
        : (((int)($user['is_demo'] ?? 0) === 1) || str_ends_with(strtolower((string)($user['email'] ?? '')), '.demo@mwangiwangonduandassociates.co.ke'));
    $docIsDemo = (int)($doc['is_demo'] ?? 0) === 1;
    if ($userIsDemo !== $docIsDemo) {
        return false;
    }

    if (is_system_admin($user)) {
        return true;
    }

    $visibility = $doc['visibility'] ?? 'department';
    $docDeptId  = isset($doc['department_id']) ? (int)$doc['department_id'] : null;
    $userDeptId = (int)($user['department_id'] ?? 0);

    if ((int)$doc['uploaded_by'] === (int)$user['id']) {
        return true;
    }

    if ($visibility === 'company') {
        return true;
    }

    if (is_executive($user)) {
        // Executive can review company, department, and executive/departmental documents across MWA
        return in_array($visibility, ['company', 'department', 'restricted'], true);
    }

    if ($visibility === 'department' && $docDeptId !== null && $docDeptId === $userDeptId) {
        return true;
    }

    return false;
}

function can_manage_task(array $user, array $task, array $assigneeIds = []): bool
{
    if (has_permission($user, 'manage_all_tasks') || is_executive($user)) {
        return true;
    }
    if ((int)$task['created_by'] === (int)$user['id']) {
        return true;
    }
    if (in_array((int)$user['id'], array_map('intval', $assigneeIds), true)) {
        return true;
    }
    if ((int)$task['department_id'] === (int)$user['department_id'] && has_permission($user, 'create_tasks')) {
        return true;
    }
    return false;
}

function require_login(bool $allowForcedPasswordPage = false): array
{
    if (!mwa_is_installed()) {
        redirect('setup.php');
    }

    $userId = $_SESSION['user_id'] ?? null;
    if (!$userId) {
        set_flash('info', 'Please sign in to access the MWA Employee Portal.');
        redirect('login.php');
    }

    // Enforce session idle timeout
    $timeoutMinutes = max(5, (int)mwa_get_setting('session_timeout_minutes', '45'));
    $lastActivity   = (int)($_SESSION['last_activity_ts'] ?? 0);
    if ($lastActivity > 0 && (time() - $lastActivity) > ($timeoutMinutes * 60)) {
        logout_user();
        set_flash('warning', 'Your session timed out due to inactivity. Please sign in again.');
        redirect('login.php');
    }
    $_SESSION['last_activity_ts'] = time();

    $user = fetch_authenticated_user((int)$userId);
    if (!$user || $user['status'] !== 'active') {
        logout_user();
        set_flash('error', 'Your account session is no longer active.');
        redirect('login.php');
    }

    if (!$allowForcedPasswordPage && (int)$user['must_change_password'] === 1) {
        set_flash('warning', 'For security, please set a new personal password before continuing.');
        redirect('employee/profile.php?force_password=1');
    }

    if (!headers_sent()) {
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
    }

    return $user;
}

function require_permission(string $permission): array
{
    $user = require_login();
    if (!has_permission($user, $permission)) {
        http_response_code(403);
        render_forbidden_page($user);
        exit;
    }
    return $user;
}

function require_roles(array $roleSlugs): array
{
    $user = require_login();
    if (!in_array($user['role_slug'], $roleSlugs, true)) {
        http_response_code(403);
        render_forbidden_page($user);
        exit;
    }
    return $user;
}

function render_forbidden_page(array $user): void
{
    $pageTitle = 'Access Restricted';
    $currentUser = $user;
    $activeNav = '';
    require PORTAL_ROOT . '/includes/header.php';
    echo '<div class="panel-card" style="max-width:640px;margin:2rem auto;">';
    echo '<div class="panel-header"><h2>Access Restricted (403)</h2></div>';
    echo '<div class="panel-body">';
    echo '<p>Your current role (<strong>' . e($user['role_name']) . '</strong>) does not permit access to this workspace or administrative operation.</p>';
    echo '<div style="margin-top:1.25rem;"><a class="btn btn-primary" href="' . e(portal_url(default_dashboard_path($user))) . '">Return to My Workspace</a></div>';
    echo '</div></div>';
    require PORTAL_ROOT . '/includes/footer.php';
}
