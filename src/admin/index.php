<?php
require 'auth-check.php';
require '../config.php';
require_once '../variants.php';
require_once '../categories.php';

ensure_color_schema($pdo);

const ADMIN_PER_PAGE = 15;
const LOW_STOCK_LIMIT = 3; // موجودی این عدد یا کمتر = «کم‌موجود»

// ---------- فیلترها از URL ----------
$search = isset($_GET['q']) && is_string($_GET['q']) ? trim($_GET['q']) : '';
$selected_category = isset($_GET['category']) && is_string($_GET['category']) && ctype_digit($_GET['category']) ? $_GET['category'] : '';

$stock_options = [
    ''        => 'همه‌ی موجودی‌ها',
    'in'      => 'موجود (بیش از ' . LOW_STOCK_LIMIT . ' عدد)',
    'low'     => 'کم‌موجود (۱ تا ' . LOW_STOCK_LIMIT . ' عدد)',
    'out'     => 'ناموجود',
    'low_out' => 'کم‌موجود یا ناموجود',
];
$stock_filter = isset($_GET['stock']) && is_string($_GET['stock']) && isset($stock_options[$_GET['stock']]) ? $_GET['stock'] : '';

// همه‌ی دسته‌ها به‌صورت لیست درختی (با تورفتگی برای زیرشاخه‌ها)
$category_tree = category_tree($pdo);
$categories = category_flat($category_tree);

$where = [];
$params = [];

if ($search !== '') {
    $where[] = 'products.name LIKE ?';
    $params[] = '%' . $search . '%';
}

if ($selected_category !== '') {
    // محصولات این دسته + همه‌ی زیرشاخه‌هاش
    $category_ids = category_descendant_ids($category_tree, (int) $selected_category);
    $where[] = 'products.category_id IN (' . implode(',', array_fill(0, count($category_ids), '?')) . ')';

    foreach ($category_ids as $category_id) {
        $params[] = $category_id;
    }
}

if ($stock_filter === 'in') {
    $where[] = 'products.stock > ' . LOW_STOCK_LIMIT;
} elseif ($stock_filter === 'low') {
    $where[] = 'products.stock > 0 AND products.stock <= ' . LOW_STOCK_LIMIT;
} elseif ($stock_filter === 'out') {
    $where[] = 'products.stock <= 0';
} elseif ($stock_filter === 'low_out') {
    $where[] = 'products.stock <= ' . LOW_STOCK_LIMIT;
}

$where_sql = $where ? ' WHERE ' . implode(' AND ', $where) : '';

// ---------- صفحه‌بندی ----------
$stmt = $pdo->prepare("SELECT COUNT(*) FROM products $where_sql");
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();

$pages = max(1, (int) ceil($total / ADMIN_PER_PAGE));
$raw_page = isset($_GET['page']) && is_string($_GET['page']) ? $_GET['page'] : '';
$page = ctype_digit($raw_page) ? min(max(1, (int) $raw_page), $pages) : 1;
$offset = ($page - 1) * ADMIN_PER_PAGE;

$stmt = $pdo->prepare("
    SELECT products.*, categories.name AS category_name,
           (SELECT COUNT(*) FROM product_colors WHERE product_colors.product_id = products.id) AS colors_count
    FROM products
    LEFT JOIN categories ON products.category_id = categories.id
    $where_sql
    ORDER BY products.id DESC
    LIMIT " . ADMIN_PER_PAGE . " OFFSET " . $offset
);
$stmt->execute($params);
$products = $stmt->fetchAll();

$total_all = (int) $pdo->query("SELECT COUNT(*) FROM products")->fetchColumn();

// پارامترهای فعلی: برای لینک‌های صفحه‌بندی و برگشت بعد از حذف
$state = ['q' => $search, 'category' => $selected_category, 'stock' => $stock_filter];
$return_url = admin_url('index.php', array_merge($state, ['page' => $page > 1 ? $page : '']));
$has_filters = $search !== '' || $selected_category !== '' || $stock_filter !== '';
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>مدیریت محصولات - Varto Game</title>
    <link rel="stylesheet" href="../style.css?v=<?= @filemtime(__DIR__ . '/../style.css') ?>">
</head>

