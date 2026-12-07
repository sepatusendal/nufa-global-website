<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/nge-employee-ob/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
    ]);
    session_name('nufa_employee_sess');
    session_start();
}

require_once __DIR__ . '/../../lib/ratelimit.php';

// Failed logins are counted per IP (not per session, which an attacker can simply discard).
const LOGIN_BUCKET = 'portal-login';
const LOGIN_MAX_FAILURES = 8;
const LOGIN_WINDOW_SECONDS = 900;

function login_locked(): bool
{
    return rl_blocked(LOGIN_BUCKET, LOGIN_MAX_FAILURES, LOGIN_WINDOW_SECONDS);
}

function is_logged_in(): bool
{
    return !empty($_SESSION['employee_logged_in']);
}

function require_login(): void
{
    if (!is_logged_in()) {
        redirect('login.php');
    }
}

function attempt_login(string $username, string $password): bool
{
    if (login_locked()) {
        return false;
    }

    $username = strtolower(trim($username));
    foreach (read_employees() as $emp) {
        if (strtolower((string) ($emp['username'] ?? '')) !== $username) {
            continue;
        }
        if (!password_verify($password, (string) ($emp['password_hash'] ?? ''))) {
            rl_hit(LOGIN_BUCKET, LOGIN_WINDOW_SECONDS);
            usleep(400000);
            return false;
        }
        rl_reset(LOGIN_BUCKET);
        session_regenerate_id(true);
        $_SESSION['employee_logged_in'] = true;
        $_SESSION['employee_username'] = $emp['username'];
        $_SESSION['employee_name'] = $emp['name'] ?? $emp['username'];
        $_SESSION['employee_email'] = $emp['email'] ?? '';
        $_SESSION['employee_email_password'] = $emp['email_password'] ?? '';
        return true;
    }
    // Unknown username: count it as a failure too.
    rl_hit(LOGIN_BUCKET, LOGIN_WINDOW_SECONDS);
    usleep(400000);
    return false;
}

function logout_user(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}

function verify_csrf(): void
{
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        http_response_code(403);
        die('Sesi form kedaluwarsa atau tidak valid. Kembali dan coba lagi.');
    }
}
