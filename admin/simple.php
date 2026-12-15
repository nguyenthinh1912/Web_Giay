
<?php
include '_h.php';

$type = $_GET['t'] ?? 'categories';
if (!in_array($type, ['categories', 'brands'])) {
    $type = 'categories';
}

$isCat = $type == 'categories';
$label = $isCat ? 'danh mục' : 'thương hiệu';
$title = $isCat ? 'Quản lý danh mục' : 'Quản lý thương hiệu';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $action = $_POST['do'] ?? '';
    $id = (int)($_POST['id'] ?? 0);
    $name = trim($_POST['name'] ?? '');
    $desc = trim($_POST['description'] ?? '');
    $status = (int)($_POST['status'] ?? 1);

    if ($action == 'add') {
        if ($name === '') {
            flash('Vui lòng nhập tên.', 'danger');
        } else {
            if ($isCat) {
                q(
                    "INSERT INTO categories (name, description, status) VALUES (?, ?, ?)",
                    [$name, $desc, $status]
                );
            } else {
                q("INSERT INTO brands (name) VALUES (?)", [$name]);
            }
            flash('Đã thêm ' . $label . ' thành công.');
        }
    }

    if ($action == 'edit') {
        if ($name === '') {
            flash('Tên không được để trống.', 'danger');
        } else {
            if ($isCat) {
                q(
                    "UPDATE categories SET name = ?, description = ?, status = ? WHERE id = ?",
                    [$name, $desc, $status, $id]
                );
            } else {
                q("UPDATE brands SET name = ? WHERE id = ?", [$name, $id]);
            }
            flash('Đã cập nhật ' . $label . ' thành công.');
        }
    }

    if ($action == 'del') {
        q("DELETE FROM $type WHERE id = ?", [$id]);
        flash('Đã xóa ' . $label . ' thành công.');
    }

    redirect("simple.php?t=$type");
}

