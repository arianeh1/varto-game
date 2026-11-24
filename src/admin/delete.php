<?php
require 'auth-check.php';
require '../config.php';
require_once '../variants.php';
require 'upload-helper.php';

ensure_color_schema($pdo);

// حذف محصول: فقط با POST و توکن CSRF (از دکمه‌ی «حذف» توی لیست محصولات)
// فایل عکس‌های محصول (عکس اصلی + گالری) هم از پوشه‌ی images پاک می‌شه
$redirect = safe_return('index.php');
require_post_with_csrf($redirect);

$id = post_id();

if ($id > 0) {
    $stmt = $pdo->prepare("SELECT name, image FROM products WHERE id = ?");
    $stmt->execute([$id]);
    $product = $stmt->fetch();

    // محصولی که توی سفارش‌ها استفاده شده رو نمی‌شه حذف کرد (تاریخچه‌ی سفارش‌ها به اون وصله)
    $stmt = $pdo->prepare("SELECT COUNT(DISTINCT order_id) FROM order_items WHERE product_id = ?");
    $stmt->execute([$id]);
    $orders_count = (int) $stmt->fetchColumn();

    if (!$product) {
        flash_set('error', 'این محصول پیدا نشد (شاید قبلاً حذف شده).');
    } elseif ($orders_count > 0) {
        flash_set('error', 'محصول «' . $product['name'] . '» توی ' . $orders_count . ' سفارش ثبت‌شده استفاده شده، برای همین نمی‌شه حذفش کرد. اگه نمی‌خوای فروخته بشه، موجودیش رو صفر کن.');
    } else {
        // مسیر همه‌ی عکس‌های محصول رو قبل از حذف ردیف‌ها نگه می‌داریم
        $stmt = $pdo->prepare("SELECT image FROM product_images WHERE product_id = ?");
        $stmt->execute([$id]);
        $paths = array_unique(array_merge([$product['image']], $stmt->fetchAll(PDO::FETCH_COLUMN)));

        try {
            $pdo->beginTransaction();

            // عکس‌های محصول (گالری و عکس‌های همه‌ی رنگ‌ها) و بعد خود رنگ‌ها
            $stmt = $pdo->prepare("DELETE FROM product_images WHERE product_id = ?");
            $stmt->execute([$id]);

            $stmt = $pdo->prepare("DELETE FROM product_colors WHERE product_id = ?");
            $stmt->execute([$id]);

            $stmt = $pdo->prepare("DELETE FROM products WHERE id = ?");
            $stmt->execute([$id]);

            $pdo->commit();
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            // کد 23000 یعنی یه Foreign Key جلوی حذف رو گرفته (مثلاً سفارشی که همین الان ثبت شد)
            flash_set('error', $e->getCode() === '23000'
                ? 'این محصول توی سفارش‌ها استفاده شده و نمی‌شه حذفش کرد.'
                : 'حذف این محصول با خطا مواجه شد.');
            header('Location: ' . $redirect);
            exit;
        }

        // فقط بعد از اینکه حذف از دیتابیس موفق بود، فایل‌ها پاک می‌شن
        $deleted_files = 0;

        foreach ($paths as $path) {
            if (delete_image_file($pdo, (string) $path)) {
                $deleted_files++;
            }
        }

        $message = 'محصول «' . $product['name'] . '» حذف شد.';

        if ($deleted_files > 0) {
            $message .= ' (' . $deleted_files . ' فایل عکس هم از پوشه‌ی images پاک شد.)';
        }

        flash_set('success', $message);
    }
}

header('Location: ' . $redirect);
exit;
