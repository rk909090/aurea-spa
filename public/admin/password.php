<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';

$admin = require_admin();
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $cur = (string)($_POST['current'] ?? '');
    $new = (string)($_POST['new'] ?? '');
    $rep = (string)($_POST['repeat'] ?? '');

    $st = db()->prepare('SELECT password_hash FROM admins WHERE id = ?');
    $st->execute([$admin['id']]);
    $hash = (string)$st->fetchColumn();

    if (!password_verify($cur, $hash)) {
        $error = 'Password saat ini salah.';
    } elseif (strlen($new) < 12) {
        $error = 'Password baru minimal 12 karakter.';
    } elseif ($new !== $rep) {
        $error = 'Ulangi password baru tidak sama.';
    } else {
        db()->prepare('UPDATE admins SET password_hash = ? WHERE id = ?')
            ->execute([password_hash($new, PASSWORD_DEFAULT), $admin['id']]);
        session_regenerate_id(true);
        flash('Password berhasil diganti.');
        header('Location: /admin/');
        exit;
    }
}

admin_header('Ganti password', $admin, 'password');
?>
<section class="panel narrow">
  <p class="muted">Gunakan minimal 12 karakter, sebaiknya gabungan kata yang mudah Anda ingat tapi sulit ditebak orang lain.</p>
  <?php if ($error): ?><p class="alert" role="alert"><?= e($error) ?></p><?php endif; ?>
  <form method="post" class="stack">
    <?= csrf_field() ?>
    <label>Password saat ini<input type="password" name="current" autocomplete="current-password" required></label>
    <label>Password baru (min. 12 karakter)<input type="password" name="new" autocomplete="new-password" minlength="12" required></label>
    <label>Ulangi password baru<input type="password" name="repeat" autocomplete="new-password" minlength="12" required></label>
    <button class="btn" type="submit">Simpan password</button>
  </form>
</section>
<?php admin_footer();
