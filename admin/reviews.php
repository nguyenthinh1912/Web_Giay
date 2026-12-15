
<?php
include '_h.php';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $id = (int)($_POST['id'] ?? 0);
    $action = $_POST['do'] ?? '';

    if ($action == 'toggle') {
        q("UPDATE reviews SET approved = 1 - approved WHERE id = ?", [$id]);
        flash('Đã cập nhật trạng thái đánh giá.');
    }

    if ($action == 'del') {
        q("DELETE FROM reviews WHERE id = ?", [$id]);
        flash('Đã xóa đánh giá.');
    }

    redirect('reviews.php');
}

$rows = q("
    SELECT r.*, p.name AS pname, u.name AS uname
    FROM reviews r
    JOIN products p ON p.id = r.product_id
    JOIN users u ON u.id = r.user_id
    ORDER BY r.id DESC
")->fetchAll();

$total = count($rows);
$visible = count(array_filter($rows, fn($r) => $r['approved']));
$hidden = $total - $visible;
?>

<style>
.page-heading {
    color: #173b68;
    font-weight: 750;
    letter-spacing: -.4px;
}
.page-subtitle {
    color: #7b8da5;
    font-size: 14px;
}
.stat-card {
    border: 1px solid #e7eef8;
    border-radius: 16px;
    background: #fff;
    padding: 22px;
    height: 100%;
    box-shadow: 0 5px 18px rgba(31, 78, 121, .05);
}
.stat-label {
    color: #71839b;
    font-size: 13px;
    font-weight: 600;
}
.stat-number {
    color: #173b68;
    font-size: 27px;
    font-weight: 750;
    margin: 9px 0 0;
}
.stat-icon {
    width: 44px;
    height: 44px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 13px;
    background: #eaf3ff;
    color: #2475d0;
    font-size: 21px;
}
.panel-card {
    border: 1px solid #e7eef8;
    border-radius: 16px;
    background: #fff;
    box-shadow: 0 5px 18px rgba(31, 78, 121, .05);
    overflow: hidden;
}
.panel-header {
    padding: 19px 22px;
    border-bottom: 1px solid #edf2f8;
    display: flex;
    align-items: center;
    justify-content: space-between;
}
.panel-title {
    color: #173b68;
    font-size: 16px;
    font-weight: 700;
    margin: 0;
}
.panel-body { padding: 22px; }
.table { margin-bottom: 0; }
.table thead th {
    background: #edf5ff;
    color: #31577f;
    font-size: 12px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .35px;
    padding: 14px 12px;
    border-bottom: 1px solid #dce9f8;
    white-space: nowrap;
}
.table tbody td {
    padding: 15px 12px;
    color: #52657d;
    border-color: #edf2f8;
    font-size: 13px;
}
.table tbody tr:hover { background: #f7faff; }
.btn-blue {
    background: #2475d0;
    color: #fff;
    border: 1px solid #2475d0;
}
.btn-blue:hover {
    background: #185fae;
    color: #fff;
}
.status-pill {
    display: inline-block;
    border-radius: 20px;
    padding: 6px 11px;
    font-size: 11px;
    font-weight: 700;
}
.status-visible { color: #16845b; background: #e6f7ef; }
.status-hidden { color: #68778b; background: #edf1f5; }
.review-comment {
    min-width: 180px;
    max-width: 340px;
    white-space: normal;
    line-height: 1.55;
}
@media(max-width:767px) {
    .panel-body { padding: 14px; }
    .panel-header { padding: 16px; }
}
</style>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <div>
        <h3 class="page-heading mb-1">Quản lý đánh giá</h3>
        <div class="page-subtitle">Theo dõi và kiểm duyệt đánh giá sản phẩm của khách hàng</div>
    </div>
    <span class="badge rounded-pill px-3 py-2" style="background:#eaf3ff;color:#2475d0">
        <?= $total ?> đánh giá
    </span>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="stat-card">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <div class="stat-label">Tổng đánh giá</div>
                    <div class="stat-number"><?= $total ?></div>
                </div>
                <div class="stat-icon">★</div>
            </div>
        </div>
    </div>

    <div class="col-md-4">
        <div class="stat-card">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <div class="stat-label">Đang hiển thị</div>
                    <div class="stat-number" style="color:#16845b"><?= $visible ?></div>
                </div>
                <div class="stat-icon" style="background:#e6f7ef;color:#16845b">✓</div>
            </div>
        </div>
    </div>

    <div class="col-md-4">
        <div class="stat-card">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <div class="stat-label">Đang ẩn</div>
                    <div class="stat-number" style="color:#718096"><?= $hidden ?></div>
                </div>
                <div class="stat-icon" style="background:#edf1f5;color:#718096">◉</div>
            </div>
        </div>
    </div>
</div>

<div class="panel-card">
    <div class="panel-header">
        <h5 class="panel-title">Danh sách đánh giá</h5>
        <span class="page-subtitle">Quản lý nội dung khách hàng gửi lên</span>
    </div>

    <div class="panel-body">
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead>
                    <tr>
                        <th>Sản phẩm</th>
                        <th>Khách hàng</th>
                        <th>Đánh giá</th>
                        <th>Nhận xét</th>
                        <th>Trạng thái</th>
                        <th class="text-center">Thao tác</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($rows): ?>
                        <?php foreach ($rows as $row): ?>
                            <tr>
                                <td>
                                    <strong style="color:#23496f">
                                        <?= e($row['pname']) ?>
                                    </strong>
                                </td>
                                <td><?= e($row['uname']) ?></td>
                                <td>
                                    <span class="fw-bold" style="color:#f3a928">
                                        <?= (int)$row['rating'] ?> ★
                                    </span>
                                </td>
                                <td>
                                    <div class="review-comment">
                                        <?= e($row['comment']) ?>
                                    </div>
                                </td>
                                <td>
                                    <?php if ($row['approved']): ?>
                                        <span class="status-pill status-visible">Đang hiển thị</span>
                                    <?php else: ?>
                                        <span class="status-pill status-hidden">Đang ẩn</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center">
                                    <form method="post" class="d-flex justify-content-center gap-2">
                                        <input type="hidden" name="id" value="<?= $row['id'] ?>">
                                        <button type="submit" name="do" value="toggle"
                                            class="btn btn-sm btn-outline-primary">
                                            <?= $row['approved'] ? 'Ẩn đánh giá' : 'Hiện đánh giá' ?>
                                        </button>
                                        <button type="submit" name="do" value="del"
                                            class="btn btn-sm btn-outline-danger"
                                            onclick="return confirm('Bạn có chắc muốn xóa đánh giá này?')">
                                            Xóa
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="6" class="text-center py-5 text-muted">
                                Chưa có đánh giá nào.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php include '_f.php'; ?>
