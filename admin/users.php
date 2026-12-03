<?php
include '_h.php';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {

    $id = (int) $_POST['id'];
    $action = $_POST['do'];

    if ($id == admin()['id'] && $action != 'pw') {

        flash('Không thể tự thao tác lên tài khoản của mình.', 'danger');

        redirect('users.php');
    }

    if ($action == 'lock') {

        q(
            "UPDATE users
            SET status = 1 - status
            WHERE id = ?",
            [$id]
        );

        flash('Đã cập nhật trạng thái tài khoản.');

    }

    if ($action == 'role') {

        q(
            "UPDATE users
            SET role = IF(role = 'admin', 'customer', 'admin')
            WHERE id = ?",
            [$id]
        );

        flash('Đã thay đổi vai trò tài khoản.');

    }

    if ($action == 'pw') {

        $password = $_POST['pw'] ?? '';

        if (strlen($password) >= 6) {

            q(
                "UPDATE users
                SET password = ?
                WHERE id = ?",
                [
                    password_hash($password, PASSWORD_DEFAULT),
                    $id
                ]
            );

            flash('Đã đổi mật khẩu thành công.');

        } else {

            flash('Mật khẩu mới phải có ít nhất 6 ký tự.', 'danger');
        }
    }

    if ($action == 'del') {

        try {

            q(
                "DELETE FROM users
                WHERE id = ?",
                [$id]
            );

            flash('Đã xóa tài khoản.');

        } catch (Exception $e) {

            flash(
                'Không xóa được: tài khoản đã có đơn hàng (hãy khóa tài khoản).',
                'danger'
            );
        }
    }

    redirect('users.php');
}

$keyword = trim($_GET['q'] ?? '');

$rows = q(
    "SELECT
        u.*,
        COUNT(o.id) AS oc,
        COALESCE(
            SUM(
                CASE
                    WHEN o.status = 'delivered' THEN o.total
                    ELSE 0
                END
            ),
            0
        ) AS spent
    FROM users u
    LEFT JOIN orders o ON o.user_id = u.id
    WHERE u.name LIKE ?
    OR u.email LIKE ?
    GROUP BY u.id
    ORDER BY u.id DESC",
    [
        "%$keyword%",
        "%$keyword%"
    ]
)->fetchAll();
?>

<h3 class="mb-4">Khách hàng & tài khoản người dùng</h3>

<div class="row g-3 mb-4">

    <div class="col-md-4">

        <div class="card card-body text-center">

            <small class="text-muted">
                Tổng tài khoản
            </small>

            <h4 class="mt-2">
                <?= count($rows) ?>
            </h4>

        </div>

    </div>

    <div class="col-md-4">

        <div class="card card-body text-center">

            <small class="text-muted">
                Đang hoạt động
            </small>

            <h4 class="text-success mt-2">
                <?= count(array_filter($rows, fn($r) => $r['status'])) ?>
            </h4>

        </div>

    </div>

    <div class="col-md-4">

        <div class="card card-body text-center">

            <small class="text-muted">
                Đã bị khóa
            </small>

            <h4 class="text-danger mt-2">
                <?= count(array_filter($rows, fn($r) => !$r['status'])) ?>
            </h4>

        </div>

    </div>

</div>

<div class="card mb-4">

    <div class="card-header">
        <h5 class="mb-0">Tìm kiếm tài khoản</h5>
    </div>

    <div class="card-body">

        <form method="get" class="row g-3">

            <div class="col-md-6">

                <input
                    type="text"
                    name="q"
                    class="form-control"
                    placeholder="Tìm theo tên hoặc email"
                    value="<?= e($keyword) ?>"
                >

            </div>

            <div class="col-md-2">

                <button
                    type="submit"
                    class="btn btn-dark w-100"
                >
                    Tìm kiếm
                </button>

            </div>

            <div class="col-md-2">

                <a
                    href="users.php"
                    class="btn btn-outline-secondary w-100"
                >
                    Làm mới
                </a>

            </div>

        </form>

    </div>

