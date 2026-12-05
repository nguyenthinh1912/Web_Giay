<?php
include '_h.php';

/* ====================================================================
   CẤU HÌNH TRẠNG THÁI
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

/** Đọc lý do hủy từ form. Trả về chuỗi rỗng nếu chưa chọn / chưa nhập. */
function read_cancel_reason(array $allowed): string
{
    $reason = trim($_POST['reason'] ?? '');
    if (!in_array($reason, $allowed, true)) return '';

    if ($reason == 'Lý do khác') {
        $other = trim($_POST['reason_other'] ?? '');
        if ($other === '') return '';
        $reason = 'Lý do khác: ' . $other;
    }
    return mb_substr($reason, 0, 255);
}

/**
 * Đổi trạng thái đơn hàng.
 * Trả về [nội dung thông báo, loại thông báo].
 */
function change_order_status(int $id, string $newStatus, string $reason = ''): array
{
    $order = q("SELECT status FROM orders WHERE id = ?", [$id])->fetch();

    // 1. Dữ liệu không hợp lệ
    if (!$order || !isset(STATUS[$newStatus])) {
        return ['Trạng thái không hợp lệ.', 'danger'];
    }

    $old = $order['status'];

    // 2. Đơn đã kết thúc thì không được đổi nữa
    if (in_array($old, ['cancelled', 'delivered'])) {
        return ['Đơn hàng đã kết thúc, không thể thay đổi.', 'danger'];
    }

    // 3. Không đổi gì
    if ($newStatus == $old) {
        return ['Trạng thái không thay đổi.', 'info'];
    }

    // 4. Hủy đơn: trả lại tồn kho
    if ($newStatus == 'cancelled') {
        if ($reason == '') {
            return ['Vui lòng chọn hoặc nhập lý do hủy đơn.', 'danger'];
        }
        q("UPDATE orders
           SET status = ?, cancel_reason = ?, cancelled_by = 'admin', cancelled_at = NOW()
           WHERE id = ?", [$newStatus, $reason, $id]);
        restore_stock($id);
        return ['Đã hủy đơn hàng.', 'success'];
    }

    // 5. Chuyển đúng bước kế tiếp trong luồng
    $oldPos = array_search($old, ORDER_FLOW);
    $newPos = array_search($newStatus, ORDER_FLOW);

    if ($oldPos !== false && $newPos !== false && $newPos == $oldPos + 1) {
        q("UPDATE orders SET status = ? WHERE id = ?", [$newStatus, $id]);

        // Giao thành công thì coi như đã thanh toán
        if ($newStatus == 'delivered') {
            q("UPDATE orders SET payment_status = 'paid' WHERE id = ?", [$id]);
        }
        return ['Đã cập nhật trạng thái.', 'success'];
    }

    // 6. Nhảy cóc bước
    return ['Bạn phải cập nhật đúng thứ tự trạng thái đơn hàng.', 'danger'];
}

/* ====================================================================
   1. XỬ LÝ FORM (đổi trạng thái)
   ==================================================================== */
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $id = (int)($_POST['id'] ?? 0);

    [$message, $type] = change_order_status($id, $_POST['status'] ?? '', read_cancel_reason(ADMIN_CANCEL_REASONS));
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

    $status    = $order['status'];
    $isFinal   = in_array($status, ['cancelled', 'delivered']);
    $paid      = ($order['payment_status'] == 'paid');
    $current   = array_search($status, ORDER_FLOW);
    if ($current === false) $current = -1;
    $nextState = (!$isFinal && isset(ORDER_FLOW[$current + 1])) ? ORDER_FLOW[$current + 1] : null;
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
    <h3 class="m-0">Đơn hàng #<?= $order['id'] ?> <?= badge($status) ?></h3>
    <span class="text-muted">Đặt lúc <?= date('d/m/Y H:i', strtotime($order['created_at'])) ?></span>
</div>

<!-- ===== Trạng thái đơn hàng ===== -->
<?php if ($status == 'cancelled'): ?>

    <?php
        $by = ['customer' => ' bởi khách hàng', 'admin' => ' bởi cửa hàng'][$order['cancelled_by'] ?? ''] ?? '';
    ?>
    <div class="alert alert-danger my-4">
        <div class="fw-bold">Đơn hàng đã bị hủy<?= $by ?></div>
        <div>Lý do: <?= !empty($order['cancel_reason']) ? e($order['cancel_reason']) : 'Không có thông tin' ?></div>
        <?php if (!empty($order['cancelled_at'])): ?>
            <small class="text-muted">Thời gian hủy: <?= date('d/m/Y H:i', strtotime($order['cancelled_at'])) ?></small>
        <?php endif; ?>
    </div>

<?php else: ?>

    <div class="trk">
        <?php foreach (ORDER_FLOW as $k => $s):
            $class = $k < $current ? 'done' : ($k == $current ? 'current' : ''); ?>
            <div class="trk-step <?= $class ?>">
                <?= $k < $current ? '✔' : STEP_ICON[$s] ?> <?= e(STATUS[$s]) ?>
                <?php if ($k == $current): ?><small>Trạng thái hiện tại</small><?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>

    <?php if ($isFinal): ?>
        <div class="alert alert-secondary">Đơn hàng đã giao thành công, không thể thay đổi trạng thái.</div>
    <?php else: ?>
        <div class="card shadow-sm mb-4">
            <div class="card-body d-flex flex-wrap align-items-center gap-3">
                <div class="me-auto">
                    <div class="fw-semibold">Cập nhật trạng thái</div>
                    <div class="text-muted small">
                        Bước tiếp theo: <b><?= e(STATUS[$nextState]) ?></b>. Chỉ được chuyển lần lượt từng bước.
                    </div>
                </div>

                <!-- Chuyển sang bước kế tiếp (mũi tên) -->
                <form method="post"
                      <?php if ($nextState == 'delivered'): ?>
                      onsubmit="return confirm('Xác nhận đã giao? Đơn sẽ được đánh dấu đã thanh toán và không thể thay đổi nữa.')"
                      <?php endif; ?>>
                    <input type="hidden" name="id" value="<?= $order['id'] ?>">
                    <input type="hidden" name="back" value="1">
                    <input type="hidden" name="status" value="<?= e($nextState) ?>">
                    <button class="btn btn-success"><?= e(NEXT_LABEL[$nextState]) ?> →</button>
                </form>

                <!-- Hủy đơn: mở khung chọn lý do bên dưới -->
                <a href="#cancelBox" class="btn btn-outline-danger"
                   onclick="document.getElementById('cancelBox').open = true">Hủy đơn</a>
            </div>
        </div>

        <details class="card border-danger shadow-sm mb-4" id="cancelBox">
            <summary class="card-header text-danger fw-semibold" style="cursor:pointer">Hủy đơn hàng</summary>
            <div class="card-body">
                <form method="post" onsubmit="return confirm('Hủy đơn hàng này và hoàn lại tồn kho?')">
                    <input type="hidden" name="id" value="<?= $order['id'] ?>">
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
            document.getElementById('cancelReason').addEventListener('change', function () {
                const other = document.getElementById('cancelOther');
                const show  = this.value === 'Lý do khác';
                other.style.display = show ? 'block' : 'none';
                other.required = show;
            });
        </script>
    <?php endif; ?>

<?php endif; ?>

<!-- ===== Thông tin khách hàng + thanh toán ===== -->
<div class="row g-3 mb-4">
    <div class="col-md-6">
        <div class="card shadow-sm h-100 info-card">
            <div class="card-body">
                <h5 class="card-title">👤 Thông tin khách hàng</h5>
                <dl class="mb-0">
                    <dt>Người nhận</dt><dd><?= e($order['receiver_name']) ?></dd>
                    <dt>Số điện thoại</dt><dd><?= e($order['phone']) ?></dd>
                    <dt>Email</dt><dd><?= e($order['email']) ?></dd>
                    <dt>Địa chỉ</dt><dd class="mb-0"><?= e($order['address']) ?></dd>
                </dl>
            </div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="card shadow-sm h-100 info-card">
            <div class="card-body">
                <h5 class="card-title">💳 Thanh toán</h5>
                <dl class="mb-0">
                    <dt>Phương thức</dt><dd><?= e(PAY[$order['payment_method']] ?? $order['payment_method']) ?></dd>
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
                        <td><?= e($item['product_name']) ?></td>
                        <td><?= e($item['color']) ?> / <?= e($item['size']) ?></td>
                        <td class="text-end"><?= money($item['price']) ?></td>
                        <td class="text-center"><?= $item['quantity'] ?></td>
                        <td class="text-end"><?= money($item['subtotal']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="4" class="text-end text-muted">Tạm tính</td>
                    <td class="text-end"><?= money($order['total'] + $order['discount']) ?></td>
                </tr>
                <tr>
                    <td colspan="4" class="text-end text-muted">
                        Giảm giá<?= !empty($order['coupon_code']) ? ' (' . e($order['coupon_code']) . ')' : '' ?>
                    </td>
                    <td class="text-end text-danger">-<?= money($order['discount']) ?></td>
                </tr>
                <tr>
                    <td colspan="4" class="text-end fw-bold">Tổng thanh toán</td>
                    <td class="text-end fw-bold fs-5 text-success"><?= money($order['total']) ?></td>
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

    $filter = $_GET['status'] ?? '';
    $sql    = "SELECT o.*, u.name AS uname FROM orders o JOIN users u ON u.id = o.user_id";
    $params = [];

    if ($filter && isset(STATUS[$filter])) {
        $sql .= " WHERE o.status = ?";
        $params[] = $filter;
    }
    $sql .= " ORDER BY o.id DESC";

    $rows = q($sql, $params)->fetchAll();
?>

<h3 class="mb-4">Quản lý đơn hàng</h3>

<!-- Bộ lọc theo trạng thái -->
<div class="d-flex flex-wrap gap-2 mb-4">
    <a href="orders.php" class="btn btn-sm <?= !$filter ? 'btn-dark' : 'btn-outline-dark' ?>">Tất cả</a>
    <?php foreach (STATUS as $key => $value): ?>
        <a href="?status=<?= urlencode($key) ?>"
           class="btn btn-sm <?= $filter == $key ? 'btn-dark' : 'btn-outline-dark' ?>"><?= e($value) ?></a>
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

                <?php foreach ($rows as $row): $isPaid = ($row['payment_status'] == 'paid'); ?>
                    <tr>
                        <td class="fw-bold">#<?= $row['id'] ?></td>
                        <td><?= e($row['uname']) ?></td>
                        <td><?= date('d/m/Y H:i', strtotime($row['created_at'])) ?></td>
                        <td class="text-end fw-bold"><?= money($row['total']) ?></td>
                        <td>
                            <span class="badge <?= $isPaid ? 'bg-success' : 'bg-warning text-dark' ?>">
                                <?= $isPaid ? 'Đã thanh toán' : 'Chưa thanh toán' ?>
                            </span>
                        </td>
                        <td><?= badge($row['status']) ?></td>
                        <td class="text-end">
                            <a href="?id=<?= $row['id'] ?>" class="btn btn-sm btn-outline-primary">Xem / Cập nhật</a>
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