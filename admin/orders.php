<?php
include '_h.php';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {

    $id = (int) $_POST['id'];
    $newStatus = $_POST['status'] ?? '';

    $order = q(
        "SELECT status
        FROM orders
        WHERE id = ?",
        [$id]
    )->fetch();

    $statusOrder = [
        'pending' => 1,
        'confirmed' => 2,
        'shipping' => 3,
        'delivered' => 4
    ];

    if (!$order || !isset(STATUS[$newStatus])) {

        flash('Trạng thái không hợp lệ.', 'danger');

    } elseif (in_array($order['status'], ['cancelled', 'delivered'])) {

        flash('Đơn hàng đã kết thúc, không thể thay đổi.', 'danger');

    } elseif ($newStatus == $order['status']) {

        flash('Trạng thái không thay đổi.', 'info');

    } elseif ($newStatus == 'cancelled') {

        q(
            "UPDATE orders
            SET status = ?
            WHERE id = ?",
            [$newStatus, $id]
        );

        restore_stock($id);

        flash('Đã hủy đơn hàng.');

    } elseif (
        isset($statusOrder[$order['status']]) &&
        isset($statusOrder[$newStatus]) &&
        $statusOrder[$newStatus] == $statusOrder[$order['status']] + 1
    ) {

        q(
            "UPDATE orders
            SET status = ?
            WHERE id = ?",
            [$newStatus, $id]
        );

        if ($newStatus == 'delivered') {

            q(
                "UPDATE orders
                SET payment_status = 'paid'
                WHERE id = ?",
                [$id]
            );
        }

        flash('Đã cập nhật trạng thái.');

    } else {

        flash(
            'Bạn phải cập nhật đúng thứ tự trạng thái đơn hàng.',
            'danger'
        );
    }

    redirect(
        'orders.php' . (isset($_POST['back']) ? '?id=' . $id : '')
    );
}

