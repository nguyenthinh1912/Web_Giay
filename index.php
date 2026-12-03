<?php
require 'config.php';
$title = 'Giày chính hãng';

/* =========================================================
   1. ĐỌC BỘ LỌC TỪ URL
   ========================================================= */
$keyword = trim($_GET['q'] ?? '');       // từ khóa tìm kiếm
$min     = $_GET['min'] ?? '';           // giá từ
$max     = $_GET['max'] ?? '';           // giá đến
$sort    = $_GET['sort'] ?? 'new';       // kiểu sắp xếp
$page    = max(1, (int)($_GET['page'] ?? 1));
$perPage = 12;

$where  = ['p.status = 1'];
$params = [];

if ($keyword !== '')           { $where[] = 'p.name LIKE ?';        $params[] = "%$keyword%"; }
if ($min !== '')               { $where[] = EFF . ' >= ?';         $params[] = (int)$min; }
if ($max !== '')               { $where[] = EFF . ' <= ?';         $params[] = (int)$max; }
if (!empty($_GET['cat']))      { $where[] = 'p.category_id = ?';    $params[] = (int)$_GET['cat']; }
if (!empty($_GET['brand']))    { $where[] = 'p.brand_id = ?';       $params[] = (int)$_GET['brand']; }
if (!empty($_GET['sale']))     { $where[] = 'p.sale_price > 0 AND p.sale_price < p.price'; } // chỉ sản phẩm đang ưu đãi

$whereSql = implode(' AND ', $where);

// Các kiểu sắp xếp
$orderMap = [
    'new'  => 'p.id DESC',                                   // mới nhất
    'asc'  => EFF . ' ASC',                                 // giá tăng dần
    'desc' => EFF . ' DESC',                                // giá giảm dần
    'best' => 'sold DESC, p.id DESC',                        // bán chạy (theo lượt mua)
    'disc' => '(p.sale_price IS NULL OR p.sale_price <= 0 OR p.sale_price >= p.price) ASC,
               (p.price - p.sale_price) / p.price DESC',  // giảm sâu nhất
];
$orderSql = $orderMap[$sort] ?? $orderMap['new'];

// Truy vấn con: số đôi đã bán (không tính đơn đã hủy)
$SOLD = "(SELECT COALESCE(SUM(oi.quantity), 0)
          FROM order_items oi
          JOIN orders o ON o.id = oi.order_id
          WHERE oi.product_id = p.id AND o.status <> 'cancelled')";


/* =========================================================
   2. DANH SÁCH SẢN PHẨM (có phân trang)
   ========================================================= */
$total = (int)q("SELECT COUNT(*) FROM products p WHERE $whereSql", $params)->fetchColumn();
$pages = max(1, ceil($total / $perPage));
$offset = ($page - 1) * $perPage;

$rows = q(
    "SELECT p.*, b.name brand, $SOLD sold
     FROM products p
     LEFT JOIN brands b ON b.id = p.brand_id
     WHERE $whereSql
     ORDER BY $orderSql
     LIMIT $perPage OFFSET $offset",
    $params
)->fetchAll();

$cats   = q("SELECT * FROM categories WHERE status = 1")->fetchAll();
$brands = q("SELECT * FROM brands ORDER BY name")->fetchAll();

// Đang lọc/tìm kiếm? (nếu có thì ẩn banner và các mục nổi bật)
$filtered = $_GET && array_filter($_GET, fn($v, $key) => $key != 'page' && $v !== '', ARRAY_FILTER_USE_BOTH);

// Tạo link giữ nguyên bộ lọc hiện tại, chỉ đổi vài tham số
$qs = fn($override = []) => '?' . http_build_query(
    array_filter(array_merge($_GET, $override), fn($v) => $v !== '' && $v !== null)
);

/* =========================================================
   3. DỮ LIỆU CHO TRANG CHỦ (banner, bán chạy, ưu đãi)
   ========================================================= */
$slides = [];
$best   = [];
$deals  = [];

