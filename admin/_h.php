
<?php
require_once __DIR__ . '/../config.php';
require_admin();
ob_start();

$menu = [
    ['url' => 'index.php', 'name' => 'Thống kê', 'icon' => 'bi-grid-1x2'],
    ['url' => 'products.php', 'name' => 'Sản phẩm', 'icon' => 'bi-box-seam'],
    ['url' => 'simple.php?t=categories', 'name' => 'Danh mục', 'icon' => 'bi-tags'],
    ['url' => 'simple.php?t=brands', 'name' => 'Thương hiệu', 'icon' => 'bi-award'],
    ['url' => 'orders.php', 'name' => 'Đơn hàng', 'icon' => 'bi-receipt'],
    ['url' => 'users.php', 'name' => 'Khách hàng/Tài khoản', 'icon' => 'bi-people'],
    ['url' => 'coupons.php', 'name' => 'Mã giảm giá', 'icon' => 'bi-ticket-perforated'],
    ['url' => 'reviews.php', 'name' => 'Đánh giá', 'icon' => 'bi-star']
];

$currentPage = basename($_SERVER['PHP_SELF']);
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quản trị ShoeShop</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">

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

        * {
            box-sizing: border-box;
        }

        body {
            background: #f4f7fc;
            color: var(--premium-text);
            font-family: Arial, Helvetica, sans-serif;
            font-size: 14px;
            min-height: 100vh;
        }

        .admin-navbar {
            background: linear-gradient(110deg, #142b52, #1e4785 70%, #2563eb);
            min-height: 70px;
            padding: 12px 22px;
            margin-bottom: 26px;
            box-shadow: 0 5px 20px rgba(20,43,82,.12);
        }

        .admin-navbar .navbar-brand {
            color: #fff;
            font-size: 19px;
            font-weight: 800;
            margin-right: 25px;
            white-space: nowrap;
        }

        .admin-navbar .navbar-nav {
            gap: 5px;
        }

        .admin-navbar .nav-link {
            color: rgba(255,255,255,.78);
            font-size: 13px;
            font-weight: 600;
            padding: 10px 12px !important;
            border-radius: 9px;
            transition: .2s;
            white-space: nowrap;
        }

        .admin-navbar .nav-link:hover,
        .admin-navbar .nav-link.active {
            color: #fff;
            background: rgba(255,255,255,.15);
        }

        .admin-navbar .nav-link i {
            margin-right: 5px;
        }

        .admin-content {
            padding: 0 26px 35px;
            max-width: 1800px;
            margin: auto;
        }

        h1, h2, h3, h4, h5, h6 {
            color: var(--premium-navy);
            font-weight: 750;
        }

        h3 {
            font-size: 25px;
            letter-spacing: -.5px;
            margin-bottom: 22px;
        }

        h4 {
            font-size: 19px;
        }

        h5 {
            font-size: 16px;
        }

        .text-muted {
            color: var(--premium-muted) !important;
        }

        .card,
        .admin-card {
            background: #fff;
            border: 1px solid var(--premium-border);
            border-radius: 16px;
            box-shadow: 0 3px 12px rgba(20,43,82,.035);
        }

        .card-header {
            background: #fff;
            color: var(--premium-navy);
            border-bottom: 1px solid #edf2f8;
            font-weight: 750;
            padding: 17px 20px;
            border-radius: 16px 16px 0 0 !important;
        }

        .card-body {
            padding: 20px;
        }

        .table-responsive {
            border-radius: 13px;
        }

        .table {
            background: #fff;
            color: #475569;
            font-size: 13px;
            margin-bottom: 0;
            vertical-align: middle;
        }

        .table thead th,
        .table > thead > tr > th,
        .table > tbody > tr:first-child > th {
            background: #f3f7ff;
            color: #71829c;
            font-size: 11px;
            font-weight: 750;
            letter-spacing: .35px;
            text-transform: uppercase;
            white-space: nowrap;
            padding: 14px 15px;
            border-color: #edf2f8;
        }

        .table td {
            padding: 13px 15px;
            border-color: #edf2f8;
        }

        .table tbody tr:hover td {
            background: #f8faff;
        }

        .table img {
            border-radius: 8px;
        }

        .form-control,
        .form-select {
            min-height: 40px;
            border: 1px solid #dce5f1;
            border-radius: 9px;
            color: #334155;
            font-size: 13px;
            box-shadow: none !important;
        }

        textarea.form-control {
            min-height: auto;
        }

        .form-control:focus,
        .form-select:focus {
            border-color: #8bb5ff;
            box-shadow: 0 0 0 3px rgba(37,99,235,.09) !important;
        }

        .form-label {
            color: #475569;
            font-size: 13px;
            font-weight: 650;
        }

        .btn {
            border-radius: 9px;
            font-size: 13px;
            font-weight: 650;
            padding: 9px 14px;
            transition: .2s;
        }

        .btn-sm {
            padding: 6px 11px;
            font-size: 12px;
        }

        .btn-dark,
        .btn-primary {
            background: var(--premium-blue);
            border-color: var(--premium-blue);
            color: #fff;
        }

        .btn-dark:hover,
        .btn-primary:hover {
            background: #1d4ed8;
            border-color: #1d4ed8;
            color: #fff;
            transform: translateY(-1px);
        }

        .btn-outline-dark {
            color: var(--premium-blue);
            border-color: #bfdbfe;
        }

        .btn-outline-dark:hover {
            color: #fff;
            background: var(--premium-blue);
            border-color: var(--premium-blue);
        }

        .btn-outline-primary {
            border-color: #bfdbfe;
            color: var(--premium-blue);
        }

        .btn-outline-primary:hover {
            background: var(--premium-blue);
            border-color: var(--premium-blue);
        }

        .badge {
            border-radius: 7px;
            font-weight: 650;
            padding: 6px 9px;
        }

        .alert {
            border: 0;
            border-radius: 11px;
            padding: 13px 16px;
        }

        .pagination {
            gap: 5px;
        }

        .page-link {
            color: var(--premium-blue);
            border: 1px solid var(--premium-border);
            border-radius: 8px !important;
            font-size: 13px;
        }

        .page-item.active .page-link {
            background: var(--premium-blue);
            border-color: var(--premium-blue);
        }

        details {
            background: #f8faff;
            border: 1px solid var(--premium-border);
            border-radius: 12px;
            padding: 15px;
        }

        summary {
            color: var(--premium-navy);
        }

        hr {
            border-color: var(--premium-border);
            opacity: 1;
        }

        @media(max-width: 768px) {
            .admin-navbar {
                padding: 12px;
            }

            .admin-content {
                padding: 0 12px 25px;
            }

            .admin-navbar .navbar-nav {
                flex-direction: row;
                flex-wrap: wrap;
            }

            h3 {
                font-size: 21px;
            }

            .table {
                min-width: 650px;
            }
        }
    </style>
</head>

<body>

<nav class="navbar navbar-expand admin-navbar">
    <div class="container-fluid flex-wrap gap-2">

        <a class="navbar-brand" href="index.php">
            <i class="bi bi-shop-window me-2"></i>ShoeShop Admin
        </a>

        <ul class="navbar-nav me-auto flex-wrap">
            <?php foreach ($menu as $item):
                $active = false;

                if (str_starts_with($item['url'], 'simple.php')) {
                    parse_str(parse_url($item['url'], PHP_URL_QUERY), $menuQuery);
                    $active = $currentPage === 'simple.php'
                        && ($_GET['t'] ?? '') === ($menuQuery['t'] ?? '');
                } else {
                    $active = $currentPage === basename($item['url']);
                }
            ?>
                <li class="nav-item">
                    <a class="nav-link <?= $active ? 'active' : '' ?>" href="<?= $item['url'] ?>">
                        <i class="bi <?= $item['icon'] ?>"></i><?= $item['name'] ?>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>

        <div class="d-flex align-items-center gap-2">
            <a class="nav-link" href="<?= BASE ?>/index.php" target="_blank">
                <i class="bi bi-box-arrow-up-right"></i> Xem shop
            </a>

            <a class="nav-link" href="logout.php">
                <i class="bi bi-box-arrow-right"></i> Đăng xuất
            </a>
        </div>

    </div>
</nav>

<main class="admin-content">
    <?= flash() ?>
</main>
</body>
</html>
