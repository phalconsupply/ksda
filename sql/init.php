<?php
/**
 * init.php — Tạo CSDL + bảng, nạp danh sách đơn vị khảo sát, cấp tài khoản.
 * Chạy lại an toàn: cập nhật tên/nhóm/giường, KHÔNG đổi mật khẩu đã cấp.
 *
 *   php sql/init.php --passwords=/duong/dan/matkhau.csv [--admin=ten_tai_khoan]
 *
 * Đơn vị chưa có tài khoản nào được cấp ks<STT>; --admin tạo tài khoản quản trị (nếu chưa có).
 * Mật khẩu mới chỉ ghi ra file --passwords (không in ra màn hình, DB chỉ lưu mã băm).
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require_once __DIR__ . '/../includes/khaosat.php';
$opt = getopt('', ['passwords::', 'admin::']);
$pwFile = $opt['passwords'] ?? null;
$admin = isset($opt['admin']) ? trim((string)$opt['admin']) : '';

// STT => [tên, nhóm, giường kế hoạch]
$UNITS = [
    1 => ['Bệnh viện Y học cổ truyền Phạm Ngọc Thạch', 'bv', 220],
    2 => ['Bệnh viện Y học cổ truyền Bảo Lộc', 'bv', 130],
    3 => ['Bệnh viện Phục hồi chức năng tỉnh Lâm Đồng', 'bv', 100],
    4 => ['Bệnh viện Sản – Nhi tỉnh Lâm Đồng', 'bv', 250],
    5 => ['Bệnh viện đa khoa khu vực Bắc Bình Thuận', 'bv', 260],
    6 => ['Bệnh viện Phổi Bình Thuận', 'bv', 110],
    7 => ['Bệnh viện Y học cổ truyền - Phục hồi chức năng Bình Thuận', 'bv', 250],
    8 => ['Bệnh viện đa khoa Đắk Nông', 'bv', 480],
    9 => ['Trung tâm Y tế khu vực Đà Lạt', 'ttyt', 0],
    10 => ['Trung tâm Y tế khu vực Lạc Dương', 'ttyt', 30],
    11 => ['Trung tâm Y tế khu vực Đơn Dương', 'ttyt', 160],
    12 => ['Trung tâm Y tế khu vực Đức Trọng', 'ttyt', 150],
    13 => ['Trung tâm Y tế khu vực Lâm Hà', 'ttyt', 130],
    14 => ['Trung tâm Y tế khu vực Đam Rông', 'ttyt', 60],
    15 => ['Trung tâm Y tế khu vực Di Linh', 'ttyt', 150],
    16 => ['Trung tâm Y tế khu vực Bảo Lâm', 'ttyt', 70],
    17 => ['Trung tâm Y tế khu vực Bảo Lộc', 'ttyt', 0],
    18 => ['Trung tâm Y tế khu vực Đạ Huoai (3CS)', 'ttyt', 225],
    19 => ['Trung tâm Y tế khu vực Tuy Phong', 'ttyt', 150],
    20 => ['Trung tâm Y tế khu vực Bắc Bình', 'ttyt', 0],
    21 => ['Trung tâm Y tế khu vực Hàm Thuận Bắc', 'ttyt', 193],
    22 => ['Trung tâm Y tế khu vực Phan Thiết', 'ttyt', 200],
    23 => ['Trung tâm Y tế khu vực Hàm Thuận Nam', 'ttyt', 165],
    24 => ['Trung tâm Y tế khu vực Hàm Tân', 'ttyt', 140],
    25 => ['Trung tâm Y tế khu vực La Gi', 'ttyt', 15],
    26 => ['Trung tâm Y tế khu vực Tánh Linh', 'ttyt', 160],
    27 => ['Trung tâm Y tế khu vực Đức Linh', 'ttyt', 100],
    28 => ['Trung tâm Y tế Quân dân y Đặc khu Phú Quý', 'ttyt', 70],
    29 => ['Trung tâm Y tế khu vực Cư Jút', 'ttyt', 168],
    30 => ['Trung tâm Y tế khu vực Krông Nô', 'ttyt', 120],
    31 => ['Trung tâm Y tế khu vực Đắk Mil', 'ttyt', 200],
    32 => ['Trung tâm Y tế khu vực Đắk Song', 'ttyt', 140],
    33 => ['Trung tâm Y tế khu vực Đắk Glong', 'ttyt', 76],
    34 => ["Trung tâm Y tế khu vực Đắk R'lấp", 'ttyt', 275],
    35 => ['Trung tâm Y tế khu vực Tuy Đức', 'ttyt', 61],
    36 => ['Bệnh viện đa khoa khu vực phía Nam', 'bv', 400],
    37 => ['Bệnh viện đa khoa khu vực La Gi', 'bv', 379],
    38 => ['Bệnh viện đa khoa tỉnh Lâm Đồng', 'bv', 800],
    39 => ['Bệnh viện II Lâm Đồng', 'bv', 600],
    40 => ['Bệnh viện Đa khoa Bình Thuận', 'bv', 1040],
    41 => ['Chi cục An toàn vệ sinh thực phẩm', 'qlnn', 0],
    42 => ['Chi cục Dân số', 'qlnn', 0],
    43 => ['Trung tâm Pháp y', 'sunghiep', 0],
    44 => ['Trung tâm Giám định Y khoa', 'sunghiep', 0],
    45 => ['Trung tâm Kiểm nghiệm Dược phẩm - Mỹ phẩm', 'sunghiep', 0],
    46 => ['CDC Lâm Đồng', 'cdc', 0],
    47 => ['Trung tâm Bảo trợ xã hội Lâm Đồng', 'sunghiep', 0],
    48 => ['Trung tâm Bảo trợ xã hội Đắk Nông', 'sunghiep', 0],
    49 => ['Trung tâm Bảo trợ xã hội Bình Thuận', 'sunghiep', 0],
];

try {
    $name = env('DB_NAME', 'khaosat');
    $srv = new PDO(sprintf('mysql:host=%s;port=%s;charset=utf8mb4', env('DB_HOST', '127.0.0.1'), env('DB_PORT', '3306')), env('DB_USER', 'root'), env('DB_PASS', ''));
    $srv->exec("CREATE DATABASE IF NOT EXISTS `" . str_replace('`', '', $name) . "` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
} catch (Throwable $e) { /* tài khoản DB không có quyền tạo CSDL: CSDL phải được tạo sẵn */ }