if (!empty($_GET['id'])) {

    $id = (int) $_GET['id'];

    $order = q(
        "SELECT o.*, u.email
        FROM orders o
        JOIN users u ON u.id = o.user_id
        WHERE o.id = ?",
        [$id]
    )->fetch();

    if (!$order) {

        flash('Không tìm thấy đơn hàng.', 'danger');

        redirect('orders.php');
    }

    $items = q(
        "SELECT *
        FROM order_items
        WHERE order_id = ?",
        [$id]
    )->fetchAll();
?>

    <h3 class="mb-4">
        Chi tiết đơn hàng #<?= $order['id'] ?>
        <?= badge($order['status']) ?>
    </h3>

    <div class="card mb-4">

        <div class="card-header">
            <h5 class="mb-0">Thông tin khách hàng</h5>
        </div>

        <div class="card-body">

            <p>
                <strong>Họ tên:</strong>
                <?= e($order['receiver_name']) ?>
            </p>

            <p>
                <strong>Số điện thoại:</strong>
                <?= e($order['phone']) ?>
            </p>

            <p>
                <strong>Email:</strong>
                <?= e($order['email']) ?>
            </p>

            <p>
                <strong>Địa chỉ:</strong>
                <?= e($order['address']) ?>
            </p>

            <p>
                <strong>Ngày đặt hàng:</strong>
                <?= e($order['created_at']) ?>
            </p>

            <p class="mb-0">
                <strong>Thanh toán:</strong>
                <?= e(PAY[$order['payment_method']] ?? $order['payment_method']) ?>
                (<?= e($order['payment_status']) ?>)
            </p>

        </div>

    </div>

    <div class="card mb-4">

        <div class="card-header">
            <h5 class="mb-0">Sản phẩm trong đơn hàng</h5>
        </div>

        <div class="card-body">

            <div class="table-responsive">

                <table class="table table-bordered table-hover align-middle">

                    <thead class="table-dark">

                        <tr>
                            <th>Sản phẩm</th>
                            <th>Màu sắc / Size</th>
                            <th>Đơn giá</th>
                            <th>Số lượng</th>
                            <th>Thành tiền</th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php foreach ($items as $item): ?>

                            <tr>

                                <td>
                                    <?= e($item['product_name']) ?>
                                </td>

                                <td>
                                    <?= e($item['color']) ?>
                                    /
                                    <?= e($item['size']) ?>
                                </td>

                                <td>
                                    <?= money($item['price']) ?>
                                </td>

                                <td>
                                    <?= $item['quantity'] ?>
                                </td>

                                <td>
                                    <?= money($item['subtotal']) ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

            <div class="text-end">

                <p>
                    Giảm giá:
                    <strong class="text-danger">
                        -<?= money($order['discount']) ?>
                    </strong>
                </p>

                <h5>
                    Tổng thanh toán:
                    <span class="text-success">
                        <?= money($order['total']) ?>
                    </span>
                </h5>

            </div>

        </div>

    </div>

    <div class="card mb-4">

        <div class="card-header">
            <h5 class="mb-0">Cập nhật trạng thái đơn hàng</h5>
        </div>

        <div class="card-body">

            <?php if (in_array($order['status'], ['cancelled', 'delivered'])): ?>

                <div class="alert alert-secondary mb-0">
                    Đơn hàng đã kết thúc, không thể cập nhật trạng thái.
                </div>

            <?php else: ?>

                <form method="post" class="row g-3">

                    <input
                        type="hidden"
                        name="id"
                        value="<?= $order['id'] ?>"
                    >

                    <input
                        type="hidden"
                        name="back"
                        value="1"
                    >

                    <div class="col-md-6">

                        <label class="form-label">
                            Trạng thái đơn hàng
                        </label>

                        <select name="status" class="form-select">

                            <?php foreach (STATUS as $key => $value): ?>

                                <option
                                    value="<?= e($key) ?>"
                                    <?= $key == $order['status'] ? 'selected' : '' ?>
                                >
                                    <?= e($value) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="col-md-3 d-flex align-items-end">

                        <button
                            type="submit"
                            class="btn btn-dark w-100"
                        >
                            Cập nhật
                        </button>

                    </div>

                </form>

            <?php endif; ?>

        </div>

    </div>

    <a href="orders.php" class="btn btn-outline-secondary">
        ← Quay lại danh sách
    </a>

<?php
} else {

    $status = $_GET['status'] ?? '';

    $sql = "
        SELECT o.*, u.name AS uname
        FROM orders o
        JOIN users u ON u.id = o.user_id
    ";

    if ($status && isset(STATUS[$status])) {

        $sql .= " WHERE o.status = ?";

        $params = [$status];

    } else {

        $params = [];
    }

    $sql .= " ORDER BY o.id DESC";

    $rows = q($sql, $params)->fetchAll();
?>

    <h3 class="mb-4">Quản lý đơn hàng</h3>

    <div class="card mb-4">

        <div class="card-body">

            <div class="d-flex flex-wrap gap-2">

                <a
                    href="orders.php"
                    class="btn btn-sm <?= !$status ? 'btn-dark' : 'btn-outline-dark' ?>"
                >
                    Tất cả
                </a>

                <?php foreach (STATUS as $key => $value): ?>

                    <a
                        href="?status=<?= urlencode($key) ?>"
                        class="btn btn-sm <?= $status == $key ? 'btn-dark' : 'btn-outline-dark' ?>"
                    >
                        <?= e($value) ?>
                    </a>

                <?php endforeach; ?>

            </div>

        </div>

    </div>

    <div class="card">

        <div class="card-header">
            <h5 class="mb-0">Danh sách đơn hàng</h5>
        </div>

        <div class="card-body">

            <div class="table-responsive">

                <table class="table table-bordered table-hover align-middle">

                    <thead class="table-dark">

                        <tr>
                            <th>Mã đơn</th>
                            <th>Khách hàng</th>
                            <th>Ngày đặt</th>
                            <th>Tổng tiền</th>
                            <th>Thanh toán</th>
                            <th>Trạng thái</th>
                            <th>Thao tác</th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php if (count($rows) > 0): ?>

                            <?php foreach ($rows as $row): ?>

                                <tr>

                                    <td>
                                        <strong>
                                            #<?= $row['id'] ?>
                                        </strong>
                                    </td>

                                    <td>
                                        <?= e($row['uname']) ?>
                                    </td>

                                    <td>
                                        <?= e($row['created_at']) ?>
                                    </td>

                                    <td class="fw-bold">
                                        <?= money($row['total']) ?>
                                    </td>

                                    <td>
                                        <?= e($row['payment_status']) ?>
                                    </td>

                                    <td>
                                        <?= badge($row['status']) ?>
                                    </td>

                                    <td>

                                        <a
                                            href="?id=<?= $row['id'] ?>"
                                            class="btn btn-sm btn-outline-primary"
                                        >
                                            Xem / Cập nhật
                                        </a>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>

                                <td colspan="7" class="text-center py-4">
                                    Không có đơn hàng nào.
                                </td>

                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>

    </div>

<?php
}

include '_f.php';
?>
