<?php
require 'config.php';

// Tìm sản phẩm theo slug (hoặc id), chỉ sản phẩm đang hiển thị
$slug = trim($_GET['slug'] ?? '');
$pid  = (int)($_GET['id'] ?? 0);

$p = q(
    "SELECT p.*, c.name cat, b.name brand
     FROM products p
     LEFT JOIN categories c ON c.id = p.category_id
     LEFT JOIN brands b     ON b.id = p.brand_id
     WHERE p.status = 1 AND (p.slug = ? OR p.id = ?)",
    [$slug, $pid]
)->fetch();

if (!$p) redirect('index.php');
$id = (int)$p['id'];

// Gửi đánh giá
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['rating'])) {
    require_login();
    q("INSERT INTO reviews(product_id, user_id, rating, comment) VALUES(?,?,?,?)",
      [$id, user()['id'], max(1, min(5, (int)$_POST['rating'])), trim($_POST['comment'])]);
    flash('Cảm ơn bạn đã đánh giá!');
    redirect(purl($p));
}

// Ảnh: ảnh đại diện luôn đứng đầu, sau đó tới thư viện ảnh
$imgRows = q("SELECT image, color FROM product_images WHERE product_id=? ORDER BY id", [$id])->fetchAll();
$images  = array_column($imgRows, 'image');
if ($p['image']) array_unshift($images, $p['image']);
$images = array_values(array_unique($images));
if (!$images) $images = [null];

// Màu => ảnh đầu tiên của màu đó (để bấm màu thì đổi ảnh)
$colorImg = [];
foreach ($imgRows as $r) {
    if ($r['color'] && !isset($colorImg[$r['color']])) $colorImg[$r['color']] = img($r['image']);
}

// Biến thể còn hàng, gom theo màu
$vars = q("SELECT * FROM variants WHERE product_id=? AND stock>0 ORDER BY color, size", [$id])->fetchAll();
$byColor = [];
foreach ($vars as $v) {
    $byColor[$v['color']][] = ['id' => $v['id'], 'size' => $v['size'], 'stock' => $v['stock']];
}

// Đánh giá
$reviews = q("SELECT r.*, u.name FROM reviews r JOIN users u ON u.id=r.user_id WHERE product_id=? AND approved=1 ORDER BY r.id DESC", [$id])->fetchAll();
$avg = $reviews ? round(array_sum(array_column($reviews, 'rating')) / count($reviews), 1) : 0;

// Sản phẩm liên quan
$related = q(
    "SELECT p.*, b.name brand FROM products p
     LEFT JOIN brands b ON b.id = p.brand_id
     WHERE p.status = 1 AND p.id <> ? AND (p.brand_id = ? OR p.category_id = ?)
     ORDER BY RAND() LIMIT 4",
    [$id, $p['brand_id'], $p['category_id']]
)->fetchAll();

$pct   = sale_pct($p);
$title = $p['name'];
include 'includes/header.php';
?>

<nav class="small text-muted mb-3">
    <a href="index.php">Trang chủ</a> /
    <a href="index.php?brand=<?= $p['brand_id'] ?>"><?= e($p['brand']) ?></a> /
    <?= e($p['name']) ?>
</nav>

