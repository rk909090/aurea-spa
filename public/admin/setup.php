<?php
/**
 * One-time creation of the first admin account.
 * Available only while the admins table is empty. Submitting requires the
 * setup_token from app/config.php. Once an admin exists this page is a 404.
 */
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';

admin_session_start();
$pdo = db();
$hasAdmin = (int)$pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn() > 0;
$token = (string)(config()['setup_token'] ?? '');

if ($hasAdmin || $token === '') {
    http_response_code(404);
    exit('Not found');
}

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (login_blocked()) {
        $error = 'Terlalu banyak percobaan. Coba lagi dalam 15 menit.';
    } elseif (!hash_equals($token, trim((string)($_POST['token'] ?? '')))) {
        $pdo->prepare('INSERT INTO login_attempts (ip_hash, username, attempted_at) VALUES (?,?,?)')
            ->execute([ip_hash(), 'setup', now_utc()]);
        $error = 'Kode setup salah.';
    } else {
        $user = clean_text($_POST['username'] ?? '', 40);
        $pass = (string)($_POST['password'] ?? '');
        $rep  = (string)($_POST['repeat'] ?? $pass);
        if (!preg_match('/^[A-Za-z0-9_.-]{3,40}$/', $user)) {
            $error = 'Username 3–40 karakter: huruf, angka, titik, garis bawah atau tanda minus.';
        } elseif (strlen($pass) < 12) {
            $error = 'Password minimal 12 karakter.';
        } elseif ($pass !== $rep) {
            $error = 'Ulangi password tidak sama.';
        } else {
            $pdo->prepare('INSERT INTO admins (username, password_hash, created_at) VALUES (?,?,?)')
                ->execute([$user, password_hash($pass, PASSWORD_DEFAULT), now_utc()]);
            admin_header('Admin dibuat');
            echo '<section class="login-card"><h1>Admin dibuat ✔</h1><p class="muted">Halaman setup ini sekarang nonaktif.</p>'
               . '<p><a class="btn" href="/admin/login.php">Masuk ke dashboard</a></p></section>';
            admin_footer();
            exit;
        }
    }
}

admin_header('Setup admin');
?>
<section class="login-card setup-card">
  <img src="/assets/img/emblem-192.png" width="72" height="72" alt="AUREA">
  <h1>Buat akun admin pertama</h1>
  <p class="muted">Halaman ini hanya bisa dipakai sekali. Kode setup ada di file <code>ADMIN-SETUP.txt</code> milik pemilik situs.</p>
  <?php if ($error): ?><p class="alert" role="alert"><?= e($error) ?></p><?php endif; ?>
  <form method="post" autocomplete="off">
    <label>Kode setup<input name="token" required autocomplete="off" spellcheck="false"></label>
    <label>Username<input name="username" required maxlength="40" pattern="[A-Za-z0-9_.\-]{3,40}" autocomplete="username"></label>
    <label>Password (min. 12 karakter)<input name="password" type="password" minlength="12" required autocomplete="new-password"></label>
    <label>Ulangi password<input name="repeat" type="password" minlength="12" required autocomplete="new-password"></label>
    <button class="btn" type="submit">Buat admin</button>
  </form>
</section>
<?php admin_footer();
