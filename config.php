
<?php
ob_start();

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!defined('BASE')) {
    define('BASE', '/Web_Giay');
}

$pdo = new PDO(
    'mysql:host=localhost;dbname=web_giay;charset=utf8mb4',
    'root',
    '',
    [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]
);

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

const EFF = 'COALESCE(NULLIF(p.sale_price, 0), p.price)';


/* TIỆN ÍCH CHUNG */

function e($s)
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function money($n)
{
    return number_format((int)$n, 0, ',', '.') . 'đ';
}

function redirect($u)
{
    header("Location: $u");
    exit;
}

function q($sql, $p = [])
{
    global $pdo;

    $s = $pdo->prepare($sql);
    $s->execute($p);

    return $s;
}


/* KIỂM TRA VÀ BỔ SUNG CỘT DATABASE */

function ensure_schema_columns(): void
{
    if (!empty($_SESSION['web_giay_schema_checked'])) {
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
                 WHERE TABLE_SCHEMA = DATABASE()
                 AND TABLE_NAME = ?"
            );

            $st->execute([$table]);

            return (int)$st->fetchColumn() > 0;
        };

        $hasCol = static function (string $table, string $col) use ($pdo): bool {
            $st = $pdo->prepare(
                "SELECT COUNT(*) FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE()
                 AND TABLE_NAME = ?
                 AND COLUMN_NAME = ?"
            );

            $st->execute([$table, $col]);

            return (int)$st->fetchColumn() > 0;
        };

        if ($hasTable('orders')) {
            $columns = [
                'cancel_reason' => 'VARCHAR(255) NULL DEFAULT NULL',
                'cancelled_by'  => 'VARCHAR(32) NULL DEFAULT NULL',
                'cancelled_at'  => 'DATETIME NULL DEFAULT NULL',
            ];

            foreach ($columns as $col => $def) {
                if (!$hasCol('orders', $col)) {
                    $pdo->exec(
                        "ALTER TABLE `orders` ADD COLUMN `{$col}` {$def}"
                    );
                }
            }
        }

        if ($hasTable('order_returns')) {
            $columns = [
                'note'       => 'VARCHAR(255) NULL DEFAULT NULL',
                'admin_note' => 'VARCHAR(255) NULL DEFAULT NULL',
            ];

            foreach ($columns as $col => $def) {
                if (!$hasCol('order_returns', $col)) {
                    $pdo->exec(
                        "ALTER TABLE `order_returns` ADD COLUMN `{$col}` {$def}"
                    );
                }
            }
        }

        $_SESSION['web_giay_schema_checked'] = 1;

    } catch (Throwable $ex) {
        error_log('ensure_schema_columns: ' . $ex->getMessage());
    }
}

ensure_schema_columns();


/* THÔNG BÁO */

function flash($m = null, $t = 'success')
{
    if ($m !== null) {
        $_SESSION['flash'] = [$m, $t];
        return;
    }

    if (isset($_SESSION['flash'])) {
        [$m, $t] = $_SESSION['flash'];

        unset($_SESSION['flash']);

        return "<div class='alert alert-$t'>" . e($m) . "</div>";
    }

    return '';
}


/* TRẠNG THÁI ĐƠN HÀNG */

function badge($s)
{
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


/* ĐĂNG NHẬP */

function user()
{
    return $_SESSION['user'] ?? null;
}

function admin()
{
    return $_SESSION['admin'] ?? null;
}

function require_login()
{
    if (!user()) {
        redirect(BASE . '/login.php');
    }
}

function require_admin()
{
    if (!admin()) {
        redirect(BASE . '/admin/login.php');
    }
}


/* HÌNH ẢNH */

function img($n)
{
    if (!$n) {
        return BASE . '/uploads/placeholder.svg';
    }

    return preg_match('#^https?://#', $n)
        ? e($n)
        : BASE . '/uploads/' . e($n);
}

function upload($f)
{
    if (empty($f['name']) || ($f['error'] ?? 1) !== 0) {
        return null;
    }

    $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));

    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)) {
        return null;
    }

    if (
        function_exists('imagecreatefromstring')
        && $ext !== 'gif'
        && ($src = @imagecreatefromstring(file_get_contents($f['tmp_name'])))
    ) {
        $W = 800;
        $H = 571;

        $w = imagesx($src);
        $h = imagesy($src);

        $r = min($W / $w, $H / $h, 1);

        $nw = (int)($w * $r);
        $nh = (int)($h * $r);

        $dst = imagecreatetruecolor($W, $H);

        imagefill(
            $dst,
            0,
            0,
            imagecolorallocate($dst, 255, 255, 255)
        );

        imagecopyresampled(
            $dst,
            $src,
            (int)(($W - $nw) / 2),
            (int)(($H - $nh) / 2),
            0,
            0,
            $nw,
            $nh,
            $w,
            $h
        );

        $n = uniqid('', true) . '.jpg';

        imagejpeg($dst, __DIR__ . '/uploads/' . $n, 88);

        imagedestroy($src);
        imagedestroy($dst);

        return $n;
    }

    $n = uniqid('', true) . '.' . $ext;

    if (!move_uploaded_file($f['tmp_name'], __DIR__ . '/uploads/' . $n)) {
        return null;
    }

    return $n;
}


