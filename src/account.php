<?php
if (session_status() === PHP_SESSION_NONE) {
    require_once __DIR__ . '/session-start.php';
require_once __DIR__ . '/seo-helpers.php';
}
require 'config.php';
require_once 'shop-helpers.php';

if (!isset($_SESSION['user_id'])) {
    $_SESSION['after_login'] = 'account.php';
    header('Location: login.php');
    exit;
}

$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$user = $stmt->fetch();

$error = '';
$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $name = trim((string) ($_POST['name'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $phone = normalize_digits(trim((string) ($_POST['phone'] ?? '')));
    $current_password = is_string($_POST['current_password'] ?? null) ? $_POST['current_password'] : '';
    $new_password = is_string($_POST['new_password'] ?? null) ? $_POST['new_password'] : '';

    if (!shop_csrf_valid()) {
        $error = 'نشست منقضی شده؛ صفحه رو رفرش کن و دوباره امتحان کن.';
    } elseif ($name === '' || $email === '') {
        $error = 'نام و ایمیل اجباری هستن.';
    } elseif (mb_strlen($name) > 150) {
        $error = 'نام خیلی طولانیه (حداکثر ۱۵۰ کاراکتر).';
    } elseif ($error = validate_email_address($email)) {
        // پیام خطا توی خود شرط ست شد
    } elseif ($error = validate_phone_number($phone)) {
        // پیام خطا توی خود شرط ست شد
    } elseif ($new_password !== '' && ($error = validate_password_strength($new_password))) {
        // پیام خطا توی خود شرط ست شد
    } else {

        // چک می‌کنیم این ایمیل مال یه کاربر دیگه نباشه
        $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
        $stmt->execute([$email, $user['id']]);

        if ($stmt->fetch()) {
            $error = 'این ایمیل قبلاً توسط یه حساب دیگه استفاده شده.';
        } elseif ($new_password !== '' && !password_verify($current_password, $user['password'])) {
            // برای تغییر رمز، اول باید رمز فعلی درست وارد بشه
            $error = 'برای تغییر رمز عبور، رمز فعلی رو درست وارد کن.';
        } else {

            if ($new_password !== '') {
                $hashed = password_hash($new_password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare("UPDATE users SET name = ?, email = ?, phone = ?, password = ? WHERE id = ?");
                $stmt->execute([$name, $email, $phone, $hashed, $user['id']]);

                // بعد از عوض شدن رمز، شناسه‌ی نشست هم عوض می‌شه
                session_regenerate_id(true);
            } else {
                $stmt = $pdo->prepare("UPDATE users SET name = ?, email = ?, phone = ? WHERE id = ?");
                $stmt->execute([$name, $email, $phone, $user['id']]);
            }

            $_SESSION['user_name'] = $name;
            $success = true;

            // اطلاعات رو دوباره از دیتابیس می‌خونیم تا فرم با مقادیر تازه پر بشه
            $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
            $stmt->execute([$user['id']]);
            $user = $stmt->fetch();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?= seo_head(['title' => 'پنل کاربری - Varto Game', 'noindex' => true]) ?>
    <link rel="stylesheet" href="style.css">
</head>

<body class="shop-page">

    <?php require 'header.php'; ?>

    <main>

        <div class="admin-wrapper">

            <h1>پنل کاربری</h1>

            <?php if ($success): ?>
                <p class="account-success">اطلاعاتت با موفقیت به‌روزرسانی شد.</p>
            <?php endif; ?>

            <?php if ($error): ?>
                <p class="admin-error"><?= htmlspecialchars($error) ?></p>
            <?php endif; ?>

            <form method="post" class="admin-form">

                <?= shop_csrf_field() ?>

                <label for="name">نام و نام خانوادگی</label>
                <input type="text" id="name" name="name" value="<?= htmlspecialchars($user['name']) ?>" required>

                <label for="email">ایمیل</label>
                <input type="email" id="email" name="email" value="<?= htmlspecialchars($user['email']) ?>" required>

                <label for="phone">شماره تماس</label>
                <input type="text" id="phone" name="phone" value="<?= htmlspecialchars($user['phone'] ?? '') ?>" maxlength="20">

                <hr class="account-divider">

                <p class="account-hint">اگه می‌خوای رمز عبورت رو عوض کنی، هر دو فیلد زیر رو پر کن؛ در غیر این صورت خالی بذار.</p>

                <label for="current_password">رمز عبور فعلی</label>
                <input type="password" id="current_password" name="current_password">

                <label for="new_password">رمز عبور جدید</label>
                <input type="password" id="new_password" name="new_password" minlength="8" autocomplete="new-password">

                <button type="submit" class="btn">ذخیره تغییرات</button>

            </form>

            <a href="my-orders.php" class="btn admin-cancel-btn account-link">مشاهده سفارش‌های من</a>

        </div>

    </main>

    <?php require 'footer.php'; ?>

</body>

</html>
