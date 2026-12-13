<?php
require 'config.php';
require_login();

$title = 'Thanh toán';
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);

// Chỉ cho phép chủ đơn hàng xem và thanh toán đơn của mình.
$order = q(
    "SELECT * FROM orders WHERE id = ? AND user_id = ?",
    [$id, user()['id']]
)->fetch();

if (!$order || $order['status'] === 'cancelled') {
    flash('Không tìm thấy đơn hàng hoặc đơn hàng đã bị hủy.', 'danger');
    redirect('orders.php');
}

if ($order['payment_status'] === 'paid') {
    flash('Đơn hàng này đã được thanh toán.');
    redirect("orders.php?id=$id");
}

if (!in_array($order['payment_method'], ['online', 'bank'], true)) {
    flash('Đơn hàng này không sử dụng thanh toán online.', 'warning');
    redirect("orders.php?id=$id");
}

// Tạo token chống gửi form giả mạo trong bản mô phỏng.
if (empty($_SESSION['pay_demo_token'])) {
    $_SESSION['pay_demo_token'] = bin2hex(random_bytes(32));
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['token'] ?? '';
    if (!is_string($token) || !hash_equals($_SESSION['pay_demo_token'], $token)) {
        $error = 'Phiên thanh toán không hợp lệ. Vui lòng tải lại trang.';
    } else {
        // MÔ PHỎNG ĐỒ ÁN: không gọi ngân hàng/VNPay và không phát sinh giao dịch thật.
        // Chỉ cập nhật đơn thuộc tài khoản đang đăng nhập và còn unpaid.
        $updated = q(
            "UPDATE orders
             SET payment_status = 'paid'
             WHERE id = ? AND user_id = ? AND payment_status = 'unpaid' AND status <> 'cancelled'",
            [$id, user()['id']]
        )->rowCount();

        unset($_SESSION['pay_demo_token']);
        if ($updated) {
            flash('Thanh toán mô phỏng thành công! Đơn hàng đã chuyển sang trạng thái đã thanh toán.');
        } else {
            flash('Đơn hàng đã được xử lý hoặc không còn ở trạng thái chờ thanh toán.', 'warning');
        }
        redirect("orders.php?id=$id");
    }
}

