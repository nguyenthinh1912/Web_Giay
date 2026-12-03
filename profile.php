<?php require 'config.php'; require_login(); $title = 'Thông tin cá nhân';
if ($_SERVER['REQUEST_METHOD']=='POST') {
    q("UPDATE users SET name=?,phone=?,address=? WHERE id=?", [trim($_POST['name']), trim($_POST['phone']), trim($_POST['address']), user()['id']]);
    if ($_POST['password'] !== '') {
        if (strlen($_POST['password']) < 6) { flash('Mật khẩu tối thiểu 6 ký tự.', 'danger'); redirect('profile.php'); }
        q("UPDATE users SET password=? WHERE id=?", [password_hash($_POST['password'], PASSWORD_DEFAULT), user()['id']]);
    }
    $u = q("SELECT * FROM users WHERE id=?", [user()['id']])->fetch(); unset($u['password']); $_SESSION['user'] = $u;
    flash('Đã cập nhật thông tin.'); redirect('profile.php');
}
$u = user(); include 'includes/header.php'; ?>
<div class="col-md-5 mx-auto"><h3>Thông tin cá nhân</h3><form method="post">
<input class="form-control mb-2" value="<?= e($u['email']) ?>" disabled>
<input class="form-control mb-2" name="name" value="<?= e($u['name']) ?>" required>
<input class="form-control mb-2" name="phone" value="<?= e($u['phone']) ?>" placeholder="Số điện thoại">
<input class="form-control mb-2" name="address" value="<?= e($u['address']) ?>" placeholder="Địa chỉ">
<input class="form-control mb-3" type="password" name="password" placeholder="Mật khẩu mới (bỏ trống nếu không đổi)">
<button class="btn btn-dark w-100">Cập nhật</button></form></div>
<?php include 'includes/footer.php';
