<?php require 'config.php'; $title = 'Đặt lại mật khẩu';
$t = $_GET['token'] ?? '';
$u = q("SELECT id FROM users WHERE reset_token=? AND reset_expire>NOW()", [$t])->fetch();
if (!$u) { flash('Link không hợp lệ hoặc đã hết hạn.', 'danger'); redirect('forgot.php'); }
if ($_SERVER['REQUEST_METHOD']=='POST' && strlen($_POST['password']) >= 6) {
    q("UPDATE users SET password=?,reset_token=NULL,reset_expire=NULL WHERE id=?", [password_hash($_POST['password'], PASSWORD_DEFAULT), $u['id']]);
    flash('Đã đổi mật khẩu, hãy đăng nhập.'); redirect('login.php');
}
include 'includes/header.php'; ?>
<div class="col-md-4 mx-auto"><h3>Mật khẩu mới</h3><form method="post">
<input class="form-control mb-3" type="password" name="password" minlength="6" placeholder="Mật khẩu mới" required><button class="btn btn-dark w-100">Đổi mật khẩu</button></form></div>
<?php include 'includes/footer.php';