</div>

<div class="card">

    <div class="card-header">
        <h5 class="mb-0">Danh sách tài khoản</h5>
    </div>

    <div class="card-body">

        <div class="table-responsive">

            <table class="table table-bordered table-hover align-middle">

                <thead class="table-dark">

                    <tr>
                        <th>ID</th>
                        <th>Họ tên</th>
                        <th>Email</th>
                        <th>Số điện thoại</th>
                        <th>Vai trò</th>
                        <th>Đơn hàng</th>
                        <th>Đã chi</th>
                        <th>Trạng thái</th>
                        <th>Thao tác</th>
                    </tr>

                </thead>

                <tbody>

                    <?php if (count($rows) > 0): ?>

                        <?php foreach ($rows as $row): ?>

                            <tr>

                                <td>
                                    <?= $row['id'] ?>
                                </td>

                                <td>
                                    <strong>
                                        <?= e($row['name']) ?>
                                    </strong>
                                </td>

                                <td>
                                    <?= e($row['email']) ?>
                                </td>

                                <td>
                                    <?= e($row['phone']) ?>
                                </td>

                                <td>

                                    <?php if ($row['role'] == 'admin'): ?>

                                        <span class="badge bg-danger">
                                            Admin
                                        </span>

                                    <?php else: ?>

                                        <span class="badge bg-primary">
                                            Khách hàng
                                        </span>

                                    <?php endif; ?>

                                </td>

                                <td>
                                    <?= $row['oc'] ?>
                                </td>

                                <td>
                                    <?= money($row['spent']) ?>
                                </td>

                                <td>

                                    <?php if ($row['status']): ?>

                                        <span class="badge bg-success">
                                            Hoạt động
                                        </span>

                                    <?php else: ?>

                                        <span class="badge bg-secondary">
                                            Bị khóa
                                        </span>

                                    <?php endif; ?>

                                </td>

                                <td>

                                    <div class="d-flex flex-column gap-2">

                                        <form method="post" class="d-flex gap-1">

                                            <input
                                                type="hidden"
                                                name="id"
                                                value="<?= $row['id'] ?>"
                                            >

                                            <button
                                                type="submit"
                                                name="do"
                                                value="lock"
                                                class="btn btn-sm btn-warning"
                                            >
                                                <?= $row['status'] ? 'Khóa' : 'Mở khóa' ?>
                                            </button>

                                            <button
                                                type="submit"
                                                name="do"
                                                value="role"
                                                class="btn btn-sm btn-info"
                                                onclick="return confirm('Bạn có chắc muốn đổi vai trò tài khoản này?')"
                                            >
                                                Đổi vai trò
                                            </button>

                                        </form>

                                        <form method="post" class="d-flex gap-1">

                                            <input
                                                type="hidden"
                                                name="id"
                                                value="<?= $row['id'] ?>"
                                            >

                                            <input
                                                type="password"
                                                name="pw"
                                                class="form-control form-control-sm"
                                                placeholder="Mật khẩu mới"
                                                minlength="6"
                                                required
                                            >

                                            <button
                                                type="submit"
                                                name="do"
                                                value="pw"
                                                class="btn btn-sm btn-secondary"
                                            >
                                                Đặt MK
                                            </button>

                                        </form>

                                        <form method="post">

                                            <input
                                                type="hidden"
                                                name="id"
                                                value="<?= $row['id'] ?>"
                                            >

                                            <button
                                                type="submit"
                                                name="do"
                                                value="del"
                                                class="btn btn-sm btn-danger w-100"
                                                onclick="return confirm('Bạn có chắc muốn xóa tài khoản này?')"
                                            >
                                                Xóa tài khoản
                                            </button>

                                        </form>

                                    </div>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>

                            <td colspan="9" class="text-center py-4">
                                Không tìm thấy tài khoản nào.
                            </td>

                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

</div>

<?php include '_f.php'; ?>
