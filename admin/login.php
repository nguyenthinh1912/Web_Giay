<?php
require '../config.php';

$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    $user = q(
        "SELECT *
         FROM users
         WHERE email = ?
           AND role = 'admin'
           AND status = 1",
        [$email]
    )->fetch();

    if ($user && password_verify($password, $user['password'])) {
        unset($user['password']);
        session_regenerate_id(true);
        $_SESSION['admin'] = $user;
        redirect('index.php');
    } else {
        $err = 'Sai thông tin đăng nhập quản trị.';
    }
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Đăng nhập quản trị — Admin Studio</title>
  <style>
    :root {
      --bg-page: #f8fafc;
      --card-white: #ffffff;
      --soft-tint: #f1f5f9;
      --border-light: #e2e8f0;
      --border-input: #cbd5e1;
      --text-dark: #0f172a;
      --text-body: #334155;
      --text-muted: #64748b;
      --brand-blue: #2563eb;
      --brand-blue-dark: #1d4ed8;
      --brand-accent: #0284c7;
      --danger-bg: #fef2f2;
      --danger-border: #fecaca;
      --danger-text: #b91c1c;
    }

    * {
      box-sizing: border-box;
    }

    body {
      margin: 0;
      min-height: 100vh;
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 24px;
      font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
      color: var(--text-dark);
      background:
        radial-gradient(circle at 12% 15%, rgba(37, 99, 235, 0.08), transparent 42%),
        radial-gradient(circle at 88% 85%, rgba(2, 132, 199, 0.08), transparent 42%),
        var(--bg-page);
    }

    .auth-shell {
      width: 100%;
      max-width: 940px;
      display: grid;
      grid-template-columns: 1.05fr 1fr;
      border-radius: 24px;
      overflow: hidden;
      border: 1px solid var(--border-light);
      background: var(--card-white);
      box-shadow: 0 24px 60px rgba(15, 23, 42, 0.08);
    }

    /* Cột trái: Nền trắng nhẹ trang nhã */
    .brand-panel {
      position: relative;
      padding: 40px 36px;
      background: linear-gradient(160deg, #ffffff 0%, #f8fafc 60%, #eff6ff 100%);
      display: flex;
      flex-direction: column;
      justify-content: space-between;
      border-right: 1px solid var(--border-light);
      overflow: hidden;
    }

    .brand-panel::before {
      content: "";
      position: absolute;
      inset: 0;
      background-image:
        linear-gradient(to right, rgba(15, 23, 42, 0.035) 1px, transparent 1px),
        linear-gradient(to bottom, rgba(15, 23, 42, 0.035) 1px, transparent 1px);
      background-size: 28px 28px;
      pointer-events: none;
    }

    .panel-content {
      position: relative;
      z-index: 1;
    }

    .status-pill {
      display: inline-flex;
      align-items: center;
      gap: 8px;
      padding: 6px 13px;
      border-radius: 999px;
      font-size: 11.5px;
      font-weight: 700;
      letter-spacing: 0.7px;
      text-transform: uppercase;
      color: var(--brand-blue);
      background: #eff6ff;
      border: 1px solid #bfdbfe;
      margin-bottom: 20px;
    }

    .status-dot {
      width: 7px;
      height: 7px;
      border-radius: 50%;
      background: #16a34a;
      box-shadow: 0 0 0 3px rgba(22, 163, 74, 0.18);
    }

    .brand-title {
      margin: 0 0 12px;
      font-size: 29px;
      font-weight: 850;
      line-height: 1.22;
      letter-spacing: -0.5px;
      color: var(--text-dark);
    }

    .brand-title span {
      color: var(--brand-blue);
    }

    .brand-copy {
      margin: 0 0 26px;
      font-size: 14px;
      line-height: 1.6;
      color: var(--text-muted);
    }

    .feature-list {
      list-style: none;
      margin: 0;
      padding: 0;
      display: grid;
      gap: 12px;
    }

    .feature-item {
      display: flex;
      align-items: center;
      gap: 12px;
      padding: 11px 14px;
      border-radius: 14px;
      background: #ffffff;
      border: 1px solid var(--border-light);
      box-shadow: 0 4px 12px rgba(15, 23, 42, 0.03);
      font-size: 13px;
      font-weight: 500;
      color: var(--text-body);
    }

    .feature-icon {
      width: 32px;
      height: 32px;
      border-radius: 9px;
      display: grid;
      place-items: center;
      flex-shrink: 0;
      background: #eff6ff;
      color: var(--brand-blue);
      font-size: 15px;
    }

    .panel-footer-note {
      position: relative;
      z-index: 1;
      margin-top: 28px;
      font-size: 12px;
      color: var(--text-muted);
    }

    /* Cột phải: Form đăng nhập nền trắng */
    .form-panel {
      padding: 40px 36px;
      background: var(--card-white);
      display: flex;
      flex-direction: column;
      justify-content: center;
    }

    .form-header {
      margin-bottom: 24px;
    }

    .form-header h2 {
      margin: 0 0 6px;
      font-size: 24px;
      font-weight: 800;
      color: var(--text-dark);
    }

    .form-header p {
      margin: 0;
      font-size: 13.5px;
      color: var(--text-muted);
    }

    .alert-box {
      display: flex;
      align-items: center;
      gap: 10px;
      padding: 11px 14px;
      border-radius: 12px;
      background: var(--danger-bg);
      border: 1px solid var(--danger-border);
      color: var(--danger-text);
      font-size: 13px;
      font-weight: 500;
      margin-bottom: 18px;
    }

    .field {
      margin-bottom: 16px;
    }

    .field label {
      display: block;
      margin-bottom: 7px;
      font-size: 13px;
      font-weight: 600;
      color: var(--text-body);
    }

    .input-box {
      position: relative;
      display: flex;
      align-items: center;
    }

    .input-icon {
      position: absolute;
      left: 14px;
      color: var(--text-muted);
      display: flex;
      pointer-events: none;
    }

    .input-box input {
      width: 100%;
      height: 46px;
      padding: 0 44px 0 42px;
      border-radius: 12px;
      border: 1px solid var(--border-input);
      background: #ffffff;
      color: var(--text-dark);
      font-size: 14px;
      outline: none;
      transition: border-color 0.2s ease, box-shadow 0.2s ease;
    }

    .input-box input.no-right-pad {
      padding-right: 14px;
    }

    .input-box input::placeholder {
      color: #94a3b8;
    }

    .input-box input:focus {
      border-color: var(--brand-blue);
      box-shadow: 0 0 0 4px rgba(37, 99, 235, 0.12);
    }

    .eye-btn {
      position: absolute;
      right: 8px;
      width: 34px;
      height: 34px;
      border: none;
      border-radius: 8px;
      background: transparent;
      color: var(--text-muted);
      display: grid;
      place-items: center;
      cursor: pointer;
      transition: background 0.15s ease, color 0.15s ease;
    }

    .eye-btn:hover {
      background: var(--soft-tint);
      color: var(--text-dark);
    }

    .btn-submit {
      width: 100%;
      height: 48px;
      margin-top: 8px;
      border: none;
      border-radius: 12px;
      font-size: 15px;
      font-weight: 700;
      color: #ffffff;
      background: linear-gradient(135deg, var(--brand-accent) 0%, var(--brand-blue) 100%);
      box-shadow: 0 12px 24px rgba(37, 99, 235, 0.22);
      cursor: pointer;
      transition: transform 0.15s ease, box-shadow 0.2s ease, background 0.2s ease;
    }

    .btn-submit:hover {
      transform: translateY(-1px);
      background: linear-gradient(135deg, var(--brand-blue) 0%, var(--brand-blue-dark) 100%);
      box-shadow: 0 15px 28px rgba(29, 78, 216, 0.28);
    }

    .btn-submit:active {
      transform: translateY(0);
    }

    .form-footer {
      margin-top: 22px;
      padding-top: 16px;
      border-top: 1px solid var(--border-light);
      display: flex;
      align-items: center;
      justify-content: space-between;
      font-size: 13px;
    }

    .form-footer a {
      color: var(--text-muted);
      text-decoration: none;
      font-weight: 600;
      transition: color 0.15s ease;
    }

    .form-footer a:hover {
      color: var(--brand-blue);
    }

    @media (max-width: 820px) {
      .auth-shell {
        grid-template-columns: 1fr;
        max-width: 460px;
      }
      .brand-panel {
        border-right: none;
        border-bottom: 1px solid var(--border-light);
        padding: 28px 24px;
      }
      .brand-title {
        font-size: 24px;
      }
      .form-panel {
        padding: 30px 24px;
      }
    }
  </style>
</head>
<body>
  <div class="auth-shell">
    <aside class="brand-panel">
      <div class="panel-content">
        <div class="status-pill">
          <span class="status-dot"></span>
          Admin ShoeShop
        </div>

        <h1 class="brand-title">Quản trị cửa hàng <span>ShoeShop</span></h1>
        <p class="brand-copy">
          Kiểm soát toàn bộ mẫu giày, tồn kho size, đơn hàng, mã giảm giá và đánh giá khách hàng trên một bảng điều khiển thống nhất.
        </p>

        <ul class="feature-list">
          <li class="feature-item">
            <span class="feature-icon">👟</span>
            <span>Quản lý sản phẩm, biến thể size &amp; hình ảnh</span>
          </li>
          <li class="feature-item">
            <span class="feature-icon">📦</span>
            <span>Theo dõi &amp; cập nhật trạng thái đơn hàng nhanh</span>
          </li>
          <li class="feature-item">
            <span class="feature-icon">🎟️</span>
            <span>Thiết lập mã ưu đãi, người dùng &amp; phản hồi</span>
          </li>
        </ul>
      </div>

      <div class="panel-footer-note">
        Chỉ tài khoản có quyền quản trị đang hoạt động mới được truy cập.
      </div>
    </aside>

    <section class="form-panel">
      <div class="form-header">
        <h2>Đăng nhập quản trị</h2>
        <p>Nhập thông tin tài khoản admin của bạn để tiếp tục.</p>
      </div>

      <?php if ($err): ?>
        <div class="alert-box">
          <span>⚠️</span>
          <span><?= e($err) ?></span>
        </div>
      <?php endif; ?>

      <form method="post" autocomplete="off">
        <div class="field">
          <label for="email">Email quản trị</label>
          <div class="input-box">
            <span class="input-icon">
              <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <rect x="2" y="4" width="20" height="16" rx="3"></rect>
                <path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"></path>
              </svg>
            </span>
            <input
              id="email"
              type="email"
              name="email"
              class="no-right-pad"
              placeholder="admin@gmail.com"
              value="<?= isset($email) ? e($email) : '' ?>"
              required
            >
          </div>
        </div>

        <div class="field">
          <label for="password">Mật khẩu</label>
          <div class="input-box">
            <span class="input-icon">
              <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <rect x="3" y="11" width="18" height="11" rx="2"></rect>
                <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
              </svg>
            </span>
            <input
              id="password"
              type="password"
              name="password"
              placeholder="Nhập mật khẩu quản trị"
              required
            >
            <button type="button" class="eye-btn" id="togglePass" title="Hiện/Ẩn mật khẩu" aria-label="Hiện hoặc ẩn mật khẩu">
              <svg id="eyeIcon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"></path>
                <circle cx="12" cy="12" r="3"></circle>
              </svg>
            </button>
          </div>
        </div>

        <button type="submit" class="btn-submit">Đăng nhập vào hệ thống</button>
      </form>

      <div class="form-footer">
        <a href="../index.php">← Về trang bán hàng</a>
        <!-- <a href="../login.php">Đăng nhập khách</a> -->
      </div>
    </section>
  </div>

  <script>
    const pwInput = document.getElementById('password');
    const toggleBtn = document.getElementById('togglePass');
    const eyeIcon = document.getElementById('eyeIcon');

    if (pwInput && toggleBtn && eyeIcon) {
      toggleBtn.addEventListener('click', () => {
        const isPass = pwInput.type === 'password';
        pwInput.type = isPass ? 'text' : 'password';
        eyeIcon.innerHTML = isPass
          ? '<path d="M17.94 17.94A10.94 10.94 0 0 1 12 19c-6.5 0-10-7-10-7a18.45 18.45 0 0 1 5.06-5.94"/><path d="M9.9 4.24A9.12 9.12 0 0 1 12 5c6.5 0 10 7 10 7a18.5 18.5 0 0 1-2.16 3.19"/><line x1="1" y1="1" x2="23" y2="23"/>'
          : '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/>';
      });
    }
  </script>
</body>
</html>