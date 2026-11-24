<?php
require 'auth-check.php';
require '../config.php';
require_once '../shop-helpers.php';
require_once '../discount-helpers.php';

// فعال/غیرفعال کردن و حذف کد تخفیف (فقط با POST و توکن CSRF)
ensure_discount_schema($pdo);

$redirect = 'discounts.php';
require_post_with_csrf($redirect);

$id = post_id();
$do = $_POST['do'] ?? '';

if ($id > 0 && is_string($do) && in_array($do, ['toggle', 'delete'], true)) {
    if ($do === 'delete') {
        // سفارش‌های قبلی خود کد رو (به‌صورت متن) نگه می‌دارن؛ حذف کد به اون‌ها آسیبی نمی‌زنه
        $stmt = $pdo->prepare('DELETE FROM discount_codes WHERE id = ?');
        $stmt->execute([$id]);
        flash_set('success', 'کد تخفیف حذف شد.');
    } else {
        $stmt = $pdo->prepare('UPDATE discount_codes SET is_active = 1 - is_active WHERE id = ?');
        $stmt->execute([$id]);
        flash_set('success', 'وضعیت کد تخفیف عوض شد.');
    }
}

header('Location: ' . $redirect);
exit;