/* SLUG VÀ GIÁ */

function slugify($s)
{
    $s = mb_strtolower(trim($s), 'UTF-8');

    $map = [
        'a' => 'àáạảãâầấậẩẫăằắặẳẵ',
        'e' => 'èéẹẻẽêềếệểễ',
        'i' => 'ìíịỉĩ',
        'o' => 'òóọỏõôồốộổỗơờớợởỡ',
        'u' => 'ùúụủũưừứựửữ',
        'y' => 'ỳýỵỷỹ',
        'd' => 'đ',
    ];

    foreach ($map as $to => $chars) {
        $s = preg_replace('/[' . $chars . ']/u', $to, $s);
    }

    $s = trim(preg_replace('/[^a-z0-9]+/', '-', $s), '-');

    return $s ?: 'san-pham';
}

function unique_slug($text, $exceptId = 0)
{
    $base = slugify($text);
    $slug = $base;
    $i = 2;

    while (
        q(
            "SELECT id FROM products WHERE slug=? AND id<>?",
            [$slug, $exceptId]
        )->fetch()
    ) {
        $slug = $base . '-' . $i++;
    }

    return $slug;
}

function purl($p)
{
    return BASE . '/product.php?' .
        (!empty($p['slug'])
            ? 'slug=' . urlencode($p['slug'])
            : 'id=' . (int)$p['id']);
}

function on_sale($p)
{
    return !empty($p['sale_price'])
        && $p['sale_price'] > 0
        && $p['sale_price'] < $p['price'];
}

function eff_price($p)
{
    return on_sale($p)
        ? (int)$p['sale_price']
        : (int)$p['price'];
}

function sale_pct($p)
{
    return on_sale($p)
        ? round(100 - $p['sale_price'] * 100 / $p['price'])
        : 0;
}


/* TỒN KHO */

function sync_qty($pid)
{
    q(
        "UPDATE products
         SET quantity = (
             SELECT COALESCE(SUM(stock), 0)
             FROM variants
             WHERE product_id = ?
         )
         WHERE id = ?",
        [$pid, $pid]
    );
}

function restore_stock($orderId)
{
    $items = q(
        "SELECT product_id, variant_id, quantity
         FROM order_items
         WHERE order_id = ?",
        [$orderId]
    )->fetchAll();

    foreach ($items as $i) {
        if ($i['variant_id']) {
            q(
                "UPDATE variants SET stock = stock + ? WHERE id = ?",
                [$i['quantity'], $i['variant_id']]
            );
        }

        if ($i['product_id']) {
            sync_qty($i['product_id']);
        }
    }
}


/* GIỎ HÀNG */

function cart_id()
{
    if (!user()) {
        return 0;
    }

    $id = q(
        "SELECT id FROM carts WHERE user_id = ?",
        [user()['id']]
    )->fetchColumn();

    if (!$id) {
        q("INSERT INTO carts(user_id) VALUES(?)", [user()['id']]);

        $id = $GLOBALS['pdo']->lastInsertId();
    }

    return (int)$id;
}

function cart_count()
{
    if (!user()) {
        return 0;
    }

    return (int)q(
        "SELECT COALESCE(SUM(ci.quantity), 0)
         FROM cart_items ci
         JOIN carts c ON c.id = ci.cart_id
         WHERE c.user_id = ?",
        [user()['id']]
    )->fetchColumn();
}

