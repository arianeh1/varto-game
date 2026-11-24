<?php
require 'config.php';
require_once 'shop-helpers.php';
require_once 'categories.php';
require_once __DIR__ . '/seo-helpers.php';

$site_info = require __DIR__ . '/site-info.php';

// دسته‌بندی‌های فروشگاه (از دیتابیس). اگه فقط یک دسته‌ی اصلی بود (مثلاً «قطعات کامپیوتر»)، زیرمجموعه‌هاش نشون داده می‌شن
$main_categories = category_tree($pdo);

if (count($main_categories) === 1 && !empty($main_categories[0]['children'])) {
    $main_categories = $main_categories[0]['children'];
}

// داده‌ی ساختاریافته‌ی فروشگاه برای موتورهای جستجو
$about_jsonld = [
    '@context' => 'https://schema.org',
    '@type' => 'Store',
    'name' => $site_info['name'],
    'url' => seo_abs(),
    'telephone' => $site_info['phone'],
    'email' => $site_info['email'],
    'address' => ['@type' => 'PostalAddress', 'addressLocality' => $site_info['city'], 'addressCountry' => 'IR'],
    'sameAs' => [$site_info['instagram'], $site_info['telegram']],
];
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?= seo_head([
        'title' => 'درباره ما - Varto Game',
        'description' => 'آشنایی با فروشگاه اینترنتی Varto Game؛ فروشگاه قطعات کامپیوتر و لوازم گیمینگ در ' . $site_info['city'] . '. دسته‌بندی‌ها، نحوه‌ی خرید و راه‌های ارتباط با ما.',
        'canonical' => 'about.php',
        'jsonld' => $about_jsonld,
    ]) ?>

    <link rel="stylesheet" href="style.css">
</head>

<body class="shop-page">

    <!-- Header -->
    <?php include 'header.php'; ?>

    <main>

        <!-- معرفی -->
        <section class="about-hero">
            <p class="about-eyebrow">درباره‌ی Varto Game</p>
            <h1>فروشگاه تخصصی قطعات کامپیوتر و لوازم گیمینگ</h1>
            <p class="about-lead">
                وارتو گیم از <?= htmlspecialchars($site_info['city']) ?> به گیمرها و کاربران کامپیوتر کمک می‌کنه برای ساخت یا
                ارتقای سیستم، قطعه‌ی مناسب رو با قیمت منصفانه پیدا کنن. هدف ما اینه که خریدت ساده باشه
                و قبل از پرداخت دقیقاً بدونی چی می‌خری.
            </p>
        </section>

        <!-- چرا Varto Game -->
        <section class="about-values">

            <h2 class="section-title">چرا Varto Game</h2>

            <div class="values-grid">

                <div class="value-card">
                    <span class="value-icon">&#127919;</span>
                    <h3>انتخاب دقیق محصول</h3>
                    <p>محصول‌ها رو بر اساس کیفیت و ارزش خرید انتخاب می‌کنیم، نه فقط بر اساس برند یا قیمت.</p>
                </div>

                <div class="value-card">
                    <span class="value-icon">&#128203;</span>
                    <h3>مشخصات شفاف</h3>
                    <p>مشخصات، قیمت و موجودی هر محصول توی صفحه‌ی خودش نوشته شده تا با اطمینان انتخاب کنی.</p>
                </div>

                <div class="value-card">
                    <span class="value-icon">&#128172;</span>
                    <h3>مشاوره قبل از خرید</h3>
                    <p>برای ساخت یا ارتقای سیستم مطمئن نیستی؟ از تلگرام، واتساپ یا اینستاگرام بپرس تا راهنمایی کنیم.</p>
                </div>

                <div class="value-card">
                    <span class="value-icon">&#128722;</span>
                    <h3>خرید ساده</h3>
                    <p>سبد خرید، کد تخفیف، لیست علاقه‌مندی‌ها و پیگیری سفارش، همه توی یک حساب کاربری.</p>
                </div>

            </div>

        </section>

        <!-- نحوه‌ی خرید -->
        <section class="about-steps-wrap">

            <h2 class="section-title">خرید از ما چطوریه؟</h2>

            <ol class="about-steps">
                <li>
                    <span class="step-number">۱</span>
                    <h3>محصولت رو پیدا کن</h3>
                    <p>از دسته‌بندی‌ها یا جستجو، محصول مورد نظرت رو انتخاب کن و مشخصاتش رو ببین.</p>
                </li>
                <li>
                    <span class="step-number">۲</span>
                    <h3>سفارشت رو ثبت کن</h3>
                    <p>محصول رو به سبد اضافه کن، کد تخفیف (اگه داری) رو بزن و اطلاعات تحویل رو وارد کن.</p>
                </li>
                <li>
                    <span class="step-number">۳</span>
                    <h3>سفارشت رو پیگیری کن</h3>
                    <p>هر وقت خواستی وضعیت سفارشت رو از بخش «سفارش‌های من» توی حساب کاربریت ببین.</p>
                </li>
            </ol>

        </section>

        <!-- دسته‌بندی‌ها -->
        <?php if ($main_categories): ?>
            <section class="about-categories">
                <h2 class="section-title">دسته‌بندی‌های فروشگاه</h2>

                <div class="about-category-list">
                    <?php foreach ($main_categories as $category): ?>
                        <a href="products.php?category=<?= rawurlencode($category['slug']) ?>"><?= htmlspecialchars($category['name']) ?></a>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>

        <!-- ارتباط با ما -->
        <section class="about-contact">

            <h2 class="section-title">با ما در ارتباط باش</h2>

            <ul class="about-contact-list">
                <li>
                    <strong>تلفن</strong>
                    <a href="tel:<?= htmlspecialchars($site_info['phone']) ?>"><?= htmlspecialchars($site_info['phone_display']) ?></a>
                </li>
                <li>
                    <strong>ایمیل</strong>
                    <a href="mailto:<?= htmlspecialchars($site_info['email']) ?>"><?= htmlspecialchars($site_info['email']) ?></a>
                </li>
                <li>
                    <strong>آدرس</strong>
                    <span><?= htmlspecialchars($site_info['address']) ?></span>
                </li>
                <li>
                    <strong>ساعات پاسخگویی</strong>
                    <span><?= htmlspecialchars($site_info['hours']) ?></span>
                </li>
            </ul>

            <div class="about-social">
                <a href="<?= htmlspecialchars($site_info['telegram']) ?>" target="_blank" rel="noopener">تلگرام</a>
                <a href="<?= htmlspecialchars($site_info['whatsapp']) ?>" target="_blank" rel="noopener">واتساپ</a>
                <a href="<?= htmlspecialchars($site_info['instagram']) ?>" target="_blank" rel="noopener">اینستاگرام</a>
            </div>

        </section>

        <!-- دعوت به اقدام -->
        <section class="about-cta">
            <h2>برای انتخاب قطعه‌ی مناسب کمک می‌خوای؟</h2>
            <p>قبل از خرید از ما بپرس؛ تا جایی که بتونیم راهنمایی می‌کنیم.</p>
            <div class="about-cta-actions">
                <a href="contact.php" class="btn">تماس با ما</a>
                <a href="products.php" class="btn">دیدن محصولات</a>
            </div>
        </section>

    </main>

    <!-- Footer -->
    <?php require 'footer.php'; ?>

</body>

</html>
