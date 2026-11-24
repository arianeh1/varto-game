<?php
// تغییر تعداد یه آیتم سبد خرید (کم یا زیاد کردن یکی‌یکی؛ حداکثر تا موجودی انبار)
require_once __DIR__ . '/session-start.php';
require 'config.php';
require_once 'variants.php';
require_once 'shop-helpers.php';

ensure_color_schema($pdo);

$key = $_POST['key'] ?? '';
$action = $_POST['action'] ?? '';

// کلید آیتم: «آیدی محصول» یا «آیدی محصول-آیدی رنگ»
if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && shop_csrf_valid()
    && is_string($key) && preg_match('/^\d+(-\d+)?$/', $key)
    && in_array($action, ['inc', 'dec'], true)
    && isset($_SESSION['cart'][$key])
) {
    // موجودی واقعی همین آیتم رو از دیتابیس می‌گیریم (برای محصول رنگی، موجودی همون رنگ)
    $items = cart_load_items($pdo, [$key => $_SESSION['cart'][$key]]);

    if ($items) {
        $stock = (int) $items[0]['stock'];
        $quantity = (int) $_SESSION['cart'][$key];

        if ($action === 'inc') {
            // بیشتر از موجودی نمی‌شه
            $quantity = $stock > 0 ? min($quantity + 1, $stock) : $quantity;
        } else {
            // کمتر از ۱ نمی‌شه (برای برداشتن آیتم، دکمه‌ی «حذف» هست)
            $quantity = max(1, $quantity - 1);
        }

        $_SESSION['cart'][$key] = $quantity;
    }
}

header('Location: cart.php');
exit;
