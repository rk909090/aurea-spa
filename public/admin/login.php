<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';

if (current_admin()) {
    header('Location: /admin/');
    exit;
}

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    if (login_blocked()) {
        $error = 'Terlalu banyak percobaan gagal. Coba lagi dalam 15 menit.';
    } else {
        $u = clean_text($_POST['username'] ?? '', 40);
        $p = (string)($_POST['password'] ?? '');
        if ($u !== '' && $p !== '' && attempt_login($u, $p)) {
            header('Location: /admin/');
            exit;
        }
        usleep(400000);
        $error = 'Username atau password salah.';
    }
}

admin_header('Masuk');
?>
<section class="login-card">
  <img src="/assets/img/emblem-192.png" width="72" height="72" alt="AUREA">
  <h1>Admin AUREA</h1>
  <p class="muted">Masuk untuk melihat data leads reservasi.</p>
  <?php if ($error): ?><p class="alert" role="alert"><?= e($error) ?></p><?php endif; ?>
  <form method="post" autocomplete="on">
    <?= csrf_field() ?>
    <label>Username<input name="username" autocomplete="username" required maxlength="40" autofocus></label>
    <label>Password<input name="password" type="password" autocomplete="current-password" required></label>
    <button class="btn" type="submit">Masuk</button>
  </form>
</section>
<?php admin_footer();
