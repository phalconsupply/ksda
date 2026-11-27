<?php
require_once __DIR__ . '/includes/khaosat.php';
if (ks_user()) { header('Location: ' . ks_link('')); exit; }
$err = null;
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_csrf();
    $err = ks_attempt_login(trim((string)($_POST['username'] ?? '')), (string)($_POST['password'] ?? ''));
    if ($err === null) { header('Location: ' . ks_link('')); exit; }
}
ks_head('Đăng nhập'); ?>
<section class="ks-card ks-login">
  <h1>Đăng nhập</h1>
  <p class="muted">Dùng tài khoản khảo sát đã cấp cho đơn vị.</p>
  <?php if ($err): ?><div class="ks-alert err"><?= e($err) ?></div><?php endif; ?>
  <form method="post" autocomplete="off">
    <?= csrf_field() ?>
    <label class="fld"><span>Tài khoản</span><input name="username" required autofocus value="<?= e($_POST['username'] ?? '') ?>"></label>
    <label class="fld"><span>Mật khẩu</span><input type="password" name="password" required></label>
    <button class="ks-btn primary block">Đăng nhập</button>
  </form>
</section>
<?php ks_foot();
