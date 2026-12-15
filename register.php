
<?php
require 'config.php';

$title = 'Đăng ký';
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $n = trim($_POST['name'] ?? '');
    $em = trim($_POST['email'] ?? '');
    $pw = $_POST['password'] ?? '';
    $phone = trim($_POST['phone'] ?? '');
    $address = trim($_POST['address'] ?? '');

    if (
        $n === '' ||
        !filter_var($em, FILTER_VALIDATE_EMAIL) ||
        strlen($pw) < 6
    ) {
        $err = 'Thông tin không hợp lệ. Mật khẩu phải có ít nhất 6 ký tự.';
    } elseif (q("SELECT id FROM users WHERE email = ?", [$em])->fetch()) {
        $err = 'Email đã tồn tại.';
    } else {
        q("
            INSERT INTO users(name, email, password, phone, address)
            VALUES (?, ?, ?, ?, ?)
        ", [
            $n,
            $em,
            password_hash($pw, PASSWORD_DEFAULT),
            $phone,
            $address
        ]);

        flash('Đăng ký thành công, hãy đăng nhập.');
        redirect('login.php');
    }
}

include 'includes/header.php';
?>

<style>
.cust-auth-wrap {
    padding: 40px 0 60px;
    background:
        radial-gradient(circle at top right, rgba(249,115,22,.05), transparent 40%),
        radial-gradient(circle at bottom left, rgba(17,24,39,.03), transparent 45%);
}

.cust-auth-card {
    display: grid;
    grid-template-columns: 1.1fr 1fr;
    background: #fff;
    border: 1px solid #e5e7eb;
    border-radius: 24px;
    overflow: hidden;
    box-shadow: 0 25px 60px rgba(15,23,42,.09);
    min-height: 650px;
}

.cust-showcase {
    position: relative;
    padding: 42px 36px;
    color: #fff;
    background:
        linear-gradient(145deg, rgba(17,24,39,.92) 20%, rgba(26,36,54,.85) 60%, rgba(234,88,12,.55) 100%),
        url('https://images.unsplash.com/photo-1542291026-7eec264c27ff?auto=format&fit=crop&w=800&q=80')
        no-repeat center center;
    background-size: cover;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
}

.cust-showcase::before {
    content: "";
    position: absolute;
    inset: 0;
    background: radial-gradient(circle at 80% 80%, rgba(249,115,22,.35), transparent 60%);
    pointer-events: none;
}

.cust-showcase-content,
.cust-showcase-foot {
    position: relative;
    z-index: 2;
}

.cust-tag {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 14px;
    border-radius: 999px;
    font-size: 11.5px;
    font-weight: 700;
    letter-spacing: .8px;
    text-transform: uppercase;
    background: rgba(249,115,22,.25);
    color: #fed7aa;
    border: 1px solid rgba(251,146,60,.45);
    margin-bottom: 22px;
}

.cust-showcase h2 {
    font-size: 28px;
    font-weight: 850;
    line-height: 1.25;
    margin-bottom: 12px;
    letter-spacing: -.5px;
}

.cust-showcase h2 span {
    color: #f97316;
}

.cust-showcase p {
    font-size: 14px;
    color: #cbd5e1;
    line-height: 1.6;
    margin-bottom: 24px;
}

.cust-perks {
    list-style: none;
    padding: 0;
    margin: 0;
    display: grid;
    gap: 12px;
    font-size: 13.5px;
    color: #f1f5f9;
}

.cust-perks li {
    display: flex;
    align-items: center;
    gap: 10px;
    background: rgba(255,255,255,.06);
    padding: 8px 14px;
    border-radius: 12px;
    border: 1px solid rgba(255,255,255,.08);
}

.cust-perks .icon {
    font-size: 15px;
}

.cust-showcase-foot {
    font-size: 12.5px;
    color: #cbd5e1;
    margin-top: 32px;
    background: rgba(0,0,0,.3);
    padding: 10px 12px;
    border-radius: 8px;
    display: inline-block;
}

.cust-form-side {
    padding: 38px 38px;
    display: flex;
    flex-direction: column;
    justify-content: center;
}

.cust-form-side h3 {
    font-size: 24px;
    font-weight: 800;
    color: #111827;
    margin-bottom: 6px;
}

.cust-sub {
    font-size: 13.5px;
    color: #6b7280;
    margin-bottom: 22px;
}

.cust-form-side .form-label {
    font-size: 13px;
    font-weight: 600;
    color: #374151;
    margin-bottom: 6px;
}

.cust-form-side .form-control {
    height: 44px;
    border-radius: 12px;
    border: 1px solid #5f728d;
    font-size: 14px;
    padding: 0 14px;
}

.cust-form-side .form-control:focus {
    border-color: #ea580c;
    box-shadow: 0 0 0 3.5px rgba(234,88,12,.15);
}

.cust-pass-wrap {
    position: relative;
}

.cust-pass-wrap .form-control {
    padding-right: 54px;
}

.cust-toggle-btn {
    position: absolute;
    right: 8px;
    top: 50%;
    transform: translateY(-50%);
    border: none;
    background: transparent;
    color: #6b7280;
    font-size: 12.5px;
    font-weight: 700;
    padding: 4px 8px;
    cursor: pointer;
}

.cust-toggle-btn:hover {
    color: #111827;
}

.btn-cust-login {
    height: 46px;
    border-radius: 12px;
    font-weight: 700;
    font-size: 15px;
    background: #111827;
    border: none;
    transition: all .2s ease;
}

