<?php
include '_h.php';

$type    = $_GET['t'] ?? 'categories';
if (!in_array($type, ['categories', 'brands'])) $type = 'categories';

$isCat   = $type == 'categories';
$label   = $isCat ? 'danh mục' : 'thương hiệu';
$title   = $isCat ? 'Quản lý danh mục' : 'Quản lý thương hiệu';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $action = $_POST['do'];
    $id     = (int)($_POST['id'] ?? 0);
    $name   = trim($_POST['name'] ?? '');
    $desc   = trim($_POST['description'] ?? '');
    $status = (int)($_POST['status'] ?? 1);

    if ($action == 'add') {
        if ($name === '') {
            flash('Vui lòng nhập tên.', 'danger');
        } else {
            if ($isCat) q("INSERT INTO categories (name, description, status) VALUES (?, ?, ?)", [$name, $desc, $status]);
            else        q("INSERT INTO brands (name) VALUES (?)", [$name]);
            flash('Đã thêm ' . $label . ' thành công.');
        }
    }

    if ($action == 'edit') {
        if ($name === '') {
            flash('Tên không được để trống.', 'danger');
        } else {
            if ($isCat) q("UPDATE categories SET name = ?, description = ?, status = ? WHERE id = ?", [$name, $desc, $status, $id]);
            else        q("UPDATE brands SET name = ? WHERE id = ?", [$name, $id]);
            flash('Đã cập nhật ' . $label . ' thành công.');
        }
    }

    if ($action == 'del') {
        q("DELETE FROM $type WHERE id = ?", [$id]);
        flash('Đã xóa ' . $label . ' thành công.');
    }

    redirect("simple.php?t=$type");
}

$rows = q("SELECT * FROM $type ORDER BY id")->fetchAll();
?>

<h3 class="mb-4"><?= $title ?></h3>

<div class="mb-4">
    <a href="simple.php?t=categories" class="btn <?= $isCat ? 'btn-dark' : 'btn-outline-dark' ?>">Danh mục</a>
    <a href="simple.php?t=brands" class="btn <?= !$isCat ? 'btn-dark' : 'btn-outline-dark' ?>">Thương hiệu</a>
</div>

<div class="card mb-4">
    <div class="card-header"><h5 class="mb-0">Thêm <?= $label ?> mới</h5></div>
    <div class="card-body">
        <form method="post" class="row g-3">
            <input type="hidden" name="do" value="add">

            <div class="col-md-4">
                <label class="form-label">Tên <?= $label ?></label>
                <input type="text" name="name" class="form-control" placeholder="Nhập tên <?= $label ?>" required>
            </div>

            <?php if ($isCat): ?>
            <div class="col-md-4">
                <label class="form-label">Mô tả</label>
                <input type="text" name="description" class="form-control" placeholder="Mô tả ngắn">
            </div>
            <div class="col-md-2">
                <label class="form-label">Trạng thái</label>
                <select name="status" class="form-select">
                    <option value="1">Hiển thị</option>
                    <option value="0">Ẩn</option>
                </select>
            </div>
            <?php endif; ?>

            <div class="col-md-2 d-flex align-items-end">
                <button type="submit" class="btn btn-dark w-100">Thêm mới</button>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header"><h5 class="mb-0">Danh sách <?= $label ?></h5></div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-bordered table-hover align-middle">
                <thead class="table-dark">
                    <tr>
                        <th width="80">Mã</th>
                        <th>Tên <?= $label ?></th>
                        <?php if ($isCat): ?><th>Mô tả</th><th width="150">Trạng thái</th><?php endif; ?>
                        <th width="180" class="text-center">Thao tác</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $row): $f = 'f' . $row['id']; ?>
                    <tr>
                        <td><?= $row['id'] ?></td>

                        <td>
                            <input type="text" name="name" form="<?= $f ?>" class="form-control" value="<?= e($row['name']) ?>" required>
                        </td>

                        <?php if ($isCat): ?>
                        <td>
                            <input type="text" name="description" form="<?= $f ?>" class="form-control" value="<?= e($row['description']) ?>">
                        </td>
                        <td>
                            <select name="status" form="<?= $f ?>" class="form-select">
                                <option value="1" <?= $row['status'] ? 'selected' : '' ?>>Hiển thị</option>
                                <option value="0" <?= !$row['status'] ? 'selected' : '' ?>>Ẩn</option>
                            </select>
                        </td>
                        <?php endif; ?>

                        <td class="text-center">
                            <form id="<?= $f ?>" method="post" class="d-flex justify-content-center gap-1">
                                <input type="hidden" name="id" value="<?= $row['id'] ?>">
                                <button type="submit" name="do" value="edit" class="btn btn-sm btn-primary">Sửa</button>
                                <button type="submit" name="do" value="del" class="btn btn-sm btn-danger"
                                        onclick="return confirm('Bạn có chắc muốn xóa <?= $label ?> này?')">Xóa</button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>

                    <?php if (!$rows): ?>
                    <tr><td colspan="5" class="text-center py-4">Chưa có <?= $label ?> nào.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php include '_f.php'; ?>
