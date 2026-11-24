<?php
// نشست باید قبل از هر خروجی HTML شروع بشه (هدر وضعیت ورود کاربر رو از session می‌خونه)
require_once __DIR__ . '/session-start.php';
require_once __DIR__ . '/seo-helpers.php';
require 'config.php';
require_once 'categories.php';

// صفحه‌ی لیست محصولات با فیلتر:
//   products.php                  -> همه محصولات
//   products.php?category=case    -> محصولات یه دسته‌بندی (slug)
//   products.php?section=3        -> محصولات یه ردیف صفحه اصلی (id)
// فیلترها: discount=1, instock=1, min=, max=  |  مرتب‌سازی: sort=  |  صفحه‌بندی: page=

const PER_PAGE = 20; // ۴ ستون × ۵ ردیف

// فقط مقدار رشته‌ای از URL قبول می‌کنیم (جلوگیری از آرایه‌های دست‌کاری‌شده مثل ?min[]=1)
function query_string_param(string $key): string
{
    return isset($_GET[$key]) && is_string($_GET[$key]) ? trim($_GET[$key]) : '';
}

// ---------------------------------------------------------------
// ۱) محدوده‌ی نمایش: همه / یک ردیف / یک دسته‌بندی
// ---------------------------------------------------------------
$title = 'همه محصولات';
$category_slug = '';
$section_id = 0;

$scope_join = '';
$scope_where = [];
$scope_params = [];

$category_path = [];   // مسیر دسته‌ی انتخاب‌شده (برای مسیر صفحه)
$subcategories = [];   // زیرشاخه‌های مستقیم دسته‌ی انتخاب‌شده

$raw_section = query_string_param('section');
$raw_category = query_string_param('category');

if ($raw_section !== '' && ctype_digit($raw_section)) {
    $stmt = $pdo->prepare("SELECT * FROM sections WHERE id = ?");
    $stmt->execute([(int) $raw_section]);
    $section = $stmt->fetch();

    if (!$section) {
        header('Location: products.php');
        exit;
    }

    $section_id = (int) $section['id'];
    $title = $section['title'];
    $scope_join = ' JOIN section_products ON section_products.product_id = products.id';
    $scope_where[] = 'section_products.section_id = ?';
    $scope_params[] = $section_id;

} elseif ($raw_category !== '') {
    $stmt = $pdo->prepare("SELECT * FROM categories WHERE slug = ?");
    $stmt->execute([$raw_category]);
    $category = $stmt->fetch();

    if (!$category) {
        header('Location: products.php');
        exit;
    }

    $category_slug = $category['slug'];
    $title = $category['name'];

    // محصولات این دسته + همه‌ی زیرشاخه‌هاش (مثلاً «مادربرد» شامل محصولات «سری 800» هم می‌شه)
    $category_tree = category_tree($pdo);
    $category_ids = category_descendant_ids($category_tree, (int) $category['id']);
    $category_path = category_path($category_tree, (int) $category['id']);
    $category_node = category_find_node($category_tree, (int) $category['id']);
    $subcategories = $category_node ? $category_node['children'] : [];

    $scope_where[] = 'products.category_id IN (' . implode(',', array_fill(0, count($category_ids), '?')) . ')';

    foreach ($category_ids as $scope_category_id) {
        $scope_params[] = $scope_category_id;
    }
}

$from_sql = "FROM products
             LEFT JOIN categories ON products.category_id = categories.id" . $scope_join;

// ---------------------------------------------------------------
// ۲) بازه‌ی قیمت (برای اسلایدر): روی کل محدوده، بدون فیلترهای دیگه
// ---------------------------------------------------------------
$bounds_sql = "SELECT MIN(products.price) AS lo, MAX(products.price) AS hi $from_sql"
    . ($scope_where ? ' WHERE ' . implode(' AND ', $scope_where) : '');
$stmt = $pdo->prepare($bounds_sql);
$stmt->execute($scope_params);
$bounds = $stmt->fetch();

$price_lo = (int) ($bounds['lo'] ?? 0);
$price_hi = (int) ($bounds['hi'] ?? 0);

// ---------------------------------------------------------------
// ۳) فیلترها و مرتب‌سازی از URL
// ---------------------------------------------------------------
$only_discount = query_string_param('discount') === '1';
$only_instock = query_string_param('instock') === '1';

$min_price = ctype_digit(query_string_param('min')) ? (int) query_string_param('min') : null;
$max_price = ctype_digit(query_string_param('max')) ? (int) query_string_param('max') : null;

