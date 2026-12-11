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

const RETURN_TYPES = [
    'return'   => 'Hoàn trả hàng / Hoàn tiền',
    'exchange' => 'Đổi hàng (đổi size / màu / sản phẩm)',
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
    'rejected'  => 'badge bg-danger',
    'completed' => 'badge bg-success',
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

    // 1B. Hoàn trả đơn hàng: chỉ cho phép khi đơn đã 'delivered'
    if ($action === 'return_request') {
        $retType = (string)($_POST['return_type'] ?? 'return');
        if (!isset(RETURN_TYPES[$retType])) {
            $retType = 'return';
        }
        $retReason = read_return_reason(RETURN_REASONS);
        $retNote   = mb_substr(trim((string)($_POST['note'] ?? '')), 0, 255, 'UTF-8');

        $targetOrder = q("SELECT id, status FROM orders WHERE id=? AND user_id=?", [$oid, $uid])->fetch();
        if (!$targetOrder || ($targetOrder['status'] ?? '') !== 'delivered') {
            flash('Chỉ có thể gửi yêu cầu hoàn trả cho đơn hàng đã giao.', 'danger');
            redirect("orders.php?id=$oid");
        }

        if ($retReason === '') {
            flash('Vui lòng chọn hoặc nhập lý do hoàn trả.', 'danger');
            redirect("orders.php?id=$oid");
        }

        ensure_order_returns_ready();

        $existingOpen = q(
            "SELECT id FROM order_returns
             WHERE order_id=? AND status IN ('requested', 'approved')
             ORDER BY id DESC LIMIT 1",
            [$oid]
        )->fetch();

        if ($existingOpen) {
            flash('Đơn hàng này đang có yêu cầu hoàn trả đang được xử lý.', 'warning');
            redirect("orders.php?id=$oid");
        }

        q(
            "INSERT INTO order_returns (order_id, user_id, type, reason, note, status, created_at)
             VALUES (?, ?, ?, ?, ?, 'requested', NOW())",
            [$oid, $uid, $retType, $retReason, $retNote !== '' ? $retNote : null]
        );

        flash('Đã gửi yêu cầu hoàn trả đơn hàng. Cửa hàng sẽ sớm phản hồi.');
        redirect("orders.php?id=$oid");
    }
}

/* ====================================================================
2. LẤY DỮ LIỆU (làm trước khi xuất HTML để redirect luôn hoạt động)
   ==================================================================== */
