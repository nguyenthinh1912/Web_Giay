<?php require 'config.php'; $title = 'Đăng ký'; $err = '';
if ($_SERVER['REQUEST_METHOD']=='POST') {
    $n = trim($_POST['name']); $em = trim($_POST['email']); $pw = $_POST['password'];
    if (!filter_var($em, FILTER_VALIDATE_EMAIL) || strlen($pw) < 6 || $n === '') $err = 'Thông tin không hợp lệ (mật khẩu tối thiểu 6 ký tự).';
    elseif (q("SELECT id FROM users WHERE email=?", [$em])->fetch()) $err = 'Email đã tồn tại.';
    else {
        q("INSERT INTO users(name,email,password,phone,address) VALUES(?,?,?,?,?)", [$n, $em, password_hash($pw, PASSWORD_DEFAULT), trim($_POST['phone']), trim($_POST['address'])]);
        flash('Đăng ký thành công, hãy đăng nhập.'); redirect('login.php');
    }
}
include 'includes/header.php'; ?>
<div class="col-md-5 mx-auto"><h3>Đăng ký</h3><?php if ($err) echo "<div class='alert alert-danger'>".e($err)."</div>"; ?>
<form method="post">
<input class="form-control mb-2" name="name" placeholder="Họ tên" required value="<?= e($_POST['name'] ?? '') ?>">
<input class="form-control mb-2" type="email" name="email" placeholder="Email" required value="<?= e($_POST['email'] ?? '') ?>">
<input class="form-control mb-2" type="password" name="password" placeholder="Mật khẩu" required>
<input class="form-control mb-2" name="phone" placeholder="Số điện thoại">
<input class="form-control mb-3" name="address" placeholder="Địa chỉ">
<button class="btn btn-dark w-100">Đăng ký</button></form></div>
<?php include 'includes/footer.php';
