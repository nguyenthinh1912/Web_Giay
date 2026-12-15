<?php
include '_h.php';

/* ====================================================================
   CẤU HÌNH TRẠNG THÁI & HOÀN / ĐỔI HÀNG
   ==================================================================== */

// Luồng trạng thái hợp lệ: chỉ được chuyển lần lượt từng bước theo mũi tên
const ORDER_FLOW = ['pending', 'confirmed', 'shipping', 'delivered'];

// Biểu tượng của từng bước trên thanh trạng thái
const STEP_ICON = [
    'pending'   => '🕒',
    'confirmed' => '📋',
    'shipping'  => '🚚',
    'delivered' => '✅',
];

// Chữ trên nút khi chuyển sang từng trạng thái
const NEXT_LABEL = [
    'confirmed' => 'Xác nhận đơn hàng',
    'shipping'  => 'Bắt đầu giao hàng',
    'delivered' => 'Xác nhận đã giao',
];

// Các lý do admin có thể chọn khi hủy đơn
const ADMIN_CANCEL_REASONS = [
    'Sản phẩm đã hết hàng',
    'Khách hàng yêu cầu hủy',
    'Không liên lạc được với khách hàng',
    'Địa chỉ giao hàng không hợp lệ',
    'Nghi ngờ đơn hàng ảo / gian lận',
    'Lý do khác',
];

const ADMIN_RETURN_TYPES = [
    'return'   => 'Hoàn trả hàng / Hoàn tiền',
    'exchange' => 'Đổi hàng (đổi size / màu / sản phẩm)',
];

// Tên ngắn hiển thị trong danh sách
const ADMIN_RETURN_TYPE_SHORT = [
    'return'   => 'Hoàn tiền',
    'exchange' => 'Đổi hàng',
];

const ADMIN_RETURN_STATUS_TEXT = [
    'requested' => 'Chờ duyệt',
    'approved'  => 'Đã duyệt',
    'rejected'  => 'Từ chối',
    'completed' => 'Hoàn tất',
];

const ADMIN_RETURN_STATUS_BADGE = [
    'requested' => 'bg-warning text-dark',
    'approved'  => 'bg-info text-dark',
    'rejected'  => 'bg-danger',
    'completed' => 'bg-success',
];

// Yêu cầu hoàn trả chỉ được chuyển theo các bước hợp lệ này (Từ chối / Hoàn tất là trạng thái kết thúc)
const ADMIN_RETURN_TRANSITIONS = [
    'requested' => ['approved', 'rejected'],
    'approved'  => ['approved', 'completed', 'rejected'], // approved -> approved = chỉ cập nhật ghi chú
];

/** Đảm bảo bảng order_returns tồn tại trước khi truy vấn/cập nhật. */
function admin_ensure_returns_table(): void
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
 * Đảm bảo bảng orders có cột delivered_at (ngày giờ giao hàng thành công).
 * Cột này dùng để tính hạn 7 ngày hoàn trả / đổi hàng ở phía khách.
 * Lần đầu chạy sẽ tự thêm cột và điền tạm cho các đơn đã giao trước đó
 * (lấy updated_at, nếu không có thì lấy created_at).
 */
function admin_ensure_delivered_at(): bool
{
    static $ok = null;
    if ($ok !== null) {
        return $ok;
    }

    try {
        $hasCol = function (string $col): bool {
            return (int)q(
                "SELECT COUNT(*) FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = ?",
                [$col]
            )->fetchColumn() > 0;
        };

        if (!$hasCol('delivered_at')) {
            q("ALTER TABLE `orders` ADD COLUMN `delivered_at` DATETIME NULL DEFAULT NULL");
            $src = $hasCol('updated_at') ? 'COALESCE(updated_at, created_at)' : 'created_at';
            q("UPDATE orders SET delivered_at = $src WHERE status = 'delivered' AND delivered_at IS NULL");
        }
        return $ok = true;
    } catch (Throwable $e) {
        return $ok = false;
    }
}

/** Đọc lý do hủy từ form. Trả về chuỗi rỗng nếu chưa chọn / chưa nhập. */
function read_cancel_reason(array $allowed): string
{
    $reason = trim((string)($_POST['reason'] ?? ''));
    if ($reason === '' || !in_array($reason, $allowed, true)) return '';

    if ($reason === 'Lý do khác') {
        $other = trim((string)($_POST['reason_other'] ?? ''));
        if ($other === '') return '';
        $reason = 'Lý do khác: ' . $other;
    }
    return mb_substr($reason, 0, 255, 'UTF-8');
}

/**
 * Đổi trạng thái đơn hàng.
 * Trả về [nội dung thông báo, loại thông báo].
 */
