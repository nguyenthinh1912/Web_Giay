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
        grid-template-columns: minmax(0, 1.55fr) minmax(0, .88fr);
        align-items: stretch;
        gap: clamp(12px, 2vw, 28px);
        width: 100%;
        height: 100%;
        max-width: 1420px;
        padding: 0 clamp(56px, 5.5vw, 90px) 0 0;
        text-align: left;
    }
    .ice-3d-showcase {
        position: relative;
        z-index: 3;
        width: 100%;
        height: 100%;
        min-height: 460px;
        padding: 0;
        box-sizing: border-box;
        display: flex;
        align-items: center;
        justify-content: center;
        background: transparent;
        transform: none;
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

    /* ===== 01 TỔNG QUAN: bệ xoay quanh giày, nhãn nổi, hành trình 7 ngày ===== */
    .ice-orbit-wrap {
        position: absolute;
        inset: 0;
        display: grid;
        place-items: center;
        z-index: 3;
        pointer-events: none;
        background: radial-gradient(circle at 50% 54%, rgba(255, 255, 255, .78) 0%, rgba(186, 230, 253, .34) 34%, rgba(186, 230, 253, 0) 62%);
    }
    .ice-orbit {
        grid-area: 1 / 1;
        width: min(78%, 430px);
        aspect-ratio: 1;
        border-radius: 50%;
        border: 1.6px dashed rgba(14, 165, 233, .46);
        animation: iceSpin 38s linear infinite;
    }
    .ice-orbit.o2 {
        width: min(58%, 320px);
        border: 1.4px solid rgba(244, 114, 182, .38);
        border-top-color: rgba(244, 114, 182, .9);
        border-right-color: transparent;
        animation: iceSpin 14s linear infinite reverse;
    }
    @keyframes iceSpin { to { transform: rotate(360deg); } }

    .ice-sticker {
        position: absolute;
        z-index: 6;
        pointer-events: none;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 8px 14px 8px 9px;
        border-radius: 16px;
        background: rgba(255, 255, 255, .9);
        border: 1px solid rgba(255, 255, 255, .98);
        box-shadow: 0 10px 24px rgba(14, 116, 144, .16);
        font-size: .84rem;
        font-weight: 850;
        color: #0f172a;
        white-space: nowrap;
        animation: iceBob 4.2s ease-in-out infinite alternate;
    }
    .ice-sticker i {
        width: 26px;
        height: 26px;
        border-radius: 50%;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-style: normal;
        font-size: .78rem;
        font-weight: 900;
        color: #fff;
        background: linear-gradient(145deg, #0ea5e9, #0369a1);
    }
    .ice-sticker.s1 { left: 3%; bottom: 17%; }
    .ice-sticker.s2 { right: 4%; top: 17%; animation-delay: -1.8s; }
    .ice-sticker.s2 i { background: linear-gradient(145deg, #f472b6, #db2777); }
    .ice-sticker.s3 { right: 9%; bottom: 13%; animation-delay: -.9s; }
    .ice-sticker.s3 i { background: linear-gradient(145deg, #a3e635, #4d7c0f); }
    @keyframes iceBob {
        from { transform: translate3d(0, 0, 0); }
        to { transform: translate3d(0, -7px, 0); }
    }
    .ice-drag-hint {
        position: absolute;
        left: 50%;
        bottom: 3%;
        transform: translateX(-50%);
        z-index: 6;
        pointer-events: none;
        padding: 6px 16px;
        border-radius: 999px;
        background: rgba(13, 27, 52, .86);
        color: #fff;
        font-size: .74rem;
        font-weight: 800;
        letter-spacing: .1em;
        text-transform: uppercase;
        white-space: nowrap;
    }

    .ice-daytrack {
        width: 100%;
        max-width: 500px;
        margin-top: 16px;
        padding: 12px 16px 12px;
        border-radius: 20px;
        background: rgba(255, 255, 255, .66);
        border: 1px solid rgba(255, 255, 255, .96);
        box-shadow: 0 10px 24px rgba(14, 116, 144, .1);
        text-align: left;
    }
    .ice-daytrack-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        margin-bottom: 10px;
        font-size: .74rem;
        font-weight: 900;
        letter-spacing: .09em;
        text-transform: uppercase;
        color: #0f4c5c;
    }
    .ice-daytrack-head b {
        color: #0369a1;
        font-weight: 900;
    }
    .ice-daytrack-dots {
        display: flex;
        align-items: flex-start;
    }
    .ice-day-dot {
        flex: 1;
        position: relative;
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 5px;
        font-size: .64rem;
        font-weight: 800;
        letter-spacing: .04em;
        color: #64748b;
        text-transform: uppercase;
    }
    .ice-day-dot + .ice-day-dot::before {
        content: "";
        position: absolute;
        top: 12px;
        left: -50%;
        width: 100%;
        height: 2.5px;
        border-radius: 3px;
        background: #7dd3fc;
        z-index: 0;
    }
    .ice-day-dot i {
        position: relative;
        z-index: 1;
        width: 26px;
        height: 26px;
        border-radius: 50%;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-style: normal;
        font-size: .76rem;
        font-weight: 900;
        background: #fff;
        color: #0369a1;
        border: 2px solid #7dd3fc;
    }
    .ice-day-dot.is-used i {
        background: #e2e8f0;
        border-color: #cbd5e1;
        color: #64748b;
    }
    .ice-day-dot.is-used + .ice-day-dot::before { background: #cbd5e1; }
    .ice-day-dot.is-now { color: #3f6212; }
    .ice-day-dot.is-now i {
        background: #a3e635;
        border-color: #fff;
        color: #1a2e05;
        box-shadow: 0 0 0 3px rgba(163, 230, 53, .4), 0 0 14px rgba(163, 230, 53, .75);
        animation: iceNowPulse 1.8s ease-in-out infinite;
    }
    .ice-day-dot.is-off { color: #94a3b8; }
    .ice-day-dot.is-off i {
        background: #f1f5f9;
        border-color: #e2e8f0;
        color: #94a3b8;
    }
    .ice-day-dot.is-off::before { background: #e2e8f0 !important; }
    @keyframes iceNowPulse {
        0%, 100% { transform: scale(1); }
        50% { transform: scale(1.12); }
    }
    .ice-hero-chips {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        margin-top: 12px;
    }
    .ice-hero-chips span {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        padding: 6px 13px 6px 7px;
        border-radius: 999px;
        background: rgba(255, 255, 255, .86);
        border: 1px solid rgba(125, 211, 252, .6);
        font-size: .8rem;
        font-weight: 800;
        color: #0f4c5c;
    }
    .ice-hero-chips span::before {
        content: "✓";
        width: 18px;
        height: 18px;
        border-radius: 50%;
        background: #84cc16;
        color: #fff;
        font-size: .66rem;
        display: inline-flex;
        align-items: center;
        justify-content: center;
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
        position: relative;
        display: inline-block;
        white-space: nowrap;
        font-size: clamp(2.2rem, 5.2vw, 4.4rem);
        font-weight: 950;
        line-height: 1;
        letter-spacing: -.04em;
        text-transform: uppercase;
        color: #0f2a43;
        margin-bottom: 14px;
        top: -70px;
        user-select: none;
    }
    /* Điểm neo tàng hình đặt ngay trước chữ C của CARE (rộng 0, nằm ở mép trên dòng chữ) để tag móc vào chữ C */
    .ice-care-anchor {
        position: relative;
        display: inline-block;
        width: 0;
        height: 0;
        vertical-align: top;
    }
    /* tag giày treo lơ lửng đung đưa bên dưới chữ C của CARE */
    .ice-care-tag {
        /* Điểm quấn dây nằm trên nét cong phía DƯỚI của chữ C, tag thõng xuống dưới chữ; chỉnh --tag-x / --tag-y nếu muốn dịch vị trí quấn */
        --tag-x: .37em;  /* khoảng cách từ mép trái chữ C vào trong (tăng số = dịch sang phải) */
        --tag-y: .79em;  /* khoảng cách từ mép trên dòng chữ xuống nét cong dưới của chữ C (tăng số = tag xuống thấp hơn) */
        position: absolute;
        left: calc(var(--tag-x) - 23px);
        top: calc(var(--tag-y) - 9px);
        width: 46px;
        height: 84px;
        z-index: 5;
        pointer-events: none;
        transform-origin: 50% 11%;
        animation: iceTagSwing 2.2s ease-in-out infinite alternate;
        filter: drop-shadow(0 8px 10px rgba(15, 42, 67, .22));
    }
    .ice-care-tag svg {
        width: 100%;
        height: 100%;
        display: block;
        overflow: visible;
    }
    @keyframes iceTagSwing {
        0% { transform: rotate(-15deg); }
        50% { transform: rotate(3deg) translateY(2px); }
        100% { transform: rotate(15deg); }
    }
    .ice-hero-seven,
    .ice-hero-days,
    .ice-hero-care {
        display: inline-block;
        -webkit-background-clip: text;
        background-clip: text;
        -webkit-text-fill-color: transparent;
        background-size: 260% 100%;
        animation: iceWordSheen 3.6s linear infinite;
    }
    /* chữ giữ đúng màu gốc, chỉ có vệt sáng lướt ngang qua */
    .ice-hero-seven {
        background-image: linear-gradient(105deg, #f472b6 0%, #f472b6 40%, #ffe4f1 50%, #f472b6 60%, #f472b6 100%);
        filter: drop-shadow(0 8px 16px rgba(244, 114, 182, .38));
        transform-origin: 50% 70%;
        animation: iceWordSheen 3.6s linear infinite, iceSevenPop 2.6s cubic-bezier(.34, 1.56, .64, 1) infinite;
    }
    .ice-hero-days {
        background-image: linear-gradient(105deg, #0f2a43 0%, #0f2a43 40%, #6f93b5 50%, #0f2a43 60%, #0f2a43 100%);
        filter: drop-shadow(0 8px 16px rgba(15, 42, 67, .2));
        animation-delay: .35s;
    }
    .ice-hero-care {
        background-image: linear-gradient(105deg, #fb923c 0%, #fb923c 40%, #ffe0bf 50%, #fb923c 60%, #fb923c 100%);
        filter: drop-shadow(0 8px 16px rgba(251, 146, 60, .4));
        animation-delay: .7s;
    }
    @keyframes iceWordSheen {
        0% { background-position: 100% 0; }
        100% { background-position: 0% 0; }
    }
    @keyframes iceSevenPop {
        0%, 62%, 100% { transform: scale(1) rotate(0deg); }
        72% { transform: scale(1.16) rotate(-6deg); }
        84% { transform: scale(.97) rotate(2deg); }
    }
    @media (prefers-reduced-motion: reduce) {
        .ice-care-tag,
        .ice-hero-seven,
        .ice-hero-days,
        .ice-hero-care {
            animation: none !important;
        }
        .ice-hero-seven,
        .ice-hero-days,
        .ice-hero-care {
            -webkit-text-fill-color: currentColor;
            background: none;
        }
        .ice-hero-seven { color: #f472b6; }
        .ice-hero-days { color: #0f2a43; }
        .ice-hero-care { color: #fb923c; }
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

    /* ===== 02 QUYỀN LỢI: hành trình 4 mốc nối liền nhau, to rõ dễ đọc ===== */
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
        margin-bottom: 8px;
    }
    .ice-cards-grid {
        position: relative;
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 18px;
        width: 100%;
        max-width: 1160px;
        margin-top: 38px;
    }
    /* đường nối giữa 4 mốc + chấm sáng chạy dọc hành trình */
    .ice-cards-grid::before {
        content: "";
        position: absolute;
        top: -1.5px;
        left: calc(12.5% - 6.75px);
        right: calc(12.5% - 6.75px);
        height: 3px;
        border-radius: 3px;
        background: repeating-linear-gradient(90deg, #38bdf8 0 9px, transparent 9px 16px);
        background-size: 16px 3px;
        animation: iceLineFlow 1s linear infinite;
        z-index: 2;
    }
    .ice-cards-grid::after {
        content: "";
        position: absolute;
        top: -5.5px;
        left: calc(12.5% - 6.75px);
        width: 11px;
        height: 11px;
        border-radius: 50%;
        background: #a3e635;
        box-shadow: 0 0 0 4px rgba(163, 230, 53, .3), 0 0 14px rgba(163, 230, 53, .9);
        z-index: 3;
        opacity: 0;
        animation: iceTravel 3.6s cubic-bezier(.45, 0, .55, 1) infinite;
    }
    @keyframes iceLineFlow { to { background-position: 16px 0; } }
    @keyframes iceTravel {
        0% { left: calc(12.5% - 6.75px); opacity: 0; }
        10% { opacity: 1; }
        90% { opacity: 1; }
        100% { left: calc(87.5% + 6.75px - 11px); opacity: 0; }
    }
    .ice-showcase-card {
        position: relative;
        min-height: 178px;
        border-radius: 24px;
        padding: 40px 18px 20px;
        text-align: center;
        background: rgba(255, 255, 255, .93);
        border: 1.5px solid rgba(255, 255, 255, .98);
        box-shadow: 0 14px 32px rgba(14, 116, 144, .12);
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: flex-start;
        transition: box-shadow .3s ease, border-color .3s ease;
    }
    .ice-showcase-card:hover {
        border-color: #7dd3fc;
        box-shadow: 0 20px 38px rgba(14, 116, 144, .2);
    }
    .ice-step-node {
        position: absolute;
        top: -27px;
        left: 50%;
        margin-left: -27px;
        z-index: 4;
        width: 54px;
        height: 54px;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        color: #ffffff;
        background: linear-gradient(145deg, #0ea5e9, #0369a1);
        border: 3px solid #ffffff;
        box-shadow: 0 8px 20px rgba(3, 105, 161, .35);
    }
    .ice-showcase-card:nth-child(2) .ice-step-node { background: linear-gradient(145deg, #22d3ee, #0e7490); }
    .ice-showcase-card:nth-child(3) .ice-step-node { background: linear-gradient(145deg, #818cf8, #4338ca); }
    .ice-showcase-card:nth-child(4) .ice-step-node { background: linear-gradient(145deg, #a3e635, #4d7c0f); }
    .ice-step-node svg {
        width: 24px;
        height: 24px;
        stroke: currentColor;
        fill: none;
        stroke-width: 1.9;
        stroke-linecap: round;
        stroke-linejoin: round;
    }
    .ice-card-tag {
        display: inline-block;
        align-self: center;
        font-size: .8rem;
        font-weight: 900;
        letter-spacing: .08em;
        text-transform: uppercase;
        padding: 5px 13px;
        border-radius: 999px;
        background: #dbeafe;
        color: #0369a1;
        margin-bottom: 12px;
    }
    .ice-showcase-card h6 {
        font-size: 1.2rem;
        font-weight: 900;
        color: #0f172a;
        margin-bottom: 8px;
        line-height: 1.3;
    }
    .ice-showcase-card p {
        font-size: .98rem;
        font-weight: 500;
        color: #1e293b;
        margin: 0;
        line-height: 1.5;
    }
    .ice-benefit-strip {
        display: flex;
        flex-wrap: wrap;
        justify-content: center;
        gap: 10px;
        margin-top: 20px;
    }
    .ice-benefit-strip span {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 7px 16px 7px 8px;
        border-radius: 999px;
        background: rgba(255, 255, 255, .9);
        border: 1px solid rgba(125, 211, 252, .65);
        font-size: .92rem;
        font-weight: 800;
        color: #0f4c5c;
    }
    .ice-benefit-strip span::before {
        content: "✓";
        width: 20px;
        height: 20px;
        border-radius: 50%;
        background: #84cc16;
        color: #fff;
        font-size: .72rem;
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }

    /* ===== 03 ĐIỀU KIỆN: đối chiếu "Được áp dụng" / "Chưa áp dụng" + 3 bước thực hiện ===== */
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
        margin-bottom: 16px;
    }
    .ice-spotlight-row {
        display: grid;
        grid-template-columns: minmax(0, 1.5fr) minmax(0, .95fr);
        gap: 22px;
        width: 100%;
        max-width: 1180px;
        margin-top: 4px;
        align-items: stretch;
    }
    .ice-checklist-box {
        border-radius: 28px;
        padding: 22px;
        background: rgba(255, 255, 255, .92);
        border: 1.5px solid rgba(255, 255, 255, .98);
        text-align: left;
        box-shadow: 0 16px 34px rgba(14, 116, 144, .11);
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 16px;
        align-items: stretch;
    }
    .ice-cond-group {
        border-radius: 20px;
        padding: 18px 18px 14px;
        border: 1.5px solid transparent;
    }
    .ice-cond-group.is-yes {
        background: linear-gradient(160deg, #f7fee7 0%, #ecfccb 100%);
        border-color: rgba(132, 204, 22, .5);
    }
    .ice-cond-group.is-no {
        background: linear-gradient(160deg, #fff7f7 0%, #fee2e2 100%);
        border-color: rgba(248, 113, 113, .45);
    }
    .ice-cond-head {
        display: flex;
        align-items: center;
        gap: 10px;
        margin-bottom: 12px;
        font-size: .92rem;
        font-weight: 900;
        letter-spacing: .08em;
        text-transform: uppercase;
    }
    .ice-cond-group.is-yes .ice-cond-head { color: #3f6212; }
    .ice-cond-group.is-no .ice-cond-head { color: #991b1b; }
    .ice-cond-ico {
        width: 30px;
        height: 30px;
        border-radius: 50%;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        color: #fff;
        flex-shrink: 0;
    }
    .ice-cond-group.is-yes .ice-cond-ico { background: #65a30d; box-shadow: 0 6px 14px rgba(101, 163, 13, .35); }
    .ice-cond-group.is-no .ice-cond-ico { background: #dc2626; box-shadow: 0 6px 14px rgba(220, 38, 38, .3); }
    .ice-cond-ico svg {
        width: 16px;
        height: 16px;
        stroke: currentColor;
        fill: none;
        stroke-width: 2.6;
        stroke-linecap: round;
        stroke-linejoin: round;
    }
    .ice-checklist-box ul {
        list-style: none;
        padding: 0;
        margin: 0;
        display: grid;
        gap: 10px;
        width: 100%;
    }
    .ice-checklist-box li {
        font-size: clamp(1rem, 1.25vw, 1.14rem);
        font-weight: 600;
        color: #0f172a;
        line-height: 1.45;
        padding-bottom: 10px;
        border-bottom: 1px dashed rgba(15, 23, 42, .16);
    }
    .ice-checklist-box li:last-child {
        border-bottom: none;
        padding-bottom: 0;
    }

    .ice-float-card {
        border-radius: 28px;
        padding: 22px 24px;
        background: linear-gradient(160deg, rgba(255, 255, 255, .96) 0%, rgba(224, 242, 254, .92) 100%);
        border: 1.5px solid rgba(255, 255, 255, .98);
        box-shadow: 0 18px 36px rgba(14, 116, 144, .15);
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        gap: 12px;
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
    .ice-seg-bar {
        display: grid;
        grid-template-columns: repeat(7, 1fr);
        gap: 5px;
    }
    .ice-seg-bar span {
        height: 9px;
        border-radius: 6px;
        background: #7dd3fc;
    }
    .ice-seg-bar span.is-used { background: #cbd5e1; }
    .ice-seg-bar span.is-now { background: #84cc16; box-shadow: 0 0 10px rgba(132, 204, 22, .7); }
    .ice-seg-bar span.is-off { background: #e2e8f0; }
    .ice-steps {
        list-style: none;
        margin: 0;
        padding: 0;
        display: grid;
        gap: 8px;
    }
    .ice-steps li {
        display: flex;
        align-items: center;
        gap: 10px;
        font-size: clamp(.96rem, 1.15vw, 1.06rem);
        font-weight: 600;
        color: #0f172a;
        line-height: 1.35;
    }
    .ice-steps li b {
        width: 26px;
        height: 26px;
        border-radius: 50%;
        flex-shrink: 0;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: .8rem;
        font-weight: 900;
        color: #fff;
        background: linear-gradient(145deg, #0ea5e9, #0369a1);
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
        margin-top: 2px;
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

    /* Khung 3D phủ kín nửa trái (từ mép trên tới mép dưới) để giày không bị cắt khi xoay */
    @media (min-width: 992px) {
        .ice-stage-viewport {
            overflow: visible;
            contain: layout style;
        }
        .ice-3d-showcase {
            contain: none;
        }
        /* Giữ hình vẽ nền nằm đúng phạm vi như trước */
        .ice-blueprint-layer,
        .ice-benefits-blueprint,
        .ice-terms-blueprint {
            clip-path: inset(clamp(18px, 2.6vw, 34px) clamp(20px, 3.6vw, 52px));
        }
        model-viewer.ice-shoe-viewer {
            position: absolute;
            width: auto;
            height: auto;
            left: calc(-1 * clamp(12px, 2vw, 28px));
            right: calc(-1 * clamp(12px, 2vw, 28px));
            top: calc(-1 * clamp(18px, 2.6vw, 34px) - 80px);
            bottom: calc(-1 * clamp(18px, 2.6vw, 34px));
        }
    }

    @media (max-width: 991.98px) {
        .ice-scene-hero-split {
            grid-template-columns: 1fr;
            gap: 12px;
            padding: 4px 12px;
            text-align: center;
        }
        .ice-3d-showcase {
            height: min(46vh, 360px);
            min-height: 240px;
            padding: 8px;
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
        .ice-hero-word {
            top: -22px;
            margin-bottom: 56px; /* chừa chỗ cho tag treo dưới chữ C */
        }
        .ice-hero-chips { justify-content: center; }
        .ice-scene[data-scene-panel="1"],
        .ice-scene[data-scene-panel="2"] {
            justify-content: center;
            padding-top: 12px;
            padding-right: 14px;
        }
        .ice-cards-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
            row-gap: 44px;
        }
        .ice-cards-grid::before,
        .ice-cards-grid::after {
            display: none;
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
        .ice-checklist-box {
            grid-template-columns: 1fr;
        }
        .ice-sticker { display: none; }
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
        .ice-return-wave-pill,
        .ice-orbit,
        .ice-sticker,
        .ice-day-dot.is-now i,
        .ice-cards-grid::before,
        .ice-cards-grid::after {
            animation: none !important;
            transition: none !important;
        }
    }
</style>

<style>
    /* ----- Bỏ viền đen quanh ô Đổi trả 7 ngày ----- */
    .perk-return-trigger,
    .perk-return-trigger:focus,
    .perk-return-trigger:focus-visible {
        outline: none !important;
    }

    /* ----- 3 ô cam kết theo chủ đề giày ----- */
    .perks.perk-shoe {
        --pk: #f97316;
        --pk-soft: #ffedd5;
        --pk-delay: 0s;
        position: relative;
        overflow: hidden;
        isolation: isolate;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        border: 1.5px solid color-mix(in srgb, var(--pk) 38%, transparent) !important;
        background:
            radial-gradient(150px 110px at var(--mx, 50%) var(--my, -30%), color-mix(in srgb, var(--pk) 22%, transparent), transparent 72%),
            linear-gradient(155deg, #ffffff 30%, var(--pk-soft) 120%) !important;
        box-shadow: 0 10px 24px color-mix(in srgb, var(--pk) 13%, transparent);
        transition: transform .3s cubic-bezier(.22, 1, .36, 1), box-shadow .3s ease, border-color .3s ease;
    }
    .perks.perk-shoe--ship { --pk: #f97316; --pk-soft: #ffedd5; }
    .perks.perk-shoe--real { --pk: #10b981; --pk-soft: #d1fae5; --pk-delay: .8s; }
    .perks.perk-shoe--pay  { --pk: #6366f1; --pk-soft: #e0e7ff; --pk-delay: 2.4s; }
    .perks.perk-shoe:hover {
        transform: translateY(-4px) scale(1.015);
        border-color: var(--pk) !important;
        box-shadow: 0 18px 32px color-mix(in srgb, var(--pk) 24%, transparent);
    }
    /* lưới bản vẽ mờ phía sau */
    .perk-shoe::before {
        content: "";
        position: absolute;
        inset: 0;
        z-index: -1;
        pointer-events: none;
        background-image:
            linear-gradient(color-mix(in srgb, var(--pk) 14%, transparent) 1px, transparent 1px),
            linear-gradient(90deg, color-mix(in srgb, var(--pk) 14%, transparent) 1px, transparent 1px);
        background-size: 18px 18px;
        -webkit-mask-image: radial-gradient(ellipse at center, transparent 30%, #000 100%);
        mask-image: radial-gradient(ellipse at center, transparent 30%, #000 100%);
    }
    /* vệt sáng lướt qua */
    .perk-shoe::after {
        content: "";
        position: absolute;
        top: -25%;
        left: -80%;
        width: 45%;
        height: 150%;
        pointer-events: none;
        background: linear-gradient(90deg, transparent, rgba(255, 255, 255, .8), transparent);
        transform: skewX(-20deg);
        animation: iceSheenGlide 4.8s cubic-bezier(.22, 1, .36, 1) var(--pk-delay) infinite;
    }
    .perk-scene {
        display: block;
        width: 100%;
        max-width: 184px;
        height: 50px;
        margin: 0 auto 4px;
        overflow: visible;
        fill: none;
        stroke-linecap: round;
        stroke-linejoin: round;
    }
    .perk-shoe b { font-size: 1.02rem; font-weight: 850; color: #0f172a; }
    .perk-hl { color: var(--pk); }
    .perk-scene .pk-box { transform-box: fill-box; transform-origin: center; }

    /* Giao hàng: giày đang chạy */
    .pk-run { animation: pkRun .42s ease-in-out infinite alternate; }
    .pk-speed { stroke-dasharray: 16 32; animation: pkSpeed .7s linear infinite; }
    .pk-road { stroke-dasharray: 10 8; animation: pkRoad .8s linear infinite; }
    .pk-dust { animation: pkDust .84s ease-out infinite; }
    .perk-shoe:hover .pk-speed { animation-duration: .35s; }
    .perk-shoe:hover .pk-road { animation-duration: .4s; }
    @keyframes pkRun { from { transform: translateY(0) rotate(0deg); } to { transform: translateY(-3px) rotate(-4deg); } }
    @keyframes pkSpeed { from { stroke-dashoffset: 48; } to { stroke-dashoffset: 0; } }
    @keyframes pkRoad { from { stroke-dashoffset: 0; } to { stroke-dashoffset: 36; } }
    @keyframes pkDust { from { opacity: .9; transform: translate(0, 0) scale(.6); } to { opacity: 0; transform: translate(-16px, -5px) scale(1.5); } }

    /* Chính hãng: quét kiểm định + con dấu */
    .pk-beam { animation: pkBeam 1.9s ease-in-out infinite alternate; }
    .pk-ring { animation: pkSpin 9s linear infinite; }
    .pk-check { stroke-dasharray: 24; animation: pkCheck 2.8s ease infinite; }
    .perk-shoe:hover .pk-ring { animation-duration: 2.5s; }
    .perk-shoe:hover .pk-beam { animation-duration: .9s; }
    @keyframes pkBeam { from { transform: translateX(0); } to { transform: translateX(72px); } }
    @keyframes pkSpin { to { transform: rotate(360deg); } }
    @keyframes pkCheck { 0% { stroke-dashoffset: 24; } 30%, 100% { stroke-dashoffset: 0; } }

    /* Thanh toán: thẻ, đồng xu, mác giá */
    .pk-tag { transform-origin: 14px 14px; animation: pkSwing 1.8s ease-in-out infinite alternate; }
    .pk-card { animation: pkCard 2.2s ease-in-out infinite; }
    .pk-coin { animation: pkCoin 2.4s linear infinite; }
    .pk-wave { animation: pkWave 1.4s ease-in-out infinite; }
    .pk-wave.w2 { animation-delay: .22s; }
    .perk-shoe:hover .pk-coin { animation-duration: .9s; }
    @keyframes pkSwing { from { transform: rotate(-14deg); } to { transform: rotate(16deg); } }
    @keyframes pkCard { 0%, 100% { transform: translate(0, 0); } 50% { transform: translate(-6px, -2px); } }
    @keyframes pkCoin { 0%, 100% { transform: scaleX(1); } 50% { transform: scaleX(.12); } }
    @keyframes pkWave { 0%, 100% { opacity: .15; } 50% { opacity: 1; } }

    @media (prefers-reduced-motion: reduce) {
        .perks.perk-shoe, .perk-shoe::after, .perk-scene * {
            animation: none !important;
            transition: none !important;
        }
    }

    /* =====================================================
       ĐỔI TRẢ 7 NGÀY: hiệu ứng bản vẽ kỹ thuật cao cấp
       ===================================================== */
    @property --bp-ang {
        syntax: '<angle>';
        inherits: false;
        initial-value: 0deg;
    }

    .perk-return-trigger {
        --mx: 50%;
        --my: -60%;
        border: 1.5px solid transparent !important;
        background:
            /* quầng sáng theo chuột */
            radial-gradient(170px 120px at var(--mx) var(--my), rgba(14, 165, 233, .24), transparent 72%) padding-box,
            /* lưới giấy kẻ ly */
            linear-gradient(rgba(2, 132, 199, .09) 1px, transparent 1px) 0 0 / 16px 16px padding-box,
            linear-gradient(90deg, rgba(2, 132, 199, .09) 1px, transparent 1px) 0 0 / 16px 16px padding-box,
            /* nền băng cũ */
            linear-gradient(155deg, #f8fdff 0%, #e0f7fa 58%, #ccf2f8 100%) padding-box,
            /* viền tia sáng chạy quanh */
            conic-gradient(from var(--bp-ang),
                rgba(14, 165, 233, .28) 0deg,
                rgba(14, 165, 233, .28) 240deg,
                #38bdf8 305deg,
                #ffffff 338deg,
                rgba(14, 165, 233, .28) 360deg) border-box;
        animation:
            icePerkPulse 3s cubic-bezier(.22, 1, .36, 1) infinite,
            bpBorderSpin 5s linear infinite;
    }
    .perk-return-trigger:hover {
        border-color: transparent !important;
        animation-duration: 3s, 2.2s;
    }
    @keyframes bpBorderSpin { to { --bp-ang: 360deg; } }

    /* Dấu góc căn lề + nhãn mã bản vẽ */
    .perk-return-trigger::before {
        content: "DWG-07 · REV.A";
        position: absolute;
        inset: 7px;
        z-index: 1;
        pointer-events: none;
        padding: 3px 7px;
        text-align: left;
        font: 700 8px/1 ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
        letter-spacing: .16em;
        color: rgba(2, 132, 199, .72);
        background:
            linear-gradient(#0284c7, #0284c7) left top / 14px 1.5px no-repeat,
            linear-gradient(#0284c7, #0284c7) left top / 1.5px 14px no-repeat,
            linear-gradient(#0284c7, #0284c7) right top / 14px 1.5px no-repeat,
            linear-gradient(#0284c7, #0284c7) right top / 1.5px 14px no-repeat,
            linear-gradient(#0284c7, #0284c7) left bottom / 14px 1.5px no-repeat,
            linear-gradient(#0284c7, #0284c7) left bottom / 1.5px 14px no-repeat,
            linear-gradient(#0284c7, #0284c7) right bottom / 14px 1.5px no-repeat,
            linear-gradient(#0284c7, #0284c7) right bottom / 1.5px 14px no-repeat;
        opacity: .85;
        transition: inset .35s cubic-bezier(.22, 1, .36, 1), opacity .3s ease;
        animation: bpMarks 3.6s ease-in-out infinite;
    }
    .perk-return-trigger:hover::before {
        inset: 4px;
        opacity: 1;
    }
    @keyframes bpMarks {
        0%, 100% { opacity: .6; }
        50% { opacity: 1; }
    }

    /* Nét bản vẽ: đường kích thước chạy như đang vẽ */
    .perk-return-blueprint line {
        stroke-dasharray: 6 5;
        animation: bpFlow 2.4s linear infinite;
    }
    .perk-return-blueprint path:nth-of-type(3) {
        stroke-dasharray: 5 3;
        animation: bpFlowRect 2s linear infinite;
    }
    @keyframes bpFlow { to { stroke-dashoffset: -22; } }
    @keyframes bpFlowRect { to { stroke-dashoffset: -16; } }

    /* Đường viền đôi giày tự vẽ ra rồi xóa đi liên tục */
    .perk-return-blueprint path:nth-of-type(1) {
        stroke: #0369a1;
        stroke-dasharray: 600 600;
        animation: bpDrawShoe 5.2s cubic-bezier(.65, 0, .35, 1) infinite;
    }
    .perk-return-blueprint path:nth-of-type(2) {
        stroke-dasharray: 80 80;
        animation: bpDrawSole 5.2s cubic-bezier(.65, 0, .35, 1) infinite;
    }
    @keyframes bpDrawShoe {
        0%   { stroke-dashoffset: 600; }
        42%  { stroke-dashoffset: 0; }
        82%  { stroke-dashoffset: 0; }
        100% { stroke-dashoffset: -600; }
    }
    @keyframes bpDrawSole {
        0%, 30% { stroke-dashoffset: 80; }
        50%     { stroke-dashoffset: 0; }
        82%     { stroke-dashoffset: 0; }
        100%    { stroke-dashoffset: -80; }
    }

    /* Thước đo chiều dài nhấp nháy theo nhịp */
    .perk-return-blueprint path:nth-of-type(4) {
        animation: bpRuler 2.6s ease-in-out infinite;
    }
    @keyframes bpRuler {
        0%, 100% { opacity: .55; }
        50% { opacity: 1; }
    }

    /* Hover: toàn bộ bản vẽ "tỉnh" lên */
    .perk-return-trigger:hover .perk-return-blueprint { opacity: 1; }
    .perk-return-trigger:hover .perk-return-blueprint line { animation-duration: 1.1s; }
    .perk-return-trigger:hover .perk-return-blueprint path:nth-of-type(3) { animation-duration: 1s; }

    @media (prefers-reduced-motion: reduce) {
        .perk-return-trigger::before,
        .perk-return-blueprint *,
        .perk-return-trigger {
            animation: none !important;
        }
        .perk-return-blueprint path:nth-of-type(1),
        .perk-return-blueprint path:nth-of-type(2) {
            stroke-dashoffset: 0 !important;
        }
    }
</style>

<style>
    /* =====================================================
       CHUYỂN CẢNH 01 ↔ 02 ↔ 03: liên kết, mượt, có chiều sâu
       ===================================================== */

    /* Cảnh: trượt + thu phóng + mờ nhẹ, cảnh mới vào hơi trễ để nối tiếp cảnh cũ */
    .ice-scene {
        transform: translate3d(0, 80px, 0) scale(.955);
        filter: blur(7px);
        transition:
            transform .85s cubic-bezier(.22, 1, .36, 1),
            opacity .5s cubic-bezier(.4, 0, .2, 1),
            filter .7s cubic-bezier(.22, 1, .36, 1);
    }
    .ice-scene.is-above {
        transform: translate3d(0, -80px, 0) scale(.955);
    }
    .ice-scene.is-active {
        transform: translate3d(0, 0, 0) scale(1);
        filter: none;
        transition-delay: .14s, .14s, .14s;
    }

    /* Các phần tử con xuất hiện lần lượt, theo đúng chiều lăn */
    .ice-scene .ice-stagger {
        transform: translate3d(0, 34px, 0);
        transition:
            transform .85s cubic-bezier(.22, 1, .36, 1),
            opacity .6s ease;
    }
    .ice-scene.is-above .ice-stagger {
        transform: translate3d(0, -34px, 0);
    }
    .ice-scene.is-active .ice-stagger {
        transform: translate3d(0, 0, 0);
    }
    .ice-scene.is-active .ice-stagger:nth-child(1) { transition-delay: .22s; }
    .ice-scene.is-active .ice-stagger:nth-child(2) { transition-delay: .30s; }
    .ice-scene.is-active .ice-stagger:nth-child(3) { transition-delay: .38s; }
    .ice-scene.is-active .ice-stagger:nth-child(4) { transition-delay: .46s; }
    .ice-scene.is-active .ice-stagger:nth-child(5) { transition-delay: .54s; }
    .ice-scene.is-active .ice-stagger:nth-child(6) { transition-delay: .62s; }

    /* Đôi giày 3D bay vào từ bên trái */
    .ice-scene .ice-3d-showcase.ice-stagger {
        transform: translate3d(-64px, 34px, 0) scale(.92);
    }
    .ice-scene.is-above .ice-3d-showcase.ice-stagger {
        transform: translate3d(-64px, -34px, 0) scale(.92);
    }
    .ice-scene.is-active .ice-3d-showcase.ice-stagger {
        transform: translate3d(0, 0, 0) scale(1);
    }

    /* Các thẻ con (mốc quyền lợi, nhóm điều kiện, bước thực hiện, dải lợi ích) nảy lên nối tiếp */
    .ice-scene .ice-showcase-card,
    .ice-scene .ice-cond-group,
    .ice-scene .ice-steps li,
    .ice-scene .ice-benefit-strip span {
        opacity: 0;
        transform: translate3d(0, 46px, 0) scale(.94);
        transition:
            transform .8s cubic-bezier(.22, 1, .36, 1) var(--d, 0s),
            opacity .55s ease var(--d, 0s),
            box-shadow .3s ease,
            border-color .3s ease;
    }
    .ice-scene.is-above .ice-showcase-card,
    .ice-scene.is-above .ice-cond-group,
    .ice-scene.is-above .ice-steps li,
    .ice-scene.is-above .ice-benefit-strip span {
        transform: translate3d(0, -46px, 0) scale(.94);
    }
    .ice-scene.is-active .ice-showcase-card,
    .ice-scene.is-active .ice-cond-group,
    .ice-scene.is-active .ice-steps li,
    .ice-scene.is-active .ice-benefit-strip span {
        opacity: 1;
        transform: translate3d(0, 0, 0) scale(1);
    }
    .ice-scene.is-active .ice-showcase-card:nth-child(1) { --d: .50s; }
    .ice-scene.is-active .ice-showcase-card:nth-child(2) { --d: .60s; }
    .ice-scene.is-active .ice-showcase-card:nth-child(3) { --d: .70s; }
    .ice-scene.is-active .ice-showcase-card:nth-child(4) { --d: .80s; }
    .ice-scene.is-active .ice-cond-group:nth-child(1)    { --d: .50s; }
    .ice-scene.is-active .ice-cond-group:nth-child(2)    { --d: .62s; }
    .ice-scene.is-active .ice-steps li:nth-child(1)      { --d: .60s; }
    .ice-scene.is-active .ice-steps li:nth-child(2)      { --d: .70s; }
    .ice-scene.is-active .ice-steps li:nth-child(3)      { --d: .80s; }
    .ice-scene.is-active .ice-benefit-strip span:nth-child(1) { --d: .70s; }
    .ice-scene.is-active .ice-benefit-strip span:nth-child(2) { --d: .80s; }
    .ice-scene.is-active .ice-benefit-strip span:nth-child(3) { --d: .90s; }

    /* Nút tròn từng mốc "bật" ra có độ nảy */
    .ice-scene .ice-step-node {
        transform: scale(.3);
        transition: transform .7s cubic-bezier(.34, 1.56, .64, 1) calc(var(--d, 0s) + .15s);
    }
    .ice-scene.is-active .ice-step-node {
        transform: scale(1);
    }

    /* Đường nối giữa 4 mốc tự vẽ ra từ trái sang phải */
    .ice-scene .ice-cards-grid::before {
        transform: scaleX(0);
        transform-origin: left center;
        transition: transform .9s cubic-bezier(.22, 1, .36, 1);
    }
    .ice-scene.is-active .ice-cards-grid::before {
        transform: scaleX(1);
        transition-delay: .5s;
    }

    /* Bản vẽ nền trượt lệch tốc độ với nội dung -> hiệu ứng chiều sâu (parallax) */
    .ice-blueprint-layer,
    .ice-benefits-blueprint,
    .ice-terms-blueprint {
        transform: translate3d(0, 120px, 0) scale(1.08);
        transition: transform 1.1s cubic-bezier(.22, 1, .36, 1);
        will-change: transform;
    }
    .ice-scene.is-above .ice-blueprint-layer,
    .ice-scene.is-above .ice-benefits-blueprint,
    .ice-scene.is-above .ice-terms-blueprint {
        transform: translate3d(0, -120px, 0) scale(1.08);
    }
    .ice-scene.is-active .ice-blueprint-layer,
    .ice-scene.is-active .ice-benefits-blueprint,
    .ice-scene.is-active .ice-terms-blueprint {
        transform: translate3d(0, 0, 0) scale(1);
    }

    @media (prefers-reduced-motion: reduce) {
        .ice-scene,
        .ice-scene .ice-stagger,
        .ice-scene .ice-showcase-card,
        .ice-scene .ice-cond-group,
        .ice-scene .ice-steps li,
        .ice-scene .ice-benefit-strip span,
        .ice-scene .ice-step-node,
        .ice-scene .ice-cards-grid::before,
        .ice-blueprint-layer,
        .ice-benefits-blueprint,
        .ice-terms-blueprint {
            transition: none !important;
            filter: none !important;
        }
    }
</style>

<style>
    /* =====================================================
       THANH ĐIỀU HƯỚNG DỌC BÊN PHẢI: rõ ràng, đẹp, dễ bấm
       ===================================================== */
    .ice-scene-tabs {
        width: 58px;
        height: min(58vh, 420px);
        min-height: 300px;
        padding: 30px 0;
        background: linear-gradient(180deg, rgba(255, 255, 255, .92) 0%, rgba(240, 249, 255, .88) 100%);
        border: 1.5px solid rgba(255, 255, 255, .98);
        box-shadow:
            0 16px 38px rgba(14, 116, 144, .22),
            0 0 0 1px rgba(125, 211, 252, .55),
            inset 0 1px 0 #ffffff;
        backdrop-filter: blur(16px) saturate(140%);
        -webkit-backdrop-filter: blur(16px) saturate(140%);
    }

    /* Rãnh nền + phần đã đi qua dày và rõ */
    .ice-scene-tabs::before {
        top: 30px;
        bottom: 30px;
        width: 5px;
        background: rgba(125, 211, 252, .45);
        box-shadow: inset 0 1px 2px rgba(14, 116, 144, .18);
    }
    .ice-scene-rail-track {
        top: 30px;
        bottom: 30px;
        width: 5px;
    }
    .ice-scene-rail-fill {
        background: linear-gradient(180deg, #38bdf8 0%, #22d3ee 35%, #84cc16 100%);
        box-shadow: 0 0 12px rgba(56, 189, 248, .75), 0 0 6px rgba(132, 204, 22, .6);
        transition: height .85s cubic-bezier(.22, 1, .36, 1);
    }
    .ice-scene-rail-top,
    .ice-scene-rail-bottom {
        display: none;
    }

    /* Nút mốc: to, tròn, có số thứ tự rõ ràng */
    .ice-scene-btn {
        width: 36px;
        height: 36px;
    }
    .ice-scene-btn-node {
        width: 34px;
        height: 34px;
        background: #ffffff;
        border: 2px solid #bae6fd;
        color: #0369a1;
        box-shadow: 0 4px 12px rgba(14, 116, 144, .16);
        transition: transform .5s cubic-bezier(.34, 1.56, .64, 1), background .35s ease, border-color .35s ease, color .35s ease, box-shadow .35s ease;
    }
    .ice-scene-btn-node svg {
        width: 17px;
        height: 17px;
        stroke-width: 2;
    }
    .ice-scene-btn:hover .ice-scene-btn-node {
        transform: scale(1.1);
        border-color: #38bdf8;
    }
    .ice-scene-btn.is-passed .ice-scene-btn-node {
        background: #ecfccb;
        border-color: #84cc16;
        color: #3f6212;
    }
    .ice-scene-btn.is-active .ice-scene-btn-node {
        transform: scale(1.18);
        background: linear-gradient(145deg, #0ea5e9, #0369a1);
        border-color: #ffffff;
        color: #ffffff;
        box-shadow: 0 0 0 4px rgba(56, 189, 248, .4), 0 8px 18px rgba(3, 105, 161, .4);
    }

    /* Nhãn tên cảnh luôn hiện, dễ đọc */
    .ice-scene-btn-label {
        right: calc(100% + 14px);
        padding: 7px 14px;
        font-size: .82rem;
        font-weight: 700;
        letter-spacing: .02em;
        color: #1e3a4c;
        background: rgba(255, 255, 255, .94);
        border: 1px solid rgba(125, 211, 252, .7);
        box-shadow: 0 6px 16px rgba(14, 116, 144, .14);
        transition: background .35s ease, color .35s ease, border-color .35s ease, transform .5s cubic-bezier(.22, 1, .36, 1), box-shadow .35s ease;
    }
    .ice-scene-btn:hover .ice-scene-btn-label {
        border-color: #38bdf8;
        transform: translateY(-50%) translateX(-3px);
    }
    .ice-scene-btn.is-active .ice-scene-btn-label {
        background: #0d1b34;
        color: #ffffff;
        font-weight: 800;
        border-color: #0d1b34;
        transform: translateY(-50%) translateX(-4px);
        box-shadow: 0 8px 20px rgba(13, 27, 52, .32);
    }

    /* Mỗi lần chuyển cảnh: vòng sáng lan ra từ mốc đang chọn */
    .ice-scene-btn.is-active .ice-scene-btn-node::after {
        content: "";
        position: absolute;
        inset: -3px;
        border-radius: 50%;
        border: 2px solid rgba(56, 189, 248, .8);
        animation: iceNodeRing 1.1s cubic-bezier(.22, 1, .36, 1) 1 both;
        pointer-events: none;
    }
    .ice-scene-btn-node { position: relative; }
    @keyframes iceNodeRing {
        0% { transform: scale(1); opacity: .9; }
        100% { transform: scale(1.9); opacity: 0; }
    }
    .ice-scene-tabs.is-pulse .ice-scene-rail-fill {
        animation: iceRailGlow 1s ease-out 1;
    }
    @keyframes iceRailGlow {
        0% { box-shadow: 0 0 22px 6px rgba(56, 189, 248, .95); }
        100% { box-shadow: 0 0 12px rgba(56, 189, 248, .75), 0 0 6px rgba(132, 204, 22, .6); }
    }

    @media (prefers-reduced-motion: reduce) {
        .ice-scene-btn.is-active .ice-scene-btn-node::after,
        .ice-scene-tabs.is-pulse .ice-scene-rail-fill {
            animation: none !important;
        }
    }
</style>

<style>
    /* ----- Thanh bên phải gọn, cân đối: nhãn chỉ hiện khi rê chuột, không che nội dung ----- */
    .ice-scene-tabs {
        width: 52px;
        height: min(50vh, 340px);
        min-height: 260px;
        padding: 26px 0;
        right: clamp(18px, 2.2vw, 36px);
    }
    .ice-scene-tabs::before,
    .ice-scene-rail-track {
        top: 26px;
        bottom: 26px;
    }
    .ice-scene-btn-label {
        opacity: 0;
        visibility: hidden;
        pointer-events: none;
        transform: translateY(-50%) translateX(10px);
    }
    .ice-scene-btn:hover .ice-scene-btn-label,
    .ice-scene-btn:focus-visible .ice-scene-btn-label {
        opacity: 1;
        visibility: visible;
        transform: translateY(-50%) translateX(0);
    }
    .ice-scene-btn.is-active .ice-scene-btn-label {
        transform: translateY(-50%) translateX(10px);
    }
    .ice-scene-btn.is-active:hover .ice-scene-btn-label,
    .ice-scene-btn.is-active:focus-visible .ice-scene-btn-label {
        transform: translateY(-50%) translateX(0);
    }
    /* Nút đóng thẳng hàng với thanh phía dưới */
    .ice-modal-close {
        right: calc(clamp(18px, 2.2vw, 36px) + 5px);
    }
</style>

<style>
    /* ----- Màn chuyển sang trang đơn: vòng tiến trình + 3 bước ----- */
    .ice-return-wave {
        clip-path: circle(0% at 50% 50%);
        transition: opacity .32s ease, clip-path .85s cubic-bezier(.22, 1, .36, 1);
    }
    .ice-return-wave.is-active { clip-path: circle(150% at 50% 50%); }
    .rw-orb {
        position: relative;
        width: 132px;
        height: 132px;
        display: grid;
        place-items: center;
        z-index: 2;
    }
    .rw-ring { position: absolute; inset: 0; width: 100%; height: 100%; transform: rotate(-90deg); }
    .rw-track { fill: none; stroke: rgba(125, 211, 252, .45); stroke-width: 6; }
    .rw-prog {
        fill: none;
        stroke: url(#rwGrad);
        stroke-width: 6;
        stroke-linecap: round;
        stroke-dasharray: 327;
        stroke-dashoffset: 327;
    }
    .ice-return-wave.is-active .rw-prog { animation: rwFill 1.3s cubic-bezier(.4, 0, .2, 1) .15s forwards; }
    @keyframes rwFill { to { stroke-dashoffset: 0; } }
    .rw-shoe { width: 70px; height: auto; filter: drop-shadow(0 8px 10px rgba(3, 105, 161, .3)); animation: rwBob .9s ease-in-out infinite alternate; }
    @keyframes rwBob { from { transform: translateY(2px) rotate(-3deg); } to { transform: translateY(-4px) rotate(3deg); } }
    .rw-steps {
        list-style: none;
        margin: 4px 0 0;
        padding: 0;
        display: grid;
        gap: 9px;
        position: relative;
        z-index: 2;
        text-align: left;
    }
    .rw-steps li {
        display: flex;
        align-items: center;
        gap: 10px;
        font-size: .98rem;
        font-weight: 750;
        color: #0f2a43;
        opacity: 0;
        transform: translateY(10px);
        transition: opacity .4s ease, transform .5s cubic-bezier(.22, 1, .36, 1);
    }
    .rw-steps li::before {
        content: "✓";
        width: 22px;
        height: 22px;
        border-radius: 50%;
        background: #84cc16;
        color: #fff;
        display: inline-grid;
        place-items: center;
        font-size: .72rem;
        font-weight: 900;
    }
    .rw-steps b { color: #0369a1; font-weight: 900; }
    .ice-return-wave.is-active .rw-steps li { opacity: 1; transform: none; }
    .ice-return-wave.is-active .rw-steps li:nth-child(1) { transition-delay: .4s; }
    .ice-return-wave.is-active .rw-steps li:nth-child(2) { transition-delay: .7s; }
    .ice-return-wave.is-active .rw-steps li:nth-child(3) { transition-delay: 1s; }
    @media (prefers-reduced-motion: reduce) {
        .rw-shoe, .rw-prog { animation: none !important; }
        .rw-prog { stroke-dashoffset: 0; }
        .rw-steps li { transition: none !important; opacity: 1; transform: none; }
    }
</style>

<style>
    /* =====================================================
       03 • ĐIỀU KIỆN: thêm quy trình chạy, radar quét, dấu kiểm định, tia quét, tia lấp lánh
       ===================================================== */

    /* --- Radar quét xoay chậm sau lưng (nằm trong lớp bản vẽ nên trượt cùng parallax) --- */
    .ice-radar-wrap { position: absolute; inset: 0; display: grid; place-items: center; }
    .ice-radar {
        width: clamp(320px, 40vw, 560px);
        aspect-ratio: 1;
        border-radius: 50%;
        background: conic-gradient(from 0deg,
            rgba(14, 165, 233, 0) 0deg,
            rgba(14, 165, 233, 0) 250deg,
            rgba(14, 165, 233, .45) 335deg,
            rgba(125, 211, 252, 1) 359deg,
            rgba(14, 165, 233, 0) 360deg);
        -webkit-mask: radial-gradient(circle, transparent 0, #000 20%, #000 100%);
        mask: radial-gradient(circle, transparent 0, #000 20%, #000 100%);
    }
    .ice-scene.is-active .ice-radar { animation: iceRadar 6s linear infinite; }
    @keyframes iceRadar { to { transform: rotate(360deg); } }

    /* --- Tia lấp lánh bay lên lấp chỗ trống hai bên --- */
    .ice-scene[data-scene-panel="2"] > .ice-fx2 {
        position: absolute !important;
        inset: 0;
        z-index: 1 !important;
        pointer-events: none;
        overflow: hidden;
    }
    .ice-fx2 span {
        position: absolute;
        left: var(--x);
        top: var(--y);
        width: var(--s);
        height: var(--s);
        border-radius: 50%;
        background: var(--c);
        box-shadow: 0 0 12px 2px var(--c);
        opacity: 0;
    }
    .ice-scene.is-active .ice-fx2 span { animation: iceSpark var(--d) ease-in-out var(--dl) infinite; }
    @keyframes iceSpark {
        0%   { opacity: 0; transform: translate3d(0, 24px, 0) scale(.4); }
        25%  { opacity: .95; }
        70%  { opacity: .8; }
        100% { opacity: 0; transform: translate3d(var(--dx, 10px), -90px, 0) scale(1.1); }
    }

    /* --- Huy hiệu "ĐIỀU KIỆN ÁP DỤNG": vệt sáng lướt qua --- */
    .ice-scene[data-scene-panel="2"] .ice-modal-badge { position: relative; overflow: hidden; }
    .ice-scene[data-scene-panel="2"] .ice-modal-badge::after {
        content: "";
        position: absolute;
        top: 0; bottom: 0; left: -60%;
        width: 40%;
        background: linear-gradient(90deg, transparent, rgba(255, 255, 255, .95), transparent);
        transform: skewX(-20deg);
    }
    .ice-scene.is-active[data-scene-panel="2"] .ice-modal-badge::after { animation: iceBadgeShine 3.2s ease-in-out 1.2s infinite; }
    @keyframes iceBadgeShine { 0% { left: -60%; } 55%, 100% { left: 130%; } }

    /* --- Khung kiểm tra: tia laser quét dọc như đang soi điều kiện --- */
    .ice-checklist-box { position: relative; overflow: hidden; }
    .ice-checklist-box::after {
        content: "";
        position: absolute;
        left: 0; right: 0; top: -35%;
        height: 32%;
        pointer-events: none;
        background: linear-gradient(180deg, transparent 0%, rgba(56, 189, 248, .22) 45%, rgba(255, 255, 255, .85) 50%, rgba(56, 189, 248, .22) 55%, transparent 100%);
        opacity: 0;
    }
    .ice-scene.is-active .ice-checklist-box::after { animation: iceScanDown 4.2s ease-in-out 1.4s infinite; }
    @keyframes iceScanDown {
        0%   { top: -35%; opacity: 0; }
        10%  { opacity: 1; }
        55%  { top: 105%; opacity: 1; }
        62%, 100% { top: 105%; opacity: 0; }
    }

    /* --- Dấu ✓ / ✕ bật ra lần lượt trước từng điều kiện --- */
    .ice-cond-group li { position: relative; padding-left: 34px; }
    .ice-cond-group li::before {
        content: "✓";
        position: absolute;
        left: 0; top: 1px;
        width: 23px; height: 23px;
        border-radius: 50%;
        display: grid;
        place-items: center;
        background: #65a30d;
        color: #fff;
        font-size: .74rem;
        font-weight: 900;
        box-shadow: 0 6px 12px rgba(101, 163, 13, .35);
        transform: scale(0);
    }
    .ice-cond-group.is-no li::before {
        content: "✕";
        background: #dc2626;
        box-shadow: 0 6px 12px rgba(220, 38, 38, .3);
    }
    .ice-cond-group li:nth-child(1) { --n: 0; }
    .ice-cond-group li:nth-child(2) { --n: 1; }
    .ice-cond-group.is-no li:nth-child(1) { --n: 2; }
    .ice-cond-group.is-no li:nth-child(2) { --n: 3; }
    .ice-scene.is-active .ice-cond-group li::before {
        animation: iceTickPop .6s cubic-bezier(.34, 1.56, .64, 1) calc(1s + var(--n, 0) * .2s) both;
    }
    @keyframes iceTickPop {
        0%   { transform: scale(0) rotate(-90deg); }
        100% { transform: scale(1) rotate(0deg); }
    }

    /* --- Con dấu "ĐÃ KIỂM TRA" đóng xuống thẻ 07 DAYS CARE --- */
    .ice-stamp {
        position: absolute;
        right: 20px;
        bottom: 16px;
        z-index: 3;
        padding: 6px 14px;
        border: 3px solid #65a30d;
        border-radius: 12px;
        background: rgba(236, 252, 203, .6);
        color: #4d7c0f;
        text-align: center;
        line-height: 1.1;
        letter-spacing: .06em;
        pointer-events: none;
        opacity: 0;
        transform: rotate(-12deg) scale(2.6);
    }
    .ice-stamp b { display: block; font-size: 1rem; font-weight: 950; }
    .ice-stamp span { font-size: .62rem; font-weight: 800; opacity: .85; }
    .ice-scene.is-active .ice-stamp {
        animation:
            iceStamp .7s cubic-bezier(.2, 1.4, .4, 1) 1.6s both,
            iceStampGlow 3s ease-in-out 2.4s infinite;
    }
    @keyframes iceStamp {
        0%   { opacity: 0; transform: rotate(-12deg) scale(2.6); }
        60%  { opacity: 1; transform: rotate(-12deg) scale(.92); }
        100% { opacity: 1; transform: rotate(-12deg) scale(1); }
    }
    @keyframes iceStampGlow {
        0%, 100% { box-shadow: 0 0 0 0 rgba(132, 204, 22, 0); }
        50%      { box-shadow: 0 0 16px 3px rgba(132, 204, 22, .45); }
    }

    /* --- Quy trình đổi trả: chấm sáng chạy qua 5 nút, nút nào tới thì bật sáng --- */
    .ice-flow {
        position: relative;
        display: flex;
        width: 100%;
        max-width: 1180px;
        margin-top: 24px;
        padding: 0 6px;
    }
    .ice-flow-line {
        position: absolute;
        left: 10%; right: 10%;
        top: 27px;
        height: 4px;
        border-radius: 4px;
        background: rgba(125, 211, 252, .55);
    }
    .ice-flow-line i {
        display: block;
        width: 0; height: 100%;
        border-radius: 4px;
        background: linear-gradient(90deg, #38bdf8, #22d3ee, #84cc16);
        box-shadow: 0 0 10px rgba(56, 189, 248, .6);
    }
    .ice-flow-dot {
        position: absolute;
        top: 50%; left: 0;
        width: 14px; height: 14px;
        margin: -7px 0 0 -7px;
        border-radius: 50%;
        background: #a3e635;
        box-shadow: 0 0 0 5px rgba(163, 230, 53, .3), 0 0 16px rgba(163, 230, 53, .9);
        opacity: 0;
    }
    .ice-scene.is-active .ice-flow-line i { animation: iceFlowFill 5s linear 1.1s infinite; }
    .ice-scene.is-active .ice-flow-dot { animation: iceFlowDot 5s linear 1.1s infinite; }
    @keyframes iceFlowFill {
        0%   { width: 0; opacity: 1; }
        80%  { width: 100%; opacity: 1; }
        92%  { width: 100%; opacity: 0; }
        100% { width: 0; opacity: 0; }
    }
    @keyframes iceFlowDot {
        0%   { left: 0; opacity: 0; }
        4%   { opacity: 1; }
        80%  { left: 100%; opacity: 1; }
        88%, 100% { left: 100%; opacity: 0; }
    }
    .ice-flow-node { position: relative; z-index: 1; flex: 1; text-align: center; }
    .ice-flow-node span {
        width: 54px; height: 54px;
        margin: 0 auto 8px;
        display: grid;
        place-items: center;
        border-radius: 50%;
        font-size: 1.35rem;
        background: #fff;
        border: 3px solid #bae6fd;
        box-shadow: 0 8px 18px rgba(14, 116, 144, .14);
    }
    .ice-flow-node em {
        font-style: normal;
        font-weight: 800;
        font-size: .9rem;
        color: #0f2a43;
    }
    .ice-scene.is-active .ice-flow-node span { animation: iceFlowNode 5s ease-out calc(1.1s + var(--k, 0) * 1s) infinite; }
    @keyframes iceFlowNode {
        0%   { transform: scale(1); background: #fff; border-color: #bae6fd; box-shadow: 0 8px 18px rgba(14, 116, 144, .14); }
        5%   { transform: scale(1.22); background: linear-gradient(145deg, #0ea5e9, #0369a1); border-color: #fff; box-shadow: 0 0 0 8px rgba(56, 189, 248, .3), 0 14px 24px rgba(3, 105, 161, .35); }
        28%  { transform: scale(1.08); background: linear-gradient(145deg, #0ea5e9, #0369a1); border-color: #fff; box-shadow: 0 0 0 5px rgba(56, 189, 248, .22), 0 10px 20px rgba(3, 105, 161, .3); }
        50%, 100% { transform: scale(1); background: #fff; border-color: #bae6fd; box-shadow: 0 8px 18px rgba(14, 116, 144, .14); }
    }

    @media (max-width: 575.98px) {
        .ice-flow-node span { width: 40px; height: 40px; font-size: 1rem; }
        .ice-flow-line { top: 20px; }
        .ice-flow-node em { font-size: .7rem; }
        .ice-stamp { display: none; }
    }
    @media (prefers-reduced-motion: reduce) {
        .ice-radar, .ice-fx2 span, .ice-checklist-box::after, .ice-stamp,
        .ice-flow-line i, .ice-flow-dot, .ice-flow-node span,
        .ice-scene[data-scene-panel="2"] .ice-modal-badge::after { animation: none !important; }
        .ice-cond-group li::before { transform: none !important; }
        .ice-stamp { opacity: 1; transform: rotate(-12deg); }
        .ice-fx2 { display: none; }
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
    <svg width="0" height="0" style="position:absolute" aria-hidden="true">
        <symbol id="perkSneaker" viewBox="0 0 68 36">
            <path d="M5 26 C4 19 6 11 10 8 C13 6 16 9 20 10 C24 14 28 13 32 9 L36 8 C41 15 49 18 56 19 C62 20 65 23 65 26 Z" style="fill:var(--pk)"/>
            <path d="M4 26 H65 C66 31 62 33 57 33 H11 C6 33 4 31 4 26 Z" fill="#fff" stroke="#0f172a" stroke-width="1.6"/>
            <path d="M5 26 C4 19 6 11 10 8 C13 6 16 9 20 10 C24 14 28 13 32 9 L36 8 C41 15 49 18 56 19 C62 20 65 23 65 26" fill="none" stroke="#0f172a" stroke-width="1.6" stroke-linejoin="round"/>
            <path d="M31 12 L36 17 M35 10 L41 16 M28 14 L33 18" fill="none" stroke="#fff" stroke-width="1.8" stroke-linecap="round"/>
            <path d="M6 18 C13 18 17 21 18 26 M52 18.5 C49 20 48 23 49 26 M18 26 C27 20 38 23 46 19" fill="none" stroke="#fff" stroke-width="1.5" stroke-linecap="round"/>
            <path d="M12 33 V30 M22 33 V30 M32 33 V30 M42 33 V30 M52 33 V30" stroke="#0f172a" stroke-width="1.1"/>
        </symbol>
    </svg>

    <div class="row g-3 mb-4 text-center">
        <?php foreach ($perks as $idx => $perk):
            $isReturnPerk = ($idx === 2);
            $perkTheme = [0 => ['ship', 'nhanh'], 1 => ['real', '100%'], 3 => ['pay', 'linh hoạt']][$idx] ?? null;
        ?>
            <div class="col-6 col-md-3">
                <div class="perks h-100 <?= $isReturnPerk ? 'perk-return-trigger' : 'perk-shoe perk-shoe--' . $perkTheme[0] ?>"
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
                        <?php if ($idx === 0): ?>
                            <svg class="perk-scene" viewBox="0 0 160 46" aria-hidden="true">
                                <path class="pk-speed" d="M50 14 H6" stroke="#f97316" stroke-width="2.4"/>
                                <path class="pk-speed" d="M46 23 H18" stroke="#fb923c" stroke-width="2.4" style="animation-delay:-.25s"/>
                                <path class="pk-speed" d="M50 32 H10" stroke="#fdba74" stroke-width="2.4" style="animation-delay:-.45s"/>
                                <circle class="pk-dust pk-box" cx="55" cy="39" r="3" fill="#fdba74"/>
                                <circle class="pk-dust pk-box" cx="62" cy="40" r="2" fill="#fed7aa" style="animation-delay:-.4s"/>
                                <g class="pk-run pk-box"><use href="#perkSneaker" x="56" y="3" width="70" height="37"/></g>
                                <path class="pk-road" d="M4 44 H156" stroke="#94a3b8" stroke-width="2"/>
                            </svg>
                        <?php elseif ($idx === 1): ?>
                            <svg class="perk-scene" viewBox="0 0 160 46" aria-hidden="true">
                                <use href="#perkSneaker" x="22" y="4" width="72" height="38"/>
                                <path d="M18 11 V3 H27 M89 3 H98 V11 M98 36 V44 H89 M27 44 H18 V36" stroke="#059669" stroke-width="2"/>
                                <g class="pk-beam">
                                    <rect x="21" y="5" width="6" height="37" rx="3" fill="#34d399" opacity=".3"/>
                                    <path d="M24 4 V43" stroke="#10b981" stroke-width="2"/>
                                </g>
                                <circle class="pk-ring pk-box" cx="129" cy="23" r="20" stroke="#10b981" stroke-width="2" stroke-dasharray="4 3.85"/>
                                <circle cx="129" cy="23" r="15" fill="#10b981"/>
                                <path class="pk-check" d="M121 23 L127 29 L138 17" stroke="#fff" stroke-width="3.6"/>
                            </svg>
                        <?php else: ?>
                            <svg class="perk-scene" viewBox="0 0 160 46" aria-hidden="true">
                                <use href="#perkSneaker" x="14" y="6" width="66" height="35"/>
                                <g class="pk-tag">
                                    <path d="M14 14 L10 22" stroke="#475569" stroke-width="1.2"/>
                                    <path d="M5 24 L10 20 L15 24 V36 H5 Z" fill="#facc15" stroke="#0f172a" stroke-width="1.3"/>
                                    <circle cx="10" cy="24.5" r="1.3" fill="#fff"/>
                                </g>
                                <path class="pk-wave" d="M84 18 Q88 23 84 28" stroke="#6366f1" stroke-width="2"/>
                                <path class="pk-wave w2" d="M89 14 Q96 23 89 32" stroke="#6366f1" stroke-width="2"/>
                                <g class="pk-card">
                                    <rect x="103" y="6" width="48" height="31" rx="5" fill="#4f46e5"/>
                                    <path d="M103 14 H151" stroke="#1e1b4b" stroke-width="5" stroke-linecap="butt"/>
                                    <rect x="109" y="23" width="10" height="7" rx="1.5" fill="#fde68a"/>
                                    <path d="M124 30 H144" stroke="#c7d2fe" stroke-width="2"/>
                                </g>
                                <g class="pk-coin pk-box">
                                    <circle cx="148" cy="35" r="9" fill="#fbbf24" stroke="#b45309" stroke-width="1.6"/>
                                    <text x="148" y="39" text-anchor="middle" font-size="11" font-weight="800" fill="#78350f">₫</text>
                                </g>
                            </svg>
                        <?php endif; ?>
                        <b><?= str_replace($perkTheme[1], '<span class="perk-hl">' . $perkTheme[1] . '</span>', $perk[1]) ?></b>
                        <div class="small text-muted"><?= $perk[2] ?></div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <script>
        // Quầng sáng chạy theo chuột trên 3 ô cam kết
        document.querySelectorAll('.perk-shoe').forEach(function (el) {
            el.addEventListener('pointermove', function (e) {
                const r = el.getBoundingClientRect();
                el.style.setProperty('--mx', (e.clientX - r.left) + 'px');
                el.style.setProperty('--my', (e.clientY - r.top) + 'px');
            });
            el.addEventListener('pointerleave', function () {
                el.style.removeProperty('--mx');
                el.style.removeProperty('--my');
            });
        });
    </script>

    <script>
        // Quầng sáng bản vẽ chạy theo chuột trên ô Đổi trả 7 ngày
        (function () {
            var el = document.getElementById('perkReturn7Days');
            if (!el) return;
            el.addEventListener('pointermove', function (e) {
                var r = el.getBoundingClientRect();
                el.style.setProperty('--mx', (e.clientX - r.left) + 'px');
                el.style.setProperty('--my', (e.clientY - r.top) + 'px');
            });
            el.addEventListener('pointerleave', function () {
                el.style.removeProperty('--mx');
                el.style.removeProperty('--my');
            });
        })();
    </script>

    <script>
        // Hiệu ứng "hố đen" v2: bấm Đổi trả 7 ngày -> hút 3 ô nhỏ + banner lớn vào ô này, rồi mở khung.
        // Khi đóng khung -> ô Đổi trả "nhả" tất cả về đúng vị trí cũ. Chỉ dùng transform/opacity để chạy mượt.
        (function () {
            var trigger = document.getElementById('perkReturn7Days');
            if (!trigger) return;

            var hitbox = trigger.querySelector('.perk-return-hitbox');
            var hero = document.getElementById('heroSlider');
            var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

            // Giữ chỗ thanh cuộn để trang không bị giật ngang khi khung bật/tắt cuộn trang
            var st = document.createElement('style');
            st.textContent =
                'html{scrollbar-gutter:stable}' +
                '.bp-pause,.bp-pause::before,.bp-pause::after,.bp-pause *{animation-play-state:paused!important}';
            document.head.appendChild(st);

            var bypass = false, busy = false, sucked = false;
            var anims = [], held = [], modal = null, observer = null;

            function openModal() {
                bypass = true;
                (hitbox || trigger).click();
                bypass = false;
            }
            function center(el) {
                var r = el.getBoundingClientRect();
                return { x: r.left + r.width / 2, y: r.top + r.height / 2 };
            }
            function cancelAll() {
                anims.forEach(function (a) { try { a.cancel(); } catch (_) {} });
                anims = [];
            }

            // Danh sách thứ bị hút: banner lớn trước, rồi 3 ô nhỏ
            function collect() {
                var list = [];
                if (hero) list.push({ el: hero, big: true, col: '#a5f3fc' });
                Array.prototype.forEach.call(document.querySelectorAll('.perk-shoe'), function (c) {
                    list.push({ el: c, big: false, col: getComputedStyle(c).getPropertyValue('--pk').trim() || '#38bdf8' });
                });
                return list;
            }

            function prep(list) {
                trigger.style.zIndex = '5';
                trigger.classList.add('bp-pause');
                list.forEach(function (t) {
                    var el = t.el;
                    if (getComputedStyle(el).position === 'static') { el.style.position = 'relative'; el.dataset.bpPos = '1'; }
                    el.style.zIndex = t.big ? '2' : '3';
                    el.style.willChange = 'transform, opacity';
                    el.style.pointerEvents = 'none';
                    el.classList.add('bp-pause');
                });
                try {
                    var inst = window.bootstrap && hero && window.bootstrap.Carousel.getInstance(hero);
                    if (inst) inst.pause();
                } catch (_) {}
            }
            function unprep(list) {
                trigger.style.zIndex = '';
                trigger.classList.remove('bp-pause');
                list.forEach(function (t) {
                    var el = t.el;
                    el.style.zIndex = '';
                    el.style.willChange = '';
                    el.style.pointerEvents = '';
                    if (el.dataset.bpPos) { el.style.position = ''; delete el.dataset.bpPos; }
                    el.classList.remove('bp-pause');
                });
                try {
                    var inst = window.bootstrap && hero && window.bootstrap.Carousel.getInstance(hero);
                    if (inst) inst.cycle();
                } catch (_) {}
            }

            // Đường đi xoáy: hút vào = tăng tốc dần, nhả ra = bung nhanh rồi giảm tốc êm khi về chỗ
            function frames(c, tc, o, release) {
                var dx = tc.x - c.x, dy = tc.y - c.y;
                var dir = dx < 0 ? 1 : -1, steps = 36, f = [];
                for (var k = 0; k <= steps; k++) {
                    var t = k / steps;
                    var e = release ? Math.pow(1 - t, 2.2) : Math.pow(t, 2.2);
                    if (o.genie) {
                        var gsx = 1 - 0.97 * Math.pow(e, 0.6);
                        var gsy = 1 - 0.97 * e;
                        var gop;
                        if (release) {
                            gsy += 0.03 * Math.sin(Math.PI * (1 - e)) * (1 - e);
                            gop = Math.min(1, (1 - e) * 5);
                        } else {
                            gop = e < 0.85 ? 1 : Math.max(0, 1 - (e - 0.85) / 0.15);
                        }
                        f.push({
                            offset: t,
                            transform: 'translate3d(' + (dx * e).toFixed(1) + 'px,' + (dy * e).toFixed(1) + 'px,0) scale(' + gsx.toFixed(3) + ',' + gsy.toFixed(3) + ')',
                            opacity: gop
                        });
                        continue;
                    }
                    var sw = Math.sin(Math.PI * e) * o.swirl * dir;
                    var x = dx * e - dy * sw, y = dy * e + dx * sw;
                    var rot = dir * o.rot * e;
                    var sc = 1 - 0.97 * e;
                    var op;
                    if (release) {
                        sc += 0.05 * Math.sin(Math.PI * (1 - e)) * (1 - e);
                        op = Math.min(1, (1 - e) * 5);
                    } else {
                        op = e < 0.8 ? 1 : Math.max(0, 1 - (e - 0.8) / 0.2);
                    }
                    f.push({
                        offset: t,
                        transform: 'translate3d(' + x.toFixed(1) + 'px,' + y.toFixed(1) + 'px,0) rotate(' + rot.toFixed(1) + 'deg) scale(' + sc.toFixed(3) + ')',
                        opacity: op
                    });
                }
                return f;
            }

            function opts(t, i, release) {
                if (t.big) {
                    return release
                        ? { genie: true, dur: 1000, delay: 380 }
                        : { genie: true, dur: 1000, delay: 0 };
                }
                var n = i - (hero ? 1 : 0);
                return release
                    ? { rot: 460, swirl: 0.34, dur: 780, delay: 100 + n * 80 }
                    : { rot: 460, swirl: 0.34, dur: 820, delay: 140 + n * 90 };
            }

            // Hạt sáng bay vào / bay ra từ tâm ô Đổi trả
            function burst(list, tc, release) {
                var cv = document.createElement('canvas');
                cv.style.cssText = 'position:fixed;left:0;top:0;width:100%;height:100%;pointer-events:none;z-index:1500';
                var dpr = Math.min(window.devicePixelRatio || 1, 1.75);
                var W = window.innerWidth, H = window.innerHeight;
                cv.width = W * dpr; cv.height = H * dpr;
                document.body.appendChild(cv);
                var ctx = cv.getContext('2d');
                if (!ctx) { cv.remove(); return; }
                ctx.scale(dpr, dpr);

                var ps = [], maxEnd = 0;
                list.forEach(function (t, i) {
                    var r = t.el.getBoundingClientRect();
                    var o = opts(t, i, release);
                    var cnt = t.big ? 26 : 32;
                    for (var k = 0; k < cnt; k++) {
                        var p = {
                            x0: r.left + Math.random() * r.width,
                            y0: r.top + (t.big ? r.height * (0.55 + Math.random() * 0.45) : Math.random() * r.height),
                            delay: o.delay + Math.random() * 200,
                            dur: 450 + Math.random() * 260,
                            amp: (t.big ? 0.05 + Math.random() * 0.12 : 0.15 + Math.random() * 0.45) * (Math.random() < 0.5 ? -1 : 1),
                            col: t.col,
                            w: 1 + Math.random() * 1.6
                        };
                        maxEnd = Math.max(maxEnd, p.delay + p.dur);
                        ps.push(p);
                    }
                });
                maxEnd += 60;

                function at(p, e) {
                    var dx = tc.x - p.x0, dy = tc.y - p.y0;
                    var sw = Math.sin(Math.PI * e) * p.amp;
                    return { x: p.x0 + dx * e - dy * sw, y: p.y0 + dy * e + dx * sw };
                }

                var t0 = performance.now();
                (function frame(now) {
                    var el = now - t0;
                    ctx.clearRect(0, 0, W, H);
                    ctx.globalCompositeOperation = 'lighter';

                    var g = release ? Math.max(0, 1 - el / maxEnd) : Math.min(1, el / maxEnd);
                    var rad = 26 + 110 * g;
                    var grad = ctx.createRadialGradient(tc.x, tc.y, 0, tc.x, tc.y, rad);
                    grad.addColorStop(0, 'rgba(186,230,253,' + (0.5 * g).toFixed(3) + ')');
                    grad.addColorStop(1, 'rgba(56,189,248,0)');
                    ctx.fillStyle = grad;
                    ctx.beginPath(); ctx.arc(tc.x, tc.y, rad, 0, Math.PI * 2); ctx.fill();

                    ctx.lineCap = 'round';
                    for (var i = 0; i < ps.length; i++) {
                        var p = ps[i];
                        var tt = (el - p.delay) / p.dur;
                        if (tt <= 0 || tt >= 1) continue;
                        var e = release ? (1 - tt) * (1 - tt) : tt * tt;
                        var head = at(p, e);
                        var tail = at(p, release ? Math.min(1, e + 0.16) : Math.max(0, e - 0.16));
                        ctx.globalAlpha = release ? Math.min(1, tt * 6) * (1 - tt * tt * 0.9) : Math.min(1, tt * 3) * (1 - tt * 0.35);
                        ctx.strokeStyle = p.col;
                        ctx.lineWidth = p.w;
                        ctx.beginPath(); ctx.moveTo(tail.x, tail.y); ctx.lineTo(head.x, head.y); ctx.stroke();
                        ctx.fillStyle = '#ffffff';
                        ctx.beginPath(); ctx.arc(head.x, head.y, p.w * 0.8, 0, Math.PI * 2); ctx.fill();
                    }
                    ctx.globalAlpha = 1;

                    if (el < maxEnd) requestAnimationFrame(frame); else cv.remove();
                })(t0);
            }

            function shockwave(tc, color, delay) {
                var ring = document.createElement('div');
                ring.style.cssText = 'position:fixed;z-index:1500;pointer-events:none;border-radius:50%;width:44px;height:44px;opacity:0;will-change:transform,opacity;'
                    + 'left:' + (tc.x - 22) + 'px;top:' + (tc.y - 22) + 'px;border:2px solid ' + color + ';box-shadow:0 0 18px ' + color;
                document.body.appendChild(ring);
                var a = ring.animate([
                    { transform: 'scale(.3)', opacity: 0.95 },
                    { transform: 'scale(9)', opacity: 0 }
                ], { duration: 760, delay: delay, easing: 'cubic-bezier(.16,1,.3,1)', fill: 'both' });
                a.onfinish = function () { ring.remove(); };
            }

            // ---------- LỐC XOÁY quanh ô Đổi trả ----------
            function spiral(arms, r0, r1, turns, colors) {
                var c = 230, out = '<svg viewBox="0 0 460 460" width="460" height="460" style="position:absolute;left:0;top:0;overflow:visible" fill="none" stroke-linecap="round">';
                for (var a = 0; a < arms; a++) {
                    for (var j = 0; j < 4; j++) {
                        var d = '';
                        for (var i = 0; i <= 18; i++) {
                            var u = (j * 18 + i) / 72;
                            var th = a * 2 * Math.PI / arms + u * turns * 2 * Math.PI;
                            var r = r0 * Math.pow(r1 / r0, u);
                            d += (i ? 'L' : 'M') + (c + r * Math.cos(th)).toFixed(1) + ' ' + (c + r * Math.sin(th)).toFixed(1);
                        }
                        out += '<path d="' + d + '" stroke="' + colors[a % colors.length] + '" stroke-width="' + (2.8 - j * 0.6).toFixed(1) + '" opacity="' + (0.95 - j * 0.24).toFixed(2) + '"/>';
                    }
                }
                return out + '</svg>';
            }

            function vortex(tc, release) {
                var box = document.createElement('div');
                box.style.cssText = 'position:fixed;z-index:1400;pointer-events:none;width:460px;height:460px;opacity:0;will-change:transform,opacity;'
                    + 'left:' + (tc.x - 230) + 'px;top:' + (tc.y - 230) + 'px';
                var layer = 'position:absolute;left:0;top:0;width:460px;height:460px;will-change:transform;';
                var html = '<div style="position:absolute;inset:0;border-radius:50%;background:radial-gradient(circle,rgba(14,165,233,0) 0,rgba(14,165,233,0) 14%,rgba(56,189,248,.22) 36%,rgba(56,189,248,0) 70%)"></div>'
                    + '<div class="vA" style="' + layer + '">' + spiral(5, 46, 214, 1.1, ['#38bdf8', '#e0f2fe', '#f472b6', '#7dd3fc', '#ffffff']) + '</div>'
                    + '<div class="vB" style="' + layer + '">' + spiral(4, 40, 150, 0.9, ['#bae6fd', '#38bdf8', '#fb923c', '#ffffff']) + '</div>';
                for (var i = 0; i < 3; i++) {
                    html += '<div class="vR" style="position:absolute;left:30px;top:30px;width:400px;height:400px;border-radius:50%;opacity:0;will-change:transform,opacity;'
                        + 'border:2px solid rgba(125,211,252,.75);box-shadow:0 0 14px rgba(56,189,248,.5)"></div>';
                }
                box.innerHTML = html;
                document.body.appendChild(box);

                var A = box.querySelector('.vA'), B = box.querySelector('.vB');
                var rings = box.querySelectorAll('.vR');
                var life;

                if (!release) {
                    life = 1500;
                    box.animate([
                        { opacity: 0, transform: 'scale(.45)' },
                        { opacity: 1, transform: 'scale(1)', offset: .35 },
                        { opacity: 1, transform: 'scale(1)', offset: .77 },
                        { opacity: 0, transform: 'scale(.15)' }
                    ], { duration: life, easing: 'cubic-bezier(.3,0,.5,1)', fill: 'both' });
                    A.animate([{ transform: 'rotate(0deg)' }, { transform: 'rotate(1260deg)' }], { duration: life, easing: 'cubic-bezier(.4,0,.8,.6)', fill: 'both' });
                    B.animate([{ transform: 'rotate(0deg)' }, { transform: 'rotate(1900deg)' }], { duration: life, easing: 'cubic-bezier(.4,0,.8,.6)', fill: 'both' });
                    Array.prototype.forEach.call(rings, function (r, i) {
                        r.animate([
                            { opacity: 0, transform: 'scale(1.15)' },
                            { opacity: .85, transform: 'scale(.8)', offset: .3 },
                            { opacity: 0, transform: 'scale(.18)' }
                        ], { duration: 750, delay: i * 200, iterations: 2, easing: 'cubic-bezier(.4,0,.6,1)', fill: 'both' });
                    });
                } else {
                    life = 1000;
                    box.animate([
                        { opacity: 0, transform: 'scale(.2)' },
                        { opacity: 1, transform: 'scale(.9)', offset: .25 },
                        { opacity: 0, transform: 'scale(1.35)' }
                    ], { duration: life, easing: 'cubic-bezier(.16,1,.3,1)', fill: 'both' });
                    A.animate([{ transform: 'rotate(0deg)' }, { transform: 'rotate(-900deg)' }], { duration: life, easing: 'cubic-bezier(.1,.6,.3,1)', fill: 'both' });
                    B.animate([{ transform: 'rotate(0deg)' }, { transform: 'rotate(-1400deg)' }], { duration: life, easing: 'cubic-bezier(.1,.6,.3,1)', fill: 'both' });
                    Array.prototype.forEach.call(rings, function (r, i) {
                        r.animate([
                            { opacity: .85, transform: 'scale(.25)' },
                            { opacity: 0, transform: 'scale(1.25)' }
                        ], { duration: 700, delay: 80 + i * 130, easing: 'cubic-bezier(.16,1,.3,1)', fill: 'both' });
                    });
                }
                setTimeout(function () { box.remove(); }, life + 100);
            }

            // ---------- HÚT VÀO ----------
            function suck() {
                var list = collect();
                var tc = center(trigger);
                prep(list);
                held = list;

                anims.push(trigger.animate([
                    { transform: 'scale(1)', boxShadow: '0 0 0 0 rgba(56,189,248,0)' },
                    { transform: 'scale(.975)', boxShadow: '0 0 46px 12px rgba(56,189,248,.55)' }
                ], { duration: 1100, easing: 'cubic-bezier(.5,0,.75,0)', fill: 'forwards' }));

                list.forEach(function (t, i) {
                    var o = opts(t, i, false);
                    anims.push(t.el.animate(frames(center(t.el), tc, o, false), {
                        duration: o.dur, delay: o.delay, easing: 'linear', fill: 'both'
                    }));
                });
                burst(list, tc, false);
                vortex(tc, false);

                // Hút xong: ô Đổi trả giãn nở + sóng xung kích, rồi mới mở khung (đợi 2 khung hình cho nhẹ)
                setTimeout(function () {
                    anims.push(trigger.animate([
                        { transform: 'scale(.975)', boxShadow: '0 0 46px 12px rgba(56,189,248,.55)' },
                        { transform: 'scale(1.1)', boxShadow: '0 0 70px 26px rgba(125,211,252,.7)', offset: .35 },
                        { transform: 'scale(.99)', boxShadow: '0 0 30px 8px rgba(56,189,248,.35)', offset: .7 },
                        { transform: 'scale(1)', boxShadow: '0 0 0 0 rgba(56,189,248,0)' }
                    ], { duration: 560, easing: 'cubic-bezier(.22,1,.36,1)', fill: 'forwards' }));
                    shockwave(tc, 'rgba(56,189,248,.9)', 0);
                    shockwave(tc, 'rgba(244,114,182,.8)', 110);

                    requestAnimationFrame(function () {
                        requestAnimationFrame(function () {
                            openModal();
                            sucked = true;
                            busy = false;
                            // Phòng khi khung không mở được thì trả mọi thứ về chỗ cũ
                            setTimeout(function () {
                                if (sucked && modal && !modal.classList.contains('is-open')) release();
                            }, 800);
                        });
                    });
                }, 1160);
            }

            // ---------- NHẢ RA ----------
            function release() {
                if (!sucked) return;
                sucked = false;
                busy = true;

                cancelAll();                       // về vị trí gốc để đo chính xác
                var list = held;
                var tc = center(trigger);
                trigger.style.zIndex = '5';

                list.forEach(function (t, i) {
                    var o = opts(t, i, true);
                    anims.push(t.el.animate(frames(center(t.el), tc, o, true), {
                        duration: o.dur, delay: o.delay, easing: 'linear', fill: 'both'
                    }));
                });
                burst(list, tc, true);
                vortex(tc, true);

                // Ô Đổi trả hít vào rồi bung ra
                anims.push(trigger.animate([
                    { transform: 'scale(1)', boxShadow: '0 0 0 0 rgba(56,189,248,0)' },
                    { transform: 'scale(.93)', boxShadow: '0 0 34px 8px rgba(56,189,248,.5)', offset: .2 },
                    { transform: 'scale(1.1)', boxShadow: '0 0 70px 26px rgba(125,211,252,.7)', offset: .42 },
                    { transform: 'scale(1)', boxShadow: '0 0 0 0 rgba(56,189,248,0)' }
                ], { duration: 640, easing: 'cubic-bezier(.22,1,.36,1)', fill: 'forwards' }));
                shockwave(tc, 'rgba(56,189,248,.9)', 140);
                shockwave(tc, 'rgba(244,114,182,.8)', 250);

                setTimeout(function () {
                    cancelAll();
                    unprep(list);
                    held = [];
                    busy = false;
                }, 1450);
            }

            function watchModal() {
                modal = document.getElementById('return7DaysModal');
                if (!modal || observer) return;
                observer = new MutationObserver(function () {
                    if (sucked && !modal.classList.contains('is-open')) release();
                });
                observer.observe(modal, { attributes: true, attributeFilter: ['class'] });
            }

            function start(e) {
                if (bypass || reduce) return;
                e.preventDefault();
                e.stopImmediatePropagation();
                if (busy || sucked) return;
                busy = true;
                watchModal();
                suck();
            }

            trigger.addEventListener('click', start, true);
            trigger.addEventListener('keydown', function (e) {
                if (e.key === 'Enter' || e.key === ' ') start(e);
            }, true);
        })();
    </script>

    <?php
    // Dữ liệu hiển thị "hành trình 7 ngày" trong khung Đổi trả (dùng cho cảnh 01 và 03)
    $dtTotal = 7;
    $dtOk    = !empty($returnCheck['eligible']);
    $dtLeft  = $dtOk ? max(1, min($dtTotal, (int)$returnCheck['days_left'])) : 0;
    $dtUsed  = $dtOk ? $dtTotal - $dtLeft : $dtTotal;
    $dtState = function ($i) use ($dtOk, $dtUsed) {
        if (!$dtOk) return 'is-off';
        if ($i <= $dtUsed) return 'is-used';
        if ($i == $dtUsed + 1) return 'is-now';
        return 'is-left';
    };
    ?>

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
                            <!-- Bệ xoay + quầng sáng phía sau đôi giày -->
                            <div class="ice-orbit-wrap" aria-hidden="true">
                                <div class="ice-orbit"></div>
                                <div class="ice-orbit o2"></div>
                            </div>

                            <model-viewer
                                id="shoeReturnModel3D"
                                class="ice-shoe-viewer"
                                src="assets/nike_air_mag/nike_air_mag.glb"
                                alt="Mô hình giày Nike Air Mag 3D tương tác"
                                camera-controls
                                disable-zoom
                                auto-rotate
                                auto-rotate-delay="0"
                                rotation-per-second="24deg"
                                camera-orbit="0deg 78deg 108%"
                                camera-target="auto auto auto"
                                min-camera-orbit="auto auto 92%"
                                max-camera-orbit="auto auto 150%"
                                field-of-view="40deg"
                                shadow-intensity="0"
                                exposure="1.05"
                                interaction-prompt="none">
                            </model-viewer>
                        </div>

                        <div class="ice-hero-content">
                            <div class="ice-hero-word ice-stagger"><span class="ice-hero-seven">7</span> <span class="ice-hero-days">DAYS</span> <span class="ice-care-anchor"><span class="ice-care-tag" aria-hidden="true">
                                    <svg viewBox="0 0 60 110">
                                        <!-- dây quấn quanh nét cong dưới của chữ C: nửa sau mờ, nửa trước rõ -->
                                        <path d="M30 -2 C39 -2 39 26 30 26" fill="none" stroke="#334155" stroke-width="2" stroke-linecap="round" stroke-dasharray="3 3" opacity=".55"/>
                                        <path d="M30 -2 C21 -2 21 26 30 26" fill="none" stroke="#334155" stroke-width="2.4" stroke-linecap="round"/>
                                        <!-- thân tag -->
                                        <path d="M18 46 H42 L50 56 V100 Q50 106 44 106 H16 Q10 106 10 100 V56 Z" fill="#facc15" stroke="#0f172a" stroke-width="2.4" stroke-linejoin="round"/>
                                        <circle cx="30" cy="56" r="3.6" fill="#ffffff" stroke="#0f172a" stroke-width="1.8"/>
                                        <!-- dây luồn qua lỗ tag + nút thắt -->
                                        <path d="M30 26 V56" fill="none" stroke="#334155" stroke-width="2.2" stroke-linecap="round"/>
                                        <circle cx="30" cy="26" r="2.6" fill="#334155"/>
                                        <text x="30" y="82" text-anchor="middle" font-size="19" font-weight="900" fill="#0f172a" font-family="Inter, Arial, sans-serif">7D</text>
                                        <text x="30" y="96" text-anchor="middle" font-size="8.5" font-weight="800" letter-spacing="1" fill="#0f172a" font-family="Inter, Arial, sans-serif">SHOE</text>
                                    </svg>
                                </span></span><span class="ice-hero-care">CARE</span></div>
                            <div class="ice-modal-meta ice-stagger">
                                <div id="return7DaysBadge" class="ice-modal-badge"></div>
                                <span id="return7DaysPill" class="ice-days-pill d-none"></span>
                            </div>
                            <h5 id="return7DaysTitle" class="ice-modal-title ice-stagger"></h5>
                            <p id="return7DaysDesc" class="ice-modal-desc ice-stagger"></p>

                            <!-- Hành trình 7 ngày: đã qua / hôm nay / còn lại -->
                            <div class="ice-daytrack ice-stagger">
                                <div class="ice-daytrack-head">
                                    <span>Hành trình 7 ngày</span>
                                    <b><?= $dtOk ? 'Còn ' . $dtLeft . '/7 ngày' : 'Chưa có đơn trong hạn' ?></b>
                                </div>
                                <div class="ice-daytrack-dots">
                                    <?php for ($d = 1; $d <= $dtTotal; $d++): ?>
                                        <div class="ice-day-dot <?= $dtState($d) ?>">
                                            <i><?= $d ?></i>
                                            <span><?= $d == 1 ? 'Nhận' : ($d == $dtTotal ? 'Hạn' : 'Ngày ' . $d) ?></span>
                                        </div>
                                    <?php endfor; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Cảnh 1: Hành trình 4 mốc quyền lợi nối liền nhau + Bản vẽ lưới thước đo form giày dày và sắc nét -->
                <div class="ice-scene" data-scene-panel="1">
                    <div class="ice-benefits-blueprint" aria-hidden="true">
                        <svg class="ice-blueprint-svg" viewBox="0 0 1920 1080" preserveAspectRatio="xMidYMid slice" fill="none" stroke="#0284c7" stroke-linecap="round" stroke-linejoin="round">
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

                            <line x1="240" y1="145" x2="1640" y2="145" stroke-width="1.6" opacity="0.92"/>
                            <path d="M240 133 L240 157 M380 138 L380 152 M520 135 L520 155 M660 138 L660 152 M800 135 L800 155 M940 138 L940 152 M1080 135 L1080 155 M1220 138 L1220 152 M1360 135 L1360 155 M1500 138 L1500 152 M1640 133 L1640 157" stroke-width="1.4" opacity="0.95"/>

                            <line x1="240" y1="915" x2="1640" y2="915" stroke-width="1.6" opacity="0.92"/>
                            <path d="M240 903 L240 927 M380 908 L380 922 M520 905 L520 925 M660 908 L660 922 M800 905 L800 925 M940 908 L940 922 M1080 905 L1080 925 M1220 908 L1220 922 M1360 905 L1360 925 M1500 908 L1500 922 M1640 903 L1640 927" stroke-width="1.4" opacity="0.95"/>

                            <rect x="240" y="295" width="1400" height="475" rx="30" stroke-width="1.4" stroke-dasharray="18 8 3 8" opacity="0.72"/>
                            <line x1="180" y1="535" x2="1700" y2="535" stroke-width="1.2" stroke-dasharray="14 7 2 7" opacity="0.78"/>

                            <g transform="translate(85, 365)" opacity="0.95">
                                <path d="M0 320 A160 160 0 0 1 0 0" stroke-width="1.65"/>
                                <path d="M0 272 A112 112 0 0 1 0 48" stroke-width="1.2" stroke-dasharray="8 6"/>
                                <line x1="0" y1="160" x2="128" y2="32" stroke-width="1.2" stroke-dasharray="7 5"/>
                                <line x1="0" y1="160" x2="145" y2="160" stroke-width="1.25" stroke-dasharray="7 5"/>
                                <line x1="0" y1="160" x2="128" y2="288" stroke-width="1.2" stroke-dasharray="7 5"/>
                                <circle cx="0" cy="160" r="6" stroke-width="1.4"/>
                            </g>

                            <g transform="translate(1735, 365)" opacity="0.95">
                                <path d="M95 0 A160 160 0 0 1 95 320" stroke-width="1.65"/>
                                <path d="M95 48 A112 112 0 0 1 95 272" stroke-width="1.2" stroke-dasharray="8 6"/>
                                <line x1="95" y1="160" x2="-33" y2="32" stroke-width="1.2" stroke-dasharray="7 5"/>
                                <line x1="95" y1="160" x2="-50" y2="160" stroke-width="1.25" stroke-dasharray="7 5"/>
                                <line x1="95" y1="160" x2="-33" y2="288" stroke-width="1.2" stroke-dasharray="7 5"/>
                                <circle cx="95" cy="160" r="6" stroke-width="1.4"/>
                            </g>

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
                            <span class="ice-step-node" aria-hidden="true">
                                <svg viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="17" rx="3"/><path d="M8 2v4M16 2v4M3 10h18"/><path d="m9 15 2 2 4-4"/></svg>
                            </span>
                            <span class="ice-card-tag">Mốc 01</span>
                            <h6>Trong 7 ngày</h6>
                            <p>Tính từ thời điểm đơn hàng được xác nhận Đã giao.</p>
                        </div>
                        <div class="ice-showcase-card">
                            <span class="ice-step-node" aria-hidden="true">
                                <svg viewBox="0 0 24 24"><path d="M3 17 17 3l4 4L7 21z"/><path d="m7 13 2 2M10 10l2 2M13 7l2 2"/></svg>
                            </span>
                            <span class="ice-card-tag">Mốc 02</span>
                            <h6>Đổi size vừa chân</h6>
                            <p>Hỗ trợ đổi size khi đi chật hoặc rộng theo chính sách shop.</p>
                        </div>
                        <div class="ice-showcase-card">
                            <span class="ice-step-node" aria-hidden="true">
                                <svg viewBox="0 0 24 24"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5"/><path d="m9 15 2 2 4-4"/></svg>
                            </span>
                            <span class="ice-card-tag">Mốc 03</span>
                            <h6>Hoàn trả minh bạch</h6>
                            <p>Gửi yêu cầu trực tiếp trên đơn hàng và theo dõi duyệt rõ ràng.</p>
                        </div>
                        <div class="ice-showcase-card">
                            <span class="ice-step-node" aria-hidden="true">
                                <svg viewBox="0 0 24 24"><path d="M21 8 12 3 3 8v8l9 5 9-5z"/><path d="m3 8 9 5 9-5M12 13v8"/></svg>
                            </span>
                            <span class="ice-card-tag">Mốc 04</span>
                            <h6>Giữ nguyên vẹn</h6>
                            <p>Sản phẩm còn hộp, tem mác và chưa qua sử dụng ngoài trời.</p>
                        </div>
                    </div>
                    <div class="ice-benefit-strip ice-stagger">
                        <span>Đổi size miễn phí</span>
                        <span>Hoàn tiền minh bạch</span>
                        <span>Theo dõi duyệt ngay trên đơn</span>
                    </div>
                </div>

                <!-- Cảnh 2: ĐIỀU KIỆN ÁP DỤNG chia 2 cột Được / Chưa áp dụng + thẻ 3 bước thực hiện + Bản vẽ vòng cung tâm kiểm tra & mặt cắt đệm -->
                <div class="ice-scene" data-scene-panel="2">
                    <div class="ice-terms-blueprint" aria-hidden="true">
                        <div class="ice-radar-wrap"><div class="ice-radar"></div></div>
                        <svg class="ice-blueprint-svg" viewBox="0 0 1920 1080" preserveAspectRatio="xMidYMid slice" fill="none" stroke="#0369a1" stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="960" cy="540" r="390" stroke-width="1" stroke-dasharray="14 9" opacity="0.45"/>
                            <circle cx="960" cy="540" r="275" stroke-width="1.1" opacity="0.52"/>
                            <circle cx="960" cy="540" r="155" stroke-width="0.95" stroke-dasharray="7 6" opacity="0.48"/>
                            <line x1="480" y1="540" x2="1440" y2="540" stroke-width="1" stroke-dasharray="16 8 3 8" opacity="0.55"/>
                            <line x1="960" y1="110" x2="960" y2="970" stroke-width="1" stroke-dasharray="16 8 3 8" opacity="0.55"/>

                            <line x1="650" y1="230" x2="1270" y2="850" stroke-width="0.85" stroke-dasharray="8 8" opacity="0.42"/>
                            <line x1="1270" y1="230" x2="650" y2="850" stroke-width="0.85" stroke-dasharray="8 8" opacity="0.42"/>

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
                            <div class="ice-cond-group is-yes">
                                <div class="ice-cond-head">
                                    <span class="ice-cond-ico"><svg viewBox="0 0 24 24"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg></span>
                                    <span>Được áp dụng</span>
                                </div>
                                <ul>
                                    <li>Đơn hàng có trạng thái <strong>Đã giao</strong>.</li>
                                    <li>Gửi yêu cầu trong vòng <strong>7 ngày</strong> kể từ khi Đã giao.</li>
                                </ul>
                            </div>
                            <div class="ice-cond-group is-no">
                                <div class="ice-cond-head">
                                    <span class="ice-cond-ico"><svg viewBox="0 0 24 24"><path d="M6 6l12 12M18 6 6 18"/></svg></span>
                                    <span>Chưa áp dụng</span>
                                </div>
                                <ul>
                                    <li>Đơn đang <strong>chờ xác nhận</strong>, <strong>đã xác nhận</strong> hoặc <strong>đang giao</strong>.</li>
                                    <li>Đơn đã <strong>quá 7 ngày</strong> kể từ khi Đã giao.</li>
                                </ul>
                            </div>
                        </div>
                        <div class="ice-float-card">
                            <div class="ice-float-top">
                                <span class="ice-float-badge">07 DAYS CARE</span>
                                <span class="small fw-bold text-muted">SHOE SHOP</span>
                            </div>
                            <div>
                                <div class="fw-bold text-dark">Hỗ trợ đổi size &amp; hoàn trả</div>
                                <div class="small text-muted mt-1">Áp dụng đơn Đã giao trong 7 ngày</div>
                            </div>
                            <div class="ice-seg-bar" aria-hidden="true">
                                <?php for ($d = 1; $d <= $dtTotal; $d++): ?>
                                    <span class="<?= $dtState($d) ?>"></span>
                                <?php endfor; ?>
                            </div>
                            <ol class="ice-steps">
                                <li><b>1</b><span>Mở mục <strong>Đơn hàng</strong> của bạn</span></li>
                                <li><b>2</b><span>Chọn đơn đã <strong>Đã giao</strong> còn hạn</span></li>
                                <li><b>3</b><span>Bấm <strong>Đổi trả ngay</strong> để gửi yêu cầu</span></li>
                            </ol>
                            <div class="ice-stamp" aria-hidden="true"><b>ĐÃ KIỂM TRA</b><span>7 DAYS CARE</span></div>
                            <span id="return7DaysCardTag" class="ice-float-price">7 NGÀY</span>
                        </div>
                    </div>
                    <div class="ice-flow ice-stagger" aria-hidden="true">
                        <div class="ice-flow-line"><i></i><b class="ice-flow-dot"></b></div>
                        <div class="ice-flow-node" style="--k:0"><span>📦</span><em>Nhận hàng</em></div>
                        <div class="ice-flow-node" style="--k:1"><span>🔍</span><em>Kiểm tra giày</em></div>
                        <div class="ice-flow-node" style="--k:2"><span>📝</span><em>Gửi yêu cầu</em></div>
                        <div class="ice-flow-node" style="--k:3"><span>✅</span><em>Cửa hàng duyệt</em></div>
                        <div class="ice-flow-node" style="--k:4"><span>🔁</span><em>Đổi / hoàn tiền</em></div>
                    </div>
                    <div class="ice-fx2" aria-hidden="true">
                        <span style="--x:6.9%;--y:80.9%;--s:5px;--c:#f472b6;--d:5.1s;--dl:4.1s;--dx:-11px"></span>
                        <span style="--x:2.6%;--y:64.2%;--s:5px;--c:#22d3ee;--d:3.9s;--dl:1.0s;--dx:16px"></span>
                        <span style="--x:10.7%;--y:90.5%;--s:5px;--c:#22d3ee;--d:5.8s;--dl:1.3s;--dx:-15px"></span>
                        <span style="--x:52.5%;--y:41.2%;--s:10px;--c:#22d3ee;--d:5.3s;--dl:1.7s;--dx:11px"></span>
                        <span style="--x:88.5%;--y:72.2%;--s:8px;--c:#f472b6;--d:4.8s;--dl:4.2s;--dx:-1px"></span>
                        <span style="--x:6.5%;--y:35.1%;--s:7px;--c:#22d3ee;--d:4.9s;--dl:1.5s;--dx:4px"></span>
                        <span style="--x:94.7%;--y:40.2%;--s:7px;--c:#a3e635;--d:6.0s;--dl:1.9s;--dx:18px"></span>
                        <span style="--x:88.4%;--y:51.1%;--s:7px;--c:#22d3ee;--d:4.9s;--dl:3.6s;--dx:-20px"></span>
                        <span style="--x:47.5%;--y:34.0%;--s:7px;--c:#818cf8;--d:5.1s;--dl:3.1s;--dx:4px"></span>
                        <span style="--x:6.3%;--y:88.3%;--s:7px;--c:#a3e635;--d:5.2s;--dl:2.2s;--dx:-11px"></span>
                        <span style="--x:81.9%;--y:86.8%;--s:8px;--c:#38bdf8;--d:4.0s;--dl:1.8s;--dx:-7px"></span>
                        <span style="--x:92.3%;--y:73.8%;--s:7px;--c:#818cf8;--d:5.9s;--dl:4.3s;--dx:-15px"></span>
                        <span style="--x:3.2%;--y:60.1%;--s:10px;--c:#a3e635;--d:4.3s;--dl:0.0s;--dx:2px"></span>
                        <span style="--x:10.0%;--y:72.8%;--s:10px;--c:#22d3ee;--d:5.3s;--dl:3.3s;--dx:5px"></span>
                        <span style="--x:70.7%;--y:54.3%;--s:8px;--c:#fb923c;--d:3.9s;--dl:2.9s;--dx:-21px"></span>
                        <span style="--x:4.9%;--y:51.1%;--s:5px;--c:#38bdf8;--d:3.6s;--dl:0.7s;--dx:-18px"></span>
                        <span style="--x:16.2%;--y:68.1%;--s:6px;--c:#818cf8;--d:4.3s;--dl:1.6s;--dx:-1px"></span>
                        <span style="--x:81.7%;--y:59.8%;--s:7px;--c:#38bdf8;--d:4.0s;--dl:3.4s;--dx:23px"></span>
                    </div>
                </div>
            </div>

            <div id="return7DaysWave" class="ice-return-wave" aria-hidden="true">
                <div class="rw-orb">
                    <svg class="rw-ring" viewBox="0 0 120 120" aria-hidden="true">
                        <defs>
                            <linearGradient id="rwGrad" x1="0" y1="0" x2="1" y2="1">
                                <stop offset="0" stop-color="#38bdf8"/>
                                <stop offset=".6" stop-color="#22d3ee"/>
                                <stop offset="1" stop-color="#84cc16"/>
                            </linearGradient>
                        </defs>
                        <circle class="rw-track" cx="60" cy="60" r="52"/>
                        <circle class="rw-prog" cx="60" cy="60" r="52"/>
                    </svg>
                    <svg class="rw-shoe" viewBox="0 0 68 36" aria-hidden="true">
                        <path d="M5 26 C4 19 6 11 10 8 C13 6 16 9 20 10 C24 14 28 13 32 9 L36 8 C41 15 49 18 56 19 C62 20 65 23 65 26 Z" fill="#0ea5e9"/>
                        <path d="M4 26 H65 C66 31 62 33 57 33 H11 C6 33 4 31 4 26 Z" fill="#fff" stroke="#0f172a" stroke-width="1.6"/>
                        <path d="M5 26 C4 19 6 11 10 8 C13 6 16 9 20 10 C24 14 28 13 32 9 L36 8 C41 15 49 18 56 19 C62 20 65 23 65 26" fill="none" stroke="#0f172a" stroke-width="1.6" stroke-linejoin="round"/>
                        <path d="M31 12 L36 17 M35 10 L41 16 M28 14 L33 18" fill="none" stroke="#fff" stroke-width="1.8" stroke-linecap="round"/>
                    </svg>
                </div>
                <span class="ice-return-wave-pill">Đang mở mục đổi trả...</span>
                <ul class="rw-steps">
                    <li>Kiểm tra đơn hàng <b id="rwOrder"></b></li>
                    <li>Xác nhận còn hạn <b id="rwDays"></b></li>
                    <li>Mở biểu mẫu đổi trả</li>
                </ul>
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
        const INITIAL_ORBIT = '0deg 78deg 108%';
        const INITIAL_TARGET = 'auto auto auto';
        const INITIAL_YAW_DEG = -8; // góc bắt đầu của đôi giày (số âm: mũi giày lệch trái, số dương: lệch phải)

        let activeScene = 0;
        let wheelLock   = false;
        let populated   = false;
        let navigating  = false;
        let pointerDragging3D = false;

        let savedOrbit = INITIAL_ORBIT;
        let savedTarget = INITIAL_TARGET;
        let lastDownTime = 0;
        let lockUntil = 0;
        let holdTimer = null;
        let rotateStartTimer = null;

        function applyPose(orbitStr, targetStr) {
            if (!model3D) return;
            try {
                if (orbitStr) model3D.cameraOrbit = orbitStr;
                if (targetStr) model3D.cameraTarget = targetStr;
                if (typeof model3D.jumpCameraToGoal === 'function') {
                    model3D.jumpCameraToGoal();
                }
            } catch (_) {}
        }

        // Khung 3D cao hơn trước nên lùi camera đúng tỉ lệ đó, giày giữ nguyên kích thước
        function heroOrbit() {
            const base = model3D && model3D.parentElement ? model3D.parentElement.clientHeight : 0;
            const full = model3D ? model3D.clientHeight : 0;
            const k = base && full ? full / base : 1;
            return '0deg 78deg ' + (108 * k).toFixed(1) + '%';
        }

        function resetCameraToHeroPose() {
            savedOrbit = heroOrbit();
            savedTarget = INITIAL_TARGET;
            if (model3D && typeof model3D.resetTurntableRotation === 'function') {
                model3D.resetTurntableRotation(INITIAL_YAW_DEG * Math.PI / 180);
            }
            applyPose(savedOrbit, INITIAL_TARGET);
        }

        function sync3DRotation(isOpenAndHero) {
            if (!model3D) return;
            const active = Boolean(isOpenAndHero) && !pointerDragging3D;
            model3D.autoRotateDelay = active ? 0 : 999999;
            model3D.autoRotate = active;
            if (active) {
                model3D.setAttribute('auto-rotate', '');
                model3D.setAttribute('auto-rotate-delay', '0');
            } else {
                model3D.removeAttribute('auto-rotate');
            }
        }

        if (model3D) {
            function captureCameraPose() {
                try {
                    if (typeof model3D.getCameraOrbit === 'function') {
                        const o = model3D.getCameraOrbit();
                        if (o && Number.isFinite(o.theta) && Number.isFinite(o.phi) && Number.isFinite(o.radius)) {
                            savedOrbit = `${o.theta}rad ${o.phi}rad ${o.radius}m`;
                        }
                    }
                    if (typeof model3D.getCameraTarget === 'function') {
                        const t = model3D.getCameraTarget();
                        if (t && Number.isFinite(t.x) && Number.isFinite(t.y) && Number.isFinite(t.z)) {
                            savedTarget = `${t.x}m ${t.y}m ${t.z}m`;
                        }
                    }
                } catch (_) {}
            }

            function engageAntiJumpLock() {
                lockUntil = performance.now() + 700;
                applyPose(savedOrbit, savedTarget);
                if (holdTimer) clearInterval(holdTimer);
                const start = performance.now();
                holdTimer = setInterval(function () {
                    applyPose(savedOrbit, savedTarget);
                    if (performance.now() - start > 650) {
                        clearInterval(holdTimer);
                        holdTimer = null;
                    }
                }, 40);
            }

            model3D.addEventListener('load', function () {
                resetCameraToHeroPose();
            });

            model3D.addEventListener('camera-change', function () {
                if (performance.now() < lockUntil) {
                    applyPose(savedOrbit, savedTarget);
                } else if (!pointerDragging3D) {
                    captureCameraPose();
                }
            });

            model3D.addEventListener('pointerdown', function (e) {
                const now = performance.now();
                const isDoubleTap = (e.detail >= 2) || (now - lastDownTime < 360);
                lastDownTime = now;

                if (isDoubleTap) {
                    e.preventDefault();
                    e.stopPropagation();
                    if (typeof e.stopImmediatePropagation === 'function') {
                        e.stopImmediatePropagation();
                    }
                    pointerDragging3D = false;
                    engageAntiJumpLock();
                    return;
                }

                if (performance.now() >= lockUntil) {
                    captureCameraPose();
                }
                pointerDragging3D = true;
                sync3DRotation(false);
            }, true);

            ['dblclick', 'click', 'auxclick'].forEach(function (evtName) {
                model3D.addEventListener(evtName, function (e) {
                    if (evtName === 'dblclick' || e.detail >= 2) {
                        e.preventDefault();
                        e.stopPropagation();
                        if (typeof e.stopImmediatePropagation === 'function') {
                            e.stopImmediatePropagation();
                        }
                        pointerDragging3D = false;
                        engageAntiJumpLock();
                    }
                }, true);
            });

            model3D.addEventListener('touchstart', function (e) {
                const now = performance.now();
                if (now - lastDownTime < 360) {
                    e.preventDefault();
                    e.stopPropagation();
                    pointerDragging3D = false;
                    engageAntiJumpLock();
                    return;
                }
                lastDownTime = now;
                if (performance.now() >= lockUntil) {
                    captureCameraPose();
                }
                pointerDragging3D = true;
                sync3DRotation(false);
            }, { passive: false, capture: true });

            const release3DDrag = function () {
                if (!pointerDragging3D) return;
                pointerDragging3D = false;
                if (performance.now() >= lockUntil) {
                    captureCameraPose();
                }
                sync3DRotation(modal.classList.contains('is-open') && activeScene === 0);
            };
            model3D.addEventListener('pointerup', release3DDrag);
            model3D.addEventListener('pointercancel', release3DDrag);
            model3D.addEventListener('pointerleave', release3DDrag);
            model3D.addEventListener('touchend', release3DDrag, { passive: true });
            model3D.addEventListener('touchcancel', release3DDrag, { passive: true });
            window.addEventListener('pointerup', release3DDrag);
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

                const rwO = document.getElementById('rwOrder'), rwD = document.getElementById('rwDays');
                if (rwO) rwO.textContent = Number(info.order_id) > 0 ? '#' + Number(info.order_id) : '';
                if (rwD) rwD.textContent = info.days_left_txt ? '(' + info.days_left_txt.toLowerCase() + ')' : '';
                if (card) card.classList.add('is-returning');
                if (waveEl) {
                    waveEl.classList.remove('is-active');
                    void waveEl.offsetWidth;
                    waveEl.classList.add('is-active');
                }

                setTimeout(function () {
                    window.location.href = targetHref;
                }, 1600);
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

        const prefersReduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        const sceneNames = sceneBtns.map(function (b) {
            const l = b.querySelector('.ice-scene-btn-label');
            return l ? l.textContent.trim() : '';
        });
        let sweepLayer = null;
        let sweepTimer = null;

        // Dải sáng quét qua khung theo chiều lăn, mang theo nhãn tên cảnh
        function playSceneSweep(forward, label) {
            if (prefersReduceMotion || !card || !card.animate) return;
            if (sweepLayer) { sweepLayer.remove(); sweepLayer = null; }
            clearTimeout(sweepTimer);

            const H  = card.offsetHeight;
            const bh = Math.round(H * 0.46);

            const layer = document.createElement('div');
            layer.style.cssText = 'position:absolute;inset:0;z-index:8;pointer-events:none;overflow:hidden;border-radius:inherit';

            const veil = document.createElement('div');
            veil.style.cssText = 'position:absolute;inset:0;opacity:0;will-change:opacity;'
                + 'background:linear-gradient(' + (forward ? '0deg' : '180deg') + ',rgba(186,230,253,.65) 0%,rgba(255,255,255,.35) 55%,rgba(186,230,253,0) 100%)';

            const band = document.createElement('div');
            band.style.cssText = 'position:absolute;left:0;right:0;top:0;height:' + bh + 'px;opacity:0;will-change:transform,opacity;'
                + 'background:linear-gradient(180deg,rgba(255,255,255,0) 0%,rgba(186,230,253,.28) 38%,rgba(255,255,255,.92) 50%,rgba(186,230,253,.28) 62%,rgba(255,255,255,0) 100%)';

            const line = document.createElement('span');
            line.style.cssText = 'position:absolute;left:0;right:0;top:50%;height:2px;margin-top:-1px;'
                + 'background:linear-gradient(90deg,transparent,#38bdf8 20%,#ffffff 50%,#38bdf8 80%,transparent);'
                + 'box-shadow:0 0 18px 3px rgba(56,189,248,.7)';

            const pill = document.createElement('span');
            pill.textContent = label || '';
            pill.style.cssText = 'position:absolute;left:50%;top:50%;transform:translate(-50%,-50%);padding:7px 18px;border-radius:999px;'
                + 'background:#0d1b34;color:#fff;font-size:.78rem;font-weight:800;letter-spacing:.1em;text-transform:uppercase;'
                + 'white-space:nowrap;box-shadow:0 10px 24px rgba(13,27,52,.28)';

            band.appendChild(line);
            band.appendChild(pill);
            layer.appendChild(veil);
            layer.appendChild(band);
            card.appendChild(layer);
            sweepLayer = layer;

            const from = forward ? H : -bh;
            const to   = forward ? -bh : H;

            veil.animate(
                [{ opacity: 0 }, { opacity: 1, offset: .45 }, { opacity: 0 }],
                { duration: 1000, easing: 'ease-in-out', fill: 'both' }
            );
            band.animate(
                [{ transform: 'translate3d(0,' + from + 'px,0)' }, { transform: 'translate3d(0,' + to + 'px,0)' }],
                { duration: 1000, easing: 'cubic-bezier(.65,0,.35,1)', fill: 'both' }
            );
            band.animate(
                [{ opacity: 0 }, { opacity: 1, offset: .15 }, { opacity: 1, offset: .85 }, { opacity: 0 }],
                { duration: 1000, easing: 'linear', fill: 'both' }
            );

            sweepTimer = setTimeout(function () {
                if (sweepLayer) { sweepLayer.remove(); sweepLayer = null; }
            }, 1100);
        }

        function setScene(index) {
            const total = panels.length || 3;
            const next = Math.max(0, Math.min(total - 1, Number(index) || 0));
            if (next === activeScene) return;
            const forward = next > activeScene;
            activeScene = next;

            playSceneSweep(forward, sceneNames[next]);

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
                    sceneTabs.classList.remove('is-pulse');
                    void sceneTabs.offsetWidth;
                    sceneTabs.classList.add('is-pulse');
                }

                sync3DRotation(modal.classList.contains('is-open') && next === 0);
            });
        }

        function openIceModal() {
            pointerDragging3D = false;
            resetTransitionState();
            renderReturnInfo();
            resetCameraToHeroPose();
            activeScene = 0;
            panels.forEach(function (panel, idx) {
                panel.classList.remove('is-active', 'is-above');
                if (idx === 0) {
                    panel.classList.add('is-active');
                }
            });
            sceneBtns.forEach(function (b, i) {
                b.classList.toggle('is-active', i === 0);
                b.classList.toggle('is-passed', i === 0);
            });
            if (sceneTabs) {
                sceneTabs.style.setProperty('--scroll-progress', '0%');
                sceneTabs.classList.remove('is-end');
            }
            document.body.style.overflow = 'hidden';
            modal.classList.add('is-open');
            modal.setAttribute('aria-hidden', 'false');
            sync3DRotation(false);
            requestAnimationFrame(function () {
                resetCameraToHeroPose();
            });
            // Giữ góc bắt đầu trong lúc khung đang hiện ra, sau đó mới tự xoay
            clearTimeout(rotateStartTimer);
            rotateStartTimer = setTimeout(function () {
                sync3DRotation(modal.classList.contains('is-open') && activeScene === 0);
            }, 600);
        }

        function closeIceModal() {
            pointerDragging3D = false;
            resetTransitionState();
            sync3DRotation(false);
            modal.classList.remove('is-open');
            modal.setAttribute('aria-hidden', 'true');
            document.body.style.overflow = '';
        }

        sync3DRotation(false);

        window.addEventListener('pageshow', function () {
            pointerDragging3D = false;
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

            const target = activeScene + (e.deltaY > 0 ? 1 : -1);
            if (target < 0 || target > panels.length - 1) return;

            wheelLock = true;
            setScene(target);
            setTimeout(function () {
                wheelLock = false;
            }, 1000);
        }, { passive: false });
    })();
</script>

<script>
    // Hiệu ứng vào khung Đổi trả 7 ngày: tia quét bản vẽ + khóa mục tiêu 4 góc + quầng sáng quanh giày + nội dung lần lượt xuất hiện.
    // Chỉ dùng transform/opacity (chạy trên GPU) nên không giật lag.
    (function () {
        var modal = document.getElementById('return7DaysModal');
        if (!modal) return;
        if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

        var card = modal.querySelector('.ice-modal-card');
        if (!card) return;

        var EASE = 'cubic-bezier(.16,1,.3,1)';
        var back = null, front = null, timer = null, anims = [], wasOpen = false;

        function stop() {
            clearTimeout(timer);
            anims.forEach(function (a) { try { a.cancel(); } catch (_) {} });
            anims = [];
            if (back) { back.remove(); back = null; }
            if (front) { front.remove(); front = null; }
        }

        function run(el, frames, opt) {
            if (!el) return;
            opt.fill = 'backwards';
            if (!opt.easing) opt.easing = EASE;
            anims.push(el.animate(frames, opt));
        }

        function make(parent, css) {
            var d = document.createElement('div');
            d.style.cssText = 'position:absolute;opacity:0;pointer-events:none;will-change:transform,opacity;' + css;
            parent.appendChild(d);
            return d;
        }

        function play() {
            stop();
            var W = card.offsetWidth, H = card.offsetHeight;
            var cr = card.getBoundingClientRect();

            back = document.createElement('div');
            back.style.cssText = 'position:absolute;inset:0;z-index:1;pointer-events:none;overflow:hidden;border-radius:inherit';
            front = document.createElement('div');
            front.style.cssText = 'position:absolute;inset:0;z-index:9;pointer-events:none;overflow:hidden;border-radius:inherit';
            card.appendChild(back);
            card.appendChild(front);

            // --- Quầng sáng + vòng quét quanh đôi giày ---
            var show = card.querySelector('.ice-3d-showcase');
            var cx = W * 0.3, cy = H * 0.5;
            if (show) {
                var sr = show.getBoundingClientRect();
                cx = sr.left + sr.width / 2 - cr.left;
                cy = sr.top + sr.height / 2 - cr.top;
            }
            var glow = make(back, 'width:560px;height:560px;border-radius:50%;left:' + (cx - 280) + 'px;top:' + (cy - 280) + 'px;'
                + 'background:radial-gradient(circle,rgba(255,255,255,.95) 0%,rgba(165,243,252,.55) 35%,rgba(125,211,252,0) 70%)');
            run(glow, [
                { opacity: 0, transform: 'scale(.3)' },
                { opacity: 1, transform: 'scale(1)', offset: .4 },
                { opacity: 0, transform: 'scale(1.15)' }
            ], { duration: 1800, delay: 120, easing: 'ease-out' });

            var ring1 = make(back, 'width:380px;height:380px;border-radius:50%;border:2px dashed rgba(14,165,233,.6);left:' + (cx - 190) + 'px;top:' + (cy - 190) + 'px');
            run(ring1, [
                { opacity: 0, transform: 'scale(.55) rotate(0deg)' },
                { opacity: .9, transform: 'scale(.9) rotate(70deg)', offset: .3 },
                { opacity: 0, transform: 'scale(1.35) rotate(200deg)' }
            ], { duration: 1500, delay: 200 });

            var ring2 = make(back, 'width:300px;height:300px;border-radius:50%;border:1.5px solid rgba(244,114,182,.55);left:' + (cx - 150) + 'px;top:' + (cy - 150) + 'px');
            run(ring2, [
                { opacity: .9, transform: 'scale(.4)' },
                { opacity: 0, transform: 'scale(1.6)' }
            ], { duration: 1300, delay: 380 });

            // --- Tia quét ngang qua bản vẽ ---
            var bw = Math.max(180, W * 0.22);
            var beam = make(front, 'top:-10%;height:120%;left:0;width:' + bw + 'px;'
                + 'background:linear-gradient(90deg,rgba(255,255,255,0) 0%,rgba(186,230,253,.18) 38%,rgba(255,255,255,.85) 50%,rgba(186,230,253,.18) 62%,rgba(255,255,255,0) 100%)');
            run(beam, [
                { opacity: 1, transform: 'translate3d(' + (-bw * 1.2).toFixed(0) + 'px,0,0) skewX(-16deg)' },
                { opacity: 1, transform: 'translate3d(' + (W + bw * 0.4).toFixed(0) + 'px,0,0) skewX(-16deg)' }
            ], { duration: 1200, easing: 'cubic-bezier(.65,0,.35,1)' });

            // --- Khóa mục tiêu 4 góc ---
            [
                { pos: 'left:26px;top:26px;border-top:3px solid #0ea5e9;border-left:3px solid #0ea5e9;border-top-left-radius:10px', v: [-1, -1] },
                { pos: 'right:26px;top:26px;border-top:3px solid #0ea5e9;border-right:3px solid #0ea5e9;border-top-right-radius:10px', v: [1, -1] },
                { pos: 'left:26px;bottom:26px;border-bottom:3px solid #0ea5e9;border-left:3px solid #0ea5e9;border-bottom-left-radius:10px', v: [-1, 1] },
                { pos: 'right:26px;bottom:26px;border-bottom:3px solid #0ea5e9;border-right:3px solid #0ea5e9;border-bottom-right-radius:10px', v: [1, 1] }
            ].forEach(function (c, i) {
                var b = make(front, 'width:38px;height:38px;' + c.pos);
                run(b, [
                    { opacity: 0, transform: 'translate3d(' + (c.v[0] * 46) + 'px,' + (c.v[1] * 46) + 'px,0) scale(1.6)' },
                    { opacity: 1, transform: 'translate3d(0,0,0) scale(1)', offset: .45 },
                    { opacity: 1, transform: 'translate3d(0,0,0) scale(1)', offset: .75 },
                    { opacity: 0, transform: 'translate3d(0,0,0) scale(1)' }
                ], { duration: 1300, delay: 100 + i * 40 });
            });

            // --- Nội dung có sẵn lần lượt xuất hiện ---
            function q(sel) { return modal.querySelector(sel); }

            run(q('.ice-blueprint-layer'), [{ opacity: 0 }, { opacity: .42 }], { duration: 1100, easing: 'ease-out' });
            run(q('.ice-stage-brand'), [
                { opacity: 0, transform: 'translate3d(0,-12px,0)' },
                { opacity: 1, transform: 'translate3d(0,0,0)' }
            ], { duration: 700, delay: 100 });
            run(q('.ice-3d-showcase'), [
                { opacity: 0, transform: 'translate3d(-90px,0,0) scale(.9)' },
                { opacity: 1, transform: 'translate3d(0,0,0) scale(1)' }
            ], { duration: 1100, delay: 150 });
            run(q('.ice-hero-word'), [
                { opacity: 0, transform: 'translate3d(-48px,0,0)' },
                { opacity: 1, transform: 'translate3d(0,0,0)' }
            ], { duration: 900, delay: 300 });
            run(q('.ice-hero-content .ice-modal-meta'), [
                { opacity: 0, transform: 'translate3d(0,16px,0)' },
                { opacity: 1, transform: 'translate3d(0,0,0)' }
            ], { duration: 800, delay: 400 });
            run(q('#return7DaysTitle'), [
                { opacity: 0, transform: 'translate3d(0,18px,0)' },
                { opacity: 1, transform: 'translate3d(0,0,0)' }
            ], { duration: 800, delay: 480 });
            run(q('.ice-modal-cta-inline'), [
                { opacity: 0, transform: 'scale(.82)' },
                { opacity: 1, transform: 'scale(1)' }
            ], { duration: 800, delay: 650, easing: 'cubic-bezier(.34,1.56,.64,1)' });
            run(q('#return7DaysDesc'), [
                { opacity: 0, transform: 'translate3d(0,14px,0)' },
                { opacity: 1, transform: 'translate3d(0,0,0)' }
            ], { duration: 800, delay: 560 });
            run(q('.ice-scene-tabs'), [
                { opacity: 0, transform: 'translateY(-50%) translateX(36px)' },
                { opacity: 1, transform: 'translateY(-50%) translateX(0)' }
            ], { duration: 800, delay: 500 });
            run(q('.ice-modal-close'), [
                { opacity: 0, transform: 'scale(.4) rotate(-120deg)' },
                { opacity: 1, transform: 'scale(1) rotate(0deg)' }
            ], { duration: 700, delay: 450, easing: 'cubic-bezier(.34,1.56,.64,1)' });

            timer = setTimeout(stop, 2600);
        }

        new MutationObserver(function () {
            var open = modal.classList.contains('is-open');
            if (open && !wasOpen) {
                wasOpen = true;
                // đợi 2 khung hình để khung mở xong phần việc nặng rồi mới chạy hiệu ứng
                requestAnimationFrame(function () { requestAnimationFrame(play); });
            } else if (!open && wasOpen) {
                wasOpen = false;
                stop();
            }
        }).observe(modal, { attributes: true, attributeFilter: ['class'] });
    })();
</script>

<?php include 'includes/footer.php'; ?>