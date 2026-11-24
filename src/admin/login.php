<?php
require_once __DIR__ . '/../session-start.php';
require __DIR__ . '/../config.php';
require_once __DIR__ . '/../shop-helpers.php';
require_once __DIR__ . '/admin-accounts.php';

// اگه قبلاً لاگین کرده، مستقیم بره داشبورد
if (!empty($_SESSION['is_admin']) && $_SESSION['is_admin'] === true && !empty($_SESSION['admin_id'])) {
    header('Location: dashboard.php');
    exit;
}

$error = '';
$entered_username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $entered_username = isset($_POST['username']) && is_string($_POST['username']) ? trim($_POST['username']) : '';
    $entered_password = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';
    $wait_minutes = login_blocked_minutes($pdo, 'admin');

    if (!shop_csrf_valid()) {
        $error = 'نشست منقضی شده؛ صفحه رو رفرش کن و دوباره امتحان کن.';
    } elseif ($wait_minutes > 0) {
        // تعداد تلاش‌های ناموفق زیاد بوده؛ موقتاً مسدود
        $error = login_blocked_message($wait_minutes);
    } else {
        $admin = null;
        $db_ok = true;

        try {
            ensure_admin_schema($pdo);
            $admin = admin_find_by_username($pdo, $entered_username);
        } catch (PDOException $e) {
            $db_ok = false;
            error_log('Admin login DB error: ' . $e->getMessage());
        }

        $password_ok = false;

        if ($admin !== null && (int) $admin['is_active'] === 1) {
            $password_ok = password_verify($entered_password, $admin['password_hash']);
        } else {
            // حتی اگه نام کاربری وجود نداشته باشه یه هش حساب می‌کنیم تا زمان پاسخ فرقی نکنه
            password_hash($entered_password, PASSWORD_DEFAULT);
        }

        if (!$db_ok) {
            $error = 'مشکلی در ارتباط با دیتابیس پیش اومد. کمی بعد دوباره امتحان کن.';
        } elseif ($password_ok) {
            login_clear_failures($pdo, 'admin');

            // اگه الگوریتم هش به‌روز شده باشه، هش همین رمز رو دوباره می‌سازیم
            if (password_needs_rehash($admin['password_hash'], PASSWORD_DEFAULT)) {
                $stmt = $pdo->prepare('UPDATE admins SET password_hash = ? WHERE id = ?');
                $stmt->execute([password_hash($entered_password, PASSWORD_DEFAULT), $admin['id']]);
            }

            $stmt = $pdo->prepare('UPDATE admins SET last_login_at = NOW() WHERE id = ?');
            $stmt->execute([$admin['id']]);

            // شناسه‌ی نشست بعد از ورود عوض می‌شه (جلوگیری از session fixation)
            session_regenerate_id(true);
            $_SESSION['is_admin'] = true;
            $_SESSION['admin_id'] = (int) $admin['id'];
            $_SESSION['admin_username'] = $admin['username'];
            $_SESSION['admin_role'] = $admin['role'];
            $_SESSION['admin_checked_at'] = time();

            header('Location: dashboard.php');
            exit;
        } else {
            login_record_failure($pdo, 'admin');
            $error = 'نام کاربری یا رمز عبور اشتباه است.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ورود ادمین - Varto Game</title>
    <link rel="stylesheet" href="../style.css?v=<?= @filemtime(__DIR__ . '/../style.css') ?>">
</head>

<body class="admin-page">

    <div class="admin-login-wrapper">

        <form class="admin-login-form" method="post">

            <?= shop_csrf_field() ?>

            <img src="../logo/logo.svg" alt="Varto Game" class="auth-logo" width="204" height="38" style="display:block;align-self:center;height:38px;width:auto;margin:0 auto 22px">

            <h2>ورود به پنل مدیریت</h2>

            <?php if ($error): ?>
                <p class="admin-error"><?= htmlspecialchars($error) ?></p>
            <?php endif; ?>

            <label for="username">نام کاربری</label>
            <input type="text" id="username" name="username" value="<?= htmlspecialchars($entered_username) ?>" autocomplete="username" required autofocus>

            <label for="password">رمز عبور</label>
            <input type="password" id="password" name="password" autocomplete="current-password" required>

            <button type="submit" class="btn">ورود</button>

            <p class="form-note"><a href="../index.php">← بازگشت به سایت</a></p>

        </form>

    </div>

</body>

</html>