function cart_items()
{
    if (!user()) {
        return [];
    }

    $rows = q(
        "SELECT
            ci.id cid,
            ci.quantity,
            v.id vid,
            v.color,
            v.size,
            v.stock,
            p.id pid,
            p.name,
            p.slug,
            p.image,
            p.price,
            p.sale_price
         FROM cart_items ci
         JOIN carts c ON c.id = ci.cart_id
         JOIN products p ON p.id = ci.product_id AND p.status = 1
         LEFT JOIN variants v ON v.id = ci.variant_id
         WHERE c.user_id = ?
         ORDER BY ci.id",
        [user()['id']]
    )->fetchAll();

    foreach ($rows as &$r) {
        $r['stock'] = (int)$r['stock'];

        $r['qty'] = max(
            1,
            min($r['quantity'], max($r['stock'], 1))
        );

        $r['unit'] = eff_price($r);
        $r['sub'] = $r['qty'] * $r['unit'];
    }

    unset($r);

    return $rows;
}

function coupon_discount($total)
{
    $c = $_SESSION['coupon'] ?? null;

    if (!$c) {
        return 0;
    }

    $r = q(
        "SELECT *
         FROM coupons
         WHERE code = ?
         AND active = 1
         AND (expires IS NULL OR expires >= CURDATE())
         AND min_order <= ?",
        [$c, $total]
    )->fetch();

    return $r
        ? (int)($total * $r['discount_percent'] / 100)
        : 0;
}


/* THẺ SẢN PHẨM */

function card($r)
{
    $pct = sale_pct($r);

    ob_start();
    ?>
    <div class="col-6 col-md-4 col-lg-3 mb-4">
        <div class="pcard">

            <?php if (isset($r['quantity']) && $r['quantity'] <= 0): ?>
                <span class="badge-sale badge-out">Hết hàng</span>
            <?php elseif ($pct): ?>
                <span class="badge-sale">-<?= $pct ?>%</span>
            <?php endif; ?>

            <?php if (!empty($r['rank'])): ?>
                <span class="rank">#<?= (int)$r['rank'] ?></span>
            <?php endif; ?>

            <div class="pimg">
                <img
                    src="<?= img($r['image']) ?>"
                    alt="<?= e($r['name']) ?>"
                    loading="lazy"
                >
            </div>

            <div class="p-3">
                <div class="brand"><?= e($r['brand'] ?? '') ?></div>

                <a class="name" href="<?= purl($r) ?>">
                    <?= e($r['name']) ?>
                </a>

                <span class="price"><?= money(eff_price($r)) ?></span>

                <?php if ($pct): ?>
                    <span class="old"><?= money($r['price']) ?></span>
                <?php endif; ?>

                <?php if (isset($r['sold'])): ?>
                    <div class="small text-muted mt-1">
                        Đã bán <?= (int)$r['sold'] ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php

    return ob_get_clean();
}


/* CẤU HÌNH EMAIL */

if (!defined('MAIL_HOST')) {
    define('MAIL_HOST', getenv('MAIL_HOST') ?: 'smtp.gmail.com');
}

if (!defined('MAIL_PORT')) {
    define('MAIL_PORT', (int)(getenv('MAIL_PORT') ?: 587));
}

if (!defined('MAIL_USERNAME')) {
    define('MAIL_USERNAME', getenv('MAIL_USERNAME') ?: '');
}

if (!defined('MAIL_PASSWORD')) {
    define('MAIL_PASSWORD', getenv('MAIL_PASSWORD') ?: '');
}

if (!defined('MAIL_FROM_EMAIL')) {
    define('MAIL_FROM_EMAIL', getenv('MAIL_FROM_EMAIL') ?: MAIL_USERNAME);
}

if (!defined('MAIL_FROM_NAME')) {
    define('MAIL_FROM_NAME', getenv('MAIL_FROM_NAME') ?: 'ShoeShop');
}


/* GỬI EMAIL */

function send_mail($to, $subject, $html, $recipientName = ''): bool
{
    try {
        $autoload = __DIR__ . '/vendor/autoload.php';

        if (!is_file($autoload)) {
            error_log(
                'ShoeShop mail: Không tìm thấy vendor/autoload.php.'
            );

            return false;
        }

        require_once $autoload;

        if (!class_exists(\PHPMailer\PHPMailer\PHPMailer::class)) {
            error_log('ShoeShop mail: PHPMailer chưa được cài đặt.');
            return false;
        }

        if (
            !filter_var($to, FILTER_VALIDATE_EMAIL)
            || !filter_var(MAIL_FROM_EMAIL, FILTER_VALIDATE_EMAIL)
            || MAIL_USERNAME === ''
            || MAIL_PASSWORD === ''
        ) {
            error_log('ShoeShop mail: Thiếu hoặc sai cấu hình Gmail SMTP.');
            return false;
        }

        $mail = new \PHPMailer\PHPMailer\PHPMailer(true);

        $mail->isSMTP();
        $mail->Host = MAIL_HOST;
        $mail->SMTPAuth = true;
        $mail->Username = MAIL_USERNAME;
        $mail->Password = MAIL_PASSWORD;
        $mail->SMTPSecure =
            \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port = MAIL_PORT;

        $mail->CharSet = 'UTF-8';

        $mail->setFrom(MAIL_FROM_EMAIL, MAIL_FROM_NAME);
        $mail->addAddress($to, $recipientName);

        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body = $html;

        $mail->AltBody = trim(
            strip_tags(
                str_replace(
                    ['<br>', '<br/>', '<br />', '</p>'],
                    "\n",
                    $html
                )
            )
        );

        return $mail->send();

    } catch (\Throwable $ex) {
        error_log('ShoeShop mail error: ' . $ex->getMessage());

        return false;
    }
}


