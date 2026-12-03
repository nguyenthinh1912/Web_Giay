<?php
include '_h.php';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {

    $action = $_POST['do'];

    if ($action == 'add') {

        try {

            $code = strtoupper(trim($_POST['code']));
            $percent = (int) $_POST['pct'];
            $minOrder = (int) $_POST['min'];
            $expires = $_POST['expires'] ?: null;

            q(
                "INSERT INTO coupons
                (code, discount_percent, min_order, expires)
                VALUES (?, ?, ?, ?)",
                [$code, $percent, $minOrder, $expires]
            );

            flash('Đã thêm mã giảm giá.');

        } catch (Exception $e) {

            flash('Mã đã tồn tại.', 'danger');
        }
    }

    if ($action == 'toggle') {

        $id = (int) $_POST['id'];

        q(
            "UPDATE coupons
            SET active = 1 - active
            WHERE id = ?",
            [$id]
        );
    }

    if ($action == 'del') {

        $id = (int) $_POST['id'];

        q(
            "DELETE FROM coupons
            WHERE id = ?",
            [$id]
        );
    }

    redirect('coupons.php');
}

$rows = q(
    "SELECT *
    FROM coupons
    ORDER BY id DESC"
)->fetchAll();
?>

<h3 class="mb-4">Mã giảm giá & khuyến mãi</h3>

<div class="card mb-4">

    <div class="card-header">
        <h5 class="mb-0">Thêm mã giảm giá</h5>
    </div>

    <div class="card-body">

        <form method="post" class="row g-3">

            <input type="hidden" name="do" value="add">

            <div class="col-md-3">

                <label class="form-label">Mã giảm giá</label>

                <input
                    type="text"
                    name="code"
                    class="form-control"
                    placeholder="Ví dụ: SALE20"
                    required
                >

            </div>

            <div class="col-md-2">

                <label class="form-label">Phần trăm giảm</label>

                <input
                    type="number"
                    name="pct"
                    min="1"
                    max="100"
                    class="form-control"
                    placeholder="20"
                    required
                >

            </div>

            <div class="col-md-3">

                <label class="form-label">Đơn hàng tối thiểu</label>

                <input
                    type="number"
                    name="min"
                    min="0"
                    class="form-control"
                    value="0"
                >

            </div>

            <div class="col-md-2">

                <label class="form-label">Ngày hết hạn</label>

                <input
                    type="date"
                    name="expires"
                    class="form-control"
                >

            </div>

            <div class="col-md-2 d-flex align-items-end">

                <button
                    type="submit"
                    class="btn btn-dark w-100"
                >
                    Thêm mã
                </button>

            </div>

        </form>

    </div>

</div>

<div class="card">

    <div class="card-header">
        <h5 class="mb-0">Danh sách mã giảm giá</h5>
    </div>

    <div class="card-body">

        <div class="table-responsive">

            <table class="table table-bordered table-hover align-middle">

                <thead class="table-dark">

                    <tr>
                        <th>Mã giảm giá</th>
                        <th>Giảm giá</th>
                        <th>Đơn tối thiểu</th>
                        <th>Hết hạn</th>
                        <th>Trạng thái</th>
                        <th class="text-center">Thao tác</th>
                    </tr>

                </thead>

                <tbody>

                    <?php if (count($rows) > 0): ?>

                        <?php foreach ($rows as $r): ?>

                            <tr>

                                <td>
                                    <strong>
                                        <?= e($r['code']) ?>
                                    </strong>
                                </td>

                                <td>
                                    <?= $r['discount_percent'] ?>%
                                </td>

                                <td>
                                    <?= money($r['min_order']) ?>
                                </td>

                                <td>
                                    <?= e($r['expires'] ?: 'Không') ?>
                                </td>

                                <td>

                                    <?php if ($r['active']): ?>

                                        <span class="badge bg-success">
                                            Đang bật
                                        </span>

                                    <?php else: ?>

                                        <span class="badge bg-secondary">
                                            Đã tắt
                                        </span>

                                    <?php endif; ?>

                                </td>

                                <td class="text-center">

                                    <form method="post" class="d-inline">

                                        <input
                                            type="hidden"
                                            name="id"
                                            value="<?= $r['id'] ?>"
                                        >

                                        <button
                                            type="submit"
                                            name="do"
                                            value="toggle"
                                            class="btn btn-sm btn-outline-primary"
                                        >
                                            Bật / Tắt
                                        </button>

                                        <button
                                            type="submit"
                                            name="do"
                                            value="del"
                                            class="btn btn-sm btn-danger"
                                            onclick="return confirm('Bạn có chắc muốn xóa mã này?')"
                                        >
                                            Xóa
                                        </button>

                                    </form>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="6" class="text-center py-4">
                                Chưa có mã giảm giá nào.
                            </td>
                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

</div>

<?php include '_f.php'; ?>
