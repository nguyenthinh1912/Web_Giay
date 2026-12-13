<?php require 'config.php'; $title = 'Đăng nhập'; $err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $u = q("SELECT * FROM users WHERE email=?", [trim($_POST['email'])])->fetch();
    if (!$u || !password_verify($_POST['password'], $u['password'])) $err = 'Sai email hoặc mật khẩu.';
    elseif ($u['role'] !== 'customer') $err = 'Sai email hoặc mật khẩu.'; // tài khoản admin không đăng nhập ở đây
    elseif (!$u['status']) $err = 'Tài khoản đã bị khóa.';
    else { unset($u['password']); $_SESSION['user'] = $u; redirect('index.php'); }
}
include 'includes/header.php';
?>
<style>
  .cust-auth-wrap {
    padding: 40px 0 60px;
    background: radial-gradient(circle at top right, rgba(249, 115, 22, 0.05), transparent 40%),
                radial-gradient(circle at bottom left, rgba(17, 24, 39, 0.03), transparent 45%);
  }
  .cust-auth-card {
    display: grid;
    grid-template-columns: 1.1fr 1fr;
    background: #ffffff;
    border: 1px solid #e5e7eb;
    border-radius: 24px;
    overflow: hidden;
    box-shadow: 0 25px 60px rgba(15, 23, 42, 0.09);
    min-height: 560px;
  }
  .cust-showcase {
    position: relative;
    padding: 42px 36px;
    color: #7f6262;
    /* Ảnh nền giày Sneaker phong cách thể thao, năng động kết hợp overlay màu đậm sang trọng */
    background: linear-gradient(145deg, rgba(17, 24, 39, 0.92) 20%, rgba(26, 36, 54, 0.85) 60%, rgba(234, 88, 12, 0.55) 100%),
                url('https://images.unsplash.com/photo-1542291026-7eec264c27ff?auto=format&fit=crop&w=800&q=80') no-repeat center center;
    background-size: cover;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
  }
  .cust-showcase::before {
    content: "";
    position: absolute;
    inset: 0;
    background: radial-gradient(circle at 80% 80%, rgba(249, 115, 22, 0.35), transparent 60%);
    pointer-events: none;
    z-index: 1;
  }
  .cust-tag {
    position: relative;
    z-index: 2;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 14px;
    border-radius: 999px;
    font-size: 11.5px;
    font-weight: 700;
    letter-spacing: 0.8px;
    text-transform: uppercase;
    background: rgba(249, 115, 22, 0.25);
    color: #fed7aa;
    border: 1px solid rgba(251, 146, 60, 0.45);
    margin-bottom: 22px;
    backdrop-filter: blur(4px);
  }
  .cust-showcase h2 {
    position: relative;
    z-index: 2;
    font-size: 28px;
    font-weight: 850;
    line-height: 1.25;
    margin-bottom: 12px;
    letter-spacing: -0.5px;
  }
  .cust-showcase h2 span {
    color: #f97316;
  }
  .cust-showcase p {
    position: relative;
    z-index: 2;
    font-size: 14px;
    color: #cbd5e1;
    line-height: 1.6;
    margin-bottom: 24px;
  }
  .cust-perks {
    position: relative;
    z-index: 2;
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
    background: rgba(255, 255, 255, 0.06);
    padding: 8px 14px;
    border-radius: 12px;
    border: 1px solid rgba(255, 255, 255, 0.08);
  }
  .cust-perks span.icon {
    font-size: 15px;
  }
  .cust-showcase-foot {
    position: relative;
    z-index: 2;
    font-size: 12.5px;
    color: #cbd5e1;
    margin-top: 32px;
    background: rgba(0, 0, 0, 0.3);
    padding: 8px 12px;
    border-radius: 8px;
    display: inline-block;
  }
  .cust-form-side {
    padding: 44px 38px;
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
    margin-bottom: 24px;
  }
  .cust-form-side .form-label {
    font-size: 13px;
    font-weight: 600;
    color: #374151;
    margin-bottom: 6px;
  }
  .cust-form-side .form-control {
    height: 46px;
    border-radius: 12px;
    border: 1px solid #5f728d;
    font-size: 14px;
    padding: 0 14px;
  }
  .cust-form-side .form-control:focus {
    border-color: #ea580c;
    box-shadow: 0 0 0 3.5px rgba(234, 88, 12, 0.15);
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
    transition: all 0.2s ease;
  }
  .btn-cust-login:hover {
    background: #ea580c;
    transform: translateY(-1px);
    box-shadow: 0 10px 20px rgba(234, 88, 12, 0.25);
  }
  .cust-bottom-links {
    margin-top: 24px;
    padding-top: 18px;
    border-top: 1px solid #f1f5f9;
    display: flex;
    justify-content: space-between;
    align-items: center;
    font-size: 13.5px;
  }
  .cust-bottom-links a {
    text-decoration: none;
    font-weight: 600;
    color: #374151;
    transition: color 0.15s ease;
  }
  .cust-bottom-links a:hover {
    color: #ea580c;
  }
  @media (max-width: 820px) {
    .cust-auth-card {
      grid-template-columns: 1fr;
    }
    .cust-showcase {
      padding: 32px 24px;
      min-height: 260px;
    }
    .cust-form-side {
      padding: 32px 24px;
    }
  }
