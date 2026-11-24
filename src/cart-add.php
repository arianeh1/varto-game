<?php
require_once __DIR__ . '/session-start.php';
require 'config.php';
require_once 'variants.php';
require_once 'shop-helpers.php';

ensure_color_schema($pdo);

$product_id = (int) ($_POST['product_id'] ?? 0);
$color_id = (int) ($_POST['color_id'] ?? 0);
$quantity = (int) ($_POST['quantity'] ?? 1);

if ($quantity < 1) {
    $quantity = 1;
}

// فقط درخواستی که از خود فرم‌های سایت اومده (با توکن درست) قبول می‌شه
if (!shop_csrf_valid()) {
    header('Location: product.php?id=' . $product_id);
    exit;
}

// چک می‌کنیم محصول واقعاً وجود داره
$stmt = $pdo->prepare("SELECT id, stock FROM products WHERE id = ?");
$stmt->execute([$product_id]);
$product = $stmt->fetch();

if ($product) {
    // رنگ‌های این محصول (اگه داشته باشه)
    $stmt = $pdo->prepare("SELECT id, stock FROM product_colors WHERE product_id = ?");
    $stmt->execute([$product_id]);

    $colors = [];
    foreach ($stmt->fetchAll() as $color) {
        $colors[$color['id']] = $color;
    }

    if ($colors) {
        // محصول رنگی: بدون انتخاب رنگ نمی‌شه به سبد اضافه کرد؛ می‌فرستیمش صفحه‌ی محصول تا رنگ رو انتخاب کنه
        if ($color_id <= 0 || !isset($colors[$color_id])) {
            header('Location: product.php?id=' . $product_id . '&choose_color=1');
            exit;
        }

        $stock = (int) $colors[$color_id]['stock'];
    } else {
        $color_id = 0;
        $stock = (int) $product['stock'];
    }

    if ($stock > 0) {
        $key = cart_key($product_id, $color_id);
        $current = $_SESSION['cart'][$key] ?? 0;

        // تعداد توی سبد نمی‌تونه از موجودی انبار (یا موجودی همون رنگ) بیشتر بشه
        $_SESSION['cart'][$key] = min($current + $quantity, $stock);
    }
}

header('Location: cart.php');
exit;
