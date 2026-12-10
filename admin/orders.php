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

const ADMIN_RETURN_STATUS_TEXT = [
    'requested' => 'Chờ cửa hàng duyệt',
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

        // Giao thành công thì coi như đã thanh toán
        if ($newStatus === 'delivered') {
            q("UPDATE orders SET payment_status = 'paid' WHERE id = ?", [$id]);
        }
        return ['Đã cập nhật trạng thái.', 'success'];
    }

    // 6. Nhảy cóc bước
    return ['Bạn phải cập nhật đúng thứ tự trạng thái đơn hàng.', 'danger'];
}

/**
 * Cập nhật trạng thái yêu cầu hoàn / đổi hàng của khách.
 * Trả về [nội dung thông báo, loại thông báo].
 */
function update_return_request(int $orderId, int $returnId, string $retStatus, string $adminNote): array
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

    q(
        "UPDATE order_returns SET status = ?, admin_note = ? WHERE id = ? AND order_id = ?",
        [$retStatus, $adminNote !== '' ? $adminNote : null, $returnId, $orderId]
    );

    return ['Đã cập nhật trạng thái yêu cầu hoàn / đổi hàng.', 'success'];
}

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

        [$message, $type] = update_return_request($id, $returnId, $retStatus, $adminNote);
        flash($message, $type);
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

    $returnReq = null;
    $hasReturnTable = (int)q(
        "SELECT COUNT(*) FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'order_returns'"
    )->fetchColumn();
    if ($hasReturnTable > 0) {
        $returnReq = q(
            "SELECT * FROM order_returns WHERE order_id = ? ORDER BY id DESC LIMIT 1",
            [$id]
        )->fetch();
    }

    $status    = (string)($order['status'] ?? '');
    $isFinal   = in_array($status, ['cancelled', 'delivered'], true);
    $paid      = (($order['payment_status'] ?? '') === 'paid');
    $current   = array_search($status, ORDER_FLOW, true);
    if ($current === false) $current = -1;
    $nextState = (!$isFinal && isset(ORDER_FLOW[$current + 1])) ? ORDER_FLOW[$current + 1] : null;
    $totalVal  = (float)($order['total'] ?? 0);
    $discVal   = (float)($order['discount'] ?? 0);
    $payMethod = (string)($order['payment_method'] ?? '');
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
</style>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
    <h3 class="m-0">Đơn hàng #<?= (int)$order['id'] ?> <?= badge($status) ?></h3>
    <span class="text-muted">Đặt lúc <?= !empty($order['created_at']) ? date('d/m/Y H:i', strtotime((string)$order['created_at'])) : '' ?></span>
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
    <?php $retSt = (string)($returnReq['status'] ?? 'requested'); ?>
    <div class="card border-primary shadow-sm mb-4">
        <div class="card-header bg-light d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h5 class="mb-0 text-primary">🔁 Yêu cầu hoàn trả / đổi hàng từ khách</h5>
            <span class="badge <?= ADMIN_RETURN_STATUS_BADGE[$retSt] ?? 'bg-secondary' ?>">
                <?= e(ADMIN_RETURN_STATUS_TEXT[$retSt] ?? $retSt) ?>
            </span>
        </div>
        <div class="card-body">
            <div class="mb-3">
                <div><strong>Hình thức:</strong> <?= e(ADMIN_RETURN_TYPES[(string)($returnReq['type'] ?? 'return')] ?? (string)($returnReq['type'] ?? '')) ?></div>
                <div class="mt-1"><strong>Lý do khách gửi:</strong> <?= e((string)($returnReq['reason'] ?? '')) ?></div>
                <?php if (!empty($returnReq['note'])): ?>
                    <div class="mt-1"><strong>Ghi chú của khách:</strong> <?= e((string)$returnReq['note']) ?></div>
                <?php endif; ?>
                <?php if (!empty($returnReq['created_at'])): ?>
                    <small class="text-muted d-block mt-1">Gửi lúc <?= date('d/m/Y H:i', strtotime((string)$returnReq['created_at'])) ?></small>
                <?php endif; ?>
            </div>

            <form method="post" class="border-top pt-3">
                <input type="hidden" name="form_action" value="return_status">
                <input type="hidden" name="id" value="<?= (int)$order['id'] ?>">
                <input type="hidden" name="return_id" value="<?= (int)$returnReq['id'] ?>">

                <div class="row g-3 align-items-end">
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Cập nhật xử lý</label>
                        <select name="return_status" class="form-select" required>
                            <option value="approved" <?= $retSt === 'approved' ? 'selected' : '' ?>>Duyệt yêu cầu</option>
                            <option value="rejected" <?= $retSt === 'rejected' ? 'selected' : '' ?>>Từ chối yêu cầu</option>
                            <option value="completed" <?= $retSt === 'completed' ? 'selected' : '' ?>>Hoàn tất hoàn / đổi hàng</option>
                        </select>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label fw-semibold">Ghi chú phản hồi cho khách</label>
                        <input type="text" name="admin_note" class="form-control" maxlength="255"
                               value="<?= e((string)($returnReq['admin_note'] ?? '')) ?>"
                               placeholder="Nhập hướng dẫn hoặc lý do phản hồi">
                    </div>
                    <div class="col-md-3">
                        <button class="btn btn-primary w-100">Lưu xử lý</button>
                    </div>
                </div>
            </form>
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

    $filter = (string)($_GET['status'] ?? '');
    $sql    = "SELECT o.*, u.name AS uname FROM orders o JOIN users u ON u.id = o.user_id";
    $params = [];

    if ($filter !== '' && isset(STATUS[$filter])) {
        $sql .= " WHERE o.status = ?";
        $params[] = $filter;
    }
    $sql .= " ORDER BY o.id DESC";

    $rows = q($sql, $params)->fetchAll();
?>

<h3 class="mb-4">Quản lý đơn hàng</h3>

<!-- Bộ lọc theo trạng thái -->
<div class="d-flex flex-wrap gap-2 mb-4">
    <a href="orders.php" class="btn btn-sm <?= $filter === '' ? 'btn-dark' : 'btn-outline-dark' ?>">Tất cả</a>
    <?php foreach (STATUS as $key => $value): ?>
        <a href="?status=<?= urlencode((string)$key) ?>"
           class="btn btn-sm <?= $filter === (string)$key ? 'btn-dark' : 'btn-outline-dark' ?>"><?= e((string)$value) ?></a>
    <?php endforeach; ?>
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
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$rows): ?>
                    <tr><td colspan="7" class="text-center py-4">Không có đơn hàng nào.</td></tr>
                <?php endif; ?>

                <?php foreach ($rows as $row): $isPaid = (($row['payment_status'] ?? '') === 'paid'); ?>
                    <tr>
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
                        <td class="text-end">
                            <a href="?id=<?= (int)$row['id'] ?>" class="btn btn-sm btn-outline-primary">Xem / Cập nhật</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php
endif;

include '_f.php';