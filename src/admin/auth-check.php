<?php
require_once __DIR__ . '/../session-start.php';

require_once __DIR__ . '/helpers.php';

// اگه لاگین نکرده (یا با نسخه‌ی قدیمی پنل وارد شده و شناسه‌ی ادمین نداره)، بفرستش صفحه‌ی ورود
if (empty($_SESSION['is_admin']) || $_SESSION['is_admin'] !== true || empty($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

// هر ۶۰ ثانیه یه بار از دیتابیس چک می‌شه که این حساب هنوز وجود داره و فعاله
// (اگه مدیر اصلی یه ادمین رو غیرفعال یا حذف کنه، حداکثر یک دقیقه بعد از پنل بیرون می‌افته)
if (time() - (int) ($_SESSION['admin_checked_at'] ?? 0) > 60) {
    require_once __DIR__ . '/../config.php';
    require_once __DIR__ . '/admin-accounts.php';

    $auth_admin = null;

    try {
        ensure_admin_schema($pdo);
        $auth_admin = admin_find_by_id($pdo, (int) $_SESSION['admin_id']);
    } catch (PDOException $e) {
        $auth_admin = null;
    }

    if ($auth_admin === null || (int) $auth_admin['is_active'] !== 1) {
        unset($_SESSION['is_admin'], $_SESSION['admin_id'], $_SESSION['admin_username'], $_SESSION['admin_role'], $_SESSION['admin_checked_at']);
        header('Location: login.php');
        exit;
    }

    $_SESSION['admin_username'] = $auth_admin['username'];
    $_SESSION['admin_role'] = $auth_admin['role'];
    $_SESSION['admin_checked_at'] = time();
}
