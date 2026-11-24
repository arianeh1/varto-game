<?php
// صفحه‌ی علاقه‌مندی‌های من (فقط برای کاربر واردشده)
require_once __DIR__ . '/session-start.php';
require_once __DIR__ . '/seo-helpers.php';
require 'config.php';
require_once 'wishlist-helpers.php';

if (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

try {
    ensure_wishlist_schema($pdo);
    $products = get_wishlist_products($pdo, (int) $_SESSION['user_id']);
} catch (PDOException $e) {
    error_log('Favorites load failed: ' . $e->getMessage());
    $products = [];
}

// توی کارت‌های این صفحه، با برداشتن قلب خود کارت هم از صفحه حذف می‌شه
$wish_remove_card = true;
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?= seo_head(['title' => 'علاقه‌مندی‌های من - Varto Game', 'noindex' => true]) ?>
    <link rel="stylesheet" href="style.css">
</head>

<body class="shop-page">

    <?php require 'header.php'; ?>

    <main>

        <div class="admin-wrapper">
            <h1>علاقه‌مندی‌های من</h1>
        </div>

        <section class="products-container">

            <?php foreach ($products as $product): ?>

                <?php include 'product-card.php'; ?>

            <?php endforeach; ?>

            <?php if (empty($products)): ?>
                <p class="search-empty">هنوز محصولی به علاقه‌مندی‌ها اضافه نکردی. روی قلب کنار هر محصول بزن تا اینجا ذخیره بشه. <a href="products.php">دیدن محصولات</a></p>
            <?php endif; ?>

        </section>

    </main>

    <?php require 'footer.php'; ?>

</body>

</html>
