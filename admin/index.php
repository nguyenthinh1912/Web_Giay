<?php
include '_h.php';

$n = fn($sql) => q($sql)->fetchColumn();

$currentYear = (int)date('Y');

$years = q("
    SELECT DISTINCT YEAR(created_at)
    FROM orders
    WHERE created_at IS NOT NULL
    ORDER BY YEAR(created_at) DESC
")->fetchAll(PDO::FETCH_COLUMN);

$years = array_map('intval', $years);

if (!in_array($currentYear, $years, true)) {
    $years[] = $currentYear;
}

rsort($years);

$year = (int)($_GET['year'] ?? $currentYear);

if (!in_array($year, $years, true)) {
    $year = $currentYear;
}

$startDate = $year . '-01-01';
$endDate = ($year + 1) . '-01-01';

$revenue = q("
    SELECT COALESCE(SUM(total), 0)
    FROM orders
    WHERE status = 'delivered'
    AND created_at >= ?
    AND created_at < ?
", [$startDate, $endDate])->fetchColumn();

$yearOrders = q("
    SELECT COUNT(*)
    FROM orders
    WHERE status = 'delivered'
    AND created_at >= ?
    AND created_at < ?
", [$startDate, $endDate])->fetchColumn();

$totalProducts = $n("SELECT COUNT(*) FROM products");
$totalOrders = $n("SELECT COUNT(*) FROM orders");

$totalCustomers = $n("
    SELECT COUNT(*)
    FROM users
    WHERE role = 'customer'
");

$totalStock = $n("
    SELECT COALESCE(SUM(quantity), 0)
    FROM products
");

$monthlyRows = q("
    SELECT
        MONTH(created_at) AS m,
        COUNT(*) AS c,
        COALESCE(SUM(total), 0) AS r
    FROM orders
    WHERE status = 'delivered'
    AND created_at >= ?
    AND created_at < ?
    GROUP BY MONTH(created_at)
    ORDER BY MONTH(created_at)
", [$startDate, $endDate])->fetchAll();

$monthlyData = [];

for ($i = 1; $i <= 12; $i++) {
    $monthlyData[$i] = [
        'c' => 0,
        'r' => 0
    ];
}

foreach ($monthlyRows as $row) {
    $month = (int)$row['m'];

    $monthlyData[$month] = [
        'c' => (int)$row['c'],
        'r' => (float)$row['r']
    ];
}

$monthLabels = [];
$monthRevenue = [];
$monthOrders = [];

foreach ($monthlyData as $month => $data) {
    $monthLabels[] = 'Tháng ' . $month;
    $monthRevenue[] = $data['r'];
    $monthOrders[] = $data['c'];
}

$byStatus = q("
    SELECT status, COUNT(*) AS c
    FROM orders
    GROUP BY status
")->fetchAll(PDO::FETCH_KEY_PAIR);

$top = q("
    SELECT
        product_name,
        SUM(quantity) AS s
    FROM order_items oi
    JOIN orders o ON o.id = oi.order_id
    WHERE o.status <> 'cancelled'
    GROUP BY product_name
    ORDER BY s DESC
    LIMIT 5
")->fetchAll();

$low = q("
    SELECT
        p.name,
        v.color,
        v.size,
        v.stock
    FROM variants v
    JOIN products p ON p.id = v.product_id
    WHERE v.stock <= 3
    ORDER BY v.stock ASC
    LIMIT 10
")->fetchAll();

$statusLabels = [];
$statusValues = [];

foreach (STATUS as $key => $value) {
    $statusLabels[] = $value;
    $statusValues[] = (int)($byStatus[$key] ?? 0);
}
?>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<style>
:root {
    --premium-blue: #2563eb;
    --premium-navy: #142b52;
    --premium-dark: #102342;
    --premium-light: #eff6ff;
    --premium-border: #e8eef7;
    --premium-text: #24344d;
    --premium-muted: #8492a8;
}

.dashboard {
    color: var(--premium-text);
    font-family: inherit;
    padding-bottom: 25px;
}

.dashboard .page-heading {
    font-size: 26px;
    font-weight: 800;
    color: var(--premium-navy);
    letter-spacing: -.7px;
}

.dashboard .sub-heading {
    color: var(--premium-muted);
    font-size: 13px;
}

.dashboard .welcome-bar {
    background: linear-gradient(115deg, #142b52 0%, #1e4785 65%, #2563eb 100%);
    border-radius: 18px;
    padding: 25px 28px;
    color: #fff;
    position: relative;
    overflow: hidden;
    margin-bottom: 25px;
}

.dashboard .welcome-bar:after {
    content: "";
    position: absolute;
    width: 220px;
    height: 220px;
    border-radius: 50%;
    right: 8%;
    top: -130px;
    border: 35px solid rgba(255,255,255,.07);
}

.dashboard .welcome-bar:before {
    content: "";
    position: absolute;
    width: 160px;
    height: 160px;
    border-radius: 50%;
    right: -30px;
    bottom: -110px;
    background: rgba(255,255,255,.08);
}

.dashboard .welcome-title {
    font-size: 22px;
    font-weight: 750;
    margin-bottom: 7px;
}

.dashboard .welcome-desc {
    color: rgba(255,255,255,.72);
    font-size: 13px;
}

.dashboard .welcome-date {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    background: rgba(255,255,255,.13);
    border: 1px solid rgba(255,255,255,.15);
    padding: 10px 15px;
    border-radius: 10px;
    font-size: 13px;
    position: relative;
    z-index: 1;
}

.stat-card {
    background: #fff;
    border: 1px solid var(--premium-border);
    border-radius: 16px;
    padding: 20px;
    height: 100%;
    transition: all .25s ease;
    box-shadow: 0 3px 12px rgba(20,43,82,.025);
}

.stat-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 12px 28px rgba(37,99,235,.09);
    border-color: #cbdcf9;
}

.stat-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.stat-label {
    color: #8492a8;
    font-size: 13px;
    font-weight: 600;
}

.stat-icon {
    width: 47px;
    height: 47px;
    border-radius: 14px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 21px;
}

.stat-number {
    font-size: 25px;
    font-weight: 800;
    color: var(--premium-navy);
    margin-top: 17px;
    margin-bottom: 5px;
    letter-spacing: -.6px;
}

.stat-note {
    color: #94a3b8;
    font-size: 12px;
}

.dashboard-card {
    background: #fff;
    border: 1px solid var(--premium-border);
    border-radius: 16px;
    height: 100%;
    overflow: hidden;
    box-shadow: 0 3px 12px rgba(20,43,82,.025);
}

.dashboard-card .card-heading {
    padding: 19px 21px;
    border-bottom: 1px solid #edf2f8;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
}

.dashboard-card .card-heading h5 {
    font-size: 15px;
    font-weight: 750;
    color: var(--premium-navy);
    margin: 0;
}

.dashboard-card .card-content {
    padding: 21px;
}

.dashboard .chart-wrap {
    height: 300px;
    position: relative;
}

.dashboard .status-chart-wrap {
    height: 250px;
    position: relative;
}

.dashboard .table {
    margin-bottom: 0;
    font-size: 13px;
}

.dashboard .table th {
    background: #f6f9ff;
    color: #71829c;
    font-weight: 700;
    font-size: 11px;
    text-transform: uppercase;
    letter-spacing: .3px;
    padding: 14px 15px;
    border: 0;
    white-space: nowrap;
}

.dashboard .table td {
    padding: 14px 15px;
    vertical-align: middle;
    color: #475569;
}

.dashboard .table tbody tr {
    transition: background .2s;
}

.dashboard .table tbody tr:hover {
    background: #f7faff;
}

.dashboard .table tbody tr:last-child td {
    border-bottom: 0;
}

.rank {
    width: 29px;
    height: 29px;
    display: inline-flex;
    justify-content: center;
    align-items: center;
    border-radius: 9px;
    background: #eff6ff;
    color: #2563eb;
    font-weight: 800;
    font-size: 12px;
}

.rank-1 {
    background: #dbeafe;
    color: #1d4ed8;
}

.rank-2 {
    background: #e0f2fe;
    color: #0284c7;
}

.rank-3 {
    background: #e0e7ff;
    color: #4f46e5;
}

.stock-low {
    color: #d97706;
    background: #fff7ed;
    padding: 6px 11px;
    border-radius: 8px;
    font-weight: 750;
}

.stock-empty {
    color: #fff;
    background: #dc3545;
    padding: 6px 11px;
    border-radius: 8px;
    font-weight: 750;
}

.stock-normal {
    color: #15803d;
    background: #f0fdf4;
    padding: 6px 11px;
    border-radius: 8px;
    font-weight: 750;
}

.dashboard .section-icon {
    color: var(--premium-blue);
    margin-right: 7px;
}

.dashboard .blue-badge {
    background: #eff6ff;
    color: #2563eb;
    padding: 7px 12px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 700;
    white-space: nowrap;
}

.dashboard .empty-state {
    padding: 28px 15px;
    text-align: center;
    color: #94a3b8;
    font-size: 13px;
}

.dashboard .empty-state i {
    font-size: 27px;
    display: block;
    margin-bottom: 10px;
}

.dashboard .year-select {
    min-width: 110px;
    border: 1px solid #dbeafe;
    border-radius: 9px;
    color: #2563eb;
    font-weight: 700;
    font-size: 12px;
    padding: 7px 28px 7px 10px;
    background-color: #fff;
}

.dashboard .year-select:focus {
    border-color: #2563eb;
    box-shadow: 0 0 0 3px rgba(37,99,235,.1);
    outline: none;
}

@media(max-width: 768px) {
    .dashboard .page-heading {
        font-size: 22px;
    }

    .dashboard .welcome-bar {
        padding: 21px;
    }

    .dashboard .welcome-title {
        font-size: 19px;
    }

    .stat-card {
        padding: 15px;
    }

    .stat-number {
        font-size: 22px;
    }

    .dashboard .chart-wrap {
        height: 250px;
    }

    .dashboard-card .card-content {
        padding: 15px;
    }

    .dashboard-card .card-heading {
        align-items: flex-start;
        flex-wrap: wrap;
        padding: 16px;
    }
}
</style>

<div class="dashboard">

    <div class="welcome-bar">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
            <div style="position:relative;z-index:1">
                <div class="welcome-title">
                    Chào mừng đến với quản trị cửa hàng!
                </div>
                <div class="welcome-desc">
                    Theo dõi doanh thu, đơn hàng và hoạt động kinh doanh của Web_Giay.
                </div>
            </div>

            <div class="welcome-date">
                <i class="bi bi-calendar3"></i>
                <?= date('d/m/Y') ?>
            </div>
        </div>
    </div>

    <div class="mb-4">
        <h3 class="page-heading mb-1">
            Tổng quan kinh doanh
        </h3>
        <div class="sub-heading">
            Thống kê và phân tích hoạt động cửa hàng
        </div>
    </div>

    <div class="row g-3 mb-4">

        <div class="col-6 col-xl">
            <div class="stat-card">
                <div class="stat-top">
                    <span class="stat-label">Doanh thu năm <?= $year ?></span>
                    <div class="stat-icon" style="background:#eaf2ff;color:#2563eb">
                        <i class="bi bi-currency-dollar"></i>
                    </div>
                </div>

                <div class="stat-number" style="font-size:21px;color:#2563eb">
                    <?= money($revenue) ?>
                </div>

                <div class="stat-note">
                    <i class="bi bi-check-circle-fill text-success me-1"></i>
                    <?= number_format($yearOrders) ?> đơn đã giao trong năm
                </div>
            </div>
        </div>

        <div class="col-6 col-xl">
            <div class="stat-card">
                <div class="stat-top">
                    <span class="stat-label">Sản phẩm</span>
                    <div class="stat-icon" style="background:#e0f2fe;color:#0284c7">
                        <i class="bi bi-box-seam"></i>
                    </div>
                </div>
                <div class="stat-number">
                    <?= number_format($totalProducts) ?>
                </div>
                <div class="stat-note">
                    Tổng sản phẩm quản lý
                </div>
            </div>
        </div>

        <div class="col-6 col-xl">
            <div class="stat-card">
                <div class="stat-top">
                    <span class="stat-label">Đơn hàng</span>
                    <div class="stat-icon" style="background:#eef2ff;color:#4f46e5">
                        <i class="bi bi-bag-check"></i>
                    </div>
                </div>
                <div class="stat-number">
                    <?= number_format($totalOrders) ?>
                </div>
                <div class="stat-note">
                    Tổng đơn hàng hệ thống
                </div>
            </div>
        </div>

        <div class="col-6 col-xl">
            <div class="stat-card">
                <div class="stat-top">
                    <span class="stat-label">Khách hàng</span>
                    <div class="stat-icon" style="background:#e0f2fe;color:#0891b2">
                        <i class="bi bi-people"></i>
                    </div>
                </div>
                <div class="stat-number">
                    <?= number_format($totalCustomers) ?>
                </div>
                <div class="stat-note">
                    Tài khoản khách hàng
                </div>
            </div>
        </div>

        <div class="col-6 col-xl">
            <div class="stat-card">
                <div class="stat-top">
                    <span class="stat-label">Tồn kho</span>
                    <div class="stat-icon" style="background:#dbeafe;color:#1d4ed8">
                        <i class="bi bi-boxes"></i>
                    </div>
                </div>
                <div class="stat-number">
                    <?= number_format($totalStock) ?>
                </div>
                <div class="stat-note">
                    Tổng số đôi giày
                </div>
            </div>
        </div>

    </div>

    <div class="row g-3 mb-4">

        <div class="col-lg-8">
            <div class="dashboard-card">

                <div class="card-heading">
                    <div>
                        <h5>
                            <i class="bi bi-graph-up-arrow section-icon"></i>
                            Phân tích doanh thu
                        </h5>
                        <div class="sub-heading mt-1">
                            Doanh thu 12 tháng trong năm <?= $year ?>
                        </div>
                    </div>

                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <span class="blue-badge">
                            <?= number_format($yearOrders) ?> đơn đã giao
                        </span>

                        <form method="GET">
                            <select
                                name="year"
                                class="form-select form-select-sm year-select"
                                onchange="this.form.submit()"
                            >
                                <?php foreach ($years as $y): ?>
                                    <option value="<?= $y ?>" <?= $year == $y ? 'selected' : '' ?>>
                                        Năm <?= $y ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </form>
                    </div>
                </div>

                <div class="card-content">
                    <div class="chart-wrap">
                        <canvas id="revenueChart"></canvas>
                    </div>
                </div>

            </div>
        </div>

        <div class="col-lg-4">
            <div class="dashboard-card">

                <div class="card-heading">
                    <h5>
                        <i class="bi bi-pie-chart section-icon"></i>
                        Trạng thái đơn hàng
                    </h5>
                </div>

                <div class="card-content">
                    <div class="status-chart-wrap">
                        <canvas id="statusChart"></canvas>
                    </div>

                    <div class="text-center mt-3">
                        <div class="sub-heading">
                            Tổng số đơn hàng
                        </div>
                        <div class="fw-bold fs-4" style="color:#142b52">
                            <?= number_format($totalOrders) ?>
                        </div>
                    </div>
                </div>

            </div>
        </div>

    </div>

    <div class="row g-3">

        <div class="col-lg-6">
            <div class="dashboard-card">

                <div class="card-heading">
                    <h5>
                        <i class="bi bi-trophy section-icon"></i>
                        Top 5 sản phẩm bán chạy
                    </h5>
                    <span class="blue-badge">
                        TOP 5
                    </span>
                </div>

                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead>
                            <tr>
                                <th style="width:65px">Hạng</th>
                                <th>Sản phẩm</th>
                                <th class="text-end">Đã bán</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php if ($top): ?>
                                <?php foreach ($top as $i => $r): ?>
                                    <tr>
                                        <td>
                                            <span class="rank rank-<?= $i + 1 ?>">
                                                <?= $i + 1 ?>
                                            </span>
                                        </td>

                                        <td class="fw-semibold" style="color:#24344d">
                                            <?= e($r['product_name']) ?>
                                        </td>

                                        <td class="text-end fw-bold" style="color:#2563eb">
                                            <?= number_format($r['s']) ?> đôi
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="3">
                                        <div class="empty-state">
                                            <i class="bi bi-box-seam"></i>
                                            Chưa có dữ liệu sản phẩm.
                                        </div>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

            </div>
        </div>

        <div class="col-lg-6">
            <div class="dashboard-card">

                <div class="card-heading">
                    <h5>
                        <i class="bi bi-exclamation-triangle section-icon"></i>
                        Cảnh báo tồn kho
                    </h5>

                    <span class="badge bg-danger rounded-pill">
                        <?= count($low) ?> biến thể
                    </span>
                </div>

                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead>
                            <tr>
                                <th>Sản phẩm</th>
                                <th>Màu / Size</th>
                                <th class="text-end">Tồn kho</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php if ($low): ?>
                                <?php foreach ($low as $r): ?>
                                    <tr>
                                        <td class="fw-semibold" style="color:#24344d">
                                            <?= e($r['name']) ?>
                                        </td>

                                        <td>
                                            <?= e($r['color']) ?>
                                            /
                                            <?= e($r['size']) ?>
                                        </td>

                                        <td class="text-end">
                                            <span class="<?= $r['stock'] == 0 ? 'stock-empty' : 'stock-low' ?>">
                                                <?= number_format($r['stock']) ?>
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="3">
                                        <div class="empty-state">
                                            <i class="bi bi-check-circle text-success"></i>
                                            Tất cả sản phẩm đều đủ hàng.
                                        </div>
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

<script>
const revenueLabels = <?= json_encode($monthLabels, JSON_UNESCAPED_UNICODE) ?>;
const revenueData = <?= json_encode($monthRevenue) ?>;
const orderData = <?= json_encode($monthOrders) ?>;

new Chart(document.getElementById('revenueChart'), {

    type: 'line',

    data: {
        labels: revenueLabels,

        datasets: [{
            label: 'Doanh thu',
            data: revenueData,

            borderColor: '#2563eb',
            backgroundColor: 'rgba(37,99,235,.10)',

            borderWidth: 3,
            fill: true,
            tension: .4,

            pointRadius: 4,
            pointHoverRadius: 7,

            pointBackgroundColor: '#fff',
            pointBorderColor: '#2563eb',
            pointBorderWidth: 2
        }]
    },

    options: {
        responsive: true,
        maintainAspectRatio: false,

        interaction: {
            intersect: false,
            mode: 'index'
        },

        plugins: {
            legend: {
                display: false
            },

            tooltip: {
                backgroundColor: '#142b52',
                padding: 12,
                cornerRadius: 9,

                callbacks: {
                    label: function(context) {
                        return ' Doanh thu: ' +
                            new Intl.NumberFormat('vi-VN').format(context.raw) + ' đ';
                    },

                    afterLabel: function(context) {
                        return ' Số đơn đã giao: ' + orderData[context.dataIndex];
                    }
                }
            }
        },

        scales: {
            y: {
                beginAtZero: true,

                border: {
                    display: false
                },

                grid: {
                    color: '#edf2f8'
                },

                ticks: {
                    color: '#8492a8',

                    callback: function(value) {
                        return new Intl.NumberFormat('vi-VN', {
                            notation: 'compact'
                        }).format(value) + ' đ';
                    }
                }
            },

            x: {
                border: {
                    display: false
                },

                grid: {
                    display: false
                },

                ticks: {
                    color: '#8492a8'
                }
            }
        }
    }
});

new Chart(document.getElementById('statusChart'), {

    type: 'doughnut',

    data: {
        labels: <?= json_encode($statusLabels, JSON_UNESCAPED_UNICODE) ?>,

        datasets: [{
            data: <?= json_encode($statusValues) ?>,

            backgroundColor: [
                '#2563eb',
                '#0ea5e9',
                '#6366f1',
                '#14b8a6',
                '#ef4444'
            ],

            borderWidth: 4,
            borderColor: '#fff',
            hoverOffset: 8
        }]
    },

    options: {
        responsive: true,
        maintainAspectRatio: false,
        cutout: '72%',

        plugins: {
            legend: {
                position: 'bottom',

                labels: {
                    usePointStyle: true,
                    pointStyle: 'circle',
                    padding: 15,
                    color: '#64748b',

                    font: {
                        size: 11
                    }
                }
            }
        }
    }
});
</script>

<?php include '_f.php'; ?>
