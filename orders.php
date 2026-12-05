<?php
require 'config.php';
require_login();
$title = 'Đơn hàng';
$uid   = user()['id'];

/* ====================================================================
   1. HỦY ĐƠN (chỉ hủy được khi đơn đang chờ xác nhận)
   ==================================================================== */
// Các lý do khách có thể chọn khi hủy đơn
const CANCEL_REASONS = [
    'Tôi muốn đổi sản phẩm / màu / size',
    'Tôi đổi ý, không muốn mua nữa',
    'Tìm được nơi bán giá tốt hơn',
    'Nhập sai thông tin giao hàng',
    'Thời gian giao hàng quá lâu',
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

if ($_SERVER['REQUEST_METHOD'] == 'POST' && ($_POST['action'] ?? '') == 'cancel') {
    $oid    = (int)$_POST['id'];
    $reason = read_cancel_reason(CANCEL_REASONS);

    if ($reason == '') {
        flash('Vui lòng chọn hoặc nhập lý do hủy đơn.', 'danger');
    } else {
        // Điều kiện status='pending' đảm bảo chỉ hủy được đơn chưa xác nhận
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
   2. LẤY DỮ LIỆU (làm trước khi xuất HTML để redirect luôn hoạt động)
   ==================================================================== */
$orderId = (int)($_GET['id'] ?? 0);
$order   = null;

if ($orderId) {
    $order = q("SELECT * FROM orders WHERE id=? AND user_id=?", [$orderId, $uid])->fetch();
    if (!$order) redirect('orders.php');

    $items = q("SELECT * FROM order_items WHERE order_id=?", [$order['id']])->fetchAll();

    // Các bước của đơn hàng, theo thứ tự -> biểu tượng hiển thị
    $steps = [
        'pending'   => '🕒',
        'confirmed' => '📋',
        'shipping'  => '🚚',
        'delivered' => '✅',
    ];
    $stepKeys = array_keys($steps);
    $current  = array_search($order['status'], $stepKeys);   // vị trí bước hiện tại
    if ($current === false) $current = -1;
} else {
    $orders = q("SELECT * FROM orders WHERE user_id=? ORDER BY id DESC", [$uid])->fetchAll();
}

include 'includes/header.php';
?>

<style>
    /* ----- Thanh trạng thái dạng mũi tên ----- */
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
</style>

<?php if ($order): ?>
<!-- ====================================================================
     CHI TIẾT ĐƠN HÀNG
     ==================================================================== -->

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

<div class="d-flex flex-wrap gap-2">
    <a href="orders.php" class="btn btn-outline-dark">← Lịch sử đơn hàng</a>

    <?php if (!$paid && $order['payment_method'] != 'cod' && $order['status'] != 'cancelled'): ?>
        <a class="btn btn-success" href="pay.php?id=<?= $order['id'] ?>">Thanh toán ngay</a>
    <?php endif; ?>

    <?php if ($order['status'] == 'pending'): ?>
        <a href="#cancelBox" class="btn btn-outline-danger"
           onclick="document.getElementById('cancelBox').open = true">Hủy đơn</a>
    <?php endif; ?>
</div>

<?php if ($order['status'] == 'pending'): ?>
    <!-- Khung chọn lý do hủy (bấm "Hủy đơn" để mở) -->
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
        // Chọn "Lý do khác" thì hiện ô nhập, bắt buộc nhập
        document.getElementById('cancelReason').addEventListener('change', function () {
            const other = document.getElementById('cancelOther');
            const show  = this.value === 'Lý do khác';
            other.style.display = show ? 'block' : 'none';
            other.required = show;
        });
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
