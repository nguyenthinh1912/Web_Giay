
<?php
include '_h.php';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $id = (int)($_POST['id'] ?? 0);
    $action = $_POST['do'] ?? '';

    if ($id == admin()['id'] && $action != 'pw') {
        flash('Không thể tự thao tác lên tài khoản của mình.', 'danger');
        redirect('users.php');
    }

    if ($action == 'lock') {
        q("UPDATE users SET status = 1 - status WHERE id = ?", [$id]);
        flash('Đã cập nhật trạng thái tài khoản.');
    }

    if ($action == 'role') {
        q(
            "UPDATE users SET role = IF(role = 'admin', 'customer', 'admin') WHERE id = ?",
            [$id]
        );
        flash('Đã thay đổi vai trò tài khoản.');
    }

    if ($action == 'pw') {
        $password = $_POST['pw'] ?? '';

        if (strlen($password) >= 6) {
            q(
                "UPDATE users SET password = ? WHERE id = ?",
                [password_hash($password, PASSWORD_DEFAULT), $id]
            );
            flash('Đã đổi mật khẩu thành công.');
        } else {
            flash('Mật khẩu mới phải có ít nhất 6 ký tự.', 'danger');
        }
    }

    if ($action == 'del') {
        try {
            q("DELETE FROM users WHERE id = ?", [$id]);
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

$rows = q("
    SELECT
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
    ORDER BY u.id DESC
", ["%$keyword%", "%$keyword%"])->fetchAll();

$total = count($rows);
$active = count(array_filter($rows, fn($r) => $r['status']));
$locked = $total - $active;
?>

<style>
.page-heading {
    color: #173b68;
    font-weight: 750;
    letter-spacing: -.4px;
}
.page-subtitle {
    color: #7b8da5;
    font-size: 14px;
}
.stat-card {
    border: 1px solid #e7eef8;
    border-radius: 16px;
    background: #fff;
    padding: 22px;
    height: 100%;
    box-shadow: 0 5px 18px rgba(31, 78, 121, .05);
}
.stat-label {
    color: #71839b;
    font-size: 13px;
    font-weight: 600;
}
.stat-number {
    color: #173b68;
    font-size: 27px;
    font-weight: 750;
    margin: 9px 0 0;
}
.stat-icon {
    width: 44px;
    height: 44px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 13px;
    background: #eaf3ff;
    color: #2475d0;
    font-size: 21px;
}
.panel-card {
    border: 1px solid #e7eef8;
    border-radius: 16px;
    background: #fff;
    box-shadow: 0 5px 18px rgba(31, 78, 121, .05);
    overflow: hidden;
}
.panel-header {
    padding: 19px 22px;
    border-bottom: 1px solid #edf2f8;
    display: flex;
    align-items: center;
    justify-content: space-between;
}
.panel-title {
    color: #173b68;
    font-size: 16px;
    font-weight: 700;
    margin: 0;
}
.panel-body { padding: 22px; }
.form-control {
    border: 1px solid #dce6f2;
    border-radius: 9px;
    padding: 10px 12px;
    font-size: 13px;
}
.form-control:focus {
    border-color: #70a9e8;
    box-shadow: 0 0 0 .2rem rgba(36,117,208,.12);
}
.table { margin-bottom: 0; }
.table thead th {
    background: #edf5ff;
    color: #31577f;
    font-size: 12px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .35px;
    padding: 14px 12px;
    border-bottom: 1px solid #dce9f8;
    white-space: nowrap;
}
.table tbody td {
    padding: 14px 12px;
    color: #52657d;
    border-color: #edf2f8;
    font-size: 13px;
}
.table tbody tr:hover { background: #f7faff; }
.btn-blue {
    background: #2475d0;
    color: #fff;
    border: 1px solid #2475d0;
}
.btn-blue:hover {
    background: #185fae;
    color: #fff;
}
.status-pill {
    display: inline-block;
    border-radius: 20px;
    padding: 6px 11px;
    font-size: 11px;
    font-weight: 700;
}
.status-active { color: #16845b; background: #e6f7ef; }
.status-locked { color: #bd5353; background: #fff0f0; }
.role-admin { color: #2475d0; background: #eaf3ff; }
.role-customer { color: #64748b; background: #edf1f5; }
.user-actions {
    min-width: 190px;
}
.user-actions form { margin: 0; }
@media(max-width:767px) {
    .panel-body { padding: 14px; }
    .panel-header { padding: 16px; }
}
</style>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <div>
        <h3 class="page-heading mb-1">Khách hàng & tài khoản người dùng</h3>
        <div class="page-subtitle">Quản lý thông tin, quyền truy cập và hoạt động khách hàng</div>
    </div>
    <span class="badge rounded-pill px-3 py-2" style="background:#eaf3ff;color:#2475d0">
        <?= $total ?> tài khoản
    </span>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="stat-card">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <div class="stat-label">Tổng tài khoản</div>
                    <div class="stat-number"><?= $total ?></div>
                </div>
                <div class="stat-icon">♙</div>
            </div>
        </div>
    </div>

    <div class="col-md-4">
        <div class="stat-card">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <div class="stat-label">Đang hoạt động</div>
                    <div class="stat-number" style="color:#16845b"><?= $active ?></div>
                </div>
                <div class="stat-icon" style="background:#e6f7ef;color:#16845b">✓</div>
            </div>
        </div>
    </div>

    <div class="col-md-4">
        <div class="stat-card">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <div class="stat-label">Đã bị khóa</div>
                    <div class="stat-number" style="color:#bd5353"><?= $locked ?></div>
                </div>
                <div class="stat-icon" style="background:#fff0f0;color:#bd5353">⊘</div>
            </div>
        </div>
    </div>
</div>

<div class="panel-card mb-4">
    <div class="panel-header">
        <h5 class="panel-title">Tìm kiếm tài khoản</h5>
    </div>

    <div class="panel-body">
        <form method="get" class="row g-3 align-items-center">
            <div class="col-md-7">
                <input
                    type="text"
                    name="q"
                    class="form-control"
                    placeholder="Nhập tên hoặc email cần tìm..."
                    value="<?= e($keyword) ?>"
                >
            </div>

            <div class="col-md-2">
                <button type="submit" class="btn btn-blue w-100 py-2">
                    Tìm kiếm
                </button>
            </div>

            <div class="col-md-2">
                <a href="users.php" class="btn btn-outline-secondary w-100 py-2">
                    Làm mới
                </a>
            </div>
        </form>
    </div>
</div>

<div class="panel-card">
    <div class="panel-header">
        <h5 class="panel-title">Danh sách tài khoản</h5>
        <span class="page-subtitle"><?= $total ?> kết quả</span>
    </div>

    <div class="panel-body">
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead>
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
                    <?php if ($rows): ?>
                        <?php foreach ($rows as $row): ?>
                            <tr>
                                <td>
                                    <span class="fw-semibold" style="color:#2475d0">
                                        #<?= $row['id'] ?>
                                    </span>
                                </td>

                                <td>
                                    <strong style="color:#23496f">
                                        <?= e($row['name']) ?>
                                    </strong>
                                </td>

                                <td><?= e($row['email']) ?></td>
                                <td><?= e($row['phone']) ?></td>

                                <td>
                                    <?php if ($row['role'] == 'admin'): ?>
                                        <span class="status-pill role-admin">Admin</span>
                                    <?php else: ?>
                                        <span class="status-pill role-customer">Khách hàng</span>
                                    <?php endif; ?>
                                </td>

                                <td><?= $row['oc'] ?></td>
                                <td class="fw-semibold" style="color:#2475d0">
                                    <?= money($row['spent']) ?>
                                </td>

                                <td>
                                    <?php if ($row['status']): ?>
                                        <span class="status-pill status-active">Hoạt động</span>
                                    <?php else: ?>
                                        <span class="status-pill status-locked">Bị khóa</span>
                                    <?php endif; ?>
                                </td>

                                <td>
                                    <div class="user-actions d-flex flex-column gap-2">
                                        <form method="post" class="d-flex gap-1">
                                            <input type="hidden" name="id" value="<?= $row['id'] ?>">

                                            <button
                                                type="submit"
                                                name="do"
                                                value="lock"
                                                class="btn btn-sm <?= $row['status'] ? 'btn-outline-warning' : 'btn-outline-success' ?>"
                                            >
                                                <?= $row['status'] ? 'Khóa' : 'Mở khóa' ?>
                                            </button>

                                            <button
                                                type="submit"
                                                name="do"
                                                value="role"
                                                class="btn btn-sm btn-outline-primary"
                                                onclick="return confirm('Bạn có chắc muốn đổi vai trò tài khoản này?')"
                                            >
                                                Đổi quyền
                                            </button>
                                        </form>

                                        <form method="post" class="d-flex gap-1">
                                            <input type="hidden" name="id" value="<?= $row['id'] ?>">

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
                                                class="btn btn-sm btn-blue"
                                            >
                                                Đặt MK
                                            </button>
                                        </form>

                                        <form method="post">
                                            <input type="hidden" name="id" value="<?= $row['id'] ?>">

                                            <button
                                                type="submit"
                                                name="do"
                                                value="del"
                                                class="btn btn-sm btn-outline-danger w-100"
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
                            <td colspan="9" class="text-center py-5 text-muted">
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
