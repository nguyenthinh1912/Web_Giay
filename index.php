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
3. DỮ LIỆU CHO TRANG CHỦ (banner, bán chạy, ưu đãi, đổi trả 7 ngày)
   ========================================================= */
$slides = [];
$best   = [];
$deals  = [];

// Chỉ cho phép đổi trả trong 7 ngày khi đơn đã được xác nhận "Đã giao" (status = 'delivered')
$returnCheck = [
    'eligible'    => false,
    'order_id'    => 0,
    'lead_ok'     => 'Đơn hàng của bạn có vấn đề gì sao?',
    'cta_ok'      => 'Đổi trả ngay.',
    'msg_exp'     => 'Thời gian đổi trả đã quá hạn',
    'sub_ok'      => 'Áp dụng trong vòng 7 ngày kể từ khi đơn hàng được xác nhận Đã giao.',
    'sub_exp'     => 'Chỉ áp dụng cho đơn hàng Đã giao trong vòng 7 ngày (đơn đang chờ xác nhận, đã xác nhận hoặc đang giao chưa áp dụng đổi trả 7 ngày).',
];

if (!$filtered) {
    if (function_exists('user') && user()) {
        $uid = (int)user()['id'];

        $colsStmt = q(
            "SELECT COLUMN_NAME
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders'"
        );
        $orderCols = $colsStmt ? $colsStmt->fetchAll(PDO::FETCH_COLUMN) : [];

        $selectFields = ['id', 'status', 'created_at'];
        foreach (['delivered_at', 'updated_at'] as $optCol) {
            if (in_array($optCol, $orderCols, true)) {
                $selectFields[] = $optCol;
            }
        }

        $deliveredOrders = q(
            "SELECT " . implode(', ', $selectFields) . "
             FROM orders
             WHERE user_id = ? AND status = 'delivered'
             ORDER BY id DESC",
            [$uid]
        )->fetchAll();

        $nowTs        = time();
        $sevenDaysSec = 7 * 86400;

        foreach ($deliveredOrders as $ord) {
            if (($ord['status'] ?? '') !== 'delivered') {
                continue;
            }
            $dateRef = $ord['delivered_at'] ?? ($ord['updated_at'] ?? ($ord['created_at'] ?? ''));
            if (empty($dateRef)) {
                continue;
            }
            $refTs = strtotime((string)$dateRef);
            if ($refTs !== false && ($nowTs - $refTs) <= $sevenDaysSec) {
                $returnCheck['eligible'] = true;
                $returnCheck['order_id'] = (int)$ord['id'];
                break;
            }
        }
    }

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

<style>
    /* ----- Ô Đổi trả 7 ngày phát sáng nhấp nháy nhẹ ----- */
    .perk-return-trigger {
        cursor: pointer;
        position: relative;
        border: 1.5px solid rgba(255, 77, 46, .45) !important;
        background: linear-gradient(180deg, #ffffff 0%, #fff8f6 100%);
        animation: perkGlowPulse 2.4s ease-in-out infinite;
        transition: transform .2s ease, border-color .2s ease;
    }
    .perk-return-trigger:hover {
        transform: translateY(-3px);
        border-color: rgba(255, 77, 46, .85) !important;
    }
    @keyframes perkGlowPulse {
        0%, 100% {
            box-shadow: 0 0 0 0 rgba(255, 77, 46, 0), 0 4px 14px rgba(255, 77, 46, .16);
        }
        50% {
            box-shadow: 0 0 20px 5px rgba(255, 77, 46, .38), 0 6px 22px rgba(250, 204, 21, .28);
        }
    }

    /* ----- Overlay làm mờ toàn bộ nền sau ----- */
    .return-modal-backdrop {
        position: fixed;
        inset: 0;
        z-index: 1055;
        display: none;
        align-items: center;
        justify-content: center;
        padding: 20px;
        background: rgba(15, 23, 42, .56);
        backdrop-filter: blur(7px);
        -webkit-backdrop-filter: blur(7px);
        opacity: 0;
        transition: opacity .22s ease;
    }
    .return-modal-backdrop.is-open {
        display: flex;
        opacity: 1;
    }

    /* ----- Hộp thông báo xanh pastel + ánh sáng lấp lánh nhẹ phía sau ----- */
    .return-modal-card {
        width: 100%;
        max-width: 560px;
        border-radius: 24px;
        background: linear-gradient(155deg, #f2fdf8 0%, #e4f7ef 55%, #d8f3ea 100%);
        border: 1.5px solid rgba(110, 231, 183, .85);
        box-shadow:
            0 24px 60px rgba(15, 23, 42, .34),
            0 0 36px 6px rgba(167, 243, 208, .55),
            0 0 64px 12px rgba(186, 230, 253, .38);
        padding: 30px 28px 26px;
        text-align: center;
        position: relative;
        overflow: hidden;
        isolation: isolate;
        transform: translateY(14px) scale(.97);
        transition: transform .24s cubic-bezier(.22, 1, .36, 1);
    }
    .return-modal-card::before {
        content: "";
        position: absolute;
        inset: -45%;
        z-index: -1;
        pointer-events: none;
        background:
            radial-gradient(circle at 22% 25%, rgba(255, 255, 255, .85) 0%, rgba(255, 255, 255, 0) 28%),
            radial-gradient(circle at 78% 20%, rgba(167, 243, 208, .75) 0%, rgba(167, 243, 208, 0) 34%),
            radial-gradient(circle at 65% 82%, rgba(186, 230, 253, .72) 0%, rgba(186, 230, 253, 0) 36%),
            conic-gradient(from 110deg at 50% 50%, rgba(255, 255, 255, 0) 0deg, rgba(255, 255, 255, .42) 45deg, rgba(255, 255, 255, 0) 95deg, rgba(167, 243, 208, .35) 210deg, rgba(255, 255, 255, 0) 360deg);
        filter: blur(10px);
        animation: pastelShimmerSpin 7s linear infinite, pastelSparklePulse 2.8s ease-in-out infinite;
    }
    .return-modal-backdrop.is-open .return-modal-card {
        transform: translateY(0) scale(1);
    }

    @keyframes pastelShimmerSpin {
        0% {
            transform: rotate(0deg) scale(1);
        }
        50% {
            transform: rotate(180deg) scale(1.06);
        }
        100% {
            transform: rotate(360deg) scale(1);
        }
    }

    @keyframes pastelSparklePulse {
        0%, 100% {
            opacity: .62;
        }
        50% {
            opacity: 1;
        }
    }

    .return-modal-close {
        position: absolute;
        top: 14px;
        right: 14px;
        width: 36px;
        height: 36px;
        border: 1px solid rgba(15, 118, 110, .18);
        border-radius: 50%;
        background: rgba(255, 255, 255, .82);
        color: #134e4a;
        font-size: 1.1rem;
        line-height: 1;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        transition: background .18s ease, color .18s ease;
    }
    .return-modal-close:hover {
        background: #ffffff;
        color: #0f172a;
    }

    .return-modal-badge {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
        padding: 6px 14px;
        border-radius: 999px;
        font-size: .82rem;
        font-weight: 700;
        letter-spacing: .2px;
        margin-bottom: 14px;
    }
    .return-modal-badge.is-ok {
        background: rgba(255, 255, 255, .86);
        color: #166534;
        border: 1px solid rgba(34, 197, 94, .3);
    }
    .return-modal-badge.is-exp {
        background: #fee2e2;
        color: #991b1b;
    }

    .return-modal-title {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        gap: 4px;
        font-size: 1.32rem;
        font-weight: 800;
        line-height: 1.35;
        color: #0f172a;
        margin: 0 auto 12px;
        max-width: 460px;
    }
    .return-modal-cta-inline {
        display: inline-block;
        color: #e11d48;
        font-size: 1.42rem;
        font-weight: 900;
        text-decoration: none;
    }
    .return-modal-desc {
        font-size: .95rem;
        color: #334155;
        margin: 0 auto 22px;
        max-width: 460px;
    }

    /* Nút Đổi trả ngay nổi bật, to rõ, không icon */
    .btn-return-cta {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 170px;
        padding: 13px 30px;
        font-size: 1.15rem;
        font-weight: 800;
        letter-spacing: .2px;
        color: #ffffff !important;
        text-decoration: none;
        border: none;
        border-radius: 14px;
        background: linear-gradient(135deg, #ff4d2e 0%, #e11d48 100%);
        box-shadow: 0 10px 24px rgba(225, 29, 72, .35);
        transition: transform .18s ease, box-shadow .18s ease, filter .18s ease;
    }
    .btn-return-cta:hover {
        transform: translateY(-2px) scale(1.02);
        box-shadow: 0 14px 28px rgba(225, 29, 72, .45);
        filter: brightness(1.04);
    }

    .btn-return-dismiss {
        min-width: 110px;
        padding: 12px 24px;
        font-size: 1rem;
        font-weight: 700;
        border-radius: 14px;
    }

    @media (prefers-reduced-motion: reduce) {
        .perk-return-trigger,
        .return-modal-backdrop,
        .return-modal-card,
        .return-modal-card::before,
        .btn-return-cta {
            animation: none !important;
            transition: none !important;
        }
    }
</style>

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
        <?php foreach ($perks as $idx => $perk):
            $isReturnPerk = ($idx === 2);
        ?>
            <div class="col-6 col-md-3">
                <div class="perks h-100 <?= $isReturnPerk ? 'perk-return-trigger' : '' ?>"
                     <?php if ($isReturnPerk): ?>
                         id="perkReturn7Days"
                         role="button"
                         tabindex="0"
                         aria-label="Kiểm tra đổi trả 7 ngày"
                     <?php endif; ?>>
                    <div class="ic"><?= $perk[0] ?></div>
                    <b><?= $perk[1] ?></b>
                    <div class="small text-muted"><?= $perk[2] ?></div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <!-- Modal thông báo đổi trả 7 ngày ở giữa màn hình -->
    <div id="return7DaysModal" class="return-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="return7DaysTitle" aria-hidden="true">
        <div class="return-modal-card">
            <button type="button" id="return7DaysClose" class="return-modal-close" aria-label="Đóng thông báo">&times;</button>
            <div id="return7DaysBadge" class="return-modal-badge"></div>
            <h5 id="return7DaysTitle" class="return-modal-title"></h5>
            <p id="return7DaysDesc" class="return-modal-desc"></p>

            <div class="d-flex justify-content-center align-items-center flex-wrap gap-3">
                <a id="return7DaysAction" href="orders.php" class="btn-return-cta d-none">Đổi trả ngay</a>
                <button type="button" id="return7DaysOkBtn" class="btn btn-dark btn-return-dismiss">Đóng</button>
            </div>
        </div>
    </div>

    <script>
        (function () {
            const trigger = document.getElementById('perkReturn7Days');
            const modal   = document.getElementById('return7DaysModal');
            const closeBtn= document.getElementById('return7DaysClose');
            const okBtn   = document.getElementById('return7DaysOkBtn');
            const badgeEl = document.getElementById('return7DaysBadge');
            const titleEl = document.getElementById('return7DaysTitle');
            const descEl  = document.getElementById('return7DaysDesc');
            const btnEl   = document.getElementById('return7DaysAction');
            if (!trigger || !modal || !titleEl || !descEl || !btnEl || !badgeEl) return;

            const info = <?= json_encode($returnCheck, JSON_UNESCAPED_UNICODE) ?>;

            function openModal() {
                badgeEl.classList.remove('is-ok', 'is-exp');
                titleEl.innerHTML = '';

                if (info.eligible) {
                    badgeEl.classList.add('is-ok');
                    badgeEl.textContent = 'ĐỦ ĐIỀU KIỆN ĐỔI TRẢ 7 NGÀY';

                    const leadSpan = document.createElement('span');
                    leadSpan.textContent = info.lead_ok;

                    const ctaSpan = document.createElement('span');
                    ctaSpan.className = 'return-modal-cta-inline';
                    ctaSpan.textContent = info.cta_ok;

                    titleEl.appendChild(leadSpan);
                    titleEl.appendChild(ctaSpan);

                    descEl.textContent  = info.sub_ok;
                    btnEl.href = info.order_id > 0 ? ('orders.php?id=' + info.order_id + '#returnBox') : 'orders.php';
                    btnEl.classList.remove('d-none');
                } else {
                    badgeEl.classList.add('is-exp');
                    badgeEl.textContent = 'CHƯA ÁP DỤNG / QUÁ HẠN ĐỔI TRẢ';
                    titleEl.textContent = info.msg_exp;
                    descEl.textContent  = info.sub_exp;
                    btnEl.classList.add('d-none');
                }

                modal.style.display = 'flex';
                requestAnimationFrame(function () {
                    modal.classList.add('is-open');
                });
                modal.setAttribute('aria-hidden', 'false');
                document.body.style.overflow = 'hidden';
            }

            function closeModal() {
                modal.classList.remove('is-open');
                modal.setAttribute('aria-hidden', 'true');
                document.body.style.overflow = '';
                setTimeout(function () {
                    if (!modal.classList.contains('is-open')) {
                        modal.style.display = 'none';
                    }
                }, 220);
            }

            trigger.addEventListener('click', openModal);
            trigger.addEventListener('keydown', function (e) {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    openModal();
                }
            });

            if (closeBtn) closeBtn.addEventListener('click', closeModal);
            if (okBtn) okBtn.addEventListener('click', closeModal);

            modal.addEventListener('click', function (e) {
                if (e.target === modal) {
                    closeModal();
                }
            });

            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape' && modal.classList.contains('is-open')) {
                    closeModal();
                }
            });
        })();
    </script>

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