if ($min_price !== null && $max_price !== null && $min_price > $max_price) {
    [$min_price, $max_price] = [$max_price, $min_price];
}
// مقداری که خارج از بازه‌ی واقعی قیمت‌ها باشه، فیلتر حساب نمی‌شه
if ($min_price !== null && $min_price <= $price_lo) {
    $min_price = null;
}
if ($max_price !== null && $max_price >= $price_hi) {
    $max_price = null;
}

// مرتب‌سازی: توی صفحه‌ی یه ردیف، پیش‌فرض همون چیدمانیه که ادمین برای ردیف گذاشته
$sort_labels = [
    'default'   => 'پیش‌فرض',
    'newest'    => 'جدیدترین محصولات',
    'cheap'     => 'قیمت کم به زیاد',
    'expensive' => 'قیمت زیاد به کم',
    'discount'  => 'بیشترین تخفیف',
];
$default_sort = $section_id > 0 ? 'default' : 'newest';
$sort_keys = $section_id > 0
    ? ['default', 'newest', 'cheap', 'expensive', 'discount']
    : ['newest', 'cheap', 'expensive', 'discount'];

$sort = query_string_param('sort');
if (!in_array($sort, $sort_keys, true)) {
    $sort = $default_sort;
}

$order_by = [
    'default'   => 'section_products.position ASC, products.id DESC',
    'newest'    => 'products.id DESC',
    'cheap'     => 'products.price ASC, products.id DESC',
    'expensive' => 'products.price DESC, products.id DESC',
    'discount'  => 'CASE WHEN products.old_price > products.price
                         THEN (products.old_price - products.price) / products.old_price
                         ELSE 0 END DESC, products.id DESC',
][$sort];

// ---------------------------------------------------------------
// ۴) کوئری اصلی با صفحه‌بندی
// ---------------------------------------------------------------
$where = $scope_where;
$params = $scope_params;

if ($only_discount) {
    $where[] = 'products.old_price > products.price';
}
if ($only_instock) {
    $where[] = 'products.stock > 0';
}
if ($min_price !== null) {
    $where[] = 'products.price >= ?';
    $params[] = $min_price;
}
if ($max_price !== null) {
    $where[] = 'products.price <= ?';
    $params[] = $max_price;
}

$where_sql = $where ? ' WHERE ' . implode(' AND ', $where) : '';

$stmt = $pdo->prepare("SELECT COUNT(*) $from_sql $where_sql");
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();

$pages = max(1, (int) ceil($total / PER_PAGE));
$raw_page = query_string_param('page');
$page = ctype_digit($raw_page) ? min(max(1, (int) $raw_page), $pages) : 1;
$offset = ($page - 1) * PER_PAGE;

// LIMIT/OFFSET عدد صحیح خالصن (cast شدن)، پس مستقیم توی SQL می‌رن
$stmt = $pdo->prepare("
    SELECT products.*, categories.name AS category_name
    $from_sql $where_sql
    ORDER BY $order_by
    LIMIT " . PER_PAGE . " OFFSET " . $offset
);
$stmt->execute($params);
$products = $stmt->fetchAll();

// ---------------------------------------------------------------
// ۵) ساخت لینک‌ها (حفظ فیلترهای فعلی)
// ---------------------------------------------------------------
$state = [
    'category' => $category_slug,
    'section'  => $section_id > 0 ? $section_id : '',
    'discount' => $only_discount ? '1' : '',
    'instock'  => $only_instock ? '1' : '',
    'min'      => $min_price ?? '',
    'max'      => $max_price ?? '',
    'sort'     => $sort !== $default_sort ? $sort : '',
    'page'     => '',
];

function shop_url(array $state, array $override = []): string
{
    $params = array_filter(array_merge($state, $override), function ($v) {
        return $v !== '' && $v !== null;
    });
    $query = http_build_query($params);
    return 'products.php' . ($query !== '' ? '?' . $query : '');
}

// «پاکسازی فیلترها»: فقط محدوده (دسته/ردیف) می‌مونه
$clear_url = shop_url([
    'category' => $category_slug,
    'section'  => $section_id > 0 ? $section_id : '',
]);

$has_filters = $only_discount || $only_instock || $min_price !== null || $max_price !== null;