$orderId       = (int)($_GET['id'] ?? 0);
$order         = null;
$items         = [];
$orders        = [];
$returnReq     = null;
$returnedItems = [];
$steps         = [
    'pending'   => '🕒',
    'confirmed' => '📋',
    'shipping'  => '🚚',
    'delivered' => '✅',
];
$stepKeys      = array_keys($steps);
$current       = -1;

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
        $hasReturnTable = (int)q(
            "SELECT COUNT(*) FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'order_returns'"
        )->fetchColumn();
        if ($hasReturnTable > 0) {
            $returnReq = q(
                "SELECT * FROM order_returns WHERE order_id=? ORDER BY id DESC LIMIT 1",
                [(int)$order['id']]
            )->fetch();

            // Chỉ lấy sản phẩm bị hoàn trả khi yêu cầu thuộc loại 'return'
            if ($returnReq && (string)($returnReq['type'] ?? '') === 'return') {
                $returnedItems = $items;
            }
        }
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

    /* ----- Nhãn trạng thái Chờ cửa hàng duyệt & Đã duyệt to rõ ----- */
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
        background: #fef08a;
        color: #713f12;
        border: 1.5px solid #eab308;
        box-shadow: 0 2px 8px rgba(234, 179, 8, .22);
    }
    .return-status-pill.is-approved {
        background: #bae6fd;
        color: #0c4a6e;
        border: 1.5px solid #0284c7;
        box-shadow: 0 2px 8px rgba(2, 132, 199, .22);
    }

    /* ----- Thanh thao tác cân xứng 2 bên ----- */
    .order-action-bar {
        display: flex;
        flex-wrap: wrap;
        justify-content: space-between;
        align-items: center;
        gap: 12px;
    }
    .order-action-btn {
        min-height: 42px;
        padding: 9px 20px;
        font-weight: 600;
        border-radius: 10px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
        transition: all .2s ease;
    }

    /* Nút Hoàn trả / Đổi hàng màu xanh pastel nhạt nhẹ, không icon */
    .btn-return-pastel {
        background-color: #e6f4f1;
        color: #134e4a;
        border: 1.5px solid #9dd6ca;
    }
    .btn-return-pastel:hover,
    .btn-return-pastel:focus,
    .btn-return-pastel[aria-expanded="true"] {
        background-color: #d2ece6;
        color: #0f3d3a;
        border-color: #7cc4b6;
        box-shadow: 0 4px 12px rgba(19, 78, 74, .1);
    }

    /* ----- Bảng form Hoàn trả / Đổi hàng với hiệu ứng cuộn xuống mượt ----- */
    .return-panel-collapse {
        display: grid;
        grid-template-rows: 0fr;
        opacity: 0;
        margin-top: 0;
        transition:
            grid-template-rows .38s cubic-bezier(.22, 1, .36, 1),
            opacity .28s ease,
            margin-top .38s cubic-bezier(.22, 1, .36, 1);
    }
    .return-panel-collapse.is-open {
        grid-template-rows: 1fr;
        opacity: 1;
        margin-top: 16px;
    }
    .return-panel-inner {
        overflow: hidden;
        transform: translateY(-8px);
        transition: transform .38s cubic-bezier(.22, 1, .36, 1);
    }
    .return-panel-collapse.is-open .return-panel-inner {
        transform: translateY(0);
    }
    .return-panel-card {
        border: 1.5px solid #b7e4da;
        border-radius: 14px;
        background: linear-gradient(180deg, #f4fbf9 0%, #ffffff 100%);
        box-shadow: 0 8px 24px rgba(19, 78, 74, .06);
        overflow: hidden;
    }
    .return-panel-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 12px;
        padding: 13px 18px;
        background: #e6f4f1;
        border-bottom: 1px solid #c7ebe3;
        font-weight: 700;
        font-size: 1.05rem;
        color: #134e4a;
    }
    .return-panel-body {
        padding: 18px;
    }

    @media (prefers-reduced-motion: reduce) {
        .order-action-btn,
        .return-panel-collapse,
        .return-panel-inner {
            transition: none !important;
        }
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
                    <td class="text-end"><?= money($totalVal + $discVal - (int)($order['shipping_fee'] ?? 0)) ?></td>
                </tr>
                <tr>
                    <td colspan="4" class="text-end text-muted">
                        <?= e(SHIP[$order['shipping_method'] ?? 'standard']['name'] ?? 'Phí giao hàng') ?>
                    </td>
                    <td class="text-end"><?= money((int)($order['shipping_fee'] ?? 0)) ?></td>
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
            <button type="button" class="btn btn-return-pastel order-action-btn" id="btnToggleReturnPanel" aria-expanded="false" aria-controls="returnPanel">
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
    <!-- Bảng Hoàn trả / Đổi hàng mở ra mượt mà khi bấm nút bên phải -->
    <?php
        $retStatus       = (string)($returnReq['status'] ?? '');
        $hasActiveReturn = $returnReq && in_array($retStatus, ['requested', 'approved'], true);
    ?>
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
                    <?php if ($returnReq): ?>
                        <div class="mb-3 p-3 bg-white rounded border">
                            <div><strong>Hình thức xử lý:</strong> <?= e(RETURN_TYPES[(string)($returnReq['type'] ?? 'return')] ?? (string)($returnReq['type'] ?? '')) ?></div>
                            <div class="mt-1"><strong>Lý do hoàn trả:</strong> <?= e((string)($returnReq['reason'] ?? '')) ?></div>
                            <?php if (!empty($returnReq['note'])): ?>
                                <div class="mt-1"><strong>Ghi chú thêm:</strong> <?= e((string)$returnReq['note']) ?></div>
                            <?php endif; ?>
                            <?php if (!empty($returnReq['admin_note'])): ?>
                                <div class="mt-1"><strong>Phản hồi từ cửa hàng:</strong> <?= e((string)$returnReq['admin_note']) ?></div>
                            <?php endif; ?>
                            <?php if (!empty($returnReq['created_at'])): ?>
                                <small class="text-muted d-block mt-1">
                                    Gửi lúc <?= date('d/m/Y H:i', strtotime((string)$returnReq['created_at'])) ?>
                                </small>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <?php if (!$hasActiveReturn): ?>
                        <form method="post" onsubmit="return confirm('Xác nhận gửi yêu cầu hoàn trả đơn hàng này?')">
                            <input type="hidden" name="action" value="return_request">
                            <input type="hidden" name="id" value="<?= (int)$order['id'] ?>">

                            <div class="mb-3">
                                <label class="form-label fw-semibold">Hình thức xử lý</label>
                                <select name="return_type" class="form-select">
                                    <?php foreach (RETURN_TYPES as $tKey => $tLabel): ?>
                                        <option value="<?= e($tKey) ?>"><?= e($tLabel) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="mb-3">
                                <label class="form-label fw-semibold">Lý do hoàn trả</label>
                                <select name="return_reason" id="returnReason" class="form-select" required>
                                    <option value="">-- Chọn lý do hoàn trả --</option>
                                    <?php foreach (RETURN_REASONS as $rr): ?>
                                        <option value="<?= e($rr) ?>"><?= e($rr) ?></option>
                                    <?php endforeach; ?>
                                </select>

                                <textarea name="return_reason_other" id="returnReasonOther" class="form-control mt-2" rows="2" maxlength="200"
                                          placeholder="Nhập lý do hoàn trả chi tiết" style="display:none"></textarea>
                            </div>

                            <div class="mb-3">
                                <label class="form-label fw-semibold">Ghi chú thêm</label>
                                <input type="text" name="note" class="form-control" maxlength="255"
                                       placeholder="Ví dụ: Đổi sang size 42 hoặc mô tả tình trạng sản phẩm">
                            </div>

                            <button class="btn btn-return-pastel fw-semibold px-4">Gửi yêu cầu hoàn trả</button>
                        </form>

                        <script>
                            (function () {
                                const rSel = document.getElementById('returnReason');
                                const rOther = document.getElementById('returnReasonOther');
                                if (!rSel || !rOther) return;
                                rSel.addEventListener('change', function () {
                                    const show = this.value === 'Lý do khác';
                                    rOther.style.display = show ? 'block' : 'none';
                                    rOther.required = show;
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