ks_ensure_tables();
$pdo = db();
$find = $pdo->prepare('SELECT id FROM ks_units WHERE stt = ?');
$ins = $pdo->prepare('INSERT INTO ks_units (stt, name, nhom, giuong) VALUES (?, ?, ?, ?)');
$upd = $pdo->prepare('UPDATE ks_units SET name = ?, nhom = ?, giuong = ? WHERE id = ?');
$hasAcc = $pdo->prepare('SELECT COUNT(*) FROM ks_accounts WHERE unit_id = ?');
$userExists = $pdo->prepare('SELECT COUNT(*) FROM ks_accounts WHERE username = ?');
$addAcc = $pdo->prepare('INSERT INTO ks_accounts (username, password_hash, role, unit_id, name) VALUES (?, ?, ?, ?, ?)');

$todo = [];
foreach ($UNITS as $stt => [$uname, $nhom, $giuong]) {
    $find->execute([$stt]); $id = $find->fetchColumn();
    if ($id) $upd->execute([$uname, $nhom, $giuong ?: null, $id]);
    else { $ins->execute([$stt, $uname, $nhom, $giuong ?: null]); $id = (int)$pdo->lastInsertId(); }
    $hasAcc->execute([$id]);
    if (!(int)$hasAcc->fetchColumn()) $todo[] = [sprintf('ks%02d', $stt), 'unit', $id, $uname, $stt];
}
if ($admin !== '') { $userExists->execute([$admin]); if (!(int)$userExists->fetchColumn()) $todo[] = [$admin, 'admin', null, 'Quản trị khảo sát', '']; }
echo 'Đơn vị khảo sát: ', $pdo->query('SELECT COUNT(*) FROM ks_units')->fetchColumn(), ' · tài khoản mới cần cấp: ', count($todo), "
";
if (!$todo) exit;
if (!$pwFile) { echo "!! Cần --passwords=<file.csv> để ghi mật khẩu tài khoản mới. Chưa cấp tài khoản nào.
"; exit(1); }

$url = env('APP_URL', '');
$fh = fopen($pwFile, 'w');
fwrite($fh, "ï»¿"); fputcsv($fh, ['STT', 'Đơn vị', 'Tài khoản', 'Mật khẩu', 'Địa chỉ']);
foreach ($todo as [$user, $role, $unitId, $label, $stt]) {
    $userExists->execute([$user]);
    if ((int)$userExists->fetchColumn()) { echo "  ! Tài khoản $user đã có — bỏ qua
"; continue; }
    $pw = ks_random_password();
    $addAcc->execute([$user, password_hash($pw, PASSWORD_DEFAULT), $role, $unitId, $role === 'admin' ? $label : null]);
    fputcsv($fh, [$stt, $label, $user, $pw, $url]);
    echo "  + $user ($label)
";
}
fclose($fh); @chmod($pwFile, 0600);
echo "Đã ghi mật khẩu vào $pwFile
";
