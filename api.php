<?php
require_once __DIR__ . '/includes/khaosat.php';
ks_ensure_tables();
$u = ks_require_login(true);

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    if (!$u['admin']) json_out(['error' => 'Không có quyền'], 403);
    if (($_GET['export'] ?? '') === 'xlsx') { require __DIR__ . '/includes/khaosat_export.php'; ks_export_xlsx(); }
    json_out(['error' => 'Yêu cầu không hợp lệ'], 400);
}

if (!csrf_check()) json_out(['error' => 'Phiên làm việc hết hạn, tải lại trang (F5).'], 403);
$in = json_decode(file_get_contents('php://input'), true);
if (!is_array($in)) json_out(['error' => 'Dữ liệu không hợp lệ'], 400);
$action = (string)($in['action'] ?? '');

if ($action === 'reset_password') {
    if (!$u['admin']) json_out(['error' => 'Không có quyền'], 403);
    $st = db()->prepare("SELECT id, username FROM ks_accounts WHERE id = ? AND role = 'unit'");
    $st->execute([(int)($in['account_id'] ?? 0)]);
    $ac = $st->fetch();
    if (!$ac) json_out(['error' => 'Không tìm thấy tài khoản'], 400);
    $pw = ks_random_password();
    db()->prepare('UPDATE ks_accounts SET password_hash = ? WHERE id = ?')->execute([password_hash($pw, PASSWORD_DEFAULT), $ac['id']]);
    json_out(['ok' => true, 'username' => $ac['username'], 'password' => $pw]);
}

if ($action !== 'save' && $action !== 'submit') json_out(['error' => 'Yêu cầu không hợp lệ'], 400);
$form = (string)($in['form'] ?? '');
if (!isset(KS_FORMS[$form])) json_out(['error' => 'Phiếu không hợp lệ'], 400);
$unit = ks_target_unit(isset($in['unit_id']) ? (int)$in['unit_id'] : null);
if (!$unit) json_out(['error' => 'Không xác định được đơn vị'], 400);

$raw = is_array($in['data'] ?? null) ? $in['data'] : [];
$data = $form === 'hientrang' ? ks_clean_hientrang($raw, $unit['nhom']) : ks_clean_muasam($raw);
if ($form === 'muasam' && !empty($raw['khong_nhu_cau']) && !$data['lines']) $data['khong_nhu_cau'] = true;
$c = ks_clean_contact(is_array($raw['contact'] ?? null) ? $raw['contact'] : []);
if ($c) $data['contact'] = $c;

$submit = $action === 'submit';
if ($submit && ($errs = ks_submit_errors($form, $data))) json_out(['error' => implode(' ', $errs), 'errors' => $errs], 422);
$r = ks_save((int)$unit['id'], $form, $data, $submit);
json_out(['ok' => true, 'status' => $r['status'], 'updated' => $r['updated_at']]);
