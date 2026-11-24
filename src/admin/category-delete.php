<?php
require 'auth-check.php';
require '../config.php';
require_once '../categories.php';

// حذف دسته‌بندی (فقط با POST و توکن CSRF)
$redirect = safe_return('categories.php');
require_post_with_csrf($redirect);

$id = post_id();

if ($id > 0) {
    $tree = category_tree($pdo, true);
    $node = category_find_node($tree, $id);

    if (!$node) {
        flash_set('error', 'این دسته‌بندی پیدا نشد (شاید قبلاً حذف شده).');
    } elseif ($node['children']) {
        // با حذف والد، زیرشاخه‌ها بی‌والد می‌موندن؛ پس اول باید اون‌ها حذف یا جابه‌جا بشن
        flash_set('error', 'دسته‌ی «' . $node['name'] . '» زیرمجموعه داره. اول زیرمجموعه‌هاش رو حذف یا به دسته‌ی دیگه‌ای منتقل کن.');
    } else {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM products WHERE category_id = ?");
        $stmt->execute([$id]);
        $products_count = (int) $stmt->fetchColumn();

        if ($products_count > 0) {
            flash_set('error', 'توی دسته‌ی «' . $node['name'] . '» ' . $products_count . ' محصول هست. اول محصولات رو به دسته‌ی دیگه‌ای ببر.');
        } else {
            try {
                $stmt = $pdo->prepare("DELETE FROM categories WHERE id = ?");
                $stmt->execute([$id]);

                flash_set('success', 'دسته‌ی «' . $node['name'] . '» حذف شد.');
            } catch (PDOException $e) {
                error_log('category delete error: ' . $e->getMessage());
                flash_set('error', 'حذف دسته‌بندی با خطا مواجه شد.');
            }
        }
    }
}

header('Location: ' . $redirect);
exit;
