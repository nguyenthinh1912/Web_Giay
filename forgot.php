<?php
require 'config.php';
$title = 'Quên mật khẩu';
$sent = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');

    if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $u = q("SELECT id, name, email FROM users WHERE email = ? LIMIT 1", [$email])->fetch();
        if ($u) {
            $token = bin2hex(random_bytes(32));
            q(
                "UPDATE users SET reset_token = ?, reset_expire = DATE_ADD(NOW(), INTERVAL 1 HOUR) WHERE id = ?",
                [$token, $u['id']]
            );

            $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
            $scheme = $https ? 'https' : 'http';
            $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
            $link = $scheme . '://' . $host . BASE . '/reset.php?token=' . urlencode($token);

            $html = '<div style="font-family:Arial,sans-serif;max-width:560px;margin:0 auto;border:1px solid #e5e7eb;border-radius:12px;overflow:hidden;color:#111827">'
                . '<div style="background:#111827;color:#fff;padding:20px 24px;font-size:20px;font-weight:bold">ShoeShop</div>'
                . '<div style="padding:24px"><p>Xin chào <strong>' . e($u['name']) . '</strong>,</p>'
                . '<p>Bạn vừa yêu cầu đặt lại mật khẩu tài khoản ShoeShop.</p>'
                . '<p>Liên kết có hiệu lực trong <strong>1 giờ</strong>.</p>'
                . '<p style="margin:28px 0"><a href="' . e($link) . '" style="background:#111827;color:#fff;padding:12px 22px;border-radius:8px;text-decoration:none;font-weight:bold">Đặt lại mật khẩu</a></p>'
                . '<p style="color:#6b7280;font-size:13px">Nếu bạn không yêu cầu thao tác này, hãy bỏ qua email. Mật khẩu hiện tại vẫn được giữ nguyên.</p></div></div>';

            if (!send_mail($u['email'], 'Đặt lại mật khẩu - ShoeShop', $html, $u['name'])) {
                error_log('Không gửi được email reset mật khẩu tới user id ' . (int)$u['id']);
                // Không tiết lộ trạng thái email cho người gửi yêu cầu.
            }
        }
    }
    // Luôn dùng thông báo chung để tránh dò tìm email đã đăng ký.
    $sent = true;
}

include 'includes/header.php';
?>
<div class="col-md-5 mx-auto">
    <h3>Quên mật khẩu</h3>
    <?php if ($sent): ?>
        <div class="alert alert-success">Nếu email tồn tại trong hệ thống và dịch vụ email đang hoạt động, chúng tôi sẽ gửi liên kết đặt lại mật khẩu. Vui lòng kiểm tra cả mục Spam.</div>
    <?php endif; ?>
    <form method="post">
        <input class="form-control mb-3" type="email" name="email" placeholder="Email đã đăng ký" required maxlength="190">
        <button class="btn btn-dark w-100" type="submit">Gửi yêu cầu</button>
    </form>
</div>
<?php include 'includes/footer.php'; ?>
