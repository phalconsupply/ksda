<?php
/** khaosat_export.php — Xuất Excel tổng hợp 2 phiếu khảo sát (admin). */
require_once __DIR__ . '/xlsx.php';

function ks_export_xlsx(): void {
    $units = db()->query('SELECT * FROM ks_units ORDER BY stt')->fetchAll();
    $accs = ks_unit_accounts();
    $resp = [];
    foreach (db()->query('SELECT * FROM ks_responses') as $r) { $r['data'] = json_decode($r['data'], true) ?: []; $resp[$r['unit_id']][$r['form']] = $r; }
    $stLabel = fn($r) => !$r ? 'Chưa điền' : ($r['status'] === 'submitted' ? 'Đã gửi' : 'Đang điền');
    $x = new SimpleXlsx();

    // 1. Tiến độ
    $rows = [];
    foreach ($units as $u) {
        $a = $resp[$u['id']]['hientrang'] ?? null; $b = $resp[$u['id']]['muasam'] ?? null;
        $ct = ($a['data']['contact'] ?? null) ?: ($b['data']['contact'] ?? []);
        $rows[] = [(int)$u['stt'], $u['name'], KS_NHOM[$u['nhom']] ?? $u['nhom'], implode(', ', array_column($accs[$u['id']] ?? [], 'username')), $u['last_login'],
                   $stLabel($a), $a['updated_at'] ?? null, $stLabel($b), $b ? (!empty($b['data']['khong_nhu_cau']) ? 'Không có nhu cầu' : count($b['data']['lines'] ?? [])) : null,
                   $b['updated_at'] ?? null, $ct['nguoi'] ?? null, ks_fmt($ct['chucvu'] ?? null), $ct['dienthoai'] ?? null];
    }
    $x->addSheet('Tiến độ', ['STT', 'Đơn vị', 'Nhóm', 'Tài khoản', 'Đăng nhập gần nhất', 'Phiếu 1', 'P1 cập nhật', 'Phiếu 2', 'P2 số hạng mục', 'P2 cập nhật',
                             'Người điền', 'Chức vụ', 'Điện thoại'], $rows);

    // 2. Phiếu 1 — mỗi đơn vị 1 dòng
    $cols = [];
    foreach (KS_HIENTRANG as $sec) foreach ($sec['fields'] as $f) {
        if (in_array($f['t'], ['ints', 'nums'], true)) foreach ($f['parts'] as $i => $p) $cols[] = [$f['n'] . ' ' . $f['l'] . ' — ' . $p, $f['k'], $i];
        else $cols[] = [$f['n'] . ' ' . $f['l'] . (!empty($f['u']) ? ' (' . $f['u'] . ')' : ''), $f['k'], null];
    }
    $rows = [];
    foreach ($units as $u) {
        $r = $resp[$u['id']]['hientrang'] ?? null; if (!$r) continue;
        $d = $r['data']; $row = [(int)$u['stt'], $u['name'], KS_NHOM[$u['nhom']] ?? '', $stLabel($r)];
        foreach ($cols as [, $k, $i]) {
            $v = $d[$k] ?? null;
            $row[] = $i !== null ? ($v[$i] ?? null) : (is_int($v) || is_float($v) ? $v : (ks_fmt($v) ?: null));
        }
        $rows[] = $row;
    }
    $x->addSheet('P1 Hiện trạng', array_merge(['STT', 'Đơn vị', 'Nhóm', 'Trạng thái'], array_column($cols, 0)), $rows);

    // 3. Phiếu 1 — thiết bị CĐHA
    $rows = [];
    foreach ($units as $u) {
        $g = $resp[$u['id']]['hientrang']['data']['grid'] ?? [];
        foreach (KS_CDHA_ROWS as $rk => $rl) {
            if (empty($g[$rk])) continue; $c = $g[$rk];
            $rows[] = [(int)$u['stt'], $u['name'], $rl, $c['may'] ?? null, $c['dicom'] ?? null, $c['ca'] ?? null, $c['nam'] ?? null,
                       ks_fmt($c['hang'] ?? null) ?: null, ks_fmt($c['lat'] ?? null) ?: null, ks_fmt($c['tesla'] ?? null) ?: null];
        }
    }
    $x->addSheet('P1 Thiết bị CĐHA', ['STT', 'Đơn vị', 'Loại máy', 'Số máy', 'Xuất DICOM', 'Số ca 9 tháng 2026', 'Năm SX mới nhất', 'Hãng', 'Số lát CT', 'Từ lực MRI'], $rows);

    // 4–5. Phiếu 2
    $rows = []; $sum = [];
    foreach ($units as $u) {
        $r = $resp[$u['id']]['muasam'] ?? null; if (!$r) continue;
        foreach ($r['data']['lines'] ?? [] as $l) {
            $it = ks_catalog_item($l['c']); if (!$it) continue;
            $spec = [];
            foreach ($it['a'] ?? [] as $a) if (isset($l['a'][$a['k']])) $spec[] = $a['l'] . ': ' . ks_fmt($l['a'][$a['k']]);
            $spec = $spec ? implode('; ', $spec) : 'Theo thông số tham khảo';
            $ten = $l['ten'] ?? $it['l']; $dvt = isset($l['dvt']) ? ks_fmt($l['dvt']) : $it['u'];
            $ut = $l['ut'] ?? '';
            $rows[] = [(int)$u['stt'], $u['name'], $l['c'], $ten, $spec, $dvt, (int)$l['qty'], ks_fmt($l['md'] ?? null) ?: null, $ut ?: null,
                       ks_fmt($l['vt'] ?? null) ?: null, $l['note'] ?? null, $stLabel($r)];
            $key = $l['c'] . '|' . $ten . '|' . $spec;
            $s = &$sum[$key];
            $s ??= ['c' => $l['c'], 'ten' => $ten, 'spec' => $spec, 'dvt' => $dvt, 'qty' => 0, 'units' => [], 'u1' => 0, 'u2' => 0, 'u3' => 0];
            $s['qty'] += (int)$l['qty']; $s['units'][$u['id']] = 1;
            if ($ut !== '') $s['u' . $ut[0]] += (int)$l['qty'];
            unset($s);
        }
    }
    $x->addSheet('P2 Chi tiết', ['STT', 'Đơn vị', 'Mã', 'Hạng mục', 'Thông số chọn', 'ĐVT', 'Số lượng', 'Mục đích', 'Ưu tiên', 'Vị trí', 'Ghi chú', 'Trạng thái phiếu'], $rows);
    ksort($sum);
    $x->addSheet('P2 Tổng hợp', ['Mã', 'Hạng mục', 'Thông số', 'ĐVT', 'Tổng số lượng', 'Số đơn vị', 'SL ưu tiên 1', 'SL ưu tiên 2', 'SL ưu tiên 3'],
        array_map(fn($s) => [$s['c'], $s['ten'], $s['spec'], $s['dvt'], $s['qty'], count($s['units']), $s['u1'], $s['u2'], $s['u3']], array_values($sum)));

    $x->download('khao_sat_cntt_' . date('Ymd_Hi') . '.xlsx');
}