function change_order_status(int $id, string $newStatus, string $reason = ''): array
{
    if ($id <= 0) {
        return ['Đơn hàng không hợp lệ.', 'danger'];
    }

    $order = q("SELECT status FROM orders WHERE id = ?", [$id])->fetch();

    // 1. Dữ liệu không hợp lệ
    if (!$order || !isset(STATUS[$newStatus])) {
        return ['Trạng thái không hợp lệ.', 'danger'];
    }

    $old = (string)($order['status'] ?? '');

    // 2. Đơn đã kết thúc thì không được đổi nữa
    if (in_array($old, ['cancelled', 'delivered'], true)) {
        return ['Đơn hàng đã kết thúc, không thể thay đổi.', 'danger'];
    }

    // 3. Không đổi gì
    if ($newStatus === $old) {
        return ['Trạng thái không thay đổi.', 'info'];
    }

    // 4. Hủy đơn: trả lại tồn kho
    if ($newStatus === 'cancelled') {
        if ($reason === '') {
            return ['Vui lòng chọn hoặc nhập lý do hủy đơn.', 'danger'];
        }
        if (function_exists('ensure_schema_columns')) {
            ensure_schema_columns();
        }
        q(
            "UPDATE orders
             SET status = ?, cancel_reason = ?, cancelled_by = 'admin', cancelled_at = NOW()
             WHERE id = ?",
            [$newStatus, $reason, $id]
        );
        if (function_exists('restore_stock')) {
            restore_stock($id);
        }
        return ['Đã hủy đơn hàng.', 'success'];
    }

    // 5. Chuyển đúng bước kế tiếp trong luồng
    $oldPos = array_search($old, ORDER_FLOW, true);
    $newPos = array_search($newStatus, ORDER_FLOW, true);

    if ($oldPos !== false && $newPos !== false && $newPos === $oldPos + 1) {
        q("UPDATE orders SET status = ? WHERE id = ?", [$newStatus, $id]);

        // Giao thành công: đánh dấu đã thanh toán + ghi lại thời điểm giao (mốc tính 7 ngày đổi trả)
        if ($newStatus === 'delivered') {
            q("UPDATE orders SET payment_status = 'paid' WHERE id = ?", [$id]);
            if (admin_ensure_delivered_at()) {
                q("UPDATE orders SET delivered_at = NOW() WHERE id = ?", [$id]);
            }
        }
        return ['Đã cập nhật trạng thái.', 'success'];
    }

    // 6. Nhảy cóc bước
    return ['Bạn phải cập nhật đúng thứ tự trạng thái đơn hàng.', 'danger'];
}

/**
 * Cập nhật trạng thái yêu cầu hoàn / đổi hàng của khách.
 *  - Chỉ chuyển theo ADMIN_RETURN_TRANSITIONS.
 *  - Từ chối bắt buộc phải có lý do để khách nhìn thấy.
 *  - $keepNote = true: nếu ghi chú để trống thì giữ nguyên ghi chú cũ (dùng cho nút bấm nhanh ở danh sách).
 * Trả về [nội dung thông báo, loại thông báo].
 */
function update_return_request(int $orderId, int $returnId, string $retStatus, string $adminNote, bool $keepNote = false): array
{
    if ($orderId <= 0 || $returnId <= 0 || !isset(ADMIN_RETURN_STATUS_TEXT[$retStatus]) || $retStatus === 'requested') {
        return ['Thao tác hoàn trả không hợp lệ.', 'danger'];
    }

    admin_ensure_returns_table();

    $req = q(
        "SELECT id, status FROM order_returns WHERE id = ? AND order_id = ?",
        [$returnId, $orderId]
    )->fetch();

    if (!$req) {
        return ['Không tìm thấy yêu cầu hoàn trả.', 'danger'];
    }

    $from = (string)($req['status'] ?? '');
    if (!in_array($retStatus, ADMIN_RETURN_TRANSITIONS[$from] ?? [], true)) {
        return [
            'Yêu cầu này đang ở trạng thái "' . (ADMIN_RETURN_STATUS_TEXT[$from] ?? $from) . '" nên không thể chuyển sang "'
            . ADMIN_RETURN_STATUS_TEXT[$retStatus] . '".',
            'danger',
        ];
    }

    if ($retStatus === 'rejected' && $adminNote === '') {
        return ['Vui lòng nhập lý do từ chối để khách hàng biết.', 'danger'];
    }

    if ($keepNote && $adminNote === '') {
        q("UPDATE order_returns SET status = ? WHERE id = ? AND order_id = ?", [$retStatus, $returnId, $orderId]);
    } else {
        q(
            "UPDATE order_returns SET status = ?, admin_note = ? WHERE id = ? AND order_id = ?",
            [$retStatus, $adminNote !== '' ? $adminNote : null, $returnId, $orderId]
        );
    }

    $msg = [
        'approved'  => $from === 'approved' ? 'Đã lưu ghi chú phản hồi cho khách.' : 'Đã duyệt yêu cầu hoàn trả / đổi hàng.',
        'rejected'  => 'Đã từ chối yêu cầu hoàn trả / đổi hàng.',
        'completed' => 'Đã hoàn tất yêu cầu hoàn trả / đổi hàng.',
    ][$retStatus] ?? 'Đã cập nhật yêu cầu hoàn trả / đổi hàng.';

    return [$msg, 'success'];
}