// موقعیت اولیه‌ی دسته‌های اسلایدر (۰ تا ۱۰۰۰)
$slider_steps = 1000;
$cur_min = $min_price ?? $price_lo;
$cur_max = $max_price ?? $price_hi;
$show_price_filter = $price_hi > $price_lo;
$slider_min = $show_price_filter ? (int) round(($cur_min - $price_lo) / ($price_hi - $price_lo) * $slider_steps) : 0;
$slider_max = $show_price_filter ? (int) round(($cur_max - $price_lo) / ($price_hi - $price_lo) * $slider_steps) : $slider_steps;
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?= seo_head([
        'title' => $title . ' - Varto Game',
        'description' => $title === 'همه محصولات'
            ? 'لیست همه محصولات فروشگاه Varto Game؛ قطعات کامپیوتر و لوازم گیمینگ با قیمت مناسب.'
            : 'خرید ' . $title . ' با قیمت مناسب از Varto Game. ' . number_format($total) . ' محصول موجوده.',
        'canonical' => 'products.php'
            . ($category_slug !== '' ? '?category=' . rawurlencode($category_slug) : ($section_id > 0 ? '?section=' . $section_id : ''))
            . ($page > 1 ? ((($category_slug !== '' || $section_id > 0) ? '&' : '?') . 'page=' . $page) : ''),
    ]) ?>
    <link rel="stylesheet" href="style.css">
</head>

