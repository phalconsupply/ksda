<?php
require_once __DIR__ . '/includes/khaosat.php';
ks_ensure_tables();
$u = ks_require_login();
if (!$u['admin']) { header('Location: ' . ks_link('')); exit; }
$units = db()->query('SELECT * FROM ks_units ORDER BY stt')->fetchAll();
$accs = ks_unit_accounts();
$resp = [];
foreach (db()->query('SELECT unit_id, form, status, updated_at, data FROM ks_responses') as $r) $resp[$r['unit_id']][$r['form']] = $r;
$cnt = ['hientrang' => 0, 'muasam' => 0];
foreach ($resp as $x) foreach ($x as $f => $r) if ($r['status'] === 'submitted') $cnt[$f]++;
$badge = function ($r) {
    if (!$r) return '<span class="ks-badge none">Chưa điền</span>';
    return $r['status'] === 'submitted' ? '<span class="ks-badge ok">Đã gửi</span>' : '<span class="ks-badge warn">Đang điền</span>';
};
ks_head('Quản trị khảo sát'); ?>
<div class="ks-title">
  <div><h1>Tiến độ khảo sát</h1>
  <p class="muted">Đã gửi: Phiếu 1 <b><?= $cnt['hientrang'] ?></b>/<?= count($units) ?> · Phiếu 2 <b><?= $cnt['muasam'] ?></b>/<?= count($units) ?></p></div>
  <a class="ks-btn primary" href="<?= e(ks_link('api') . '?export=xlsx') ?>">Xuất Excel</a>
</div>
<div class="ks-card ks-scroll">
<table class="ks-table">
  <thead><tr><th>STT</th><th>Đơn vị</th><th>Tài khoản</th><th>Phiếu 1</th><th>Phiếu 2</th><th>Đăng nhập</th></tr></thead>
  <tbody>
  <?php foreach ($units as $un):
      $a = $resp[$un['id']]['hientrang'] ?? null; $b = $resp[$un['id']]['muasam'] ?? null;
      $nb = $b ? json_decode($b['data'], true) : null; ?>
    <tr>
      <td><?= (int)$un['stt'] ?></td>
      <td><?= e($un['name']) ?><div class="small muted"><?= e(KS_NHOM[$un['nhom']] ?? '') ?></div></td>
      <td class="small"><?php foreach ($accs[$un['id']] ?? [] as $ac): ?><div><?= e($ac['username']) ?> <button class="ks-link" data-reset="<?= (int)$ac['id'] ?>">đặt lại mật khẩu</button></div>
          <?php endforeach; if (empty($accs[$un['id']])): ?><span class="muted">—</span><?php endif; ?></td>
      <td><?= $badge($a) ?> <a class="small" href="<?= e(ks_link('phieu') . '?f=hientrang&unit=' . $un['id']) ?>">mở</a> · <a class="small" target="_blank" href="<?= e(ks_link('in') . '?f=hientrang&unit=' . $un['id']) ?>">in</a>
          <?php if ($a): ?><div class="small muted"><?= e(date('H:i d/m', strtotime($a['updated_at']))) ?></div><?php endif; ?></td>
      <td><?= $badge($b) ?> <a class="small" href="<?= e(ks_link('phieu') . '?f=muasam&unit=' . $un['id']) ?>">mở</a> · <a class="small" target="_blank" href="<?= e(ks_link('in') . '?f=muasam&unit=' . $un['id']) ?>">in</a>
          <?php if ($b): ?><div class="small muted"><?= !empty($nb['khong_nhu_cau']) ? 'Không có nhu cầu' : count($nb['lines'] ?? []) . ' hạng mục' ?> · <?= e(date('H:i d/m', strtotime($b['updated_at']))) ?></div><?php endif; ?></td>
      <td class="small muted"><?= $un['last_login'] ? e(date('H:i d/m', strtotime($un['last_login']))) : '—' ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<script>
document.addEventListener('click', function (e) {
  var b = e.target.closest('[data-reset]'); if (!b) return;
  if (!confirm('Tạo mật khẩu mới cho tài khoản này? Mật khẩu cũ sẽ không dùng được nữa.')) return;
  fetch(<?= json_encode(ks_link('api')) ?>, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': document.querySelector('meta[name=csrf]').content },
    body: JSON.stringify({ action: 'reset_password', account_id: +b.dataset.reset }) })
    .then(function (r) { return r.json(); })
    .then(function (j) { if (j.ok) prompt('Mật khẩu mới của ' + j.username + ' (sao chép và gửi cho đơn vị):', j.password); else alert(j.error); });
});
</script>
<?php ks_foot();
