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

function admin_header(string $title, ?array $admin = null, string $active = ''): void
{
    $flash = $admin ? flash() : null;
    $GLOBALS['aurea_sidebar'] = (bool)$admin;
    $counts = [];
    $total = 0;
    if ($admin) {
        foreach (db()->query('SELECT status, COUNT(*) n FROM leads GROUP BY status') as $r) {
            $counts[$r['status']] = (int)$r['n'];
            $total += (int)$r['n'];
        }
    }
    $curStatus = $active === 'leads' ? (string)($_GET['status'] ?? '') : null;
    $item = static function (string $href, string $icon, string $label, bool $on, string $badge = '', string $extra = ''): string {
        return '<a href="' . e($href) . '"' . ($on ? ' class="on" aria-current="page"' : '') . $extra . '>'
            . '<svg class="ic" aria-hidden="true"><use href="#i-' . $icon . '"/></svg><span>' . e($label) . '</span>'
            . ($badge !== '' ? '<b class="badge">' . e($badge) . '</b>' : '') . '</a>';
    };
    ?><!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <meta name="theme-color" content="#f7f5f0">
  <title><?= e($title) ?> · Admin AUREA</title>
  <link rel="icon" href="/favicon.ico">
  <link rel="stylesheet" href="/admin/admin.css?v=5">
</head>
<body class="<?= $admin ? 'is-auth' : 'is-guest' ?>">
<?php if ($admin): ?>
<svg width="0" height="0" style="position:absolute" aria-hidden="true">
  <symbol id="i-grid" viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></symbol>
  <symbol id="i-inbox" viewBox="0 0 24 24"><path d="M3 13h5l1.5 3h5L16 13h5"/><path d="M5.5 5h13L21 13v6a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1v-6z"/></symbol>
  <symbol id="i-dot" viewBox="0 0 24 24"><circle cx="12" cy="12" r="4"/></symbol>
  <symbol id="i-download" viewBox="0 0 24 24"><path d="M12 4v11"/><path d="m7 10 5 5 5-5"/><path d="M4 19h16"/></symbol>
  <symbol id="i-key" viewBox="0 0 24 24"><circle cx="8" cy="15" r="4"/><path d="m11 12 9-9"/><path d="m16 7 3 3"/></symbol>
  <symbol id="i-external" viewBox="0 0 24 24"><path d="M14 4h6v6"/><path d="M20 4 11 13"/><path d="M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/></symbol>
  <symbol id="i-logout" viewBox="0 0 24 24"><path d="M15 4h4a1 1 0 0 1 1 1v14a1 1 0 0 1-1 1h-4"/><path d="M10 16l-4-4 4-4"/><path d="M6 12h10"/></symbol>
  <symbol id="i-menu" viewBox="0 0 24 24"><path d="M4 7h16M4 12h16M4 17h16"/></symbol>
  <symbol id="i-close" viewBox="0 0 24 24"><path d="M6 6l12 12M18 6 6 18"/></symbol>
</svg>
<div class="layout">
  <header class="mobilebar">
    <button type="button" class="menu-btn" aria-controls="sidebar" aria-expanded="false" aria-label="Buka menu"><svg class="ic" aria-hidden="true"><use href="#i-menu"/></svg></button>
    <a class="brand" href="/admin/"><img src="/assets/img/emblem-96.png" width="30" height="30" alt=""><span>AUREA <small>Admin</small></span></a>
  </header>
  <aside class="sidebar" id="sidebar" aria-label="Menu admin">
    <div class="side-top">
      <a class="brand" href="/admin/"><img src="/assets/img/emblem-96.png" width="36" height="36" alt=""><span>AUREA <small>Admin</small></span></a>
      <button type="button" class="close-btn" aria-label="Tutup menu"><svg class="ic" aria-hidden="true"><use href="#i-close"/></svg></button>
    </div>
    <nav class="side-nav">
      <p class="side-label">Menu</p>
      <?= $item('/admin/', 'grid', 'Dashboard', $active === 'dashboard') ?>
      <?= $item('/admin/leads.php', 'inbox', 'Semua leads', $curStatus === '', $total ? (string)$total : '') ?>
      <div class="sub">
        <?php foreach (LEAD_STATUSES as $k => $v): ?>
          <?= $item('/admin/leads.php?status=' . $k, 'dot', $v, $curStatus === $k, (string)($counts[$k] ?? 0), ' data-st="' . e($k) . '"') ?>
        <?php endforeach; ?>
      </div>
      <?= $item('/admin/export.php', 'download', 'Ekspor CSV', false) ?>
      <p class="side-label">Akun</p>
      <?= $item('/admin/password.php', 'key', 'Ganti password', $active === 'password') ?>
      <?= $item('/', 'external', 'Lihat situs', false, '', ' target="_blank" rel="noopener"') ?>
    </nav>
    <div class="side-foot">
      <span class="avatar" aria-hidden="true"><?= e(strtoupper(substr($admin['username'], 0, 1))) ?></span>
      <span class="who"><small>Masuk sebagai</small><?= e($admin['username']) ?></span>
      <form method="post" action="/admin/logout.php"><?= csrf_field() ?><button type="submit" class="icon-btn" title="Keluar" aria-label="Keluar"><svg class="ic" aria-hidden="true"><use href="#i-logout"/></svg></button></form>
    </div>
  </aside>
  <div class="scrim" hidden></div>
  <main class="content" id="top">
    <h1 class="page-title"><?= e($title) ?></h1>
<?php else: ?>
<main class="container">
<?php endif; ?>
<?php if ($flash): ?><p class="flash" role="status"><?= e($flash) ?></p><?php endif; ?>
<?php
}

function admin_footer(): void
{
    echo "\n</main>\n" . (!empty($GLOBALS['aurea_sidebar']) ? "</div>\n" : '') . "<script src=\"/admin/admin.js?v=2\" defer></script>\n</body>\n</html>\n";
}
