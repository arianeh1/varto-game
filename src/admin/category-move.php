<?php
require 'auth-check.php';
require '../config.php';
require_once '../categories.php';

// انتقال چند دسته‌بندی با هم زیر یه دسته‌ی والد (یا تبدیل‌شون به دسته‌ی اصلی)
// فقط با POST و توکن CSRF
$redirect = safe_return('categories.php');
require_post_with_csrf($redirect);

$raw_ids = $_POST['ids'] ?? [];
$raw_parent = $_POST['parent_id'] ?? '';

$ids = [];

if (is_array($raw_ids)) {
    foreach ($raw_ids as $raw_id) {
        if (is_string($raw_id) && ctype_digit($raw_id) && (int) $raw_id > 0) {
            $ids[] = (int) $raw_id;
        }
    }
}

$parent_id = is_string($raw_parent) && ctype_digit($raw_parent) && (int) $raw_parent > 0 ? (int) $raw_parent : null;

if (!$ids) {
    flash_set('error', 'هیچ دسته‌ای انتخاب نشده؛ اول تیک دسته‌هایی که می‌خوای جابه‌جا بشن رو بزن.');
    header('Location: ' . $redirect);
    exit;
}

$moved = 0;
$problems = [];

try {
    foreach ($ids as $id) {
        // بعد از هر جابه‌جایی، درخت دوباره خونده می‌شه (چون ساختار عوض شده)
        $tree = category_tree($pdo, true);
        $node = category_find_node($tree, $id);

        if ($node === null) {
            continue;
        }

        $current_parent = $node['parent_id'] !== null ? (int) $node['parent_id'] : null;

        if ($current_parent === $parent_id) {
            continue; // همین الان همون‌جاست
        }

        $error = category_move_error($tree, $id, $parent_id);

        if ($error !== '') {
            $problems[] = '«' . $node['name'] . '»: ' . $error;
            continue;
        }

        $stmt = $pdo->prepare("UPDATE categories SET parent_id = ? WHERE id = ?");
        $stmt->execute([$parent_id, $id]);
        $moved++;
    }
} catch (PDOException $e) {
    error_log('category move error: ' . $e->getMessage());
    flash_set('error', 'جابه‌جایی دسته‌ها با خطا مواجه شد.');
    header('Location: ' . $redirect);
    exit;
}

if ($moved > 0) {
    $target_name = 'دسته‌ی اصلی';

    if ($parent_id !== null) {
        $target = category_find_node(category_tree($pdo, true), $parent_id);
        $target_name = $target ? 'زیر «' . $target['name'] . '»' : 'والد جدید';
    }

    flash_set('success', $moved . ' دسته‌بندی منتقل شد (' . $target_name . ').');
}

if ($problems) {
    flash_set('error', 'این موارد جابه‌جا نشدن: ' . implode(' | ', $problems));
}

if ($moved === 0 && !$problems) {
    flash_set('error', 'دسته‌های انتخاب‌شده از قبل همون‌جا هستن؛ چیزی تغییر نکرد.');
}

header('Location: ' . $redirect);
exit;
