<?php
if (session_status() === PHP_SESSION_NONE) {
    require_once __DIR__ . '/session-start.php';
}

// هدر روی همه‌ی صفحه‌ها (حتی about و contact) استفاده می‌شه، پس خودش اتصال دیتابیس رو می‌گیره
// (require_once یعنی اگه خود صفحه قبلاً config.php رو لود کرده بود، دوباره لود نمی‌شه)
require_once __DIR__ . '/config.php';

// درخت دسته‌بندی‌ها (دسته‌ها و زیرشاخه‌ها) برای منوی بزرگ هدر
require_once __DIR__ . '/categories.php';
$header_tree = category_tree($pdo);
$header_selected = isset($_GET['category']) && is_string($_GET['category']) ? $_GET['category'] : '';

// علاقه‌مندی‌های کاربر (برای قلب‌های کارت محصول‌ها و عدد کنار آیکون قلب)
require_once __DIR__ . '/wishlist-helpers.php';
$wishlist_ids = [];

if (isset($_SESSION['user_id'])) {
    try {
        $wishlist_ids = wishlist_ids($pdo, (int) $_SESSION['user_id']);
    } catch (PDOException $e) {
        // جدول هنوز ساخته نشده؛ می‌سازیمش (دفعه‌ی بعد لیست درست خونده می‌شه)
        try {
            ensure_wishlist_schema($pdo);
        } catch (PDOException $e2) {
            error_log('Wishlist table could not be created: ' . $e2->getMessage());
        }
    }
}

// پنلی که موقع باز شدن منو نشون داده می‌شه: اولین دسته‌ی اصلی که زیرمجموعه داره
$header_active_index = 0;

foreach ($header_tree as $i => $root) {
    if ($root['children']) {
        $header_active_index = $i;
        break;
    }
}
?>

