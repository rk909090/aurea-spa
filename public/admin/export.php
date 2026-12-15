<?php
declare(strict_types=1);
require __DIR__ . '/../app/leads.php';

require_admin();
[$where, $params] = lead_filters($_GET);

$st = db()->prepare("SELECT * FROM leads $where ORDER BY created_at DESC, id DESC");
$st->execute($params);

$filename = 'aurea-leads-' . date('Ymd-His') . '.csv';
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');

$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // BOM so Excel reads UTF-8
$cols = ['id' => 'ID', 'created_at' => 'Masuk', 'status' => 'Status', 'nama' => 'Nama', 'whatsapp' => 'WhatsApp',
    'alamat' => 'Alamat', 'gender' => 'Gender', 'package_name' => 'Paket', 'option_label' => 'Pilihan', 'price' => 'Harga',
    'tanggal' => 'Tanggal', 'jam' => 'Jam', 'tekanan' => 'Tekanan', 'catatan' => 'Catatan', 'admin_note' => 'Catatan admin',
    'utm_source' => 'utm_source', 'utm_medium' => 'utm_medium', 'utm_campaign' => 'utm_campaign', 'referrer' => 'Referrer'];
fputcsv($out, array_values($cols), ',', '"', '\\');

// Neutralise spreadsheet formulas (CSV injection).
$safe = static fn($v) => is_string($v) && $v !== '' && strpbrk($v[0], "=+-@\t\r") !== false ? "'" . $v : $v;

while ($r = $st->fetch()) {
    $line = [];
    foreach (array_keys($cols) as $k) {
        $v = $r[$k];
        if ($k === 'created_at') $v = local_time($v, 'Y-m-d H:i');
        if ($k === 'status') $v = LEAD_STATUSES[$v] ?? $v;
        $line[] = $safe($v);
    }
    fputcsv($out, $line, ',', '"', '\\');
}
fclose($out);
