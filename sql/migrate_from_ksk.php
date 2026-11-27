<?php
/**
 * migrate_from_ksk.php — Chuyển dữ liệu khảo sát từ CSDL hệ thống KSK cũ (bảng ks_*) sang CSDL riêng của dự án này.
 * Chạy 1 lần, trước sql/init.php. Giữ nguyên id đơn vị/phiếu/lịch sử lưu và mật khẩu đơn vị đang dùng:
 *   - tài khoản riêng khảo sát (ks_units.username) -> ks_accounts;
 *   - tài khoản KSK điện tử gắn với đơn vị (ks_units.ksk_usernames) -> ks_accounts, chép mã băm mật khẩu từ ksk_users;
 *   - admin KSK đang hoạt động (ksk_users.role = admin) -> ks_accounts role admin.
 *
 *   php sql/migrate_from_ksk.php --src=ksk_lamdong [--force]
 *
 * Cùng máy chủ MySQL và tài khoản DB trong .env (đổi bằng SRC_DB_HOST / SRC_DB_PORT / SRC_DB_USER / SRC_DB_PASS).
 * CSDL đích đã có dữ liệu -> dừng; --force xoá dữ liệu đích rồi chép lại.
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require_once __DIR__ . '/../includes/khaosat.php';
$opt = getopt('', ['src:', 'force']);
$srcDb = $opt['src'] ?? '';
if ($srcDb === '') { echo "Dùng: php sql/migrate_from_ksk.php --src=<tên CSDL KSK cũ> [--force]\n"; exit(1); }
if ($srcDb === env('DB_NAME', 'khaosat')) { echo "!! CSDL nguồn trùng CSDL đích\n"; exit(1); }

$src = new PDO(sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', env('SRC_DB_HOST', env('DB_HOST', '127.0.0.1')),
    env('SRC_DB_PORT', env('DB_PORT', '3306')), $srcDb), env('SRC_DB_USER', env('DB_USER', 'root')), env('SRC_DB_PASS', env('DB_PASS', '')),
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);

ks_ensure_tables();
$dst = db();
$n = fn($t) => (int)$dst->query("SELECT COUNT(*) FROM $t")->fetchColumn();
if ($n('ks_units') + $n('ks_accounts') + $n('ks_responses') > 0) {
    if (!isset($opt['force'])) { echo "!! CSDL đích đã có dữ liệu. Thêm --force để xoá và chép lại.\n"; exit(1); }
    foreach (['ks_response_log', 'ks_responses', 'ks_accounts', 'ks_units'] as $t) $dst->exec("DELETE FROM $t");
}

$units = $src->query('SELECT * FROM ks_units ORDER BY id')->fetchAll();
$kskUsers = [];
try {
    foreach ($src->query('SELECT username, full_name, role, password_hash, is_active FROM ksk_users') as $r) $kskUsers[$r['username']] = $r;
} catch (PDOException $e) { echo "  ! Không đọc được ksk_users — chỉ chép tài khoản riêng khảo sát\n"; }

$dst->beginTransaction();
$insU = $dst->prepare('INSERT INTO ks_units (id, stt, name, nhom, giuong, is_active, last_login, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
$insA = $dst->prepare('INSERT INTO ks_accounts (username, password_hash, role, unit_id, name, is_active) VALUES (?, ?, ?, ?, ?, 1)');
$seen = []; $noAcc = [];
$addAcc = function (string $user, string $hash, string $role, ?int $unit, ?string $name) use ($insA, &$seen) {
    if (isset($seen[$user])) { echo "  ! Trùng tài khoản $user — giữ bản đầu\n"; return; }
    $insA->execute([$user, $hash, $role, $unit, $name]); $seen[$user] = 1;
};
foreach ($units as $u) {
    $insU->execute([$u['id'], $u['stt'], $u['name'], $u['nhom'], $u['giuong'], $u['is_active'], $u['last_login'], $u['created_at']]);
    $c = count($seen);
    if (!empty($u['username']) && !empty($u['password_hash'])) $addAcc($u['username'], $u['password_hash'], 'unit', (int)$u['id'], null);
    foreach (array_filter(array_map('trim', explode(',', (string)($u['ksk_usernames'] ?? '')))) as $k) {
        $ku = $kskUsers[$k] ?? null;
        if ($ku && $ku['is_active']) $addAcc($k, $ku['password_hash'], 'unit', (int)$u['id'], null);
        else echo "  ! STT {$u['stt']}: tài khoản KSK '$k' không có/không hoạt động — bỏ qua\n";
    }
    if (count($seen) === $c) $noAcc[] = $u['stt'];
}
foreach ($kskUsers as $k => $ku) if ($ku['role'] === 'admin' && $ku['is_active']) $addAcc($k, $ku['password_hash'], 'admin', null, $ku['full_name'] ?: $k);

$cols = 'id, unit_id, form, data, status, created_at, updated_at, updated_by, submitted_at';
$ins = $dst->prepare("INSERT INTO ks_responses ($cols) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
foreach ($src->query("SELECT $cols FROM ks_responses ORDER BY id", PDO::FETCH_NUM) as $r) $ins->execute($r);
$cols = 'id, unit_id, form, status, data, saved_by, ip, created_at';
$ins = $dst->prepare("INSERT INTO ks_response_log ($cols) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
foreach ($src->query("SELECT $cols FROM ks_response_log ORDER BY id", PDO::FETCH_NUM) as $r) $ins->execute($r);
$dst->commit();

printf("Đã chép: %d đơn vị · %d tài khoản (%d quản trị) · %d phiếu · %d lượt lưu\n", $n('ks_units'), $n('ks_accounts'),
    (int)$dst->query("SELECT COUNT(*) FROM ks_accounts WHERE role = 'admin'")->fetchColumn(), $n('ks_responses'), $n('ks_response_log'));
if ($noAcc) echo '  ! Đơn vị chưa có tài khoản (STT ' . implode(', ', $noAcc) . "): chạy sql/init.php --passwords=… để cấp\n";
