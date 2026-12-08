
<?php
require 'config.php';
require_login();

$title = 'Thông tin cá nhân';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $uid = user()['id'];

    $name = trim($_POST['name']);
    $phone = trim($_POST['phone']);
    $address = trim($_POST['address']);

    $old_password = $_POST['old_password'] ?? '';
    $new_password = $_POST['password'] ?? '';

    if ($new_password !== '') {
        $current = q(
            "SELECT password FROM users WHERE id = ?",
            [$uid]
        )->fetch();

        if ($old_password === '') {
            flash('Vui lòng nhập mật khẩu hiện tại.', 'danger');
            redirect('profile.php');
        }

        if (!password_verify($old_password, $current['password'])) {
            flash('Mật khẩu hiện tại không chính xác.', 'danger');
            redirect('profile.php');
        }

        if (strlen($new_password) < 6) {
            flash('Mật khẩu mới tối thiểu 6 ký tự.', 'danger');
            redirect('profile.php');
        }

        q(
            "UPDATE users SET password = ? WHERE id = ?",
            [password_hash($new_password, PASSWORD_DEFAULT), $uid]
        );
    }

    q(
        "UPDATE users SET name = ?, phone = ?, address = ? WHERE id = ?",
        [$name, $phone, $address, $uid]
    );

    $u = q(
        "SELECT * FROM users WHERE id = ?",
        [$uid]
    )->fetch();

    unset($u['password']);

    $_SESSION['user'] = $u;

    flash('Đã cập nhật thông tin.');
    redirect('profile.php');
}

$u = user();

include 'includes/header.php';
?>

<div class="col-md-5 mx-auto">
    <h3>Thông tin cá nhân</h3>

    <form method="post">

        <input
            class="form-control mb-2"
            value="<?= e($u['email']) ?>"
            disabled
        >

        <input
            class="form-control mb-2"
            name="name"
            value="<?= e($u['name']) ?>"
            placeholder="Họ và tên"
            required
        >

        <input
            class="form-control mb-2"
            name="phone"
            value="<?= e($u['phone']) ?>"
            placeholder="Số điện thoại"
        >

        <input
            class="form-control mb-3"
            name="address"
            value="<?= e($u['address']) ?>"
            placeholder="Địa chỉ"
        >

        <hr>

        <h5>Đổi mật khẩu</h5>

        <input
            class="form-control mb-2"
            type="password"
            name="old_password"
            placeholder="Mật khẩu hiện tại"
        >

        <input
            class="form-control mb-3"
            type="password"
            name="password"
            placeholder="Mật khẩu mới (tối thiểu 6 ký tự)"
        >

        <button class="btn btn-dark w-100">
            Cập nhật
        </button>

    </form>
</div>

<?php include 'includes/footer.php'; ?>
