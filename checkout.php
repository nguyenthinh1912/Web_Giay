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

    $pdo->beginTransaction();
    try {
        // Kiểm tra và trừ tồn kho từng màu/size
        foreach ($items as $i) {
            $ok = $i['vid'] && q("UPDATE variants SET stock=stock-? WHERE id=? AND stock>=?", [$i['qty'], $i['vid'], $i['qty']])->rowCount();
            if (!$ok) throw new Exception('Sản phẩm "' . $i['name'] . '" không đủ hàng.');
        }

        q("INSERT INTO orders(user_id, receiver_name, phone, address, payment_method, discount, total, coupon_code) VALUES(?,?,?,?,?,?,?,?)", [
            user()['id'], trim($_POST['name']), trim($_POST['phone']), trim($_POST['address']),
            $pm, $disc, $total - $disc, $disc ? $_SESSION['coupon'] : null,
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

            <h5>Phương thức thanh toán</h5>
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
        <h4>Tổng: <?= money($total - $disc) ?></h4>
    </div>
</div>

<?php include 'includes/footer.php'; ?>