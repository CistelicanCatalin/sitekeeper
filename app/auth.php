<?php
declare(strict_types=1);

function start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    session_name('sitekeeper');
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    ]);
    session_start();
}

function current_user(): ?array
{
    $id = $_SESSION['user_id'] ?? null;
    return $id ? q_one('SELECT id, email FROM users WHERE id = ?', [$id]) : null;
}

function require_login(): array
{
    $user = current_user();
    if (!$user) {
        redirect('?p=login');
    }
    return $user;
}

/**
 * Checks credentials with a simple brake on guessing: after 5 failed attempts
 * from the same session or IP, further attempts are refused for 15 minutes.
 */
function attempt_login(string $email, string $password): bool|string
{
    $key = 'login_fail_' . sha1($_SERVER['REMOTE_ADDR'] ?? 'cli');
    $state = json_decode((string) setting($key, '{}'), true) ?: [];
    if (($state['count'] ?? 0) >= 5 && time() - ($state['last'] ?? 0) < 900) {
        return 'Too many failed attempts. Try again in 15 minutes.';
    }
    $user = q_one('SELECT id, password_hash FROM users WHERE email = ?', [mb_strtolower(trim($email))]);
    if ($user && password_verify($password, $user['password_hash'])) {
        setting_set($key, null);
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $user['id'];
        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
            q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $user['id']]);
        }
        return true;
    }
    setting_set($key, json_encode(['count' => ($state['count'] ?? 0) + 1, 'last' => time()]));
    usleep(400000);
    return false;
}

function logout(): void
{
    $_SESSION = [];
    session_destroy();
}
