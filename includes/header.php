<?php
$cnt = cart_count();
?>

<!doctype html>
<html lang="vi">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>
        <?= e($title ?? 'Shoe Shop') ?> · Shoe Shop
    </title>

    <link rel="preconnect" href="https://fonts.googleapis.com">

    <link
        href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap"
        rel="stylesheet"
    >

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <link
        href="<?= BASE ?>/assets/style.css"
        rel="stylesheet"
    >
</head>

<body>

    <!-- Thanh thông báo -->
    <div class="topbar">
        🚚 Miễn phí giao hàng đơn từ 1.000.000đ ·
        Dùng mã <b>SALE10</b> giảm 10%
    </div>

    <!-- Thanh điều hướng -->
    <nav class="navbar navbar-expand-lg navbar-shop sticky-top mb-4">

        <div class="container">

            <!-- Logo -->
            <a class="logo" href="<?= BASE ?>/index.php">
                Shoe<span>Shop</span>
            </a>

            <!-- Nút menu trên điện thoại -->
            <button
                class="navbar-toggler"
                type="button"
                data-bs-toggle="collapse"
                data-bs-target="#nv"
            >
                <span class="navbar-toggler-icon"></span>
            </button>

            <div class="collapse navbar-collapse" id="nv">

                <!-- Thanh tìm kiếm -->
                <form
                    class="mx-lg-auto my-2 my-lg-0 flex-grow-1"
                    style="max-width: 420px"
                    action="<?= BASE ?>/index.php"
                >
                    <input
                        class="form-control search-box"
                        name="q"
                        placeholder="🔍 Tìm giày theo tên..."
                        value="<?= e($_GET['q'] ?? '') ?>"
                    >
                </form>

                <!-- Menu -->
                <ul class="navbar-nav align-items-lg-center">

                    <li class="nav-item">
                        <a class="nav-link" href="<?= BASE ?>/index.php">
                            Sản phẩm
                        </a>
                    </li>

                    <!-- Giỏ hàng -->
                    <li class="nav-item">
                        <a class="nav-link" href="<?= BASE ?>/cart.php">
                            🛒 Giỏ hàng

                            <?php if ($cnt): ?>
                                <span class="cart-pill">
                                    <?= $cnt ?>
                                </span>
                            <?php endif; ?>
                        </a>
                    </li>

                    <!-- Khi người dùng đã đăng nhập -->
                    <?php if (user()): ?>

                        <li class="nav-item">
                            <a class="nav-link" href="<?= BASE ?>/orders.php">
                                Đơn hàng
                            </a>
                        </li>

                        <li class="nav-item">
                            <a class="nav-link" href="<?= BASE ?>/profile.php">
                                👤 <?= e(user()['name'] ?? 'Tài khoản') ?>
                            </a>
                        </li>

                        <li class="nav-item">
                            <a class="nav-link" href="<?= BASE ?>/logout.php">
                                Đăng xuất
                            </a>
                        </li>

                    <!-- Khi người dùng chưa đăng nhập -->
                    <?php else: ?>

                        <li class="nav-item">
                            <a class="nav-link" href="<?= BASE ?>/login.php">
                                Đăng nhập
                            </a>
                        </li>

                        <li class="nav-item ms-lg-2">
                            <a
                                class="btn btn-brand btn-sm"
                                href="<?= BASE ?>/register.php"
                            >
                                Đăng ký
                            </a>
                        </li>

                    <?php endif; ?>

                </ul>

            </div>
        </div>
    </nav>

    <!-- Nội dung chính -->
    <div class="container">
        <?= flash() ?>
