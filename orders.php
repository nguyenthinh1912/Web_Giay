<?php
require 'config.php';
require_login();
$title = 'Đơn hàng';
$uid   = (int)user()['id'];

/* ====================================================================
   CẤU HÌNH HỦY ĐƠN & HOÀN / ĐỔI HÀNG
   ==================================================================== */
const CANCEL_REASONS = [
    'Tôi muốn đổi sản phẩm / màu / size',
    'Tôi đổi ý, không muốn mua nữa',
    'Tìm được nơi bán giá tốt hơn',
    'Nhập sai thông tin giao hàng',
    'Thời gian giao hàng quá lâu',
    'Lý do khác',
];

/** Số ngày được phép hoàn trả / đổi hàng, tính từ ngày nhận hàng (ngày 1 = ngày nhận). */
const RETURN_WINDOW_DAYS = 7;

/**
 * Thông tin liên hệ hiện ra khi yêu cầu bị từ chối (để trống thì sẽ không hiện dòng tương ứng).
 * Bạn điền số điện thoại / email thật của cửa hàng vào đây.
 */
const STORE_CONTACT_PHONE = '0123 456 789';
const STORE_CONTACT_EMAIL = '';

const RETURN_TYPES = [
    'return'   => 'Hoàn trả hàng / Hoàn tiền',
    'exchange' => 'Đổi hàng (đổi size / màu / sản phẩm)',
];

/** Thông tin hiển thị cho 2 thẻ chọn hình thức xử lý. */
const RETURN_TYPE_META = [
    'return'   => [
        'icon'  => '💸',
        'title' => 'Hoàn trả / Hoàn tiền',
        'desc'  => 'Gửi trả sản phẩm và nhận lại tiền',
        'hint'  => 'Mô tả tình trạng sản phẩm (nếu có)',
    ],
    'exchange' => [
        'icon'  => '🔄',
        'title' => 'Đổi hàng',
        'desc'  => 'Đổi sang size, màu hoặc sản phẩm khác',
        'hint'  => 'Ví dụ: Đổi sang size 42, màu đen',
    ],
];

const RETURN_REASONS = [
    'Sản phẩm bị lỗi / hư hỏng',
    'Giao sai sản phẩm / màu / size',
    'Size không vừa / màu không giống mô tả',
    'Không ưng sản phẩm khi nhận hàng',
    'Lý do khác',
];

const RETURN_STATUS_TEXT = [
    'requested' => 'Chờ cửa hàng duyệt',
    'approved'  => 'Đã duyệt',
    'rejected'  => 'Từ chối',
    'completed' => 'Hoàn tất',
];

const RETURN_STATUS_BADGE = [
    'requested' => 'bg-warning text-dark',
    'approved'  => 'bg-info text-dark',
    'rejected'  => 'bg-danger',
    'completed' => 'bg-success',
];

const RETURN_STATUS_PILL_CLASS = [
    'requested' => 'return-status-pill is-requested',
    'approved'  => 'return-status-pill is-approved',
    'rejected'  => 'return-status-pill is-rejected',
    'completed' => 'return-status-pill is-completed',
];

/** Đảm bảo bảng order_returns tồn tại trước khi thao tác. */
function ensure_order_returns_ready(): void
{
    if (function_exists('ensure_schema_columns')) {
        ensure_schema_columns();
    }

    $exists = (int)q(
        "SELECT COUNT(*) FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'order_returns'"
    )->fetchColumn();

    if ($exists === 0) {
        q(
            "CREATE TABLE IF NOT EXISTS `order_returns` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `order_id` INT UNSIGNED NOT NULL,
                `user_id` INT UNSIGNED NOT NULL,
                `type` VARCHAR(20) NOT NULL DEFAULT 'return',
                `reason` VARCHAR(255) NOT NULL,
                `note` VARCHAR(255) NULL DEFAULT NULL,
                `admin_note` VARCHAR(255) NULL DEFAULT NULL,
                `status` VARCHAR(20) NOT NULL DEFAULT 'requested',
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_order_returns_order_id` (`order_id`),
                KEY `idx_order_returns_user_id` (`user_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    }
}

/**
 * Tính thời hạn hoàn trả / đổi hàng của một đơn đã giao.
 *
 * Mốc ngày nhận hàng lấy theo thứ tự: delivered_at → updated_at → created_at
 * (cột nào tồn tại trong bảng orders và có giá trị thì dùng).
 * Ngày nhận hàng = ngày 1, được đổi trả đến hết ngày thứ 7.
 */
function return_window_info(array $order): array
{
    $baseTs = null;
    foreach (['delivered_at', 'updated_at', 'created_at'] as $col) {
        if (!empty($order[$col])) {
            $ts = strtotime((string)$order[$col]);
            if ($ts !== false) {
                $baseTs = $ts;
                break;
            }
        }
    }
    if ($baseTs === null) {
        $baseTs = time();
    }

    $startDay = strtotime(date('Y-m-d', $baseTs));
    $today    = strtotime(date('Y-m-d'));
    $dayNo    = (int)round(($today - $startDay) / 86400) + 1;
    if ($dayNo < 1) {
        $dayNo = 1;
    }

    return [
        'start'   => $startDay,
        'last'    => strtotime('+' . (RETURN_WINDOW_DAYS - 1) . ' days', $startDay),
        'day_no'  => $dayNo,
        'allowed' => $dayNo <= RETURN_WINDOW_DAYS,
        'left'    => max(0, RETURN_WINDOW_DAYS - $dayNo + 1), // gồm cả hôm nay
    ];
}

/** Đọc lý do hủy từ form. Trả về chuỗi rỗng nếu chưa chọn / chưa nhập. */
function read_cancel_reason(array $allowed): string
{
    $reason = trim((string)($_POST['reason'] ?? ''));
    if ($reason === '' || !in_array($reason, $allowed, true)) {
        return '';
    }

    if ($reason === 'Lý do khác') {
        $other = trim((string)($_POST['reason_other'] ?? ''));
        if ($other === '') {
            return '';
        }
        $reason = 'Lý do khác: ' . $other;
    }

    return mb_substr($reason, 0, 255, 'UTF-8');
}

/** Đọc lý do hoàn/đổi hàng từ form. Trả về chuỗi rỗng nếu chưa chọn / chưa nhập. */
function read_return_reason(array $allowed): string
{
    $reason = trim((string)($_POST['return_reason'] ?? ''));
    if ($reason === '' || !in_array($reason, $allowed, true)) {
        return '';
    }

    if ($reason === 'Lý do khác') {
        $other = trim((string)($_POST['return_reason_other'] ?? ''));
        if ($other === '') {
            return '';
        }
        $reason = 'Lý do khác: ' . $other;
    }

    return mb_substr($reason, 0, 255, 'UTF-8');
}

/* ====================================================================
1. XỬ LÝ FORM (HỦY ĐƠN Ở pending/confirmed & HOÀN TRẢ Ở delivered)
   ==================================================================== */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    $oid    = (int)($_POST['id'] ?? 0);

    if ($oid <= 0) {
        flash('Đơn hàng không hợp lệ.', 'danger');
        redirect('orders.php');
    }

    // 1A. Hủy đơn: cho phép khi đơn đang 'pending' hoặc 'confirmed'
    if ($action === 'cancel') {
        $reason = read_cancel_reason(CANCEL_REASONS);

        if ($reason === '') {
            flash('Vui lòng chọn hoặc nhập lý do hủy đơn.', 'danger');
        } else {
            if (function_exists('ensure_schema_columns')) {
                ensure_schema_columns();
            }

            $done = q(
                "UPDATE orders
                 SET status='cancelled', cancel_reason=?, cancelled_by='customer', cancelled_at=NOW()
                 WHERE id=? AND user_id=? AND status IN ('pending', 'confirmed')",
                [$reason, $oid, $uid]
            )->rowCount();

            if ($done) {
                if (function_exists('restore_stock')) {
                    restore_stock($oid);
                }
                flash('Đã hủy đơn hàng.');
            } else {
                flash('Chỉ có thể hủy đơn ở trạng thái Chờ xác nhận hoặc Đã xác nhận.', 'danger');
            }
        }

        redirect("orders.php?id=$oid");
    }

    // 1B. Hoàn trả đơn hàng: chỉ khi đơn đã 'delivered', trong 7 ngày, và chưa có yêu cầu đang xử lý / đã hoàn tất
    if ($action === 'return_request') {
        $retType = (string)($_POST['return_type'] ?? 'return');
        if (!isset(RETURN_TYPES[$retType])) {
            $retType = 'return';
        }
        $retReason = read_return_reason(RETURN_REASONS);
        $retNote   = mb_substr(trim((string)($_POST['note'] ?? '')), 0, 255, 'UTF-8');

        $targetOrder = q("SELECT * FROM orders WHERE id=? AND user_id=?", [$oid, $uid])->fetch();
        if (!$targetOrder || ($targetOrder['status'] ?? '') !== 'delivered') {
            flash('Chỉ có thể gửi yêu cầu hoàn trả cho đơn hàng đã giao.', 'danger');
            redirect("orders.php?id=$oid");
        }

        ensure_order_returns_ready();

        // Đã có yêu cầu đang xử lý hoặc đã hoàn tất → không cho gửi thêm
        $existing = q(
            "SELECT id, status FROM order_returns
             WHERE order_id=? AND status IN ('requested', 'approved', 'completed')
             ORDER BY (status='completed') DESC, id DESC LIMIT 1",
            [$oid]
        )->fetch();

        if ($existing) {
            if (($existing['status'] ?? '') === 'completed') {
                flash('Yêu cầu hoàn trả / đổi hàng của đơn này đã hoàn tất, không thể gửi thêm yêu cầu mới.', 'warning');
            } else {
                flash('Đơn hàng này đang có yêu cầu hoàn trả đang được xử lý.', 'warning');
            }
            redirect("orders.php?id=$oid#returnBox");
        }

        // Quá 7 ngày kể từ ngày nhận hàng → không cho đổi trả
        $win = return_window_info($targetOrder);
        if (!$win['allowed']) {
            flash('Đã quá ' . RETURN_WINDOW_DAYS . ' ngày kể từ ngày nhận hàng nên không thể hoàn trả / đổi hàng.', 'danger');
            redirect("orders.php?id=$oid#returnBox");
        }

        if ($retReason === '') {
            flash('Vui lòng chọn hoặc nhập lý do hoàn trả.', 'danger');
            redirect("orders.php?id=$oid#returnBox");
        }

        q(
            "INSERT INTO order_returns (order_id, user_id, type, reason, note, status, created_at)
             VALUES (?, ?, ?, ?, ?, 'requested', NOW())",
            [$oid, $uid, $retType, $retReason, $retNote !== '' ? $retNote : null]
        );

        flash('Đã gửi yêu cầu hoàn trả đơn hàng. Cửa hàng sẽ sớm phản hồi.');
        redirect("orders.php?id=$oid#returnBox");
    }
}

