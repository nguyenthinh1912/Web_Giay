<?php
require_once __DIR__ . '/../config.php';

require_admin();

ob_start();
?>

<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Quản trị</title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >
</head>

<body>

    <nav class="navbar navbar-expand navbar-dark bg-dark mb-4">

        <div class="container-fluid">

            <span class="navbar-brand">
                ⚙ Admin
            </span>

            <ul class="navbar-nav me-auto flex-wrap">

                <?php
                $menu = [
                    'index.php' => 'Thống kê',
                    'products.php' => 'Sản phẩm',
                    'simple.php?t=categories' => 'Danh mục',
                    'simple.php?t=brands' => 'Thương hiệu',
                    'orders.php' => 'Đơn hàng',
                    'users.php' => 'Khách hàng/Tài khoản',
                    'coupons.php' => 'Mã giảm giá',
                    'reviews.php' => 'Đánh giá'
                ];

                foreach ($menu as $url => $name):
                ?>

                    <li class="nav-item">
                        <a class="nav-link" href="<?= $url ?>">
                            <?= $name ?>
                        </a>
                    </li>

                <?php endforeach; ?>

            </ul>

            <div class="d-flex align-items-center gap-3">

                <a
                    class="nav-link text-light"
                    href="<?= BASE ?>/index.php"
                >
                    Xem shop
                </a>

                <a
                    class="nav-link text-light"
                    href="logout.php"
                >
                    Đăng xuất
                </a>

            </div>

        </div>

    </nav>

    <div class="container-fluid px-4">

        <?= flash() ?>