<body class="shop-page">

    <?php require 'header.php'; ?>

    <main>

        <!-- مسیر صفحه -->
        <nav class="shop-breadcrumb" aria-label="مسیر صفحه">
            <a href="index.php">فروشگاه</a>

            <?php if ($category_path): ?>
                <?php foreach ($category_path as $crumb_index => $crumb): ?>
                    <span class="shop-breadcrumb-sep">‹</span>
                    <?php if ($crumb_index < count($category_path) - 1): ?>
                        <a href="products.php?category=<?= urlencode($crumb['slug']) ?>"><?= htmlspecialchars($crumb['name']) ?></a>
                    <?php else: ?>
                        <span><?= htmlspecialchars($crumb['name']) ?></span>
                    <?php endif; ?>
                <?php endforeach; ?>
            <?php else: ?>
                <span class="shop-breadcrumb-sep">‹</span>
                <span><?= htmlspecialchars($title) ?></span>
            <?php endif; ?>
        </nav>

        <div class="shop-layout">

            <!-- ستون فیلترها (سمت راست) -->
            <aside class="shop-filters" id="shop-filters">

                <div class="filters-head">
                    <h2>فیلترها</h2>
                    <button type="button" class="filters-toggle" id="filters-toggle" aria-expanded="true" aria-controls="filter-form" title="نمایش / پنهان کردن فیلترها">
                        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M9 6l6 6-6 6"></path>
                        </svg>
                    </button>
                </div>

                <form id="filter-form" class="filters-body" method="get" action="products.php"
                      data-min="<?= $price_lo ?>" data-max="<?= $price_hi ?>"
                      data-cur-min="<?= $cur_min ?>" data-cur-max="<?= $cur_max ?>">

                    <?php if ($category_slug !== ''): ?>
                        <input type="hidden" name="category" value="<?= htmlspecialchars($category_slug) ?>">
                    <?php endif; ?>
                    <?php if ($section_id > 0): ?>
                        <input type="hidden" name="section" value="<?= $section_id ?>">
                    <?php endif; ?>
                    <?php if ($state['sort'] !== ''): ?>
                        <input type="hidden" name="sort" value="<?= htmlspecialchars($state['sort']) ?>">
                    <?php endif; ?>

                    <a href="<?= htmlspecialchars($clear_url) ?>" class="filters-clear <?= $has_filters ? '' : 'is-idle' ?>">پاکسازی همه فیلترها</a>

                    <div class="filter-group">

                        <label class="filter-switch">
                            <span class="filter-switch-label">تخفیف‌دارها</span>
                            <input type="checkbox" class="js-auto" name="discount" value="1" <?= $only_discount ? 'checked' : '' ?>>
                            <span class="filter-switch-ui" aria-hidden="true"></span>
                        </label>

                        <label class="filter-switch">
                            <span class="filter-switch-label">فقط محصولات موجود</span>
                            <input type="checkbox" class="js-auto" name="instock" value="1" <?= $only_instock ? 'checked' : '' ?>>
                            <span class="filter-switch-ui" aria-hidden="true"></span>
                        </label>

                    </div>

                    <?php if ($show_price_filter): ?>
                        <div class="filter-group">

                            <h3 class="filter-group-title">فیلتر براساس قیمت</h3>

                            <label class="price-field">
                                <span class="price-field-label">از</span>
                                <input type="text" inputmode="numeric" id="price-min-text" value="<?= number_format($cur_min) ?>" aria-label="حداقل قیمت">
                                <em>تومان</em>
                            </label>

                            <label class="price-field">
                                <span class="price-field-label">تا</span>
                                <input type="text" inputmode="numeric" id="price-max-text" value="<?= number_format($cur_max) ?>" aria-label="حداکثر قیمت">
                                <em>تومان</em>
                            </label>

                            <div class="price-slider">
                                <div class="price-slider-track"><div class="price-slider-fill" id="price-fill"></div></div>
                                <input type="range" id="range-min" min="0" max="<?= $slider_steps ?>" step="1" value="<?= $slider_min ?>" aria-label="حداقل قیمت">
                                <input type="range" id="range-max" min="0" max="<?= $slider_steps ?>" step="1" value="<?= $slider_max ?>" aria-label="حداکثر قیمت">
                            </div>

                            <input type="hidden" name="min" id="price-min-hidden" value="<?= $cur_min ?>" <?= $min_price === null ? 'disabled' : '' ?>>
                            <input type="hidden" name="max" id="price-max-hidden" value="<?= $cur_max ?>" <?= $max_price === null ? 'disabled' : '' ?>>

                        </div>
                    <?php endif; ?>

                    <noscript>
                        <button type="submit" class="filters-apply">اعمال فیلترها</button>
                    </noscript>

                </form>

            </aside>

            <!-- محتوا: عنوان + مرتب‌سازی + کارت‌ها -->
            <div class="shop-content">

                <h1 class="shop-title"><?= htmlspecialchars($title) ?></h1>

                <!-- زیرشاخه‌های همین دسته -->
                <?php if ($subcategories): ?>
                    <nav class="shop-subcats" aria-label="زیرمجموعه‌ها">
                        <?php foreach ($subcategories as $sub): ?>
                            <a href="products.php?category=<?= urlencode($sub['slug']) ?>" class="shop-subcat"><?= htmlspecialchars($sub['name']) ?></a>
                        <?php endforeach; ?>
                    </nav>
                <?php endif; ?>

                <div class="shop-sortbar">

                    <span class="sort-label">
                        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M4 7h16M7 12h10M10 17h4"></path>
                        </svg>
                        مرتب‌سازی بر اساس:
                    </span>

                    <nav class="sort-options" aria-label="مرتب‌سازی">
                        <?php foreach ($sort_keys as $key): ?>
                            <a href="<?= htmlspecialchars(shop_url($state, ['sort' => $key !== $default_sort ? $key : '', 'page' => ''])) ?>"
                               class="sort-option <?= $sort === $key ? 'active' : '' ?>"><?= $sort_labels[$key] ?></a>
                        <?php endforeach; ?>
                    </nav>

                    <span class="sort-count"><?= number_format($total) ?> کالا</span>

                </div>

                <section class="products-container">

                    <?php foreach ($products as $product): ?>

                        <?php include 'product-card.php'; ?>

                    <?php endforeach; ?>

                    <?php if (empty($products)): ?>
                        <p class="search-empty">
                            محصولی با این مشخصات پیدا نشد.
                            <?php if ($has_filters): ?>
                                <a href="<?= htmlspecialchars($clear_url) ?>">پاکسازی فیلترها</a>
                            <?php endif; ?>
                        </p>
                    <?php endif; ?>

                </section>

                <?php if ($pages > 1): ?>
                    <?php
                    // شماره‌ی صفحه‌ها: اول، آخر و چند صفحه‌ی دور و بر صفحه‌ی فعلی
                    $shown = [];
                    for ($i = 1; $i <= $pages; $i++) {
                        if ($i === 1 || $i === $pages || abs($i - $page) <= 2) {
                            $shown[] = $i;
                        }
                    }
                    ?>
                    <nav class="shop-pagination" aria-label="صفحه‌بندی">

                        <?php if ($page > 1): ?>
                            <a href="<?= htmlspecialchars(shop_url($state, ['page' => $page - 1 > 1 ? $page - 1 : ''])) ?>" class="page-link" aria-label="صفحه‌ی قبل">‹</a>
                        <?php endif; ?>

                        <?php $prev = 0; foreach ($shown as $i): ?>
                            <?php if ($prev && $i - $prev > 1): ?><span class="page-gap">…</span><?php endif; ?>
                            <a href="<?= htmlspecialchars(shop_url($state, ['page' => $i > 1 ? $i : ''])) ?>"
                               class="page-link <?= $i === $page ? 'active' : '' ?>"><?= $i ?></a>
                            <?php $prev = $i; ?>
                        <?php endforeach; ?>

                        <?php if ($page < $pages): ?>
                            <a href="<?= htmlspecialchars(shop_url($state, ['page' => $page + 1])) ?>" class="page-link" aria-label="صفحه‌ی بعد">›</a>
                        <?php endif; ?>

                    </nav>
                <?php endif; ?>

            </div>

        </div>

    </main>

    <?php require 'footer.php'; ?>

    <script>
        (function () {
            var form = document.getElementById('filter-form');
            if (!form) return;

            // ---- جمع/باز کردن پنل فیلترها (روی موبایل پیش‌فرض بسته‌ست) ----
            var panel = document.getElementById('shop-filters');
            var toggle = document.getElementById('filters-toggle');

            function setCollapsed(collapsed) {
                panel.classList.toggle('is-collapsed', collapsed);
                toggle.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
            }

            if (window.matchMedia('(max-width: 900px)').matches) setCollapsed(true);
            toggle.addEventListener('click', function () {
                setCollapsed(!panel.classList.contains('is-collapsed'));
            });

            // ---- سوییچ‌ها: با هر تغییر، فیلتر اعمال می‌شه ----
            form.querySelectorAll('.js-auto').forEach(function (el) {
                el.addEventListener('change', function () { form.submit(); });
            });

            // ---- فیلتر قیمت ----
            var rMin = document.getElementById('range-min');
            var rMax = document.getElementById('range-max');
            if (!rMin || !rMax) return;

            var tMin = document.getElementById('price-min-text');
            var tMax = document.getElementById('price-max-text');
            var hMin = document.getElementById('price-min-hidden');
            var hMax = document.getElementById('price-max-hidden');
            var fill = document.getElementById('price-fill');

            var STEPS = <?= $slider_steps ?>;
            var lo = parseInt(form.dataset.min, 10);
            var hi = parseInt(form.dataset.max, 10);
            var curMin = parseInt(form.dataset.curMin, 10);
            var curMax = parseInt(form.dataset.curMax, 10);

            function fmt(n) { return n.toLocaleString('en-US'); }

            function toPrice(v) {
                if (v <= 0) return lo;
                if (v >= STEPS) return hi;
                var p = Math.round((lo + (hi - lo) * v / STEPS) / 1000) * 1000;
                return Math.min(Math.max(p, lo), hi);
            }

            function toStep(p) {
                return Math.round((p - lo) / (hi - lo) * STEPS);
            }

            // اعداد فارسی/عربی تایپ‌شده رو به انگلیسی تبدیل می‌کنه و بقیه‌ی کاراکترها رو حذف می‌کنه
            function onlyDigits(str) {
                return str
                    .replace(/[۰-۹]/g, function (d) { return '۰۱۲۳۴۵۶۷۸۹'.indexOf(d); })
                    .replace(/[٠-٩]/g, function (d) { return '٠١٢٣٤٥٦٧٨٩'.indexOf(d); })
                    .replace(/\D/g, '');
            }

            function paint() {
                var a = toStep(curMin), b = toStep(curMax);
                fill.style.left = (a / STEPS * 100) + '%';
                fill.style.width = ((b - a) / STEPS * 100) + '%';
                tMin.value = fmt(curMin);
                tMax.value = fmt(curMax);
            }

            function sync() {
                hMin.value = curMin;
                hMax.value = curMax;
                hMin.disabled = curMin <= lo;
                hMax.disabled = curMax >= hi;
            }

            function applyPrice() {
                sync();
                form.submit();
            }

            rMin.addEventListener('input', function () {
                if (+rMin.value > +rMax.value) rMin.value = rMax.value;
                curMin = toPrice(+rMin.value);
                paint();
            });

            rMax.addEventListener('input', function () {
                if (+rMax.value < +rMin.value) rMax.value = rMin.value;
                curMax = toPrice(+rMax.value);
                paint();
            });

            rMin.addEventListener('change', applyPrice);
            rMax.addEventListener('change', applyPrice);

            tMin.addEventListener('change', function () {
                var p = parseInt(onlyDigits(tMin.value), 10);
                if (isNaN(p)) p = lo;
                curMin = Math.min(Math.max(p, lo), curMax);
                rMin.value = toStep(curMin);
                paint();
                applyPrice();
            });

            tMax.addEventListener('change', function () {
                var p = parseInt(onlyDigits(tMax.value), 10);
                if (isNaN(p)) p = hi;
                curMax = Math.max(Math.min(p, hi), curMin);
                rMax.value = toStep(curMax);
                paint();
                applyPrice();
            });

            // Enter داخل فیلدهای قیمت
            form.addEventListener('submit', sync);

            paint();
        })();
    </script>

</body>

</html>
