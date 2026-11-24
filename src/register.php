<?php
if (session_status() === PHP_SESSION_NONE) {
    require_once __DIR__ . '/session-start.php';
require_once __DIR__ . '/seo-helpers.php';
}
require 'config.php';
require_once 'shop-helpers.php';

$error = '';
$name = '';
$email = '';
$phone = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $name = trim((string) ($_POST['name'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $phone = normalize_digits(trim((string) ($_POST['phone'] ?? '')));

    if (!shop_csrf_valid()) {
        $error = 'نشست منقضی شده؛ صفحه رو رفرش کن و دوباره امتحان کن.';
    } elseif ($name === '' || $email === '' || $password === '') {
        $error = 'نام، ایمیل و رمز عبور اجباری هستن.';
    } elseif (mb_strlen($name) > 150) {
        $error = 'نام خیلی طولانیه (حداکثر ۱۵۰ کاراکتر).';
    } elseif ($error = validate_email_address($email)) {
        // پیام خطا توی خود شرط ست شد
    } elseif ($error = validate_password_strength($password)) {
        // پیام خطا توی خود شرط ست شد
    } elseif ($error = validate_phone_number($phone)) {
        // پیام خطا توی خود شرط ست شد
    } else {

        // چک می‌کنیم این ایمیل قبلاً ثبت‌نام نکرده باشه
        $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->execute([$email]);

        if ($stmt->fetch()) {
            $error = 'این ایمیل قبلاً ثبت‌نام شده.';
        } else {
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);

            try {
                $stmt = $pdo->prepare("INSERT INTO users (name, email, password, phone) VALUES (?, ?, ?, ?)");
                $stmt->execute([$name, $email, $hashed_password, $phone]);
            } catch (PDOException $e) {
                // اگه دو نفر همزمان با یه ایمیل ثبت‌نام کنن، ایندکس یکتای ایمیل خطا می‌ده
                $error = $e->getCode() === '23000'
                    ? 'این ایمیل قبلاً ثبت‌نام شده.'
                    : 'ثبت‌نام انجام نشد. دوباره امتحان کن.';
            }

            if ($error === '') {
                // شناسه‌ی نشست بعد از ثبت‌نام عوض می‌شه؛ سبد خرید سر جاش می‌مونه
                session_regenerate_id(true);

                $_SESSION['user_id'] = $pdo->lastInsertId();
                $_SESSION['user_name'] = $name;

                $go = $_SESSION['after_login'] ?? 'index.php';
                unset($_SESSION['after_login']);
                header('Location: ' . $go);
                exit;
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?= seo_head(['title' => 'ثبت‌نام - Varto Game', 'noindex' => true]) ?>
    <link rel="stylesheet" href="style.css">
</head>

<body class="shop-page">

    <?php require 'header.php'; ?>

    <main>

        <div class="admin-login-wrapper">

            <form class="admin-login-form" method="post">

                <?= shop_csrf_field() ?>

                <img src="logo/logo.svg" alt="Varto Game" class="auth-logo" width="204" height="38" style="display:block;align-self:center;height:38px;width:auto;margin:0 auto 22px">

                <h2>ساخت حساب کاربری</h2>

                <?php if ($error): ?>
                    <p class="admin-error"><?= htmlspecialchars($error) ?></p>
                <?php endif; ?>

                <label for="name">نام و نام خانوادگی</label>
                <input type="text" id="name" name="name" value="<?= htmlspecialchars($name) ?>" maxlength="150" required>

                <label for="email">ایمیل</label>
                <input type="email" id="email" name="email" value="<?= htmlspecialchars($email) ?>" maxlength="150" required>

                <label for="phone">شماره تماس (اختیاری)</label>
                <input type="text" id="phone" name="phone" value="<?= htmlspecialchars($phone) ?>" maxlength="20">

                <label for="password">رمز عبور</label>
                <input type="password" id="password" name="password" minlength="8" required>
                <p class="account-hint">حداقل ۸ کاراکتر.</p>

                <button type="submit" class="btn">ثبت‌نام</button>

                <p class="form-note">حساب داری؟ <a href="login.php">وارد شو</a></p>

            </form>

        </div>

    </main>

    <?php require 'footer.php'; ?>

</body>

</html>
