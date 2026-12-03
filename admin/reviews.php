<?php
include '_h.php';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {

    $id = (int) $_POST['id'];
    $action = $_POST['do'];

    if ($action == 'toggle') {

        q(
            "UPDATE reviews
            SET approved = 1 - approved
            WHERE id = ?",
            [$id]
        );

        flash('Đã cập nhật trạng thái đánh giá.');

    }

    if ($action == 'del') {

        q(
            "DELETE FROM reviews
            WHERE id = ?",
            [$id]
        );

        flash('Đã xóa đánh giá.');
    }

    redirect('reviews.php');
}

$rows = q(
    "SELECT
        r.*,
        p.name AS pname,
        u.name AS uname
    FROM reviews r
    JOIN products p ON p.id = r.product_id
    JOIN users u ON u.id = r.user_id
    ORDER BY r.id DESC"
)->fetchAll();
?>

<h3 class="mb-4">Quản lý đánh giá</h3>

<div class="row g-3 mb-4">

    <div class="col-md-4">

        <div class="card card-body text-center">

            <small class="text-muted">
                Tổng đánh giá
            </small>

            <h4 class="mt-2">
                <?= count($rows) ?>
            </h4>

        </div>

    </div>

    <div class="col-md-4">

        <div class="card card-body text-center">

            <small class="text-muted">
                Đang hiển thị
            </small>

            <h4 class="text-success mt-2">
                <?= count(array_filter($rows, fn($r) => $r['approved'])) ?>
            </h4>

        </div>

    </div>

    <div class="col-md-4">

        <div class="card card-body text-center">

            <small class="text-muted">
                Đang ẩn
            </small>

            <h4 class="text-secondary mt-2">
                <?= count(array_filter($rows, fn($r) => !$r['approved'])) ?>
            </h4>

        </div>

    </div>

</div>

<div class="card">

    <div class="card-header">
        <h5 class="mb-0">Danh sách đánh giá</h5>
    </div>

    <div class="card-body">

        <div class="table-responsive">

            <table class="table table-bordered table-hover align-middle">

                <thead class="table-dark">

                    <tr>
                        <th>Sản phẩm</th>
                        <th>Khách hàng</th>
                        <th>Đánh giá</th>
                        <th>Nhận xét</th>
                        <th>Trạng thái</th>
                        <th class="text-center">Thao tác</th>
                    </tr>

                </thead>

                <tbody>

                    <?php if (count($rows) > 0): ?>

                        <?php foreach ($rows as $row): ?>

                            <tr>

                                <td>
                                    <strong>
                                        <?= e($row['pname']) ?>
                                    </strong>
                                </td>

                                <td>
                                    <?= e($row['uname']) ?>
                                </td>

                                <td>

                                    <span class="text-warning fw-bold">
                                        <?= (int) $row['rating'] ?> ★
                                    </span>

                                </td>

                                <td>
                                    <?= e($row['comment']) ?>
                                </td>

                                <td>

                                    <?php if ($row['approved']): ?>

                                        <span class="badge bg-success">
                                            Đang hiển thị
                                        </span>

                                    <?php else: ?>

                                        <span class="badge bg-secondary">
                                            Đang ẩn
                                        </span>

                                    <?php endif; ?>

                                </td>

                                <td class="text-center">

                                    <form method="post" class="d-inline">

                                        <input
                                            type="hidden"
                                            name="id"
                                            value="<?= $row['id'] ?>"
                                        >

                                        <button
                                            type="submit"
                                            name="do"
                                            value="toggle"
                                            class="btn btn-sm btn-outline-primary"
                                        >
                                            Ẩn / Hiện
                                        </button>

                                        <button
                                            type="submit"
                                            name="do"
                                            value="del"
                                            class="btn btn-sm btn-danger"
                                            onclick="return confirm('Bạn có chắc muốn xóa đánh giá này?')"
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
                                Chưa có đánh giá nào.
                            </td>

                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

</div>

<?php include '_f.php'; ?>
