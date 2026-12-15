<?php
declare(strict_types=1);
require __DIR__ . '/../app/leads.php';

$admin = require_admin();
$pdo = db();

/* ---------- headline numbers ---------- */
$count = static function (string $sql, array $p = []) use ($pdo): int {
    $st = $pdo->prepare($sql);
    $st->execute($p);
    return (int)$st->fetchColumn();
};
$today = local_day_start_utc('today');
$d7    = local_day_start_utc('-6 days');
$d30   = local_day_start_utc('-29 days');
$stats = [
    'Leads hari ini'       => $count('SELECT COUNT(*) FROM leads WHERE created_at >= ?', [$today]),
    'Leads 7 hari'         => $count('SELECT COUNT(*) FROM leads WHERE created_at >= ?', [$d7]),
    'Leads 30 hari'        => $count('SELECT COUNT(*) FROM leads WHERE created_at >= ?', [$d30]),
    'Belum ditindaklanjuti'=> $count("SELECT COUNT(*) FROM leads WHERE status = 'baru'"),
    'Klik WhatsApp 7 hari' => $count('SELECT COUNT(*) FROM wa_clicks WHERE created_at >= ?', [$d7]),
    'Total leads'          => $count('SELECT COUNT(*) FROM leads'),
];

$cat = catalogue();
$st = $pdo->prepare('SELECT package_id, COUNT(*) n FROM leads WHERE created_at >= ? GROUP BY package_id ORDER BY n DESC');
$st->execute([$d30]);
$topLeads = $st->fetchAll();
$st = $pdo->prepare('SELECT source, COUNT(*) n FROM wa_clicks WHERE created_at >= ? GROUP BY source ORDER BY n DESC');
$st->execute([$d30]);
$topClicks = $st->fetchAll();
$st = $pdo->prepare("SELECT COALESCE(utm_source, '(langsung / tanpa UTM)') src, COUNT(*) n FROM leads WHERE created_at >= ? GROUP BY src ORDER BY n DESC");
$st->execute([$d30]);
$topSrc = $st->fetchAll();

$st = $pdo->query("SELECT id, nama, package_name, option_label, tanggal, jam, created_at FROM leads WHERE status = 'baru' ORDER BY created_at DESC, id DESC LIMIT 5");
$newest = $st->fetchAll();

admin_header('Dashboard', $admin, 'dashboard');
?>
<section class="stats" aria-label="Ringkasan">
  <?php foreach ($stats as $label => $n): ?>
    <div class="stat"><span><?= e($label) ?></span><strong><?= number_format($n, 0, ',', '.') ?></strong></div>
  <?php endforeach; ?>
</section>

<section class="insights">
  <div class="panel">
    <h2>Paket paling diminati <small>leads 30 hari</small></h2>
    <?php if (!$topLeads): ?><p class="muted">Belum ada data.</p><?php else: ?>
    <table class="mini"><tbody>
      <?php foreach ($topLeads as $r): ?><tr><td><?= e($cat[$r['package_id']]['name'] ?? $r['package_id']) ?></td><td class="num"><?= (int)$r['n'] ?></td></tr><?php endforeach; ?>
    </tbody></table><?php endif; ?>
  </div>
  <div class="panel">
    <h2>Klik tombol WhatsApp <small>30 hari, per posisi tombol</small></h2>
    <?php if (!$topClicks): ?><p class="muted">Belum ada data.</p><?php else: ?>
    <table class="mini"><tbody>
      <?php foreach ($topClicks as $r): ?><tr><td><?= e($r['source']) ?></td><td class="num"><?= (int)$r['n'] ?></td></tr><?php endforeach; ?>
    </tbody></table><?php endif; ?>
  </div>
  <div class="panel">
    <h2>Sumber leads <small>utm_source, 30 hari</small></h2>
    <?php if (!$topSrc): ?><p class="muted">Belum ada data.</p><?php else: ?>
    <table class="mini"><tbody>
      <?php foreach ($topSrc as $r): ?><tr><td><?= e($r['src']) ?></td><td class="num"><?= (int)$r['n'] ?></td></tr><?php endforeach; ?>
    </tbody></table><?php endif; ?>
  </div>
</section>

<section class="panel">
  <div class="list-head">
    <h2>Perlu ditindaklanjuti <small>leads berstatus Baru, terbaru</small></h2>
    <a class="btn btn-ghost btn-sm" href="/admin/leads.php?status=baru">Lihat semua</a>
  </div>
  <?php if (!$newest): ?>
    <p class="empty">Tidak ada leads baru. Semua sudah ditindaklanjuti.</p>
  <?php else: ?>
  <ul class="quick">
    <?php foreach ($newest as $r): ?>
    <li>
      <span class="q-main"><a href="/admin/leads.php?<?= e(http_build_query(['q' => $r['nama']])) ?>"><strong><?= e($r['nama']) ?></strong></a><span class="muted"><?= e($r['package_name']) ?> · <?= e($r['option_label']) ?></span></span>
      <span class="q-when"><span class="muted">Jadwal</span><?= e(id_date($r['tanggal'])) ?>, <?= e(str_replace(':', '.', (string)$r['jam'])) ?></span>
      <span class="q-in muted">Masuk <?= e(local_time($r['created_at'])) ?></span>
    </li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
</section>
<?php admin_footer();
