<?php require 'config.php'; $title = 'Quên mật khẩu'; $link = '';
if ($_SERVER['REQUEST_METHOD']=='POST') {
    $u = q("SELECT id FROM users WHERE email=?", [trim($_POST['email'])])->fetch();
    if ($u) {
        $t = bin2hex(random_bytes(16));
        q("UPDATE users SET reset_token=?,reset_expire=DATE_ADD(NOW(),INTERVAL 1 HOUR) WHERE id=?", [$t, $u['id']]);
        // Thực tế: gửi link qua email bằng PHPMailer. Ở đây hiển thị link để demo.
        $link = "reset.php?token=$t";
    } else flash('Email không tồn tại.', 'danger');
}
include 'includes/header.php'; ?>
<div class="col-md-5 mx-auto"><h3>Quên mật khẩu</h3>
<?php if ($link): ?><div class="alert alert-info">Link đặt lại mật khẩu (demo, thực tế gửi qua email): <a href="<?= e($link) ?>"><?= e($link) ?></a></div><?php endif; ?>
<form method="post"><input class="form-control mb-3" type="email" name="email" placeholder="Email đã đăng ký" required><button class="btn btn-dark w-100">Gửi yêu cầu</button></form></div>
<?php include 'includes/footer.php';
