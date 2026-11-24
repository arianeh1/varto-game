<?php
// صفحه‌ی «پیدا نشد» (404). هم مستقیم (از طریق .htaccess برای آدرس‌های ناموجود) و هم از داخل صفحه‌های دیگه (مثلاً محصول حذف‌شده) استفاده می‌شه
http_response_code(404);

require_once __DIR__ . '/session-start.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/seo-helpers.php';
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?= seo_head(['title' => 'صفحه پیدا نشد - Varto Game', 'noindex' => true]) ?>

    <base href="<?= htmlspecialchars(seo_abs()) ?>">
    <link rel="stylesheet" href="style.css">
</head>

<body class="shop-page">

    <?php require __DIR__ . '/header.php'; ?>

    <main>

        <section class="not-found">
            <p class="not-found-code">۴۰۴</p>
            <h1>صفحه‌ای که دنبالش بودی پیدا نشد</h1>
            <p>ممکنه آدرس اشتباه تایپ شده باشه، یا محصول یا صفحه حذف شده باشه.</p>

            <div class="not-found-actions">
                <a href="index.php" class="btn">بازگشت به صفحه اصلی</a>
                <a href="products.php" class="btn">دیدن محصولات</a>
            </div>
        </section>

    </main>

    <?php require __DIR__ . '/footer.php'; ?>

</body>

</html>
