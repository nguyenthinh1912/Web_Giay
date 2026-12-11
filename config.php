<?php
ob_start();            // giữ đầu ra trong bộ đệm để redirect()/session luôn chạy được
session_start();

define('BASE', '/Web_Giay');   // tên thư mục đặt trong htdocs

$pdo = new PDO('mysql:host=localhost;dbname=web_giay;charset=utf8mb4', 'root', '', [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

const STATUS = [
    'pending'   => 'Chờ xác nhận',
    'confirmed' => 'Đã xác nhận',
    'shipping'  => 'Đang giao',
    'delivered' => 'Đã giao',
    'cancelled' => 'Đã hủy',
];

const PAY = [
    'cod'    => 'Thanh toán khi nhận hàng (COD)',
    'bank'   => 'Chuyển khoản ngân hàng',
    'online' => 'Thanh toán online (ví/thẻ)',
];

// Phí giao hàng: sửa giá / thời gian tại đây. free_from = 0 nghĩa là không miễn phí
const SHIP = [
    'standard' => ['name' => 'Giao hàng thường', 'time' => '3-5 ngày',       'fee' => 30000, 'free_from' => 1000000],
    'express'  => ['name' => 'Giao hỏa tốc',     'time' => 'trong 24 giờ', 'fee' => 50000, 'free_from' => 0],
];

function ship_fee(string $method, int $subtotal): int
{
    $s = SHIP[$method] ?? SHIP['standard'];
    return ($s['free_from'] && $subtotal >= $s['free_from']) ? 0 : $s['fee'];
}

// Giá đang bán trong SQL: ưu đãi (sale_price) nếu có, ngược lại giá gốc (price)
const EFF = 'COALESCE(NULLIF(p.sale_price, 0), p.price)';


/* ---------- Tiện ích chung ---------- */
function e($s)      { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function money($n)  { return number_format((int)$n, 0, ',', '.') . 'đ'; }
function redirect($u) { header("Location: $u"); exit; }

function q($sql, $p = []) {
    global $pdo;
    $s = $pdo->prepare($sql);
    $s->execute($p);
    return $s;
}

function ensure_schema_columns(): void
{
    if (!empty($_SESSION['web_giay_schema_v2'])) {
        return;
    }

    global $pdo;
    if (!($pdo instanceof PDO)) {
        return;
    }

    try {
        $hasTable = static function (string $table) use ($pdo): bool {
            $st = $pdo->prepare(
                "SELECT COUNT(*) FROM information_schema.TABLES
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?"
            );
            $st->execute([$table]);
            return (int)$st->fetchColumn() > 0;
        };

        $hasCol = static function (string $table, string $col) use ($pdo): bool {
            $st = $pdo->prepare(
                "SELECT COUNT(*) FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?"
            );
            $st->execute([$table, $col]);
            return (int)$st->fetchColumn() > 0;
        };

        if ($hasTable('orders')) {
            foreach ([
                'shipping_method' => "VARCHAR(20) NOT NULL DEFAULT 'standard'",
                'shipping_fee'    => 'INT NOT NULL DEFAULT 0',
                'cancel_reason' => 'VARCHAR(255) NULL DEFAULT NULL',
                'cancelled_by'  => 'VARCHAR(32) NULL DEFAULT NULL',
                'cancelled_at'  => 'DATETIME NULL DEFAULT NULL',
            ] as $col => $def) {
                if (!$hasCol('orders', $col)) {
                    $pdo->exec("ALTER TABLE `orders` ADD COLUMN `{$col}` {$def}");
                }
            }
        }

        if ($hasTable('order_returns')) {
            foreach ([
                'note'       => 'VARCHAR(255) NULL DEFAULT NULL',
                'admin_note' => 'VARCHAR(255) NULL DEFAULT NULL',
            ] as $col => $def) {
                if (!$hasCol('order_returns', $col)) {
                    $pdo->exec("ALTER TABLE `order_returns` ADD COLUMN `{$col}` {$def}");
                }
            }
        }

        $_SESSION['web_giay_schema_v2'] = 1;
    } catch (Throwable $e) {
        error_log('ensure_schema_columns: ' . $e->getMessage());
    }
}

ensure_schema_columns();

function flash($m = null, $t = 'success') {
    if ($m !== null) { $_SESSION['flash'] = [$m, $t]; return; }
    if (isset($_SESSION['flash'])) {
        [$m, $t] = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return "<div class='alert alert-$t'>" . e($m) . "</div>";
    }
    return '';
}

function badge($s) {
    $c = [
        'pending'   => 'warning',
        'confirmed' => 'info',
        'shipping'  => 'primary',
        'delivered' => 'success',
        'cancelled' => 'danger',
    ][$s] ?? 'secondary';
    $label = STATUS[$s] ?? (string)$s;
    return "<span class='badge bg-$c'>" . e($label) . "</span>";
}


/* ---------- Đăng nhập: khách và admin tách riêng ---------- */
function user()  { return $_SESSION['user'] ?? null; }
function admin() { return $_SESSION['admin'] ?? null; }
function require_login() { if (!user())  redirect(BASE . '/login.php'); }
function require_admin() { if (!admin()) redirect(BASE . '/admin/login.php'); }


/* ---------- Ảnh ---------- */
function img($n) {
    if (!$n) return BASE . '/uploads/placeholder.svg';
    return preg_match('#^https?://#', $n) ? e($n) : BASE . '/uploads/' . e($n);
}

// Tải ảnh lên; nếu có thư viện GD thì tự đưa ảnh về khung 800x571 nền trắng
function upload($f) {
    if (empty($f['name']) || ($f['error'] ?? 1) !== 0) return null;
    $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'])) return null;

    if (function_exists('imagecreatefromstring') && $ext != 'gif'
        && ($src = @imagecreatefromstring(file_get_contents($f['tmp_name'])))) {
        $W = 800; $H = 571; $w = imagesx($src); $h = imagesy($src);
        $r = min($W / $w, $H / $h, 1);
        $nw = (int)($w * $r); $nh = (int)($h * $r);
        $dst = imagecreatetruecolor($W, $H);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
        imagecopyresampled($dst, $src, (int)(($W - $nw) / 2), (int)(($H - $nh) / 2), 0, 0, $nw, $nh, $w, $h);
        $n = uniqid() . '.jpg';
        imagejpeg($dst, __DIR__ . '/uploads/' . $n, 88);
        return $n;
    }

    $n = uniqid() . '.' . $ext;
    move_uploaded_file($f['tmp_name'], __DIR__ . '/uploads/' . $n);
    return $n;
}


/* ---------- Slug & giá ---------- */
function slugify($s) {
    $s = mb_strtolower(trim($s), 'UTF-8');
    $map = [
        'a' => 'àáạảãâầấậẩẫăằắặẳẵ', 'e' => 'èéẹẻẽêềếệểễ', 'i' => 'ìíịỉĩ',
        'o' => 'òóọỏõôồốộổỗơờớợởỡ', 'u' => 'ùúụủũưừứựửữ', 'y' => 'ỳýỵỷỹ', 'd' => 'đ',
    ];
    foreach ($map as $to => $chars) $s = preg_replace('/[' . $chars . ']/u', $to, $s);
    $s = trim(preg_replace('/[^a-z0-9]+/', '-', $s), '-');
    return $s ?: 'san-pham';
}

function unique_slug($text, $exceptId = 0) {
    $base = slugify($text); $slug = $base; $i = 2;
    while (q("SELECT id FROM products WHERE slug=? AND id<>?", [$slug, $exceptId])->fetch()) {
        $slug = $base . '-' . $i++;
    }
    return $slug;
}

function purl($p) {   // đường dẫn trang chi tiết sản phẩm
    return BASE . '/product.php?' . (!empty($p['slug']) ? 'slug=' . urlencode($p['slug']) : 'id=' . (int)$p['id']);
}

function on_sale($p)   { return !empty($p['sale_price']) && $p['sale_price'] > 0 && $p['sale_price'] < $p['price']; }
function eff_price($p) { return on_sale($p) ? (int)$p['sale_price'] : (int)$p['price']; }
function sale_pct($p)  { return on_sale($p) ? round(100 - $p['sale_price'] * 100 / $p['price']) : 0; }


/* ---------- Tồn kho ---------- */
// products.quantity = tổng tồn kho của tất cả màu/size (bảng variants)
function sync_qty($pid) {
    q("UPDATE products SET quantity=(SELECT COALESCE(SUM(stock),0) FROM variants WHERE product_id=?) WHERE id=?", [$pid, $pid]);
}

function restore_stock($orderId) {
    foreach (q("SELECT product_id, variant_id, quantity FROM order_items WHERE order_id=?", [$orderId])->fetchAll() as $i) {
        if ($i['variant_id']) q("UPDATE variants SET stock=stock+? WHERE id=?", [$i['quantity'], $i['variant_id']]);
        if ($i['product_id']) sync_qty($i['product_id']);
    }
}


/* ---------- Giỏ hàng lưu trong database (carts + cart_items) ---------- */
function cart_id() {
    if (!user()) return 0;
    $id = q("SELECT id FROM carts WHERE user_id=?", [user()['id']])->fetchColumn();
    if (!$id) {
        q("INSERT INTO carts(user_id) VALUES(?)", [user()['id']]);
        $id = $GLOBALS['pdo']->lastInsertId();
    }
    return (int)$id;
}

function cart_count() {
    if (!user()) return 0;
    return (int)q("SELECT COALESCE(SUM(ci.quantity),0) FROM cart_items ci JOIN carts c ON c.id=ci.cart_id WHERE c.user_id=?", [user()['id']])->fetchColumn();
}

function cart_items() {
    if (!user()) return [];
    $rows = q(
        "SELECT ci.id cid, ci.quantity, v.id vid, v.color, v.size, v.stock,
                p.id pid, p.name, p.slug, p.image, p.price, p.sale_price
         FROM cart_items ci
         JOIN carts c    ON c.id = ci.cart_id
         JOIN products p ON p.id = ci.product_id AND p.status = 1
         LEFT JOIN variants v ON v.id = ci.variant_id
         WHERE c.user_id = ? ORDER BY ci.id", [user()['id']]
    )->fetchAll();
    foreach ($rows as &$r) {
        $r['stock'] = (int)$r['stock'];
        $r['qty']   = max(1, min($r['quantity'], max($r['stock'], 1)));
        $r['unit']  = eff_price($r);
        $r['sub']   = $r['qty'] * $r['unit'];
    }
    return $rows;
}

function coupon_discount($total) {
    $c = $_SESSION['coupon'] ?? null;
    if (!$c) return 0;
    $r = q("SELECT * FROM coupons WHERE code=? AND active=1 AND (expires IS NULL OR expires>=CURDATE()) AND min_order<=?", [$c, $total])->fetch();
    return $r ? (int)($total * $r['discount_percent'] / 100) : 0;
}


/* ---------- Thẻ sản phẩm (dùng ở trang chủ, chi tiết...) ---------- */
function card($r) {
    $pct = sale_pct($r);
    ob_start(); ?>
<div class="col-6 col-md-4 col-lg-3 mb-4">
    <div class="pcard">
        <?php if (isset($r['quantity']) && $r['quantity'] <= 0): ?>
            <span class="badge-sale badge-out">Hết hàng</span>
        <?php elseif ($pct): ?>
            <span class="badge-sale">-<?= $pct ?>%</span>
        <?php endif; ?>
        <?php if (!empty($r['rank'])): ?><span class="rank">#<?= (int)$r['rank'] ?></span><?php endif; ?>
        <div class="pimg"><img src="<?= img($r['image']) ?>" alt="<?= e($r['name']) ?>" loading="lazy"></div>
        <div class="p-3">
            <div class="brand"><?= e($r['brand'] ?? '') ?></div>
            <a class="name" href="<?= purl($r) ?>"><?= e($r['name']) ?></a>
            <span class="price"><?= money(eff_price($r)) ?></span>
            <?php if ($pct): ?><span class="old"><?= money($r['price']) ?></span><?php endif; ?>
            <?php if (isset($r['sold'])): ?><div class="small text-muted mt-1">Đã bán <?= (int)$r['sold'] ?></div><?php endif; ?>
        </div>
    </div>
</div>
<?php return ob_get_clean();
}