<div class="row g-4">

    <div class="col-md-6">
        <img id="main" src="<?= img($images[0]) ?>" class="gallery-main mb-3" alt="">
        <div class="d-flex gap-2 flex-wrap">
            <?php foreach ($images as $k => $im): ?>
                <img src="<?= img($im) ?>" class="thumb <?= $k == 0 ? 'active' : '' ?>"
                     onclick="document.getElementById('main').src=this.src;document.querySelectorAll('.thumb').forEach(t=>t.classList.remove('active'));this.classList.add('active')">
            <?php endforeach; ?>
        </div>
    </div>

    <div class="col-md-6">
        <div class="panel">
            <div class="text-uppercase small text-muted fw-semibold"><?= e($p['brand']) ?> · <?= e($p['cat']) ?></div>
            <h2 class="fw-bold"><?= e($p['name']) ?></h2>

            <div class="mb-2">
                <span class="text-warning">★</span> <?= $avg ?: 'Chưa có' ?>
                <span class="text-muted">(<?= count($reviews) ?> đánh giá)</span>
            </div>

            <div class="fs-3">
                <span class="price"><?= money(eff_price($p)) ?></span>
                <?php if ($pct): ?>
                    <span class="old"><?= money($p['price']) ?></span>
                    <span class="badge bg-danger">-<?= $pct ?>%</span>
                <?php endif; ?>
            </div>

            <p class="text-muted mt-3"><?= nl2br(e($p['description'])) ?></p>

            <?php if ($vars): ?>
            <form method="post" action="cart.php">
                <input type="hidden" name="action" value="add">
                <input type="hidden" name="back" value="<?= e(purl($p)) ?>">
                <input type="hidden" name="variant_id" id="vid">

                <div class="mb-2 fw-semibold">Màu sắc</div>
                <div id="colors">
                    <?php foreach (array_keys($byColor) as $c): ?>
                        <button type="button" class="opt" data-c="<?= e($c) ?>"><?= e($c) ?></button>
                    <?php endforeach; ?>
                </div>

                <div class="mb-2 mt-2 fw-semibold">Kích cỡ</div>
                <div id="sizes" class="text-muted small">Chọn màu để xem size</div>

                <div class="d-flex gap-2 mt-3 align-items-center">
                    <input type="number" name="qty" value="1" min="1" class="form-control" style="width:90px">
                    <!-- Thêm vào giỏ: ở lại trang giỏ hàng -->
                    <button id="addbtn" class="btn btn-outline-dark flex-grow-1" disabled>🛒 Thêm vào giỏ</button>
                    <!-- Mua ngay: thêm vào giỏ rồi chuyển thẳng tới trang đặt hàng (cart.php xử lý tham số buy) -->
                    <button id="buybtn" name="buy" value="1" class="btn btn-brand flex-grow-1" disabled>⚡ Mua ngay</button>
                </div>
            </form>

            <script>
            const data = <?= json_encode($byColor, JSON_UNESCAPED_UNICODE) ?>;
            const imgs = <?= json_encode($colorImg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;

            // Bật/tắt cả hai nút cùng lúc (chỉ cho bấm khi đã chọn màu + size)
            function setBuyButtons(enabled) {
                document.getElementById('addbtn').disabled = !enabled;
                document.getElementById('buybtn').disabled = !enabled;
            }

            document.querySelectorAll('#colors .opt').forEach(b => b.onclick = () => {
                document.querySelectorAll('#colors .opt').forEach(x => x.classList.remove('active'));
                b.classList.add('active');
                document.getElementById('vid').value = '';
                setBuyButtons(false);

                // Đổi ảnh theo màu
                const im = imgs[b.dataset.c];
                if (im) {
                    document.getElementById('main').src = im;
                    document.querySelectorAll('.thumb').forEach(t => t.classList.toggle('active', t.src.endsWith(im)));
                }

                // Hiện các size của màu đã chọn
                const box = document.getElementById('sizes');
                box.innerHTML = '';
                data[b.dataset.c].forEach(v => {
                    const s = document.createElement('button');
                    s.type = 'button';
                    s.className = 'opt';
                    s.textContent = v.size + ' (còn ' + v.stock + ')';
                    s.onclick = () => {
                        box.querySelectorAll('.opt').forEach(x => x.classList.remove('active'));
                        s.classList.add('active');
                        document.getElementById('vid').value = v.id;
                        setBuyButtons(true);
                    };
                    box.appendChild(s);
                });
            });
            </script>
            <?php else: ?>
                <div class="alert alert-secondary mt-3">Sản phẩm tạm hết hàng.</div>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="panel mt-4">
    <h4 class="fw-bold">Đánh giá sản phẩm</h4>

    <?php if (user()): ?>
    <form method="post" class="row g-2 mb-3">
        <div class="col-md-2">
            <select name="rating" class="form-select">
                <?php for ($i = 5; $i >= 1; $i--) echo "<option value='$i'>$i sao</option>"; ?>
            </select>
        </div>
        <div class="col-md-8"><input name="comment" class="form-control" placeholder="Chia sẻ cảm nhận của bạn" required></div>
        <div class="col-md-2"><button class="btn btn-dark w-100">Gửi</button></div>
    </form>
    <?php else: ?>
        <p><a href="login.php">Đăng nhập</a> để đánh giá.</p>
    <?php endif; ?>

    <?php foreach ($reviews as $r): ?>
        <div class="border-top py-2">
            <b><?= e($r['name']) ?></b>
            <span class="text-warning"><?= str_repeat('★', $r['rating']) ?></span>
            <small class="text-muted"><?= $r['created_at'] ?></small><br>
            <?= e($r['comment']) ?>
        </div>
    <?php endforeach; ?>
</div>

<?php if ($related): ?>
    <h4 class="fw-bold mt-5 mb-3">Có thể bạn thích</h4>
    <div class="row"><?php foreach ($related as $r) echo card($r); ?></div>
<?php endif; ?>

<?php include 'includes/footer.php'; ?>