<?php
require 'config.php';
require_login();
$title = 'Đặt hàng';

// Chỉ lấy các sản phẩm khách đã tích chọn trong giỏ (cart.php lưu vào session)
$items = cart_items();
$sel   = $_SESSION['checkout_items'] ?? [];
if (!$sel) {
    flash('Vui lòng chọn sản phẩm trong giỏ hàng để đặt hàng.', 'warning');
    redirect('cart.php');
}
$items = array_values(array_filter($items, fn($i) => in_array((int)$i['cid'], $sel, true)));
if (!$items) redirect('cart.php');

$total = array_sum(array_column($items, 'sub'));
$disc  = coupon_discount($total);

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $pm = array_key_exists($_POST['payment_method'] ?? '', PAY) ? $_POST['payment_method'] : 'cod';

    // Phí ship luôn tính lại ở server, không nhận số tiền từ form
    $sm  = $_POST['shipping_method'] ?? '';
    $sm  = is_string($sm) && isset(SHIP[$sm]) ? $sm : 'standard';
    $fee = ship_fee($sm, (int)$total);

    $pdo->beginTransaction();
    try {
        // Kiểm tra và trừ tồn kho từng màu/size
        foreach ($items as $i) {
            $ok = $i['vid'] && q("UPDATE variants SET stock=stock-? WHERE id=? AND stock>=?", [$i['qty'], $i['vid'], $i['qty']])->rowCount();
            if (!$ok) throw new Exception('Sản phẩm "' . $i['name'] . '" không đủ hàng.');
        }

        q("INSERT INTO orders(user_id, receiver_name, phone, address, payment_method, discount, total, coupon_code, shipping_method, shipping_fee) VALUES(?,?,?,?,?,?,?,?,?,?)", [
            user()['id'], trim($_POST['name']), trim($_POST['phone']), trim($_POST['address']),
            $pm, $disc, $total - $disc + $fee, $disc ? $_SESSION['coupon'] : null,
            $sm, $fee,
        ]);
        $oid = $pdo->lastInsertId();

        foreach ($items as $i) {
            q("INSERT INTO order_items(order_id, product_id, variant_id, product_name, color, size, price, quantity, subtotal) VALUES(?,?,?,?,?,?,?,?,?)",
              [$oid, $i['pid'], $i['vid'], $i['name'], $i['color'], $i['size'], $i['unit'], $i['qty'], $i['sub']]);
            sync_qty($i['pid']);
        }

        // Chỉ xóa các sản phẩm đã mua khỏi giỏ, những sản phẩm không tích vẫn còn nguyên
        foreach ($items as $i) {
            q("DELETE FROM cart_items WHERE id=? AND cart_id=?", [$i['cid'], cart_id()]);
        }
        $pdo->commit();
        unset($_SESSION['coupon'], $_SESSION['checkout_items']);

        redirect($pm == 'cod' ? "orders.php?id=$oid" : "pay.php?id=$oid");

    } catch (Exception $ex) {
        $pdo->rollBack();
        flash($ex->getMessage(), 'danger');
        redirect('cart.php');
    }
}

$u = user();
include 'includes/header.php';
?>

<div class="row">
    <div class="col-md-6">
        <h3>Thông tin giao hàng</h3>
        <form method="post">
            <input class="form-control mb-2" name="name"    value="<?= e($u['name']) ?>"    placeholder="Người nhận" required>
            <input class="form-control mb-2" name="phone"   value="<?= e($u['phone']) ?>"   placeholder="Số điện thoại" required>
            <input class="form-control mb-3" name="address" value="<?= e($u['address']) ?>" placeholder="Địa chỉ giao hàng" required>

            <h5>Phương thức giao hàng</h5>
            <?php foreach (SHIP as $k => $s): $f = ship_fee($k, (int)$total); ?>
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="shipping_method" value="<?= $k ?>" id="s<?= $k ?>"
                           data-fee="<?= $f ?>" data-total="<?= $total - $disc + $f ?>" <?= $k == 'standard' ? 'checked' : '' ?>>
                    <label class="form-check-label" for="s<?= $k ?>">
                        <?= e($s['name']) ?> (<?= e($s['time']) ?>): <b><?= $f ? money($f) : 'Miễn phí' ?></b>
                    </label>
                </div>
            <?php endforeach; ?>

            <h5 class="mt-3">Phương thức thanh toán</h5>
            <?php foreach (PAY as $k => $v): ?>
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="payment_method" value="<?= $k ?>" id="p<?= $k ?>" <?= $k == 'cod' ? 'checked' : '' ?>>
                    <label class="form-check-label" for="p<?= $k ?>"><?= $v ?></label>
                </div>
            <?php endforeach; ?>

            <button class="btn btn-danger mt-3">Xác nhận đặt hàng</button>
            <a href="cart.php" class="btn btn-outline-dark mt-3">← Quay lại giỏ hàng</a>
        </form>
    </div>

    <div class="col-md-5 ms-auto">
        <h3>Đơn hàng</h3>
        <?php foreach ($items as $i): ?>
            <div class="d-flex justify-content-between">
                <span><?= e($i['name']) ?> (<?= e($i['color']) ?>/<?= e($i['size']) ?>) × <?= $i['qty'] ?></span>
                <span><?= money($i['sub']) ?></span>
            </div>
        <?php endforeach; ?>
        <hr>
        Giảm giá: -<?= money($disc) ?>
        <?php $defFee = ship_fee('standard', (int)$total); ?>
        <div>Phí giao hàng: <span id="shipFee"><?= money($defFee) ?></span></div>
        <h4>Tổng: <span id="grandTotal"><?= money($total - $disc + $defFee) ?></span></h4>
    </div>
</div>

<script>
const vnd = n => Number(n).toLocaleString('vi-VN') + 'đ';
document.querySelectorAll('[name="shipping_method"]').forEach(r => r.addEventListener('change', () => {
    document.getElementById('shipFee').textContent = vnd(r.dataset.fee);
    document.getElementById('grandTotal').textContent = vnd(r.dataset.total);
}));
</script>

<?php include 'includes/footer.php'; ?>