if (!$filtered) {
    // Banner: 3 sản phẩm đang giảm giá (ngẫu nhiên) + sản phẩm mới nhất, tối đa 5 slide
    $slides = q(
        "SELECT p.*, b.name brand FROM products p
         LEFT JOIN brands b ON b.id = p.brand_id
         WHERE p.status = 1 AND p.sale_price > 0 AND p.sale_price < p.price
         ORDER BY RAND() LIMIT 3"
    )->fetchAll();

    $usedIds = array_map('intval', array_column($slides, 'id')) ?: [0];
    $slides = array_merge($slides, q(
        "SELECT p.*, b.name brand FROM products p
         LEFT JOIN brands b ON b.id = p.brand_id
         WHERE p.status = 1 AND p.id NOT IN (" . implode(',', $usedIds) . ")
         ORDER BY p.id DESC LIMIT " . (5 - count($slides))
    )->fetchAll());

    // Bán chạy nhất: top 4 theo số đôi đã bán
    $best = q(
        "SELECT * FROM (
             SELECT p.*, b.name brand, $SOLD sold
             FROM products p LEFT JOIN brands b ON b.id = p.brand_id
             WHERE p.status = 1
         ) t
         WHERE sold > 0 ORDER BY sold DESC LIMIT 4"
    )->fetchAll();
    foreach ($best as $i => $item) {
        $best[$i]['rank'] = $i + 1; // huy hiệu hạng #1, #2...
    }

    // Ưu đãi: top 4 giảm sâu nhất (theo %)
    $deals = q(
        "SELECT p.*, b.name brand
         FROM products p LEFT JOIN brands b ON b.id = p.brand_id
         WHERE p.status = 1 AND p.sale_price > 0 AND p.sale_price < p.price
         ORDER BY (p.price - p.sale_price) / p.price DESC LIMIT 4"
    )->fetchAll();
}

// Màu nền cho từng slide: [màu đầu, màu giữa, màu nhấn]
$palettes = [
    ['#111827', '#312e81', '#ff4d2e'],
    ['#064e3b', '#0f766e', '#facc15'],
    ['#7c2d12', '#c2410c', '#fde047'],
    ['#1e1b4b', '#7c3aed', '#f472b6'],
    ['#0c4a6e', '#0369a1', '#34d399'],
];

// Các ô "cam kết" dưới banner
$perks = [
    ['🚚', 'Giao hàng nhanh',      'Toàn quốc 2-4 ngày'],
    ['✅', 'Chính hãng 100%',      'Cam kết hoàn tiền'],
    ['🔄', 'Đổi trả 7 ngày',       'Đổi size miễn phí'],
    ['💳', 'Thanh toán linh hoạt', 'COD, chuyển khoản, online'],
];

// Các lựa chọn sắp xếp
$sortOptions = [
    'new'  => 'Mới nhất',
    'best' => 'Bán chạy nhất',
    'disc' => 'Giảm giá nhiều',
    'asc'  => 'Giá tăng dần',
    'desc' => 'Giá giảm dần',
];

include 'includes/header.php';
?>

<?php if (!$filtered): ?>

    <?php /* ================= BANNER SLIDER ================= */ ?>
    <?php if ($slides): ?>
    <div id="heroSlider" class="carousel slide carousel-fade hero-slider mb-4"
         data-bs-ride="carousel" data-bs-interval="3500" data-bs-pause="hover">

        <div class="carousel-indicators">
            <?php foreach ($slides as $n => $s): ?>
                <button type="button" data-bs-target="#heroSlider" data-bs-slide-to="<?= $n ?>"
                        class="<?= $n == 0 ? 'active' : '' ?>" aria-label="Slide <?= $n + 1 ?>"></button>
            <?php endforeach; ?>
        </div>

        <div class="carousel-inner">
            <?php foreach ($slides as $n => $s):
                $pc  = $palettes[$n % count($palettes)];
                $pct = sale_pct($s);
            ?>
            <div class="carousel-item <?= $n == 0 ? 'active' : '' ?>"
                 style="background:linear-gradient(120deg, <?= $pc[0] ?> 0%, <?= $pc[1] ?> 60%, <?= $pc[2] ?> 150%)">

                <span class="blob b1" style="background:<?= $pc[2] ?>"></span>
                <span class="blob b2" style="background:<?= $pc[1] ?>"></span>

                <div class="row align-items-center g-0 hero-inner">
                    <div class="col-md-6 hero-text">
                        <span class="hero-tag"><?= $pct ? '🔥 GIẢM ' . $pct . '%' : '✨ HÀNG MỚI VỀ' ?></span>
                        <h1><?= e($s['name']) ?></h1>
                        <p class="hero-brand"><?= e($s['brand']) ?> · Chính hãng · Đổi trả 7 ngày</p>

                        <div class="hero-price">
                            <?= money(eff_price($s)) ?>
                            <?php if ($pct): ?><small><?= money($s['price']) ?></small><?php endif; ?>
                        </div>

                        <div>
                            <a href="<?= purl($s) ?>" class="btn btn-brand btn-lg me-2">Mua ngay</a>
                            <a href="#products" class="btn btn-outline-light btn-lg rounded-pill">Xem tất cả</a>
                        </div>
                    </div>

                    <div class="col-md-6 hero-img text-center">
                        <img src="<?= img($s['image']) ?>" alt="<?= e($s['name']) ?>">
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <button class="carousel-control-prev" type="button" data-bs-target="#heroSlider" data-bs-slide="prev">
            <span class="carousel-control-prev-icon"></span>
        </button>
        <button class="carousel-control-next" type="button" data-bs-target="#heroSlider" data-bs-slide="next">
            <span class="carousel-control-next-icon"></span>
        </button>
    </div>
    <?php endif; ?>

    <?php /* ================= Ô CAM KẾT ================= */ ?>
    <div class="row g-3 mb-4 text-center">
        <?php foreach ($perks as $perk): ?>
            <div class="col-6 col-md-3">
                <div class="perks h-100">
                    <div class="ic"><?= $perk[0] ?></div>
                    <b><?= $perk[1] ?></b>
                    <div class="small text-muted"><?= $perk[2] ?></div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <?php /* ================= BÁN CHẠY (theo lượt mua) ================= */ ?>
    <section class="mb-5">
        <div class="sec-head">
            <h4 class="fw-bold mb-0">🔥 Bán chạy nhất</h4>
            <a href="?sort=best#products">Xem tất cả →</a>
        </div>
        <div class="row">
            <?php foreach ($best as $item) echo card($item); ?>
            <?php if (!$best): ?>
                <p class="text-muted">Chưa có dữ liệu bán hàng. Sản phẩm sẽ xuất hiện ở đây khi có đơn hàng.</p>
            <?php endif; ?>
        </div>
    </section>

    <?php /* ================= ƯU ĐÃI (theo % giảm giá) ================= */ ?>
    <?php if ($deals): ?>
    <section class="deal-box mb-5">
        <div class="sec-head">
            <h4 class="fw-bold mb-0">🏷️ Sản phẩm ưu đãi</h4>
            <a href="?sale=1&sort=disc#products">Xem tất cả →</a>
        </div>
        <div class="row">
            <?php foreach ($deals as $item) echo card($item); ?>
        </div>
    </section>
    <?php endif; ?>