/* ====================================================================
2. LẤY DỮ LIỆU (làm trước khi xuất HTML để redirect luôn hoạt động)
   ==================================================================== */
$orderId             = (int)($_GET['id'] ?? 0);
$order               = null;
$items               = [];
$orders              = [];
$returnReq           = null;
$returnedItems       = [];
$returnWin           = null;
$hasActiveReturn     = false;
$hasCompletedReturn  = false;
$canSubmitReturn     = false;
$steps               = [
    'pending'   => '🕒',
    'confirmed' => '📋',
    'shipping'  => '🚚',
    'delivered' => '✅',
];
$stepKeys            = array_keys($steps);
$current             = -1;

if ($orderId > 0) {
    $order = q("SELECT * FROM orders WHERE id=? AND user_id=?", [$orderId, $uid])->fetch();
    if (!$order) {
        redirect('orders.php');
    }

    $items   = q("SELECT * FROM order_items WHERE order_id=?", [(int)$order['id']])->fetchAll();
    $current = array_search((string)($order['status'] ?? ''), $stepKeys, true);
    if ($current === false) {
        $current = -1;
    }

    if ((string)($order['status'] ?? '') === 'delivered') {
        $returnWin = return_window_info($order);

        $hasReturnTable = (int)q(
            "SELECT COUNT(*) FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'order_returns'"
        )->fetchColumn();

        if ($hasReturnTable > 0) {
            $returnReq = q(
                "SELECT * FROM order_returns WHERE order_id=? ORDER BY id DESC LIMIT 1",
                [(int)$order['id']]
            )->fetch();

            $latestStatus       = (string)($returnReq['status'] ?? '');
            $hasActiveReturn    = in_array($latestStatus, ['requested', 'approved'], true);
            $hasCompletedReturn = (int)q(
                "SELECT COUNT(*) FROM order_returns WHERE order_id=? AND status='completed'",
                [(int)$order['id']]
            )->fetchColumn() > 0;

            // Chỉ lấy sản phẩm bị hoàn trả khi yêu cầu thuộc loại 'return'
            if ($returnReq && (string)($returnReq['type'] ?? '') === 'return') {
                $returnedItems = $items;
            }
        }

        // Chỉ được gửi yêu cầu mới khi: chưa có yêu cầu đang xử lý, chưa hoàn tất, và còn trong 7 ngày
        $canSubmitReturn = !$hasActiveReturn && !$hasCompletedReturn && $returnWin['allowed'];
    }
} else {
    $orders = q("SELECT * FROM orders WHERE user_id=? ORDER BY id DESC", [$uid])->fetchAll();
}

include 'includes/header.php';
?>

