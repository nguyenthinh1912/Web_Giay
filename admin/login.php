<?php
require '../config.php';

$err = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {

    $email = trim($_POST['email']);
    $password = $_POST['password'];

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

    <title>Đăng nhập quản trị</title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

</head>

<body class="bg-light">

    <div class="container">

        <div class="row justify-content-center">

            <div class="col-md-5 col-lg-4">

                <div class="card shadow-sm mt-5">

                    <div class="card-body p-4">

                        <h4 class="text-center mb-4">
                            Đăng nhập quản trị
                        </h4>

                        <?php if ($err): ?>

                            <div class="alert alert-danger">
                                <?= e($err) ?>
                            </div>

                        <?php endif; ?>

                        <form method="post">

                            <div class="mb-3">

                                <label class="form-label">
                                    Email
                                </label>

                                <input
                                    type="email"
                                    name="email"
                                    class="form-control"
                                    placeholder="Nhập email"
                                    required
                                >

                            </div>

                            <div class="mb-4">

                                <label class="form-label">
                                    Mật khẩu
                                </label>

                                <input
                                    type="password"
                                    name="password"
                                    class="form-control"
                                    placeholder="Nhập mật khẩu"
                                    required
                                >

                            </div>

                            <button
                                type="submit"
                                class="btn btn-dark w-100"
                            >
                                Đăng nhập
                            </button>

                        </form>

                    </div>

                </div>

            </div>

        </div>

    </div>

</body>

</html>
