<?php
include '_h.php';
?>
<style>
.products-page{color:#142b52;padding-bottom:30px}
.products-page h3,.products-page h5{color:#142b52;font-weight:750;margin-bottom:20px}
.products-page h3{font-size:25px;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px}
.products-page h5{font-size:17px;margin-top:25px}
.products-page .btn{border-radius:9px;font-weight:650;padding:8px 14px;transition:.2s}
.products-page .btn-primary,.products-page .btn-dark{background:#2563eb;border-color:#2563eb;color:#fff}
.products-page .btn-primary:hover,.products-page .btn-dark:hover{background:#1d4ed8;border-color:#1d4ed8}
.products-page .btn-outline-dark{color:#2563eb;border-color:#bfdbfe;background:#eff6ff}
.products-page .btn-outline-dark:hover{color:#fff;background:#2563eb}
.products-page .btn-danger{background:#ef4444;border-color:#ef4444}
.products-page .btn-success{background:#16a34a;border-color:#16a34a}
.products-page .form-control,.products-page .form-select{min-height:42px;border:1px solid #dbe5f3;border-radius:9px;color:#334155;background:#fff;box-shadow:none}
.products-page .form-control:focus,.products-page .form-select:focus{border-color:#60a5fa;box-shadow:0 0 0 3px rgba(37,99,235,.10)}
.products-page textarea.form-control{min-height:100px}
.products-page .input-group{max-width:520px}
.products-page .input-group .btn{border-radius:0 9px 9px 0}
.products-page .table{width:100%;border-collapse:separate;border-spacing:0;background:#fff;border-radius:14px;overflow:hidden;box-shadow:0 4px 18px rgba(20,43,82,.06);vertical-align:middle}
.products-page .table th{padding:15px 12px;background:#eff6ff;color:#1e3a8a;font-size:12px;font-weight:750;white-space:nowrap;border-bottom:1px solid #dbeafe}
.products-page .table td{padding:13px 12px;color:#475569;font-size:13px;border-bottom:1px solid #edf2f9}
.products-page .table tr:hover{background:#f8fbff}
.products-page .table tr:last-child td{border-bottom:none}
.products-page .table img{border:1px solid #e2e8f0;border-radius:9px;padding:3px}
.products-page .badge{padding:7px 11px;border-radius:20px;font-size:11px;font-weight:700}
.products-page .badge.bg-success{background:#dcfce7!important;color:#15803d!important}
.products-page .badge.bg-secondary,.products-page .badge.bg-dark{background:#e2e8f0!important;color:#475569!important}
.products-page form.row,.products-page details,.products-page .color-block,.products-page .d-flex.gap-3.flex-wrap form{background:#fff;border:1px solid #e3ebf7;border-radius:14px;padding:18px;box-shadow:0 4px 16px rgba(20,43,82,.045)}
.products-page form.row{margin-left:0;margin-right:0;padding:22px}
.products-page .color-block{background:#f8fbff!important;border-color:#dbeafe!important}
.products-page .color-block b{color:#1e3a8a}
.products-page .form-label{color:#475569;font-weight:650;margin-bottom:6px}
.products-page .text-muted{color:#64748b!important}
.products-page .alert{border:0;border-radius:10px}
.products-page details summary{color:#1e40af}
.products-page .d-flex.gap-3.flex-wrap{gap:16px!important}
.products-page .d-flex.gap-3.flex-wrap form{width:170px!important;padding:12px}
.products-page .d-flex.gap-3.flex-wrap form img{width:100%!important;height:115px!important;object-fit:contain}
.products-page .d-flex.gap-3.flex-wrap form .btn{margin-top:5px;padding:6px 9px;font-size:12px}
.products-page .table.w-75{width:100%!important}
.products-page .quick{border-radius:7px;color:#334155;background:#fff}
.products-page .quick:hover{color:#2563eb;background:#eff6ff}
.products-page .preview img{border-radius:8px}

.products-page .product-form-heading{display:flex;align-items:center;justify-content:space-between;gap:16px;margin-bottom:22px;flex-wrap:wrap}
.products-page .product-form-heading h3{display:block;font-size:25px;margin:0}
.products-page .form-section{background:#fff;border:1px solid #e3ebf7;border-radius:16px;padding:22px;box-shadow:0 4px 16px rgba(20,43,82,.045)}
.products-page .section-title{display:flex;align-items:center;gap:12px;margin-bottom:20px;padding-bottom:14px;border-bottom:1px solid #edf2f9}
.products-page .section-title h5{margin:0 0 3px;font-size:16px}
.products-page .section-title small{color:#94a3b8;font-size:12px}
.products-page .section-number{display:grid;place-items:center;width:34px;height:34px;border-radius:10px;background:#eff6ff;color:#2563eb;font-weight:800}
.products-page .form-hint{font-size:12px;color:#64748b;background:#f8fafc;border:1px solid #e8eef6;border-radius:9px;padding:10px 12px}
.products-page .input-group-text{border-color:#dbe5f3;background:#f8fafc;color:#64748b;border-radius:0 9px 9px 0}
.products-page .color-block{padding:18px!important;border-radius:13px!important;margin-bottom:12px!important}
.products-page .color-block .form-label{font-size:12px}
.products-page .stock-summary{display:flex;align-items:center;gap:8px;font-size:13px;background:#eff6ff;padding:9px 13px;border-radius:10px}
.products-page .stock-summary strong{font-size:18px;color:#1d4ed8}
.products-page .main-image-details{padding:15px 17px!important;box-shadow:none!important;background:#f8fbff!important}
.products-page .main-image-details summary{cursor:pointer;color:#1e40af}
.products-page .main-preview-image{width:150px;height:120px;object-fit:contain;background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:5px}
.products-page .form-actions{display:flex;justify-content:flex-end;gap:10px;position:sticky;bottom:12px;z-index:5;background:rgba(255,255,255,.96);backdrop-filter:blur(8px);padding:12px;border:1px solid #e3ebf7;border-radius:14px;box-shadow:0 5px 20px rgba(20,43,82,.10)}
.products-page .form-actions .btn-primary{background:#2563eb;border-color:#2563eb}
.products-page .color-block .quick{font-size:11px;padding:5px 9px;margin-top:5px}
.products-page .color-block .preview{min-height:8px}
.products-page .color-block .preview img{width:76px!important;height:62px!important;object-fit:contain;background:#fff;border:1px solid #e2e8f0;padding:3px}
@media(max-width:768px){.products-page{padding:0 4px 25px}.products-page h3{font-size:21px}.products-page .table{min-width:850px}.products-page form.row{padding:14px}.products-page .d-flex.gap-3.flex-wrap form{width:145px!important}}
</style>
<div class="products-page">

<?php
$a = $_GET['a'] ?? 'list';
$id = (int)($_GET['id'] ?? 0);

/**
 * Xóa toàn bộ ảnh của một màu. Nếu ảnh đại diện của sản phẩm nằm trong số đó
 * thì đổi sang ảnh còn lại đầu tiên (hoặc để trống nếu không còn ảnh nào).
 */
function purge_color_images($pid, $color)
{
    q("DELETE FROM product_images WHERE product_id=? AND color=?", [$pid, $color]);
    fix_main_image($pid);
}

/** Nếu ảnh đại diện không còn trong thư viện thì đổi sang ảnh còn lại đầu tiên (hoặc để trống). */
function fix_main_image($pid)
{
    $cur = q("SELECT image FROM products WHERE id=?", [$pid])->fetchColumn();
    if ($cur && !q("SELECT id FROM product_images WHERE product_id=? AND image=?", [$pid, $cur])->fetchColumn()) {
        $first = q("SELECT image FROM product_images WHERE product_id=? ORDER BY id LIMIT 1", [$pid])->fetchColumn();
        q("UPDATE products SET image=? WHERE id=?", [$first ?: '', $pid]);
    }
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $f = $_POST['do'] ?? '';

    // ================= LƯU SẢN PHẨM (thêm / sửa) =================
    if ($f == 'save') {
        $isNew = !$id;   // true nếu đang thêm sản phẩm mới
        $img_url = trim($_POST['image_url'] ?? '');
        $img_file = upload($_FILES['image'] ?? []);
        $img = $img_file ?: $img_url;

        $name  = trim($_POST['name']);
        $price = max(0, (int)$_POST['price']);
        $sale  = (int)($_POST['sale_price'] ?? 0);
        if ($sale <= 0 || $sale >= $price) $sale = null;   // giá khuyến mãi phải nhỏ hơn giá gốc
        $slug  = unique_slug(trim($_POST['slug'] ?? '') ?: $name, $id);

        $d = [
            $name,
            $_POST['description'],
            $price,
            $sale,
            $_POST['category_id'] ?: null,
            $_POST['brand_id'] ?: null,
            $slug,
            (int)($_POST['status'] ?? 1)
        ];

        if ($id) {
            q("UPDATE products SET name=?, description=?, price=?, sale_price=?, category_id=?, brand_id=?, slug=?, status=? WHERE id=?", array_merge($d, [$id]));
            if ($img !== '') q("UPDATE products SET image=? WHERE id=?", [$img, $id]);
        } else {
            q("INSERT INTO products(name, description, price, sale_price, category_id, brand_id, slug, status, image) VALUES(?,?,?,?,?,?,?,?,?)", array_merge($d, [$img]));
            $id = $pdo->lastInsertId();
        }

        // ===== Ảnh đại diện cũng được gán màu (bỏ trống = màu đầu tiên bên dưới) =====
        $ic = trim($_POST['image_color'] ?? '');
        if ($ic === '') {
            foreach (($_POST['colors'] ?? []) as $c) {
                if (trim($c['name'] ?? '') !== '') { $ic = trim($c['name']); break; }
            }
        }
        if ($img !== '' && !q("SELECT id FROM product_images WHERE product_id=? AND image=?", [$id, $img])->fetchColumn()) {
            q("INSERT INTO product_images(product_id, image, color) VALUES(?,?,?)", [$id, $img, $ic ?: null]);
        }

        // ===== Màu sắc: ảnh theo màu + size + tồn kho =====
        foreach (($_POST['colors'] ?? []) as $k => $c) {
            $cn = trim($c['name'] ?? '');
            if ($cn === '') continue;

            $url = trim($c['url'] ?? '');
            if ($url !== '') {
                q("INSERT INTO product_images(product_id, image, color) VALUES(?,?,?)", [$id, $url, $cn]);
            }

            $names = (array)($_FILES['color_files']['name'][$k] ?? []);
            foreach ($names as $j => $nm) {
                $x = upload([
                    'name' => $nm,
                    'tmp_name' => $_FILES['color_files']['tmp_name'][$k][$j],
                    'error' => $_FILES['color_files']['error'][$k][$j]
                ]);
                if ($x) q("INSERT INTO product_images(product_id, image, color) VALUES(?,?,?)", [$id, $x, $cn]);
            }

            $stock = max(0, (int)($c['stock'] ?? 0));
            foreach (preg_split('/[\s,;]+/', trim($c['sizes'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) as $sz) {
                $has = q("SELECT id FROM variants WHERE product_id=? AND color=? AND size=?", [$id, $cn, $sz])->fetchColumn();
                if ($has) q("UPDATE variants SET stock=? WHERE id=?", [$stock, $has]);
                else q("INSERT INTO variants(product_id, color, size, stock) VALUES(?,?,?,?)", [$id, $cn, $sz, $stock]);
            }
        }

        sync_qty($id);

        // Chưa có ảnh đại diện thì lấy ảnh đầu tiên của sản phẩm
        $cur = q("SELECT image FROM products WHERE id=?", [$id])->fetchColumn();
        if (!$cur) {
            $first = q("SELECT image FROM product_images WHERE product_id=? ORDER BY id LIMIT 1", [$id])->fetchColumn();
            if ($first) q("UPDATE products SET image=? WHERE id=?", [$first, $id]);
        }

        flash($isNew ? 'Đã thêm sản phẩm mới.' : 'Đã lưu sản phẩm.');
        redirect($isNew ? 'products.php' : "products.php?a=edit&id=$id");
    }

    // ================= XÓA SẢN PHẨM (kèm biến thể + ảnh) =================
    if ($f == 'del') {
        $pid = (int)$_POST['pid'];
        try {
            $pdo->beginTransaction();
            q("DELETE FROM variants WHERE product_id=?", [$pid]);        // màu / size / tồn kho
            q("DELETE FROM product_images WHERE product_id=?", [$pid]);  // ảnh theo màu
            q("DELETE FROM products WHERE id=?", [$pid]);                // sản phẩm
            $pdo->commit();
            flash('Đã xóa sản phẩm cùng toàn bộ biến thể và ảnh.');
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            flash('Không xóa được: sản phẩm đã có trong đơn hàng hoặc giỏ hàng. Hãy chuyển sang trạng thái Ẩn.', 'danger');
        }
        redirect('products.php');
    }

    // ================= THƯ VIỆN ẢNH =================
    if ($f == 'gallery' && $id) {
        $color = trim($_POST['img_color'] ?? '') ?: null;
        $url = trim($_POST['gallery_url'] ?? '');

        if ($url !== '') {
            q("INSERT INTO product_images(product_id, image, color) VALUES(?,?,?)", [$id, $url, $color]);
        }

        if (!empty($_FILES['images']['name'][0])) {
            foreach ($_FILES['images']['name'] as $i => $name) {
                $x = upload([
                    'name' => $name,
                    'tmp_name' => $_FILES['images']['tmp_name'][$i],
                    'error' => $_FILES['images']['error'][$i]
                ]);
                if ($x) q("INSERT INTO product_images(product_id, image, color) VALUES(?,?,?)", [$id, $x, $color]);
            }
        }
    }

    if ($f == 'setcolor') {
        q("UPDATE product_images SET color=? WHERE id=? AND product_id=?",
          [trim($_POST['img_color'] ?? '') ?: null, (int)$_POST['img_id'], $id]);
        flash('Đã lưu màu cho ảnh.');
    }

    // Xóa ảnh: nếu đó là ảnh cuối cùng của màu thì xóa luôn mọi biến thể (size/tồn kho) của màu đó
    if ($f == 'delimg') {
        $imgId = (int)$_POST['img_id'];
        $color = q("SELECT color FROM product_images WHERE id=? AND product_id=?", [$imgId, $id])->fetchColumn();
        $msg = 'Đã xóa ảnh.';
        try {
            $pdo->beginTransaction();
            q("DELETE FROM product_images WHERE id=? AND product_id=?", [$imgId, $id]);

            $hasColor = ($color !== false && $color !== null && $color !== '');
            if ($hasColor && !q("SELECT id FROM product_images WHERE product_id=? AND color=?", [$id, $color])->fetchColumn()) {
                q("DELETE FROM variants WHERE product_id=? AND color=?", [$id, $color]);
                $msg = 'Đã xóa ảnh và toàn bộ biến thể (size, tồn kho) của màu ' . $color . '.';
            }

            fix_main_image($id);
            $pdo->commit();
            sync_qty($id);
            flash($msg);
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            flash('Không xóa được: biến thể của màu này đã có trong đơn hàng hoặc giỏ hàng. Hãy đặt tồn kho = 0.', 'danger');
        }
    }

    // ================= BIẾN THỂ (màu / size / tồn kho) =================
    if ($f == 'addvar') {
        q("INSERT INTO variants(product_id, color, size, stock) VALUES(?,?,?,?)",
          [$id, trim($_POST['color']), trim($_POST['size']), max(0, (int)$_POST['stock'])]);
        sync_qty($id);
    }

    if ($f == 'updvar') {
        q("UPDATE variants SET color=?, size=?, stock=? WHERE id=? AND product_id=?",
          [trim($_POST['color']), trim($_POST['size']), max(0, (int)$_POST['stock']), (int)$_POST['vid'], $id]);
        sync_qty($id);
    }

    if ($f == 'delvar') {
        $vid = (int)$_POST['vid'];
        $color = q("SELECT color FROM variants WHERE id=? AND product_id=?", [$vid, $id])->fetchColumn();
        try {
            q("DELETE FROM variants WHERE id=? AND product_id=?", [$vid, $id]);

            // Màu này không còn size nào -> xóa luôn ảnh của màu đó
            if ($color !== false && !q("SELECT id FROM variants WHERE product_id=? AND color=?", [$id, $color])->fetchColumn()) {
                purge_color_images($id, $color);
            }

            sync_qty($id);
            flash('Đã xóa biến thể.');
        } catch (PDOException $ex) {
            flash('Không xóa được: biến thể đã có trong đơn hàng hoặc giỏ hàng. Hãy đặt tồn kho = 0.', 'danger');
        }
    }

    // Xóa nguyên một màu: tất cả size + ảnh của màu đó
    if ($f == 'delcolor') {
        $color = trim($_POST['color'] ?? '');
        try {
            $pdo->beginTransaction();
            q("DELETE FROM variants WHERE product_id=? AND color=?", [$id, $color]);
            purge_color_images($id, $color);
            $pdo->commit();
            sync_qty($id);
            flash('Đã xóa màu ' . $color . ' cùng toàn bộ size và ảnh của màu đó.');
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            flash('Không xóa được: màu này đã có trong đơn hàng hoặc giỏ hàng. Hãy đặt tồn kho = 0.', 'danger');
        }
    }

    redirect("products.php?a=edit&id=$id");
}

// ====================================================================
//  DANH SÁCH SẢN PHẨM
// ====================================================================
if ($a == 'list') {
    $kw = trim($_GET['q'] ?? '');

    $rows = q(
        "SELECT p.*, c.name cat, b.name brand
        FROM products p
        LEFT JOIN categories c ON c.id=p.category_id
        LEFT JOIN brands b ON b.id=p.brand_id
        WHERE p.name LIKE ?
        ORDER BY p.id DESC",
        ["%$kw%"]
    )->fetchAll();
?>

<h3>Quản lý sản phẩm <a href="?a=edit" class="btn btn-dark btn-sm">+ Thêm</a></h3>

<form class="input-group mb-3 w-50">
    <input name="q" class="form-control" placeholder="Tìm sản phẩm" value="<?= e($kw) ?>">
    <button class="btn btn-outline-dark">Tìm</button>
</form>

<table class="table align-middle">
    <tr><th>ID</th><th>Ảnh</th><th>Tên</th><th>Danh mục</th><th>Hãng</th><th>Giá</th><th>Tồn</th><th>Trạng thái</th><th></th></tr>

    <?php foreach ($rows as $r): ?>
        <tr>
            <td><?= $r['id'] ?></td>
            <td><img src="<?= img($r['image']) ?>" style="width:60px;height:45px;object-fit:contain;background:#fff"></td>
            <td><?= e($r['name']) ?></td>
            <td><?= e($r['cat']) ?></td>
            <td><?= e($r['brand']) ?></td>
            <td><?php if (sale_pct($r)): ?><s class="text-muted"><?= money($r['price']) ?></s><br><?= money($r['sale_price']) ?><?php else: echo money($r['price']); endif; ?></td>
            <td><?= (int)$r['quantity'] ?></td>
            <td><?= $r['status'] ? '<span class="badge bg-success">Hiển thị</span>' : '<span class="badge bg-secondary">Ẩn</span>' ?></td>
            <td>
                <a class="btn btn-sm btn-primary" href="?a=edit&id=<?= $r['id'] ?>">Sửa</a>
                <form method="post" class="d-inline" onsubmit="return confirm('Xóa sản phẩm này cùng toàn bộ màu, size và ảnh?')">
                    <input type="hidden" name="do" value="del">
                    <input type="hidden" name="pid" value="<?= $r['id'] ?>">
                    <button class="btn btn-sm btn-danger">Xóa</button>
                </form>
            </td>
        </tr>
    <?php endforeach; ?>
</table>

<?php
// ====================================================================
//  THÊM / SỬA SẢN PHẨM
// ====================================================================
} else {
    $p = $id
        ? q("SELECT * FROM products WHERE id=?", [$id])->fetch()
        : ['name' => '', 'description' => '', 'price' => '', 'category_id' => '', 'brand_id' => '', 'sale_price' => '', 'slug' => '', 'status' => 1, 'quantity' => 0, 'image' => ''];

    if (!$p) {
        flash('Không tìm thấy sản phẩm.', 'danger');
        redirect('products.php');
    }

    $cats = q("SELECT * FROM categories")->fetchAll();
    $brands = q("SELECT * FROM brands")->fetchAll();
    // Các màu đã có của sản phẩm (để gợi ý ở ô "Ảnh này thuộc màu")
    $exColors = $id ? array_column(q("SELECT DISTINCT color FROM variants WHERE product_id=?", [$id])->fetchAll(), 'color') : [];
?>

<div class="product-form-heading">
    <div>
        <div class="small text-primary fw-bold mb-1">QUẢN LÝ KHO HÀNG</div>
        <h3 class="mb-1"><?= $id ? 'Cập nhật sản phẩm' : 'Thêm sản phẩm mới' ?></h3>
        <div class="text-muted small">Điền thông tin, hình ảnh và các phiên bản của sản phẩm.</div>
    </div>
    <a href="products.php" class="btn btn-outline-dark">← Danh sách sản phẩm</a>
</div>

<form method="post" enctype="multipart/form-data" class="row g-3 mb-4" id="productForm">
    <input type="hidden" name="do" value="save">

    <section class="col-12 form-section">
        <div class="section-title"><span class="section-number">1</span><div><h5>Thông tin cơ bản</h5><small>Tên, danh mục và thương hiệu sản phẩm</small></div></div>
        <div class="row g-3">
            <div class="col-md-8">
                <label class="form-label">Tên sản phẩm <span class="text-danger">*</span></label>
                <input id="productName" name="name" class="form-control" placeholder="Ví dụ: Nike Air Force 1 '07" value="<?= e($p['name']) ?>" required>
            </div>
            <div class="col-md-4">
                <label class="form-label">Mã SKU</label>
                <input class="form-control" value="Tự quản lý theo mã sản phẩm" disabled>
                <small class="text-muted">Mã SKU chưa được lưu trong form hiện tại.</small>
            </div>
            <div class="col-md-6">
                <label class="form-label">Danh mục</label>
                <select name="category_id" class="form-select">
                    <option value="">-- Chọn danh mục --</option>
                    <?php foreach ($cats as $c): ?>
                        <option value="<?= $c['id'] ?>" <?= $c['id'] == $p['category_id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-6">
                <label class="form-label">Thương hiệu</label>
                <select name="brand_id" class="form-select">
                    <option value="">-- Chọn thương hiệu --</option>
                    <?php foreach ($brands as $b): ?>
                        <option value="<?= $b['id'] ?>" <?= $b['id'] == $p['brand_id'] ? 'selected' : '' ?>><?= e($b['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-8">
                <label class="form-label">Đường dẫn (Slug)</label>
                <input id="productSlug" name="slug" class="form-control" placeholder="Tự tạo từ tên sản phẩm nếu để trống" value="<?= e($p['slug']) ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label">Trạng thái</label>
                <select name="status" class="form-select">
                    <option value="1" <?= $p['status'] ? 'selected' : '' ?>>Đang hiển thị</option>
                    <option value="0" <?= !$p['status'] ? 'selected' : '' ?>>Đang ẩn</option>
                </select>
            </div>
            <div class="col-12">
                <label class="form-label">Mô tả sản phẩm</label>
                <textarea name="description" rows="4" class="form-control" placeholder="Mô tả chất liệu, kiểu dáng, công nghệ và đặc điểm nổi bật..."><?= e($p['description']) ?></textarea>
            </div>
        </div>
    </section>

    <section class="col-12 form-section">
        <div class="section-title"><span class="section-number">2</span><div><h5>Giá bán</h5><small>Thiết lập giá gốc và giá khuyến mãi</small></div></div>
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label">Giá gốc (VNĐ) <span class="text-danger">*</span></label>
                <div class="input-group"><input type="number" min="0" step="1000" id="productPrice" name="price" class="form-control" placeholder="0" value="<?= e($p['price']) ?>" required><span class="input-group-text">VNĐ</span></div>
            </div>
            <div class="col-md-6">
                <label class="form-label">Giá khuyến mãi (VNĐ)</label>
                <div class="input-group"><input type="number" min="0" step="1000" id="productSale" name="sale_price" class="form-control" placeholder="Để trống nếu không giảm giá" value="<?= e($p['sale_price']) ?>"><span class="input-group-text">VNĐ</span></div>
            </div>
            <div class="col-12"><div id="priceHint" class="form-hint">Giá khuyến mãi phải thấp hơn giá gốc. Để trống nếu sản phẩm không giảm giá.</div></div>
        </div>
    </section>

    <section class="col-12 form-section">
        <div class="section-title"><span class="section-number">3</span><div><h5>Màu sắc, hình ảnh và kích cỡ</h5><small>Mỗi màu có thể có nhiều ảnh, nhiều size và số lượng tồn riêng</small></div></div>
        <?php if ($exColors): ?>
            <div class="mb-3"><span class="small text-muted me-2">Màu hiện có:</span><?php foreach ($exColors as $c): ?><span class="badge bg-dark me-1"><?= e($c) ?></span><?php endforeach; ?></div>
        <?php endif; ?>
        <div class="form-hint mb-3">Chọn tên màu, tải ảnh hoặc nhập link ảnh, sau đó nhập size cách nhau bằng dấu phẩy (ví dụ: 39,40,41). Số lượng nhập là tồn kho cho từng size.</div>
        <div id="colorBlocks"></div>
        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mt-3">
            <button type="button" class="btn btn-outline-dark" id="addColor">＋ Thêm màu sắc</button>
            <div class="stock-summary"><span class="text-muted">Tổng tồn dự kiến</span><strong id="stockEstimate">0</strong><span class="text-muted">đôi</span></div>
        </div>
    </section>

    <section class="col-12 form-section">
        <div class="section-title"><span class="section-number">4</span><div><h5>Ảnh đại diện sản phẩm</h5><small>Không bắt buộc nếu đã tải ảnh trong từng màu</small></div></div>
        <details <?= ($id && $p['image']) ? 'open' : '' ?> class="main-image-details">
            <summary class="fw-semibold">Thêm hoặc thay đổi ảnh đại diện riêng</summary>
            <div class="row g-3 mt-1">
                <div class="col-md-4"><label class="form-label">Tải ảnh từ máy</label><input type="file" name="image" id="mainImageFile" accept="image/*" class="form-control"></div>
                <div class="col-md-4"><label class="form-label">Hoặc đường dẫn ảnh</label><input type="url" name="image_url" id="mainImageUrl" class="form-control" placeholder="https://example.com/image.jpg"></div>
                <div class="col-md-4"><label class="form-label">Ảnh thuộc màu</label><select name="image_color" id="imgColor" class="form-select"><option value="">Màu đầu tiên (mặc định)</option><?php foreach ($exColors as $c): ?><option value="<?= e($c) ?>"><?= e($c) ?></option><?php endforeach; ?></select></div>
            </div>
            <div class="mt-3" id="mainImagePreview">
                <?php if ($p['image']): ?><img src="<?= img($p['image']) ?>" alt="Ảnh đại diện hiện tại" class="main-preview-image"><?php endif; ?>
            </div>
        </details>
    </section>

    <div class="col-12 form-actions">
        <a href="products.php" class="btn btn-light">Hủy bỏ</a>
        <button type="submit" class="btn btn-primary px-4"><i class="bi bi-check2-circle me-1"></i><?= $id ? 'Lưu thay đổi' : 'Tạo sản phẩm' ?></button>
    </div>
</form>

<script>
const IS_NEW = <?= $id ? 'false' : 'true' ?>;
const OLD_COLORS = <?= json_encode($exColors, JSON_UNESCAPED_UNICODE) ?>;
const QUICK = ['Đen', 'Trắng', 'Đỏ', 'Xanh dương', 'Xanh lá', 'Xám', 'Nâu', 'Be', 'Vàng', 'Hồng'];
let ci = 0;

function addColor() {
    const i = ci++;
    const n = document.querySelectorAll('.color-block').length + 1;
    const d = document.createElement('div');
    d.className = 'border rounded p-3 mb-3 bg-white color-block';
    d.innerHTML = `
    <div class="d-flex justify-content-between align-items-center mb-2">
        <b>Màu ${n}${n === 1 ? '' : ''}</b>
        <button type="button" class="btn btn-sm btn-outline-danger remove-color">Xóa màu</button>
    </div>
    <div class="row g-2">
        <div class="col-md-4">
            <label class="form-label small mb-0">Tên màu</label>
            <input name="colors[${i}][name]" class="form-control color-name" placeholder="vd: Đen">
            <div class="mt-1">${QUICK.map(c => `<button type="button" class="btn btn-sm btn-light border me-1 mb-1 quick">${c}</button>`).join('')}</div>
        </div>
        <div class="col-md-5">
            <label class="form-label small mb-0">Ảnh của màu này (từ máy, chọn được nhiều ảnh)</label>
            <input type="file" name="color_files[${i}][]" multiple accept="image/*" class="form-control color-files">
            <label class="form-label small mb-0 mt-2">Hoặc link ảnh</label>
            <input type="url" name="colors[${i}][url]" class="form-control color-url" placeholder="https://...">
            <div class="d-flex gap-2 flex-wrap mt-2 preview"></div>
        </div>
        <div class="col-md-3">
            <label class="form-label small mb-0">Size (cách nhau bằng dấu phẩy)</label>
            <input name="colors[${i}][sizes]" class="form-control color-sizes" placeholder="39,40,41">
            <label class="form-label small mb-0 mt-2">Tồn kho mỗi size</label>
            <input type="number" min="0" name="colors[${i}][stock]" class="form-control color-stock" value="0">
        </div>
    </div>`;
    document.getElementById('colorBlocks').appendChild(d);
}

// Hiện ảnh xem trước ngay khi chọn ảnh / nhập link
function showPreview(block) {
    const box = block.querySelector('.preview');
    box.innerHTML = '';
    const add = src => {
        const im = document.createElement('img');
        im.src = src;
        im.style.cssText = 'width:70px;height:50px;object-fit:contain;background:#fff;border:1px solid #ddd;border-radius:6px';
        box.appendChild(im);
    };
    [...block.querySelector('.color-files').files].forEach(f => add(URL.createObjectURL(f)));
    const u = block.querySelector('.color-url').value.trim();
    if (u) add(u);
}

// Cập nhật danh sách màu trong ô "Ảnh này thuộc màu" theo các màu đã nhập
function refreshColors() {
    const set = new Set(OLD_COLORS);
    document.querySelectorAll('.color-name').forEach(x => { if (x.value.trim()) set.add(x.value.trim()); });
    const sel = document.getElementById('imgColor'), cur = sel.value;
    sel.innerHTML = '<option value="">Màu đầu tiên (mặc định)</option>' +
        [...set].map(v => `<option value="${v.replace(/"/g, '&quot;')}">${v}</option>`).join('');
    sel.value = [...set].includes(cur) ? cur : '';
}

const wrap = document.getElementById('colorBlocks');
document.getElementById('addColor').onclick = addColor;

wrap.addEventListener('click', e => {
    const block = e.target.closest('.color-block');
    if (e.target.classList.contains('quick')) {          // bấm nhanh tên màu
        block.querySelector('.color-name').value = e.target.textContent;
        refreshColors();
    }
    if (e.target.classList.contains('remove-color')) {   // xóa khối màu
        block.remove();
        refreshColors();
        updateStockEstimate();
    }
});

wrap.addEventListener('input', e => {
    updateStockEstimate();
    const block = e.target.closest('.color-block');
    if (e.target.classList.contains('color-name')) refreshColors();
    if (e.target.classList.contains('color-files') || e.target.classList.contains('color-url')) showPreview(block);
});

// Tự tạo slug từ tên sản phẩm; nếu người dùng sửa slug thủ công thì không ghi đè.
const nameInput = document.getElementById('productName');
const slugInput = document.getElementById('productSlug');
let slugTouched = !!slugInput.value.trim();
slugInput.addEventListener('input', () => slugTouched = true);
nameInput.addEventListener('input', () => {
    if (!slugTouched) slugInput.value = nameInput.value.normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/đ/g, 'd').replace(/Đ/g, 'D').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
});

// Cập nhật tổng tồn kho dự kiến theo số size và tồn mỗi size.
function updateStockEstimate() {
    let total = 0;
    document.querySelectorAll('.color-block').forEach(block => {
        const sizes = (block.querySelector('.color-sizes')?.value || '').split(/[\s,;]+/).filter(Boolean);
        const stock = Math.max(0, parseInt(block.querySelector('.color-stock')?.value || '0', 10));
        total += sizes.length * stock;
    });
    document.getElementById('stockEstimate').textContent = total.toLocaleString('vi-VN');
}

// Xem trước ảnh đại diện riêng.
const mainFile = document.getElementById('mainImageFile');
const mainUrl = document.getElementById('mainImageUrl');
function previewMainImage(src) {
    const box = document.getElementById('mainImagePreview');
    box.innerHTML = '';
    if (!src) return;
    const im = document.createElement('img');
    im.src = src;
    im.alt = 'Xem trước ảnh đại diện';
    im.className = 'main-preview-image';
    box.appendChild(im);
}
mainFile.addEventListener('change', () => {
    if (mainFile.files[0]) previewMainImage(URL.createObjectURL(mainFile.files[0]));
});
mainUrl.addEventListener('input', () => { if (mainUrl.value.trim()) previewMainImage(mainUrl.value.trim()); });

// Kiểm tra trước khi lưu: sản phẩm mới phải có ít nhất 1 màu; màu nào đã đặt tên thì phải có size
 document.querySelector('form.row').addEventListener('submit', e => {
    const price = Number(document.getElementById('productPrice').value || 0);
    const sale = Number(document.getElementById('productSale').value || 0);
    if (sale > 0 && sale >= price) {
        e.preventDefault();
        alert('Giá khuyến mãi phải nhỏ hơn giá gốc.');
        document.getElementById('productSale').focus();
        return;
    }
    const named = [...document.querySelectorAll('.color-block')].filter(b => b.querySelector('.color-name').value.trim());
    if (IS_NEW && named.length === 0) {
        e.preventDefault();
        alert('Hãy thêm ít nhất 1 màu cho sản phẩm.');
        return;
    }
    const noSize = named.find(b => !b.querySelector('.color-sizes').value.trim());
    if (noSize) {
        e.preventDefault();
        alert('Màu "' + noSize.querySelector('.color-name').value.trim() + '" chưa có size. Nhập size, ví dụ 39,40,41.');
    }
});

addColor();   // luôn có sẵn 1 khối màu
updateStockEstimate();
</script>

<?php
if ($id):
    $imgs = q("SELECT * FROM product_images WHERE product_id=? ORDER BY id", [$id])->fetchAll();
    $vars = q("SELECT * FROM variants WHERE product_id=? ORDER BY color, size", [$id])->fetchAll();

    $colors = array_values(array_unique(array_column($vars, 'color')));
    $opts = function ($sel) use ($colors) {
        $h = '<option value="">-- Màu --</option>';
        foreach ($colors as $c) {
            $h .= '<option value="' . e($c) . '"' . ($c == $sel ? ' selected' : '') . '>' . e($c) . '</option>';
        }
        return $h;
    };
?>

<h5>Ảnh sản phẩm (thư viện) - gán ảnh cho từng màu</h5>

<?php if (!$colors): ?>
    <div class="alert alert-warning py-2">
        Sản phẩm chưa có màu nào. Hãy thêm màu ở phần "Thêm màu mới" phía trên.
    </div>
<?php endif; ?>

<form method="post" enctype="multipart/form-data" class="mb-3">
    <input type="hidden" name="do" value="gallery">

    <label class="form-label">Màu của ảnh sắp thêm</label>
    <select name="img_color" class="form-select mb-2" style="max-width:220px"><?= $opts('') ?></select>

    <label class="form-label">Tải ảnh từ máy tính (chọn được nhiều ảnh)</label>
    <input type="file" name="images[]" multiple accept="image/*" class="form-control mb-2">

    <label class="form-label">Hoặc nhập link ảnh</label>
    <input type="url" name="gallery_url" class="form-control mb-2" placeholder="https://example.com/image.jpg">

    <button type="submit" class="btn btn-dark">Thêm ảnh</button>
</form>

<div class="d-flex gap-3 flex-wrap mb-4">
    <?php foreach ($imgs as $i): ?>
        <form method="post" style="width:150px">
            <input type="hidden" name="img_id" value="<?= $i['id'] ?>">

            <img src="<?= img($i['image']) ?>"
                 style="width:150px;height:105px;object-fit:contain;background:#fff"
                 class="border rounded mb-1">

            <select name="img_color" class="form-select form-select-sm mb-1"><?= $opts($i['color'] ?? '') ?></select>

            <button name="do" value="setcolor" class="btn btn-sm btn-primary">Lưu màu</button>
            <button name="do" value="delimg" class="btn btn-sm btn-danger"
                    onclick="return confirm('Xóa ảnh này? Nếu đây là ảnh cuối của màu thì toàn bộ size và tồn kho của màu đó cũng bị xóa.')">Xóa</button>
        </form>
    <?php endforeach; ?>
</div>

<h5>Màu sắc / Size / Tồn kho</h5>

<table class="table w-75">
    <tr><th>Màu</th><th>Size</th><th>Tồn kho</th><th></th></tr>

    <?php foreach ($vars as $v): $fid = 'vf' . $v['id']; ?>
        <tr>
            <td><input form="<?= $fid ?>" name="color" class="form-control" value="<?= e($v['color']) ?>"></td>
            <td><input form="<?= $fid ?>" name="size" class="form-control" value="<?= e($v['size']) ?>"></td>
            <td><input form="<?= $fid ?>" type="number" name="stock" class="form-control" value="<?= $v['stock'] ?>" min="0"></td>
            <td>
                <input type="hidden" form="<?= $fid ?>" name="vid" value="<?= $v['id'] ?>">
                <button form="<?= $fid ?>" name="do" value="updvar" class="btn btn-sm btn-primary">Lưu</button>
                <button form="<?= $fid ?>" name="do" value="delvar" class="btn btn-sm btn-danger"
                        onclick="return confirm('Xóa biến thể này?')">Xóa</button>
            </td>
        </tr>
    <?php endforeach; ?>

    <tr>
        <td><input form="vfadd" name="color" class="form-control" placeholder="Màu" required></td>
        <td><input form="vfadd" name="size" class="form-control" placeholder="Size" required></td>
        <td><input form="vfadd" type="number" name="stock" class="form-control" value="0" min="0"></td>
        <td>
            <input type="hidden" form="vfadd" name="do" value="addvar">
            <button form="vfadd" class="btn btn-sm btn-success">+ Thêm</button>
        </td>
    </tr>
</table>

<?php /* Các form rỗng nằm ngoài bảng; ô nhập/nút trong bảng liên kết bằng thuộc tính form="..." */ ?>
<?php foreach ($vars as $v): ?>
    <form id="vf<?= $v['id'] ?>" method="post"></form>
<?php endforeach; ?>
<form id="vfadd" method="post"></form>

<?php
endif;
}

?>
</div>

<?php include '_f.php';