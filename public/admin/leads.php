<?php
declare(strict_types=1);
require __DIR__ . '/../app/leads.php';

$admin = require_admin();
$pdo = db();
$cat = catalogue();
$count = static function (string $sql, array $p = []) use ($pdo): int {
    $st = $pdo->prepare($sql);
    $st->execute($p);
    return (int)$st->fetchColumn();
};

/* ---------- list ---------- */
[$where, $params, $f] = lead_filters($_GET);
$perPage = 25;
$total = $count("SELECT COUNT(*) FROM leads $where", $params);
$pages = max(1, (int)ceil($total / $perPage));
$page  = min($pages, max(1, (int)($_GET['page'] ?? 1)));
$offset = ($page - 1) * $perPage;
$st = $pdo->prepare("SELECT * FROM leads $where ORDER BY created_at DESC, id DESC LIMIT $perPage OFFSET $offset");
$st->execute($params);
$rows = $st->fetchAll();

$qs = static fn(array $extra = []) => http_build_query(array_filter(array_merge($f, $extra), static fn($v) => $v !== '' && $v !== null));

$title = $f['status'] !== '' ? 'Leads: ' . (LEAD_STATUSES[$f['status']] ?? '') : 'Leads';
admin_header($title, $admin, 'leads');
?>
<section class="panel">
  <div class="list-head">
    <h2>Data leads <small><?= number_format($total, 0, ',', '.') ?> data</small></h2>
    <a class="btn btn-ghost" href="/admin/export.php?<?= e($qs()) ?>">Ekspor CSV</a>
  </div>
  <form class="filters" method="get">
    <input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="Cari nama, nomor, alamat…" aria-label="Cari">
    <select name="status" aria-label="Status">
      <option value="">Semua status</option>
      <?php foreach (LEAD_STATUSES as $k => $v): ?><option value="<?= e($k) ?>"<?= $f['status'] === $k ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
    </select>
    <select name="paket" aria-label="Paket">
      <option value="">Semua paket</option>
      <?php foreach ($cat as $id => $p): ?><option value="<?= e($id) ?>"<?= $f['paket'] === $id ? ' selected' : '' ?>><?= e($p['name']) ?></option><?php endforeach; ?>
    </select>
    <label class="inline">Dari <input type="date" name="from" value="<?= e($f['from']) ?>"></label>
    <label class="inline">Sampai <input type="date" name="to" value="<?= e($f['to']) ?>"></label>
    <button class="btn" type="submit">Terapkan</button>
    <a class="reset" href="/admin/leads.php">Reset</a>
  </form>

  <?php if (!$rows): ?>
    <p class="empty">Belum ada leads<?= $where ? ' yang cocok dengan filter' : '' ?>.</p>
  <?php else: ?>
  <div class="table-scroll">
  <table class="leads">
    <thead><tr>
      <th>Masuk</th><th>Pelanggan</th><th>Layanan</th><th>Jadwal</th><th>Sumber</th><th>Status &amp; catatan admin</th>
    </tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr class="st-<?= e($r['status']) ?>">
        <td data-label="Masuk"><span class="nowrap"><?= e(local_time($r['created_at'])) ?></span><span class="id">#<?= (int)$r['id'] ?></span></td>
        <td data-label="Pelanggan">
          <strong><?= e($r['nama']) ?></strong> <span class="tag"><?= e($r['gender']) ?></span><br>
          <a class="wa" href="<?= e(wa_chat_link($r['whatsapp'], $r['nama'])) ?>" target="_blank" rel="noopener">+<?= e($r['whatsapp']) ?></a><br>
          <span class="muted"><?= e($r['alamat']) ?></span>
        </td>
        <td data-label="Layanan">
          <strong><?= e($r['package_name']) ?></strong><br>
          <span class="muted"><?= e($r['option_label']) ?></span><br>
          <span class="price"><?= e(rupiah($r['price'] !== null ? (int)$r['price'] : null)) ?></span> · Tekanan: <?= e($r['tekanan']) ?>
          <?php if ($r['catatan']): ?><p class="note">“<?= e($r['catatan']) ?>”</p><?php endif; ?>
        </td>
        <td data-label="Jadwal" class="nowrap"><?= e(id_date($r['tanggal'])) ?><br><?= e(str_replace(':', '.', (string)$r['jam'])) ?></td>
        <td data-label="Sumber" class="src">
          <?= e($r['utm_source'] ?: '—') ?><?= $r['utm_campaign'] ? '<br><span class="muted">' . e($r['utm_campaign']) . '</span>' : '' ?>
          <?php if ($r['referrer']): ?><br><span class="muted" title="<?= e($r['referrer']) ?>"><?= e(parse_url($r['referrer'], PHP_URL_HOST) ?: $r['referrer']) ?></span><?php endif; ?>
        </td>
        <td data-label="Status">
          <form method="post" action="/admin/update.php" class="status-form">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
            <input type="hidden" name="back" value="<?= e($qs(['page' => $page])) ?>">
            <select name="status" aria-label="Status lead #<?= (int)$r['id'] ?>">
              <?php foreach (LEAD_STATUSES as $k => $v): ?><option value="<?= e($k) ?>"<?= $r['status'] === $k ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
            </select>
            <textarea name="admin_note" rows="2" maxlength="500" placeholder="Catatan admin (mis. terapis, total, transport)"><?= e($r['admin_note']) ?></textarea>
            <button class="btn btn-sm" type="submit">Simpan</button>
          </form>
          <form method="post" action="/admin/delete.php" class="delete-form" data-confirm="Hapus permanen lead #<?= (int)$r['id'] ?> (<?= e($r['nama']) ?>)? Data tidak bisa dikembalikan.">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
            <input type="hidden" name="back" value="<?= e($qs(['page' => $page])) ?>">
            <button class="linkish danger" type="submit">Hapus lead</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?php if ($pages > 1): ?>
  <nav class="pager" aria-label="Halaman">
    <?php if ($page > 1): ?><a href="?<?= e($qs(['page' => $page - 1])) ?>">&larr; Sebelumnya</a><?php endif; ?>
    <span>Halaman <?= $page ?> dari <?= $pages ?></span>
    <?php if ($page < $pages): ?><a href="?<?= e($qs(['page' => $page + 1])) ?>">Berikutnya &rarr;</a><?php endif; ?>
  </nav>
  <?php endif; ?>
  <?php endif; ?>
  <p class="muted tz">Waktu ditampilkan dalam zona <?= e(date_default_timezone_get()) ?>.</p>
</section>
<?php admin_footer();
