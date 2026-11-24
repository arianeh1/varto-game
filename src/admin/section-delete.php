<?php
require 'auth-check.php';
require '../config.php';

$redirect = safe_return('sections.php');
require_post_with_csrf($redirect);

$id = post_id();

if ($id > 0) {
    // section_products با ON DELETE CASCADE خودش پاک می‌شه؛ خود محصولات دست‌نخورده می‌مونن
    $stmt = $pdo->prepare("DELETE FROM sections WHERE id = ?");
    $stmt->execute([$id]);

    flash_set('success', 'ردیف حذف شد (محصولاتش دست‌نخورده موندن).');
}

header('Location: ' . $redirect);
exit;
