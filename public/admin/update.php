<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';

require_admin();
require_csrf();

$id = (int)($_POST['id'] ?? 0);
$status = (string)($_POST['status'] ?? '');
$note = clean_text($_POST['admin_note'] ?? '', 500);

if ($id > 0 && array_key_exists($status, LEAD_STATUSES)) {
    $st = db()->prepare('UPDATE leads SET status = ?, admin_note = ?, updated_at = ? WHERE id = ?');
    $st->execute([$status, $note !== '' ? $note : null, now_utc(), $id]);
    flash("Lead #$id disimpan.");
}

// Only return to the leads list with its own query string (no open redirect).
$back = (string)($_POST['back'] ?? '');
parse_str($back, $q);
header('Location: /admin/leads.php?' . http_build_query($q) . "#top");
exit;