<header class="header">

    <!-- ردیف بالا: لوگو + جستجو + آیکون‌ها -->
    <div class="header-top">

        <h1 class="logo">
            <a href="index.php"><img src="logo/logo.svg" alt="Varto Game" width="204" height="38"></a>
        </h1>

        <form action="search.php" method="get" class="search-form">
            <input type="text" name="q" placeholder="جستجوی محصول..." value="<?= htmlspecialchars(isset($_GET['q']) && is_string($_GET['q']) ? $_GET['q'] : '') ?>">
            <button type="submit">🔍</button>
        </form>

        <div class="header-icons">

            <?php if (isset($_SESSION['user_id'])): ?>

                <!-- کاربر لاگین کرده: با رد شدن موس منوی حساب کاربری باز می‌شه -->
                <div class="user-dropdown">
                    <a href="account.php" class="header-icon" aria-label="حساب کاربری" title="حساب کاربری">
                        <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <circle cx="12" cy="8" r="4"></circle>
                            <path d="M4 21c0-4 3.6-7 8-7s8 3 8 7"></path>
                        </svg>
                    </a>

                    <div class="user-dropdown-menu">
                        <span class="user-dropdown-name">سلام، <?= htmlspecialchars($_SESSION['user_name']) ?></span>
                        <a href="account.php">پنل کاربری</a>
                        <a href="my-orders.php">سفارش‌های من</a>
                        <a href="favorites.php">علاقه‌مندی‌ها</a>
                        <a href="logout.php">خروج</a>
                    </div>
                </div>

            <?php else: ?>

                <!-- مهمان: میره صفحه ورود (اونجا لینک ثبت‌نام هم هست) -->
                <a href="login.php" class="header-icon" aria-label="ورود / ثبت‌نام" title="ورود / ثبت‌نام">
                    <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <circle cx="12" cy="8" r="4"></circle>
                        <path d="M4 21c0-4 3.6-7 8-7s8 3 8 7"></path>
                    </svg>
                </a>

            <?php endif; ?>

            <a href="favorites.php" class="header-icon header-wish" aria-label="علاقه‌مندی‌ها" title="علاقه‌مندی‌ها">
                <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.7l-1-1.1a5.5 5.5 0 0 0-7.8 7.8l1 1.1L12 21.2l7.8-7.7 1-1.1a5.5 5.5 0 0 0 0-7.8z"></path>
                </svg>
                <span class="wish-count" <?= $wishlist_ids ? '' : 'hidden' ?>><?= count($wishlist_ids) ?></span>
            </a>

            <a href="cart.php" class="header-icon" aria-label="سبد خرید" title="سبد خرید">
                <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="9" cy="20" r="1.5"></circle>
                    <circle cx="18" cy="20" r="1.5"></circle>
                    <path d="M2 3h3l2.7 12.4a2 2 0 0 0 2 1.6h7.7a2 2 0 0 0 2-1.5L21 8H6"></path>
                </svg>
            </a>

        </div>

    </div>

    <!-- ردیف پایین (زیر لوگو): دسته‌بندی + لینک‌های صفحه‌ها -->
    <nav class="header-bottom">

        <!-- منوی دسته‌بندی: سمت راست لیست دسته‌های اصلی؛ با رفتن روی هر کدوم، زیرشاخه‌هاش کنارش باز می‌شه -->
        <div class="category-dropdown" id="categoryDropdown">

            <button type="button" class="category-dropdown-trigger" aria-haspopup="true" aria-expanded="false">دسته‌بندی ▾</button>

            <div class="mega-menu">

                <ul class="mega-roots">

                    <li class="mega-root mega-root-all">
                        <a href="products.php" class="<?= basename($_SERVER['SCRIPT_NAME']) === 'products.php' && $header_selected === '' && empty($_GET['section']) ? 'is-current' : '' ?>">همه محصولات</a>
                    </li>

                    <?php foreach ($header_tree as $i => $root): ?>
                        <li class="mega-root <?= $i === $header_active_index ? 'active' : '' ?>" data-pane="mega-pane-<?= (int) $root['id'] ?>">
                            <a href="products.php?category=<?= urlencode($root['slug']) ?>"><?= htmlspecialchars($root['name']) ?></a>
                            <?php if ($root['children']): ?><span class="mega-chevron" aria-hidden="true">‹</span><?php endif; ?>
                        </li>
                    <?php endforeach; ?>

                </ul>

                <div class="mega-panes">

                    <?php foreach ($header_tree as $i => $root): ?>
                        <div class="mega-pane <?= $i === $header_active_index ? 'active' : '' ?>" id="mega-pane-<?= (int) $root['id'] ?>">

                            <a href="products.php?category=<?= urlencode($root['slug']) ?>" class="mega-all">مشاهده تمام محصولات «<?= htmlspecialchars($root['name']) ?>»</a>

                            <?php if ($root['children']): ?>
                                <div class="mega-columns">
                                    <?php foreach ($root['children'] as $column): ?>
                                        <div class="mega-column">
                                            <a href="products.php?category=<?= urlencode($column['slug']) ?>"
                                               class="mega-col-title <?= $header_selected === $column['slug'] ? 'is-current' : '' ?>"><?= htmlspecialchars($column['name']) ?></a>
                                            <?php render_mega_sublist($column['children'], $header_selected); ?>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>

                        </div>
                    <?php endforeach; ?>

                </div>

            </div>

        </div>

        <div class="header-links">
            <a href="index.php">خانه</a>
            <a href="products.php">محصولات</a>
            <a href="about.php">درباره ما</a>
            <a href="contact.php">تماس با ما</a>
        </div>

    </nav>

</header>

<script>
    // رفتار منوی دسته‌بندی: عوض کردن پنل با رفتن روی دسته‌ی اصلی (روی لمسی، با لمس) و باز/بسته شدن با کلیک (موبایل و کیبورد)
    (function () {
        var dropdown = document.getElementById('categoryDropdown');
        if (!dropdown) return;

        var trigger = dropdown.querySelector('.category-dropdown-trigger');
        var roots = dropdown.querySelectorAll('.mega-root[data-pane]');
        var touchOnly = window.matchMedia('(hover: none)');

        function showPane(root) {
            roots.forEach(function (r) { r.classList.toggle('active', r === root); });

            dropdown.querySelectorAll('.mega-pane').forEach(function (pane) {
                pane.classList.toggle('active', pane.id === root.getAttribute('data-pane'));
            });
        }

        function setOpen(open) {
            dropdown.classList.toggle('open', open);
            trigger.setAttribute('aria-expanded', open ? 'true' : 'false');
        }

        roots.forEach(function (root) {
            // موس: با رفتن روی دسته‌ی اصلی، پنل زیرشاخه‌هاش باز می‌شه
            root.addEventListener('mouseenter', function () { showPane(root); });

            // کیبورد: با فوکوس روی لینک
            root.querySelector('a').addEventListener('focus', function () { showPane(root); });

            // لمسی: بار اول لمس، فقط زیرشاخه‌ها رو نشون می‌ده (برای رفتن به خود دسته، لینک «مشاهده تمام محصولات» هست)
            root.querySelector('a').addEventListener('click', function (e) {
                if (touchOnly.matches && !root.classList.contains('active')) {
                    e.preventDefault();
                    showPane(root);
                }
            });
        });

        // دکمه‌ی «دسته‌بندی»: توی موبایل و با کیبورد باز/بسته می‌کنه (با موس، هاور کافیه)
        trigger.addEventListener('click', function (e) {
            if (touchOnly.matches || e.detail === 0) {
                setOpen(!dropdown.classList.contains('open'));
            }
        });

        document.addEventListener('click', function (e) {
            if (!dropdown.contains(e.target)) setOpen(false);
        });

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') setOpen(false);
        });
    })();