/** Sinh form nhỏ (nút bấm nhanh) xử lý yêu cầu hoàn trả ngay trong danh sách đơn. */
function admin_return_quick_form(array $row, string $to, string $label, string $btnClass, string $msg, bool $needReason, string $fStatus, string $fRet): string
{
    $attr = $needReason
        ? 'data-prompt="' . e($msg) . '"'
        : 'data-confirm="' . e($msg) . '"';

    return '<form method="post" class="m-0 js-ret-quick" ' . $attr . '>'
        . '<input type="hidden" name="form_action" value="return_status">'
        . '<input type="hidden" name="id" value="' . (int)$row['id'] . '">'
        . '<input type="hidden" name="return_id" value="' . (int)$row['ret_id'] . '">'
        . '<input type="hidden" name="return_status" value="' . e($to) . '">'
        . '<input type="hidden" name="admin_note" value="">'
        . '<input type="hidden" name="keep_note" value="1">'
        . '<input type="hidden" name="from_list" value="1">'
        . '<input type="hidden" name="f_status" value="' . e($fStatus) . '">'
        . '<input type="hidden" name="f_ret" value="' . e($fRet) . '">'
        . '<button class="btn btn-sm ' . $btnClass . '">' . e($label) . '</button>'
        . '</form>';
}

// Đảm bảo có cột delivered_at (chỉ tốn 1 truy vấn nhỏ mỗi lần tải trang)
admin_ensure_delivered_at();

/* ====================================================================
1. XỬ LÝ FORM (đổi trạng thái đơn & xử lý yêu cầu hoàn/đổi hàng)
   ==================================================================== */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $id        = (int)($_POST['id'] ?? 0);
    $formAct   = (string)($_POST['form_action'] ?? 'order_status');

    if ($formAct === 'return_status') {
        $returnId  = (int)($_POST['return_id'] ?? 0);
        $retStatus = (string)($_POST['return_status'] ?? '');
        $adminNote = mb_substr(trim((string)($_POST['admin_note'] ?? '')), 0, 255, 'UTF-8');
        $keepNote  = !empty($_POST['keep_note']);

        [$message, $type] = update_return_request($id, $returnId, $retStatus, $adminNote, $keepNote);
        flash($message, $type);

        // Bấm từ danh sách → quay lại danh sách, giữ nguyên bộ lọc đang chọn
        if (!empty($_POST['from_list'])) {
            $qs = [];
            $fs = (string)($_POST['f_status'] ?? '');
            if ($fs !== '' && isset(STATUS[$fs])) {
                $qs['status'] = $fs;
            }
            if ((string)($_POST['f_ret'] ?? '') === 'pending') {
                $qs['ret'] = 'pending';
            }
            redirect('orders.php' . ($qs ? '?' . http_build_query($qs) : ''));
        }

        redirect('orders.php' . ($id > 0 ? '?id=' . $id : ''));
    }

    $newStatus = (string)($_POST['status'] ?? '');
    $reason    = ($newStatus === 'cancelled') ? read_cancel_reason(ADMIN_CANCEL_REASONS) : '';

    [$message, $type] = change_order_status($id, $newStatus, $reason);
    flash($message, $type);

    redirect('orders.php' . (isset($_POST['back']) ? '?id=' . $id : ''));
}

/* ====================================================================
2. CHI TIẾT ĐƠN HÀNG
   ==================================================================== */
if (!empty($_GET['id'])):

    $id = (int)$_GET['id'];

    $order = q(
        "SELECT o.*, u.email
         FROM orders o
         JOIN users u ON u.id = o.user_id
         WHERE o.id = ?",
        [$id]
    )->fetch();

    if (!$order) {
        flash('Không tìm thấy đơn hàng.', 'danger');
        redirect('orders.php');
    }

    $items = q("SELECT * FROM order_items WHERE order_id = ?", [$id])->fetchAll();

    admin_ensure_returns_table();
    $returnReq = q(
        "SELECT * FROM order_returns WHERE order_id = ? ORDER BY id DESC LIMIT 1",
        [$id]
    )->fetch();

    $status    = (string)($order['status'] ?? '');
    $isFinal   = in_array($status, ['cancelled', 'delivered'], true);
    $paid      = (($order['payment_status'] ?? '') === 'paid');
    $current   = array_search($status, ORDER_FLOW, true);
    if ($current === false) $current = -1;
    $nextState = (!$isFinal && isset(ORDER_FLOW[$current + 1])) ? ORDER_FLOW[$current + 1] : null;
    $totalVal  = (float)($order['total'] ?? 0);
    $discVal   = (float)($order['discount'] ?? 0);
    $payMethod = (string)($order['payment_method'] ?? '');

    // Thời điểm giao & hạn đổi trả (7 ngày, ngày giao = ngày 1)
    $deliveredTs = (!empty($order['delivered_at'])) ? strtotime((string)$order['delivered_at']) : false;
    $returnDeadline = $deliveredTs ? strtotime('+6 days', strtotime(date('Y-m-d', $deliveredTs))) : false;
