<?php
/**
 * auth.php
 * Minimal single/multi-admin session auth for the BP tracker.
 * No external dependencies - just PHP sessions + a users table in the
 * same SQLite database.
 */

declare(strict_types=1);
require_once __DIR__ . '/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        // 'secure' => true, // uncomment once you're confirmed to be on HTTPS
    ]);
    session_start();
}

function ensure_users_table(PDO $pdo): void
{
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            username TEXT NOT NULL UNIQUE,
            password_hash TEXT NOT NULL,
            notify_email TEXT,
            created_at TEXT NOT NULL DEFAULT (datetime(\'now\'))
        );'
    );
    // Migration for installs created before "notify_email" existed.
    $cols = $pdo->query('PRAGMA table_info(users)')->fetchAll(PDO::FETCH_ASSOC);
    $hasCol = false;
    foreach ($cols as $c) {
        if ($c['name'] === 'notify_email') { $hasCol = true; break; }
    }
    if (!$hasCol) {
        $pdo->exec('ALTER TABLE users ADD COLUMN notify_email TEXT');
    }
}

function has_any_user(PDO $pdo): bool
{
    ensure_users_table($pdo);
    return (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0;
}

function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

/** Call at the top of any page that requires a logged-in user. */
function require_login(): void
{
    ensure_users_table(get_db());
    if (!current_user()) {
        header('Location: login.php');
        exit;
    }
}

function login_user(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['user'] = ['id' => (int)$user['id'], 'username' => $user['username']];
}

function logout_user(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

/** Basic login throttling to slow down brute-force guesses. */
function too_many_attempts(): bool
{
    $win = $_SESSION['login_throttle'] ?? ['count' => 0, 'first' => time()];
    if (time() - $win['first'] > 300) { // reset every 5 minutes
        $win = ['count' => 0, 'first' => time()];
    }
    return $win['count'] >= 8;
}

function register_failed_attempt(): void
{
    $win = $_SESSION['login_throttle'] ?? ['count' => 0, 'first' => time()];
    if (time() - $win['first'] > 300) {
        $win = ['count' => 0, 'first' => time()];
    }
    $win['count']++;
    $_SESSION['login_throttle'] = $win;
}

function clear_attempts(): void
{
    unset($_SESSION['login_throttle']);
}

// --- CSRF helpers ---
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
}

function csrf_verify(): bool
{
    $token = $_POST['csrf'] ?? '';
    return is_string($token) && !empty($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $token);
}
