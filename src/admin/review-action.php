<?php
require 'auth-check.php';
require '../config.php';
require_once '../shop-helpers.php';
require_once '../reviews.php';

// تأیید، مخفی کردن و حذف دیدگاه‌ها (فقط با POST و توکن CSRF)
ensure_review_schema($pdo);

$redirect = safe_return('reviews.php');
require_post_with_csrf($redirect);

$id = post_id();
$do = $_POST['do'] ?? '';

if ($id > 0 && is_string($do) && in_array($do, ['approve', 'hide', 'delete'], true)) {
    if ($do === 'delete') {
        $stmt = $pdo->prepare('DELETE FROM product_reviews WHERE id = ?');
        $stmt->execute([$id]);

        flash_set('success', 'دیدگاه حذف شد.');
    } else {
        $stmt = $pdo->prepare('UPDATE product_reviews SET is_approved = ? WHERE id = ?');
        $stmt->execute([$do === 'approve' ? 1 : 0, $id]);

        flash_set('success', $do === 'approve' ? 'دیدگاه تأیید شد و روی سایت نمایش داده می‌شه.' : 'دیدگاه از سایت مخفی شد.');
    }
}

header('Location: ' . $redirect);
exit;
