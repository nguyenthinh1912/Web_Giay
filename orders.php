<?php
require 'config.php';
require_login();
$title = 'Đơn hàng';
$uid   = user()['id'];

/* ====================================================================
   1. HỦY ĐƠN (chỉ hủy được khi đơn đang chờ xác nhận)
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
    'return'   => 'Trả hàng / Hoàn tiền',
    'exchange' => 'Đổi hàng (đổi size / màu / sản phẩm)',
];

const RETURN_REASONS = [
    'Không vừa size / form giày',
    'Giao sai màu / sai size / sai sản phẩm',
    'Sản phẩm lỗi (bung keo, đứt chỉ, trầy xước...)',
    'Không giống mô tả / hình ảnh',
    'Lý do khác',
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

/** Đọc lý do từ form (dùng chung cho hủy đơn và đổi/trả). */
function read_reason_from_post(array $allowed): string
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

if ($_SERVER['REQUEST_METHOD'] == 'POST' && ($_POST['action'] ?? '') == 'cancel') {
    $oid    = (int)($_POST['id'] ?? 0);
    $reason = read_reason_from_post(CANCEL_REASONS);

    if ($reason == '') {
        flash('Vui lòng chọn hoặc nhập lý do hủy đơn.', 'danger');
    } else {
        $done = q("UPDATE orders
                   SET status='cancelled', cancel_reason=?, cancelled_by='customer', cancelled_at=NOW()
                   WHERE id=? AND user_id=? AND status='pending'",
                  [$reason, $oid, $uid])->rowCount();

        if ($done) {
            restore_stock($oid);
            flash('Đã hủy đơn hàng.');
        } else {
            flash('Chỉ hủy được đơn chưa xác nhận.', 'danger');
        }
    }
    redirect("orders.php?id=$oid");
}

/* ====================================================================
   1B. GỬI YÊU CẦU ĐỔI / TRẢ HÀNG (chỉ khi đơn đã giao - delivered)
   ==================================================================== */
if ($_SERVER['REQUEST_METHOD'] == 'POST' && ($_POST['action'] ?? '') == 'return_request') {
    $oid    = (int)($_POST['id'] ?? 0);
    $type   = $_POST['return_type'] ?? '';
    $reason = read_reason_from_post(RETURN_REASONS);
    $note   = mb_substr(trim($_POST['note'] ?? ''), 0, 500);

    $checkOrder = q("SELECT id, status FROM orders WHERE id=? AND user_id=?", [$oid, $uid])->fetch();

    if (!$checkOrder) {
        flash('Không tìm thấy đơn hàng.', 'danger');
    } elseif ($checkOrder['status'] != 'delivered') {
        flash('Chỉ có thể yêu cầu đổi/trả cho đơn hàng đã giao.', 'danger');
    } elseif (!isset(RETURN_TYPES[$type])) {
        flash('Vui lòng chọn loại yêu cầu (đổi hàng hoặc trả hàng).', 'danger');
    } elseif ($reason == '') {
        flash('Vui lòng chọn hoặc nhập lý do đổi/trả.', 'danger');
    } else {
        $existing = q(
            "SELECT id, status FROM order_returns
             WHERE order_id=? AND user_id=? AND status IN ('requested','approved','completed')
             ORDER BY id DESC LIMIT 1",
            [$oid, $uid]
        )->fetch();

        if ($existing) {
            flash('Đơn hàng này đã có yêu cầu đổi/trả đang được xử lý hoặc đã hoàn tất.', 'warning');
        } else {
            q(
                "INSERT INTO order_returns (order_id, user_id, type, reason, note, status)
                 VALUES (?, ?, ?, ?, ?, 'requested')",
                [$oid, $uid, $type, $reason, $note !== '' ? $note : null]
            );
            flash('Đã gửi yêu cầu đổi/trả hàng. Cửa hàng sẽ kiểm tra và phản hồi sớm.');
        }
    }
    redirect("orders.php?id=$oid");
}

/* ====================================================================
   2. LẤY DỮ LIỆU (làm trước khi xuất HTML để redirect luôn hoạt động)
   ==================================================================== */
$orderId     = (int)($_GET['id'] ?? 0);
$order       = null;
$returnReq   = null;

