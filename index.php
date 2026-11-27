<?php
require_once __DIR__ . '/includes/khaosat.php';
ks_ensure_tables();
$u = ks_require_login();
if ($u['admin']) { header('Location: ' . ks_link('admin')); exit; }
$unit = ks_unit((int)$u['unit_id']);
ks_head('Phiếu khảo sát'); ?>
<h1><?= e($unit['name']) ?></h1>
<p class="muted">Điền 2 phiếu dưới đây. Dữ liệu tự lưu khi nhập; bấm <b>Gửi phiếu</b> khi hoàn tất (vẫn sửa được sau khi gửi).</p>
<div class="ks-hub">
<?php foreach (KS_FORMS as $f => $label):
    $r = ks_response((int)$unit['id'], $f);
    $st = !$r ? ['Chưa điền', 'none'] : ($r['status'] === 'submitted' ? ['Đã gửi', 'ok'] : ['Đang điền', 'warn']); ?>
  <a class="ks-card ks-hub-item" href="<?= e(ks_link('phieu') . '?f=' . $f) ?>">
    <span class="ks-badge <?= $st[1] ?>"><?= $st[0] ?></span>
    <h2><?= e($label) ?></h2>
    <p class="muted"><?= $f === 'hientrang' ? 'Quy mô, thiết bị CĐHA, phần mềm, máy chủ, mạng, thiết bị đầu cuối, nhân lực.' : 'Chọn hạng mục theo danh mục, chọn thông số và nhập số lượng.' ?></p>
    <?php if ($r): ?><p class="small muted">Cập nhật <?= e(date('H:i d/m/Y', strtotime($r['updated_at']))) ?></p><?php endif; ?>
  </a>
<?php endforeach; ?>
</div>
<?php ks_foot();
