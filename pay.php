<?php require 'config.php'; require_login(); $title = 'Thanh toán';
$id = (int)($_GET['id'] ?? 0);
$o = q("SELECT * FROM orders WHERE id=? AND user_id=?", [$id, user()['id']])->fetch();
if (!$o || $o['status'] == 'cancelled') redirect('orders.php');
if ($o['payment_status'] == 'paid') redirect("orders.php?id=$id");
if ($_SERVER['REQUEST_METHOD']=='POST') {
    // DEMO: mô phỏng thanh toán thành công. Thực tế tích hợp VNPay/MoMo/ZaloPay rồi xác nhận qua callback (IPN).
    q("UPDATE orders SET payment_status='paid' WHERE id=?", [$id]);
    flash('Thanh toán thành công!'); redirect("orders.php?id=$id");
}
include 'includes/header.php'; ?>
<div class="col-md-6 mx-auto"><h3>Thanh toán đơn #<?= $id ?></h3><p>Số tiền: <b class="text-danger"><?= money($o['total']) ?></b></p>
<?php if ($o['payment_method'] == 'bank'): ?><div class="alert alert-info">Chuyển khoản: <b>Vietcombank - 0123456789 - CONG TY SHOE SHOP</b><br>Nội dung: <b>DH<?= $id ?></b></div>
<?php else: ?><div class="alert alert-info">Cổng thanh toán online (mô phỏng).</div><?php endif; ?>
<form method="post"><button class="btn btn-success">Tôi đã thanh toán</button> <a class="btn btn-outline-secondary" href="orders.php?id=<?= $id ?>">Thanh toán sau</a></form></div>
<?php include 'includes/footer.php';