</script>
<script>
    // هدر اصلی با اسکرول از صفحه بیرون می‌ره؛ وقتی کامل رد شد، یه هدر کوچک‌تر (فقط دسکتاپ) نرم از بالا میاد پایین
    // با برگشتن به بالای صفحه، هدر اصلی دوباره آروم ظاهر می‌شه
    (function () {
        var header = document.querySelector('.header');
        if (!header) return;

        var desktop = window.matchMedia('(min-width: 769px)');
        var fullHeight = header.offsetHeight;
        var compact = false;

        // وقتی هدر کوچک fixed می‌شه از جریان صفحه خارج می‌شه؛ این جای خالی از پرش محتوا جلوگیری می‌کنه
        var spacer = document.createElement('div');
        header.insertAdjacentElement('afterend', spacer);

        function measure() {
            if (!compact) fullHeight = header.offsetHeight;
        }

        function update() {
            var y = window.scrollY;

            // رفتن به حالت کوچک: هدر اصلی کامل از دید رد شده (۴۰ پیکسل حاشیه تا روی مرز چشمک نزنه)
            if (!compact && desktop.matches && y > fullHeight + 40) {
                compact = true;
                spacer.style.height = fullHeight + 'px';
                header.classList.remove('is-returning');
                header.classList.add('is-compact');

            // برگشت به هدر اصلی: فقط وقتی صفحه دقیقاً به بالاترین نقطه رسیده (نه موقع رسیدن به محدوده‌ی هدر)
            } else if (compact && (!desktop.matches || y < 2)) {
                compact = false;
                spacer.style.height = '0';
                header.classList.remove('is-compact');
                header.classList.add('is-returning');
            }
        }

        // بعد از تموم شدن انیمیشن برگشت، کلاسش برداشته می‌شه تا دفعه‌ی بعد دوباره اجرا بشه
        header.addEventListener('animationend', function (e) {
            if (e.animationName === 'header-fade-in') header.classList.remove('is-returning');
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
<script>
    // دکمه‌ی قلب بدون بارگذاری دوباره‌ی صفحه کار می‌کنه؛ اگه جاوااسکریپت یا fetch نباشه، فرم عادی ارسال می‌شه
    (function () {
        if (!window.fetch || !window.FormData) return;

        function updateCount(count) {
            document.querySelectorAll('.wish-count').forEach(function (el) {
                el.textContent = count;
                el.hidden = count < 1;
            });
        }

        document.addEventListener('submit', function (e) {
            var form = e.target;
            if (!form.classList || !form.classList.contains('wish-form')) return;

            e.preventDefault();
            var btn = form.querySelector('.wish-btn');
            btn.disabled = true;

            fetch(form.action, {
                method: 'POST',
                body: new FormData(form),
                headers: { 'X-Requested-With': 'fetch', 'Accept': 'application/json' },
                credentials: 'same-origin'
            })
                .then(function (res) {
                    return res.json().then(function (data) { return { status: res.status, data: data }; });
                })
                .then(function (result) {
                    if (result.status === 401) { window.location.href = 'login.php'; return; }
                    if (!result.data.ok) { form.submit(); return; }

                    btn.classList.toggle('is-active', result.data.added);
                    updateCount(result.data.count);

                    var label = btn.querySelector('.wish-label');
                    if (label) label.textContent = result.data.added ? label.dataset.on : label.dataset.off;
                    if (!label) btn.title = result.data.added ? 'حذف از علاقه‌مندی‌ها' : 'افزودن به علاقه‌مندی‌ها';

                    // توی صفحه‌ی علاقه‌مندی‌ها، کارتی که قلبش برداشته شد محو می‌شه و از صفحه می‌ره
                    if (!result.data.added && form.hasAttribute('data-remove-card')) {
                        var card = form.closest('.card');
                        if (card) {
                            card.style.transition = 'opacity .3s';
                            card.style.opacity = '0';
                            setTimeout(function () {
                                card.remove();
                                if (!document.querySelector('.products-container .card')) window.location.reload();
                            }, 300);
                        }
                    }
                })
                .catch(function () { form.submit(); })
                .then(function () { btn.disabled = false; });
        });
    })();
</script>
