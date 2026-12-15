<?php
/**
 * POST /api/click.php — counts clicks on WhatsApp buttons (no personal data).
 * Sent with navigator.sendBeacon, so the response body is never read.
 */
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    json_out(['ok' => false], 405);
}
require_same_origin();
$in = read_json_body(4096);

$source = clean_text($in['source'] ?? '', 40);
if ($source === '' || !preg_match('/^[a-z0-9-]+$/', $source)) {
    json_out(['ok' => false], 422);
}
$pkg = clean_text($in['package'] ?? '', 40);
if ($pkg !== '' && !isset(catalogue()[$pkg])) {
    $pkg = '';
}

$pdo = db();
$st = $pdo->prepare('SELECT COUNT(*) FROM wa_clicks WHERE ip_hash = ? AND created_at > ?');
$st->execute([ip_hash(), utc_ago('-10 minutes')]);
if ((int)$st->fetchColumn() >= 30) {
    json_out(['ok' => true]); // silently drop floods
}

$attr = is_array($in['attr'] ?? null) ? $in['attr'] : [];
$st = $pdo->prepare('INSERT INTO wa_clicks (created_at, source, package_id, duration, utm_source, utm_medium, utm_campaign, referrer, ip_hash)
    VALUES (?,?,?,?,?,?,?,?,?)');
$st->execute([
    now_utc(), $source, $pkg ?: null,
    clean_text($in['duration'] ?? '', 40) ?: null,
    clean_text($attr['utm_source'] ?? '', 120) ?: null,
    clean_text($attr['utm_medium'] ?? '', 120) ?: null,
    clean_text($attr['utm_campaign'] ?? '', 120) ?: null,
    clean_text($attr['referrer'] ?? '', 255) ?: null,
    ip_hash(),
]);
json_out(['ok' => true]);