include 'includes/header.php';
?>
<style>
.pay-wrap{max-width:920px;margin:18px auto 46px}
.pay-card{background:#fff;border:1px solid #e6eaf0;border-radius:18px;overflow:hidden;box-shadow:0 12px 35px rgba(15,23,42,.08)}
.pay-head{background:#fff;padding:24px 28px;border-bottom:1px solid #edf0f4;display:flex;align-items:center;justify-content:space-between;gap:16px}
.vnpay-brand{display:flex;align-items:center;gap:12px;font-weight:800;font-size:25px;color:#07549a;letter-spacing:-1px}
.vnpay-mark{width:43px;height:34px;position:relative;display:inline-block}
.vnpay-mark:before,.vnpay-mark:after{content:"";position:absolute;width:25px;height:17px;transform:skew(-25deg) rotate(-25deg);border-radius:3px}
.vnpay-mark:before{background:#e31e35;left:1px;top:2px}
.vnpay-mark:after{background:#0874b9;right:1px;bottom:2px}
.pay-body{padding:28px}
.pay-summary{background:#f6f8fb;border:1px solid #e8edf3;border-radius:13px;padding:18px;margin-bottom:22px}
.pay-line{display:flex;justify-content:space-between;gap:14px;padding:7px 0}
.pay-total{font-size:25px;font-weight:800;color:#df2638}
.pay-qr-panel{border:1px dashed #cbd5e1;border-radius:14px;padding:22px;text-align:center;background:#fbfdff}
.fake-qr{width:174px;height:174px;margin:14px auto;background:#fff;border:9px solid white;box-shadow:0 0 0 1px #dce3eb;display:grid;grid-template-columns:repeat(13,1fr);grid-template-rows:repeat(13,1fr);gap:2px;padding:2px}
.fake-qr span{background:#fff}
.fake-qr span.on{background:#172033}
.pay-note{font-size:13px;color:#64748b}
.pay-actions{display:flex;flex-wrap:wrap;gap:10px;margin-top:22px}
.pay-actions .btn{padding:11px 18px;font-weight:700}
.demo-pill{background:#fff4d6;color:#8a5b00;border:1px solid #f5dfa0;border-radius:999px;padding:6px 11px;font-size:12px;font-weight:700;white-space:nowrap}
@media(max-width:600px){.pay-head,.pay-body{padding:18px}.pay-head{align-items:flex-start;flex-direction:column}.pay-total{font-size:21px}}
</style>

<div class="pay-wrap">
    <div class="pay-card">
        <div class="pay-head">
            <div class="vnpay-brand"><span class="vnpay-mark"></span><span>VNPAY</span></div>
            <!-- <span class="demo-pill">CHẾ ĐỘ MÔ PHỎNG ĐỒ ÁN</span> -->
        </div>

        <div class="pay-body">
            <h3 class="fw-bold mb-1">Thanh toán đơn hàng #<?= (int)$order['id'] ?></h3>
            <p class="text-muted mb-4">Vui lòng kiểm tra thông tin trước khi xác nhận.</p>

            <?php if ($error): ?>
                <div class="alert alert-danger"><?= e($error) ?></div>
            <?php endif; ?>

            <div class="pay-summary">
                <div class="pay-line"><span class="text-muted">Mã đơn hàng</span><strong>#<?= (int)$order['id'] ?></strong></div>
                <div class="pay-line"><span class="text-muted">Người nhận</span><strong><?= e($order['receiver_name']) ?></strong></div>
                <div class="pay-line"><span class="text-muted">Phương thức</span><strong><?= $order['payment_method'] === 'online' ? 'VNPay (mô phỏng)' : 'Chuyển khoản ngân hàng (mô phỏng)' ?></strong></div>
                <hr class="my-2">
                <div class="pay-line align-items-center"><span class="fw-semibold">Tổng thanh toán</span><span class="pay-total"><?= money($order['total']) ?></span></div>
            </div>

            <?php if ($order['payment_method'] === 'online'): ?>
                <div class="pay-qr-panel">
                    <div class="fw-bold fs-5">Cổng thanh toán VNPay</div>
                    <!-- <div class="text-muted small">Mã QR minh họa – không dùng để chuyển tiền thật</div> -->
                    <div class="fake-qr" aria-label="Mã QR trang trí, không thể quét thanh toán">
                        <?php
                        // Tạo họa tiết dạng QR để minh họa giao diện; đây KHÔNG phải QR thanh toán.
                        $pattern = [
                            '1111100101111','1000101101001','1010100111011','1000101010001','1111101011111',
                            '0000000110000','1101011010110','0110110101101','1011001110010','0000001011011',
                            '1111101100101','1000100111110','1111101010011'
                        ];
                        foreach ($pattern as $line) {
                            foreach (str_split($line) as $bit) {
                                echo '<span class="' . ($bit === '1' ? 'on' : '') . '"></span>';
                            }
                        }
                        ?>
                    </div>
                    <div class="fw-semibold">Số tiền: <?= money($order['total']) ?></div>
                    <!-- <div class="pay-note mt-2">Đây là trang thanh toán giả lập phục vụ trình diễn bài tập PHP. Không kết nối hệ thống VNPay thật.</div> -->
                </div>
            <?php else: ?>
                <div class="alert alert-info mb-0">
                    <strong>Thông tin chuyển khoản minh họa</strong><br>
                    Ngân hàng: Vietcombank<br>
                    Số tài khoản: 0123456789<br>
                    Chủ tài khoản: CONG TY SHOE SHOP<br>
                    Nội dung: DH<?= (int)$order['id'] ?><br>
                    <small>Thông tin trên chỉ phục vụ mô phỏng đồ án, không chuyển tiền thật.</small>
                </div>
            <?php endif; ?>

            <form method="post" class="pay-actions" onsubmit="return confirm('Xác nhận thanh toán mô phỏng cho đơn hàng này?')">
                <input type="hidden" name="id" value="<?= (int)$order['id'] ?>">
                <input type="hidden" name="token" value="<?= e($_SESSION['pay_demo_token']) ?>">
                <button type="submit" class="btn btn-success">✓ Tôi đã thanh toán (mô phỏng)</button>
                <a class="btn btn-outline-secondary" href="orders.php?id=<?= (int)$order['id'] ?>">Thanh toán sau</a>
            </form>
        </div>
    </div>
    <p class="text-center text-muted small mt-3">ShoeShop · Chức năng thanh toán mô phỏng dành cho đồ án học tập</p>
</div>

<?php include 'includes/footer.php'; ?>
