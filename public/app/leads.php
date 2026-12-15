<?php
/** Lead filters shared by the dashboard and the CSV export. */
declare(strict_types=1);
require_once __DIR__ . '/admin.php';

/** @return array{0:string,1:array,2:array} [WHERE sql, params, normalized filters] */
function lead_filters(array $q): array
{
    $f = [
        'q'      => clean_text($q['q'] ?? '', 80),
        'status' => array_key_exists($q['status'] ?? '', LEAD_STATUSES) ? $q['status'] : '',
        'from'   => preg_match('/^\d{4}-\d{2}-\d{2}$/', $q['from'] ?? '') ? $q['from'] : '',
        'to'     => preg_match('/^\d{4}-\d{2}-\d{2}$/', $q['to'] ?? '') ? $q['to'] : '',
        'paket'  => isset(catalogue()[$q['paket'] ?? '']) ? $q['paket'] : '',
    ];
    $w = [];
    $p = [];
    if ($f['q'] !== '') {
        $w[] = '(nama LIKE ? OR whatsapp LIKE ? OR alamat LIKE ? OR catatan LIKE ?)';
        $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $f['q']) . '%';
        array_push($p, $like, $like, $like, $like);
    }
    if ($f['status'] !== '') { $w[] = 'status = ?'; $p[] = $f['status']; }
    if ($f['paket'] !== '')  { $w[] = 'package_id = ?'; $p[] = $f['paket']; }
    if ($f['from'] !== '')   { $w[] = 'created_at >= ?'; $p[] = local_day_start_utc($f['from']); }
    if ($f['to'] !== '')     { $w[] = 'created_at < ?'; $p[] = local_day_start_utc($f['to'] . ' +1 day'); }
    return [$w ? 'WHERE ' . implode(' AND ', $w) : '', $p, $f];
}

function wa_chat_link(string $number, string $nama): string
{
    $msg = "Halo kak {$nama}, terima kasih sudah reservasi di AUREA Home Spa 😊";
    return 'https://wa.me/' . rawurlencode($number) . '?text=' . rawurlencode($msg);
}
