<?php
include '_h.php';

$n = fn($sql) => q($sql)->fetchColumn();

$revenue = $n(
    "SELECT COALESCE(SUM(total), 0)
    FROM orders
    WHERE status = 'delivered'"
);

$totalProducts = $n(
    "SELECT COUNT(*)
    FROM products"
);

$totalOrders = $n(
    "SELECT COUNT(*)
    FROM orders"
);

$totalCustomers = $n(
    "SELECT COUNT(*)
    FROM users
    WHERE role = 'customer'"
);

$totalStock = $n(
    "SELECT COALESCE(SUM(quantity), 0)
    FROM products"
);

$byMonth = q(
    "SELECT
        DATE_FORMAT(created_at, '%Y-%m') AS m,
        COUNT(*) AS c,
        SUM(total) AS r
    FROM orders
    WHERE status = 'delivered'
    GROUP BY m
    ORDER BY m DESC
    LIMIT 12"
)->fetchAll();

$byStatus = q(
    "SELECT status, COUNT(*) AS c
    FROM orders
    GROUP BY status"
)->fetchAll(PDO::FETCH_KEY_PAIR);

$top = q(
    "SELECT
        product_name,
        SUM(quantity) AS s
    FROM order_items oi
    JOIN orders o ON o.id = oi.order_id
    WHERE o.status <> 'cancelled'
    GROUP BY product_name
    ORDER BY s DESC
    LIMIT 5"
)->fetchAll();

$low = q(
    "SELECT
        p.name,
        v.color,
        v.size,
        v.stock
    FROM variants v
    JOIN products p ON p.id = v.product_id
    WHERE v.stock <= 3
    ORDER BY v.stock
    LIMIT 10"
)->fetchAll();
?>

<h3 class="mb-4">Thống kê tổng quan</h3>

<div class="row g-3 mb-4">

    <div class="col-md-4 col-lg">

        <div class="card card-body text-center h-100">

            <small class="text-muted">
                Doanh thu đã giao
            </small>

            <h4 class="text-success mt-2">
                <?= money($revenue) ?>
            </h4>

        </div>

    </div>

    <div class="col-md-4 col-lg">

        <div class="card card-body text-center h-100">

            <small class="text-muted">
                Sản phẩm
            </small>

            <h4 class="mt-2">
                <?= $totalProducts ?>
            </h4>

        </div>

    </div>

    <div class="col-md-4 col-lg">

        <div class="card card-body text-center h-100">

            <small class="text-muted">
                Tổng đơn hàng
            </small>

            <h4 class="mt-2">
                <?= $totalOrders ?>
            </h4>

        </div>

    </div>

    <div class="col-md-4 col-lg">

        <div class="card card-body text-center h-100">

            <small class="text-muted">
                Khách hàng
            </small>

            <h4 class="mt-2">
                <?= $totalCustomers ?>
            </h4>

        </div>

    </div>

    <div class="col-md-4 col-lg">

        <div class="card card-body text-center h-100">

            <small class="text-muted">
                Tồn kho (đôi)
            </small>

            <h4 class="mt-2">
                <?= $totalStock ?>
            </h4>

        </div>

    </div>

</div>

<div class="row g-4">

    <div class="col-lg-6">

        <div class="card mb-4">

            <div class="card-header">
                <h5 class="mb-0">Doanh thu theo tháng</h5>
            </div>

            <div class="card-body">

                <div class="table-responsive">

                    <table class="table table-sm table-hover align-middle">

                        <thead class="table-light">

                            <tr>
                                <th>Tháng</th>
                                <th>Số đơn</th>
                                <th>Doanh thu</th>
                            </tr>

                        </thead>

                        <tbody>

                            <?php if (count($byMonth) > 0): ?>

                                <?php foreach ($byMonth as $r): ?>

                                    <tr>

                                        <td>
                                            <?= e($r['m']) ?>
                                        </td>

                                        <td>
                                            <?= $r['c'] ?>
                                        </td>

                                        <td class="text-success fw-bold">
                                            <?= money($r['r']) ?>
                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            <?php else: ?>

                                <tr>
                                    <td colspan="3" class="text-center">
                                        Chưa có dữ liệu.
                                    </td>
                                </tr>

                            <?php endif; ?>

                        </tbody>

                    </table>

                </div>

            </div>

        </div>

        <div class="card">

            <div class="card-header">
                <h5 class="mb-0">Đơn hàng theo trạng thái</h5>
            </div>

            <div class="card-body">

                <table class="table table-sm table-hover mb-0">

                    <tbody>

                        <?php foreach (STATUS as $key => $value): ?>

                            <tr>

                                <td>
                                    <?= e($value) ?>
                                </td>

                                <td class="text-end fw-bold">
                                    <?= $byStatus[$key] ?? 0 ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

        </div>

    </div>

    <div class="col-lg-6">

        <div class="card mb-4">

            <div class="card-header">
                <h5 class="mb-0">Top 5 sản phẩm bán chạy</h5>
            </div>

            <div class="card-body">

                <table class="table table-sm table-hover align-middle mb-0">

                    <tbody>

                        <?php if (count($top) > 0): ?>

                            <?php foreach ($top as $r): ?>

                                <tr>

                                    <td>
                                        <?= e($r['product_name']) ?>
                                    </td>

                                    <td class="text-end fw-bold">
                                        <?= $r['s'] ?> đôi
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>
                                <td class="text-center">
                                    Chưa có dữ liệu.
                                </td>
                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>

        <div class="card">

            <div class="card-header">
                <h5 class="mb-0">Sắp hết hàng (≤ 3 đôi)</h5>
            </div>

            <div class="card-body">

                <div class="table-responsive">

                    <table class="table table-sm table-hover align-middle mb-0">

                        <thead class="table-light">

                            <tr>
                                <th>Sản phẩm</th>
                                <th>Màu sắc / Size</th>
                                <th class="text-end">Tồn kho</th>
                            </tr>

                        </thead>

                        <tbody>

                            <?php if (count($low) > 0): ?>

                                <?php foreach ($low as $r): ?>

                                    <tr>

                                        <td>
                                            <?= e($r['name']) ?>
                                        </td>

                                        <td>
                                            <?= e($r['color']) ?>
                                            /
                                            <?= e($r['size']) ?>
                                        </td>

                                        <td class="text-end">

                                            <span class="badge bg-danger">
                                                <?= $r['stock'] ?>
                                            </span>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            <?php else: ?>

                                <tr>
                                    <td colspan="3" class="text-center">
                                        Không có sản phẩm sắp hết hàng.
                                    </td>
                                </tr>

                            <?php endif; ?>

                        </tbody>

                    </table>

                </div>

            </div>

        </div>

    </div>

</div>

<?php include '_f.php'; ?>
