<?php
// فعال/غیرفعال کردن و حذف بنر (فقط با POST و توکن CSRF)
require 'auth-check.php';
require '../config.php';
require_once __DIR__ . '/../banner-helpers.php';

$redirect = safe_return('banners.php');
require_post_with_csrf($redirect);

$id = post_id();
$action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';

if ($id > 0) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM banners WHERE id = ?");
        $stmt->execute([$id]);
        $banner = $stmt->fetch();
    } catch (PDOException $e) {
        $banner = false;
    }

    if (!$banner) {
        flash_set('error', 'بنر پیدا نشد.');
    } elseif ($action === 'toggle') {
        $new_state = (int) $banner['is_active'] === 1 ? 0 : 1;

        $stmt = $pdo->prepare("UPDATE banners SET is_active = ? WHERE id = ?");
        $stmt->execute([$new_state, $id]);

        flash_set('success', $new_state === 1 ? 'بنر فعال شد.' : 'بنر غیرفعال شد.');
    } elseif ($action === 'delete') {
        $stmt = $pdo->prepare("DELETE FROM banners WHERE id = ?");
        $stmt->execute([$id]);

        // بعد از پاک شدن ردیف، فایل عکسش هم از پوشه‌ی banner-images پاک می‌شه
        banner_delete_file($pdo, $banner['image']);
        banner_cleanup_orphans($pdo);

        flash_set('success', 'بنر حذف شد.');
    }
}

header('Location: ' . $redirect);
exit;
