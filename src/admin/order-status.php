<?php
require 'auth-check.php';
require '../config.php';
require_once '../variants.php';
require 'order-stock.php';

// ستون color_id توی order_items باید قبل از تراکنش آماده باشه (ساختن ستون، تراکنش رو می‌بنده)
ensure_color_schema($pdo);

$redirect = safe_return('orders.php');
require_post_with_csrf($redirect);

$id = post_id();
$status = $_POST['status'] ?? '';

$allowed_statuses = ['در حال بررسی', 'انجام شد', 'لغو شده'];

if ($id > 0 && is_string($status) && in_array($status, $allowed_statuses, true)) {
    try {
        // تغییر وضعیت و تغییر موجودی انبار یا با هم انجام می‌شن یا هیچ‌کدوم
        $pdo->beginTransaction();

        $stock_note = set_order_status($pdo, $id, $status);

        $pdo->commit();

        flash_set('success', 'وضعیت سفارش شماره ' . $id . ' به «' . $status . '» تغییر کرد.' . $stock_note);
    } catch (PDOException $e) {
        // PDOException زیرمجموعه‌ی RuntimeException هست، پس باید اول گرفته بشه
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        flash_set('error', 'تغییر وضعیت سفارش با خطا مواجه شد.');
    } catch (RuntimeException $e) {
        // پیام‌های خودمون (سفارش پیدا نشد / موجودی کافی نیست)
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        flash_set('error', $e->getMessage());
    }
}

header('Location: ' . $redirect);
exit;
