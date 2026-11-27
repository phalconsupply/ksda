<?php
/**
 * khaosat.php — Khảo sát hiện trạng & nhu cầu mua sắm CNTT phục vụ dự án đầu tư ngành Y tế.
 *
 * Đăng nhập bằng tài khoản trong ks_accounts: role 'unit' (gắn 1 đơn vị, 1 đơn vị có thể nhiều tài khoản) hoặc 'admin'.
 * Session riêng: $_SESSION['ks'].
 * Mỗi đơn vị × phiếu = 1 dòng ks_responses (data JSON); mỗi lần lưu ghi thêm ks_response_log.
 */
require_once __DIR__ . '/core.php';
require_once __DIR__ . '/khaosat_schema.php';

const KS_FORMS = ['hientrang' => 'Phiếu 1 · Hiện trạng hạ tầng, thiết bị CNTT', 'muasam' => 'Phiếu 2 · Nhu cầu mua sắm'];
const KS_NHOM  = ['bv' => 'Bệnh viện', 'ttyt' => 'Trung tâm Y tế', 'cdc' => 'CDC', 'qlnn' => 'Quản lý nhà nước', 'sunghiep' => 'Đơn vị sự nghiệp'];

function ks_ensure_tables(): void {
    static $ok = false;
    if ($ok) return;
    $ok = true;
    $pdo = db();
    $pdo->exec("CREATE TABLE IF NOT EXISTS ks_units (
        id INT AUTO_INCREMENT PRIMARY KEY,
        stt INT NOT NULL,
        name VARCHAR(200) NOT NULL,
        nhom VARCHAR(20) NOT NULL COMMENT 'bv|ttyt|cdc|qlnn|sunghiep',
        giuong INT NULL COMMENT 'Giường kế hoạch — điền sẵn',
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        last_login DATETIME NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_stt (stt)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS ks_accounts (
        id INT AUTO_INCREMENT PRIMARY KEY,
        username VARCHAR(50) NOT NULL,
        password_hash VARCHAR(255) NOT NULL,
        role VARCHAR(10) NOT NULL DEFAULT 'unit' COMMENT 'unit|admin',
        unit_id INT NULL,
        name VARCHAR(150) NULL,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        last_login DATETIME NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_user (username),
        CONSTRAINT fk_ks_acc_unit FOREIGN KEY (unit_id) REFERENCES ks_units(id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS ks_login_attempts (
        id INT AUTO_INCREMENT PRIMARY KEY,
        ip VARCHAR(45) NOT NULL,
        username VARCHAR(50) NULL,
        success TINYINT(1) NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY k_ip (ip, created_at), KEY k_user (username, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS ks_responses (
        id INT AUTO_INCREMENT PRIMARY KEY,
        unit_id INT NOT NULL,
        form VARCHAR(20) NOT NULL,
        data MEDIUMTEXT NOT NULL,
        status VARCHAR(10) NOT NULL DEFAULT 'draft' COMMENT 'draft|submitted',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_by VARCHAR(60) NULL,
        submitted_at DATETIME NULL,
        UNIQUE KEY uq_unit_form (unit_id, form),
        CONSTRAINT fk_ks_resp_unit FOREIGN KEY (unit_id) REFERENCES ks_units(id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS ks_response_log (
        id INT AUTO_INCREMENT PRIMARY KEY,
        unit_id INT NOT NULL,
        form VARCHAR(20) NOT NULL,
        status VARCHAR(10) NOT NULL,
        data MEDIUMTEXT NOT NULL,
        saved_by VARCHAR(60) NULL,
        ip VARCHAR(45) NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY k_unit (unit_id, form)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

// ============================ Đường dẫn ============================
function ks_base(): string {
    $sn = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    return rtrim(preg_replace('#/[^/]*$#', '', $sn), '/');      // thư mục chứa script (/khaosat)
}
function ks_link(string $p = ''): string { return ks_base() . '/' . ltrim(preg_replace('/\.php$/', '', $p), '/'); }
function ks_asset(string $rel): string {
    $f = __DIR__ . '/../' . $rel;
    return ks_base() . '/' . $rel . (is_file($f) ? '?v=' . filemtime($f) : '');
}

// ============================ Xác thực ============================
function ks_user(): ?array { return $_SESSION['ks'] ?? null; }
function ks_is_admin(): bool { return !empty($_SESSION['ks']['admin']); }
function ks_require_login(bool $api = false): array {
    $u = ks_user();
    if ($u) return $u;
    if ($api) json_out(['error' => 'Phiên đăng nhập đã hết, vui lòng đăng nhập lại'], 401);
    header('Location: ' . ks_link('login')); exit;
}

/** Sai nhiều lần trong 15 phút (theo tài khoản hoặc theo IP) -> tạm khoá. */
function ks_login_blocked(string $username): bool {
    $st = db()->prepare('SELECT COALESCE(SUM(username = ?), 0) u, COUNT(*) a FROM ks_login_attempts
                         WHERE success = 0 AND created_at >= NOW() - INTERVAL 15 MINUTE AND (username = ? OR ip = ?)');
    $st->execute([$username, $username, client_ip()]);
    $r = $st->fetch();
    return (int)$r['u'] >= 5 || (int)$r['a'] >= 30;
}

function ks_log_login(string $username, bool $ok): void {
    db()->prepare('INSERT INTO ks_login_attempts (ip, username, success) VALUES (?, ?, ?)')->execute([client_ip(), mb_substr($username, 0, 50), $ok ? 1 : 0]);
    if (random_int(1, 200) === 1) db()->exec('DELETE FROM ks_login_attempts WHERE created_at < NOW() - INTERVAL 90 DAY');
}

function ks_attempt_login(string $username, string $password): ?string {
    ks_ensure_tables();
    if ($username === '' || $password === '') return 'Nhập tài khoản và mật khẩu.';
    if (ks_login_blocked($username)) return 'Đăng nhập sai quá nhiều lần. Thử lại sau 15 phút.';
    $pdo = db();
    $st = $pdo->prepare('SELECT a.*, u.name unit_name FROM ks_accounts a LEFT JOIN ks_units u ON u.id = a.unit_id AND u.is_active = 1
                         WHERE a.username = ? AND a.is_active = 1 LIMIT 1');
    $st->execute([$username]);
    $a = $st->fetch();
    $ok = $a && password_verify($password, $a['password_hash']) && ($a['role'] === 'admin' || $a['unit_name'] !== null);
    ks_log_login($username, $ok);
    if (!$ok) return 'Tài khoản hoặc mật khẩu không đúng.';
    $admin = $a['role'] === 'admin';
    session_regenerate_id(true);
    $_SESSION['ks'] = ['admin' => $admin, 'unit_id' => $admin ? null : (int)$a['unit_id'], 'account_id' => (int)$a['id'],
                       'name' => $admin ? ($a['name'] ?: $a['username']) : $a['unit_name'], 'username' => $a['username']];
    $pdo->prepare('UPDATE ks_accounts SET last_login = NOW() WHERE id = ?')->execute([$a['id']]);
    if (!$admin) $pdo->prepare('UPDATE ks_units SET last_login = NOW() WHERE id = ?')->execute([$a['unit_id']]);
    return null;
}

/** Tài khoản theo đơn vị: [unit_id => [['id','username'],…]] */
function ks_unit_accounts(): array {
    $o = [];
    foreach (db()->query("SELECT id, username, unit_id FROM ks_accounts WHERE role = 'unit' AND is_active = 1 ORDER BY username") as $r) $o[$r['unit_id']][] = $r;
    return $o;
}

// ============================ Dữ liệu ============================
function ks_unit(int $id): ?array {
    $st = db()->prepare('SELECT * FROM ks_units WHERE id=?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

/** Đơn vị được thao tác: đơn vị đăng nhập, hoặc admin chọn ?unit= */
function ks_target_unit(?int $req): ?array {
    $u = ks_user();
    if (!$u) return null;
    if ($u['admin']) return $req ? ks_unit($req) : null;
    return ks_unit((int)$u['unit_id']);
}

function ks_response(int $unitId, string $form): ?array {
    $st = db()->prepare('SELECT * FROM ks_responses WHERE unit_id=? AND form=?');
    $st->execute([$unitId, $form]);
    $r = $st->fetch();
    if (!$r) return null;
    $r['data'] = json_decode($r['data'], true) ?: [];
    return $r;
}

function ks_save(int $unitId, string $form, array $data, bool $submit): array {
    $pdo = db();
    $by = ks_user()['username'] ?? null;
    $json = json_encode($data, JSON_UNESCAPED_UNICODE);
    $old = ks_response($unitId, $form);
    $status = $submit ? 'submitted' : ($old['status'] ?? 'draft');   // đã gửi rồi thì lưu tiếp vẫn là "đã gửi"
    $pdo->beginTransaction();
    $pdo->prepare('INSERT INTO ks_responses (unit_id, form, data, status, updated_by, submitted_at) VALUES (?,?,?,?,?,?)
                   ON DUPLICATE KEY UPDATE data=VALUES(data), status=VALUES(status), updated_at=NOW(), updated_by=VALUES(updated_by),
                   submitted_at=IF(VALUES(status)="submitted" AND submitted_at IS NULL, NOW(), submitted_at)')
        ->execute([$unitId, $form, $json, $status, $by, $status === 'submitted' ? date('Y-m-d H:i:s') : null]);
    $pdo->prepare('INSERT INTO ks_response_log (unit_id, form, status, data, saved_by, ip) VALUES (?,?,?,?,?,?)')
        ->execute([$unitId, $form, $status, $json, $by, client_ip()]);
    $pdo->commit();
    return ks_response($unitId, $form);
}

// ============================ Kiểm tra dữ liệu theo schema ============================
function ks_applies(array $f, string $nhom): bool {
    $ap = $f['ap'] ?? 'all';
    if ($ap === 'all') return true;
    if ($ap === 'kcb') return in_array($nhom, ['bv', 'ttyt'], true);
    if ($ap === 'ttyt_cdc') return in_array($nhom, ['ttyt', 'cdc'], true);
    return false;
}

function ks_opts($o): array { return is_string($o) ? (KS_LISTS[$o] ?? []) : $o; }

function ks_clean_num($v, bool $dec = false) {
    if ($v === null || $v === '') return null;
    $v = str_replace([' ', ','], ['', '.'], (string)$v);
    if (!is_numeric($v) || $v < 0 || $v > 1e9) return null;
    return $dec ? round((float)$v, 2) : (int)round((float)$v);
}
function ks_clean_text($v, int $max): ?string {
    $v = trim(preg_replace('/\s+/u', ' ', (string)$v));
    return $v === '' ? null : mb_substr($v, 0, $max);
}
/** Một giá trị chọn (+ ô "Khác") */
function ks_clean_choice($v, array $opts) {
    if (is_array($v)) { $val = $v['v'] ?? null; $other = $v['o'] ?? null; } else { $val = $v; $other = null; }
    if (!in_array($val, $opts, true)) return null;
    if ($val === 'Khác') return ['v' => 'Khác', 'o' => ks_clean_text($other, 100)];
    return $val;
}
function ks_clean_multi($v, array $opts) {
    if (!is_array($v)) return null;
    $vals = array_values(array_intersect($opts, (array)($v['v'] ?? [])));
    if (!$vals) return null;
    $r = ['v' => $vals];
    if (in_array('Khác', $vals, true)) $r['o'] = ks_clean_text($v['o'] ?? '', 100);
    return $r;
}

function ks_clean_field(array $f, $v) {
    switch ($f['t']) {
        case 'int':  return ks_clean_num($v);
        case 'num':  return ks_clean_num($v, true);
        case 'ints': case 'nums':
            if (!is_array($v)) return null;
            $out = []; foreach ($f['parts'] as $i => $_) $out[$i] = ks_clean_num($v[$i] ?? null, $f['t'] === 'nums');
            return array_filter($out, fn($x) => $x !== null) ? $out : null;
        case 'yn':   return in_array($v, ['Có', 'Không'], true) ? $v : null;
        case 'sel': case 'combo': return ks_clean_choice($v, ks_opts($f['o']));
        case 'year': return in_array((string)$v, ks_years(), true) ? (string)$v : null;
        case 'multi': return ks_clean_multi($v, ks_opts($f['o']));
        case 'text': return ks_clean_text($v, 500);
    }
    return null;
}

function ks_clean_hientrang(array $in, string $nhom): array {
    $out = [];
    foreach (KS_HIENTRANG as $sec) {
        if (!ks_applies($sec, $nhom)) continue;
        if (!empty($sec['grid'])) {
            $g = [];
            foreach (KS_CDHA_ROWS as $rk => $row) {
                $src = $in['grid'][$rk] ?? null; if (!is_array($src)) continue;
                $c = [];
                foreach (KS_CDHA_COLS as $ck => $col) {
                    if (!empty($col['only']) && !in_array($rk, $col['only'], true)) continue;
                    $x = ks_clean_field($col, $src[$ck] ?? null);
                    if ($x !== null) $c[$ck] = $x;
                }
                if ($c) $g[$rk] = $c;
            }
            if ($g) $out['grid'] = $g;
        }
        foreach ($sec['fields'] as $f) {
            if (!ks_applies($f, $nhom) || !array_key_exists($f['k'], $in)) continue;
            $x = ks_clean_field($f, $in[$f['k']]);
            if ($x !== null) $out[$f['k']] = $x;
        }
    }
    return $out;
}

function ks_catalog_item(string $code): ?array {
    foreach (KS_CATALOG as $g) foreach ($g['items'] as $it) if ($it['c'] === $code) return $it;
    return null;
}

function ks_clean_muasam(array $in): array {
    $lines = [];
    foreach (array_slice((array)($in['lines'] ?? []), 0, 300) as $l) {
        if (!is_array($l)) continue;
        $it = ks_catalog_item((string)($l['c'] ?? ''));
        $qty = ks_clean_num($l['qty'] ?? null);
        if (!$it || !$qty) continue;
        $o = ['c' => $it['c'], 'qty' => $qty, 'a' => []];
        foreach ($it['a'] ?? [] as $a) {
            $x = ks_clean_choice($l['a'][$a['k']] ?? null, ks_opts($a['o']));
            if ($x !== null) $o['a'][$a['k']] = $x;
        }
        if (!empty($it['other'])) {
            $o['ten'] = ks_clean_text($l['ten'] ?? '', 150);
            if (!$o['ten']) continue;
            $o['dvt'] = ks_clean_choice($l['dvt'] ?? null, KS_LISTS['DVT']);
        }
        foreach (['md' => 'MUC_DICH', 'ut' => 'UU_TIEN', 'vt' => 'VI_TRI'] as $k => $lst) {
            $x = ks_clean_choice($l[$k] ?? null, KS_LISTS[$lst]);
            if ($x !== null) $o[$k] = $x;
        }
        if ($n = ks_clean_text($l['note'] ?? '', 150)) $o['note'] = $n;
        $lines[] = $o;
    }
    return ['lines' => $lines];
}

function ks_clean_contact(array $in): array {
    return array_filter([
        'nguoi'   => ks_clean_text($in['nguoi'] ?? '', 100),
        'chucvu'  => ks_clean_choice($in['chucvu'] ?? null, KS_LISTS['CHUC_VU']),
        'dienthoai' => ks_clean_text(preg_replace('/[^0-9+ .]/', '', (string)($in['dienthoai'] ?? '')), 20),
    ], fn($x) => $x !== null);
}

/** Trả lỗi bắt buộc khi gửi (không chặn khi lưu nháp). */
function ks_submit_errors(string $form, array $data): array {
    $e = [];
    if (empty($data['contact']['nguoi']) || empty($data['contact']['dienthoai'])) $e[] = 'Nhập người điền và số điện thoại liên hệ.';
    if ($form === 'muasam' && empty($data['lines']) && empty($data['khong_nhu_cau'])) $e[] = 'Thêm ít nhất 1 hạng mục, hoặc chọn "Đơn vị không có nhu cầu".';
    foreach ($data['lines'] ?? [] as $l) {
        $it = ks_catalog_item($l['c']);
        $miss = [];
        foreach ($it['a'] ?? [] as $a) if (!empty($a['req']) && !isset($l['a'][$a['k']])) $miss[] = $a['l'];
        if (empty($l['ut'])) $miss[] = 'mức ưu tiên';
        if ($miss) $e[] = $it['c'] . ' ' . ($l['ten'] ?? $it['l']) . ': chọn ' . implode(', ', $miss) . '.';
    }
    return $e;
}

// ============================ Hiển thị giá trị (xuất Excel) ============================
function ks_fmt($v): string {
    if ($v === null) return '';
    if (is_array($v)) {
        if (isset($v['v'])) {
            $s = is_array($v['v']) ? implode('; ', $v['v']) : (string)$v['v'];
            return $s . (!empty($v['o']) ? ' (' . $v['o'] . ')' : '');
        }
        return implode(' / ', array_map(fn($x) => $x === null ? '' : (string)$x, $v));
    }
    return (string)$v;
}

function ks_years(): array {
    static $y = null;
    if ($y === null) { $y = []; for ($i = 2026; $i >= 2005; $i--) $y[] = (string)$i; $y[] = 'Trước 2005'; }
    return $y;
}

// ============================ Khung trang ============================
function ks_head(string $title): void {
    $u = ks_user(); ?>
<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="csrf" content="<?= e(csrf_token()) ?>">
<title><?= e($title) ?> · Khảo sát CNTT ngành Y tế</title>
<link rel="stylesheet" href="<?= e(ks_asset('assets/ks.css')) ?>">
</head>
<body>
<header class="ks-top"><div class="ks-wrap">
  <a class="brand" href="<?= e(ks_link('')) ?>">Khảo sát CNTT ngành Y tế</a>
  <?php if ($u): ?><nav>
    <?php if ($u['admin']): ?><a href="<?= e(ks_link('admin')) ?>">Quản trị</a><?php endif; ?>
    <span class="muted"><?= e($u['name']) ?></span>
    <a href="<?= e(ks_link('logout')) ?>">Đăng xuất</a>
  </nav><?php endif; ?>
</div></header>
<main class="ks-wrap">
<?php }
function ks_foot(): void { echo "</main>\n</body>\n</html>\n"; }

function ks_random_password(): string {
    $a = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $s = ''; for ($i = 0; $i < 10; $i++) $s .= $a[random_int(0, strlen($a) - 1)];
    return $s;
}