<body class="admin-page">

    <?php require 'admin-nav.php'; ?>

    <div class="admin-wrapper">

        <div class="admin-topbar">
            <h1>مدیریت محصولات</h1>
            <div class="admin-topbar-actions">
                <a href="add.php" class="btn">+ افزودن محصول</a>
                <a href="orphan-images.php" class="btn admin-cancel-btn">پاکسازی عکس‌های بدون استفاده</a>
            </div>
        </div>

        <!-- جستجو و فیلتر -->
        <form method="get" class="admin-toolbar">

            <input type="search" name="q" value="<?= htmlspecialchars($search) ?>" placeholder="جستجوی نام محصول..." aria-label="جستجوی نام محصول">

            <select name="category" aria-label="دسته‌بندی" onchange="this.form.submit()">
                <option value="">همه‌ی دسته‌ها</option>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?= (int) $cat['id'] ?>" <?= $selected_category == $cat['id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars(category_indented_name($cat)) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <select name="stock" aria-label="وضعیت موجودی" onchange="this.form.submit()">
                <?php foreach ($stock_options as $value => $label): ?>
                    <option value="<?= $value ?>" <?= $stock_filter === $value ? 'selected' : '' ?>><?= $label ?></option>
                <?php endforeach; ?>
            </select>

            <button type="submit" class="btn">جستجو</button>

            <?php if ($has_filters): ?>
                <a href="index.php" class="admin-filter-clear">پاک کردن فیلترها</a>
            <?php endif; ?>

            <span class="admin-toolbar-count">
                <?= number_format($total) ?> محصول<?= $has_filters ? ' (از ' . number_format($total_all) . ' محصول)' : '' ?>
            </span>

        </form>

        <table class="admin-table">
            <thead>
                <tr>
                    <th>عکس</th>
                    <th>نام محصول</th>
                    <th>دسته‌بندی</th>
                    <th>قیمت</th>
                    <th>موجودی</th>
                    <th>عملیات</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($products as $product): ?>
                    <?php $has_discount = !empty($product['old_price']) && $product['old_price'] > $product['price']; ?>
                    <tr>
                        <td><img src="../<?= htmlspecialchars($product['image']) ?>" alt="" class="admin-thumb"></td>
                        <td>
                            <?= htmlspecialchars($product['name']) ?>
                            <?php if ($product['colors_count'] > 0): ?>
                                <span class="stock-badge stock-ok"><?= (int) $product['colors_count'] ?> رنگ</span>
                            <?php endif; ?>
                        </td>
                        <td><?= htmlspecialchars($product['category_name'] ?? '—') ?></td>
                        <td>
                            <?php if ($has_discount): ?>
                                <span class="admin-old-price"><?= number_format($product['old_price']) ?></span>
                            <?php endif; ?>
                            <?= number_format($product['price']) ?> تومان
                        </td>
                        <td>
                            <?php if ($product['stock'] <= 0): ?>
                                <span class="stock-badge stock-out">ناموجود</span>
                            <?php elseif ($product['stock'] <= LOW_STOCK_LIMIT): ?>
                                <span class="stock-badge stock-low"><?= (int) $product['stock'] ?> عدد (کم)</span>
                            <?php else: ?>
                                <span class="stock-badge stock-ok"><?= (int) $product['stock'] ?> عدد</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div class="admin-actions">
                                <a href="edit.php?id=<?= (int) $product['id'] ?>">ویرایش</a>
                                <a href="../product.php?id=<?= (int) $product['id'] ?>" target="_blank" rel="noopener">مشاهده ↗</a>
                                <?= admin_action_form(
                                    'delete.php',
                                    ['id' => $product['id'], 'return' => $return_url],
                                    'حذف',
                                    'مطمئنی می‌خوای این محصول حذف بشه؟',
                                    'admin-delete-link'
                                ) ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>

                <?php if (empty($products)): ?>
                    <tr>
                        <td colspan="6" style="text-align: center;">
                            <?= $has_filters ? 'محصولی با این فیلترها پیدا نشد.' : 'هنوز محصولی اضافه نکردی.' ?>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <?= admin_pagination($page, $pages, 'index.php', $state) ?>

    </div>

</body>

</html>