?>

<style>
    /* ----- Thanh trạng thái dạng mũi tên ----- */
    .trk { display: flex; margin: 20px 0; }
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

    @media (max-width: 575.98px) {
        .trk { flex-direction: column; gap: 6px; }
        .trk-step, .trk-step:first-child, .trk-step:last-child {
            margin-left: 0; padding: 12px; border-radius: 10px; clip-path: none;
        }
    }

    .info-card dt { font-weight: 500; color: #6c757d; }
    .info-card dd { margin-bottom: .5rem; }

    /* ----- Khung xử lý yêu cầu hoàn trả / đổi hàng ----- */
    .ar-card { border: 1.5px solid #9dd6ca; border-radius: 14px; overflow: hidden; }
    .ar-head {
        display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 10px;
        padding: 14px 20px; background: #e6f4f1; border-bottom: 1px solid #c7ebe3;
    }
    .ar-head h5 { margin: 0; color: #134e4a; font-weight: 700; }
    .ar-status { font-size: .95rem; padding: .5em 1em; border-radius: 999px; }

    .ar-steps { display: flex; list-style: none; margin: 0 0 18px; padding: 0; }
    .ar-step { flex: 1; position: relative; text-align: center; font-size: .85rem; font-weight: 600; color: #94a3b8; }
    .ar-step::before {
        content: ''; position: absolute; top: 16px; right: 50%; width: 100%; height: 3px; background: #e2e8f0;
    }
    .ar-step:first-child::before { display: none; }
    .ar-step.is-done::before, .ar-step.is-current::before { background: #14b8a6; }
    .ar-step.is-rejected::before { background: #f87171; }
    .ar-dot {
        position: relative; z-index: 1; width: 34px; height: 34px; margin: 0 auto 6px; border-radius: 50%;
        display: flex; align-items: center; justify-content: center; font-weight: 700;
        background: #f1f5f9; border: 2px solid #e2e8f0; color: #94a3b8;
    }
    .ar-step.is-done, .ar-step.is-current { color: #134e4a; }
    .ar-step.is-done .ar-dot     { background: #14b8a6; border-color: #14b8a6; color: #fff; }
    .ar-step.is-current .ar-dot  { background: #fff; border-color: #0f766e; color: #0f766e; }
    .ar-step.is-rejected         { color: #991b1b; }
    .ar-step.is-rejected .ar-dot { background: #ef4444; border-color: #ef4444; color: #fff; }

    .ar-detail { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: 4px 16px; margin-bottom: 18px; }
    .ar-row { display: flex; gap: 12px; padding: 10px 0; border-bottom: 1px dashed #e2e8f0; }
    .ar-row:last-child { border-bottom: 0; }
    .ar-row dt { flex: 0 0 150px; color: #64748b; font-weight: 500; }
    .ar-row dd { margin: 0; flex: 1; font-weight: 600; word-break: break-word; }
    @media (max-width: 575.98px) {
        .ar-row { flex-direction: column; gap: 2px; }
        .ar-row dt { flex: none; }
    }

    .ar-actions .btn { min-height: 44px; padding: 8px 22px; font-weight: 600; border-radius: 10px; transition: transform .15s ease, box-shadow .2s ease; }
    .ar-actions .btn:hover { transform: translateY(-2px); box-shadow: 0 6px 14px rgba(0, 0, 0, .12); }
    .ar-actions .btn:active { transform: scale(.98); box-shadow: none; }
    @media (prefers-reduced-motion: reduce) { .ar-actions .btn { transition: none; } }
</style>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
    <h3 class="m-0">Đơn hàng #<?= (int)$order['id'] ?> <?= badge($status) ?></h3>
    <div class="text-muted text-end">
        <div>Đặt lúc <?= !empty($order['created_at']) ? date('d/m/Y H:i', strtotime((string)$order['created_at'])) : '' ?></div>
        <?php if ($deliveredTs): ?>
            <div>Giao lúc <?= date('d/m/Y H:i', $deliveredTs) ?></div>
        <?php endif; ?>
    </div>
</div>

<!-- ===== Trạng thái đơn hàng ===== -->
<?php if ($status === 'cancelled'): ?>

    <?php
        $by = ['customer' => ' bởi khách hàng', 'admin' => ' bởi cửa hàng'][$order['cancelled_by'] ?? ''] ?? '';
    ?>
    <div class="alert alert-danger my-4">
        <div class="fw-bold">Đơn hàng đã bị hủy<?= e($by) ?></div>
        <div>Lý do: <?= !empty($order['cancel_reason']) ? e((string)$order['cancel_reason']) : 'Không có thông tin' ?></div>
        <?php if (!empty($order['cancelled_at'])): ?>
            <small class="text-muted">Thời gian hủy: <?= date('d/m/Y H:i', strtotime((string)$order['cancelled_at'])) ?></small>
        <?php endif; ?>
    </div>

<?php else: ?>

    <div class="trk">
        <?php foreach (ORDER_FLOW as $k => $s):
            $class = $k < $current ? 'done' : ($k === $current ? 'current' : ''); ?>
            <div class="trk-step <?= $class ?>">
                <?= $k < $current ? '✔' : (STEP_ICON[$s] ?? '') ?> <?= e(STATUS[$s] ?? $s) ?>
                <?php if ($k === $current): ?><small>Trạng thái hiện tại</small><?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>

    <?php if ($isFinal): ?>
        <div class="alert alert-secondary">Đơn hàng đã giao thành công, không thể thay đổi trạng thái.</div>
    <?php elseif ($nextState !== null): ?>
        <div class="card shadow-sm mb-4">
            <div class="card-body d-flex flex-wrap align-items-center gap-3">
                <div class="me-auto">
                    <div class="fw-semibold">Cập nhật trạng thái</div>
                    <div class="text-muted small">
                        Bước tiếp theo: <b><?= e(STATUS[$nextState] ?? $nextState) ?></b>. Chỉ được chuyển lần lượt từng bước.
                    </div>
                </div>

                <!-- Chuyển sang bước kế tiếp (mũi tên) -->
                <form method="post"
                      <?php if ($nextState === 'delivered'): ?>
                      onsubmit="return confirm('Xác nhận đã giao? Đơn sẽ được đánh dấu đã thanh toán và không thể thay đổi nữa.')"
                      <?php endif; ?>>
                    <input type="hidden" name="id" value="<?= (int)$order['id'] ?>">
                    <input type="hidden" name="back" value="1">
                    <input type="hidden" name="status" value="<?= e($nextState) ?>">
                    <button class="btn btn-success"><?= e(NEXT_LABEL[$nextState] ?? 'Cập nhật') ?> →</button>
                </form>

                <!-- Hủy đơn: mở khung chọn lý do bên dưới -->
                <a href="#cancelBox" class="btn btn-outline-danger"
                   onclick="var b = document.getElementById('cancelBox'); if (b) b.open = true;">Hủy đơn</a>
            </div>
        </div>

        <details class="card border-danger shadow-sm mb-4" id="cancelBox">
            <summary class="card-header text-danger fw-semibold" style="cursor:pointer">Hủy đơn hàng</summary>
            <div class="card-body">
                <form method="post" onsubmit="return confirm('Hủy đơn hàng này và hoàn lại tồn kho?')">
                    <input type="hidden" name="id" value="<?= (int)$order['id'] ?>">
                    <input type="hidden" name="back" value="1">
                    <input type="hidden" name="status" value="cancelled">

                    <label class="form-label fw-semibold">Lý do hủy đơn (khách hàng sẽ nhìn thấy lý do này)</label>
                    <select name="reason" id="cancelReason" class="form-select mb-2" required>
                        <option value="">-- Chọn lý do --</option>
                        <?php foreach (ADMIN_CANCEL_REASONS as $r): ?>
                            <option value="<?= e($r) ?>"><?= e($r) ?></option>
                        <?php endforeach; ?>
                    </select>

                    <textarea name="reason_other" id="cancelOther" class="form-control mb-3" rows="2" maxlength="200"
                              placeholder="Nhập lý do hủy đơn" style="display:none"></textarea>

                    <button class="btn btn-danger">Xác nhận hủy đơn</button>
                </form>
            </div>
        </details>

        <script>
            // Chọn "Lý do khác" thì hiện ô nhập, bắt buộc nhập
            (function () {
                const sel = document.getElementById('cancelReason');
                const other = document.getElementById('cancelOther');
                if (!sel || !other) return;
                sel.addEventListener('change', function () {
                    const show = this.value === 'Lý do khác';
                    other.style.display = show ? 'block' : 'none';
                    other.required = show;
                });
            })();
        </script>
    <?php endif; ?>

<?php endif; ?>

<!-- ===== Yêu cầu hoàn trả / đổi hàng của khách ===== -->
<?php if ($returnReq): ?>
    <?php
        $retSt      = (string)($returnReq['status'] ?? 'requested');
        $retFinal   = !isset(ADMIN_RETURN_TRANSITIONS[$retSt]); // rejected / completed
        $arFlow     = $retSt === 'rejected'
            ? [['requested', 'Khách gửi yêu cầu'], ['rejected', 'Đã từ chối']]
            : [['requested', 'Khách gửi yêu cầu'], ['approved', 'Đã duyệt'], ['completed', 'Hoàn tất']];
        $arRank     = ['requested' => 0, 'approved' => 1, 'rejected' => 1, 'completed' => 2][$retSt] ?? 0;
    ?>
    <div class="ar-card shadow-sm mb-4" id="returnBox">
        <div class="ar-head">
            <h5>🔁 Yêu cầu hoàn trả / đổi hàng từ khách</h5>
            <span class="badge ar-status <?= ADMIN_RETURN_STATUS_BADGE[$retSt] ?? 'bg-secondary' ?>">
                <?= e(ADMIN_RETURN_STATUS_TEXT[$retSt] ?? $retSt) ?>
            </span>
        </div>

        <div class="p-3 p-md-4 bg-white">
            <!-- Tiến trình -->
            <ol class="ar-steps" aria-label="Tiến trình xử lý">
                <?php foreach ($arFlow as $idx => $st):
                    if ($retSt === 'completed')    $sc = 'is-done';
                    elseif ($st[0] === 'rejected') $sc = 'is-rejected';
                    elseif ($idx < $arRank)        $sc = 'is-done';
                    elseif ($idx === $arRank)      $sc = 'is-current';
                    else                           $sc = '';
                    $mark = $sc === 'is-done' ? '✓' : ($sc === 'is-rejected' ? '✕' : (string)($idx + 1));
                ?>
                    <li class="ar-step <?= $sc ?>">
                        <div class="ar-dot"><?= $mark ?></div>
                        <?= e($st[1]) ?>
                    </li>
                <?php endforeach; ?>
            </ol>

            <!-- Nội dung khách gửi -->
            <dl class="ar-detail">
                <div class="ar-row">
                    <dt>Hình thức</dt>
                    <dd><?= e(ADMIN_RETURN_TYPES[(string)($returnReq['type'] ?? 'return')] ?? (string)($returnReq['type'] ?? '')) ?></dd>
                </div>
                <div class="ar-row">
                    <dt>Lý do khách gửi</dt>
                    <dd><?= e((string)($returnReq['reason'] ?? '')) ?></dd>
                </div>
                <?php if (!empty($returnReq['note'])): ?>
                    <div class="ar-row">
                        <dt>Ghi chú của khách</dt>
                        <dd><?= e((string)$returnReq['note']) ?></dd>
                    </div>
                <?php endif; ?>
                <?php if (!empty($returnReq['created_at'])): ?>
                    <div class="ar-row">
                        <dt>Gửi lúc</dt>
                        <dd><?= date('d/m/Y H:i', strtotime((string)$returnReq['created_at'])) ?></dd>
                    </div>
                <?php endif; ?>
                <?php if ($returnDeadline): ?>
                    <div class="ar-row">
                        <dt>Hạn đổi trả của đơn</dt>
                        <dd>Hết ngày <?= date('d/m/Y', $returnDeadline) ?> (7 ngày kể từ ngày giao)</dd>
                    </div>
                <?php endif; ?>
                <?php if ($retFinal && !empty($returnReq['admin_note'])): ?>
                    <div class="ar-row">
                        <dt>Phản hồi đã gửi khách</dt>
                        <dd><?= e((string)$returnReq['admin_note']) ?></dd>
                    </div>
                <?php endif; ?>
            </dl>

            <?php if ($retFinal): ?>
                <div class="alert alert-secondary mb-0">
                    <?= $retSt === 'completed'
                        ? 'Yêu cầu đã hoàn tất. Khách hàng không thể gửi thêm yêu cầu mới cho đơn này.'
                        : 'Yêu cầu đã bị từ chối. Nếu vẫn còn trong hạn 7 ngày, khách có thể gửi yêu cầu mới.' ?>
                </div>
            <?php else: ?>
                <!-- Xử lý yêu cầu -->
                <form method="post" id="retActionForm">
                    <input type="hidden" name="form_action" value="return_status">
                    <input type="hidden" name="id" value="<?= (int)$order['id'] ?>">
                    <input type="hidden" name="return_id" value="<?= (int)$returnReq['id'] ?>">

                    <label class="form-label fw-semibold" for="adminNote">
                        Ghi chú phản hồi cho khách
                        <span class="text-muted fw-normal">(bắt buộc khi từ chối, khách sẽ nhìn thấy)</span>
                    </label>
                    <input type="text" name="admin_note" id="adminNote" class="form-control" maxlength="255"
                           value="<?= e((string)($returnReq['admin_note'] ?? '')) ?>"
                           placeholder="Ví dụ: Vui lòng gửi hàng về địa chỉ cửa hàng trong 3 ngày">

                    <div class="ar-actions d-flex flex-wrap gap-2 mt-3">
                        <?php if ($retSt === 'requested'): ?>
                            <button type="submit" name="return_status" value="approved" class="btn btn-success">Duyệt yêu cầu</button>
                        <?php else: ?>
                            <button type="submit" name="return_status" value="completed" class="btn btn-success">Xác nhận hoàn tất</button>
                            <button type="submit" name="return_status" value="approved" class="btn btn-outline-secondary">Chỉ lưu ghi chú</button>
                        <?php endif; ?>
                        <button type="submit" name="return_status" value="rejected" class="btn btn-outline-danger">Từ chối</button>
                    </div>
                </form>

                <script>
                    (function () {
                        const form = document.getElementById('retActionForm');
                        const note = document.getElementById('adminNote');
                        if (!form || !note) return;

                        form.addEventListener('submit', function (ev) {
                            const act = ev.submitter ? ev.submitter.value : '';
                            const hasNote = note.value.trim() !== '';
                            const startedApproved = <?= $retSt === 'approved' ? 'true' : 'false' ?>;

                            if (act === 'rejected' && !hasNote) {
                                ev.preventDefault();
                                note.classList.add('is-invalid');
                                note.focus();
                                alert('Vui lòng nhập lý do từ chối để khách hàng biết.');
                                return;
                            }
                            const msg = {
                                approved:  startedApproved ? '' : 'Duyệt yêu cầu hoàn trả / đổi hàng này?',
                                completed: 'Xác nhận đã hoàn tất? Sau đó không thể thay đổi nữa.',
                                rejected:  'Từ chối yêu cầu này? Sau đó không thể thay đổi nữa.'
                            }[act];
                            if (msg && !confirm(msg)) ev.preventDefault();
                        });
                        note.addEventListener('input', function () { note.classList.remove('is-invalid'); });
                    })();
                </script>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<!-- ===== Thông tin khách hàng + thanh toán ===== -->
<div class="row g-3 mb-4">
    <div class="col-md-6">
        <div class="card shadow-sm h-100 info-card">
            <div class="card-body">
                <h5 class="card-title">👤 Thông tin khách hàng</h5>
                <dl class="mb-0">
                    <dt>Người nhận</dt><dd><?= e((string)($order['receiver_name'] ?? '')) ?></dd>
                    <dt>Số điện thoại</dt><dd><?= e((string)($order['phone'] ?? '')) ?></dd>
                    <dt>Email</dt><dd><?= e((string)($order['email'] ?? '')) ?></dd>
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

<!-- ===== Sản phẩm trong đơn ===== -->
<div class="card shadow-sm mb-4">
    <div class="card-header"><h5 class="mb-0">Sản phẩm trong đơn hàng</h5></div>
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Sản phẩm</th>
                    <th>Màu / Size</th>
                    <th class="text-end">Đơn giá</th>
                    <th class="text-center">SL</th>
                    <th class="text-end">Thành tiền</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $item): ?>
                    <tr>
                        <td><?= e((string)($item['product_name'] ?? '')) ?></td>
                        <td><?= e((string)($item['color'] ?? '')) ?> / <?= e((string)($item['size'] ?? '')) ?></td>
                        <td class="text-end"><?= money((float)($item['price'] ?? 0)) ?></td>
                        <td class="text-center"><?= (int)($item['quantity'] ?? 0) ?></td>
                        <td class="text-end"><?= money((float)($item['subtotal'] ?? 0)) ?></td>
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
                    <td colspan="4" class="text-end fw-bold">Tổng thanh toán</td>
                    <td class="text-end fw-bold fs-5 text-success"><?= money($totalVal) ?></td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>

<a href="orders.php" class="btn btn-outline-secondary">← Quay lại danh sách</a>

<?php
/* ====================================================================
3. DANH SÁCH ĐƠN HÀNG
   ==================================================================== */
else:

    admin_ensure_returns_table();

    $filter = (string)($_GET['status'] ?? '');
    if ($filter !== '' && !isset(STATUS[$filter])) {
        $filter = '';
    }
    $fRet = ((string)($_GET['ret'] ?? '') === 'pending') ? 'pending' : '';

    $where  = [];
    $params = [];
    if ($filter !== '') {
        $where[]  = 'o.status = ?';
        $params[] = $filter;
    }
    if ($fRet === 'pending') {
        $where[] = "r.status = 'requested'";
    }

    // Mỗi đơn lấy kèm yêu cầu hoàn trả mới nhất (nếu có)
    $sql = "SELECT o.*, u.name AS uname,
                   r.id AS ret_id, r.status AS ret_status, r.type AS ret_type
            FROM orders o
            JOIN users u ON u.id = o.user_id
            LEFT JOIN order_returns r
                   ON r.id = (SELECT MAX(r2.id) FROM order_returns r2 WHERE r2.order_id = o.id)"
         . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
         . " ORDER BY o.id DESC";

    $rows = q($sql, $params)->fetchAll();

    // Số yêu cầu đang chờ duyệt (hiện trên nút lọc)
    $pendingRet = (int)q(
        "SELECT COUNT(*) FROM order_returns r
         WHERE r.status = 'requested'
           AND r.id = (SELECT MAX(r2.id) FROM order_returns r2 WHERE r2.order_id = r.order_id)"
    )->fetchColumn();
?>

<style>
    .row-ret-pending > td { background-color: #fffbeb !important; }
    .ret-cell .btn { font-weight: 600; border-radius: 8px; transition: transform .15s ease; }
    .ret-cell .btn:hover { transform: translateY(-1px); }
    @media (prefers-reduced-motion: reduce) { .ret-cell .btn { transition: none; } }
</style>

<h3 class="mb-4">Quản lý đơn hàng</h3>

<!-- Bộ lọc theo trạng thái -->
<div class="d-flex flex-wrap gap-2 mb-4">
    <a href="orders.php" class="btn btn-sm <?= ($filter === '' && $fRet === '') ? 'btn-dark' : 'btn-outline-dark' ?>">Tất cả</a>
    <?php foreach (STATUS as $key => $value): ?>
        <a href="?status=<?= urlencode((string)$key) ?>"
           class="btn btn-sm <?= ($filter === (string)$key && $fRet === '') ? 'btn-dark' : 'btn-outline-dark' ?>"><?= e((string)$value) ?></a>
    <?php endforeach; ?>
    <a href="?ret=pending"
       class="btn btn-sm ms-md-2 <?= $fRet === 'pending' ? 'btn-warning' : 'btn-outline-warning text-dark' ?>">
        Hoàn trả chờ duyệt
        <span class="badge <?= $pendingRet > 0 ? 'bg-danger' : 'bg-secondary' ?>"><?= $pendingRet ?></span>
    </a>
</div>

<div class="card shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-dark">
                <tr>
                    <th>Mã đơn</th>
                    <th>Khách hàng</th>
                    <th>Ngày đặt</th>
                    <th class="text-end">Tổng tiền</th>
                    <th>Thanh toán</th>
                    <th>Trạng thái</th>
                    <th>Hoàn trả / Đổi</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$rows): ?>
                    <tr><td colspan="8" class="text-center py-4">Không có đơn hàng nào.</td></tr>
                <?php endif; ?>

                <?php foreach ($rows as $row):
                    $isPaid = (($row['payment_status'] ?? '') === 'paid');
                    $rs     = (string)($row['ret_status'] ?? '');
                ?>
                    <tr class="<?= $rs === 'requested' ? 'row-ret-pending' : '' ?>">
                        <td class="fw-bold">#<?= (int)$row['id'] ?></td>
                        <td><?= e((string)($row['uname'] ?? '')) ?></td>
                        <td><?= !empty($row['created_at']) ? date('d/m/Y H:i', strtotime((string)$row['created_at'])) : '' ?></td>
                        <td class="text-end fw-bold"><?= money((float)($row['total'] ?? 0)) ?></td>
                        <td>
                            <span class="badge <?= $isPaid ? 'bg-success' : 'bg-warning text-dark' ?>">
                                <?= $isPaid ? 'Đã thanh toán' : 'Chưa thanh toán' ?>
                            </span>
                        </td>
                        <td><?= badge((string)($row['status'] ?? '')) ?></td>

                        <!-- Cột duyệt hoàn trả / đổi hàng -->
                        <td class="ret-cell">
                            <?php if ($rs === ''): ?>
                                <span class="text-muted">—</span>
                            <?php else: ?>
                                <div class="mb-1">
                                    <span class="badge <?= ADMIN_RETURN_STATUS_BADGE[$rs] ?? 'bg-secondary' ?>">
                                        <?= e(ADMIN_RETURN_STATUS_TEXT[$rs] ?? $rs) ?>
                                    </span>
                                    <small class="text-muted ms-1"><?= e(ADMIN_RETURN_TYPE_SHORT[(string)($row['ret_type'] ?? '')] ?? '') ?></small>
                                </div>

                                <?php if ($rs === 'requested'): ?>
                                    <div class="d-flex flex-wrap gap-1">
                                        <?= admin_return_quick_form($row, 'approved', 'Duyệt', 'btn-success',
                                            'Duyệt yêu cầu hoàn trả / đổi hàng của đơn #' . (int)$row['id'] . '?', false, $filter, $fRet) ?>
                                        <?= admin_return_quick_form($row, 'rejected', 'Từ chối', 'btn-outline-danger',
                                            'Nhập lý do từ chối (khách hàng sẽ nhìn thấy):', true, $filter, $fRet) ?>
                                    </div>
                                <?php elseif ($rs === 'approved'): ?>
                                    <div class="d-flex flex-wrap gap-1">
                                        <?= admin_return_quick_form($row, 'completed', 'Hoàn tất', 'btn-primary',
                                            'Xác nhận hoàn tất đơn #' . (int)$row['id'] . '? Sau đó không thể thay đổi nữa.', false, $filter, $fRet) ?>
                                    </div>
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>

                        <td class="text-end">
                            <a href="?id=<?= (int)$row['id'] ?>" class="btn btn-sm btn-outline-primary">Xem / Cập nhật</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
    // Nút bấm nhanh trong danh sách: xác nhận hoặc hỏi lý do trước khi gửi
    document.querySelectorAll('.js-ret-quick').forEach(function (form) {
        form.addEventListener('submit', function (ev) {
            if (form.dataset.prompt) {
                const reason = prompt(form.dataset.prompt);
                if (reason === null) { ev.preventDefault(); return; }
                if (reason.trim() === '') {
                    ev.preventDefault();
                    alert('Vui lòng nhập lý do từ chối.');
                    return;
                }
                form.querySelector('[name="admin_note"]').value = reason.trim();
            } else if (form.dataset.confirm && !confirm(form.dataset.confirm)) {
                ev.preventDefault();
            }
        });
    });
</script>

<?php
endif;

include '_f.php';