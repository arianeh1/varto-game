<?php
if (session_status() === PHP_SESSION_NONE) {
    require_once __DIR__ . '/session-start.php';
require_once __DIR__ . '/seo-helpers.php';
}
require 'config.php';
require_once 'shop-helpers.php';

$error = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $email = trim((string) ($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';
    $wait_minutes = login_blocked_minutes($pdo, 'user');

    if (!shop_csrf_valid()) {
        $error = 'نشست منقضی شده؛ صفحه رو رفرش کن و دوباره امتحان کن.';
    } elseif ($wait_minutes > 0) {
        // تعداد تلاش‌های ناموفق زیاد بوده؛ موقتاً مسدود
        $error = login_blocked_message($wait_minutes);
    } else {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user && is_string($password) && password_verify($password, $user['password'])) {
            login_clear_failures($pdo, 'user');

            // شناسه‌ی نشست بعد از ورود عوض می‌شه (جلوگیری از session fixation)؛ سبد خرید سر جاش می‌مونه
            session_regenerate_id(true);

            $_SESSION['user_id'] = $user['id'];
            $_SESSION['user_name'] = $user['name'];

            $go = $_SESSION['after_login'] ?? 'index.php';
            unset($_SESSION['after_login']);
            header('Location: ' . $go);
            exit;
        } else {
            login_record_failure($pdo, 'user');
            $error = 'ایمیل یا رمز عبور اشتباه است.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?= seo_head(['title' => 'ورود - Varto Game', 'noindex' => true]) ?>
    <link rel="stylesheet" href="style.css">
</head>

<body class="shop-page">

    <?php require 'header.php'; ?>

    <main>

        <div class="admin-login-wrapper">

            <form class="admin-login-form" method="post">

                <?= shop_csrf_field() ?>

                <img src="logo/logo.svg" alt="Varto Game" class="auth-logo" width="204" height="38" style="display:block;align-self:center;height:38px;width:auto;margin:0 auto 22px">

                <h2>ورود به حساب کاربری</h2>

                <?php if ($error): ?>
                    <p class="admin-error"><?= htmlspecialchars($error) ?></p>
                <?php endif; ?>

                <label for="email">ایمیل</label>
                <input type="email" id="email" name="email" value="<?= htmlspecialchars($email) ?>" required>

                <label for="password">رمز عبور</label>
                <input type="password" id="password" name="password" required>

                <button type="submit" class="btn">ورود</button>

                <p class="form-note">حساب نداری؟ <a href="register.php">ثبت‌نام کن</a></p>

            </form>

        </div>

    </main>

    <?php require 'footer.php'; ?>

</body>

</html>