<style>
    /* ----- Thanh trạng thái dạng mũi tên ----- */
    .trk { display: flex; margin: 0; }
    .trk-step {
        flex: 1; margin-left: -14px; padding: 14px 28px 14px 36px;
        text-align: center; font-weight: 600; font-size: .95rem;
        background: #e9ecef; color: #6c757d;
        clip-path: polygon(0 0, calc(100% - 18px) 0, 100% 50%, calc(100% - 18px) 100%, 0 100%, 18px 50%);
    }
    .trk-step:first-child {
        margin-left: 0; padding-left: 22px; border-radius: 10px 0 0 10px;
        clip-path: polygon(0 0, calc(100% - 18px) 0, 100% 50%, calc(100% - 18px) 100%, 0 100%);
    }
    .trk-step:last-child {
        padding-right: 22px; border-radius: 0 10px 10px 0;
        clip-path: polygon(0 0, 100% 0, 100% 100%, 0 100%, 18px 50%);
    }
    .trk-step.done    { background: #198754; color: #fff; }
    .trk-step.current { background: #0f5132; color: #fff; }
    .trk-step small   { display: block; font-weight: 400; opacity: .85; font-size: .75rem; }

    /* Màn hình nhỏ: xếp dọc, bỏ hình mũi tên */
    @media (max-width: 575.98px) {
        .trk { flex-direction: column; gap: 6px; }
        .trk-step, .trk-step:first-child, .trk-step:last-child {
            margin-left: 0; padding: 12px; border-radius: 10px; clip-path: none;
        }
    }

    /* ----- Thẻ thông tin ----- */
    .info-card dt { font-weight: 500; color: #6c757d; }
    .info-card dd { margin-bottom: .5rem; }

    /* ----- Ô Trả hàng/Hoàn tiền ----- */
    .refund-side-box {
        border: 1px solid #cfe2ff;
        background: #f8fbff;
        border-radius: 12px;
        padding: 12px 14px;
    }

    /* ----- Nhãn trạng thái yêu cầu hoàn trả ----- */
    .return-status-pill {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        padding: 6px 14px;
        border-radius: 999px;
        font-size: .95rem;
        font-weight: 800;
        line-height: 1.2;
        letter-spacing: .2px;
    }
    .return-status-pill.is-requested {
        background: #fef08a; color: #713f12;
        border: 1.5px solid #eab308; box-shadow: 0 2px 8px rgba(234, 179, 8, .22);
    }
    .return-status-pill.is-approved {
        background: #bae6fd; color: #0c4a6e;
        border: 1.5px solid #0284c7; box-shadow: 0 2px 8px rgba(2, 132, 199, .22);
    }
    .return-status-pill.is-completed {
        background: #bbf7d0; color: #14532d;
        border: 1.5px solid #16a34a; box-shadow: 0 2px 8px rgba(22, 163, 74, .2);
    }
    .return-status-pill.is-rejected {
        background: #fecaca; color: #7f1d1d;
        border: 1.5px solid #ef4444; box-shadow: 0 2px 8px rgba(239, 68, 68, .2);
    }

    /* ----- Thanh thao tác cân xứng 2 bên ----- */
    .order-action-bar {
        display: flex; flex-wrap: wrap; justify-content: space-between;
        align-items: center; gap: 12px;
    }
    .order-action-btn {
        min-height: 42px; padding: 9px 20px; font-weight: 600; border-radius: 10px;
        display: inline-flex; align-items: center; justify-content: center; gap: 6px;
        transition: all .2s ease;
    }

    /* Nút Hoàn trả / Đổi hàng màu xanh pastel nhạt nhẹ, không icon */
    .btn-return-pastel {
        background-color: #e6f4f1; color: #134e4a; border: 1.5px solid #9dd6ca;
    }
    .btn-return-pastel:hover,
    .btn-return-pastel:focus,
    .btn-return-pastel[aria-expanded="true"] {
        background-color: #d2ece6; color: #0f3d3a; border-color: #7cc4b6;
        box-shadow: 0 4px 12px rgba(19, 78, 74, .1);
    }
    /* Hết hạn / đã hoàn tất: nút chuyển sang màu xám để người dùng biết không gửi được nữa */
    .btn-return-pastel.is-locked {
        background-color: #f1f5f9; color: #64748b; border-color: #cbd5e1;
    }
    .btn-return-pastel.is-locked:hover,
    .btn-return-pastel.is-locked[aria-expanded="true"] {
        background-color: #e8edf3; color: #475569; border-color: #b6c2d1; box-shadow: none;
    }

    /* ====================================================================
       BẢNG HOÀN TRẢ / ĐỔI HÀNG
       ==================================================================== */
    :root {
        --rt-ink: #134e4a;
        --rt-main: #0f766e;
        --rt-main-dark: #115e59;
        --rt-soft: #e6f4f1;
        --rt-line: #cfe8e2;
        --rt-fill: #14b8a6;
    }

    /* Hiệu ứng mở / đóng cả bảng */
    .return-panel-collapse {
        display: grid; grid-template-rows: 0fr; opacity: 0; margin-top: 0;
        transition:
            grid-template-rows .38s cubic-bezier(.22, 1, .36, 1),
            opacity .28s ease,
            margin-top .38s cubic-bezier(.22, 1, .36, 1);
    }
    .return-panel-collapse.is-open { grid-template-rows: 1fr; opacity: 1; margin-top: 16px; }
    .return-panel-inner {
        overflow: hidden; transform: translateY(-8px);
        transition: transform .38s cubic-bezier(.22, 1, .36, 1);
    }
    .return-panel-collapse.is-open .return-panel-inner { transform: translateY(0); }

    .return-panel-card {
        border: 1.5px solid #b7e4da; border-radius: 14px;
        background: linear-gradient(180deg, #f4fbf9 0%, #ffffff 100%);
        box-shadow: 0 8px 24px rgba(19, 78, 74, .06); overflow: hidden;
    }
    .return-panel-header {
        display: flex; justify-content: space-between; align-items: center; gap: 12px;
        padding: 14px 20px; background: var(--rt-soft); border-bottom: 1px solid #c7ebe3;
        font-weight: 700; font-size: 1.1rem; color: var(--rt-ink);
    }
    .return-panel-body { padding: 20px; }

    /* ----- Dải 7 ngày: điểm nhấn chính của bảng ----- */
    .rt-policy {
        background: #fff; border: 1px solid var(--rt-line); border-radius: 12px;
        padding: 16px 18px 14px; margin-bottom: 18px;
    }
    .rt-policy-top {
        display: flex; flex-wrap: wrap; justify-content: space-between;
        align-items: center; gap: 8px; margin-bottom: 16px;
    }
    .rt-policy-title { font-weight: 700; color: var(--rt-ink); }
    .rt-chip {
        display: inline-flex; align-items: center; padding: 4px 12px; border-radius: 999px;
        font-size: .85rem; font-weight: 700;
    }
    .rt-chip.is-ok      { background: #dcfce7; color: #14532d; }
    .rt-chip.is-warn    { background: #fef3c7; color: #78350f; }
    .rt-chip.is-expired { background: #fee2e2; color: #7f1d1d; }

    .rt-days { --dot: 34px; display: grid; grid-template-columns: repeat(7, 1fr); list-style: none; margin: 0; padding: 0; }
    .rt-day { position: relative; text-align: center; font-size: .75rem; color: #64748b; }
    .rt-day::after {
        content: ''; position: absolute; top: calc(var(--dot) / 2 - 1.5px);
        left: calc(50% + var(--dot) / 2 + 3px); width: calc(100% - var(--dot) - 6px);
        height: 3px; border-radius: 2px; background: #e5e7eb;
    }
    .rt-day:last-child::after { display: none; }
    .rt-day-dot {
        position: relative; z-index: 1; width: var(--dot); height: var(--dot); margin: 0 auto 5px;
        border-radius: 50%; display: flex; align-items: center; justify-content: center;
        font-weight: 700; font-size: .9rem; background: #f1f5f9; color: #64748b; border: 2px solid #e2e8f0;
    }
    .rt-day.is-past .rt-day-dot  { background: var(--rt-fill); border-color: var(--rt-fill); color: #fff; }
    .rt-day.is-past::after       { background: var(--rt-fill); }
    .rt-day.is-today .rt-day-dot { background: var(--rt-main); border-color: var(--rt-main); color: #fff; }
    .rt-day.is-today             { color: var(--rt-ink); font-weight: 700; }
    .rt-day.is-expired .rt-day-dot { background: #fecaca; border-color: #f87171; color: #7f1d1d; }
    .rt-day.is-expired::after      { background: #fecaca; }

    .rt-policy-foot { margin: 14px 0 0; font-size: .875rem; color: #475569; }
    .rt-policy-foot strong { color: var(--rt-ink); }

    /* Hiệu ứng duy nhất khi mở bảng: 7 ngày lần lượt hiện ra */
    @keyframes rtPop {
        0%   { transform: scale(.4); opacity: 0; }
        70%  { transform: scale(1.14); opacity: 1; }
        100% { transform: scale(1); opacity: 1; }
    }
    @keyframes rtPulse {
        0%   { box-shadow: 0 0 0 0 rgba(15, 118, 110, .45); }
        70%  { box-shadow: 0 0 0 10px rgba(15, 118, 110, 0); }
        100% { box-shadow: 0 0 0 0 rgba(15, 118, 110, 0); }
    }
    .return-panel-collapse .rt-day-dot { opacity: 0; }
    .return-panel-collapse.is-open .rt-day-dot {
        animation: rtPop .45s cubic-bezier(.22, 1, .36, 1) both calc(var(--i) * 70ms + .25s);
    }
    .return-panel-collapse.is-open .rt-day.is-today .rt-day-dot {
        animation:
            rtPop .45s cubic-bezier(.22, 1, .36, 1) both calc(var(--i) * 70ms + .25s),
            rtPulse 1.8s ease-out infinite calc(var(--i) * 70ms + .9s);
    }

    /* ----- Hộp thông báo trạng thái ----- */
    .rt-notice {
        display: flex; gap: 12px; align-items: flex-start; padding: 14px 16px;
        border-radius: 12px; margin-bottom: 18px; border: 1.5px solid;
    }
    .rt-notice-icon  { font-size: 1.5rem; line-height: 1.1; }
    .rt-notice-title { font-weight: 700; }
    .rt-notice.is-success { background: #f0fdf4; border-color: #86efac; color: #14532d; }
    .rt-notice.is-info    { background: #eff6ff; border-color: #93c5fd; color: #1e3a8a; }
    .rt-notice.is-warning { background: #fffbeb; border-color: #fcd34d; color: #78350f; }
    .rt-notice.is-neutral { background: #f8fafc; border-color: #cbd5e1; color: #334155; }

    /* ----- Tiến trình xử lý yêu cầu ----- */
    .rt-steps { display: flex; list-style: none; margin: 0 0 18px; padding: 0; }
    .rt-step {
        flex: 1; position: relative; text-align: center; font-size: .85rem;
        font-weight: 600; color: #94a3b8;
    }
    .rt-step::before {
        content: ''; position: absolute; top: 16px; right: 50%; width: 100%;
        height: 3px; background: #e2e8f0;
    }
    .rt-step:first-child::before { display: none; }
    .rt-step.is-done::before, .rt-step.is-current::before { background: var(--rt-fill); }
    .rt-step.is-rejected::before { background: #f87171; }
    .rt-step-dot {
        position: relative; z-index: 1; width: 34px; height: 34px; margin: 0 auto 6px; border-radius: 50%;
        display: flex; align-items: center; justify-content: center; font-weight: 700;
        background: #f1f5f9; border: 2px solid #e2e8f0; color: #94a3b8;
        transition: background .3s ease, border-color .3s ease, color .3s ease;
    }
    .rt-step.is-done, .rt-step.is-current { color: var(--rt-ink); }
    .rt-step.is-done .rt-step-dot     { background: var(--rt-fill); border-color: var(--rt-fill); color: #fff; }
    .rt-step.is-current .rt-step-dot  { background: #fff; border-color: var(--rt-main); color: var(--rt-main); }
    .rt-step.is-rejected              { color: #991b1b; }
    .rt-step.is-rejected .rt-step-dot { background: #ef4444; border-color: #ef4444; color: #fff; }

    /* ----- Chi tiết yêu cầu đã gửi ----- */
    .rt-detail {
        background: #fff; border: 1px solid #e2e8f0; border-radius: 12px;
        padding: 4px 16px; margin-bottom: 18px;
    }
    .rt-row { display: flex; gap: 12px; padding: 11px 0; border-bottom: 1px dashed #e2e8f0; }
    .rt-row:last-child { border-bottom: 0; }
    .rt-row dt { flex: 0 0 150px; color: #64748b; font-weight: 500; }
    .rt-row dd { margin: 0; flex: 1; font-weight: 600; color: #0f172a; word-break: break-word; }
    .rt-reply {
        background: #ecfdf5; border-left: 4px solid var(--rt-fill); border-radius: 8px;
        padding: 12px 16px; margin-bottom: 18px;
    }
    .rt-reply-label { font-size: .85rem; color: #047857; font-weight: 700; margin-bottom: 2px; }

    /* ----- Form gửi yêu cầu ----- */
    .rt-section { margin-bottom: 24px; }
    .rt-label {
        display: flex; align-items: center; gap: 10px; margin-bottom: 10px;
        font-weight: 700; color: var(--rt-ink); font-size: 1.02rem;
    }
    .rt-num {
        flex: 0 0 auto; width: 26px; height: 26px; border-radius: 50%; background: var(--rt-main);
        color: #fff; display: inline-flex; align-items: center; justify-content: center;
        font-size: .8rem; font-weight: 700;
    }
    .rt-optional { font-weight: 400; color: #94a3b8; font-size: .85rem; }

    .rt-choice input, .rt-reason input {
        position: absolute; opacity: 0; pointer-events: none;
    }

    /* Dấu chọn dùng chung */
    .rt-check {
        flex: 0 0 auto; width: 22px; height: 22px; border-radius: 50%;
        border: 2px solid #cbd5e1; background: #fff; display: inline-flex;
        align-items: center; justify-content: center;
        transition: background .2s ease, border-color .2s ease;
    }
    .rt-check::after {
        content: '✓'; color: #fff; font-size: .72rem; font-weight: 800; line-height: 1;
        transform: scale(0); transition: transform .25s cubic-bezier(.34, 1.56, .64, 1);
    }
    input:checked + .rt-choice-body .rt-check,
    input:checked + .rt-reason-body .rt-check { background: var(--rt-main); border-color: var(--rt-main); }
    input:checked + .rt-choice-body .rt-check::after,
    input:checked + .rt-reason-body .rt-check::after { transform: scale(1); }

    /* Thẻ chọn hình thức */
    .rt-choice-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
    .rt-choice, .rt-reason { position: relative; margin: 0; cursor: pointer; display: block; }
    .rt-choice-body {
        display: flex; align-items: center; gap: 12px; height: 100%; padding: 14px 16px;
        border: 2px solid #dbe5e3; border-radius: 12px; background: #fff;
        transition: border-color .2s ease, background .2s ease, box-shadow .2s ease;
    }
    .rt-choice:hover .rt-choice-body { border-color: #7cc4b6; }
    .rt-choice input:checked + .rt-choice-body {
        border-color: var(--rt-main); background: #ecfaf6; box-shadow: 0 0 0 3px rgba(20, 184, 166, .18);
    }
    .rt-choice-icon  { font-size: 1.7rem; line-height: 1; }
    .rt-choice-text  { flex: 1; min-width: 0; }
    .rt-choice-title { display: block; font-weight: 700; color: #0f172a; }
    .rt-choice-desc  { display: block; font-size: .85rem; color: #64748b; margin-top: 1px; }

    /* Danh sách lý do */
    .rt-reasons { display: grid; gap: 8px; }
    .rt-reason-body {
        display: flex; align-items: center; gap: 12px; padding: 12px 14px;
        border: 2px solid #e2e8f0; border-radius: 10px; background: #fff;
        transition: border-color .2s ease, background .2s ease, box-shadow .2s ease;
    }
    .rt-reason:hover .rt-reason-body { border-color: #7cc4b6; background: #f7fcfb; }
    .rt-reason input:checked + .rt-reason-body {
        border-color: var(--rt-main); background: #ecfaf6; font-weight: 600;
        box-shadow: 0 0 0 3px rgba(20, 184, 166, .15);
    }
    .rt-choice input:focus-visible + .rt-choice-body,
    .rt-reason input:focus-visible + .rt-reason-body { outline: 3px solid rgba(15, 118, 110, .45); outline-offset: 2px; }

    /* Ô nhập lý do khác mở ra mượt */
    .rt-collapse {
        display: grid; grid-template-rows: 0fr; opacity: 0;
        transition: grid-template-rows .3s cubic-bezier(.22, 1, .36, 1), opacity .25s ease, margin-top .3s ease;
    }
    .rt-collapse.is-open { grid-template-rows: 1fr; opacity: 1; margin-top: 10px; }
    .rt-collapse > div { overflow: hidden; padding: 3px; margin: -3px; }
    .rt-counter { text-align: right; font-size: .78rem; color: #94a3b8; margin-top: 4px; }

    .rt-form .form-control:focus {
        border-color: var(--rt-main); box-shadow: 0 0 0 3px rgba(20, 184, 166, .2);
    }

    /* Lý do bị từ chối + gợi ý bước tiếp theo */
    .rt-reply.is-rejected { background: #fef2f2; border-left-color: #ef4444; }
    .rt-reply.is-rejected .rt-reply-label { color: #b91c1c; }
    .rt-next { margin-bottom: 22px; }
    .rt-next-title { font-weight: 700; color: var(--rt-ink); margin-bottom: 10px; font-size: 1.02rem; }
    .rt-next-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
    .rt-next-card {
        display: flex; gap: 12px; padding: 14px 16px; border: 2px solid #e2e8f0;
        border-radius: 12px; background: #fff;
    }
    .rt-next-card.is-primary  { border-color: var(--rt-main); background: #ecfaf6; }
    .rt-next-card.is-disabled { background: #f8fafc; }
    .rt-next-icon { font-size: 1.6rem; line-height: 1.1; }
    .rt-next-name { font-weight: 700; color: #0f172a; }
    .rt-next-desc { font-size: .9rem; color: #475569; margin: 2px 0 10px; }
    .rt-next-off  { font-size: .9rem; font-weight: 600; color: #b45309; }
    .rt-next-btn {
        min-height: 40px; padding: 8px 18px; border: 0; border-radius: 10px;
        background: var(--rt-main); color: #fff; font-weight: 700;
        transition: background .2s ease, transform .15s ease;
    }
    .rt-next-btn:hover  { background: var(--rt-main-dark); transform: translateY(-1px); }
    .rt-next-btn:active { transform: scale(.98); }
    .rt-next-link {
        display: inline-flex; align-items: center; margin: 0 6px 6px 0; padding: 7px 14px;
        border: 1.5px solid #9dd6ca; border-radius: 10px; background: var(--rt-soft);
        color: var(--rt-ink); font-weight: 600; text-decoration: none; transition: background .2s ease;
    }
    .rt-next-link:hover { background: #d2ece6; color: #0f3d3a; }
    .rt-resubmit-title {
        font-weight: 700; color: var(--rt-ink); font-size: 1.05rem;
        margin: 4px 0 16px; padding-top: 16px; border-top: 1px dashed var(--rt-line);
    }
    .rt-next-actions { display: flex; flex-wrap: wrap; margin-bottom: 8px; }
    .rt-next-link.is-strong { background: var(--rt-main); border-color: var(--rt-main); color: #fff; }
    .rt-next-link.is-strong:hover { background: var(--rt-main-dark); border-color: var(--rt-main-dark); color: #fff; }
    .rt-next-tips { margin-top: 4px; padding: 10px 12px; border-radius: 10px; background: #f8fafc; border: 1px dashed #cbd5e1; }
    .rt-next-tips-title { font-weight: 700; font-size: .85rem; color: var(--rt-ink); margin-bottom: 4px; }
    .rt-next-tips ul { margin: 0; padding-left: 18px; font-size: .88rem; color: #475569; }
    .rt-next-tips li { margin: 2px 0; }
    .rt-copy {
        margin-left: 6px; padding: 1px 10px; border: 1.5px solid #9dd6ca; border-radius: 999px;
        background: var(--rt-soft); color: var(--rt-ink); font-size: .75rem; font-weight: 700;
        transition: background .2s ease, color .2s ease;
    }
    .rt-copy:hover { background: #d2ece6; }
    .rt-copy.is-done { background: #16a34a; border-color: #16a34a; color: #fff; }
    @media (max-width: 575.98px) { .rt-next-grid { grid-template-columns: 1fr; } }
    @media (prefers-reduced-motion: reduce) { .rt-next-btn, .rt-next-link, .rt-copy { transition: none !important; } }

    /* Chân form */
    .rt-footer {
        display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between;
        gap: 12px; padding-top: 16px; border-top: 1px dashed var(--rt-line);
    }
    .rt-hint { font-size: .9rem; font-weight: 600; color: #b45309; transition: color .2s ease; }
    .rt-hint.is-ok { color: #15803d; }
    .rt-submit {
        position: relative; min-height: 46px; padding: 10px 28px; border: 0; border-radius: 10px;
        background: var(--rt-main); color: #fff; font-weight: 700;
        transition: background .2s ease, transform .15s ease, box-shadow .2s ease;
    }
    .rt-submit:hover:not(:disabled) {
        background: var(--rt-main-dark); transform: translateY(-2px);
        box-shadow: 0 8px 18px rgba(15, 118, 110, .28);
    }
    .rt-submit:active:not(:disabled) { transform: scale(.98); box-shadow: none; }
    .rt-submit:disabled { background: #cbd5e1; color: #64748b; cursor: not-allowed; }
    .rt-submit.is-loading { pointer-events: none; }
    .rt-submit.is-loading::before {
        content: ''; display: inline-block; width: 14px; height: 14px; margin-right: 8px;
        vertical-align: -2px; border: 2px solid rgba(255, 255, 255, .4); border-top-color: #fff;
        border-radius: 50%; animation: rtSpin .7s linear infinite;
    }
    @keyframes rtSpin { to { transform: rotate(360deg); } }

    @media (max-width: 575.98px) {
        .rt-choice-grid { grid-template-columns: 1fr; }
        .rt-days { --dot: 28px; }
        .rt-day { font-size: .68rem; }
        .rt-row { flex-direction: column; gap: 2px; }
        .rt-row dt { flex: none; }
        .rt-submit { width: 100%; }
        .return-panel-body { padding: 14px; }
    }

    @media (prefers-reduced-motion: reduce) {
        .order-action-btn, .return-panel-collapse, .return-panel-inner,
        .rt-collapse, .rt-check, .rt-check::after, .rt-submit,
        .rt-choice-body, .rt-reason-body, .rt-step-dot { transition: none !important; }
        .return-panel-collapse .rt-day-dot,
        .return-panel-collapse.is-open .rt-day-dot,
        .return-panel-collapse.is-open .rt-day.is-today .rt-day-dot { animation: none !important; opacity: 1; }
        .rt-submit.is-loading::before { animation: none; }
    }
</style>

<?php if ($order): ?>
<?php
    $orderStatus      = (string)($order['status'] ?? '');
    $totalVal         = (float)($order['total'] ?? 0);
    $discVal          = (float)($order['discount'] ?? 0);
    $paid             = (($order['payment_status'] ?? '') === 'paid');
    $payMethod        = (string)($order['payment_method'] ?? '');
    $canCancel        = in_array($orderStatus, ['pending', 'confirmed'], true);
    $hasReturnedItems = !empty($returnedItems);
?>
<!-- ====================================================================
     CHI TIẾT ĐƠN HÀNG
     ==================================================================== -->

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h3 class="m-0">Đơn #<?= (int)$order['id'] ?> <?= badge($orderStatus) ?></h3>
    <span class="text-muted">Đặt lúc <?= !empty($order['created_at']) ? date('d/m/Y H:i', strtotime((string)$order['created_at'])) : '' ?></span>
</div>

<?php if ($orderStatus === 'cancelled'): ?>
    <?php
        $by = ['customer' => ' bởi bạn', 'admin' => ' bởi cửa hàng'][$order['cancelled_by'] ?? ''] ?? '';
    ?>
    <div class="alert alert-danger my-4">
        <div class="fw-bold">Đơn hàng đã bị hủy<?= e($by) ?></div>
        <div>Lý do: <?= !empty($order['cancel_reason']) ? e((string)$order['cancel_reason']) : 'Không có thông tin' ?></div>
        <?php if (!empty($order['cancelled_at'])): ?>
            <small class="text-muted">Thời gian hủy: <?= date('d/m/Y H:i', strtotime((string)$order['cancelled_at'])) ?></small>
        <?php endif; ?>
    </div>
<?php else: ?>
    <div class="row g-3 align-items-center mb-4">
        <div class="<?= $hasReturnedItems ? 'col-lg-8' : 'col-12' ?>">
            <div class="trk">
                <?php foreach ($stepKeys as $k => $s):
                    $class = $k < $current ? 'done' : ($k === $current ? 'current' : ''); ?>
                    <div class="trk-step <?= $class ?>">
                        <?= $k < $current ? '✔' : ($steps[$s] ?? '') ?> <?= e(STATUS[$s] ?? $s) ?>
                        <?php if ($k === $current): ?><small>Trạng thái hiện tại</small><?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <?php if ($hasReturnedItems): ?>
            <div class="col-lg-4">
                <div class="refund-side-box shadow-sm">
                    <div class="d-flex justify-content-between align-items-center gap-2 mb-2">
                        <span class="fw-bold text-primary">Trả hàng/Hoàn tiền</span>
                        <?php $rSt = (string)($returnReq['status'] ?? 'requested'); ?>
                        <span class="<?= RETURN_STATUS_PILL_CLASS[$rSt] ?? (RETURN_STATUS_BADGE[$rSt] ?? 'badge bg-secondary') ?>">
                            <?= e(RETURN_STATUS_TEXT[$rSt] ?? $rSt) ?>
                        </span>
                    </div>
                    <ul class="list-unstyled mb-0 small">
                        <?php foreach ($returnedItems as $ri): ?>
                            <li class="py-1 border-top">
                                <div class="fw-semibold"><?= e((string)($ri['product_name'] ?? '')) ?></div>
                                <div class="text-muted">
                                    <?= e((string)($ri['color'] ?? '')) ?> / <?= e((string)($ri['size'] ?? '')) ?>
                                    · SL hoàn: <strong><?= (int)($ri['quantity'] ?? 0) ?></strong>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php if ($orderStatus === 'shipping'): ?>
    <!-- Trạng thái Đang giao -->
    <div class="alert alert-info mb-4">
        <div class="fw-semibold">🚚 Đơn hàng đang trên đường giao</div>
        <div>Đơn hàng đang trên đường giao, liên hệ với cửa hàng để được hỗ trợ.</div>
    </div>
<?php endif; ?>

<div class="row g-3 mb-4">
    <div class="col-md-6">
        <div class="card shadow-sm h-100 info-card">
            <div class="card-body">
                <h5 class="card-title">📍 Thông tin giao hàng</h5>
                <dl class="mb-0">
                    <dt>Người nhận</dt><dd><?= e((string)($order['receiver_name'] ?? '')) ?></dd>
                    <dt>Số điện thoại</dt><dd><?= e((string)($order['phone'] ?? '')) ?></dd>
                    <dt>Địa chỉ</dt><dd class="mb-0"><?= e((string)($order['address'] ?? '')) ?></dd>
                </dl>
            </div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="card shadow-sm h-100 info-card">
            <div class="card-body">
                <h5 class="card-title">💳 Thanh toán</h5>
                <dl class="mb-0">
                    <dt>Phương thức</dt><dd><?= e(PAY[$payMethod] ?? $payMethod) ?></dd>
                    <dt>Trạng thái</dt>
                    <dd class="mb-0">
                        <span class="badge <?= $paid ? 'bg-success' : 'bg-warning text-dark' ?>">
                            <?= $paid ? 'Đã thanh toán' : 'Chưa thanh toán' ?>
                        </span>
                    </dd>
                </dl>
            </div>
        </div>
    </div>
</div>

<div class="card shadow-sm mb-4">
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Sản phẩm</th>
                    <th>Màu / Size</th>
                    <th class="text-end">Giá</th>
                    <th class="text-center">SL</th>
                    <th class="text-end">Thành tiền</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $i): ?>
                    <tr>
                        <td><?= e((string)($i['product_name'] ?? '')) ?></td>
                        <td><?= e((string)($i['color'] ?? '')) ?> / <?= e((string)($i['size'] ?? '')) ?></td>
                        <td class="text-end"><?= money((float)($i['price'] ?? 0)) ?></td>
                        <td class="text-center"><?= (int)($i['quantity'] ?? 0) ?></td>
                        <td class="text-end"><?= money((float)($i['subtotal'] ?? 0)) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="4" class="text-end text-muted">Tạm tính</td>
                    <td class="text-end"><?= money($totalVal + $discVal) ?></td>
                </tr>
                <tr>
                    <td colspan="4" class="text-end text-muted">
                        Giảm giá<?= !empty($order['coupon_code']) ? ' (' . e((string)$order['coupon_code']) . ')' : '' ?>
                    </td>
                    <td class="text-end text-danger">-<?= money($discVal) ?></td>
                </tr>
                <tr>
                    <td colspan="4" class="text-end fw-bold">Tổng cộng</td>
                    <td class="text-end fw-bold fs-5 text-danger"><?= money($totalVal) ?></td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>

<div class="order-action-bar">
    <div class="d-flex flex-wrap align-items-center gap-2">
        <a href="orders.php" class="btn btn-outline-dark order-action-btn">← Lịch sử đơn hàng</a>

        <?php if (!$paid && $payMethod !== 'cod' && $orderStatus !== 'cancelled'): ?>
            <a class="btn btn-success order-action-btn" href="pay.php?id=<?= (int)$order['id'] ?>">Thanh toán ngay</a>
        <?php endif; ?>

        <?php if ($canCancel): ?>
            <button type="button" class="btn btn-outline-danger order-action-btn" id="btnToggleCancel">Hủy đơn</button>
        <?php endif; ?>
    </div>

    <?php if ($orderStatus === 'delivered'): ?>
        <div>
            <button type="button"
                    class="btn btn-return-pastel order-action-btn<?= ($canSubmitReturn || $hasActiveReturn) ? '' : ' is-locked' ?>"
                    id="btnToggleReturnPanel" aria-expanded="false" aria-controls="returnPanel">
                Hoàn trả / Đổi hàng
            </button>
        </div>
    <?php endif; ?>
</div>

<?php if ($canCancel): ?>
    <!-- Khung chọn lý do hủy (áp dụng cho Chờ xác nhận & Đã xác nhận) -->
    <div class="card border-danger shadow-sm mt-3" id="cancelBox" style="display:none;">
        <div class="card-header text-danger fw-semibold">Hủy đơn hàng</div>
        <div class="card-body">
            <form method="post" onsubmit="return confirm('Xác nhận hủy đơn hàng này?')">
                <input type="hidden" name="action" value="cancel">
                <input type="hidden" name="id" value="<?= (int)$order['id'] ?>">

                <label class="form-label fw-semibold">Vui lòng cho biết lý do hủy đơn</label>
                <select name="reason" id="cancelReason" class="form-select mb-2" required>
                    <option value="">-- Chọn lý do --</option>
                    <?php foreach (CANCEL_REASONS as $r): ?>
                        <option value="<?= e($r) ?>"><?= e($r) ?></option>
                    <?php endforeach; ?>
                </select>

                <textarea name="reason_other" id="cancelOther" class="form-control mb-3" rows="2" maxlength="200"
                          placeholder="Nhập lý do của bạn" style="display:none"></textarea>

                <button class="btn btn-danger">Xác nhận hủy đơn</button>
            </form>
        </div>
    </div>

    <script>
        (function () {
            const btn = document.getElementById('btnToggleCancel');
            const box = document.getElementById('cancelBox');
            const sel = document.getElementById('cancelReason');
            const other = document.getElementById('cancelOther');
            if (btn && box) {
                btn.addEventListener('click', function () {
                    const isHidden = box.style.display === 'none';
                    box.style.display = isHidden ? 'block' : 'none';
                    if (isHidden) box.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                });
            }
            if (sel && other) {
                sel.addEventListener('change', function () {
                    const show = this.value === 'Lý do khác';
                    other.style.display = show ? 'block' : 'none';
                    other.required = show;
                });
            }
        })();
    </script>
<?php endif; ?>

<?php if ($orderStatus === 'delivered'): ?>
    <?php
        $win       = $returnWin;
        $retStatus = (string)($returnReq['status'] ?? '');

        /* --- Chip trạng thái thời hạn --- */
        if ($hasCompletedReturn) {
            $chipClass = 'is-ok';      $chipText = 'Đã xử lý xong';
        } elseif (!$win['allowed']) {
            $chipClass = 'is-expired'; $chipText = 'Đã hết hạn đổi trả';
        } elseif ($win['left'] === 1) {
            $chipClass = 'is-warn';    $chipText = 'Hôm nay là ngày cuối cùng';
        } else {
            $chipClass = 'is-ok';      $chipText = 'Ngày thứ ' . $win['day_no'] . '/' . RETURN_WINDOW_DAYS . ', còn ' . $win['left'] . ' ngày';
        }

        /* --- Hộp thông báo (chỉ hiện 1 thông báo phù hợp nhất) --- */
        $notice = null;
        if ($hasCompletedReturn) {
            $notice = ['is-success', '✅', 'Yêu cầu đã hoàn tất',
                'Đơn hàng này đã được xử lý hoàn trả / đổi hàng xong nên không thể gửi thêm yêu cầu mới.'];
        } elseif ($hasActiveReturn) {
            $notice = ['is-info', '⏳', 'Yêu cầu đang được xử lý',
                'Vui lòng chờ cửa hàng phản hồi. Bạn chưa thể gửi thêm yêu cầu mới cho đến khi yêu cầu này có kết quả.'];
        } elseif (!$win['allowed']) {
            $notice = ['is-warning', '⛔', 'Đã hết thời hạn hoàn trả / đổi hàng',
                'Đơn hàng đã quá ' . RETURN_WINDOW_DAYS . ' ngày kể từ ngày nhận hàng (hạn chót hết ngày '
                . date('d/m/Y', $win['last']) . '). Nếu cần hỗ trợ thêm, vui lòng liên hệ cửa hàng.'];
        }

        /* --- Tiến trình xử lý yêu cầu gần nhất --- */
        $rtFlow = $retStatus === 'rejected'
            ? [['requested', 'Đã gửi yêu cầu'], ['rejected', 'Bị từ chối']]
            : [['requested', 'Đã gửi yêu cầu'], ['approved', 'Cửa hàng duyệt'], ['completed', 'Hoàn tất']];
        $rtRank = ['requested' => 0, 'approved' => 1, 'rejected' => 1, 'completed' => 2][$retStatus] ?? 0;
    ?>
    <div id="returnBox"></div>
    <div class="return-panel-collapse" id="returnPanel" data-has-return="<?= $returnReq ? '1' : '0' ?>">
        <div class="return-panel-inner">
            <div class="return-panel-card">
                <div class="return-panel-header">
                    <span>Hoàn trả / Đổi hàng</span>
                    <?php if ($returnReq): ?>
                        <span class="<?= RETURN_STATUS_PILL_CLASS[$retStatus] ?? (RETURN_STATUS_BADGE[$retStatus] ?? 'badge bg-secondary') ?>">
                            <?= e(RETURN_STATUS_TEXT[$retStatus] ?? $retStatus) ?>
                        </span>
                    <?php endif; ?>
                </div>

                <div class="return-panel-body">

                    <!-- Dải 7 ngày đổi trả -->
                    <div class="rt-policy">
                        <div class="rt-policy-top">
                            <span class="rt-policy-title">Được đổi trả trong <?= RETURN_WINDOW_DAYS ?> ngày kể từ ngày nhận hàng</span>
                            <span class="rt-chip <?= $chipClass ?>"><?= e($chipText) ?></span>
                        </div>
                        <ol class="rt-days">
                            <?php for ($d = 1; $d <= RETURN_WINDOW_DAYS; $d++):
                                if (!$win['allowed'])        $dc = 'is-expired';
                                elseif ($d < $win['day_no']) $dc = 'is-past';
                                elseif ($d === $win['day_no']) $dc = 'is-today';
                                else                         $dc = '';
                                $dayTs = strtotime('+' . ($d - 1) . ' days', $win['start']);
                            ?>
                                <li class="rt-day <?= $dc ?>" style="--i:<?= $d - 1 ?>">
                                    <div class="rt-day-dot"><?= $d ?></div>
                                    <div><?= date('d/m', $dayTs) ?></div>
                                </li>
                            <?php endfor; ?>
                        </ol>
                        <p class="rt-policy-foot">
                            Nhận hàng ngày <strong><?= date('d/m/Y', $win['start']) ?></strong>,
                            hạn chót <strong>hết ngày <?= date('d/m/Y', $win['last']) ?></strong>.
                            Quá ngày thứ <?= RETURN_WINDOW_DAYS ?> sẽ không được đổi trả.
                        </p>
                    </div>

                    <?php if ($notice): ?>
                        <div class="rt-notice <?= $notice[0] ?>" role="status">
                            <span class="rt-notice-icon" aria-hidden="true"><?= $notice[1] ?></span>
                            <div>
                                <div class="rt-notice-title"><?= e($notice[2]) ?></div>
                                <div><?= e($notice[3]) ?></div>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if ($returnReq): ?>
                        <!-- Tiến trình + chi tiết yêu cầu gần nhất -->
                        <ol class="rt-steps" aria-label="Tiến trình xử lý yêu cầu">
                            <?php foreach ($rtFlow as $idx => $st):
                                if ($retStatus === 'completed')  $sc = 'is-done';
                                elseif ($st[0] === 'rejected')   $sc = 'is-rejected';
                                elseif ($idx < $rtRank)          $sc = 'is-done';
                                elseif ($idx === $rtRank)        $sc = 'is-current';
                                else                             $sc = '';
                                $mark = $sc === 'is-done' ? '✓' : ($sc === 'is-rejected' ? '✕' : (string)($idx + 1));
                            ?>
                                <li class="rt-step <?= $sc ?>">
                                    <div class="rt-step-dot"><?= $mark ?></div>
                                    <?= e($st[1]) ?>
                                </li>
                            <?php endforeach; ?>
                        </ol>

                        <dl class="rt-detail mb-3">
                            <div class="rt-row">
                                <dt>Hình thức xử lý</dt>
                                <dd><?= e(RETURN_TYPES[(string)($returnReq['type'] ?? 'return')] ?? (string)($returnReq['type'] ?? '')) ?></dd>
                            </div>
                            <div class="rt-row">
                                <dt>Lý do</dt>
                                <dd><?= e((string)($returnReq['reason'] ?? '')) ?></dd>
                            </div>
                            <?php if (!empty($returnReq['note'])): ?>
                                <div class="rt-row">
                                    <dt>Ghi chú thêm</dt>
                                    <dd><?= e((string)$returnReq['note']) ?></dd>
                                </div>
                            <?php endif; ?>
                            <?php if (!empty($returnReq['created_at'])): ?>
                                <div class="rt-row">
                                    <dt>Gửi lúc</dt>
                                    <dd><?= date('d/m/Y H:i', strtotime((string)$returnReq['created_at'])) ?></dd>
                                </div>
                            <?php endif; ?>
                        </dl>

                        <?php if (!empty($returnReq['admin_note'])): ?>
                            <div class="rt-reply<?= $retStatus === 'rejected' ? ' is-rejected' : '' ?>">
                                <div class="rt-reply-label"><?= $retStatus === 'rejected' ? 'Lý do cửa hàng từ chối' : 'Phản hồi từ cửa hàng' ?></div>
                                <div><?= e((string)$returnReq['admin_note']) ?></div>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>

                    <?php
                        $isResubmit  = ($retStatus === 'rejected');
                        $prevType    = (string)($returnReq['type'] ?? 'return');
                        $defaultType = ($isResubmit && isset(RETURN_TYPES[$prevType])) ? $prevType : 'return';
                    ?>

                    <?php if ($isResubmit): ?>
                        <!-- Yêu cầu bị từ chối: gợi ý các cách xử lý tiếp theo -->
                        <div class="rt-next">
                            <div class="rt-next-title">Bạn có thể làm gì tiếp theo?</div>
                            <div class="rt-next-grid">

                                <div class="rt-next-card <?= $win['allowed'] ? 'is-primary' : 'is-disabled' ?>">
                                    <div class="rt-next-icon" aria-hidden="true">📝</div>
                                    <div>
                                        <div class="rt-next-name">Gửi lại yêu cầu mới</div>
                                        <?php if ($win['allowed']): ?>
                                            <div class="rt-next-desc">
                                                Đọc kỹ lý do từ chối ở trên, chọn lý do chính xác hơn và mô tả rõ tình trạng sản phẩm.
                                                Bạn còn <strong><?= (int)$win['left'] ?> ngày</strong> (hết ngày <?= date('d/m/Y', $win['last']) ?>).
                                            </div>
                                            <button type="button" class="rt-next-btn" id="rtResubmitBtn"
                                                    aria-expanded="false" aria-controls="rtFormWrap">Soạn yêu cầu mới</button>
                                        <?php else: ?>
                                            <div class="rt-next-desc">Đơn đã quá <?= RETURN_WINDOW_DAYS ?> ngày kể từ ngày nhận hàng nên không thể gửi lại yêu cầu.</div>
                                            <div class="rt-next-off">Đã hết thời hạn đổi trả</div>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <div class="rt-next-card">
                                    <div class="rt-next-icon" aria-hidden="true">💬</div>
                                    <div>
                                        <div class="rt-next-name">Liên hệ cửa hàng</div>
                                        <div class="rt-next-desc">
                                            Nếu chưa đồng ý với lý do từ chối, hãy liên hệ để được giải thích hoặc hỗ trợ.
                                        </div>

                                        <div class="rt-next-actions">
                                            <?php if (STORE_CONTACT_PHONE !== ''): ?>
                                                <a class="rt-next-link is-strong" href="tel:<?= e(preg_replace('/\s+/', '', STORE_CONTACT_PHONE)) ?>">Gọi <?= e(STORE_CONTACT_PHONE) ?></a>
                                            <?php endif; ?>
                                            <?php if (STORE_CONTACT_EMAIL !== ''): ?>
                                                <a class="rt-next-link" href="mailto:<?= e(STORE_CONTACT_EMAIL) ?>?subject=<?= rawurlencode('Hỗ trợ yêu cầu hoàn trả đơn #' . (int)$order['id']) ?>">Gửi email</a>
                                            <?php endif; ?>
                                            <?php if (STORE_CONTACT_PHONE === '' && STORE_CONTACT_EMAIL === ''): ?>
                                                <span class="rt-next-off">Vui lòng liên hệ qua kênh hỗ trợ của cửa hàng.</span>
                                            <?php endif; ?>
                                        </div>

                                        <div class="rt-next-tips">
                                            <div class="rt-next-tips-title">Chuẩn bị sẵn khi liên hệ</div>
                                            <ul>
                                                <li>
                                                    Mã đơn hàng <strong>#<?= (int)$order['id'] ?></strong>
                                                    <button type="button" class="rt-copy" data-copy="#<?= (int)$order['id'] ?>">Sao chép</button>
                                                </li>
                                                <li>Ảnh hoặc video chụp rõ tình trạng sản phẩm</li>
                                                <li>Lý do bạn muốn hoàn trả hoặc đổi hàng</li>
                                                <li>Sản phẩm còn đủ hộp, tem mác (nếu có)</li>
                                            </ul>
                                        </div>
                                    </div>
                                </div>

                            </div>
                        </div>

                        <script>
                            (function () {
                                document.querySelectorAll('.rt-copy').forEach(function (b) {
                                    b.addEventListener('click', function () {
                                        const text = b.dataset.copy || '';
                                        const done = function () {
                                            const old = b.textContent;
                                            b.textContent = 'Đã sao chép';
                                            b.classList.add('is-done');
                                            setTimeout(function () { b.textContent = old; b.classList.remove('is-done'); }, 1600);
                                        };
                                        if (navigator.clipboard && window.isSecureContext) {
                                            navigator.clipboard.writeText(text).then(done);
                                        } else {
                                            const ta = document.createElement('textarea');
                                            ta.value = text; ta.style.position = 'fixed'; ta.style.opacity = '0';
                                            document.body.appendChild(ta); ta.select();
                                            try { document.execCommand('copy'); done(); } catch (e) {}
                                            document.body.removeChild(ta);
                                        }
                                    });
                                });
                            })();
                        </script>
                    <?php endif; ?>

                    <?php if ($canSubmitReturn): ?>
                        <!-- Form gửi yêu cầu mới (chỉ hiện khi còn hạn, chưa có yêu cầu đang xử lý / đã hoàn tất) -->
                        <div class="rt-collapse<?= $isResubmit ? '' : ' is-open' ?>" id="rtFormWrap"<?= $isResubmit ? ' inert' : '' ?>>
                        <div>
                        <?php if ($isResubmit): ?>
                            <div class="rt-resubmit-title">Gửi yêu cầu mới cho đơn #<?= (int)$order['id'] ?></div>
                        <?php endif; ?>
                        <form method="post" id="returnForm" class="rt-form">
                            <input type="hidden" name="action" value="return_request">
                            <input type="hidden" name="id" value="<?= (int)$order['id'] ?>">

                            <!-- Bước 1: Hình thức -->
                            <div class="rt-section">
                                <div class="rt-label"><span class="rt-num">1</span> Bạn muốn xử lý như thế nào?</div>
                                <div class="rt-choice-grid">
                                    <?php foreach (RETURN_TYPE_META as $tKey => $meta): ?>
                                        <label class="rt-choice">
                                            <input type="radio" name="return_type" value="<?= e($tKey) ?>"
                                                   data-hint="<?= e($meta['hint']) ?>" <?= $tKey === $defaultType ? 'checked' : '' ?>>
                                            <span class="rt-choice-body">
                                                <span class="rt-choice-icon" aria-hidden="true"><?= $meta['icon'] ?></span>
                                                <span class="rt-choice-text">
                                                    <span class="rt-choice-title"><?= e($meta['title']) ?></span>
                                                    <span class="rt-choice-desc"><?= e($meta['desc']) ?></span>
                                                </span>
                                                <span class="rt-check" aria-hidden="true"></span>
                                            </span>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <!-- Bước 2: Lý do -->
                            <div class="rt-section">
                                <div class="rt-label"><span class="rt-num">2</span> Lý do của bạn là gì?</div>
                                <div class="rt-reasons" role="radiogroup" aria-label="Lý do hoàn trả">
                                    <?php foreach (RETURN_REASONS as $rr): ?>
                                        <label class="rt-reason">
                                            <input type="radio" name="return_reason" value="<?= e($rr) ?>" required>
                                            <span class="rt-reason-body">
                                                <span class="rt-check" aria-hidden="true"></span>
                                                <span><?= e($rr) ?></span>
                                            </span>
                                        </label>
                                    <?php endforeach; ?>
                                </div>

                                <div class="rt-collapse" id="rtOtherWrap">
                                    <div>
                                        <textarea name="return_reason_other" id="returnReasonOther" class="form-control" rows="2"
                                                  maxlength="200" placeholder="Nhập lý do hoàn trả chi tiết"></textarea>
                                        <div class="rt-counter"><span data-count-for="returnReasonOther">0</span>/200</div>
                                    </div>
                                </div>
                            </div>

                            <!-- Bước 3: Ghi chú -->
                            <div class="rt-section">
                                <div class="rt-label">
                                    <span class="rt-num">3</span> Ghi chú thêm <span class="rt-optional">(không bắt buộc)</span>
                                </div>
                                <input type="text" name="note" id="rtNote" class="form-control" maxlength="255"
                                       placeholder="<?= e(RETURN_TYPE_META['return']['hint']) ?>">
                                <div class="rt-counter"><span data-count-for="rtNote">0</span>/255</div>
                            </div>

                            <div class="rt-footer">
                                <span class="rt-hint" id="rtHint" aria-live="polite">Vui lòng chọn lý do hoàn trả</span>
                                <button type="submit" class="rt-submit" id="rtSubmit"><span class="rt-submit-label">Gửi yêu cầu</span></button>
                            </div>
                        </form>
                        </div>
                        </div>

                        <script>
                            (function () {
                                const form = document.getElementById('returnForm');
                                if (!form) return;

                                const btn       = document.getElementById('rtSubmit');
                                const label     = btn.querySelector('.rt-submit-label');
                                const hint      = document.getElementById('rtHint');
                                const otherWrap = document.getElementById('rtOtherWrap');
                                const other     = document.getElementById('returnReasonOther');
                                const note      = document.getElementById('rtNote');
                                const reasons   = form.querySelectorAll('input[name="return_reason"]');
                                const types     = form.querySelectorAll('input[name="return_type"]');

                                function checkedValue(list) {
                                    for (const el of list) if (el.checked) return el.value;
                                    return '';
                                }

                                function validate() {
                                    const reason = checkedValue(reasons);
                                    let msg = '';
                                    if (!reason) {
                                        msg = 'Vui lòng chọn lý do hoàn trả';
                                    } else if (reason === 'Lý do khác' && other.value.trim() === '') {
                                        msg = 'Vui lòng nhập lý do chi tiết';
                                    }
                                    btn.disabled = msg !== '';
                                    hint.textContent = msg || 'Đã đủ thông tin, bạn có thể gửi yêu cầu.';
                                    hint.classList.toggle('is-ok', msg === '');
                                }

                                function syncOther() {
                                    const show = checkedValue(reasons) === 'Lý do khác';
                                    otherWrap.classList.toggle('is-open', show);
                                    other.required = show;
                                    return show;
                                }

                                function syncPlaceholder() {
                                    for (const t of types) {
                                        if (t.checked && t.dataset.hint) note.placeholder = t.dataset.hint;
                                    }
                                }

                                function updateCounters() {
                                    form.querySelectorAll('[data-count-for]').forEach(function (span) {
                                        const field = document.getElementById(span.dataset.countFor);
                                        if (field) span.textContent = field.value.length;
                                    });
                                }

                                reasons.forEach(function (r) {
                                    r.addEventListener('change', function () {
                                        if (syncOther()) setTimeout(function () { other.focus({ preventScroll: true }); }, 280);
                                        validate();
                                    });
                                });
                                types.forEach(function (t) { t.addEventListener('change', syncPlaceholder); });
                                other.addEventListener('input', function () { updateCounters(); validate(); });
                                note.addEventListener('input', updateCounters);

                                form.addEventListener('submit', function (ev) {
                                    if (btn.disabled) { ev.preventDefault(); return; }
                                    if (!confirm('Xác nhận gửi yêu cầu hoàn trả đơn hàng này?')) {
                                        ev.preventDefault();
                                        return;
                                    }
                                    btn.classList.add('is-loading');
                                    label.textContent = 'Đang gửi...';
                                    setTimeout(function () { btn.disabled = true; }, 0); // chống bấm 2 lần
                                });

                                // Khởi tạo (kể cả khi trình duyệt khôi phục lại lựa chọn cũ)
                                syncOther(); syncPlaceholder(); updateCounters(); validate();
                            })();
                        </script>

                        <script>
                            (function () {
                                const btn  = document.getElementById('rtResubmitBtn');
                                const wrap = document.getElementById('rtFormWrap');
                                if (!btn || !wrap) return;
                                btn.addEventListener('click', function () {
                                    const open = !wrap.classList.contains('is-open');
                                    wrap.classList.toggle('is-open', open);
                                    if (open) wrap.removeAttribute('inert'); else wrap.setAttribute('inert', '');
                                    btn.setAttribute('aria-expanded', open ? 'true' : 'false');
                                    btn.textContent = open ? 'Thu gọn biểu mẫu' : 'Soạn yêu cầu mới';
                                    if (open) setTimeout(function () { wrap.scrollIntoView({ behavior: 'smooth', block: 'start' }); }, 150);
                                });
                            })();
                        </script>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <script>
        (function () {
            const btn   = document.getElementById('btnToggleReturnPanel');
            const panel = document.getElementById('returnPanel');
            if (!btn || !panel) return;

            function setOpen(open, scrollIntoView) {
                panel.classList.toggle('is-open', open);
                btn.setAttribute('aria-expanded', open ? 'true' : 'false');
                if (open && scrollIntoView) {
                    setTimeout(function () {
                        panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                    }, 120);
                }
            }

            btn.addEventListener('click', function () {
                const nextState = !panel.classList.contains('is-open');
                setOpen(nextState, nextState);
            });

            if (window.location.hash === '#returnBox' || window.location.hash === '#returnPanel' || panel.dataset.hasReturn === '1') {
                setOpen(true, false);
            }
        })();
    </script>
<?php endif; ?>

<?php else: ?>
<!-- ====================================================================
     LỊCH SỬ ĐƠN HÀNG
     ==================================================================== -->

<h3 class="mb-3">Lịch sử đơn hàng</h3>

<?php if (!$orders): ?>
    <div class="alert alert-secondary">Bạn chưa có đơn hàng nào.</div>
<?php else: ?>
    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Mã</th>
                        <th>Ngày đặt</th>
                        <th class="text-end">Tổng tiền</th>
                        <th>Thanh toán</th>
                        <th>Trạng thái</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($orders as $r): $isPaid = (($r['payment_status'] ?? '') === 'paid'); ?>
                        <tr>
                            <td class="fw-semibold">#<?= (int)$r['id'] ?></td>
                            <td><?= !empty($r['created_at']) ? date('d/m/Y H:i', strtotime((string)$r['created_at'])) : '' ?></td>
                            <td class="text-end"><?= money((float)($r['total'] ?? 0)) ?></td>
                            <td>
                                <span class="badge <?= $isPaid ? 'bg-success' : 'bg-warning text-dark' ?>">
                                    <?= $isPaid ? 'Đã thanh toán' : 'Chưa thanh toán' ?>
                                </span>
                            </td>
                            <td><?= badge((string)($r['status'] ?? '')) ?></td>
                            <td class="text-end">
                                <a class="btn btn-sm btn-outline-dark" href="?id=<?= (int)$r['id'] ?>">Chi tiết</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<?php endif; ?>

<?php include 'includes/footer.php'; ?>