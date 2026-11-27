<?php
require_once __DIR__ . '/includes/khaosat.php';
ks_ensure_tables();
$u = ks_require_login();
$form = (string)($_GET['f'] ?? '');
if (!isset(KS_FORMS[$form])) { header('Location: ' . ks_link('')); exit; }
$unit = ks_target_unit(isset($_GET['unit']) ? (int)$_GET['unit'] : null);
if (!$unit) { header('Location: ' . ks_link($u['admin'] ? 'admin' : '')); exit; }
$r = ks_response((int)$unit['id'], $form);
$other = ks_response((int)$unit['id'], $form === 'hientrang' ? 'muasam' : 'hientrang');
$data = $r['data'] ?? [];
if (empty($data['contact']) && !empty($other['data']['contact'])) $data['contact'] = $other['data']['contact'];
if ($form === 'hientrang' && !isset($data['giuong']) && $unit['giuong']) $data['giuong'] = [(int)$unit['giuong'], null];

$cfg = [
    'form' => $form, 'api' => ks_link('api'), 'back' => ks_link($u['admin'] ? 'admin' : ''),
    'unit' => ['id' => (int)$unit['id'], 'name' => $unit['name'], 'nhom' => $unit['nhom']],
    'status' => $r['status'] ?? null, 'updated' => $r['updated_at'] ?? null,
    'data' => (object)$data, 'lists' => KS_LISTS, 'years' => ks_years(),
];
if ($form === 'hientrang') { $cfg['sections'] = KS_HIENTRANG; $cfg['grid'] = ['rows' => KS_CDHA_ROWS, 'cols' => KS_CDHA_COLS]; }
else $cfg['catalog'] = KS_CATALOG;

ks_head(KS_FORMS[$form]); ?>
<div class="ks-title">
  <div><a class="small" href="<?= e($cfg['back']) ?>">← Quay lại</a>
  <h1><?= e(KS_FORMS[$form]) ?></h1>
  <p class="muted"><?= e($unit['name']) ?> · <?= e(KS_NHOM[$unit['nhom']] ?? '') ?></p></div>
</div>
<div id="ks-app"></div>
<div class="ks-bar"><div class="ks-wrap">
  <span id="ks-state" class="muted small"></span>
  <a class="ks-btn" id="ks-print" target="_blank" href="<?= e(ks_link('in') . '?f=' . $form . ($u['admin'] ? '&unit=' . $unit['id'] : '')) ?>">Bản in</a>
  <button type="button" class="ks-btn" id="ks-save">Lưu</button>
  <button type="button" class="ks-btn primary" id="ks-submit">Gửi phiếu</button>
</div></div>
<script>window.KS = <?= json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script>
<script src="<?= e(ks_asset('assets/ks.js')) ?>"></script>
<?php ks_foot();
