<?php
/** in.php — Bản in A4 của phiếu khảo sát (Phụ lục 1: hiện trạng, Phụ lục 2: nhu cầu mua sắm). */
require_once __DIR__ . '/includes/khaosat.php';
ks_ensure_tables();
$u = ks_require_login();
$form = (string)($_GET['f'] ?? '');
if (!isset(KS_FORMS[$form])) { header('Location: ' . ks_link('')); exit; }
$unit = ks_target_unit(isset($_GET['unit']) ? (int)$_GET['unit'] : null);
if (!$unit) { header('Location: ' . ks_link($u['admin'] ? 'admin' : '')); exit; }
$r = ks_response((int)$unit['id'], $form);
$d = $r['data'] ?? [];
$ct = $d['contact'] ?? (ks_response((int)$unit['id'], $form === 'hientrang' ? 'muasam' : 'hientrang')['data']['contact'] ?? []);
$nhom = $unit['nhom'];

function pn($v): string {                       // số kiểu Việt Nam
    if ($v === null || $v === '') return '';
    return is_float($v) && floor($v) != $v ? rtrim(rtrim(number_format($v, 2, ',', '.'), '0'), ',') : number_format((float)$v, 0, ',', '.');
}
function pv(array $f, $v): string {             // giá trị 1 trường -> chuỗi in (HTML đã escape)
    if ($v === null) {                           // phiếu trắng: gợi ý cách điền tay
        if (in_array($f['t'], ['ints', 'nums'], true)) return implode('<br>', array_map(fn($p) => e($p) . ': …………', $f['parts']));
        $o = $f['t'] === 'yn' ? ['Có', 'Không'] : (in_array($f['t'], ['sel', 'multi'], true) ? ks_opts($f['o']) : []);
        if ($o && count($o) <= 8) return implode(' &nbsp; ', array_map(fn($x) => '☐&nbsp;' . e($x), $o));
        return '';
    }
    return e(pv_text($f, $v));
}
function pv_text(array $f, $v): string {
    switch ($f['t']) {
        case 'int': case 'num': return pn($v) . (!empty($f['u']) ? ' ' . $f['u'] : '');
        case 'ints': case 'nums':
            $o = []; foreach ($f['parts'] as $i => $p) if (($v[$i] ?? null) !== null) $o[] = $p . ': ' . pn($v[$i]);
            return implode('; ', $o);
    }
    return ks_fmt($v);
}
$no = $form === 'hientrang' ? 1 : 2;
?><!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Phụ lục <?= $no ?> · <?= e($unit['name']) ?></title>
<style>
  @page { size: A4 portrait; margin: 1.5cm 2cm 1.5cm 3cm; }
  * { box-sizing: border-box; }
  body { margin: 0; font-family: "Times New Roman", Times, serif; font-size: 14pt; line-height: 1.35; color: #000; background: #e5e7eb; }
  .page { width: 21cm; min-height: 29.7cm; margin: 16px auto; padding: 1.5cm 2cm 1.5cm 3cm; background: #fff; box-shadow: 0 2px 12px rgba(0,0,0,.15); }
  .tools { text-align: center; margin: 12px 0 0; font-family: system-ui, Arial, sans-serif; font-size: 14px; }
  .tools button { font: inherit; padding: 6px 18px; cursor: pointer; }
  .head { text-align: center; margin-bottom: 14pt; }
  .head .pl { font-weight: bold; font-size: 14pt; }
  .head .tt { font-weight: bold; font-size: 14pt; margin: 4pt 0; }
  .head .kt { font-style: italic; font-size: 13pt; }
  h2 { font-size: 14pt; font-weight: bold; margin: 12pt 0 6pt; }
  p { margin: 3pt 0; }
  .info td { padding: 2pt 0; vertical-align: top; font-size: 14pt; }
  .info td:first-child { width: 4.6cm; }
  table.t { width: 100%; border-collapse: collapse; font-size: 13pt; }
  table.t th, table.t td { border: 1px solid #000; padding: 3pt 4pt; vertical-align: top; }
  table.t th { font-weight: bold; text-align: center; vertical-align: middle; }
  table.t thead { display: table-header-group; }
  table.t tr { page-break-inside: avoid; break-inside: avoid; }
  table.t .sec td { font-weight: bold; }
  table.t .c { text-align: center; } table.t .r { text-align: right; }
  table.t .sub { font-size: 12pt; font-style: italic; }
  .blank { color: #fff; }
  .sign { display: flex; justify-content: space-between; margin-top: 18pt; text-align: center; page-break-inside: avoid; break-inside: avoid; }
  .sign > div { width: 48%; }
  .sign .date { font-style: italic; font-size: 13pt; }
  .sign .role { font-weight: bold; }
  .sign .note { font-style: italic; font-size: 13pt; }
  .sign .name { margin-top: 2.4cm; font-weight: bold; }
  @media print {
    body { background: #fff; }
    .page { width: auto; min-height: 0; margin: 0; padding: 0; box-shadow: none; }
    .tools { display: none; }
  }
</style>
</head>
<body>
<div class="tools"><button onclick="window.print()">In / Lưu PDF</button></div>
<div class="page">
  <div class="head">
    <div class="pl">Phụ lục <?= $no ?></div>
    <div class="tt">Phiếu khảo sát phục vụ xây dựng Báo cáo Đề xuất chủ trương đầu tư<br>
      “Phát triển nền tảng Chuyển đổi số ngành Y tế tỉnh Lâm Đồng<br>giai đoạn 2026–2028” của Sở Y tế tỉnh Lâm Đồng</div>
    <div class="kt">(Kèm theo Công văn số &nbsp; &nbsp; &nbsp; &nbsp; ngày &nbsp; &nbsp; tháng &nbsp; &nbsp; năm 2026 của <?= e($unit['name']) ?>)</div>
  </div>

  <h2>I. THÔNG TIN ĐƠN VỊ</h2>
  <table class="info">
    <tr><td>Tên đơn vị:</td><td><b><?= e($unit['name']) ?></b></td></tr>
    <tr><td>Loại đơn vị:</td><td><?= e(KS_NHOM[$nhom] ?? '') ?></td></tr>
    <tr><td>Người lập phiếu:</td><td><?= e($ct['nguoi'] ?? '') ?><?= !empty($ct['chucvu']) ? ' — ' . e(ks_fmt($ct['chucvu'])) : '' ?></td></tr>
    <tr><td>Điện thoại:</td><td><?= e($ct['dienthoai'] ?? '') ?></td></tr>
  </table>

<?php if ($form === 'hientrang'): ?>
  <h2>II. NỘI DUNG KHẢO SÁT HIỆN TRẠNG</h2>
  <p class="sub" style="font-size:13pt;font-style:italic">Số liệu kỳ khảo sát: 01/01/2026 – 30/9/2026.</p>
  <table class="t">
    <thead><tr><th style="width:1.4cm">Mã</th><th>Nội dung</th><th style="width:6.2cm">Kết quả</th></tr></thead>
    <tbody>
    <?php foreach (KS_HIENTRANG as $s): if (!ks_applies($s, $nhom)) continue; ?>
      <tr class="sec"><td class="c"><?= e($s['n']) ?></td><td colspan="2"><?= e(mb_strtoupper($s['l'])) ?></td></tr>
      <?php if (!empty($s['grid'])): ?>
    </tbody></table>
        <p style="margin:6pt 0 3pt;break-after:avoid;page-break-after:avoid">Thiết bị chẩn đoán hình ảnh, thăm dò chức năng đang sử dụng:</p>
        <table class="t">
          <thead><tr><th>Loại máy</th><th>Số máy</th><th>Xuất DICOM</th><th>Số ca 9 tháng</th><th>Năm SX mới nhất</th><th>Hãng / thông số</th></tr></thead>
          <tbody>
          <?php foreach (KS_CDHA_ROWS as $rk => $rl): $c = $d['grid'][$rk] ?? [];
              $extra = array_filter([ks_fmt($c['hang'] ?? null), ks_fmt($c['lat'] ?? null), ks_fmt($c['tesla'] ?? null)]); ?>
            <tr><td><?= e($rl) ?></td><td class="r"><?= pn($c['may'] ?? null) ?></td><td class="r"><?= pn($c['dicom'] ?? null) ?></td>
                <td class="r"><?= pn($c['ca'] ?? null) ?></td><td class="c"><?= e($c['nam'] ?? '') ?></td><td><?= e(implode('; ', $extra)) ?></td></tr>
          <?php endforeach; ?>
          </tbody>
        </table>
  <table class="t" style="margin-top:6pt">
    <thead><tr><th style="width:1.4cm">Mã</th><th>Nội dung</th><th style="width:6.2cm">Kết quả</th></tr></thead>
    <tbody>
      <?php endif; ?>
      <?php foreach ($s['fields'] as $f):
          if (!ks_applies($f, $nhom)) continue;
          if (!empty($f['hide']) && in_array(is_array($d[$f['hide'][0]] ?? null) ? ($d[$f['hide'][0]]['v'] ?? null) : ($d[$f['hide'][0]] ?? null), $f['hide'][1], true)) continue; ?>
      <tr><td class="c"><?= e($f['n']) ?></td><td><?= e($f['l']) ?><?php if (!empty($f['u'])): ?> <span class="sub">(<?= e($f['u']) ?>)</span><?php endif; ?></td>
          <td><?= pv($f, $d[$f['k']] ?? null) ?></td></tr>
      <?php endforeach; ?>
    <?php endforeach; ?>
    </tbody>
  </table>
<?php else: ?>
  <h2>II. NHU CẦU MUA SẮM HẠ TẦNG CNTT</h2>
  <?php if (!empty($d['khong_nhu_cau'])): ?>
  <p>Đơn vị không có nhu cầu mua sắm.</p>
  <?php else:
      $lines = $d['lines'] ?? [];
      $byG = [];
      foreach ($lines as $l) { $it = ks_catalog_item($l['c']); if ($it) $byG[$l['c'][0]][] = [$l, $it]; } ?>
  <table class="t">
    <thead><tr><th style="width:1cm">STT</th><th>Hạng mục, thông số</th><th style="width:1.5cm">ĐVT</th><th style="width:1.4cm">Số lượng</th>
      <th style="width:2.6cm">Mục đích</th><th style="width:2cm">Ưu tiên</th><th style="width:2.4cm">Vị trí lắp đặt</th></tr></thead>
    <tbody>
    <?php if (!$lines): for ($i = 1; $i <= 12; $i++): ?>
      <tr><td class="c"><?= $i ?></td><td><span class="blank">.</span></td><td></td><td></td><td></td><td></td><td></td></tr>
    <?php endfor; endif;
    $n = 0;
    foreach (KS_CATALOG as $g): if (empty($byG[$g['g']])) continue; ?>
      <tr class="sec"><td class="c"><?= e($g['g']) ?></td><td colspan="6"><?= e(mb_strtoupper($g['l'])) ?></td></tr>
      <?php foreach ($byG[$g['g']] as [$l, $it]): $n++;
          $spec = [];
          foreach ($it['a'] ?? [] as $a) if (isset($l['a'][$a['k']])) $spec[] = $a['l'] . ': ' . ks_fmt($l['a'][$a['k']]); ?>
      <tr><td class="c"><?= $n ?></td>
          <td><?= e($l['ten'] ?? $it['l']) ?>
            <div class="sub"><?= e(implode('. ', array_filter([$spec ? implode('; ', $spec) : ($it['s'] ? 'Theo thông số tham khảo: ' . $it['s'] : ''), $l['note'] ?? '']))) ?></div></td>
          <td class="c"><?= e(isset($l['dvt']) ? ks_fmt($l['dvt']) : $it['u']) ?></td>
          <td class="r"><?= pn($l['qty']) ?></td>
          <td><?= e(ks_fmt($l['md'] ?? null)) ?></td>
          <td><?= e(preg_replace('/^\d\.\s*/', '', ks_fmt($l['ut'] ?? null))) ?></td>
          <td><?= e(ks_fmt($l['vt'] ?? null)) ?></td></tr>
      <?php endforeach; ?>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
<?php endif; ?>

  <div class="sign">
    <div>
      <div class="date">&nbsp;</div>
      <div class="role">NGƯỜI LẬP PHIẾU</div>
      <div class="note">(Ký, ghi rõ họ tên)</div>
      <div class="name"><?= e($ct['nguoi'] ?? '') ?></div>
    </div>
    <div>
      <div class="date">…………, ngày &nbsp; &nbsp; tháng &nbsp; &nbsp; năm 2026</div>
      <div class="role">LÃNH ĐẠO ĐƠN VỊ XÁC NHẬN</div>
      <div class="note">(Ký, ghi rõ họ tên, đóng dấu)</div>
      <div class="name">&nbsp;</div>
    </div>
  </div>
</div>
</body>
</html>
