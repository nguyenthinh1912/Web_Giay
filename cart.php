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

            // Bấm "Mua ngay": chỉ thanh toán đúng sản phẩm vừa thêm, rồi đi thẳng tới trang đặt hàng
            if (!empty($_POST['buy'])) {
                $itemId = (int)q("SELECT id FROM cart_items WHERE cart_id=? AND variant_id=?", [$cid, $vid])->fetchColumn();
                $_SESSION['checkout_items'] = [$itemId];
                redirect('checkout.php');
            }
        } else {
            flash('Sản phẩm đã hết hàng.', 'danger');
        }

        // Thêm vào giỏ xong thì ở lại trang sản phẩm đang xem (chỉ nhận đường dẫn nội bộ)
        $back = trim($_POST['back'] ?? '');
        $bad  = $back === '' || strpos($back, '//') === 0 || preg_match('/[\r\n]/', $back);
        $x    = $bad ? false : parse_url($back);
        redirect(($x !== false && !isset($x['scheme']) && !isset($x['host'])) ? $back : 'cart.php');
    }

    require_login();
    $cid = cart_id();

    // Đặt hàng với các sản phẩm đã tích chọn trong giỏ
    if ($action == 'checkout') {
        $ids   = array_map('intval', (array)($_POST['selected'] ?? []));
        $valid = [];
        foreach (cart_items() as $it) {                       // chỉ nhận sản phẩm thật sự thuộc giỏ của người dùng
            if (in_array((int)$it['cid'], $ids, true)) $valid[] = (int)$it['cid'];
        }
        if (!$valid) {
            flash('Vui lòng tích chọn ít nhất một sản phẩm để đặt hàng.', 'warning');
            redirect('cart.php');
        }
        $_SESSION['checkout_items'] = $valid;
        redirect('checkout.php');
    }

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

include 'includes/header.php';
?>

<h3>Giỏ hàng</h3>

<?php if (!$items): ?>
    <p>Giỏ hàng trống. <a href="index.php">Tiếp tục mua sắm</a></p>
<?php else: ?>

<form method="post">
    <input type="hidden" name="action" value="update">
    <table class="table align-middle">
        <tr><th width="40"><input type="checkbox" id="pickAll" class="form-check-input" title="Chọn tất cả" checked></th><th>Sản phẩm</th><th>Màu/Size</th><th>Giá</th><th width="110">SL</th><th>Thành tiền</th><th></th></tr>
        <?php foreach ($items as $i): ?>
        <tr>
            <td>
                <input type="checkbox" form="coForm" name="selected[]" value="<?= $i['cid'] ?>"
                       class="form-check-input pick" data-sub="<?= (float)$i['sub'] ?>" checked>
            </td>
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
        <div class="text-muted small">Tổng giỏ hàng: <?= money($total) ?></div>
        <div>Đã chọn: <b id="selCount">0</b> sản phẩm</div>
        <h4>Tạm tính: <span id="selTotal">0</span></h4>
        <?php if (!empty($_SESSION['coupon'])): ?>
            <div class="small text-muted">Mã <b><?= e($_SESSION['coupon']) ?></b> sẽ được trừ ở bước đặt hàng.</div>
        <?php endif; ?>
        <button form="coForm" id="coBtn" class="btn btn-danger mt-2" disabled>Đặt hàng</button>
    </div>
</div>

<!-- Form gửi các sản phẩm đã tích (các checkbox nằm trong bảng liên kết bằng thuộc tính form="coForm") -->
<form id="coForm" method="post">
    <input type="hidden" name="action" value="checkout">
</form>

<script>
const picks   = [...document.querySelectorAll('.pick')];
const pickAll = document.getElementById('pickAll');

function refreshTotals() {
    let n = 0, t = 0;
    picks.forEach(c => { if (c.checked) { n++; t += parseFloat(c.dataset.sub); } });
    document.getElementById('selCount').textContent = n;
    document.getElementById('selTotal').textContent = t.toLocaleString('vi-VN') + 'đ';
    document.getElementById('coBtn').disabled = (n === 0);
    pickAll.checked = (n === picks.length);
}

picks.forEach(c => c.addEventListener('change', refreshTotals));
pickAll.addEventListener('change', () => {
    picks.forEach(c => c.checked = pickAll.checked);
    refreshTotals();
});
refreshTotals();
</script>

<?php endif; ?>

<?php include 'includes/footer.php'; ?>