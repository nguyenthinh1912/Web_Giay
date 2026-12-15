<?php
require 'config.php';
require_login();
$title = 'Đặt hàng';

$selectedIds = array_values(array_unique(array_map('intval', (array)($_SESSION['checkout_items'] ?? []))));
if (!$selectedIds) {
    flash('Vui lòng chọn sản phẩm trong giỏ hàng để đặt hàng.', 'warning');
    redirect('cart.php');
}

$items = array_values(array_filter(cart_items(), fn($item) => in_array((int)$item['cid'], $selectedIds, true)));
if (!$items) {
    unset($_SESSION['checkout_items']);
    flash('Các sản phẩm đã chọn không còn trong giỏ hàng.', 'warning');
    redirect('cart.php');
}

$total = array_sum(array_column($items, 'sub'));
$disc = coupon_discount($total);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $requestedMethod = (string)($_POST['payment_method'] ?? 'cod');
    $pm = array_key_exists($requestedMethod, PAY) ? $requestedMethod : 'cod';

    if ($name === '' || $phone === '' || $address === '') {
        flash('Vui lòng nhập đầy đủ thông tin giao hàng.', 'danger');
        redirect('checkout.php');
    }
    if (!preg_match('/^[0-9+().\s-]{8,20}$/', $phone)) {
        flash('Số điện thoại không hợp lệ.', 'danger');
        redirect('checkout.php');
    }

    $oid = 0;
    try {
        $pdo->beginTransaction();

        // Đọc lại giỏ hàng trong lúc đặt để không dùng số lượng/giá cũ từ trang trước.
        $freshItems = [];
        $freshTotal = 0;
        foreach ($items as $item) {
            $row = q(
                "SELECT ci.id cid, ci.quantity qty, v.id vid, v.color, v.size, v.stock,
                        p.id pid, p.name, p.price, p.sale_price
                 FROM cart_items ci
                 JOIN carts c ON c.id = ci.cart_id
                 JOIN products p ON p.id = ci.product_id AND p.status = 1
                 JOIN variants v ON v.id = ci.variant_id AND v.product_id = p.id
                 WHERE ci.id = ? AND c.user_id = ? FOR UPDATE",
                [$item['cid'], user()['id']]
            )->fetch();

            if (!$row || (int)$row['qty'] < 1 || (int)$row['stock'] < (int)$row['qty']) {
                throw new Exception('Sản phẩm "' . ($item['name'] ?? '') . '" không đủ hàng hoặc đã ngừng kinh doanh.');
            }
            $row['unit'] = eff_price($row);
            $row['sub'] = $row['unit'] * (int)$row['qty'];
            $freshTotal += $row['sub'];
            $freshItems[] = $row;
        }

        $freshDisc = coupon_discount($freshTotal);
        foreach ($freshItems as $item) {
            $updated = q(
                "UPDATE variants SET stock = stock - ? WHERE id = ? AND stock >= ?",
                [$item['qty'], $item['vid'], $item['qty']]
            )->rowCount();
            if (!$updated) {
                throw new Exception('Sản phẩm "' . $item['name'] . '" vừa hết hàng. Vui lòng kiểm tra lại giỏ hàng.');
            }
        }

        q(
            "INSERT INTO orders(user_id, receiver_name, phone, address, payment_method, discount, total, coupon_code)
             VALUES(?,?,?,?,?,?,?,?)",
            [user()['id'], $name, $phone, $address, $pm, $freshDisc, $freshTotal - $freshDisc,
             $freshDisc ? ($_SESSION['coupon'] ?? null) : null]
        );
        $oid = (int)$pdo->lastInsertId();

        foreach ($freshItems as $item) {
            q(
                "INSERT INTO order_items(order_id, product_id, variant_id, product_name, color, size, price, quantity, subtotal)
                 VALUES(?,?,?,?,?,?,?,?,?)",
                [$oid, $item['pid'], $item['vid'], $item['name'], $item['color'], $item['size'],
                 $item['unit'], $item['qty'], $item['sub']]
            );
            sync_qty($item['pid']);
            q("DELETE FROM cart_items WHERE id = ? AND cart_id = ?", [$item['cid'], cart_id()]);
        }

        $pdo->commit();

        // Email là tác vụ phụ: lỗi SMTP không được rollback hoặc làm mất đơn đã tạo.
        unset($_SESSION['coupon'], $_SESSION['checkout_items']);
        $u = user();
        $orderData = [
            'id' => $oid,
            'receiver_name' => $name,
            'phone' => $phone,
            'address' => $address,
            'payment_method' => $pm,
            'discount' => $freshDisc,
            'total' => $freshTotal - $freshDisc,
        ];
        if (!mail_order_placed($orderData, $freshItems, $u['email'], $u['name'])) {
            error_log('Không gửi được email xác nhận cho đơn hàng #' . $oid);
            flash('Đặt hàng thành công. Tuy nhiên email xác nhận chưa gửi được; bạn vẫn có thể xem đơn trong mục đơn hàng.', 'warning');
        } else {
            flash('Đặt hàng thành công! Email xác nhận đã được gửi.');
        }

        redirect($pm === 'cod' ? "orders.php?id=$oid" : "pay.php?id=$oid");
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Checkout error: ' . $ex->getMessage());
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
            <input class="form-control mb-2" name="name" value="<?= e($u['name']) ?>" placeholder="Người nhận" required maxlength="150">
            <input class="form-control mb-2" name="phone" value="<?= e($u['phone'] ?? '') ?>" placeholder="Số điện thoại" required maxlength="20">
            <input class="form-control mb-3" name="address" value="<?= e($u['address'] ?? '') ?>" placeholder="Địa chỉ giao hàng" required maxlength="500">
            <h5>Phương thức thanh toán</h5>
            <?php foreach (PAY as $key => $label): ?>
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="payment_method" value="<?= e($key) ?>" id="p<?= e($key) ?>" <?= $key === 'cod' ? 'checked' : '' ?>>
                    <label class="form-check-label" for="p<?= e($key) ?>"><?= e($label) ?></label>
                </div>
            <?php endforeach; ?>
            <button class="btn btn-danger mt-3" type="submit">Xác nhận đặt hàng</button>
            <a href="cart.php" class="btn btn-outline-dark mt-3">← Quay lại giỏ hàng</a>
        </form>
    </div>
    <div class="col-md-5 ms-auto">
        <h3>Đơn hàng</h3>
        <?php foreach ($items as $item): ?>
            <div class="d-flex justify-content-between gap-3">
                <span><?= e($item['name']) ?> (<?= e($item['color']) ?>/<?= e($item['size']) ?>) × <?= (int)$item['qty'] ?></span>
                <span><?= money($item['sub']) ?></span>
            </div>
        <?php endforeach; ?>
        <hr>
        Giảm giá: -<?= money($disc) ?>
        <h4>Tổng: <?= money($total - $disc) ?></h4>
    </div>
</div>
<?php include 'includes/footer.php'; ?>
