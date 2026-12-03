<?php
require 'config.php';
$title = 'Giỏ hàng';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $action = $_POST['action'] ?? '';

    // Thêm vào giỏ: cần đăng nhập vì giỏ hàng lưu theo tài khoản
    if ($action == 'add') {
        if (!user()) {
            flash('Vui lòng đăng nhập để thêm sản phẩm vào giỏ hàng.', 'warning');
            redirect('login.php');
        }
        $vid = (int)$_POST['variant_id'];
        $qty = max(1, (int)$_POST['qty']);
        $v = q("SELECT id, product_id, stock FROM variants WHERE id=?", [$vid])->fetch();

        if ($v && $v['stock'] > 0) {
            $cid = cart_id();
            $row = q("SELECT id, quantity FROM cart_items WHERE cart_id=? AND variant_id=?", [$cid, $vid])->fetch();
            if ($row) {
                q("UPDATE cart_items SET quantity=? WHERE id=?", [min($row['quantity'] + $qty, $v['stock']), $row['id']]);
            } else {
                q("INSERT INTO cart_items(cart_id, product_id, variant_id, quantity) VALUES(?,?,?,?)", [$cid, $v['product_id'], $vid, min($qty, $v['stock'])]);
            }
            flash('Đã thêm vào giỏ hàng.');
        } else {
            flash('Sản phẩm đã hết hàng.', 'danger');
        }
        redirect('cart.php');
    }

    require_login();
    $cid = cart_id();

    if ($action == 'update') {
        foreach ($_POST['qty'] as $itemId => $qty) {
            if ((int)$qty <= 0) q("DELETE FROM cart_items WHERE id=? AND cart_id=?", [(int)$itemId, $cid]);
            else q("UPDATE cart_items SET quantity=? WHERE id=? AND cart_id=?", [(int)$qty, (int)$itemId, $cid]);
        }
        flash('Đã cập nhật giỏ hàng.');
    }

    if ($action == 'remove') {
        q("DELETE FROM cart_items WHERE id=? AND cart_id=?", [(int)$_POST['item_id'], $cid]);
        flash('Đã xóa sản phẩm khỏi giỏ hàng.');
    }

    if ($action == 'coupon') {
        $code = strtoupper(trim($_POST['code']));
        $c = q("SELECT code FROM coupons WHERE code=? AND active=1 AND (expires IS NULL OR expires>=CURDATE())", [$code])->fetch();
        if ($c) { $_SESSION['coupon'] = $code; flash('Đã áp dụng mã giảm giá.'); }
        else    { unset($_SESSION['coupon']); flash('Mã không hợp lệ hoặc đã hết hạn.', 'danger'); }
    }

    redirect('cart.php');
}

require_login();
$items = cart_items();
$total = array_sum(array_column($items, 'sub'));
$disc  = coupon_discount($total);

include 'includes/header.php';
?>

<h3>Giỏ hàng</h3>

<?php if (!$items): ?>
    <p>Giỏ hàng trống. <a href="index.php">Tiếp tục mua sắm</a></p>
<?php else: ?>

<form method="post">
    <input type="hidden" name="action" value="update">
    <table class="table align-middle">
        <tr><th>Sản phẩm</th><th>Màu/Size</th><th>Giá</th><th width="110">SL</th><th>Thành tiền</th><th></th></tr>
        <?php foreach ($items as $i): ?>
        <tr>
            <td>
                <img src="<?= img($i['image']) ?>" style="width:56px;height:56px;object-fit:contain;background:#fff" class="me-2 rounded">
                <a href="<?= purl($i) ?>" class="text-decoration-none"><?= e($i['name']) ?></a>
            </td>
            <td><?= e($i['color']) ?> / <?= e($i['size']) ?></td>
            <td><?= money($i['unit']) ?></td>
            <td><input type="number" name="qty[<?= $i['cid'] ?>]" value="<?= $i['qty'] ?>" min="0" max="<?= max($i['stock'], 1) ?>" class="form-control"></td>
            <td><?= money($i['sub']) ?></td>
            <td><button form="rm<?= $i['cid'] ?>" class="btn btn-sm btn-outline-danger">Xóa</button></td>
        </tr>
        <?php endforeach; ?>
    </table>
    <button class="btn btn-outline-dark">Cập nhật số lượng</button>
</form>

<?php foreach ($items as $i): ?>
    <form id="rm<?= $i['cid'] ?>" method="post">
        <input type="hidden" name="action" value="remove">
        <input type="hidden" name="item_id" value="<?= $i['cid'] ?>">
    </form>
<?php endforeach; ?>

<div class="row mt-4">
    <div class="col-md-5">
        <form method="post" class="input-group">
            <input type="hidden" name="action" value="coupon">
            <input name="code" class="form-control" placeholder="Mã giảm giá" value="<?= e($_SESSION['coupon'] ?? '') ?>">
            <button class="btn btn-secondary">Áp dụng</button>
        </form>
    </div>
    <div class="col-md-4 ms-auto text-end">
        Tạm tính: <?= money($total) ?><br>
        Giảm giá: -<?= money($disc) ?><br>
        <h4>Tổng: <?= money($total - $disc) ?></h4>
        <a href="checkout.php" class="btn btn-danger">Đặt hàng</a>
    </div>
</div>

<?php endif; ?>

<?php include 'includes/footer.php'; ?>
