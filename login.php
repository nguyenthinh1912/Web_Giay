<?php require 'config.php'; $title = 'Đăng nhập'; $err = '';
if ($_SERVER['REQUEST_METHOD']=='POST') {
    $u = q("SELECT * FROM users WHERE email=?", [trim($_POST['email'])])->fetch();
    if (!$u || !password_verify($_POST['password'], $u['password'])) $err = 'Sai email hoặc mật khẩu.';
    elseif ($u['role'] != 'customer') $err = 'Sai email hoặc mật khẩu.'; // tài khoản admin chỉ đăng nhập ở trang quản trị
    elseif (!$u['status']) $err = 'Tài khoản đã bị khóa.';
    else { unset($u['password']); $_SESSION['user'] = $u; redirect('index.php'); }
}
include 'includes/header.php'; ?>
<div class="col-md-4 mx-auto"><h3>Đăng nhập</h3><?php if ($err) echo "<div class='alert alert-danger'>".e($err)."</div>"; ?>
<form method="post"><input class="form-control mb-2" type="email" name="email" placeholder="Email" required>
<input class="form-control mb-3" type="password" name="password" placeholder="Mật khẩu" required>
<button class="btn btn-dark w-100">Đăng nhập</button></form>
<p class="mt-3"><a href="forgot.php">Quên mật khẩu?</a> · <a href="register.php">Đăng ký</a></p></div>
<?php include 'includes/footer.php';