</style>

<div class="container cust-auth-wrap">
  <div class="row">
    <div class="col-lg-10 mx-auto">
      <div class="cust-auth-card">
        <!-- Cột bên trái: Ảnh Sneaker & Banner thông tin -->
        <div class="cust-showcase">
          <div>
            <div class="cust-tag">👟 ShoeShop</div>
            <h2>Bước vào thế giới giày <span>chuẩn gu</span></h2>
            <p>Đăng nhập để nhận ưu đãi thành viên, lưu sản phẩm yêu thích và theo dõi hành trình đơn hàng.</p>
            
            <ul class="cust-perks">
              <li><span class="icon">✨</span> Cập nhật các mẫu Sneaker & size mới nhất</li>
              <li><span class="icon">📦</span> Quản lý & theo dõi trạng thái đơn hàng 24/7</li>
              <li><span class="icon">🎟️</span> Áp dụng mã giảm giá & quà tặng độc quyền</li>
            </ul>
          </div>
          <div class="cust-showcase-foot">Chưa có tài khoản? Nhấn đăng ký ngay bên cạnh!</div>
        </div>

        <!-- Cột bên phải: Form đăng nhập -->
        <div class="cust-form-side">
          <h3>Đăng nhập</h3>
          <p class="cust-sub">Chào mừng bạn trở lại cửa hàng.</p>

          <?php if ($err): ?>
            <div class="alert alert-danger py-2 px-3 rounded-3 small mb-3"><?= htmlspecialchars($err) ?></div>
          <?php endif; ?>

          <form method="post">
            <div class="mb-3">
              <label class="form-label">Email</label>
              <input
                class="form-control"
                type="email"
                name="email"
                placeholder="Nhập email của bạn"
                value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
                required
              >
            </div>
            <div class="mb-3">
              <label class="form-label">Mật khẩu</label>
              <div class="cust-pass-wrap">
                <input
                  id="custPassword"
                  class="form-control"
                  type="password"
                  name="password"
                  placeholder="Nhập mật khẩu"
                  required
                >
                <button type="button" class="cust-toggle-btn" id="custTogglePass">Hiện</button>
              </div>
            </div>
            <button class="btn btn-dark btn-cust-login w-100 mt-1">Đăng nhập</button>
          </form>

          <div class="cust-bottom-links">
            <a href="forgot.php">Quên mật khẩu?</a>
            <a href="register.php">Đăng ký tài khoản</a>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

<script>
  const custPw = document.getElementById('custPassword');
  const custBtn = document.getElementById('custTogglePass');
  if (custPw && custBtn) {
    custBtn.addEventListener('click', () => {
      const hidden = custPw.type === 'password';
      custPw.type = hidden ? 'text' : 'password';
      custBtn.textContent = hidden ? 'Ẩn' : 'Hiện';
    });
  }
</script>

<?php include 'includes/footer.php'; ?>