.btn-cust-login:hover {
    background: #ea580c;
    transform: translateY(-1px);
    box-shadow: 0 10px 20px rgba(234,88,12,.25);
}

.cust-bottom-links {
    margin-top: 22px;
    padding-top: 18px;
    border-top: 1px solid #f1f5f9;
    display: flex;
    justify-content: center;
    align-items: center;
    gap: 5px;
    font-size: 13.5px;
    flex-wrap: wrap;
}

.cust-bottom-links a {
    text-decoration: none;
    font-weight: 700;
    color: #ea580c;
    transition: color .15s ease;
}

.cust-bottom-links a:hover {
    color: #c2410c;
}

.cust-password-note {
    font-size: 11.5px;
    color: #94a3b8;
    margin-top: 5px;
}

@media (max-width: 820px) {
    .cust-auth-card {
        grid-template-columns: 1fr;
    }

    .cust-showcase {
        padding: 32px 24px;
        min-height: 280px;
    }

    .cust-form-side {
        padding: 32px 24px;
    }
}

@media (max-width: 480px) {
    .cust-auth-wrap {
        padding: 20px 0 35px;
    }

    .cust-showcase h2 {
        font-size: 24px;
    }

    .cust-form-side h3 {
        font-size: 22px;
    }
}
</style>

<div class="container cust-auth-wrap">
    <div class="row">
        <div class="col-lg-10 mx-auto">

            <div class="cust-auth-card">

                <div class="cust-showcase">

                    <div class="cust-showcase-content">

                        <div class="cust-tag">
                            👟 ShoeShop
                        </div>

                        <h2>
                            Gia nhập thế giới giày
                            <span>chuẩn gu</span>
                        </h2>

                        <p>
                            Tạo tài khoản ngay hôm nay để khám phá những mẫu
                            Sneaker mới nhất và tận hưởng nhiều ưu đãi dành riêng
                            cho thành viên.
                        </p>

                        <ul class="cust-perks">
                            <li>
                                <span class="icon">✨</span>
                                Cập nhật các mẫu Sneaker và size mới nhất
                            </li>

                            <li>
                                <span class="icon">📦</span>
                                Theo dõi và quản lý đơn hàng dễ dàng
                            </li>

                            <li>
                                <span class="icon">🎟️</span>
                                Nhận mã giảm giá và ưu đãi độc quyền
                            </li>
                        </ul>

                    </div>

                    <div class="cust-showcase-foot">
                        ShoeShop - Phong cách của riêng bạn!
                    </div>

                </div>

                <div class="cust-form-side">

                    <h3>Tạo tài khoản</h3>

                    <p class="cust-sub">
                        Đăng ký thành viên để bắt đầu mua sắm.
                    </p>

                    <?php if ($err): ?>
                        <div class="alert alert-danger py-2 px-3 rounded-3 small mb-3">
                            <?= e($err) ?>
                        </div>
                    <?php endif; ?>

                    <form method="post">

                        <div class="mb-3">
                            <label class="form-label">Họ và tên</label>

                            <input
                                class="form-control"
                                type="text"
                                name="name"
                                placeholder="Nhập họ và tên"
                                value="<?= e($_POST['name'] ?? '') ?>"
                                required
                            >
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Email</label>

                            <input
                                class="form-control"
                                type="email"
                                name="email"
                                placeholder="Nhập email của bạn"
                                value="<?= e($_POST['email'] ?? '') ?>"
                                required
                            >
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Mật khẩu</label>

                            <div class="cust-pass-wrap">
                                <input
                                    id="registerPassword"
                                    class="form-control"
                                    type="password"
                                    name="password"
                                    placeholder="Tạo mật khẩu"
                                    minlength="6"
                                    required
                                >

                                <button
                                    type="button"
                                    class="cust-toggle-btn"
                                    id="registerTogglePass"
                                >
                                    Hiện
                                </button>
                            </div>

                            <div class="cust-password-note">
                                Mật khẩu phải có ít nhất 6 ký tự.
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">
                                Số điện thoại
                            </label>

                            <input
                                class="form-control"
                                type="tel"
                                name="phone"
                                placeholder="Nhập số điện thoại"
                                value="<?= e($_POST['phone'] ?? '') ?>"
                            >
                        </div>

                        <div class="mb-3">
                            <label class="form-label">
                                Địa chỉ
                            </label>

                            <input
                                class="form-control"
                                type="text"
                                name="address"
                                placeholder="Nhập địa chỉ của bạn"
                                value="<?= e($_POST['address'] ?? '') ?>"
                            >
                        </div>

                        <button class="btn btn-dark btn-cust-login w-100 mt-1">
                            Đăng ký tài khoản
                        </button>

                    </form>

                    <div class="cust-bottom-links">
                        Đã có tài khoản?
                        <a href="login.php">Đăng nhập ngay</a>
                    </div>

                </div>

            </div>

        </div>
    </div>
</div>

<script>
const registerPw = document.getElementById('registerPassword');
const registerBtn = document.getElementById('registerTogglePass');

if (registerPw && registerBtn) {
    registerBtn.addEventListener('click', () => {
        const hidden = registerPw.type === 'password';

        registerPw.type = hidden ? 'text' : 'password';
        registerBtn.textContent = hidden ? 'Ẩn' : 'Hiện';
    });
}
</script>

<?php include 'includes/footer.php'; ?>
