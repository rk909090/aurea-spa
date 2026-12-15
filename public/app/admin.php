<?php
/** Admin session, CSRF, login throttling and page layout. */
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';

const SESSION_IDLE_SECONDS = 4 * 3600;
const LOGIN_MAX_FAILS = 5;          // per IP within the window
const LOGIN_WINDOW = '-15 minutes';

function admin_session_start(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $https = (($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_name('aurea_admin');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/admin',
        'secure'   => $https,
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
    ini_set('session.use_strict_mode', '1');
    session_start();

    header('X-Robots-Tag: noindex, nofollow');
    header('Cache-Control: no-store, private');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
}

function current_admin(): ?array
{
    admin_session_start();
    if (empty($_SESSION['admin_id'])) {
        return null;
    }
    if (time() - (int)($_SESSION['last_seen'] ?? 0) > SESSION_IDLE_SECONDS) {
        admin_logout();
        return null;
    }
    $_SESSION['last_seen'] = time();
    return ['id' => (int)$_SESSION['admin_id'], 'username' => (string)$_SESSION['admin_user']];
}

function require_admin(): array
{
    $a = current_admin();
    if (!$a) {
        header('Location: /admin/login.php');
        exit;
    }
    return $a;
}

function admin_logout(): void
{
    admin_session_start();
    $_SESSION = [];
    session_regenerate_id(true);
    session_destroy();
}

function csrf_token(): string
{
    admin_session_start();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function require_csrf(): void
{
    admin_session_start();
    $sent = (string)($_POST['csrf'] ?? '');
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $sent)) {
        http_response_code(400);
        exit('Sesi formulir kedaluwarsa. Muat ulang halaman dan coba lagi.');
    }
}

function login_blocked(): bool
{
    $st = db()->prepare('SELECT COUNT(*) FROM login_attempts WHERE ip_hash = ? AND attempted_at > ?');
    $st->execute([ip_hash(), utc_ago(LOGIN_WINDOW)]);
    return (int)$st->fetchColumn() >= LOGIN_MAX_FAILS;
}

function attempt_login(string $username, string $password): bool
{
    $pdo = db();
    $st = $pdo->prepare('SELECT id, username, password_hash FROM admins WHERE username = ?');
    $st->execute([$username]);
    $row = $st->fetch();
    // Verify against a dummy hash when the user is unknown, so timing does not reveal usernames.
    $hash = $row['password_hash'] ?? '$2y$12$0000000000000000000000.000000000000000000000000000000';
    $ok = password_verify($password, $hash) && $row;
    if (!$ok) {
        $pdo->prepare('INSERT INTO login_attempts (ip_hash, username, attempted_at) VALUES (?,?,?)')
            ->execute([ip_hash(), mb_substr($username, 0, 40), now_utc()]);
        return false;
    }
    if (password_needs_rehash($row['password_hash'], PASSWORD_DEFAULT)) {
        $pdo->prepare('UPDATE admins SET password_hash = ? WHERE id = ?')
            ->execute([password_hash($password, PASSWORD_DEFAULT), $row['id']]);
    }
    $pdo->prepare('UPDATE admins SET last_login_at = ? WHERE id = ?')->execute([now_utc(), $row['id']]);
    $pdo->prepare('DELETE FROM login_attempts WHERE ip_hash = ?')->execute([ip_hash()]);

    admin_session_start();
    session_regenerate_id(true);
    $_SESSION['admin_id'] = (int)$row['id'];
    $_SESSION['admin_user'] = $row['username'];
    $_SESSION['last_seen'] = time();
    unset($_SESSION['csrf']);
    return true;
}

function flash(?string $msg = null): ?string
{
    admin_session_start();
    if ($msg !== null) {
        $_SESSION['flash'] = $msg;
        return null;
    }
    $m = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $m;
}

function admin_header(string $title, ?array $admin = null): void
{
    $flash = $admin ? flash() : null;
    ?><!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title><?= e($title) ?> · Admin AUREA</title>
  <link rel="icon" href="/favicon.ico">
  <link rel="stylesheet" href="/admin/admin.css?v=4">
</head>
<body class="<?= $admin ? 'is-auth' : 'is-guest' ?>">
<?php if ($admin): ?>
<header class="topbar">
  <a class="brand" href="/admin/"><img src="/assets/img/emblem-96.png" width="34" height="34" alt=""><span>AUREA <small>Admin</small></span></a>
  <nav>
    <a href="/admin/">Leads</a>
    <a href="/admin/password.php">Ganti password</a>
    <a href="/" target="_blank" rel="noopener">Lihat situs</a>
    <form method="post" action="/admin/logout.php"><?= csrf_field() ?><button type="submit" class="linkish">Keluar (<?= e($admin['username']) ?>)</button></form>
  </nav>
</header>
<?php endif; ?>
<main class="container">
<?php if ($flash): ?><p class="flash" role="status"><?= e($flash) ?></p><?php endif; ?>
<?php
}

function admin_footer(): void
{
    echo "\n</main>\n<script src=\"/admin/admin.js?v=1\" defer></script>\n</body>\n</html>\n";
}
