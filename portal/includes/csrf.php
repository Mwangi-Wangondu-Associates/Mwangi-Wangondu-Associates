<?php
/**
 * Mwangi Wangondu & Associates — CSRF Protection Helpers
 */

declare(strict_types=1);

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function csrf_verify(?string $submittedToken = null): bool
{
    $sessionToken = $_SESSION['csrf_token'] ?? '';
    if (!is_string($sessionToken) || $sessionToken === '') {
        return false;
    }

    if ($submittedToken === null) {
        $submittedToken = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    }

    if (!is_string($submittedToken) || $submittedToken === '') {
        return false;
    }

    return hash_equals($sessionToken, $submittedToken);
}

function require_valid_csrf(?string $redirectOnFailure = null): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        exit('Method Not Allowed');
    }

    if (!csrf_verify()) {
        if ($redirectOnFailure !== null) {
            set_flash('error', 'Your security token expired. Please submit the form again.');
            redirect($redirectOnFailure);
        }
        http_response_code(403);
        exit('Invalid or expired security token.');
    }
}
