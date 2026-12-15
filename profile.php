
<?php
require_once __DIR__ . '/config.php';
require_login();

$title = 'Thông tin cá nhân';

$uid = (int) user()['id'];
$error = '';
$success = '';

if (empty($_SESSION['profile_csrf'])) {
    $_SESSION['profile_csrf'] = bin2hex(random_bytes(32));
}

$csrf = $_SESSION['profile_csrf'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, $_POST['csrf_token'] ?? '')) {
        $error = 'Phiên làm việc không hợp lệ. Vui lòng tải lại trang.';
    } else {
        $action = $_POST['action'] ?? '';

        if ($action === 'update_profile') {
            $name = trim($_POST['name'] ?? '');
            $phone = trim($_POST['phone'] ?? '');
            $address = trim($_POST['address'] ?? '');

            if ($name === '') {
                $error = 'Vui lòng nhập họ và tên.';
            } elseif (mb_strlen($name) > 150) {
                $error = 'Họ tên không được vượt quá 150 ký tự.';
            } elseif (mb_strlen($phone) > 20) {
                $error = 'Số điện thoại không hợp lệ.';
            } elseif (mb_strlen($address) > 255) {
                $error = 'Địa chỉ không được vượt quá 255 ký tự.';
            } else {
                q(
                    "UPDATE users SET name = ?, phone = ?, address = ? WHERE id = ?",
                    [$name, $phone, $address, $uid]
                );

                $_SESSION['user']['name'] = $name;
                $_SESSION['user']['phone'] = $phone;
                $_SESSION['user']['address'] = $address;

                $success = 'Cập nhật thông tin cá nhân thành công!';
            }
        } elseif ($action === 'change_password') {
            $oldPassword = $_POST['old_password'] ?? '';
            $newPassword = $_POST['new_password'] ?? '';
            $confirmPassword = $_POST['confirm_password'] ?? '';

            $account = q(
                "SELECT password FROM users WHERE id = ?",
                [$uid]
            )->fetch();

            if (!$account || !password_verify($oldPassword, $account['password'])) {
                $error = 'Mật khẩu hiện tại không chính xác.';
            } elseif (strlen($newPassword) < 6) {
                $error = 'Mật khẩu mới phải có ít nhất 6 ký tự.';
            } elseif ($newPassword !== $confirmPassword) {
                $error = 'Xác nhận mật khẩu mới không khớp.';
            } elseif ($newPassword === $oldPassword) {
                $error = 'Mật khẩu mới phải khác mật khẩu hiện tại.';
            } else {
                $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);

                q(
                    "UPDATE users SET password = ? WHERE id = ?",
                    [$hashedPassword, $uid]
                );

                $success = 'Đổi mật khẩu thành công!';
            }
        }
    }
}

$profile = q(
    "SELECT id, name, email, phone, address FROM users WHERE id = ?",
    [$uid]
)->fetch();

if (!$profile) {
    unset($_SESSION['user']);
    redirect(BASE . '/login.php');
}

include __DIR__ . '/includes/header.php';
?>

<style>
.profile-page {
    padding: 40px 0 65px;
    background: #f6f7fb;
    min-height: 75vh;
}
.profile-card {
    background: #fff;
    border-radius: 18px;
    padding: 30px;
    box-shadow: 0 5px 25px rgba(0,0,0,.05);
    border: 1px solid #e5e7eb;
}
.profile-title {
    font-size: 27px;
    font-weight: 800;
    color: #111827;
    margin-bottom: 8px;
}
.profile-subtitle {
    color: #6b7280;
    font-size: 14px;
    margin-bottom: 25px;
}
.profile-label {
    font-size: 14px;
    font-weight: 600;
    color: #374151;
    margin-bottom: 7px;
}
.profile-control {
    height: 48px;
    border-radius: 10px;
    border: 1px solid #d1d5db;
    padding: 0 14px;
    width: 100%;
    font-size: 14px;
}
.profile-control:focus {
    outline: none;
    border-color: #ea580c;
    box-shadow: 0 0 0 3px rgba(234,88,12,.12);
}
.profile-section {
    border-top: 1px solid #e5e7eb;
    margin-top: 28px;
    padding-top: 25px;
}
.profile-section h4 {
    font-size: 19px;
    font-weight: 750;
    margin-bottom: 8px;
    color: #111827;
}
.profile-section p {
    font-size: 13px;
    color: #6b7280;
}
.profile-btn {
    height: 46px;
    padding: 0 22px;
    border-radius: 10px;
    border: none;
    font-weight: 700;
    background: #111827;
    color: #fff;
    transition: .2s;
}
.profile-btn:hover {
    background: #ea580c;
    color: #fff;
}
@media(max-width:576px) {
    .profile-card {
        padding: 20px 16px;
    }
    .profile-title {
        font-size: 23px;
    }
}
</style>

<div class="profile-page">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-lg-8">
                <div class="profile-card">

                    <h2 class="profile-title">Thông tin cá nhân</h2>
                    <p class="profile-subtitle">
                        Quản lý thông tin và bảo mật tài khoản ShoeShop.
                    </p>

                    <?php if ($error): ?>
                        <div class="alert alert-danger rounded-3">
                            <?= e($error) ?>
                        </div>
                    <?php endif; ?>

                    <?php if ($success): ?>
                        <div class="alert alert-success rounded-3">
                            <?= e($success) ?>
                        </div>
                    <?php endif; ?>

                    <form method="post">
                        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                        <input type="hidden" name="action" value="update_profile">

                        <div class="mb-3">
                            <label class="profile-label">Email</label>
                            <input type="email" class="profile-control"
                                   value="<?= e($profile['email'] ?? '') ?>" disabled>
                        </div>

                        <div class="mb-3">
                            <label class="profile-label">Họ và tên</label>
                            <input type="text" name="name" class="profile-control"
                                   maxlength="150"
                                   value="<?= e($profile['name'] ?? '') ?>" required>
                        </div>

                        <div class="mb-3">
                            <label class="profile-label">Số điện thoại</label>
                            <input type="text" name="phone" class="profile-control"
                                   maxlength="20"
                                   value="<?= e($profile['phone'] ?? '') ?>">
                        </div>

                        <div class="mb-3">
                            <label class="profile-label">Địa chỉ</label>
                            <input type="text" name="address" class="profile-control"
                                   maxlength="255"
                                   value="<?= e($profile['address'] ?? '') ?>">
                        </div>

                        <button type="submit" class="profile-btn">
                            Lưu thông tin
                        </button>
                    </form>

                    <div class="profile-section">
                        <h4>Đổi mật khẩu</h4>
                        <p>Nhập mật khẩu hiện tại để thay đổi mật khẩu mới.</p>

                        <form method="post">
                            <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                            <input type="hidden" name="action" value="change_password">

                            <div class="mb-3">
                                <label class="profile-label">Mật khẩu hiện tại</label>
                                <input type="password" name="old_password"
                                       class="profile-control" required>
                            </div>

                            <div class="mb-3">
                                <label class="profile-label">Mật khẩu mới</label>
                                <input type="password" name="new_password"
                                       class="profile-control" minlength="6" required>
                            </div>

                            <div class="mb-3">
                                <label class="profile-label">Xác nhận mật khẩu mới</label>
                                <input type="password" name="confirm_password"
                                       class="profile-control" minlength="6" required>
                            </div>

                            <button type="submit" class="profile-btn">
                                Đổi mật khẩu
                            </button>
                        </form>
                    </div>

                </div>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