if ($orderId) {
    $order = q("SELECT * FROM orders WHERE id=? AND user_id=?", [$orderId, $uid])->fetch();
    if (!$order) redirect('orders.php');

    $items = q("SELECT * FROM order_items WHERE order_id=?", [$order['id']])->fetchAll();

    $returnReq = q(
        "SELECT * FROM order_returns WHERE order_id=? AND user_id=? ORDER BY id DESC LIMIT 1",
        [$order['id'], $uid]
    )->fetch();

    $steps = [
        'pending'   => '🕒',
        'confirmed' => '📋',
        'shipping'  => '🚚',
        'delivered' => '✅',
    ];
    $stepKeys = array_keys($steps);
    $current  = array_search($order['status'], $stepKeys);
    if ($current === false) $current = -1;
} else {
    $orders = q("SELECT * FROM orders WHERE user_id=? ORDER BY id DESC", [$uid])->fetchAll();
}

include 'includes/header.php';
?>

<style>
    .trk { display: flex; margin: 20px 0 28px; }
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

<?php if ($order): ?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
    <h3 class="m-0">Đơn #<?= $order['id'] ?> <?= badge($order['status']) ?></h3>
    <span class="text-muted">Đặt lúc <?= date('d/m/Y H:i', strtotime($order['created_at'])) ?></span>
</div>

<?php if ($order['status'] == 'cancelled'): ?>
    <?php
        $by = ['customer' => ' bởi bạn', 'admin' => ' bởi cửa hàng'][$order['cancelled_by'] ?? ''] ?? '';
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
        <?php foreach ($stepKeys as $k => $s):
            $class = $k < $current ? 'done' : ($k == $current ? 'current' : ''); ?>
            <div class="trk-step <?= $class ?>">
                <?= $k < $current ? '✔' : $steps[$s] ?> <?= STATUS[$s] ?>
                <?php if ($k == $current): ?><small>Trạng thái hiện tại</small><?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php if ($returnReq): ?>
    <?php
        $rStatus = $returnReq['status'];
        $rLabel  = RETURN_STATUS_LABEL[$rStatus] ?? $rStatus;
        $rBadge  = RETURN_STATUS_BADGE[$rStatus] ?? 'bg-secondary';
    ?>
    <div class="card border-primary shadow-sm mb-4">
        <div class="card-header bg-light d-flex justify-content-between align-items-center">
            <span class="fw-semibold">🔁 Yêu cầu <?= e(RETURN_TYPES[$returnReq['type']] ?? $returnReq['type']) ?></span>
            <span class="badge <?= $rBadge ?>"><?= e($rLabel) ?></span>
        </div>
        <div class="card-body">
            <div><strong>Lý do:</strong> <?= e($returnReq['reason']) ?></div>
            <?php if (!empty($returnReq['note'])): ?>
                <div class="mt-1"><strong>Ghi chú của bạn:</strong> <?= e($returnReq['note']) ?></div>
            <?php endif; ?>
            <?php if (!empty($returnReq['admin_note'])): ?>
                <div class="mt-2 alert alert-secondary py-2 mb-0">
                    <strong>Phản hồi từ cửa hàng:</strong> <?= e($returnReq['admin_note']) ?>
                </div>
            <?php endif; ?>
            <small class="text-muted d-block mt-2">
                Gửi lúc <?= date('d/m/Y H:i', strtotime($returnReq['created_at'])) ?>
            </small>
        </div>
    </div>
<?php endif; ?>

<?php $paid = ($order['payment_status'] == 'paid'); ?>
<div class="row g-3 mb-4">
    <div class="col-md-6">
        <div class="card shadow-sm h-100 info-card">
            <div class="card-body">
                <h5 class="card-title">📍 Thông tin giao hàng</h5>
                <dl class="mb-0">
                    <dt>Người nhận</dt><dd><?= e($order['receiver_name']) ?></dd>
                    <dt>Số điện thoại</dt><dd><?= e($order['phone']) ?></dd>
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
                    <dt>Phương thức</dt><dd><?= PAY[$order['payment_method']] ?? e($order['payment_method']) ?></dd>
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
                        <td><?= e($i['product_name']) ?></td>
                        <td><?= e($i['color']) ?> / <?= e($i['size']) ?></td>
                        <td class="text-end"><?= money($i['price']) ?></td>
                        <td class="text-center"><?= $i['quantity'] ?></td>
                        <td class="text-end"><?= money($i['subtotal']) ?></td>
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
                    <td class="text-end">-<?= money($order['discount']) ?></td>
                </tr>
                <tr>
                    <td colspan="4" class="text-end fw-bold">Tổng cộng</td>
                    <td class="text-end fw-bold fs-5 text-danger"><?= money($order['total']) ?></td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>

