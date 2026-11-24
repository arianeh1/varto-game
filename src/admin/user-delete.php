<?php
require 'auth-check.php';
require '../config.php';

$redirect = safe_return('users.php');
require_post_with_csrf($redirect);

$id = post_id();

if ($id > 0) {
    try {
        $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
        $stmt->execute([$id]);
        flash_set('success', 'کاربر حذف شد.');
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') {
            // خطای 23000 یعنی Foreign Key؛ یعنی این کاربر جایی (مثلاً سفارش) استفاده شده
            flash_set('error', 'این کاربر سفارش ثبت‌شده داره، برای همین نمی‌شه حذفش کرد. اگه لازمه، اول از بخش «سفارش‌ها» سفارش‌هاش رو حذف کن.');
        } else {
            flash_set('error', 'حذف این کاربر با خطا مواجه شد.');
        }
    }
}

header('Location: ' . $redirect);
exit;
