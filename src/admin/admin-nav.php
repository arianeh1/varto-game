<?php
// نوار بالای پنل ادمین (ناوبری مشترک بین همه‌ی صفحه‌ها) + پیام‌های flash
// بعد از <body> و بعد از require کردن config.php و auth-check.php include می‌شه
// نکته: این فایل توی محدوده‌ی خود صفحه اجرا می‌شه، پس همه‌ی متغیرهاش پیشوند admin_ یا nav_ دارن
// تا با متغیرهای صفحه (مثل $pages و $page صفحه‌بندی) قاطی نشن

require_once __DIR__ . '/helpers.php';

$admin_current = basename($_SERVER['SCRIPT_NAME']);

// هر لینک: [عنوان، صفحه‌هایی که این لینک رو «فعال» نشون می‌دن]
$admin_links = [
    'dashboard.php' => ['داشبورد', ['dashboard.php']],
    'index.php'     => ['محصولات', ['index.php', 'add.php', 'edit.php', 'orphan-images.php']],
    'orders.php'    => ['سفارش‌ها', ['orders.php', 'order-edit.php']],
    'users.php'     => ['کاربران', ['users.php', 'user-edit.php']],
    'messages.php'  => ['پیام‌ها', ['messages.php']],
    'reviews.php'   => ['دیدگاه‌ها', ['reviews.php']],
    'discounts.php' => ['کدهای تخفیف', ['discounts.php']],
    'categories.php' => ['دسته‌بندی‌ها', ['categories.php', 'category-edit.php']],
    'sections.php'  => ['ردیف‌های صفحه اصلی', ['sections.php', 'section-edit.php', 'section-products.php']],
    'banners.php'   => ['بنرهای تبلیغاتی', ['banners.php', 'banner-edit.php']],
];

// فقط مدیر اصلی بخش «مدیران» رو می‌بینه
if (($_SESSION['admin_role'] ?? '') === 'owner') {
    $admin_links['admins.php'] = ['مدیران', ['admins.php']];
}

// تعداد سفارش‌های در انتظار بررسی، برای نشان قرمز کنار «سفارش‌ها»
$admin_pending_orders = 0;

// تعداد پیام‌های خوانده‌نشده‌ی فرم «تماس با ما»، برای نشان کنار «پیام‌ها»
$admin_unread_messages = 0;

// تعداد دیدگاه‌های منتظر تأیید، برای نشان کنار «دیدگاه‌ها»
$admin_pending_reviews = 0;

if (isset($pdo)) {
    try {
        $admin_pending_orders = (int) $pdo->query("SELECT COUNT(*) FROM orders WHERE status = 'در حال بررسی'")->fetchColumn();
    } catch (PDOException $e) {
        $admin_pending_orders = 0;
    }

    try {
        $admin_unread_messages = (int) $pdo->query("SELECT COUNT(*) FROM contact_messages WHERE is_read = 0")->fetchColumn();
    } catch (PDOException $e) {
        // جدول پیام‌ها تا اولین استفاده از فرم تماس ساخته نمی‌شه
        $admin_unread_messages = 0;
    }

    try {
        $admin_pending_reviews = (int) $pdo->query("SELECT COUNT(*) FROM product_reviews WHERE is_approved = 0")->fetchColumn();
    } catch (PDOException $e) {
        // جدول دیدگاه‌ها تا اولین باز شدن یه صفحه‌ی محصول ساخته نمی‌شه
        $admin_pending_reviews = 0;
    }
}
?>
<header class="admin-nav">
    <div class="admin-nav-inner">

        <a href="dashboard.php" class="admin-brand">
            <img src="../logo/logo-light.svg" alt="Varto Game" class="admin-brand-logo" width="129" height="24">
            <span class="admin-brand-tag">پنل مدیریت</span>
        </a>

        <nav class="admin-nav-links" aria-label="منوی مدیریت">
            <?php foreach ($admin_links as $nav_file => [$nav_label, $nav_pages]): ?>
                <a href="<?= $nav_file ?>" class="admin-nav-link <?= in_array($admin_current, $nav_pages, true) ? 'active' : '' ?>">
                    <?= $nav_label ?>
                    <?php if ($nav_file === 'orders.php' && $admin_pending_orders > 0): ?>
                        <span class="admin-nav-count" title="سفارش در انتظار بررسی"><?= $admin_pending_orders ?></span>
                    <?php endif; ?>
                    <?php if ($nav_file === 'messages.php' && $admin_unread_messages > 0): ?>
                        <span class="admin-nav-count" title="پیام خوانده‌نشده"><?= $admin_unread_messages ?></span>
                    <?php endif; ?>
                    <?php if ($nav_file === 'reviews.php' && $admin_pending_reviews > 0): ?>
                        <span class="admin-nav-count" title="دیدگاه منتظر تأیید"><?= $admin_pending_reviews ?></span>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        </nav>

        <div class="admin-nav-actions">
            <a href="../index.php" target="_blank" rel="noopener" class="admin-nav-link">مشاهده سایت ↗</a>
            <a href="change-password.php" class="admin-nav-link <?= $admin_current === 'change-password.php' ? 'active' : '' ?>" title="<?= htmlspecialchars($_SESSION['admin_username'] ?? '') ?>">رمز من</a>
            <a href="logout.php" class="admin-nav-link admin-nav-logout">خروج</a>
        </div>

    </div>
</header>

<?php if (!empty($_SESSION['flash'])): ?>
    <div class="admin-flash-area">
        <?php flash_render(); ?>
    </div>
<?php endif; ?>

<script>
    // مثل هدر اصلی سایت: هدر پنل با اسکرول از صفحه بیرون می‌ره؛ وقتی کامل رد شد، فقط لینک‌های منو
    // نرم از بالا میاد پایین. با برگشتن به بالای صفحه، هدر کامل دوباره آروم ظاهر می‌شه
    (function () {
        var header = document.querySelector('.admin-nav');
        if (!header) return;

        var fullHeight = header.offsetHeight;
        var compact = false;

        // وقتی هدر fixed می‌شه از جریان صفحه خارج می‌شه؛ این جای خالی از پرش محتوا جلوگیری می‌کنه
        var spacer = document.createElement('div');
        header.insertAdjacentElement('afterend', spacer);

        function measure() {
            if (!compact) fullHeight = header.offsetHeight;
        }

        function update() {
            var y = window.scrollY;

            // رفتن به حالت کوچک: هدر کامل از دید رد شده (۴۰ پیکسل حاشیه تا روی مرز چشمک نزنه)
            if (!compact && y > fullHeight + 40) {
                compact = true;
                spacer.style.height = fullHeight + 'px';
                header.classList.remove('is-returning');
                header.classList.add('is-compact');

            // برگشت به هدر کامل: فقط وقتی صفحه دقیقاً به بالاترین نقطه رسیده
            } else if (compact && y < 2) {
                compact = false;
                spacer.style.height = '0';
                header.classList.remove('is-compact');
                header.classList.add('is-returning');
            }
        }

        // بعد از تموم شدن انیمیشن برگشت، کلاسش برداشته می‌شه تا دفعه‌ی بعد دوباره اجرا بشه
        header.addEventListener('animationend', function (e) {
            if (e.animationName === 'admin-nav-fade-in') header.classList.remove('is-returning');
        });

        var waiting = false;
        window.addEventListener('scroll', function () {
            if (waiting) return;
            waiting = true;
            requestAnimationFrame(function () { waiting = false; update(); });
        }, { passive: true });

        window.addEventListener('resize', function () { measure(); update(); });
        window.addEventListener('load', function () { measure(); update(); });
        update();
    })();
</script>
