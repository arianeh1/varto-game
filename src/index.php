<?php
// نشست باید قبل از هر خروجی HTML شروع بشه (هدر وضعیت ورود کاربر رو از session می‌خونه)
require_once __DIR__ . '/session-start.php';
require_once __DIR__ . '/seo-helpers.php';
require 'config.php';
require_once 'categories.php';
require_once __DIR__ . '/banner-helpers.php';

// لینک‌های قدیمی دسته‌بندی (index.php?category=...) به صفحه‌ی لیست محصولات می‌رن
if (isset($_GET['category']) && is_string($_GET['category']) && $_GET['category'] !== '') {
    header('Location: products.php?category=' . urlencode($_GET['category']));
    exit;
}

// بنرهای تبلیغاتی فعال (از پنل ادمین)؛ اگه نباشن، چیزی نشون داده نمی‌شه و دسته‌بندی‌ها مستقیم بعد از هدر میان
$home_banners = banners_active($pdo);

// ردیف‌های دست‌چین‌شده‌ی ادمین برای صفحه اصلی (مثل «پرفروش‌ترین‌ها»)
$sections = $pdo->query("SELECT * FROM sections ORDER BY sort_order, id")->fetchAll();

foreach ($sections as &$section) {
    $stmt = $pdo->prepare("
        SELECT products.*, categories.name AS category_name FROM section_products
        JOIN products ON section_products.product_id = products.id
        LEFT JOIN categories ON products.category_id = categories.id
        WHERE section_products.section_id = ?
        ORDER BY section_products.position
        LIMIT 10
    ");
    $stmt->execute([$section['id']]);
    $section['products'] = $stmt->fetchAll();
}
unset($section);

// آیکون هر دسته‌بندی (بر اساس slug)؛ برای دسته‌ی جدید که اینجا نباشه، آیکون default نشون داده می‌شه
$category_icons = [
    'case'        => '<rect x="6" y="2" width="12" height="20" rx="2"/><path d="M9 6h6M9 9h6"/><circle cx="12" cy="17" r="1.5"/>',
    'motherboard' => '<rect x="3" y="3" width="18" height="18" rx="2"/><rect x="6" y="6" width="6" height="6" rx="1"/><path d="M15 6v7M18 6v7M6 16h12"/>',
    'cpu'         => '<rect x="6" y="6" width="12" height="12" rx="2"/><rect x="9.5" y="9.5" width="5" height="5"/><path d="M9 2v3M15 2v3M9 19v3M15 19v3M2 9h3M2 15h3M19 9h3M19 15h3"/>',
    'ram'         => '<rect x="2" y="6" width="20" height="9" rx="1.5"/><path d="M6 9.5v2M10 9.5v2M14 9.5v2M18 9.5v2M5 15v3M9 15v3M13 15v3M17 15v3"/>',
    'gpu'         => '<rect x="2" y="6" width="20" height="11" rx="2"/><circle cx="8" cy="11.5" r="3"/><circle cx="16" cy="11.5" r="3"/><path d="M5 17v2M9 17v2M13 17v2M17 17v2"/>',
    'psu'         => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M13 8l-3 4h4l-3 4"/>',
    'cooling'     => '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="1.5"/><path d="M12 10.5C12 6 14 4 16 4.5M13.5 12C18 12 20 14 19.5 16M12 13.5C12 18 10 20 8 19.5M10.5 12C6 12 4 10 4.5 8"/>',
    'storage'     => '<rect x="3" y="7" width="18" height="10" rx="2"/><path d="M7 11h6M7 14h3"/><circle cx="17" cy="12" r="1"/>',
    'default'     => '<rect x="4" y="4" width="16" height="16" rx="3"/>',
];
?>

<!DOCTYPE html>
<html lang="fa" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?= seo_head(['title' => 'وارتو گیم | Varto Game', 'canonical' => '']) ?>

    <link rel="stylesheet" href="style.css">
</head>

<body class="shop-page">

    <!-- انیمیشن ورود به سایت (یک بار برای هر نشست مرورگر) -->
    <?php require __DIR__ . '/intro.php'; ?>

    <!-- Header -->
    <?php include 'header.php'; ?>

    <!-- Main -->
    <main>

        <?php if (!empty($home_banners)): ?>

            <!-- بنرهای تبلیغاتی (از پنل ادمین) -->
            <section class="home-banners" aria-label="بنرهای تبلیغاتی">
                <div class="banner-slider">

                    <?php foreach ($home_banners as $i => $banner): ?>
                        <?php $banner_has_link = $banner['link_url'] !== ''; ?>

                        <?php if ($banner_has_link): ?>
                            <a class="banner-slide<?= $i === 0 ? ' is-active' : '' ?>" href="<?= htmlspecialchars($banner['link_url']) ?>"<?= banner_link_is_external($banner['link_url']) ? ' target="_blank" rel="noopener noreferrer"' : '' ?>>
                                <img src="<?= htmlspecialchars($banner['image']) ?>" alt="<?= htmlspecialchars($banner['title']) ?>"<?= $i === 0 ? '' : ' loading="lazy"' ?>>
                            </a>
                        <?php else: ?>
                            <div class="banner-slide<?= $i === 0 ? ' is-active' : '' ?>">
                                <img src="<?= htmlspecialchars($banner['image']) ?>" alt="<?= htmlspecialchars($banner['title']) ?>"<?= $i === 0 ? '' : ' loading="lazy"' ?>>
                            </div>
                        <?php endif; ?>

                    <?php endforeach; ?>

                    <?php if (count($home_banners) > 1): ?>
                        <div class="banner-dots">
                            <?php foreach ($home_banners as $i => $banner): ?>
                                <button type="button" class="banner-dot<?= $i === 0 ? ' is-active' : '' ?>" aria-label="بنر <?= $i + 1 ?>"></button>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                </div>
            </section>

        <?php endif; ?>

        <!-- دسته‌بندی‌ها: کاشی‌های آیکون‌دار (فقط دسته‌هایی که توی پنل ادمین «نمایش در صفحه اصلی» دارن) -->
        <section class="category-tiles" aria-label="دسته‌بندی محصولات">
            <?php foreach (category_home_tiles($pdo) as $tile_cat): ?>
                <?php $tile_icon = $category_icons[$tile_cat['slug']] ?? $category_icons['default']; ?>
                <a href="products.php?category=<?= urlencode($tile_cat['slug']) ?>" class="category-tile">
                    <span class="category-tile-icon">
                        <svg viewBox="0 0 24 24" width="30" height="30" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><?= $tile_icon ?></svg>
                    </span>
                    <span class="category-tile-name"><?= htmlspecialchars($tile_cat['name']) ?></span>
                </a>
            <?php endforeach; ?>
        </section>

        <!-- ردیف‌های دست‌چین‌شده‌ی ادمین؛ وقتی یه ردیف به ۱۰ محصول برسه، لینک «مشاهده بیشتر» میاد -->
        <?php foreach ($sections as $section): ?>
            <?php if (!empty($section['products'])): ?>

                <section class="home-section">

                    <h2 class="home-section-title">
                        <span><?= htmlspecialchars($section['title']) ?></span>

                        <?php if (count($section['products']) >= 10): ?>
                            <a href="products.php?section=<?= (int) $section['id'] ?>" class="home-section-more">
                                مشاهده بیشتر
                                <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 6l-6 6 6 6"></path></svg>
                            </a>
                        <?php endif; ?>
                    </h2>

                    <div class="home-section-box">

                        <div class="products-container">

                        <?php foreach ($section['products'] as $product): ?>

                            <?php include 'product-card.php'; ?>

                        <?php endforeach; ?>

                        </div>

                    </div>

                </section>

            <?php endif; ?>
        <?php endforeach; ?>

    </main>

    <!-- Footer -->
    <?php require 'footer.php'; ?>

    <?php if (!empty($home_banners) && count($home_banners) > 1): ?>
    <script>
        // اسلایدر بنرها: اگه بیشتر از یه بنر فعال باشه، هر ۵ ثانیه بنر بعدی میاد
        (function () {
            var slider = document.querySelector('.banner-slider');
            if (!slider) return;

            var slides = slider.querySelectorAll('.banner-slide');
            var dots = slider.querySelectorAll('.banner-dot');
            if (slides.length < 2) return;

            var current = 0;
            var timer = null;

            function show(n) {
                slides[current].classList.remove('is-active');
                dots[current].classList.remove('is-active');

                current = (n + slides.length) % slides.length;

                slides[current].classList.add('is-active');
                dots[current].classList.add('is-active');
            }

            function stop() {
                if (timer) {
                    clearInterval(timer);
                    timer = null;
                }
            }

            function start() {
                stop();
                timer = setInterval(function () { show(current + 1); }, 5000);
            }

            dots.forEach(function (dot, i) {
                dot.addEventListener('click', function () { show(i); start(); });
            });

            // با رفتن موس روی بنر، عوض شدن خودکار می‌ایسته
            slider.addEventListener('mouseenter', stop);
            slider.addEventListener('mouseleave', start);

            // اگه کاربر انیمیشن رو توی سیستمش کم کرده، عوض شدن خودکار نداریم (با نقطه‌ها دستی می‌تونه)
            var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            if (!reduce) start();
        })();
    </script>
    <?php endif; ?>

    <script>
        // اسکرول افقی ردیف‌های صفحه اصلی با کشیدن موس (مثل کاروسل)
        document.querySelectorAll('.home-section-box .products-container').forEach(function (row) {
            let isDown = false;
            let moved = false;
            let startX = 0;
            let scrollStart = 0;

            row.addEventListener('mousedown', function (e) {
                isDown = true;
                moved = false;
                row.classList.add('dragging');
                startX = e.pageX;
                scrollStart = row.scrollLeft;
            });

            row.addEventListener('mouseleave', function () {
                isDown = false;
                row.classList.remove('dragging');
            });

            row.addEventListener('mouseup', function () {
                isDown = false;
                row.classList.remove('dragging');
            });

            row.addEventListener('mousemove', function (e) {
                if (!isDown) return;
                const walk = (e.pageX - startX) * 1.5;
                if (Math.abs(walk) > 5) moved = true;
                e.preventDefault();
                row.scrollLeft = scrollStart - walk;
            });

            // اگه کاربر ردیف رو کشیده، کلیک آخر روی لینک/دکمه‌ی کارت حساب نشه
            row.addEventListener('click', function (e) {
                if (moved) {
                    e.preventDefault();
                    e.stopPropagation();
                    moved = false;
                }
            }, true);
        });
    </script>

</body>

</html>