<?php
/**
 * POST /api/lead.php — stores a reservation lead from the landing-page form.
 * The visitor's browser opens WhatsApp at the same time, so this endpoint
 * answers quickly and never blocks the booking.
 */
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    json_out(['ok' => false, 'error' => 'method'], 405);
}
require_same_origin();
$in = read_json_body();

// Bot traps: honeypot filled or form sent impossibly fast → pretend success, store nothing.
if (clean_text($in['website'] ?? '', 200) !== '' || (int)($in['elapsed_ms'] ?? 0) < 1500) {
    json_out(['ok' => true]);
}

$errors = [];
$nama    = clean_text($in['nama'] ?? '', 80);
$wa      = preg_replace('/\D/', '', (string)($in['whatsapp'] ?? '')) ?? '';
$alamat  = clean_text($in['alamat'] ?? '', 300);
$gender  = clean_text($in['gender'] ?? '', 12);
$pkgId   = clean_text($in['package_id'] ?? '', 40);
$optIdx  = (int)($in['option_index'] ?? 0);
$tanggal = clean_text($in['tanggal'] ?? '', 10);
$jam     = clean_text($in['jam'] ?? '', 5);
$tekanan = clean_text($in['tekanan'] ?? 'Menyesuaikan', 20);
$catatan = clean_text($in['catatan'] ?? '', 500);

if (mb_strlen($nama) < 2) $errors[] = 'nama';
if (str_starts_with($wa, '0')) $wa = '62' . substr($wa, 1);
if (!preg_match('/^62\d{8,13}$/', $wa)) $errors[] = 'whatsapp';
if (mb_strlen($alamat) < 5) $errors[] = 'alamat';
if (!in_array($gender, ['Perempuan', 'Laki-laki'], true)) $errors[] = 'gender';
if (!in_array($tekanan, ['Lembut', 'Sedang', 'Kuat', 'Menyesuaikan'], true)) $tekanan = 'Menyesuaikan';

$cat = catalogue();
if (!isset($cat[$pkgId]) || !isset($cat[$pkgId]['options'][$optIdx])) {
    $errors[] = 'paket';
}

$d = DateTimeImmutable::createFromFormat('!Y-m-d', $tanggal);
if (!$d || $d->format('Y-m-d') !== $tanggal || $d < new DateTimeImmutable('yesterday')) {
    $errors[] = 'tanggal';
}
if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $jam)) $errors[] = 'jam';

if ($errors) {
    json_out(['ok' => false, 'error' => 'validation', 'fields' => $errors], 422);
}

$pdo = db();

// Rate limit: max 6 leads per visitor per hour.
$st = $pdo->prepare('SELECT COUNT(*) FROM leads WHERE ip_hash = ? AND created_at > ?');
$st->execute([ip_hash(), utc_ago('-1 hour')]);
if ((int)$st->fetchColumn() >= 6) {
    json_out(['ok' => false, 'error' => 'rate'], 429);
}

$opt  = $cat[$pkgId]['options'][$optIdx];
$attr = is_array($in['attr'] ?? null) ? $in['attr'] : [];

$st = $pdo->prepare('INSERT INTO leads
    (created_at, status, nama, whatsapp, alamat, gender, package_id, package_name, option_label, price,
     tanggal, jam, tekanan, catatan, utm_source, utm_medium, utm_campaign, referrer, landing, ip_hash, user_agent)
    VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
$st->execute([
    now_utc(), 'baru', $nama, $wa, $alamat, $gender, $pkgId, $cat[$pkgId]['name'], $opt['label'], $opt['price'],
    $tanggal, $jam, $tekanan, $catatan !== '' ? $catatan : null,
    clean_text($attr['utm_source'] ?? '', 120) ?: null,
    clean_text($attr['utm_medium'] ?? '', 120) ?: null,
    clean_text($attr['utm_campaign'] ?? '', 120) ?: null,
    clean_text($attr['referrer'] ?? '', 255) ?: null,
    clean_text($attr['landing'] ?? '', 255) ?: null,
    ip_hash(),
    clean_text($_SERVER['HTTP_USER_AGENT'] ?? '', 255) ?: null,
]);

json_out(['ok' => true, 'id' => (int)$pdo->lastInsertId()]);