$rows = q("SELECT * FROM $type ORDER BY id DESC")->fetchAll();
$total = count($rows);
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
.form-label {
    color: #405b7a;
    font-size: 13px;
    font-weight: 650;
}
.form-control, .form-select {
    border: 1px solid #dce6f2;
    border-radius: 9px;
    padding: 10px 12px;
    font-size: 13px;
}
.form-control:focus, .form-select:focus {
    border-color: #70a9e8;
    box-shadow: 0 0 0 .2rem rgba(36,117,208,.12);
}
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
    padding: 13px 12px;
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
.tab-blue {
    border-radius: 9px;
    padding: 10px 18px;
    font-size: 13px;
    font-weight: 650;
}
.tab-blue.active {
    background: #2475d0;
    color: #fff;
    border-color: #2475d0;
}
.tab-blue:not(.active) {
    color: #52708f;
    background: #fff;
    border: 1px solid #dce6f2;
}
.tab-blue:not(.active):hover {
    background: #edf5ff;
    color: #2475d0;
}
.status-pill {
    display: inline-block;
    border-radius: 20px;
    padding: 6px 11px;
    font-size: 11px;
    font-weight: 700;
}
.status-on { color: #16845b; background: #e6f7ef; }
.status-off { color: #68778b; background: #edf1f5; }
@media(max-width:767px) {
    .panel-body { padding: 14px; }
    .panel-header { padding: 16px; }
}
</style>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <div>
        <h3 class="page-heading mb-1"><?= $title ?></h3>
        <div class="page-subtitle">Quản lý thông tin <?= $label ?> trong cửa hàng</div>
    </div>
    <span class="badge rounded-pill px-3 py-2" style="background:#eaf3ff;color:#2475d0">
        <?= $total ?> <?= $label ?>
    </span>
</div>

<div class="d-flex flex-wrap gap-2 mb-4">
    <a href="simple.php?t=categories"
       class="btn tab-blue <?= $isCat ? 'active' : '' ?>">
        Danh mục
    </a>
    <a href="simple.php?t=brands"
       class="btn tab-blue <?= !$isCat ? 'active' : '' ?>">
        Thương hiệu
    </a>
</div>

<div class="panel-card mb-4">
    <div class="panel-header">
        <h5 class="panel-title">Thêm <?= $label ?> mới</h5>
    </div>

    <div class="panel-body">
        <form method="post" class="row g-3 align-items-end">
            <input type="hidden" name="do" value="add">

            <div class="<?= $isCat ? 'col-md-4' : 'col-md-8' ?>">
                <label class="form-label">Tên <?= $label ?></label>
                <input type="text" name="name" class="form-control"
                    placeholder="Nhập tên <?= $label ?>" required>
            </div>

            <?php if ($isCat): ?>
                <div class="col-md-4">
                    <label class="form-label">Mô tả</label>
                    <input type="text" name="description" class="form-control"
                        placeholder="Nhập mô tả ngắn">
                </div>

                <div class="col-md-2">
                    <label class="form-label">Trạng thái</label>
                    <select name="status" class="form-select">
                        <option value="1">Hiển thị</option>
                        <option value="0">Ẩn</option>
                    </select>
                </div>
            <?php endif; ?>

            <div class="<?= $isCat ? 'col-md-2' : 'col-md-4' ?>">
                <button type="submit" class="btn btn-blue w-100 py-2">
                    + Thêm mới
                </button>
            </div>
        </form>
    </div>
</div>

<div class="panel-card">
    <div class="panel-header">
        <h5 class="panel-title">Danh sách <?= $label ?></h5>
        <span class="page-subtitle"><?= $total ?> kết quả</span>
    </div>

    <div class="panel-body">
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead>
                    <tr>
                        <th width="80">Mã</th>
                        <th>Tên <?= $label ?></th>
                        <?php if ($isCat): ?>
                            <th>Mô tả</th>
                            <th width="140">Trạng thái</th>
                        <?php endif; ?>
                        <th width="150" class="text-center">Thao tác</th>
                    </tr>
                </thead>

                <tbody>
                    <?php foreach ($rows as $row): ?>
                        <?php $f = 'f' . $row['id']; ?>
                        <tr>
                            <td>
                                <span class="fw-semibold" style="color:#2475d0">
                                    #<?= $row['id'] ?>
                                </span>
                            </td>

                            <td>
                                <input type="text" name="name" form="<?= $f ?>"
                                    class="form-control" value="<?= e($row['name']) ?>" required>
                            </td>

                            <?php if ($isCat): ?>
                                <td>
                                    <input type="text" name="description" form="<?= $f ?>"
                                        class="form-control"
                                        value="<?= e($row['description']) ?>">
                                </td>
                                <td>
                                    <select name="status" form="<?= $f ?>" class="form-select">
                                        <option value="1" <?= $row['status'] ? 'selected' : '' ?>>
                                            Hiển thị
                                        </option>
                                        <option value="0" <?= !$row['status'] ? 'selected' : '' ?>>
                                            Ẩn
                                        </option>
                                    </select>
                                </td>
                            <?php endif; ?>

                            <td>
                                <form id="<?= $f ?>" method="post"
                                    class="d-flex justify-content-center gap-2">
                                    <input type="hidden" name="id" value="<?= $row['id'] ?>">
                                    <button type="submit" name="do" value="edit"
                                        class="btn btn-sm btn-outline-primary">
                                        Lưu
                                    </button>
                                    <button type="submit" name="do" value="del"
                                        class="btn btn-sm btn-outline-danger"
                                        onclick="return confirm('Bạn có chắc muốn xóa <?= $label ?> này?')">
                                        Xóa
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>

                    <?php if (!$rows): ?>
                        <tr>
                            <td colspan="<?= $isCat ? 5 : 3 ?>"
                                class="text-center py-5 text-muted">
                                Chưa có <?= $label ?> nào.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php include '_f.php'; ?>
