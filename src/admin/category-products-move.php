<?php
require 'auth-check.php';
require '../config.php';
require_once '../categories.php';

// انتقال گروهی محصولات به یه دسته‌ی دیگه (فقط با POST و توکن CSRF)
$redirect = safe_return('categories.php');
require_post_with_csrf($redirect);

$raw_ids = $_POST['ids'] ?? [];
$target_id = post_id('category_id');

$ids = [];

if (is_array($raw_ids)) {
    foreach ($raw_ids as $raw_id) {
        if (is_string($raw_id) && ctype_digit($raw_id) && (int) $raw_id > 0) {
            $ids[(int) $raw_id] = true; // کلید بودن، تکراری‌ها رو حذف می‌کنه
        }
    }
}

$ids = array_slice(array_keys($ids), 0, 200);

$target = $target_id > 0 ? category_find_node(category_tree($pdo), $target_id) : null;

if (!$ids) {
    flash_set('error', 'هیچ محصولی انتخاب نشده؛ اول تیک محصولاتی که می‌خوای جابه‌جا بشن رو بزن.');
} elseif ($target === null) {
    flash_set('error', 'دسته‌ی مقصد رو انتخاب کن.');
} else {
    try {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $pdo->prepare("UPDATE products SET category_id = ? WHERE id IN ($placeholders) AND category_id != ?");
        $stmt->execute(array_merge([$target_id], $ids, [$target_id]));

        $moved = $stmt->rowCount();

        if ($moved > 0) {
            flash_set('success', $moved . ' محصول به دسته‌ی «' . $target['name'] . '» منتقل شد.');
        } else {
            flash_set('error', 'محصولات انتخاب‌شده از قبل توی دسته‌ی «' . $target['name'] . '» هستن؛ چیزی تغییر نکرد.');
        }
    } catch (PDOException $e) {
        error_log('product category move error: ' . $e->getMessage());
        flash_set('error', 'جابه‌جایی محصولات با خطا مواجه شد.');
    }
}

header('Location: ' . $redirect);
exit;
