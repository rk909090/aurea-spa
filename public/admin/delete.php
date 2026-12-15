<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';

require_admin();
require_csrf();

$id = (int)($_POST['id'] ?? 0);
if ($id > 0) {
    db()->prepare('DELETE FROM leads WHERE id = ?')->execute([$id]);
    flash("Lead #$id dihapus permanen.");
}
$back = (string)($_POST['back'] ?? '');
parse_str($back, $q);
header('Location: /admin/leads.php?' . http_build_query($q));
exit;
