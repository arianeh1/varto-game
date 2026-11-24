<?php
require 'auth-check.php';
require '../config.php';
require_once '../shop-helpers.php';

// خوانده/خوانده‌نشده کردن و حذف پیام‌های «تماس با ما» (فقط با POST و توکن CSRF)
ensure_security_tables($pdo);

$redirect = safe_return('messages.php');
require_post_with_csrf($redirect);

$id = post_id();
$do = $_POST['do'] ?? '';

if ($id > 0 && is_string($do) && in_array($do, ['read', 'unread', 'delete'], true)) {
    if ($do === 'delete') {
        $stmt = $pdo->prepare("DELETE FROM contact_messages WHERE id = ?");
        $stmt->execute([$id]);

        flash_set('success', 'پیام حذف شد.');
    } else {
        $stmt = $pdo->prepare("UPDATE contact_messages SET is_read = ? WHERE id = ?");
        $stmt->execute([$do === 'read' ? 1 : 0, $id]);
    }
}

header('Location: ' . $redirect);
exit;