<?php
$canRequestReturn = (
    $order['status'] == 'delivered'
    && (!$returnReq || $returnReq['status'] == 'rejected')
);
?>

<div class="d-flex flex-wrap gap-2">
    <a href="orders.php" class="btn btn-outline-dark">← Lịch sử đơn hàng</a>

    <?php if (!$paid && $order['payment_method'] != 'cod' && $order['status'] != 'cancelled'): ?>
        <a class="btn btn-success" href="pay.php?id=<?= $order['id'] ?>">Thanh toán ngay</a>
    <?php endif; ?>

    <?php if ($order['status'] == 'pending'): ?>
        <a href="#cancelBox" class="btn btn-outline-danger"
           onclick="document.getElementById('cancelBox').open = true">Hủy đơn</a>
    <?php endif; ?>

    <?php if ($canRequestReturn): ?>
        <a href="#returnBox" class="btn btn-outline-primary"
           onclick="document.getElementById('returnBox').open = true">Yêu cầu đổi / trả hàng</a>
    <?php endif; ?>
</div>

<?php if ($order['status'] == 'pending'): ?>
    <details class="card border-danger shadow-sm mt-4" id="cancelBox">
        <summary class="card-header text-danger fw-semibold" style="cursor:pointer">Hủy đơn hàng</summary>
        <div class="card-body">
            <form method="post" onsubmit="return confirm('Xác nhận hủy đơn hàng này?')">
                <input type="hidden" name="action" value="cancel">
                <input type="hidden" name="id" value="<?= $order['id'] ?>">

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

<?php if ($canRequestReturn): ?>
    <details class="card border-primary shadow-sm mt-4" id="returnBox">
        <summary class="card-header text-primary fw-semibold" style="cursor:pointer">Gửi yêu cầu đổi / trả hàng</summary>
        <div class="card-body">
            <form method="post" onsubmit="return confirm('Gửi yêu cầu đổi/trả cho đơn hàng này?')">
                <input type="hidden" name="action" value="return_request">
                <input type="hidden" name="id" value="<?= $order['id'] ?>">

                <label class="form-label fw-semibold">Hình thức</label>
                <select name="return_type" class="form-select mb-3" required>
                    <option value="">-- Chọn đổi hàng hoặc trả hàng --</option>
                    <?php foreach (RETURN_TYPES as $k => $label): ?>
                        <option value="<?= e($k) ?>"><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>

                <label class="form-label fw-semibold">Lý do</label>
                <select name="reason" id="returnReason" class="form-select mb-2" required>
                    <option value="">-- Chọn lý do --</option>
                    <?php foreach (RETURN_REASONS as $r): ?>
                        <option value="<?= e($r) ?>"><?= e($r) ?></option>
                    <?php endforeach; ?>
                </select>

                <textarea name="reason_other" id="returnOther" class="form-control mb-3" rows="2" maxlength="200"
                          placeholder="Nhập lý do chi tiết" style="display:none"></textarea>

                <label class="form-label fw-semibold">Ghi chú thêm (ví dụ: muốn đổi sang size 42 hoặc màu trắng)</label>
                <textarea name="note" class="form-control mb-3" rows="2" maxlength="500"
                          placeholder="Không bắt buộc"></textarea>

                <button class="btn btn-primary">Gửi yêu cầu</button>
            </form>
        </div>
    </details>

    <script>
        document.getElementById('returnReason').addEventListener('change', function () {
            const other = document.getElementById('returnOther');
            const show  = this.value === 'Lý do khác';
            other.style.display = show ? 'block' : 'none';
            other.required = show;
        });
    </script>
<?php endif; ?>

<?php else: ?>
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
                    <?php foreach ($orders as $r): $isPaid = ($r['payment_status'] == 'paid'); ?>
                        <tr>
                            <td class="fw-semibold">#<?= $r['id'] ?></td>
                            <td><?= date('d/m/Y H:i', strtotime($r['created_at'])) ?></td>
                            <td class="text-end"><?= money($r['total']) ?></td>
                            <td>
                                <span class="badge <?= $isPaid ? 'bg-success' : 'bg-warning text-dark' ?>">
                                    <?= $isPaid ? 'Đã thanh toán' : 'Chưa thanh toán' ?>
                                </span>
                            </td>
                            <td><?= badge($r['status']) ?></td>
                            <td class="text-end">
                                <a class="btn btn-sm btn-outline-dark" href="?id=<?= $r['id'] ?>">Chi tiết</a>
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
