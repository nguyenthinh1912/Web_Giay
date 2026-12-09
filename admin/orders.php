<?php
include '_h.php';

/* ====================================================================
   CẤU HÌNH TRẠNG THÁI
   ==================================================================== */

const ORDER_FLOW = ['pending', 'confirmed', 'shipping', 'delivered'];

const STEP_ICON = [
    'pending'   => '🕒',
    'confirmed' => '📋',
    'shipping'  => '🚚',
    'delivered' => '✅',
];

const NEXT_LABEL = [
    'confirmed' => 'Xác nhận đơn hàng',
    'shipping'  => 'Bắt đầu giao hàng',
    'delivered' => 'Xác nhận đã giao',
];

const ADMIN_CANCEL_REASONS = [
    'Sản phẩm đã hết hàng',
    'Khách hàng yêu cầu hủy',
    'Không liên lạc được với khách hàng',
    'Địa chỉ giao hàng không hợp lệ',
    'Nghi ngờ đơn hàng ảo / gian lận',
    'Lý do khác',
];

const RETURN_TYPE_LABEL = [
    'return'   => 'Trả hàng / Hoàn tiền',
    'exchange' => 'Đổi hàng (đổi size / màu / sản phẩm)',
];

const RETURN_STATUS_LABEL = [
    'requested' => 'Chờ duyệt',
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

function change_order_status(int $id, string $newStatus, string $reason = ''): array
{
    $order = q("SELECT status FROM orders WHERE id = ?", [$id])->fetch();

    if (!$order || !isset(STATUS[$newStatus])) {
        return ['Trạng thái không hợp lệ.', 'danger'];
    }

    $old = $order['status'];

    if (in_array($old, ['cancelled', 'delivered'])) {
        return ['Đơn hàng đã kết thúc, không thể thay đổi.', 'danger'];
    }

    if ($newStatus == $old) {
        return ['Trạng thái không thay đổi.', 'info'];
    }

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

    $oldPos = array_search($old, ORDER_FLOW);
    $newPos = array_search($newStatus, ORDER_FLOW);

    if ($oldPos !== false && $newPos !== false && $newPos == $oldPos + 1) {
        q("UPDATE orders SET status = ? WHERE id = ?", [$newStatus, $id]);

        if ($newStatus == 'delivered') {
            q("UPDATE orders SET payment_status = 'paid' WHERE id = ?", [$id]);
        }
        return ['Đã cập nhật trạng thái.', 'success'];
    }

    return ['Bạn phải cập nhật đúng thứ tự trạng thái đơn hàng.', 'danger'];
}

function update_return_request(int $returnId, int $orderId, string $newReturnStatus, string $adminNote): array
{
    if (!isset(RETURN_STATUS_LABEL[$newReturnStatus]) || $newReturnStatus == 'requested') {
        return ['Trạng thái đổi/trả không hợp lệ.', 'danger'];
    }

    $ret = q(
        "SELECT r.*, o.status AS order_status
         FROM order_returns r
         JOIN orders o ON o.id = r.order_id
         WHERE r.id = ? AND r.order_id = ?",
        [$returnId, $orderId]
    )->fetch();

    if (!$ret) {
        return ['Không tìm thấy yêu cầu đổi/trả.', 'danger'];
    }

    if ($ret['order_status'] != 'delivered') {
        return ['Chỉ xử lý đổi/trả cho đơn hàng đã giao.', 'danger'];
    }

    $currentRet = $ret['status'];
    if (in_array($currentRet, ['rejected', 'completed'])) {
        return ['Yêu cầu đổi/trả này đã kết thúc, không thể cập nhật thêm.', 'warning'];
    }

    if ($currentRet == 'requested' && !in_array($newReturnStatus, ['approved', 'rejected'])) {
        return ['Yêu cầu mới chỉ có thể chuyển sang Đã duyệt hoặc Từ chối.', 'danger'];
    }

    if ($currentRet == 'approved' && $newReturnStatus != 'completed') {
        return ['Yêu cầu đã duyệt chỉ có thể chuyển sang Hoàn tất.', 'danger'];
    }

    if ($newReturnStatus == 'rejected' && $adminNote === '') {
        return ['Vui lòng nhập lý do từ chối trong phần phản hồi.', 'danger'];
    }

    q(
        "UPDATE order_returns SET status = ?, admin_note = ? WHERE id = ?",
        [$newReturnStatus, $adminNote !== '' ? $adminNote : null, $returnId]
    );

    return ['Đã cập nhật trạng thái yêu cầu đổi/trả.', 'success'];
}

/* ====================================================================
   1. XỬ LÝ FORM (đổi trạng thái đơn hoặc xử lý yêu cầu đổi/trả)
   ==================================================================== */
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $id     = (int)($_POST['id'] ?? 0);
    $action = $_POST['action'] ?? 'order_status';

    if ($action == 'return_status') {
        $returnId      = (int)($_POST['return_id'] ?? 0);
        $newRetStatus  = $_POST['return_status'] ?? '';
        $adminNote     = mb_substr(trim($_POST['admin_note'] ?? ''), 0, 255);

        [$message, $type] = update_return_request($returnId, $id, $newRetStatus, $adminNote);
        flash($message, $type);
        redirect('orders.php?id=' . $id);
    }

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

    $returnReq = q(
        "SELECT * FROM order_returns WHERE order_id = ? ORDER BY id DESC LIMIT 1",
        [$id]
    )->fetch();

    $status    = $order['status'];
    $isFinal   = in_array($status, ['cancelled', 'delivered']);
    $paid      = ($order['payment_status'] == 'paid');
    $current   = array_search($status, ORDER_FLOW);
    if ($current === false) $current = -1;
    $nextState = (!$isFinal && isset(ORDER_FLOW[$current + 1])) ? ORDER_FLOW[$current + 1] : null;
?>

<style>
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
        <div class="alert alert-secondary">Đơn hàng đã giao thành công, không thể thay đổi trạng thái giao hàng.</div>
    <?php else: ?>
        <div class="card shadow-sm mb-4">
            <div class="card-body d-flex flex-wrap align-items-center gap-3">
                <div class="me-auto">
                    <div class="fw-semibold">Cập nhật trạng thái</div>
                    <div class="text-muted small">
                        Bước tiếp theo: <b><?= e(STATUS[$nextState]) ?></b>. Chỉ được chuyển lần lượt từng bước.
                    </div>
                </div>

                <form method="post"
                      <?php if ($nextState == 'delivered'): ?>
                      onsubmit="return confirm('Xác nhận đã giao? Đơn sẽ được đánh dấu đã thanh toán và không thể thay đổi nữa.')"
                      <?php endif; ?>>
                    <input type="hidden" name="id" value="<?= $order['id'] ?>">
                    <input type="hidden" name="back" value="1">
                    <input type="hidden" name="status" value="<?= e($nextState) ?>">
                    <button class="btn btn-success"><?= e(NEXT_LABEL[$nextState]) ?> →</button>
                </form>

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
            document.getElementById('cancelReason').addEventListener('change', function () {
                const other = document.getElementById('cancelOther');
                const show  = this.value === 'Lý do khác';
                other.style.display = show ? 'block' : 'none';
                other.required = show;
            });
        </script>
    <?php endif; ?>

<?php endif; ?>

<?php if ($status == 'delivered'): ?>
    <div class="card border-primary shadow-sm mb-4">
        <div class="card-header bg-light d-flex justify-content-between align-items-center">
            <h5 class="mb-0">🔁 Yêu cầu đổi / trả hàng</h5>
            <?php if ($returnReq): ?>
                <span class="badge <?= RETURN_STATUS_BADGE[$returnReq['status']] ?? 'bg-secondary' ?>">
                    <?= e(RETURN_STATUS_LABEL[$returnReq['status']] ?? $returnReq['status']) ?>
                </span>
            <?php endif; ?>
        </div>
        <div class="card-body">
            <?php if (!$returnReq): ?>
                <div class="text-muted">Khách hàng chưa gửi yêu cầu đổi/trả cho đơn hàng này.</div>
            <?php else: ?>
                <div><strong>Hình thức:</strong> <?= e(RETURN_TYPE_LABEL[$returnReq['type']] ?? $returnReq['type']) ?></div>
                <div class="mt-1"><strong>Lý do:</strong> <?= e($returnReq['reason']) ?></div>
                <?php if (!empty($returnReq['note'])): ?>
                    <div class="mt-1"><strong>Ghi chú khách:</strong> <?= e($returnReq['note']) ?></div>
                <?php endif; ?>
                <?php if (!empty($returnReq['admin_note'])): ?>
                    <div class="mt-1"><strong>Phản hồi hiện tại:</strong> <?= e($returnReq['admin_note']) ?></div>
                <?php endif; ?>
                <small class="text-muted d-block mt-1">
                    Gửi lúc <?= date('d/m/Y H:i', strtotime($returnReq['created_at'])) ?>
                </small>

                <?php if ($returnReq['status'] == 'requested'): ?>
                    <hr>
                    <form method="post" class="row g-2 align-items-end">
                        <input type="hidden" name="action" value="return_status">
                        <input type="hidden" name="id" value="<?= $order['id'] ?>">
                        <input type="hidden" name="return_id" value="<?= $returnReq['id'] ?>">

                        <div class="col-md-7">
                            <label class="form-label fw-semibold">Ghi chú / lý do phản hồi cho khách</label>
                            <input type="text" name="admin_note" class="form-control" maxlength="255"
                                   placeholder="Nhập ghi chú (bắt buộc nếu từ chối)">
                        </div>
                        <div class="col-md-5 d-flex gap-2">
                            <button type="submit" name="return_status" value="approved"
                                    class="btn btn-success"
                                    onclick="return confirm('Duyệt yêu cầu đổi/trả này?')">
                                Duyệt yêu cầu
                            </button>
                            <button type="submit" name="return_status" value="rejected"
                                    class="btn btn-danger"
                                    onclick="return confirm('Từ chối yêu cầu đổi/trả này?')">
                                Từ chối
                            </button>
                        </div>
                    </form>
                <?php elseif ($returnReq['status'] == 'approved'): ?>
                    <hr>
                    <form method="post" class="row g-2 align-items-end">
                        <input type="hidden" name="action" value="return_status">
                        <input type="hidden" name="id" value="<?= $order['id'] ?>">
                        <input type="hidden" name="return_id" value="<?= $returnReq['id'] ?>">

                        <div class="col-md-8">
                            <label class="form-label fw-semibold">Ghi chú hoàn tất (tùy chọn)</label>
                            <input type="text" name="admin_note" class="form-control" maxlength="255"
                                   value="<?= e($returnReq['admin_note'] ?? '') ?>"
                                   placeholder="Ví dụ: Đã gửi hàng đổi size 42 / Đã hoàn tiền">
                        </div>
                        <div class="col-md-4">
                            <button type="submit" name="return_status" value="completed"
                                    class="btn btn-primary w-100"
                                    onclick="return confirm('Xác nhận đã hoàn tất xử lý đổi/trả?')">
                                Đánh dấu hoàn tất
                            </button>
                        </div>
                    </form>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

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
