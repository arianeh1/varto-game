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

if ($id > 0) {
    // اول آیتم‌های سفارش رو پاک می‌کنیم، بعد خود سفارش رو (به همین ترتیب، وگرنه Foreign Key اجازه نمی‌ده)
    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare("SELECT status FROM orders WHERE id = ? FOR UPDATE");
        $stmt->execute([$id]);
        $status = $stmt->fetchColumn();

        if ($status === false) {
            $pdo->rollBack();
            flash_set('error', 'این سفارش پیدا نشد (شاید قبلاً حذف شده).');
        } else {
            // سفارشِ «در حال بررسی» هنوز تحویل داده نشده؛ با حذفش موجودی کالاها به انبار برمی‌گرده.
            // سفارش «لغو شده» موجودیش قبلاً برگشته، و سفارش «انجام شده» کالاش تحویل داده شده.
            $skipped = [];
            $restocked = false;

            if ($status === 'در حال بررسی') {
                $skipped = change_order_stock($pdo, $id, 'restore');
                $restocked = true;
            }

            $stmt = $pdo->prepare("DELETE FROM order_items WHERE order_id = ?");
            $stmt->execute([$id]);

            $stmt = $pdo->prepare("DELETE FROM orders WHERE id = ?");
            $stmt->execute([$id]);

            $pdo->commit();

            $message = 'سفارش شماره ' . $id . ' حذف شد.';

            if ($restocked) {
                $message .= ' موجودی کالاهاش به انبار برگشت.';
            }

            if ($skipped) {
                $message .= ' (برای این اقلام خودکار انجام نشد، دستی موجودیشون رو بررسی کن: ' . implode('، ', $skipped) . ')';
            }

            flash_set('success', $message);
        }
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        flash_set('error', 'حذف سفارش با خطا مواجه شد.');
    }
}

header('Location: ' . $redirect);
exit;
