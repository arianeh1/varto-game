<?php
// نشست باید قبل از هر خروجی HTML شروع بشه (هدر وضعیت ورود کاربر رو از session می‌خونه)
require_once __DIR__ . '/session-start.php';
require_once __DIR__ . '/seo-helpers.php';
require 'config.php';
require_once 'shop-helpers.php';
require_once 'variants.php';
require_once 'specs.php';
require_once 'categories.php';
require_once 'reviews.php';
require_once 'related-products.php';

ensure_color_schema($pdo);

$id = isset($_GET['id']) && is_string($_GET['id']) && ctype_digit($_GET['id']) ? (int) $_GET['id'] : 0;

$stmt = $pdo->prepare("
    SELECT products.*, categories.name AS category_name, categories.slug AS category_slug
    FROM products
    LEFT JOIN categories ON products.category_id = categories.id
    WHERE products.id = ?
");
$stmt->execute([$id]);
$product = $stmt->fetch();

if (!$product) {
    // صفحه‌ی ۴۰۴ واقعی (با کد وضعیت ۴۰۴ تا موتورهای جستجو بدونن محصول وجود نداره)
    require __DIR__ . '/404.php';
    exit;
}

// ---------- محصولات مرتبط پرفروش ----------
$related_products = get_related_bestsellers($pdo, $product, 10);

// ---------- دیدگاه‌ها ----------
ensure_review_schema($pdo);
$review_stats = review_stats($pdo, (int) $product['id']);
$reviews = get_approved_reviews($pdo, (int) $product['id']);
$my_review = !empty($_SESSION['user_id']) ? get_user_review($pdo, (int) $product['id'], (int) $_SESSION['user_id']) : null;

// پیام نتیجه‌ی ثبت دیدگاه و متن نیمه‌کاره‌ی فرم (یک بار نشون داده می‌شن)
$review_notice = $_SESSION['review_notice'] ?? null;
$review_old = $_SESSION['review_old'] ?? ['rating' => 0, 'comment' => ''];
unset($_SESSION['review_notice'], $_SESSION['review_old']);

$colors = get_product_colors($pdo, (int) $product['id']);
$selected_color = null;

if ($colors) {
    // رنگ انتخاب‌شده: از آدرس (?color=) اگه معتبر باشه، وگرنه اولین رنگ موجود، وگرنه اولین رنگ
    $requested_color = isset($_GET['color']) && is_string($_GET['color']) && ctype_digit($_GET['color']) ? (int) $_GET['color'] : 0;

    foreach ($colors as $color) {
        if ((int) $color['id'] === $requested_color) {
            $selected_color = $color;
            break;
        }
    }

    if ($selected_color === null) {
        foreach ($colors as $color) {
            if ($color['stock'] > 0) {
                $selected_color = $color;
                break;
            }
        }
    }

    if ($selected_color === null) {
        $selected_color = $colors[0];
    }

    // عکس‌های همین رنگ؛ اولین عکس، عکس اصلی اون رنگه
    $images = array_column($selected_color['images'], 'image');

    if (!$images) {
        $images = [$product['image']];
    }

    $view_price = (int) $selected_color['price'];
    $view_old_price = (int) $selected_color['old_price'];
    $view_stock = (int) $selected_color['stock'];
} else {
    // عکس‌های اضافه‌ی گالری (به‌جز خود عکس اصلی که همیشه اولین عکسه)
    $stmt = $pdo->prepare("SELECT image FROM product_images WHERE product_id = ? AND color_id IS NULL AND image != ? ORDER BY id");
    $stmt->execute([$id, $product['image']]);
    $extra_images = $stmt->fetchAll(PDO::FETCH_COLUMN);

    // عکس اصلی همیشه اول، بعد بقیه‌ی عکس‌های گالری
    $images = array_merge([$product['image']], $extra_images);

    $view_price = (int) $product['price'];
    $view_old_price = (int) $product['old_price'];
    $view_stock = (int) $product['stock'];
}

$view_discount = $view_old_price > $view_price ? (int) round((($view_old_price - $view_price) / $view_old_price) * 100) : 0;

// داده‌ی رنگ‌ها برای جاوااسکریپت (تعویض قیمت و عکس‌ها بدون رفرش صفحه)
$colors_for_js = array_map(function ($color) {
    return [
        'id'        => (int) $color['id'],
        'name'      => $color['name'],
        'price'     => (int) $color['price'],
        'old_price' => $color['old_price'] ? (int) $color['old_price'] : null,
        'stock'     => (int) $color['stock'],
        'images'    => array_column($color['images'], 'image'),
    ];
}, $colors);

// مسیر دسته‌ی محصول برای مسیر صفحه: قطعات کامپیوتر ‹ مادربرد ‹ سری 800
$category_path = category_path(category_tree($pdo), (int) $product['category_id']);

// مشخصات فنی: متن «نام: مقدار» به ردیف‌های جدول تبدیل می‌شه
$spec_rows = specs_parse($product['specs'] ?? '');
$spec_visible = 5;   // چند مشخصه بدون زدن «نمایش بیشتر» دیده بشه
$spec_extra = max(0, count($spec_rows) - $spec_visible);
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php
    $seo_url = 'product.php?id=' . (int) $product['id'];
    $seo_image = !empty($product['image']) ? $product['image'] : '';
    $seo_description = seo_text($product['description'] ?? '') ?: 'خرید ' . $product['name'] . ' با قیمت مناسب از Varto Game.';

    $seo_jsonld = [
        '@context' => 'https://schema.org',
        '@type' => 'Product',
        'name' => $product['name'],
        'description' => $seo_description,
        'sku' => (string) $product['id'],
        'offers' => [
            '@type' => 'Offer',
            'url' => seo_abs($seo_url),
            'priceCurrency' => 'IRR',
            'price' => (string) ((int) $product['price'] * 10), // قیمت‌ها توی سایت به تومانه؛ یک تومان = ۱۰ ریال
            'availability' => (int) $product['stock'] > 0 ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
        ],
    ];

    if ($seo_image !== '') {
        $seo_jsonld['image'] = [seo_abs($seo_image)];
    }

    if ($review_stats['count'] > 0) {
        $seo_jsonld['aggregateRating'] = [
            '@type' => 'AggregateRating',
            'ratingValue' => number_format($review_stats['average'], 1, '.', ''),
            'reviewCount' => $review_stats['count'],
        ];
    }
    ?>
    <?= seo_head([
        'title' => $product['name'] . ' - Varto Game',
        'description' => $seo_description,
        'canonical' => $seo_url,
        'image' => $seo_image,
        'type' => 'product',
        'jsonld' => $seo_jsonld,
    ]) ?>
    <link rel="stylesheet" href="style.css?v=<?= @filemtime(__DIR__ . '/style.css') ?>">
</head>

<body class="shop-page">

    <?php require 'header.php'; ?>

    <main>

        <div class="pdp-wrap">

            <!-- مسیر صفحه -->
            <nav class="shop-breadcrumb" aria-label="مسیر صفحه">
                <a href="index.php">فروشگاه</a>
                <?php foreach ($category_path as $crumb): ?>
                    <span class="shop-breadcrumb-sep">‹</span>
                    <a href="products.php?category=<?= urlencode($crumb['slug']) ?>"><?= htmlspecialchars($crumb['name']) ?></a>
                <?php endforeach; ?>
                <span class="shop-breadcrumb-sep">‹</span>
                <span><?= htmlspecialchars($product['name']) ?></span>
            </nav>

            <section class="pdp">

                <!-- گالری عکس (راست) -->
                <div class="pdp-gallery pdp-card">

                    <div class="pdp-main-image" id="mainImageBox">
                        <img id="mainImage" src="<?= htmlspecialchars($images[0]) ?>" alt="<?= htmlspecialchars($product['name']) ?>">
                        <div class="pdp-lens" id="imageLens" aria-hidden="true"></div>
                    </div>

                    <div class="pdp-thumbs" id="productThumbs" <?= count($images) > 1 ? '' : 'hidden' ?>>
                        <?php foreach ($images as $i => $img): ?>
                            <img src="<?= htmlspecialchars($img) ?>" class="pdp-thumb <?= $i === 0 ? 'active' : '' ?>" alt="">
                        <?php endforeach; ?>
                    </div>

                </div>

                <!-- اطلاعات محصول (وسط) -->
                <div class="pdp-info pdp-card">

                    <h1><?= htmlspecialchars($product['name']) ?></h1>

                    <p class="pdp-meta">
                        <?php if (!empty($product['category_name'])): ?>
                            <span>دسته‌بندی: <a href="products.php?category=<?= urlencode($product['category_slug']) ?>"><?= htmlspecialchars($product['category_name']) ?></a></span>
                        <?php endif; ?>
                        <span>کد محصول: <?= (int) $product['id'] ?></span>
                    </p>

                    <?php if ($review_stats['count'] > 0): ?>
                        <p class="pdp-rating">
                            <a href="#reviews">
                                <span class="review-stars" aria-hidden="true"><?= review_stars($review_stats['average']) ?></span>
                                <?= number_format($review_stats['average'], 1) ?>
                                <small>(<?= $review_stats['count'] ?> دیدگاه)</small>
                            </a>
                        </p>
                    <?php endif; ?>

                    <?php if (trim((string) $product['description']) !== ''): ?>
                        <p class="pdp-description"><?= nl2br(htmlspecialchars($product['description'])) ?></p>
                    <?php endif; ?>

                </div>

                <!-- کارت خرید (چپ؛ موقع اسکرول همراه صفحه می‌مونه) -->
                <aside class="pdp-buy pdp-card">

                    <?php if ($colors): ?>
                        <?php if (isset($_GET['choose_color'])): ?>
                            <p class="product-note">برای افزودن به سبد خرید، رنگ دلخواهت رو انتخاب کن.</p>
                        <?php endif; ?>

                        <div class="pdp-colors" role="radiogroup" aria-label="رنگ محصول">
                            <span class="pdp-label">رنگ: <strong id="colorName"><?= htmlspecialchars($selected_color['name']) ?></strong></span>

                            <div class="product-color-options">
                                <?php foreach ($colors as $color): ?>
                                    <label class="color-option <?= $color['stock'] <= 0 ? 'is-soldout' : '' ?>" title="<?= $color['stock'] <= 0 ? 'ناموجود' : htmlspecialchars($color['name']) ?>">
                                        <input type="radio" name="color_id" value="<?= (int) $color['id'] ?>" form="addToCartForm"
                                               <?= (int) $color['id'] === (int) $selected_color['id'] ? 'checked' : '' ?>>
                                        <span class="color-swatch" style="--swatch: <?= color_hex($color['hex']) ?>"></span>
                                        <span class="color-name"><?= htmlspecialchars($color['name']) ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <div class="pdp-price-box">
                        <span class="pdp-label">قیمت</span>

                        <div class="pdp-price-top" id="productDiscountRow" <?= $view_discount ? '' : 'hidden' ?>>
                            <span class="pdp-discount" id="productDiscount">%<?= $view_discount ?></span>
                            <span class="pdp-price-old"><span id="productOldPrice"><?= number_format($view_old_price) ?></span> تومان</span>
                        </div>

                        <div class="pdp-price-main">
                            <span class="pdp-price-value" id="productPrice"><?= number_format($view_price) ?></span>
                            <span class="pdp-price-unit">تومان</span>
                        </div>
                    </div>

                    <p class="pdp-stock <?= $view_stock > 0 && $view_stock <= 5 ? 'is-low' : '' ?> <?= $view_stock > 0 ? '' : 'is-out' ?>" id="productStock">
                        <?php
                        if ($view_stock <= 0) {
                            echo 'ناموجود';
                        } elseif ($view_stock <= 5) {
                            echo 'تنها ' . $view_stock . ' عدد در انبار باقی مانده';
                        } else {
                            echo 'موجود در انبار';
                        }
                        ?>
                    </p>

                    <form action="cart-add.php" method="post" id="addToCartForm" <?= $view_stock > 0 ? '' : 'hidden' ?>>
                        <?= shop_csrf_field() ?>
                        <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">
                        <input type="hidden" name="quantity" value="1">

                        <button type="submit" class="pdp-cart-btn">
                            افزودن به سبد خرید
                            <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"></path>
                                <path d="M3 6h18"></path>
                                <path d="M16 10a4 4 0 0 1-8 0"></path>
                            </svg>
                        </button>
                    </form>

                    <!-- علاقه‌مندی -->
                    <?php $pdp_wished = in_array((int) $product['id'], $wishlist_ids ?? [], true); ?>
                    <form action="wishlist-toggle.php" method="post" class="wish-form wish-form-pdp">
                        <?= shop_csrf_field() ?>
                        <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">
                        <input type="hidden" name="return" value="<?= htmlspecialchars($_SERVER['REQUEST_URI'] ?? 'favorites.php') ?>">
                        <button type="submit" class="wish-btn wish-btn-pdp <?= $pdp_wished ? 'is-active' : '' ?>">
                            <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.7l-1-1.1a5.5 5.5 0 0 0-7.8 7.8l1 1.1L12 21.2l7.8-7.7 1-1.1a5.5 5.5 0 0 0 0-7.8z"></path>
                            </svg>
                            <span class="wish-label" data-on="حذف از علاقه‌مندی‌ها" data-off="افزودن به علاقه‌مندی‌ها"><?= $pdp_wished ? 'حذف از علاقه‌مندی‌ها' : 'افزودن به علاقه‌مندی‌ها' ?></span>
                        </button>
                    </form>

                </aside>

                <!-- مشخصات فنی (زیر گالری و اطلاعات، کنار کارت خرید) -->
                <?php if ($spec_rows): ?>
                    <div class="pdp-specs pdp-card" id="specsCard">

                        <div class="pdp-tabs">
                            <span class="pdp-tab">مشخصات</span>
                        </div>

                        <table class="spec-table" id="specTable">
                            <tbody>
                                <?php foreach ($spec_rows as $index => $row): ?>
                                    <?php $extra_class = $index >= $spec_visible ? 'spec-extra' : ''; ?>
                                    <?php if ($row['value'] === ''): ?>
                                        <tr class="spec-text-row <?= $extra_class ?>">
                                            <td colspan="2"><?= htmlspecialchars($row['name']) ?></td>
                                        </tr>
                                    <?php else: ?>
                                        <tr class="<?= $extra_class ?>">
                                            <th scope="row"><?= htmlspecialchars($row['name']) ?></th>
                                            <td><?= htmlspecialchars($row['value']) ?></td>
                                        </tr>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </tbody>
                        </table>

                        <?php if ($spec_extra > 0): ?>
                            <!-- دکمه‌ی نمایش بیشتر/کمتر (بدون جاوااسکریپت مخفیه و همه‌ی مشخصات دیده می‌شن) -->
                            <button type="button" class="spec-toggle" id="specToggle" aria-controls="specTable" aria-expanded="false" hidden
                                    data-more="نمایش بیشتر (<?= fa_digits($spec_extra) ?> مشخصه‌ی دیگه)" data-less="نمایش کمتر">
                                نمایش بیشتر (<?= fa_digits($spec_extra) ?> مشخصه‌ی دیگه)
                            </button>

                            <script>
                                // بلافاصله بعد از جدول اجرا می‌شه تا قبل از اولین نمایش صفحه، مشخصات اضافه جمع بشن
                                (function () {
                                    var table = document.getElementById('specTable');
                                    var btn = document.getElementById('specToggle');
                                    var card = document.getElementById('specsCard');
                                    if (!table || !btn || !card) return;

                                    table.classList.add('is-collapsed');
                                    btn.hidden = false;

                                    btn.addEventListener('click', function () {
                                        var collapsing = !table.classList.contains('is-collapsed');
                                        table.classList.toggle('is-collapsed', collapsing);
                                        table.classList.toggle('just-expanded', !collapsing);
                                        btn.setAttribute('aria-expanded', collapsing ? 'false' : 'true');
                                        btn.textContent = collapsing ? btn.dataset.more : btn.dataset.less;
                                        btn.classList.toggle('is-open', !collapsing);

                                        // موقع «نمایش کمتر»، اگه بالای کارت از دید رفته، برمی‌گردیم اول مشخصات (تا لازم نباشه دستی برگردی)
                                        if (collapsing && card.getBoundingClientRect().top < 0) {
                                            card.scrollIntoView({ behavior: 'smooth', block: 'start' });
                                        }
                                    });
                                })();
                            </script>
                        <?php endif; ?>

                    </div>
                <?php endif; ?>

            </section>

            <!-- محصولات مرتبط پرفروش -->
            <?php if ($related_products): ?>
                <section class="pdp-related-wrap" id="related">
                    <div class="pdp-card pdp-related">

                        <div class="related-head">
                            <h2>محصولات مرتبط پرفروش</h2>
                            <div class="related-nav">
                                <button type="button" class="related-btn" data-dir="prev" aria-label="قبلی">›</button>
                                <button type="button" class="related-btn" data-dir="next" aria-label="بعدی">‹</button>
                            </div>
                        </div>

                        <div class="related-row" id="relatedRow">
                            <?php
                            // کارت محصول از متغیر $product استفاده می‌کنه؛ محصول اصلی صفحه رو نگه می‌داریم و بعد برمی‌گردونیم
                            $current_product = $product;

                            foreach ($related_products as $product) {
                                $card_badge = (int) $product['sold'] > 0 ? 'پرفروش' : '';
                                include 'product-card.php';
                            }

                            $product = $current_product;
                            unset($card_badge, $current_product);
                            ?>
                        </div>

                    </div>
                </section>
            <?php endif; ?>

            <!-- دیدگاه کاربران -->
            <section class="pdp-reviews-wrap" id="reviews">
                <div class="pdp-card pdp-reviews">

                    <h2>دیدگاه کاربران
                        <?php if ($review_stats['count'] > 0): ?>
                            <small><?= $review_stats['count'] ?> دیدگاه — میانگین <?= number_format($review_stats['average'], 1) ?> از ۵</small>
                        <?php endif; ?>
                    </h2>

                    <?php if ($review_notice): ?>
                        <p class="review-notice review-notice-<?= $review_notice['type'] === 'success' ? 'success' : 'error' ?>"><?= htmlspecialchars($review_notice['text']) ?></p>
                    <?php endif; ?>

                    <?php if (empty($_SESSION['user_id'])): ?>
                        <p class="review-login-note"><a href="login.php">وارد حساب کاربری شو</a> تا بتونی برای این محصول دیدگاه بذاری.</p>
                    <?php elseif ($my_review): ?>
                        <p class="review-login-note">
                            <?= $my_review['is_approved'] ? 'دیدگاهت برای این محصول منتشر شده.' : 'دیدگاهت ثبت شده و منتظر تأیید مدیریته.' ?>
                        </p>
                    <?php else: ?>
                        <form action="review-add.php" method="post" class="review-form">
                            <?= shop_csrf_field() ?>
                            <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">

                            <label for="reviewRating">امتیاز شما</label>
                            <select id="reviewRating" name="rating" required>
                                <option value="">انتخاب کن</option>
                                <?php foreach (REVIEW_RATING_LABELS as $stars => $label): ?>
                                    <option value="<?= $stars ?>" <?= (int) $review_old['rating'] === $stars ? 'selected' : '' ?>><?= $stars ?> — <?= $label ?></option>
                                <?php endforeach; ?>
                            </select>

                            <label for="reviewComment">دیدگاه شما</label>
                            <textarea id="reviewComment" name="comment" rows="4" minlength="<?= REVIEW_MIN_LENGTH ?>" maxlength="<?= REVIEW_MAX_LENGTH ?>" required
                                      placeholder="نظرت درباره‌ی این محصول چیه؟"><?= htmlspecialchars((string) $review_old['comment']) ?></textarea>

                            <button type="submit" class="btn">ثبت دیدگاه</button>
                            <p class="form-note">دیدگاه بعد از تأیید مدیریت نمایش داده می‌شه.</p>
                        </form>
                    <?php endif; ?>

                    <?php if (empty($reviews)): ?>
                        <p class="review-empty">هنوز دیدگاهی برای این محصول ثبت نشده.</p>
                    <?php endif; ?>

                    <?php foreach ($reviews as $review): ?>
                        <article class="review-item">
                            <div class="review-head">
                                <strong><?= htmlspecialchars($review['name'] ?? 'کاربر') ?></strong>
                                <?php if ($review['is_buyer']): ?>
                                    <span class="review-buyer">خریدار این محصول</span>
                                <?php endif; ?>
                                <span class="review-stars" title="<?= (int) $review['rating'] ?> از ۵"><?= review_stars((float) $review['rating']) ?></span>
                                <small><?= htmlspecialchars(substr($review['created_at'], 0, 10)) ?></small>
                            </div>
                            <p><?= nl2br(htmlspecialchars($review['comment'])) ?></p>
                        </article>
                    <?php endforeach; ?>

                </div>
            </section>

        </div>

    </main>

    <?php require 'footer.php'; ?>

    <script>
        // ---- ذره‌بین عکس محصول: با رفتن موس روی عکس، یه دایره‌ی بزرگ‌نما کنار موس میاد ----
        // فقط برای موس (pointerType == 'mouse')؛ با لمس انگشت توی گوشی و تبلت ذره‌بین نمایش داده نمی‌شه
        (function () {
            var box = document.getElementById('mainImageBox');
            var img = document.getElementById('mainImage');
            var lens = document.getElementById('imageLens');
            if (!box || !img || !lens) return;

            var ZOOM = 2.5;   // چند برابر بزرگ‌نمایی
            var SIZE = 180;   // قطر دایره (پیکسل)

            box.addEventListener('pointermove', function (e) {
                if (e.pointerType !== 'mouse') return;

                var nw = img.naturalWidth, nh = img.naturalHeight;
                if (!nw || !nh) return;

                // اندازه و جای واقعی عکس داخل قاب (چون عکس وسط قاب و با نسبت درست نشون داده می‌شه)
                var r = img.getBoundingClientRect();
                var scale = Math.min(r.width / nw, r.height / nh);
                var cw = nw * scale, ch = nh * scale;
                var left = r.left + (r.width - cw) / 2, top = r.top + (r.height - ch) / 2;

                var x = e.clientX - left, y = e.clientY - top;
                if (x < 0 || y < 0 || x > cw || y > ch) { lens.style.display = 'none'; return; }

                var b = box.getBoundingClientRect();
                lens.style.display = 'block';
                lens.style.left = (e.clientX - b.left - SIZE / 2) + 'px';
                lens.style.top = (e.clientY - b.top - SIZE / 2) + 'px';
                lens.style.backgroundImage = 'url("' + (img.currentSrc || img.src).replace(/"/g, '%22') + '")';
                lens.style.backgroundSize = (cw * ZOOM) + 'px ' + (ch * ZOOM) + 'px';
                lens.style.backgroundPosition = (SIZE / 2 - x * ZOOM) + 'px ' + (SIZE / 2 - y * ZOOM) + 'px';
            });

            box.addEventListener('pointerleave', function () { lens.style.display = 'none'; });
        })();

        // ---- دکمه‌های قبلی/بعدی ردیف محصولات مرتبط ----
        (function () {
            var row = document.getElementById('relatedRow');
            if (!row) return;

            document.querySelectorAll('.related-btn').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var rtl = getComputedStyle(row).direction === 'rtl';
                    var step = row.clientWidth * 0.8;
                    var forward = btn.dataset.dir === 'next';
                    // توی صفحه‌ی راست‌به‌چپ «بعدی» یعنی رفتن به سمت چپ
                    row.scrollBy({ left: (forward ? 1 : -1) * (rtl ? -step : step), behavior: 'smooth' });
                });
            });
        })();
    </script>

    <script>
        (function () {
            var mainImage = document.getElementById('mainImage');
            var thumbs = document.getElementById('productThumbs');

            // کلیک روی عکس کوچیک = نمایش همون عکس به‌عنوان عکس اصلی
            thumbs.addEventListener('click', function (e) {
                var thumb = e.target.closest('.pdp-thumb');
                if (!thumb) return;

                mainImage.src = thumb.src;
                thumbs.querySelectorAll('.pdp-thumb').forEach(function (t) { t.classList.remove('active'); });
                thumb.classList.add('active');
            });

            <?php if ($colors): ?>
            // ---- انتخاب رنگ: قیمت، موجودی و عکس‌ها هم‌رنگ انتخاب‌شده عوض می‌شن ----
            var colors = <?= json_encode($colors_for_js, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
            var fallbackImage = <?= json_encode($product['image'], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

            var colorsById = {};
            colors.forEach(function (c) { colorsById[c.id] = c; });

            var el = {
                name: document.getElementById('colorName'),
                price: document.getElementById('productPrice'),
                oldPrice: document.getElementById('productOldPrice'),
                discountRow: document.getElementById('productDiscountRow'),
                badge: document.getElementById('productDiscount'),
                stock: document.getElementById('productStock'),
                form: document.getElementById('addToCartForm')
            };

            function fmt(n) { return Number(n).toLocaleString('en-US'); }

            function showColor(c) {
                el.name.textContent = c.name;
                el.price.textContent = fmt(c.price);

                var hasDiscount = c.old_price && c.old_price > c.price;
                el.discountRow.hidden = !hasDiscount;

                if (hasDiscount) {
                    el.oldPrice.textContent = fmt(c.old_price);
                    el.badge.textContent = '%' + Math.round((c.old_price - c.price) / c.old_price * 100);
                }

                // وضعیت موجودی: ناموجود / کم‌مونده (۵ عدد یا کمتر) / موجود
                if (c.stock <= 0) {
                    el.stock.textContent = 'ناموجود';
                } else if (c.stock <= 5) {
                    el.stock.textContent = 'تنها ' + c.stock + ' عدد در انبار باقی مانده';
                } else {
                    el.stock.textContent = 'موجود در انبار';
                }

                el.stock.classList.toggle('is-out', c.stock <= 0);
                el.stock.classList.toggle('is-low', c.stock > 0 && c.stock <= 5);
                el.form.hidden = c.stock <= 0;

                // عکس‌های همین رنگ
                var images = c.images.length ? c.images : [fallbackImage];
                mainImage.src = images[0];
                thumbs.innerHTML = '';

                images.forEach(function (src, i) {
                    var img = document.createElement('img');
                    img.src = src;
                    img.alt = '';
                    img.className = 'pdp-thumb' + (i === 0 ? ' active' : '');
                    thumbs.appendChild(img);
                });

                thumbs.hidden = images.length <= 1;

                // رنگ توی آدرس هم ثبت می‌شه تا لینک صفحه همون رنگ رو باز کنه
                var url = new URL(window.location.href);
                url.searchParams.set('color', c.id);
                url.searchParams.delete('choose_color');
                history.replaceState(null, '', url);
            }

            document.querySelectorAll('input[name="color_id"]').forEach(function (radio) {
                radio.addEventListener('change', function () {
                    if (colorsById[radio.value]) showColor(colorsById[radio.value]);
                });
            });
            <?php endif; ?>
        })();
    </script>

</body>

</html>
