<?php require 'config.php'; require_login(); $title = 'Đơn hàng';
$uid = user()['id'];
if ($_SERVER['REQUEST_METHOD']=='POST' && ($_POST['action'] ?? '') == 'cancel') {
    $oid = (int)$_POST['id'];
    $o = q("SELECT status FROM orders WHERE id=? AND user_id=?", [$oid, $uid])->fetch();
    if ($o && $o['status'] == 'pending') { q("UPDATE orders SET status='cancelled' WHERE id=?", [$oid]); restore_stock($oid); flash('Đã hủy đơn hàng.'); }
    else flash('Chỉ hủy được đơn chưa xác nhận.', 'danger');
    redirect("orders.php?id=$oid");
}
include 'includes/header.php';
if (!empty($_GET['id'])) {
    $o = q("SELECT * FROM orders WHERE id=? AND user_id=?", [(int)$_GET['id'], $uid])->fetch();
    if (!$o) redirect('orders.php');
    $items = q("SELECT * FROM order_items WHERE order_id=?", [$o['id']])->fetchAll();
    $steps = ['pending', 'confirmed', 'shipping', 'delivered']; $cur = array_search($o['status'], $steps); ?>
<h3>Đơn #<?= $o['id'] ?> <?= badge($o['status']) ?></h3>
<?php if ($o['status'] != 'cancelled'): ?><div class="d-flex gap-2 my-3"><?php foreach ($steps as $k => $s): ?>
<div class="flex-fill text-center p-2 rounded <?= $k <= $cur ? 'bg-success text-white' : 'bg-light' ?>"><?= STATUS[$s] ?></div><?php endforeach; ?></div><?php endif; ?>
<p>Người nhận: <?= e($o['receiver_name']) ?> - <?= e($o['phone']) ?> - <?= e($o['address']) ?><br>Thanh toán: <?= PAY[$o['payment_method']] ?> (<?= $o['payment_status']=='paid' ? 'Đã thanh toán' : 'Chưa thanh toán' ?>)<br>Ngày đặt: <?= $o['created_at'] ?></p>
<table class="table"><tr><th>Sản phẩm</th><th>Màu/Size</th><th>Giá</th><th>SL</th><th>Thành tiền</th></tr>
<?php foreach ($items as $i): ?><tr><td><?= e($i['product_name']) ?></td><td><?= e($i['color']) ?>/<?= e($i['size']) ?></td><td><?= money($i['price']) ?></td><td><?= $i['quantity'] ?></td><td><?= money($i['subtotal']) ?></td></tr><?php endforeach; ?></table>
<p>Giảm giá: -<?= money($o['discount']) ?> · <b>Tổng: <?= money($o['total']) ?></b></p>
<?php if ($o['status'] == 'pending'): ?><form method="post" onsubmit="return confirm('Hủy đơn hàng này?')" class="d-inline"><input type="hidden" name="action" value="cancel"><input type="hidden" name="id" value="<?= $o['id'] ?>"><button class="btn btn-outline-danger">Hủy đơn</button></form><?php endif;
if ($o['payment_status'] == 'unpaid' && $o['payment_method'] != 'cod' && $o['status'] != 'cancelled'): ?> <a class="btn btn-success" href="pay.php?id=<?= $o['id'] ?>">Thanh toán</a><?php endif; ?>
<a href="orders.php" class="btn btn-link">← Lịch sử đơn hàng</a>
<?php } else { $rows = q("SELECT * FROM orders WHERE user_id=? ORDER BY id DESC", [$uid])->fetchAll(); ?>
<h3>Lịch sử đơn hàng</h3><table class="table"><tr><th>Mã</th><th>Ngày</th><th>Tổng</th><th>Thanh toán</th><th>Trạng thái</th><th></th></tr>
<?php foreach ($rows as $r): ?><tr><td>#<?= $r['id'] ?></td><td><?= $r['created_at'] ?></td><td><?= money($r['total']) ?></td><td><?= $r['payment_status']=='paid' ? 'Đã TT' : 'Chưa TT' ?></td><td><?= badge($r['status']) ?></td><td><a href="?id=<?= $r['id'] ?>">Chi tiết</a></td></tr><?php endforeach; ?></table>
<?php if (!$rows) echo '<p>Bạn chưa có đơn hàng.</p>'; }
include 'includes/footer.php';