<?php endif; ?>


<?php /* ================= THƯƠNG HIỆU ================= */ ?>
<div id="products" class="mb-3">
    <h4 class="fw-bold mb-3">Thương hiệu</h4>
    <div class="chips">
        <a class="chip <?= empty($_GET['brand']) ? 'active' : '' ?>"
           href="<?= $qs(['brand' => '', 'page' => '']) ?>#products">Tất cả</a>

        <?php foreach ($brands as $br): ?>
            <a class="chip <?= ($_GET['brand'] ?? '') == $br['id'] ? 'active' : '' ?>"
               href="<?= $qs(['brand' => $br['id'], 'page' => '']) ?>#products"><?= e($br['name']) ?></a>
        <?php endforeach; ?>
    </div>
</div>


<?php /* ================= BỘ LỌC ================= */ ?>
<form class="filter-card row g-2 mb-4 align-items-center">
    <input type="hidden" name="q" value="<?= e($keyword) ?>">
    <input type="hidden" name="brand" value="<?= e($_GET['brand'] ?? '') ?>">
    <?php if (!empty($_GET['sale'])): ?><input type="hidden" name="sale" value="1"><?php endif; ?>

    <div class="col-6 col-md-2">
        <input type="number" name="min" class="form-control" placeholder="Giá từ" value="<?= e($min) ?>">
    </div>
    <div class="col-6 col-md-2">
        <input type="number" name="max" class="form-control" placeholder="Giá đến" value="<?= e($max) ?>">
    </div>

    <div class="col-6 col-md-3">
        <select name="cat" class="form-select">
            <option value="">Tất cả danh mục</option>
            <?php foreach ($cats as $c): ?>
                <option value="<?= $c['id'] ?>" <?= ($_GET['cat'] ?? '') == $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>

    <div class="col-6 col-md-3">
        <select name="sort" class="form-select">
            <?php foreach ($sortOptions as $value => $label): ?>
                <option value="<?= $value ?>" <?= $sort == $value ? 'selected' : '' ?>><?= $label ?></option>
            <?php endforeach; ?>
        </select>
    </div>

    <div class="col-12 col-md-2">
        <button class="btn btn-dark w-100">Lọc</button>
    </div>
</form>


<?php /* ================= DANH SÁCH SẢN PHẨM ================= */ ?>
<p class="text-muted">
    <?= $total ?> sản phẩm<?= $keyword !== '' ? ' cho "' . e($keyword) . '"' : '' ?>
</p>

<div class="row">
    <?php foreach ($rows as $item) echo card($item); ?>
    <?php if (!$rows): ?>
        <p class="text-center py-5">Không tìm thấy sản phẩm phù hợp.</p>
    <?php endif; ?>
</div>


<?php /* ================= PHÂN TRANG ================= */ ?>
<?php if ($pages > 1): ?>
<nav>
    <ul class="pagination justify-content-center">
        <?php for ($i = 1; $i <= $pages; $i++): ?>
            <li class="page-item <?= $i == $page ? 'active' : '' ?>">
                <a class="page-link" href="<?= $qs(['page' => $i]) ?>#products"><?= $i ?></a>
            </li>
        <?php endfor; ?>
    </ul>
</nav>
<?php endif; ?>

<?php include 'includes/footer.php'; ?>
