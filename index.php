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
    'eligible'      => false,
    'order_id'      => 0,
    'days_left'     => 0,
    'days_left_txt' => '',
    'lead_ok'       => 'Đơn hàng của bạn có vấn đề gì sao?',
    'cta_ok'        => 'Đổi trả ngay.',
    'msg_exp'       => 'Thời gian đổi trả đã quá hạn',
    'sub_ok'        => '',
    'sub_exp'       => 'Chỉ áp dụng cho đơn hàng Đã giao trong vòng 7 ngày (đơn đang chờ xác nhận, đã xác nhận hoặc đang giao chưa áp dụng đổi trả 7 ngày).',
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
                $remSec   = max(0, $sevenDaysSec - ($nowTs - $refTs));
                $daysLeft = max(1, (int)ceil($remSec / 86400));
                $returnCheck['eligible']      = true;
                $returnCheck['order_id']      = (int)$ord['id'];
                $returnCheck['days_left']     = $daysLeft;
                $returnCheck['days_left_txt'] = 'Còn ' . $daysLeft . ' ngày áp dụng';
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

<script type="module" src="https://ajax.googleapis.com/ajax/libs/model-viewer/3.5.0/model-viewer.min.js"></script>

<style>
    /* ----- Ô Đổi trả 7 ngày tông xanh băng thanh + hiệu ứng bản vẽ rõ nét ----- */
    .perk-return-trigger {
        cursor: pointer;
        position: relative;
        overflow: hidden;
        border: 1.5px solid rgba(14, 165, 233, .55) !important;
        background: linear-gradient(155deg, #f8fdff 0%, #e0f7fa 58%, #ccf2f8 100%);
        box-shadow: 0 10px 26px rgba(14, 165, 233, .16), inset 0 1px 0 rgba(255, 255, 255, .95);
        animation: icePerkPulse 3s cubic-bezier(.22, 1, .36, 1) infinite;
        transition: transform .3s cubic-bezier(.22, 1, .36, 1), box-shadow .3s cubic-bezier(.22, 1, .36, 1), border-color .25s ease;
        will-change: transform;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
    }
    .perk-return-blueprint {
        position: absolute;
        inset: 0;
        width: 100%;
        height: 100%;
        z-index: 0;
        pointer-events: none;
        opacity: .92;
    }
    .perk-return-trigger > :not(.perk-return-blueprint):not(.perk-return-hitbox) {
        position: relative;
        z-index: 1;
        pointer-events: none;
    }
    .perk-return-hitbox {
        position: absolute;
        inset: 0;
        z-index: 4;
        background: transparent;
        cursor: pointer;
        pointer-events: auto;
    }
    .perk-return-trigger::after {
        content: "";
        position: absolute;
        top: -25%;
        left: -80%;
        width: 52%;
        height: 150%;
        background: linear-gradient(90deg, rgba(255, 255, 255, 0) 0%, rgba(255, 255, 255, .78) 50%, rgba(255, 255, 255, 0) 100%);
        transform: skewX(-20deg);
        animation: iceSheenGlide 4.8s cubic-bezier(.22, 1, .36, 1) infinite;
        pointer-events: none;
        z-index: 2;
    }
    .perk-return-trigger:hover {
        transform: translateY(-4px) scale(1.015);
        border-color: rgba(2, 132, 199, .82) !important;
        box-shadow: 0 18px 34px rgba(14, 165, 233, .25), inset 0 1px 0 #ffffff;
    }
    .perk-return-main {
        font-size: clamp(1.12rem, 1.4vw, 1.32rem);
        font-weight: 950;
        line-height: 1.25;
        color: #0f172a;
        letter-spacing: -.015em;
        margin-bottom: 4px;
    }
    .perk-return-seven {
        color: #ec4899;
        font-weight: 950;
        text-shadow: 0 1px 2px rgba(190, 24, 93, .22);
    }
    .perk-return-sub {
        font-size: clamp(.98rem, 1.18vw, 1.12rem);
        font-weight: 800;
        line-height: 1.3;
        color: #0f172a;
    }
    .perk-return-care {
        color: #f97316;
        font-weight: 950;
        text-shadow: 0 1px 2px rgba(154, 52, 18, .24);
    }
    @keyframes icePerkPulse {
        0%, 100% { box-shadow: 0 8px 22px rgba(14, 165, 233, .15), 0 0 0 0 rgba(125, 211, 252, .22); }
        50% { box-shadow: 0 14px 30px rgba(14, 165, 233, .24), 0 0 22px 4px rgba(165, 243, 252, .36); }
    }
    @keyframes iceSheenGlide {
        0%, 66% { left: -80%; opacity: 0; }
        78% { opacity: 1; }
        100% { left: 135%; opacity: 0; }
    }

    /* ----- Nền xanh băng thanh phủ toàn màn hình (lan nhẹ sang trái) ----- */
    .ice-modal-backdrop {
        position: fixed;
        inset: 0;
        z-index: 3000;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: clamp(12px, 2.2vw, 24px);
        background:
            radial-gradient(circle at 38% 36%, rgba(186, 230, 253, .55) 0%, rgba(186, 230, 253, 0) 48%),
            radial-gradient(circle at 82% 24%, rgba(165, 243, 252, .9) 0%, rgba(165, 243, 252, 0) 52%),
            radial-gradient(circle at 60% 88%, rgba(186, 230, 253, .82) 0%, rgba(186, 230, 253, 0) 54%),
            linear-gradient(108deg, #f5fbfe 0%, #eaf7fc 42%, #d8f2fa 74%, #c9ecf7 100%);
        opacity: 0;
        visibility: hidden;
        pointer-events: none;
        transition: opacity .32s cubic-bezier(.22, 1, .36, 1), visibility .32s cubic-bezier(.22, 1, .36, 1);
        will-change: opacity;
    }
    .ice-modal-backdrop.is-open {
        opacity: 1;
        visibility: visible;
        pointer-events: auto;
    }

    /* ----- Khung kính mờ băng thanh full màn hình ----- */
    .ice-modal-card {
        width: 100%;
        height: 100%;
        max-width: 100%;
        max-height: 100%;
        border-radius: clamp(20px, 2.5vw, 34px);
        background:
            radial-gradient(circle at 78% 28%, rgba(165, 243, 252, .44) 0%, rgba(165, 243, 252, 0) 54%),
            radial-gradient(circle at 42% 48%, rgba(186, 230, 253, .24) 0%, rgba(186, 230, 253, 0) 46%),
            linear-gradient(106deg, rgba(255, 255, 255, .92) 0%, rgba(250, 253, 255, .86) 44%, rgba(232, 249, 254, .76) 76%, rgba(220, 246, 253, .74) 100%);
        backdrop-filter: blur(18px) saturate(140%);
        -webkit-backdrop-filter: blur(18px) saturate(140%);
        border: 2px solid rgba(255, 255, 255, .92);
        box-shadow:
            0 24px 72px rgba(14, 116, 144, .16),
            0 0 0 1px rgba(186, 230, 253, .55),
            inset 0 1px 1px rgba(255, 255, 255, .98);
        padding: clamp(18px, 2.6vw, 34px) clamp(20px, 3.6vw, 52px);
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        position: relative;
        overflow: hidden;
        isolation: isolate;
        contain: layout style paint;
        transform: translate3d(0, 10px, 0) scale(.99);
        transition: transform .36s cubic-bezier(.22, 1, .36, 1);
        will-change: transform;
    }
    .ice-modal-card::before {
        content: "";
        position: absolute;
        inset: -25%;
        z-index: -1;
        pointer-events: none;
        background:
            radial-gradient(circle at 38% 42%, rgba(125, 211, 252, .18) 0%, rgba(125, 211, 252, 0) 42%),
            radial-gradient(circle at 76% 32%, rgba(125, 211, 252, .32) 0%, rgba(125, 211, 252, 0) 44%),
            radial-gradient(circle at 64% 78%, rgba(153, 246, 228, .28) 0%, rgba(153, 246, 228, 0) 44%);
        animation: iceAuraDrift 12s ease-in-out infinite alternate;
        will-change: transform;
    }
    .ice-modal-backdrop.is-open .ice-modal-card {
        transform: translate3d(0, 0, 0) scale(1);
    }
    @keyframes iceAuraDrift {
        0% { transform: translate3d(-1.5%, -1%, 0) scale(1); }
        100% { transform: translate3d(1.5%, 1%, 0) scale(1.03); }
    }

    /* Họa tiết bản vẽ kỹ thuật đế giày full trong phạm vi khung 01 Tổng quan, chìm dưới đôi giày 3D */
    .ice-blueprint-layer {
        position: absolute;
        inset: calc(-1 * clamp(18px, 2.6vw, 34px)) calc(-1 * clamp(20px, 3.6vw, 52px));
        z-index: 0;
        pointer-events: none;
        overflow: hidden;
        opacity: .42;
        contain: strict;
    }
    .ice-blueprint-svg {
        width: 100%;
        height: 100%;
        display: block;
    }

    /* Bản vẽ nền riêng cho 02 • Quyền lợi: hệ lưới trục & thước đo chiều dài form giày dày và rõ nét */
    .ice-benefits-blueprint {
        position: absolute;
        inset: calc(-1 * clamp(18px, 2.6vw, 34px)) calc(-1 * clamp(20px, 3.6vw, 52px));
        z-index: 0;
        pointer-events: none;
        overflow: hidden;
        opacity: .72;
        contain: strict;
    }

    /* Bản vẽ nền riêng cho 03 • Điều kiện: sơ đồ cung tròn đo góc & mặt cắt đệm kiểm tra */
    .ice-terms-blueprint {
        position: absolute;
        inset: calc(-1 * clamp(18px, 2.6vw, 34px)) calc(-1 * clamp(20px, 3.6vw, 52px));
        z-index: 0;
        pointer-events: none;
        overflow: hidden;
        opacity: .46;
        contain: strict;
    }

    /* Chuyển cảnh mượt khi bấm Đổi trả ngay */
    .ice-modal-card.is-returning .ice-stage-viewport {
        transform: translate3d(0, -20px, 0) scale(.97);
        opacity: .12;
        transition: transform .52s cubic-bezier(.22, 1, .36, 1), opacity .46s ease;
    }
    .ice-return-wave {
        position: absolute;
        inset: 0;
        z-index: 25;
        pointer-events: none;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        gap: 16px;
        opacity: 0;
        overflow: hidden;
        background:
            radial-gradient(circle at 50% 48%, rgba(255, 255, 255, .94) 0%, rgba(224, 247, 250, .82) 55%, rgba(186, 230, 253, .88) 100%);
        transition: opacity .32s ease;
    }
    .ice-return-wave.is-active {
        opacity: 1;
    }
    .ice-return-wave-pill {
        position: relative;
        z-index: 2;
        padding: 10px 26px;
        border-radius: 999px;
        background: #0d1b34;
        color: #ffffff;
        font-size: .86rem;
        font-weight: 800;
        letter-spacing: .09em;
        text-transform: uppercase;
        box-shadow: 0 12px 26px rgba(13, 27, 52, .24);
        opacity: 0;
        transform: translate3d(0, 8px, 0);
        transition: opacity .32s ease .1s, transform .36s cubic-bezier(.22, 1, .36, 1) .1s;
    }
    .ice-return-wave.is-active .ice-return-wave-pill {
        opacity: 1;
        transform: translate3d(0, 0, 0);
    }

    /* Thanh trên cùng */
    .ice-stage-top {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        flex-wrap: wrap;
        position: relative;
        z-index: 10;
    }
    .ice-stage-brand {
        font-size: clamp(.78rem, 1.05vw, .92rem);
        font-weight: 900;
        letter-spacing: .14em;
        text-transform: uppercase;
        color: #0f4c5c;
    }
    .ice-stage-controls {
        display: flex;
        align-items: center;
        gap: 8px;
    }

    /* Thanh cuộn / điều hướng dọc bên phải */
    .ice-scene-tabs {
        --scroll-progress: 0%;
        position: fixed;
        right: clamp(22px, 2.8vw, 44px);
        top: 50%;
        transform: translateY(-50%);
        z-index: 15;
        display: inline-flex;
        flex-direction: column;
        align-items: center;
        justify-content: space-between;
        width: 42px;
        height: min(56vh, 385px);
        min-height: 270px;
        padding: 22px 0;
        border-radius: 999px;
        background: rgba(255, 255, 255, .44);
        border: 1px solid rgba(255, 255, 255, .9);
        backdrop-filter: blur(12px);
        -webkit-backdrop-filter: blur(12px);
        box-shadow: 0 10px 24px rgba(14, 116, 144, .1);
    }
    .ice-scene-tabs::before {
        content: "";
        position: absolute;
        top: 18px;
        bottom: 18px;
        left: 50%;
        transform: translateX(-50%);
        width: 2px;
        border-radius: 999px;
        background: rgba(255, 255, 255, .92);
        pointer-events: none;
    }
    .ice-scene-rail-track {
        position: absolute;
        top: 18px;
        bottom: 18px;
        left: 50%;
        transform: translateX(-50%);
        width: 2.5px;
        border-radius: 999px;
        overflow: hidden;
        pointer-events: none;
    }
    .ice-scene-rail-fill {
        position: absolute;
        top: 0;
        left: 0;
        width: 100%;
        height: var(--scroll-progress, 0%);
        border-radius: 999px;
        background: linear-gradient(180deg, #bef264 0%, #a3e635 55%, #84cc16 100%);
        box-shadow: 0 0 8px rgba(163, 230, 53, .85);
        transition: height .42s cubic-bezier(.22, 1, .36, 1);
    }
    .ice-scene-rail-top {
        position: absolute;
        top: 10px;
        left: 50%;
        transform: translateX(-50%);
        width: 6.5px;
        height: 6.5px;
        border-radius: 50%;
        background: #a3e635;
        box-shadow: 0 0 0 2.5px rgba(163, 230, 53, .28);
        pointer-events: none;
    }
    .ice-scene-rail-bottom {
        position: absolute;
        bottom: 10px;
        left: 50%;
        transform: translateX(-50%);
        width: 5.5px;
        height: 5.5px;
        border-radius: 50%;
        background: rgba(255, 255, 255, .92);
        pointer-events: none;
        transition: background .35s ease, box-shadow .35s ease;
    }
    .ice-scene-tabs.is-end .ice-scene-rail-bottom {
        background: #84cc16;
        box-shadow: 0 0 0 2.5px rgba(163, 230, 53, .3);
    }
    .ice-scene-btn {
        position: relative;
        z-index: 1;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 26px;
        height: 26px;
        border: none;
        background: transparent;
        color: #334155;
        font-size: .7rem;
        font-weight: 500;
        padding: 0;
        cursor: pointer;
        transition: transform .2s ease;
    }
    .ice-scene-btn-label {
        position: absolute;
        right: calc(100% + 10px);
        top: 50%;
        transform: translateY(-50%);
        padding: 3px 9px;
        border-radius: 999px;
        white-space: nowrap;
        background: transparent;
        color: #475569;
        font-weight: 500;
        transition: background .2s ease, color .2s ease, box-shadow .2s ease;
    }
    .ice-scene-btn-node {
        width: 20px;
        height: 20px;
        border-radius: 50%;
        background: rgba(255, 255, 255, .96);
        border: 1px solid rgba(100, 116, 139, .45);
        color: #334155;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
        transition: all .2s ease;
    }
    .ice-scene-btn-node svg {
        width: 10.5px;
        height: 10.5px;
        stroke: currentColor;
        fill: none;
        stroke-width: 1.85;
        stroke-linecap: round;
        stroke-linejoin: round;
    }
    .ice-scene-btn.is-passed .ice-scene-btn-node {
        border-color: #84cc16;
        color: #4d7c0f;
    }
    .ice-scene-btn.is-active .ice-scene-btn-label {
        background: #0d1b34;
        color: #ffffff;
        font-weight: 700;
        box-shadow: 0 3px 10px rgba(13, 27, 52, .22);
    }
    .ice-scene-btn.is-active .ice-scene-btn-node {
        background: #ffffff;
        border-color: #84cc16;
        color: #0f172a;
        box-shadow: 0 0 0 2.5px rgba(163, 230, 53, .45);
    }
    .ice-modal-close {
        position: fixed;
        right: clamp(22px, 2.8vw, 44px);
        top: clamp(28px, 4.6vw, 56px);
        z-index: 20;
        width: 42px;
        height: 42px;
        padding: 0;
        margin: 0;
        border: 1.5px solid rgba(255, 255, 255, .92);
        border-radius: 50%;
        background: #ef4444;
        color: #ffffff;
        cursor: pointer;
        display: flex;
        align-items: center;
        justify-content: center;
        box-shadow: 0 8px 20px rgba(239, 68, 68, .32);
        transition: transform .25s cubic-bezier(.22, 1, .36, 1), background .2s ease, box-shadow .2s ease;
    }
    .ice-modal-close svg {
        width: 14px;
        height: 14px;
        display: block;
        stroke: currentColor;
        stroke-width: 2.5;
        stroke-linecap: round;
        pointer-events: none;
    }
    .ice-modal-close:hover {
        background: #dc2626;
        box-shadow: 0 10px 24px rgba(220, 38, 38, .42);
        transform: rotate(90deg);
    }

    /* Vùng chuyển cảnh DỌC mượt mà, nhẹ GPU */
    .ice-stage-viewport {
        flex: 1;
        position: relative;
        overflow: hidden;
        width: 100%;
        min-height: 260px;
        z-index: 2;
        contain: layout style paint;
        transition: transform .52s cubic-bezier(.22, 1, .36, 1), opacity .46s ease;
    }
    .ice-scene {
        position: absolute;
        inset: 0;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        text-align: center;
        padding: 8px 14px;
        opacity: 0;
        pointer-events: none;
        transform: translate3d(0, 42px, 0);
        transition:
            transform .48s cubic-bezier(.22, 1, .36, 1),
            opacity .38s cubic-bezier(.22, 1, .36, 1);
        will-change: transform, opacity;
    }
    .ice-scene.is-above {
        transform: translate3d(0, -42px, 0);
    }
    .ice-scene.is-active {
        opacity: 1;
        pointer-events: auto;
        transform: translate3d(0, 0, 0);
    }

    /* Cảnh 0: Bố cục 2 cột - Trái là đôi giày 3D tương tác được, Phải là nội dung chữ dịch sang phải */
    .ice-scene-hero-split {
        position: relative;
        z-index: 2;
        display: grid;
        grid-template-columns: minmax(0, 1.62fr) minmax(0, .82fr);
        align-items: center;
        gap: clamp(8px, 1.6vw, 22px);
        width: 100%;
        height: 100%;
        max-width: 1420px;
        padding: 4px clamp(52px, 5.5vw, 86px) 4px 0;
        text-align: left;
    }
    .ice-3d-showcase {
        position: relative;
        z-index: 3;
        width: 100%;
        height: min(82vh, 700px);
        min-height: 380px;
        display: flex;
        align-items: center;
        justify-content: center;
        background: transparent;
        transform: translate3d(-12%, -3%, 0);
        pointer-events: auto;
        contain: layout style;
    }
    model-viewer.ice-shoe-viewer {
        width: 100%;
        height: 100%;
        background: transparent;
        --poster-color: transparent;
        cursor: grab;
        position: relative;
        z-index: 4;
        transform: translateZ(0);
    }
    model-viewer.ice-shoe-viewer:active {
        cursor: grabbing;
    }
    .ice-hero-content {
        position: relative;
        z-index: 2;
        display: flex;
        flex-direction: column;
        align-items: flex-start;
        justify-content: center;
        text-align: left;
        padding-left: clamp(2px, .8vw, 10px);
    }

    /* Stagger mượt từng phần tử con khi cảnh xuất hiện */
    .ice-scene .ice-stagger {
        opacity: 0;
        transform: translate3d(0, 14px, 0);
        transition: transform .42s cubic-bezier(.22, 1, .36, 1), opacity .34s ease;
        will-change: transform, opacity;
    }
    .ice-scene.is-above .ice-stagger {
        transform: translate3d(0, -14px, 0);
    }
    .ice-scene.is-active .ice-stagger {
        opacity: 1;
        transform: translate3d(0, 0, 0);
    }
    .ice-scene.is-active .ice-stagger:nth-child(1) { transition-delay: .02s; }
    .ice-scene.is-active .ice-stagger:nth-child(2) { transition-delay: .05s; }
    .ice-scene.is-active .ice-stagger:nth-child(3) { transition-delay: .08s; }
    .ice-scene.is-active .ice-stagger:nth-child(4) { transition-delay: .11s; }

    .ice-hero-word {
        font-size: clamp(2rem, 4.4vw, 3.6rem);
        font-weight: 950;
        line-height: 1;
        letter-spacing: -.035em;
        text-transform: uppercase;
        color: rgba(255, 255, 255, .96);
        text-shadow: 0 10px 26px rgba(14, 116, 144, .22);
        margin-bottom: 12px;
        user-select: none;
    }
    .ice-hero-seven {
        color: #f472b6;
    }
    .ice-hero-care {
        color: #fb923c;
        text-shadow: 0 6px 20px rgba(251, 146, 60, .28);
    }

    .ice-modal-meta {
        display: flex;
        align-items: center;
        justify-content: flex-start;
        flex-wrap: wrap;
        gap: 8px;
        margin-bottom: 12px;
    }
    .ice-scene:not([data-scene-panel="0"]) .ice-modal-meta {
        justify-content: center;
    }
    .ice-modal-badge {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        padding: 6px 15px;
        border-radius: 999px;
        font-size: .78rem;
        font-weight: 900;
        letter-spacing: .08em;
        text-transform: uppercase;
    }
    .ice-modal-badge.is-ok {
        background: rgba(224, 242, 254, .95);
        color: #0369a1;
        border: 1px solid rgba(56, 189, 248, .45);
    }
    .ice-modal-badge.is-exp {
        background: rgba(254, 226, 226, .95);
        color: #991b1b;
        border: 1px solid rgba(239, 68, 68, .3);
    }
    .ice-days-pill {
        display: inline-flex;
        align-items: center;
        padding: 6px 14px;
        border-radius: 999px;
        font-size: .78rem;
        font-weight: 800;
        color: #0e7490;
        background: rgba(255, 255, 255, .92);
        border: 1px solid rgba(34, 211, 238, .45);
    }

    .ice-modal-title {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        gap: 12px;
        font-size: clamp(1.3rem, 2.4vw, 2rem);
        font-weight: 900;
        line-height: 1.22;
        letter-spacing: -.025em;
        color: #0f172a;
        margin: 0 auto 12px;
        max-width: 820px;
    }
    .ice-hero-content .ice-modal-title {
        align-items: flex-start;
        margin: 0 0 14px;
        max-width: none;
        font-size: clamp(1.25rem, 1.85vw, 1.78rem);
    }
    .ice-hero-content .ice-modal-title > span:first-child {
        white-space: nowrap;
    }

    /* Nút "Đổi trả ngay." theo chuột */
    .ice-modal-cta-inline {
        --mx: 50%;
        --my: 50%;
        --active: 0;
        position: relative;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        padding: 12px 34px;
        border-radius: 999px;
        font-size: clamp(1.32rem, 2.4vw, 1.95rem);
        font-weight: 900;
        letter-spacing: -.015em;
        color: #f8fafc !important;
        text-shadow: 0 0 14px rgba(125, 211, 252, calc(.25 + var(--active) * .45));
        text-decoration: none;
        overflow: hidden;
        background:
            radial-gradient(120px 64px at var(--mx) var(--my), rgba(56, 189, 248, calc(var(--active) * .34)) 0%, rgba(14, 165, 233, 0) 75%),
            radial-gradient(ellipse 85% 95% at 50% 50%, rgba(15, 36, 72, .88) 0%, rgba(6, 14, 32, .96) 100%);
        border: 1px solid rgba(148, 163, 184, .26);
        box-shadow:
            0 0 calc(8px + var(--active) * 20px) rgba(56, 189, 248, calc(.1 + var(--active) * .52)),
            0 8px 22px rgba(2, 132, 199, calc(.14 + var(--active) * .22)),
            inset 0 0 calc(6px + var(--active) * 14px) rgba(125, 211, 252, calc(.08 + var(--active) * .25));
        transition:
            transform .28s cubic-bezier(.22, 1, .36, 1),
            border-color .25s ease;
        will-change: transform;
    }
    .ice-modal-cta-inline:hover {
        transform: translate3d(0, -1px, 0);
        border-color: rgba(125, 211, 252, .72);
    }
    .ice-modal-cta-inline:active {
        transform: translate3d(0, 0, 0) scale(.985);
    }
    .ice-btn-stars {
        position: absolute;
        inset: 0;
        width: 100%;
        height: 100%;
        pointer-events: none;
        z-index: 0;
    }
    .ice-btn-label {
        position: relative;
        z-index: 1;
        pointer-events: none;
    }

    .ice-modal-desc {
        font-size: clamp(.94rem, 1.2vw, 1.05rem);
        line-height: 1.55;
        color: #1e3a4c;
        margin: 0 auto;
        max-width: 660px;
    }
    .ice-hero-content .ice-modal-desc {
        margin: 0;
        max-width: 500px;
    }

    /* Cảnh 2: Quyền lợi khách hàng to rõ, kéo nhẹ lên trên và 4 mốc lớn dễ đọc */
    .ice-scene[data-scene-panel="1"] {
        justify-content: flex-start;
        padding-top: clamp(14px, 3.2vh, 38px);
        padding-right: clamp(28px, 5.5vw, 92px);
    }
    .ice-scene[data-scene-panel="1"] > :not(.ice-benefits-blueprint) {
        position: relative;
        z-index: 2;
    }
    .ice-scene[data-scene-panel="1"] .ice-benefits-badge {
        padding: 9px 22px;
        font-size: .95rem;
        letter-spacing: .1em;
        box-shadow: 0 6px 18px rgba(3, 105, 161, .14);
        margin-bottom: 10px !important;
    }
    .ice-scene[data-scene-panel="1"] .ice-modal-title {
        font-size: clamp(1.62rem, 2.85vw, 2.48rem);
        max-width: 980px;
        margin-bottom: 18px;
    }
    .ice-cards-grid {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 18px;
        width: 100%;
        max-width: 1160px;
        margin-top: 6px;
    }
    .ice-showcase-card {
        min-height: 215px;
        border-radius: 26px;
        padding: 24px 20px;
        text-align: left;
        background: rgba(255, 255, 255, .9);
        border: 1.5px solid rgba(255, 255, 255, .98);
        box-shadow: 0 14px 32px rgba(14, 116, 144, .12);
        display: flex;
        flex-direction: column;
        justify-content: flex-start;
        transition: transform .3s cubic-bezier(.22, 1, .36, 1), box-shadow .3s ease;
    }
    .ice-showcase-card:hover {
        transform: translateY(-5px);
        box-shadow: 0 20px 38px rgba(14, 116, 144, .18);
    }
    .ice-card-tag {
        display: inline-block;
        align-self: flex-start;
        font-size: .84rem;
        font-weight: 900;
        letter-spacing: .08em;
        text-transform: uppercase;
        padding: 6px 14px;
        border-radius: 999px;
        background: #dbeafe;
        color: #0369a1;
        margin-bottom: 14px;
    }
    .ice-showcase-card h6 {
        font-size: 1.2rem;
        font-weight: 900;
        color: #0f172a;
        margin-bottom: 10px;
        line-height: 1.3;
    }
    .ice-showcase-card p {
        font-size: .98rem;
        font-weight: 500;
        color: #1e293b;
        margin: 0;
        line-height: 1.55;
    }

    /* Cảnh 3: Bảng ĐIỀU KIỆN ÁP DỤNG to rộng, chữ to rõ */
    .ice-scene[data-scene-panel="2"] {
        padding-right: clamp(32px, 5.5vw, 96px);
    }
    .ice-scene[data-scene-panel="2"] > :not(.ice-terms-blueprint) {
        position: relative;
        z-index: 2;
    }
    .ice-scene[data-scene-panel="2"] .ice-modal-badge {
        padding: 8px 20px;
        font-size: .92rem;
        letter-spacing: .1em;
    }
    .ice-scene[data-scene-panel="2"] .ice-modal-title {
        font-size: clamp(1.65rem, 2.9vw, 2.5rem);
        max-width: 1020px;
        margin-bottom: 18px;
    }
    .ice-spotlight-row {
        display: grid;
        grid-template-columns: minmax(0, 1.48fr) minmax(0, .95fr);
        gap: 24px;
        width: 100%;
        max-width: 1180px;
        margin-top: 8px;
        align-items: stretch;
    }
    .ice-checklist-box {
        min-height: 290px;
        border-radius: 28px;
        padding: 30px 32px;
        background: rgba(255, 255, 255, .92);
        border: 1.5px solid rgba(255, 255, 255, .98);
        text-align: left;
        box-shadow: 0 16px 34px rgba(14, 116, 144, .11);
        display: flex;
        align-items: center;
    }
    .ice-checklist-box ul {
        list-style: none;
        padding: 0;
        margin: 0;
        display: grid;
        gap: 16px;
        width: 100%;
    }
    .ice-checklist-box li {
        font-size: clamp(1.06rem, 1.35vw, 1.24rem);
        font-weight: 600;
        color: #0f172a;
        line-height: 1.55;
        padding-bottom: 14px;
        border-bottom: 1px dashed rgba(14, 165, 233, .3);
    }
    .ice-checklist-box li:last-child {
        border-bottom: none;
        padding-bottom: 0;
    }

    .ice-float-card {
        min-height: 290px;
        border-radius: 28px;
        padding: 30px 28px;
        background: linear-gradient(160deg, rgba(255, 255, 255, .96) 0%, rgba(224, 242, 254, .92) 100%);
        border: 1.5px solid rgba(255, 255, 255, .98);
        box-shadow: 0 18px 36px rgba(14, 116, 144, .15);
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        text-align: left;
        transform: translateZ(0);
        will-change: transform;
        animation: iceCardFloat 4.2s ease-in-out infinite;
    }
    @keyframes iceCardFloat {
        0%, 100% { transform: translate3d(0, 0, 0); }
        50% { transform: translate3d(0, -5px, 0); }
    }
    .ice-float-top {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
    }
    .ice-float-badge {
        font-size: .85rem;
        font-weight: 900;
        letter-spacing: .08em;
        text-transform: uppercase;
        padding: 7px 15px;
        border-radius: 999px;
        background: #0e7490;
        color: #ffffff;
    }
    .ice-float-top .text-muted {
        font-size: .96rem !important;
    }
    .ice-float-card .fw-bold.text-dark {
        font-size: clamp(1.24rem, 1.5vw, 1.44rem);
        line-height: 1.35;
    }
    .ice-float-card .text-muted.mt-1 {
        font-size: clamp(1rem, 1.2vw, 1.12rem) !important;
        line-height: 1.5;
    }
    .ice-float-price {
        display: inline-block;
        padding: 9px 18px;
        border-radius: 14px;
        background: #ffffff;
        color: #0f172a;
        font-weight: 900;
        font-size: clamp(1.04rem, 1.25vw, 1.18rem);
        box-shadow: 0 6px 16px rgba(14, 116, 144, .14);
        align-self: flex-start;
        margin-top: 16px;
    }

    /* Thanh chân khung full màn hình */
    .ice-stage-bottom {
        display: flex;
        align-items: center;
        justify-content: flex-end;
        gap: 16px;
        flex-wrap: wrap;
        position: relative;
        z-index: 10;
    }

    .btn-ice-dismiss {
        min-width: 120px;
        padding: 12px 24px;
        font-size: 1rem;
        font-weight: 750;
        border-radius: 16px;
    }

    @media (max-width: 991.98px) {
        .ice-scene-hero-split {
            grid-template-columns: 1fr;
            gap: 12px;
            padding: 4px 12px;
            text-align: center;
        }
        .ice-3d-showcase {
            height: min(50vh, 400px);
            min-height: 260px;
            transform: none;
        }
        .ice-hero-content {
            align-items: center;
            text-align: center;
            padding-left: 0;
        }
        .ice-modal-meta,
        .ice-hero-content .ice-modal-title {
            justify-content: center;
            align-items: center;
        }
        .ice-hero-content .ice-modal-title > span:first-child {
            white-space: normal;
        }
        .ice-hero-content .ice-modal-desc {
            margin: 0 auto;
        }
        .ice-scene[data-scene-panel="1"],
        .ice-scene[data-scene-panel="2"] {
            justify-content: center;
            padding-top: 12px;
            padding-right: 14px;
        }
        .ice-cards-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
        .ice-spotlight-row {
            grid-template-columns: 1fr;
        }
        .ice-scene-tabs {
            display: none;
        }
    }
    @media (max-width: 575.98px) {
        .ice-cards-grid {
            grid-template-columns: 1fr;
        }
        .ice-stage-bottom {
            justify-content: center;
        }
    }

    @media (prefers-reduced-motion: reduce) {
        .perk-return-trigger,
        .perk-return-trigger::after,
        .ice-modal-backdrop,
        .ice-modal-card,
        .ice-modal-card::before,
        .ice-scene,
        .ice-scene .ice-stagger,
        .ice-float-card,
        .ice-modal-close,
        .ice-modal-cta-inline,
        .ice-scene-rail-fill,
        .ice-return-wave,
        .ice-return-wave-pill {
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
                         aria-label="Đổi Trả 7 Ngày đã có ShoeCare"
                     <?php endif; ?>>
                    <?php if ($isReturnPerk): ?>
                        <svg class="perk-return-blueprint" viewBox="0 0 360 140" preserveAspectRatio="none" fill="none" stroke="#0284c7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <line x1="12" y1="18" x2="348" y2="18" stroke-width="1.2" stroke-dasharray="7 4" opacity="0.9"/>
                            <line x1="12" y1="122" x2="348" y2="122" stroke-width="1.2" stroke-dasharray="7 4" opacity="0.9"/>
                            <line x1="28" y1="10" x2="28" y2="130" stroke-width="1.15" stroke-dasharray="6 4" opacity="0.88"/>
                            <line x1="332" y1="10" x2="332" y2="130" stroke-width="1.15" stroke-dasharray="6 4" opacity="0.88"/>
                            <line x1="90" y1="10" x2="90" y2="130" stroke-width="0.95" stroke-dasharray="4 4" opacity="0.72"/>
                            <line x1="270" y1="10" x2="270" y2="130" stroke-width="0.95" stroke-dasharray="4 4" opacity="0.72"/>
                            <path d="M16 98 C14 66, 19 34, 28 18 C31 13, 37 16, 36 23 C31 46, 31 74, 39 92 C45 101, 60 103, 74 105 L21 105 C16 105, 16 101, 16 98 Z" stroke-width="1.5" opacity="0.95"/>
                            <path d="M22 99 L72 101" stroke-width="1.05" opacity="0.88"/>
                            <path d="M286 36 L344 36 L344 102 L286 102 Z" stroke-width="1.3" stroke-dasharray="5 3" opacity="0.9"/>
                            <line x1="286" y1="69" x2="344" y2="69" stroke-width="1.1" stroke-dasharray="6 3" opacity="0.85"/>
                            <line x1="315" y1="36" x2="315" y2="102" stroke-width="1.1" stroke-dasharray="6 3" opacity="0.85"/>
                            <path d="M76 127 L284 127 M76 122 L76 132 M180 123 L180 131 M284 122 L284 132" stroke-width="1.25" opacity="0.95"/>
                        </svg>
                        <span class="perk-return-hitbox" data-open-return-7days="1" aria-hidden="true"></span>
                        <div class="perk-return-main">Đổi Trả <span class="perk-return-seven">7</span> Ngày</div>
                        <div class="perk-return-sub">đã có Shoe<span class="perk-return-care">Care</span></div>
                    <?php else: ?>
                        <div class="ic"><?= $perk[0] ?></div>
                        <b><?= $perk[1] ?></b>
                        <div class="small text-muted"><?= $perk[2] ?></div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <!-- Khung kính mờ xanh băng thanh full màn hình đổi trả 7 ngày -->
    <div id="return7DaysModal" class="ice-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="return7DaysTitle" aria-hidden="true">
        <div class="ice-modal-card">
            <div class="ice-stage-top">
                <span class="ice-stage-brand">SHOE SHOP · 07 DAYS CARE</span>
                <div class="ice-stage-controls">
                    <div class="ice-scene-tabs" role="tablist" aria-label="Chuyển cảnh đổi trả 7 ngày">
                        <span class="ice-scene-rail-top" aria-hidden="true"></span>
                        <span class="ice-scene-rail-track" aria-hidden="true"><span class="ice-scene-rail-fill"></span></span>
                        <button type="button" class="ice-scene-btn is-active" data-scene="0">
                            <span class="ice-scene-btn-label">01 • Tổng quan</span>
                            <span class="ice-scene-btn-node" aria-hidden="true">
                                <svg viewBox="0 0 24 24"><path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V21h14V9.5"/><path d="M9.5 21v-6h5v6"/></svg>
                            </span>
                        </button>
                        <button type="button" class="ice-scene-btn" data-scene="1">
                            <span class="ice-scene-btn-label">02 • Quyền lợi</span>
                            <span class="ice-scene-btn-node" aria-hidden="true">
                                <svg viewBox="0 0 24 24"><rect x="3" y="8" width="18" height="4" rx="1"/><path d="M12 8v13"/><path d="M19 12v7a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2v-7"/><path d="M7.5 8a2.5 2.5 0 0 1 0-5C11 3 12 8 12 8s1-5 4.5-5a2.5 2.5 0 0 1 0 5"/></svg>
                            </span>
                        </button>
                        <button type="button" class="ice-scene-btn" data-scene="2">
                            <span class="ice-scene-btn-label">03 • Điều kiện</span>
                            <span class="ice-scene-btn-node" aria-hidden="true">
                                <svg viewBox="0 0 24 24"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/></svg>
                            </span>
                        </button>
                        <span class="ice-scene-rail-bottom" aria-hidden="true"></span>
                    </div>
                    <button type="button" id="return7DaysClose" class="ice-modal-close" aria-label="Đóng thông báo">
                        <svg viewBox="0 0 14 14" aria-hidden="true"><line x1="2.5" y1="2.5" x2="11.5" y2="11.5"/><line x1="11.5" y1="2.5" x2="2.5" y2="11.5"/></svg>
                    </button>
                </div>
            </div>

            <div class="ice-stage-viewport">
                <!-- Cảnh 0: Trái là giày 3D tương tác xoay 360°, Phải là nội dung chữ dịch sang phải -->
                <div class="ice-scene is-active" data-scene-panel="0">
                    <!-- Họa tiết bản vẽ kỹ thuật đế giày phủ trong khung 01 Tổng quan và chìm dưới đôi giày 3D -->
                    <div class="ice-blueprint-layer" aria-hidden="true">
                        <svg class="ice-blueprint-svg" viewBox="0 0 1920 1080" preserveAspectRatio="xMidYMid slice" fill="none" stroke="#0369a1" stroke-linecap="round" stroke-linejoin="round">
                            <line x1="60" y1="210" x2="1860" y2="210" stroke-width="1" stroke-dasharray="14 8 3 8" opacity="0.55"/>
                            <line x1="60" y1="840" x2="1860" y2="840" stroke-width="1" stroke-dasharray="14 8 3 8" opacity="0.55"/>
                            <line x1="360" y1="50" x2="360" y2="1030" stroke-width="0.9" stroke-dasharray="12 8 3 8" opacity="0.48"/>
                            <line x1="1480" y1="50" x2="1480" y2="1030" stroke-width="0.9" stroke-dasharray="12 8 3 8" opacity="0.48"/>

                            <g transform="translate(80, 95) scale(1.35)" opacity="0.95">
                                <path d="M22 145 C18 92, 24 38, 36 16 C40 9, 48 12, 46 22 C39 58, 39 102, 52 132 C60 146, 86 150, 108 153 C114 154, 114 164, 106 165 L28 165 C22 165, 22 154, 22 145 Z" stroke-width="1.6"/>
                                <path d="M26 156 L108 158" stroke-width="1.1"/>
                                <path d="M44 42 L62 42 M42 84 L58 84 M48 122 L68 122" stroke-width="0.95"/>
                                <line x1="12" y1="16" x2="12" y2="164" stroke-width="0.9"/>
                                <line x1="8" y1="16" x2="16" y2="16" stroke-width="0.9"/>
                                <line x1="8" y1="164" x2="16" y2="164" stroke-width="0.9"/>
                            </g>

                            <g transform="translate(260, 75) scale(1.38)" opacity="0.92">
                                <path d="M68 18 C92 18, 106 46, 102 88 C98 134, 108 186, 98 228 C92 250, 74 256, 56 250 C38 244, 34 214, 40 176 C45 142, 34 102, 38 64 C41 34, 50 18, 68 18 Z" stroke-width="1.7"/>
                                <line x1="68" y1="6" x2="68" y2="266" stroke-width="0.9" stroke-dasharray="8 5"/>
                                <path d="M52 46 L86 42 L84 54 L50 58 Z" stroke-width="1.15"/>
                                <path d="M48 68 L88 64 L86 76 L46 80 Z" stroke-width="1.15"/>
                                <path d="M46 90 L86 88 L85 100 L45 102 Z" stroke-width="1.15"/>
                                <path d="M48 114 L82 114 L81 126 L47 126 Z" stroke-width="1.15"/>
                                <path d="M50 140 L84 142 L82 156 L48 154 Z" stroke-width="1.15"/>
                                <ellipse cx="76" cy="212" rx="12" ry="20" stroke-width="1.2"/>
                            </g>

                            <g transform="translate(105, 710) scale(1.4)" opacity="0.9">
                                <path d="M18 66 L18 28 C28 18, 48 18, 62 32 C76 18, 96 18, 106 28 L106 66 Z" stroke-width="1.55"/>
                                <path d="M24 34 C34 26, 48 26, 58 38" stroke-width="1.1"/>
                                <path d="M66 38 C76 26, 90 26, 100 34" stroke-width="1.1"/>
                                <line x1="18" y1="78" x2="106" y2="78" stroke-width="0.9"/>
                                <line x1="18" y1="74" x2="18" y2="82" stroke-width="0.9"/>
                                <line x1="106" y1="74" x2="106" y2="82" stroke-width="0.9"/>
                            </g>

                            <g transform="translate(365, 715) scale(1.4)" opacity="0.88">
                                <path d="M16 62 L16 24 C32 14, 52 16, 62 30 C72 16, 92 14, 108 24 L108 62 Z" stroke-width="1.55"/>
                                <line x1="62" y1="8" x2="62" y2="76" stroke-width="0.9" stroke-dasharray="6 4"/>
                                <line x1="28" y1="36" x2="96" y2="36" stroke-width="1"/>
                            </g>

                            <g transform="translate(1080, 120) scale(1.3)" opacity="0.86">
                                <path d="M56 14 C78 14, 92 42, 88 82 C84 126, 94 176, 84 216 C78 236, 60 242, 44 236 C28 230, 24 202, 30 166 C35 134, 24 96, 28 60 C31 32, 40 14, 56 14 Z" stroke-width="1.55"/>
                                <line x1="56" y1="2" x2="56" y2="254" stroke-width="0.9" stroke-dasharray="8 5"/>
                                <rect x="38" y="42" width="36" height="10" rx="2" stroke-width="1.05"/>
                                <rect x="36" y="64" width="40" height="10" rx="2" stroke-width="1.05"/>
                                <rect x="36" y="86" width="40" height="10" rx="2" stroke-width="1.05"/>
                                <circle cx="48" cy="186" r="6" stroke-width="1.05"/>
                                <circle cx="68" cy="186" r="6" stroke-width="1.05"/>
                            </g>

                            <g transform="translate(1520, 115) scale(1.35)" opacity="0.92">
                                <path d="M22 145 C18 92, 24 38, 36 16 C40 9, 48 12, 46 22 C39 58, 39 102, 52 132 C60 146, 86 150, 108 153 C114 154, 114 164, 106 165 L28 165 C22 165, 22 154, 22 145 Z" stroke-width="1.6"/>
                                <path d="M26 156 L108 158" stroke-width="1.1"/>
                                <line x1="12" y1="16" x2="12" y2="164" stroke-width="0.9"/>
                            </g>

                            <g transform="translate(1510, 665) scale(1.45)" opacity="0.9">
                                <path d="M16 68 L22 22 C44 12, 76 12, 98 22 L104 68 Z" stroke-width="1.55"/>
                                <ellipse cx="60" cy="44" rx="22" ry="12" stroke-width="1.15"/>
                                <line x1="60" y1="8" x2="60" y2="78" stroke-width="0.9" stroke-dasharray="6 4"/>
                            </g>

                            <g transform="translate(720, 845) scale(1.3)" opacity="0.88" font-family="monospace" font-size="10" fill="#0369a1" stroke="none">
                                <rect x="0" y="0" width="260" height="52" rx="5" fill="none" stroke="#0369a1" stroke-width="1.1"/>
                                <line x1="0" y1="17" x2="260" y2="17" stroke="#0369a1" stroke-width="0.9"/>
                                <line x1="0" y1="34" x2="260" y2="34" stroke="#0369a1" stroke-width="0.9"/>
                                <line x1="86" y1="0" x2="86" y2="52" stroke="#0369a1" stroke-width="0.9"/>
                                <line x1="174" y1="0" x2="174" y2="52" stroke="#0369a1" stroke-width="0.9"/>
                                <text x="10" y="13">CARE : 07 DAYS</text>
                                <text x="96" y="13">CHECK : VERIFIED</text>
                                <text x="184" y="13">SIZE : 35-46</text>
                                <text x="10" y="30">SOLE : EVA + RB</text>
                                <text x="96" y="30">SCALE : 1:1</text>
                                <text x="184" y="30">UNIT : MM</text>
                                <text x="10" y="47">SPEC : OFFICIAL</text>
                                <text x="96" y="47">RETURN : 7D</text>
                                <text x="184" y="47">STATUS : READY</text>
                            </g>
                        </svg>
                    </div>

                    <div class="ice-scene-hero-split">
                        <div class="ice-3d-showcase ice-stagger">
                            <model-viewer
                                id="shoeReturnModel3D"
                                class="ice-shoe-viewer"
                                src="assets/nike_air_mag/nike_air_mag.glb"
                                alt="Mô hình giày Nike Air Mag 3D tương tác"
                                camera-controls
                                disable-zoom
                                auto-rotate
                                rotation-per-second="24deg"
                                camera-orbit="0deg 78deg 108%"
                                field-of-view="38deg"
                                shadow-intensity="0"
                                exposure="1.05"
                                interaction-prompt="none">
                            </model-viewer>
                        </div>

                        <div class="ice-hero-content">
                            <div class="ice-hero-word ice-stagger"><span class="ice-hero-seven">7</span> DAYS <span class="ice-hero-care">CARE</span></div>
                            <div class="ice-modal-meta ice-stagger">
                                <div id="return7DaysBadge" class="ice-modal-badge"></div>
                                <span id="return7DaysPill" class="ice-days-pill d-none"></span>
                            </div>
                            <h5 id="return7DaysTitle" class="ice-modal-title ice-stagger"></h5>
                            <p id="return7DaysDesc" class="ice-modal-desc ice-stagger"></p>
                        </div>
                    </div>
                </div>

                <!-- Cảnh 1: Lưới 4 thẻ quyền lợi đổi trả + Bản vẽ lưới thước đo form giày dày và sắc nét -->
                <div class="ice-scene" data-scene-panel="1">
                    <div class="ice-benefits-blueprint" aria-hidden="true">
                        <svg class="ice-blueprint-svg" viewBox="0 0 1920 1080" preserveAspectRatio="xMidYMid slice" fill="none" stroke="#0284c7" stroke-linecap="round" stroke-linejoin="round">
                            <!-- Lưới tọa độ lớn toàn khung -->
                            <g stroke-width="0.9" stroke-dasharray="10 8" opacity="0.65">
                                <line x1="220" y1="110" x2="1700" y2="110"/>
                                <line x1="220" y1="315" x2="1700" y2="315"/>
                                <line x1="220" y1="535" x2="1700" y2="535"/>
                                <line x1="220" y1="755" x2="1700" y2="755"/>
                                <line x1="220" y1="955" x2="1700" y2="955"/>

                                <line x1="350" y1="70" x2="350" y2="990"/>
                                <line x1="655" y1="70" x2="655" y2="990"/>
                                <line x1="960" y1="70" x2="960" y2="990"/>
                                <line x1="1265" y1="70" x2="1265" y2="990"/>
                                <line x1="1570" y1="70" x2="1570" y2="990"/>
                            </g>

                            <!-- Thanh thước đo chia vạch chi tiết phía trên & phía dưới -->
                            <line x1="240" y1="145" x2="1640" y2="145" stroke-width="1.6" opacity="0.92"/>
                            <path d="M240 133 L240 157 M380 138 L380 152 M520 135 L520 155 M660 138 L660 152 M800 135 L800 155 M940 138 L940 152 M1080 135 L1080 155 M1220 138 L1220 152 M1360 135 L1360 155 M1500 138 L1500 152 M1640 133 L1640 157" stroke-width="1.4" opacity="0.95"/>

                            <line x1="240" y1="915" x2="1640" y2="915" stroke-width="1.6" opacity="0.92"/>
                            <path d="M240 903 L240 927 M380 908 L380 922 M520 905 L520 925 M660 908 L660 922 M800 905 L800 925 M940 908 L940 922 M1080 905 L1080 925 M1220 908 L1220 922 M1360 905 L1360 925 M1500 908 L1500 922 M1640 903 L1640 927" stroke-width="1.4" opacity="0.95"/>

                            <!-- Khung bao đường tâm đo size giày -->
                            <rect x="240" y="295" width="1400" height="475" rx="30" stroke-width="1.4" stroke-dasharray="18 8 3 8" opacity="0.72"/>
                            <line x1="180" y1="535" x2="1700" y2="535" stroke-width="1.2" stroke-dasharray="14 7 2 7" opacity="0.78"/>

                            <!-- Thước đo góc & cung tọa độ bên trái -->
                            <g transform="translate(85, 365)" opacity="0.95">
                                <path d="M0 320 A160 160 0 0 1 0 0" stroke-width="1.65"/>
                                <path d="M0 272 A112 112 0 0 1 0 48" stroke-width="1.2" stroke-dasharray="8 6"/>
                                <line x1="0" y1="160" x2="128" y2="32" stroke-width="1.2" stroke-dasharray="7 5"/>
                                <line x1="0" y1="160" x2="145" y2="160" stroke-width="1.25" stroke-dasharray="7 5"/>
                                <line x1="0" y1="160" x2="128" y2="288" stroke-width="1.2" stroke-dasharray="7 5"/>
                                <circle cx="0" cy="160" r="6" stroke-width="1.4"/>
                            </g>

                            <!-- Thước đo góc & cung tọa độ bên phải -->
                            <g transform="translate(1735, 365)" opacity="0.95">
                                <path d="M95 0 A160 160 0 0 1 95 320" stroke-width="1.65"/>
                                <path d="M95 48 A112 112 0 0 1 95 272" stroke-width="1.2" stroke-dasharray="8 6"/>
                                <line x1="95" y1="160" x2="-33" y2="32" stroke-width="1.2" stroke-dasharray="7 5"/>
                                <line x1="95" y1="160" x2="-50" y2="160" stroke-width="1.25" stroke-dasharray="7 5"/>
                                <line x1="95" y1="160" x2="-33" y2="288" stroke-width="1.2" stroke-dasharray="7 5"/>
                                <circle cx="95" cy="160" r="6" stroke-width="1.4"/>
                            </g>

                            <!-- Bảng thông số đo kích thước nhỏ góc trên trái & góc dưới phải -->
                            <g transform="translate(95, 175)" opacity="0.92" font-family="monospace" font-size="11" fill="#0284c7" stroke="none">
                                <rect x="0" y="0" width="132" height="64" rx="6" fill="none" stroke="#0284c7" stroke-width="1.25"/>
                                <line x1="0" y1="21" x2="132" y2="21" stroke="#0284c7" stroke-width="1"/>
                                <line x1="0" y1="42" x2="132" y2="42" stroke="#0284c7" stroke-width="1"/>
                                <text x="9" y="15">GRID : SIZE-MAP</text>
                                <text x="9" y="36">STEP : 01 -> 04</text>
                                <text x="9" y="57">AXIS : X / Y 1:1</text>
                            </g>

                            <g transform="translate(1645, 810)" opacity="0.92" font-family="monospace" font-size="11" fill="#0284c7" stroke="none">
                                <rect x="0" y="0" width="138" height="64" rx="6" fill="none" stroke="#0284c7" stroke-width="1.25"/>
                                <line x1="0" y1="21" x2="138" y2="21" stroke="#0284c7" stroke-width="1"/>
                                <line x1="0" y1="42" x2="138" y2="42" stroke="#0284c7" stroke-width="1"/>
                                <text x="9" y="15">CARE : BENEFIT</text>
                                <text x="9" y="36">TERM : 07 DAYS</text>
                                <text x="9" y="57">FIT  : EXCHANGE</text>
                            </g>
                        </svg>
                    </div>

                    <div class="ice-modal-badge is-ok ice-benefits-badge ice-stagger">QUYỀN LỢI KHÁCH HÀNG</div>
                    <h5 class="ice-modal-title ice-stagger">Đổi size hoặc hoàn trả linh hoạt sau khi nhận giày</h5>
                    <div class="ice-cards-grid ice-stagger">
                        <div class="ice-showcase-card">
                            <span class="ice-card-tag">Mốc 01</span>
                            <h6>Trong 7 ngày</h6>
                            <p>Tính từ thời điểm đơn hàng được xác nhận Đã giao.</p>
                        </div>
                        <div class="ice-showcase-card">
                            <span class="ice-card-tag">Mốc 02</span>
                            <h6>Đổi size vừa chân</h6>
                            <p>Hỗ trợ đổi size khi đi chật hoặc rộng theo chính sách shop.</p>
                        </div>
                        <div class="ice-showcase-card">
                            <span class="ice-card-tag">Mốc 03</span>
                            <h6>Hoàn trả minh bạch</h6>
                            <p>Gửi yêu cầu trực tiếp trên đơn hàng và theo dõi duyệt rõ ràng.</p>
                        </div>
                        <div class="ice-showcase-card">
                            <span class="ice-card-tag">Mốc 04</span>
                            <h6>Giữ nguyên vẹn</h6>
                            <p>Sản phẩm còn hộp, tem mác và chưa qua sử dụng ngoài trời.</p>
                        </div>
                    </div>
                </div>

                <!-- Cảnh 2: Bảng ĐIỀU KIỆN ÁP DỤNG to rộng, chữ to rõ + Bản vẽ vòng cung tâm kiểm tra & mặt cắt đệm -->
                <div class="ice-scene" data-scene-panel="2">
                    <div class="ice-terms-blueprint" aria-hidden="true">
                        <svg class="ice-blueprint-svg" viewBox="0 0 1920 1080" preserveAspectRatio="xMidYMid slice" fill="none" stroke="#0369a1" stroke-linecap="round" stroke-linejoin="round">
                            <!-- Hệ vòng tròn & đường tâm kiểm tra kỹ thuật lớn ở nền -->
                            <circle cx="960" cy="540" r="390" stroke-width="1" stroke-dasharray="14 9" opacity="0.45"/>
                            <circle cx="960" cy="540" r="275" stroke-width="1.1" opacity="0.52"/>
                            <circle cx="960" cy="540" r="155" stroke-width="0.95" stroke-dasharray="7 6" opacity="0.48"/>
                            <line x1="480" y1="540" x2="1440" y2="540" stroke-width="1" stroke-dasharray="16 8 3 8" opacity="0.55"/>
                            <line x1="960" y1="110" x2="960" y2="970" stroke-width="1" stroke-dasharray="16 8 3 8" opacity="0.55"/>

                            <!-- Đường chéo gióng góc kiểm tra -->
                            <line x1="650" y1="230" x2="1270" y2="850" stroke-width="0.85" stroke-dasharray="8 8" opacity="0.42"/>
                            <line x1="1270" y1="230" x2="650" y2="850" stroke-width="0.85" stroke-dasharray="8 8" opacity="0.42"/>

                            <!-- Sơ đồ biên dạng mặt cắt đệm & gót kiểm tra ở 4 góc -->
                            <g transform="translate(115, 145)" opacity="0.85">
                                <path d="M10 130 L10 55 C25 20, 75 12, 125 32 L165 65 L165 130 Z" stroke-width="1.45"/>
                                <path d="M10 102 Q88 86 165 104" stroke-width="1.05" stroke-dasharray="6 4"/>
                                <line x1="10" y1="145" x2="165" y2="145" stroke-width="0.9"/>
                            </g>

                            <g transform="translate(1590, 145)" opacity="0.85">
                                <path d="M15 130 L15 65 L55 32 C105 12, 155 20, 170 55 L170 130 Z" stroke-width="1.45"/>
                                <path d="M15 104 Q92 86 170 102" stroke-width="1.05" stroke-dasharray="6 4"/>
                                <line x1="15" y1="145" x2="170" y2="145" stroke-width="0.9"/>
                            </g>

                            <g transform="translate(120, 775)" opacity="0.85">
                                <circle cx="80" cy="70" r="64" stroke-width="1.25" stroke-dasharray="9 6"/>
                                <path d="M26 70 A54 54 0 0 1 134 70" stroke-width="1.4"/>
                                <line x1="12" y1="70" x2="148" y2="70" stroke-width="0.95"/>
                            </g>

                            <g transform="translate(1595, 775)" opacity="0.85">
                                <circle cx="80" cy="70" r="64" stroke-width="1.25" stroke-dasharray="9 6"/>
                                <path d="M26 70 A54 54 0 0 0 134 70" stroke-width="1.4"/>
                                <line x1="80" y1="6" x2="80" y2="134" stroke-width="0.95"/>
                            </g>
                        </svg>
                    </div>

                    <div class="ice-modal-badge is-ok mb-2 ice-stagger">ĐIỀU KIỆN ÁP DỤNG</div>
                    <h5 class="ice-modal-title ice-stagger">Kiểm tra nhanh trước khi gửi yêu cầu</h5>
                    <div class="ice-spotlight-row ice-stagger">
                        <div class="ice-checklist-box">
                            <ul>
                                <li>• Chỉ áp dụng cho đơn hàng có trạng thái <strong>Đã giao</strong> trong vòng <strong>7 ngày</strong>.</li>
                                <li>• Đơn đang chờ xác nhận, đã xác nhận, đang giao hoặc đã quá 7 ngày chưa áp dụng đổi trả 7 ngày.</li>
                                <li>• Khi đơn đủ điều kiện, bấm <strong>Đổi trả ngay</strong> để chuyển tới mục hoàn trả/đổi hàng của đơn đó.</li>
                            </ul>
                        </div>
                        <div class="ice-float-card">
                            <div class="ice-float-top">
                                <span class="ice-float-badge">07 DAYS CARE</span>
                                <span class="small fw-bold text-muted">SHOE SHOP</span>
                            </div>
                            <div class="mt-3">
                                <div class="fw-bold text-dark">Hỗ trợ đổi size &amp; hoàn trả</div>
                                <div class="small text-muted mt-1">Áp dụng đơn Đã giao trong 7 ngày</div>
                            </div>
                            <span id="return7DaysCardTag" class="ice-float-price">7 NGÀY</span>
                        </div>
                    </div>
                </div>
            </div>

            <div id="return7DaysWave" class="ice-return-wave" aria-hidden="true">
                <span class="ice-return-wave-pill">Đang mở mục đổi trả...</span>
            </div>

            <div class="ice-stage-bottom">
                <div class="d-flex align-items-center justify-content-end flex-wrap gap-2">
                    <button type="button" id="return7DaysOkBtn" class="btn btn-dark btn-ice-dismiss">Đóng</button>
                </div>
            </div>
        </div>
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

<script>
    (function () {
        const modal = document.getElementById('return7DaysModal');
        if (!modal) return;

        const card      = modal.querySelector('.ice-modal-card');
        const waveEl    = document.getElementById('return7DaysWave');
        const trigger   = document.getElementById('perkReturn7Days');
        const hitbox    = trigger ? trigger.querySelector('.perk-return-hitbox') : null;
        const closeBtn  = document.getElementById('return7DaysClose');
        const okBtn     = document.getElementById('return7DaysOkBtn');
        const badgeEl   = document.getElementById('return7DaysBadge');
        const pillEl    = document.getElementById('return7DaysPill');
        const titleEl   = document.getElementById('return7DaysTitle');
        const descEl    = document.getElementById('return7DaysDesc');
        const cardTagEl = document.getElementById('return7DaysCardTag');
        const model3D   = document.getElementById('shoeReturnModel3D');
        const panels    = Array.from(modal.querySelectorAll('[data-scene-panel]'));
        const sceneTabs = modal.querySelector('.ice-scene-tabs');
        const sceneBtns = Array.from(modal.querySelectorAll('.ice-scene-btn'));

        const info = <?= json_encode($returnCheck, JSON_UNESCAPED_UNICODE) ?>;
        let activeScene = 0;
        let wheelLock   = false;
        let populated   = false;
        let navigating  = false;

        function sync3DRotation(isOpenAndHero) {
            if (!model3D) return;
            model3D.autoRotate = Boolean(isOpenAndHero);
        }

        function resetTransitionState() {
            navigating = false;
            if (card) card.classList.remove('is-returning');
            if (waveEl) waveEl.classList.remove('is-active');
        }

        function attachPointerUniverse(ctaBtn) {
            if (!ctaBtn || ctaBtn.dataset.universeBound === '1') return;
            ctaBtn.dataset.universeBound = '1';

            const canvas = document.createElement('canvas');
            canvas.className = 'ice-btn-stars';
            ctaBtn.insertBefore(canvas, ctaBtn.firstChild);

            const ctx = canvas.getContext('2d');
            if (!ctx) return;

            let pointer = { x: 0, y: 0, active: false, smoothX: 0, smoothY: 0, glow: 0 };
            let rafId = null;
            const particles = Array.from({ length: 28 }, (_, i) => ({
                nx: ((i * 37) % 100) / 100,
                ny: ((i * 61 + 19) % 100) / 100,
                r: 0.55 + ((i * 13) % 7) * 0.14,
                phase: i * 0.7,
                speed: 0.4 + ((i * 11) % 6) * 0.12
            }));

            function resizeCanvas() {
                const rect = ctaBtn.getBoundingClientRect();
                const dpr = Math.min(window.devicePixelRatio || 1, 2);
                const w = Math.max(1, Math.round(rect.width));
                const h = Math.max(1, Math.round(rect.height));
                if (canvas.width !== w * dpr || canvas.height !== h * dpr) {
                    canvas.width = w * dpr;
                    canvas.height = h * dpr;
                    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
                }
                return { w, h };
            }

            function draw(now) {
                const { w, h } = resizeCanvas();
                pointer.glow += ((pointer.active ? 1 : 0) - pointer.glow) * 0.16;
                pointer.smoothX += (pointer.x - pointer.smoothX) * 0.2;
                pointer.smoothY += (pointer.y - pointer.smoothY) * 0.2;

                ctaBtn.style.setProperty('--mx', (pointer.smoothX / Math.max(1, w) * 100).toFixed(1) + '%');
                ctaBtn.style.setProperty('--my', (pointer.smoothY / Math.max(1, h) * 100).toFixed(1) + '%');
                ctaBtn.style.setProperty('--active', pointer.glow.toFixed(3));

                ctx.clearRect(0, 0, w, h);

                if (pointer.glow > 0.01) {
                    const grad = ctx.createRadialGradient(
                        pointer.smoothX, pointer.smoothY, 2,
                        pointer.smoothX, pointer.smoothY, Math.max(46, w * 0.34)
                    );
                    grad.addColorStop(0, `rgba(186, 230, 253, ${(0.28 * pointer.glow).toFixed(3)})`);
                    grad.addColorStop(0.55, `rgba(56, 189, 248, ${(0.12 * pointer.glow).toFixed(3)})`);
                    grad.addColorStop(1, 'rgba(56, 189, 248, 0)');
                    ctx.fillStyle = grad;
                    ctx.fillRect(0, 0, w, h);

                    const t = now * 0.001;
                    for (let i = 0; i < particles.length; i++) {
                        const p = particles[i];
                        const baseX = p.nx * w + Math.sin(t * p.speed + p.phase) * 4;
                        const baseY = p.ny * h + Math.cos(t * p.speed + p.phase) * 2.5;
                        const dx = pointer.smoothX - baseX;
                        const dy = pointer.smoothY - baseY;
                        const dist = Math.hypot(dx, dy);
                        const pull = Math.max(0, 1 - dist / 95);

                        const px = baseX + dx * pull * 0.24;
                        const py = baseY + dy * pull * 0.24;
                        const twinkle = 0.45 + 0.55 * Math.sin(t * 2.4 + p.phase);
                        const alpha = Math.min(1, (0.22 + pull * 0.78) * twinkle * pointer.glow);

                        ctx.beginPath();
                        ctx.arc(px, py, p.r + pull * 0.7, 0, Math.PI * 2);
                        ctx.fillStyle = i % 3 === 0
                            ? `rgba(224, 242, 254, ${alpha.toFixed(3)})`
                            : `rgba(255, 255, 255, ${alpha.toFixed(3)})`;
                        ctx.fill();
                    }
                }

                if (pointer.active || pointer.glow > 0.015) {
                    rafId = requestAnimationFrame(draw);
                } else {
                    ctx.clearRect(0, 0, w, h);
                    ctaBtn.style.setProperty('--active', '0');
                    rafId = null;
                }
            }

            function ensureLoop() {
                if (!rafId) {
                    rafId = requestAnimationFrame(draw);
                }
            }

            ctaBtn.addEventListener('pointerenter', function (e) {
                const rect = ctaBtn.getBoundingClientRect();
                pointer.x = e.clientX - rect.left;
                pointer.y = e.clientY - rect.top;
                pointer.smoothX = pointer.x;
                pointer.smoothY = pointer.y;
                pointer.active = true;
                ensureLoop();
            });

            ctaBtn.addEventListener('pointermove', function (e) {
                const rect = ctaBtn.getBoundingClientRect();
                pointer.x = e.clientX - rect.left;
                pointer.y = e.clientY - rect.top;
                pointer.active = true;
                ensureLoop();
            });

            ctaBtn.addEventListener('pointerleave', function () {
                pointer.active = false;
                ensureLoop();
            });

            ctaBtn.addEventListener('click', function (e) {
                if (navigating || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
                const targetHref = ctaBtn.getAttribute('href');
                if (!targetHref) return;
                e.preventDefault();
                navigating = true;

                if (card) card.classList.add('is-returning');
                if (waveEl) {
                    waveEl.classList.remove('is-active');
                    void waveEl.offsetWidth;
                    waveEl.classList.add('is-active');
                }

                setTimeout(function () {
                    window.location.href = targetHref;
                }, 580);
            });
        }

        function renderReturnInfo() {
            if (populated || !badgeEl || !titleEl || !descEl) return;
            badgeEl.classList.remove('is-ok', 'is-exp');
            titleEl.innerHTML = '';

            if (info && info.eligible) {
                badgeEl.classList.add('is-ok');
                badgeEl.textContent = 'ĐỦ ĐIỀU KIỆN ĐỔI TRẢ 7 NGÀY';

                if (pillEl && info.days_left_txt) {
                    pillEl.textContent = info.days_left_txt;
                    pillEl.classList.remove('d-none');
                }
                if (cardTagEl && info.days_left_txt) {
                    cardTagEl.textContent = info.days_left_txt;
                }

                const leadSpan = document.createElement('span');
                leadSpan.textContent = info.lead_ok || 'Đơn hàng của bạn có vấn đề gì sao?';

                const ctaBtn = document.createElement('a');
                ctaBtn.className = 'ice-modal-cta-inline';
                ctaBtn.href = Number(info.order_id) > 0
                    ? ('orders.php?id=' + Number(info.order_id) + '#returnBox')
                    : 'orders.php';

                const labelSpan = document.createElement('span');
                labelSpan.className = 'ice-btn-label';
                labelSpan.textContent = info.cta_ok || 'Đổi trả ngay.';
                ctaBtn.appendChild(labelSpan);

                attachPointerUniverse(ctaBtn);

                titleEl.appendChild(leadSpan);
                titleEl.appendChild(ctaBtn);

                descEl.textContent = info.sub_ok || '';
                if (okBtn) okBtn.classList.add('d-none');
            } else {
                badgeEl.classList.add('is-exp');
                badgeEl.textContent = 'CHƯA ÁP DỤNG / QUÁ HẠN ĐỔI TRẢ';
                if (pillEl) {
                    pillEl.textContent = '';
                    pillEl.classList.add('d-none');
                }
                if (cardTagEl) {
                    cardTagEl.textContent = '7 NGÀY';
                }
                titleEl.textContent = (info && info.msg_exp) ? info.msg_exp : 'Thời gian đổi trả đã quá hạn';
                descEl.textContent  = (info && info.sub_exp) ? info.sub_exp : '';
                if (okBtn) okBtn.classList.remove('d-none');
            }
            populated = true;
        }

        function setScene(index) {
            const total = panels.length || 3;
            const next = Math.max(0, Math.min(total - 1, Number(index) || 0));
            activeScene = next;

            requestAnimationFrame(function () {
                panels.forEach(function (panel, idx) {
                    panel.classList.remove('is-active', 'is-above');
                    if (idx === next) {
                        panel.classList.add('is-active');
                    } else if (idx < next) {
                        panel.classList.add('is-above');
                    }
                });

                sceneBtns.forEach(function (b, i) {
                    b.classList.toggle('is-active', i === next);
                    b.classList.toggle('is-passed', i <= next);
                });

                if (sceneTabs) {
                    const pct = total > 1 ? ((next / (total - 1)) * 100) : 0;
                    sceneTabs.style.setProperty('--scroll-progress', pct + '%');
                    sceneTabs.classList.toggle('is-end', next === total - 1);
                }

                sync3DRotation(modal.classList.contains('is-open') && next === 0);
            });
        }

        function openIceModal() {
            resetTransitionState();
            renderReturnInfo();
            setScene(0);
            document.body.style.overflow = 'hidden';
            requestAnimationFrame(function () {
                modal.classList.add('is-open');
                modal.setAttribute('aria-hidden', 'false');
                sync3DRotation(activeScene === 0);
            });
        }

        function closeIceModal() {
            resetTransitionState();
            sync3DRotation(false);
            modal.classList.remove('is-open');
            modal.setAttribute('aria-hidden', 'true');
            document.body.style.overflow = '';
        }

        sync3DRotation(false);

        window.addEventListener('pageshow', function () {
            resetTransitionState();
            if (modal.classList.contains('is-open')) {
                document.body.style.overflow = 'hidden';
                sync3DRotation(activeScene === 0);
            }
        });

        document.addEventListener('visibilitychange', function () {
            if (!document.hidden && navigating) {
                resetTransitionState();
            }
        });

        if (trigger) {
            trigger.addEventListener('click', function (e) {
                e.preventDefault();
                openIceModal();
            });
            trigger.addEventListener('keydown', function (e) {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    openIceModal();
                }
            });
        }
        if (hitbox) {
            hitbox.addEventListener('click', function (e) {
                e.preventDefault();
                openIceModal();
            });
        }

        if (closeBtn) {
            closeBtn.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                closeIceModal();
            });
        }
        if (okBtn) {
            okBtn.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                closeIceModal();
            });
        }

        sceneBtns.forEach(function (btn) {
            btn.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                setScene(btn.dataset.scene);
            });
        });

        modal.addEventListener('click', function (e) {
            if (e.target === modal) {
                closeIceModal();
            }
        });

        document.addEventListener('keydown', function (e) {
            if (!modal.classList.contains('is-open')) return;
            if (e.key === 'Escape') {
                closeIceModal();
            } else if (e.key === 'ArrowDown' || e.key === 'ArrowRight') {
                e.preventDefault();
                setScene(activeScene + 1);
            } else if (e.key === 'ArrowUp' || e.key === 'ArrowLeft') {
                e.preventDefault();
                setScene(activeScene - 1);
            }
        });

        modal.addEventListener('wheel', function (e) {
            if (!modal.classList.contains('is-open')) return;
            e.preventDefault();
            if (wheelLock || Math.abs(e.deltaY) < 8) return;

            wheelLock = true;
            if (e.deltaY > 0) {
                setScene(activeScene + 1);
            } else {
                setScene(activeScene - 1);
            }
            setTimeout(function () {
                wheelLock = false;
            }, 300);
        }, { passive: false });
    })();
</script>

<?php include 'includes/footer.php'; ?>