/* EMAIL XÁC NHẬN ĐƠN HÀNG */

function mail_order_placed($order, $items, $email, $name): bool
{
    $rows = '';

    foreach ($items as $item) {
        $rows .= '<tr>'
            . '<td style="padding:9px;border:1px solid #e5e7eb">'
            . e($item['name'] ?? '') . '</td>'

            . '<td style="padding:9px;border:1px solid #e5e7eb">'
            . e($item['color'] ?? '') . '</td>'

            . '<td style="padding:9px;border:1px solid #e5e7eb">'
            . e($item['size'] ?? '') . '</td>'

            . '<td style="padding:9px;border:1px solid #e5e7eb;text-align:center">'
            . (int)($item['qty'] ?? 0) . '</td>'

            . '<td style="padding:9px;border:1px solid #e5e7eb">'
            . money($item['sub'] ?? 0) . '</td>'

            . '</tr>';
    }

    $html = '<div style="font-family:Arial,sans-serif;max-width:680px;margin:auto;color:#111827">'
        . '<div style="background:#111827;color:#fff;padding:20px 24px;font-size:22px;font-weight:bold">ShoeShop</div>'
        . '<div style="padding:24px">'
        . '<h2>Cảm ơn bạn đã mua hàng!</h2>'
        . '<p>Xin chào <strong>' . e($name) . '</strong>, đơn hàng của bạn đã được tiếp nhận.</p>'
        . '<h3>Thông tin đơn hàng #' . (int)$order['id'] . '</h3>'
        . '<p>Người nhận: ' . e($order['receiver_name'])
        . '<br>Số điện thoại: ' . e($order['phone'])
        . '<br>Địa chỉ: ' . e($order['address']) . '</p>'

        . '<table style="width:100%;border-collapse:collapse">'
        . '<thead><tr>'
        . '<th style="padding:9px;border:1px solid #e5e7eb">Sản phẩm</th>'
        . '<th style="padding:9px;border:1px solid #e5e7eb">Màu</th>'
        . '<th style="padding:9px;border:1px solid #e5e7eb">Size</th>'
        . '<th style="padding:9px;border:1px solid #e5e7eb">SL</th>'
        . '<th style="padding:9px;border:1px solid #e5e7eb">Thành tiền</th>'
        . '</tr></thead><tbody>'
        . $rows
        . '</tbody></table>'

        . '<p>Giảm giá: ' . money($order['discount']) . '</p>'
        . '<h2>Tổng thanh toán: ' . money($order['total']) . '</h2>'
        . '<p>Cảm ơn bạn đã tin tưởng ShoeShop!</p>'
        . '</div></div>';

    return send_mail(
        $email,
        'Xác nhận đơn hàng #' . (int)$order['id'],
        $html,
        $name
    );
}


/* EMAIL THÔNG BÁO ĐỔI MẬT KHẨU */

function mail_password_changed($email, $name): bool
{
    $html = '<div style="font-family:Arial,sans-serif;max-width:560px;margin:auto;color:#111827">'
        . '<h2>ShoeShop - Thông báo bảo mật</h2>'
        . '<p>Xin chào <strong>' . e($name) . '</strong>,</p>'
        . '<p>Mật khẩu tài khoản ShoeShop của bạn vừa được thay đổi.</p>'
        . '<p>Nếu bạn không thực hiện thao tác này, hãy liên hệ quản trị viên để kiểm tra tài khoản.</p>'
        . '<p>Trân trọng,<br>ShoeShop</p>'
        . '</div>';

    return send_mail(
        $email,
        'Thông báo thay đổi mật khẩu - ShoeShop',
        $html,
        $name
    );
}
