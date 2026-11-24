<?php
// نشست باید قبل از هر خروجی HTML شروع بشه (هدر وضعیت ورود کاربر رو از session می‌خونه)
require_once __DIR__ . '/session-start.php';
require_once __DIR__ . '/seo-helpers.php';
require 'config.php';

const SEARCH_PER_PAGE = 20; // ۴ ستون × ۵ ردیف (مثل صفحه‌ی محصولات)

// فقط مقدار رشته‌ای قبول می‌شه (جلوگیری از آرایه‌های دست‌کاری‌شده مثل ?q[]=x)
$query = isset($_GET['q']) && is_string($_GET['q']) ? trim($_GET['q']) : '';
$query = mb_substr($query, 0, 100);

$products = [];
$total = 0;
$pages = 1;
$page = 1;

if ($query !== '') {
    // علامت‌های % و _ توی متن جستجو معنی خاص دارن؛ اینجا عادی (خود نویسه) حساب می‌شن
    $like = '%' . addcslashes($query, '\\%_') . '%';

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM products WHERE products.name LIKE ?");
    $stmt->execute([$like]);
    $total = (int) $stmt->fetchColumn();

    $pages = max(1, (int) ceil($total / SEARCH_PER_PAGE));
    $raw_page = isset($_GET['page']) && is_string($_GET['page']) ? $_GET['page'] : '';
    $page = ctype_digit($raw_page) ? min(max(1, (int) $raw_page), $pages) : 1;
    $offset = ($page - 1) * SEARCH_PER_PAGE;

    $stmt = $pdo->prepare("
        SELECT products.*, categories.name AS category_name FROM products
        LEFT JOIN categories ON products.category_id = categories.id
        WHERE products.name LIKE ?
        ORDER BY products.id DESC
        LIMIT " . SEARCH_PER_PAGE . " OFFSET " . $offset
    );
    $stmt->execute([$like]);
    $products = $stmt->fetchAll();
}

// آدرس یه صفحه از نتایج (کلمه‌ی جستجو حفظ می‌شه)
function search_page_url(string $query, int $page): string
{
    return 'search.php?' . http_build_query(array_filter(['q' => $query, 'page' => $page > 1 ? $page : '']));
}
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?= seo_head(['title' => 'جستجو: ' . $query . ' - Varto Game', 'robots' => 'noindex, follow']) ?>
    <link rel="stylesheet" href="style.css">
</head>

<body class="shop-page">

    <?php require 'header.php'; ?>

    <main>

        <div class="admin-wrapper">
            <h1>نتیجه‌ی جستجو برای «<?= htmlspecialchars($query) ?>»</h1>

            <?php if ($query !== '' && $total > 0): ?>
                <p class="search-count"><?= number_format($total) ?> محصول پیدا شد<?= $pages > 1 ? ' (صفحه‌ی ' . $page . ' از ' . $pages . ')' : '' ?></p>
            <?php endif; ?>
        </div>

        <section class="products-container">

            <?php foreach ($products as $product): ?>

                <?php include 'product-card.php'; ?>

            <?php endforeach; ?>

            <?php if ($query !== '' && empty($products)): ?>
                <p class="search-empty">چیزی با نام «<?= htmlspecialchars($query) ?>» پیدا نشد.</p>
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
                    <a href="<?= htmlspecialchars(search_page_url($query, $page - 1)) ?>" class="page-link" aria-label="صفحه‌ی قبل">‹</a>
                <?php endif; ?>

                <?php $prev = 0; foreach ($shown as $i): ?>
                    <?php if ($prev && $i - $prev > 1): ?><span class="page-gap">…</span><?php endif; ?>
                    <a href="<?= htmlspecialchars(search_page_url($query, $i)) ?>"
                       class="page-link <?= $i === $page ? 'active' : '' ?>"><?= $i ?></a>
                    <?php $prev = $i; ?>
                <?php endforeach; ?>

                <?php if ($page < $pages): ?>
                    <a href="<?= htmlspecialchars(search_page_url($query, $page + 1)) ?>" class="page-link" aria-label="صفحه‌ی بعد">›</a>
                <?php endif; ?>

            </nav>
        <?php endif; ?>

    </main>

    <?php require 'footer.php'; ?>

</body>

</html>
