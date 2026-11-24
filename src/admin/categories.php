<?php
require 'auth-check.php';
require '../config.php';
require_once '../categories.php';

const CATEGORY_PRODUCTS_PER_PAGE = 15;

$tree = category_tree($pdo);

// ---------- سطحی که الان بازه: ?parent=آیدی (بدون parent یعنی دسته‌بندی‌های اصلی) ----------
$current_id = isset($_GET['parent']) && is_string($_GET['parent']) && ctype_digit($_GET['parent']) ? (int) $_GET['parent'] : 0;
$current = $current_id > 0 ? category_find_node($tree, $current_id) : null;

if ($current_id > 0 && $current === null) {
    header('Location: categories.php');
    exit;
}

$path = $current ? category_path($tree, $current_id) : [];
$level_nodes = $current ? $current['children'] : $tree;
$level_depth = $current ? (int) $current['depth'] + 1 : 1;
$level_url = admin_url('categories.php', ['parent' => $current ? $current['id'] : '']);

// ---------- دکمه‌ی «ساخت دسته‌های قطعات کامپیوتر» (فقط توی سطح دسته‌بندی‌های اصلی) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['do'] ?? '') === 'setup_pc') {
    if (!csrf_valid()) {
        flash_set('error', 'نشست منقضی شده؛ صفحه رو رفرش کن و دوباره امتحان کن.');
    } else {
        $result = pc_setup_apply($pdo);

        if ($result['log']) {
            flash_set('success', 'دسته‌های «' . PC_ROOT_NAME . '» آماده شد: ' . implode('، ', $result['log']) . '.');
        }

        if ($result['problems']) {
            flash_set('error', implode(' | ', $result['problems']));
        }
    }

    header('Location: categories.php');
    exit;
}

// پیشنهاد ساخت دسته‌های «قطعات کامپیوتر»؛ فقط وقتی نشون داده می‌شه که حداقل دو کار باقی مونده باشه
$pc_plan = $current ? null : pc_setup_plan($pdo);
$pc_labels = ['create' => 'ساخته می‌شه', 'move' => 'با محصولاتش منتقل می‌شه', 'tile' => 'کاشی صفحه اصلی فعال می‌شه'];
$pc_todo = [];

if ($pc_plan) {
    if ($pc_plan['root'] === null) {
        $pc_todo[] = '«' . PC_ROOT_NAME . '» (ساخته می‌شه)';
    }

    foreach ($pc_plan['items'] as $step) {
        if ($step['action'] !== 'ok') {
            $pc_todo[] = $step['item']['name'] . ' (' . $pc_labels[$step['action']] . ')';
        }
    }
}

// ---------- افزودن دسته‌بندی به همین سطح ----------
$error = '';
$form = [
    'name'         => '',
    'slug'         => '',
    'sort_order'   => '0',
    'show_on_home' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $form['name'] = trim((string) ($_POST['name'] ?? ''));
    $form['slug'] = strtolower(trim((string) ($_POST['slug'] ?? '')));
    $form['sort_order'] = trim((string) ($_POST['sort_order'] ?? '0'));
    $form['show_on_home'] = !empty($_POST['show_on_home']) ? '1' : '';

    $parent_id = $current ? (int) $current['id'] : null;

    if (!csrf_valid()) {
        $error = 'نشست منقضی شده؛ صفحه رو رفرش کن و دوباره امتحان کن.';
    } elseif (!preg_match('/^-?\d{1,6}$/', $form['sort_order'])) {
        $error = 'ترتیب باید یه عدد باشه (مثلاً ۰، ۱، ۲).';
    } elseif ($error = category_validate($pdo, $tree, $form['name'], $form['slug'], $parent_id)) {
        // پیام خطا توی خود شرط ست شد
    } else {
        try {
            // آدرس (slug) خالی بود: اول با یه مقدار موقت ذخیره می‌شه، بعد از گرفتن آیدی، آدرس نهایی (مثلاً c12) ساخته می‌شه
            $slug = $form['slug'] !== '' ? $form['slug'] : 'tmp-' . bin2hex(random_bytes(6));

            $stmt = $pdo->prepare("
                INSERT INTO categories (name, slug, parent_id, sort_order, show_on_home)
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmt->execute([$form['name'], $slug, $parent_id, (int) $form['sort_order'], $form['show_on_home'] === '1' ? 1 : 0]);
            $new_id = (int) $pdo->lastInsertId();

            if ($form['slug'] === '') {
                $final_slug = 'c' . $new_id;

                $stmt = $pdo->prepare("SELECT COUNT(*) FROM categories WHERE slug = ?");
                $stmt->execute([$final_slug]);

                if ((int) $stmt->fetchColumn() > 0) {
                    $final_slug .= '-' . bin2hex(random_bytes(2));
                }

                $stmt = $pdo->prepare("UPDATE categories SET slug = ? WHERE id = ?");
                $stmt->execute([$final_slug, $new_id]);
            }

            flash_set('success', 'دسته‌بندی «' . $form['name'] . '» اضافه شد.');
            header('Location: ' . $level_url);
            exit;
        } catch (PDOException $e) {
            error_log('category insert error: ' . $e->getMessage());
            $error = 'ذخیره‌ی دسته‌بندی با خطا مواجه شد.';
        }
    }
}

// ---------- تعداد محصولات هر دسته (مستقیم) و مجموع محصولات هر دسته با زیرشاخه‌هاش ----------
$product_counts = $pdo->query("SELECT category_id, COUNT(*) FROM products GROUP BY category_id")->fetchAll(PDO::FETCH_KEY_PAIR);

$subtree_total = function (array $node) use ($tree, $product_counts): int {
    $sum = 0;

    foreach (category_descendant_ids($tree, (int) $node['id']) as $category_id) {
        $sum += (int) ($product_counts[$category_id] ?? 0);
    }

    return $sum;
};

$all_categories = category_flat($tree);

// ---------- محصولاتی که مستقیم توی همین دسته هستن (برای جابه‌جا کردن بین دسته‌ها) ----------
$products = [];
$products_total = 0;
$product_pages = 1;
$product_page = 1;

if ($current) {
    $products_total = (int) ($product_counts[$current['id']] ?? 0);
    $product_pages = max(1, (int) ceil($products_total / CATEGORY_PRODUCTS_PER_PAGE));

    $raw_page = isset($_GET['page']) && is_string($_GET['page']) ? $_GET['page'] : '';
    $product_page = ctype_digit($raw_page) ? min(max(1, (int) $raw_page), $product_pages) : 1;

    $stmt = $pdo->prepare("
        SELECT id, name, price, stock, image
        FROM products
        WHERE category_id = ?
        ORDER BY id DESC
        LIMIT " . CATEGORY_PRODUCTS_PER_PAGE . " OFFSET " . (($product_page - 1) * CATEGORY_PRODUCTS_PER_PAGE)
    );
    $stmt->execute([$current['id']]);
    $products = $stmt->fetchAll();
}

$add_title = $current ? 'افزودن زیرمجموعه به «' . $current['name'] . '»' : 'افزودن دسته‌بندی اصلی';
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>دسته‌بندی‌ها - Varto Game</title>
    <link rel="stylesheet" href="../style.css?v=<?= @filemtime(__DIR__ . '/../style.css') ?>">
</head>

<body class="admin-page">

    <?php require 'admin-nav.php'; ?>

    <div class="admin-wrapper">

        <div class="admin-topbar">
            <h1>دسته‌بندی‌ها</h1>
            <a href="<?= htmlspecialchars($level_url) ?>#add-category" class="btn admin-add-btn">
                <?= $current ? '+ زیرمجموعه‌ی جدید' : '+ دسته‌بندی اصلی جدید' ?>
            </a>
        </div>

        <!-- مسیر: دسته‌بندی‌ها ‹ قطعات کامپیوتر ‹ مادربرد -->
        <nav class="admin-breadcrumb" aria-label="مسیر دسته‌بندی">
            <?php if ($path): ?>
                <a href="categories.php">دسته‌بندی‌های اصلی</a>

                <?php foreach ($path as $index => $crumb): ?>
                    <span class="admin-breadcrumb-sep">‹</span>

                    <?php if ($index < count($path) - 1): ?>
                        <a href="categories.php?parent=<?= (int) $crumb['id'] ?>"><?= htmlspecialchars($crumb['name']) ?></a>
                    <?php else: ?>
                        <strong><?= htmlspecialchars($crumb['name']) ?></strong>
                    <?php endif; ?>
                <?php endforeach; ?>
            <?php else: ?>
                <strong>دسته‌بندی‌های اصلی</strong>
            <?php endif; ?>
        </nav>

        <?php if ($pc_plan && $pc_plan['pending'] >= 2): ?>
            <!-- پیشنهاد: ساخت یکجای زیرمجموعه‌های «قطعات کامپیوتر» با کاشی صفحه اصلی -->
            <form method="post" action="categories.php" class="admin-bulk-bar" style="margin: 0 0 18px;">
                <?= csrf_field() ?>
                <input type="hidden" name="do" value="setup_pc">

                <span>
                    دسته‌های «<?= PC_ROOT_NAME ?>» (پردازنده، مادربرد، رم، کارت گرافیک، پاور، حافظه ذخیره‌سازی، خنک‌کننده) هنوز کامل نیستن.
                    <small style="font-weight: 500; color: #8b929c;"><?= htmlspecialchars(implode('، ', $pc_todo)) ?></small>
                </span>

                <button type="submit" class="btn">ساخت دسته‌ها با کاشی صفحه اصلی</button>
            </form>
        <?php endif; ?>

        <!-- ===== جدول همین سطح ===== -->
        <h2 class="admin-level-title">
            <?= $current ? 'زیرمجموعه‌های «' . htmlspecialchars($current['name']) . '»' : 'دسته‌بندی‌های اصلی' ?>
            <small>سطح <?= $level_depth ?> · <?= count($level_nodes) ?> مورد</small>
        </h2>

        <table class="admin-table">
            <thead>
                <tr>
                    <th class="admin-check-col"><input type="checkbox" id="selectAllCategories" aria-label="انتخاب همه"></th>
                    <th>نام</th>
                    <th>آدرس</th>
                    <th>محتوای دسته</th>
                    <th>ترتیب</th>
                    <th>صفحه اصلی</th>
                    <th>عملیات</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($level_nodes as $node): ?>
                    <?php
                    $children_count = count($node['children']);
                    $direct_products = (int) ($product_counts[$node['id']] ?? 0);
                    $total_products = $subtree_total($node);
                    ?>
                    <tr>
                        <td class="admin-check-col"><input type="checkbox" name="ids[]" value="<?= (int) $node['id'] ?>" form="move-form" aria-label="انتخاب «<?= htmlspecialchars($node['name']) ?>»"></td>

                        <td>
                            <a href="categories.php?parent=<?= (int) $node['id'] ?>" class="admin-name-link" title="باز کردن این دسته">
                                <?= htmlspecialchars($node['name']) ?> <span class="admin-name-arrow">‹</span>
                            </a>
                        </td>

                        <td dir="ltr" style="text-align: right;"><?= htmlspecialchars($node['slug']) ?></td>

                        <td>
                            <?php if ($children_count > 0): ?>
                                <span class="admin-count-badge"><?= $children_count ?> زیرمجموعه</span>

                                <?php if ($direct_products > 0): ?>
                                    <span class="admin-count-muted">+ <?= $direct_products ?> محصول مستقیم</span>
                                <?php endif; ?>

                                <?php if ($total_products > 0): ?>
                                    <span class="admin-count-muted">(جمعاً <?= $total_products ?> محصول)</span>
                                <?php endif; ?>
                            <?php elseif ($direct_products > 0): ?>
                                <span class="admin-count-badge admin-count-products"><?= $direct_products ?> محصول</span>
                            <?php else: ?>
                                <span class="admin-count-muted">خالی</span>
                            <?php endif; ?>
                        </td>

                        <td><?= (int) $node['sort_order'] ?></td>
                        <td><?= (int) $node['show_on_home'] === 1 ? '✓' : '—' ?></td>

                        <td>
                            <div class="admin-actions">
                                <a href="category-edit.php?id=<?= (int) $node['id'] ?>">ویرایش</a>
                                <?php if ($node['depth'] < CATEGORY_MAX_DEPTH): ?>
                                    <a href="categories.php?parent=<?= (int) $node['id'] ?>#add-category">+ زیرمجموعه</a>
                                <?php endif; ?>
                                <?= admin_action_form(
                                    'category-delete.php',
                                    ['id' => $node['id'], 'return' => $level_url],
                                    'حذف',
                                    'مطمئنی می‌خوای دسته‌ی «' . $node['name'] . '» حذف بشه؟',
                                    'admin-delete-link'
                                ) ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>

                <?php if (empty($level_nodes)): ?>
                    <tr>
                        <td colspan="7" style="text-align: center;">
                            <?= $current ? 'این دسته هنوز زیرمجموعه‌ای نداره.' : 'هنوز دسته‌بندی‌ای ساخته نشده.' ?>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <?php if ($level_nodes): ?>
            <!-- انتقال گروهی دسته‌های همین سطح -->
            <form method="post" action="category-move.php" id="move-form" class="admin-bulk-bar">
                <?= csrf_field() ?>
                <input type="hidden" name="return" value="<?= htmlspecialchars($level_url) ?>">

                <span>دسته‌های تیک‌خورده رو ببر زیر:</span>

                <select name="parent_id" aria-label="والد جدید">
                    <option value="">— هیچ‌کدوم (تبدیل به دسته‌بندی اصلی) —</option>
                    <?php foreach ($all_categories as $cat): ?>
                        <option value="<?= (int) $cat['id'] ?>" <?= $cat['depth'] >= CATEGORY_MAX_DEPTH ? 'disabled' : '' ?>>
                            <?= htmlspecialchars(category_indented_name($cat)) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <button type="submit" class="btn">انتقال</button>
            </form>
        <?php endif; ?>

        <!-- ===== فرم افزودن به همین سطح ===== -->
        <?php if ($error): ?>
            <p class="admin-error"><?= htmlspecialchars($error) ?></p>
        <?php endif; ?>

        <?php if ($level_depth <= CATEGORY_MAX_DEPTH): ?>
            <form method="post" action="<?= htmlspecialchars($level_url) ?>" class="admin-form admin-form-wide admin-form-compact" id="add-category">
                <?= csrf_field() ?>

                <span class="admin-images-title"><?= htmlspecialchars($add_title) ?></span>

                <div class="admin-form-grid">

                    <div class="admin-field admin-col-3">
                        <label for="name">نام دسته‌بندی</label>
                        <input type="text" id="name" name="name" value="<?= htmlspecialchars($form['name']) ?>" maxlength="100" placeholder="<?= $current ? 'مثلاً: سری 800' : 'مثلاً: قطعات کامپیوتر' ?>" required>
                    </div>

                    <div class="admin-field admin-col-3">
                        <label for="slug">آدرس انگلیسی (اختیاری)</label>
                        <input type="text" id="slug" name="slug" value="<?= htmlspecialchars($form['slug']) ?>" maxlength="100" placeholder="motherboard-800" dir="ltr">
                    </div>

                    <div class="admin-field admin-col-3">
                        <label for="sort_order">ترتیب نمایش</label>
                        <input type="number" id="sort_order" name="sort_order" value="<?= htmlspecialchars($form['sort_order']) ?>">
                    </div>

                    <div class="admin-field admin-field-check admin-col-3">
                        <label class="admin-check">
                            <input type="checkbox" name="show_on_home" value="1" <?= $form['show_on_home'] === '1' ? 'checked' : '' ?>>
                            <span>کاشی صفحه اصلی</span>
                        </label>
                    </div>

                </div>

                <p class="account-hint">
                    آدرس خالی بمونه، خودش ساخته می‌شه. «ترتیب نمایش»: عدد کمتر، بالاتر می‌آد.
                    <?= $current ? 'برای ساختن یه سطح پایین‌تر، اول روی اسم یکی از زیرمجموعه‌ها بزن.' : '' ?>
                </p>

                <div class="admin-form-actions">
                    <button type="submit" class="btn"><?= $current ? 'افزودن زیرمجموعه' : 'افزودن دسته‌بندی اصلی' ?></button>
                </div>

            </form>
        <?php else: ?>
            <p class="account-hint">به حداکثر سطح مجاز (<?= CATEGORY_MAX_DEPTH ?>) رسیدی؛ زیر این دسته نمی‌شه دسته‌ی جدید ساخت.</p>
        <?php endif; ?>

        <!-- ===== محصولات مستقیم همین دسته (برای عوض کردن دسته‌شون) ===== -->
        <?php if ($current): ?>

            <h2 class="admin-level-title">
                محصولات «<?= htmlspecialchars($current['name']) ?>»
                <small><?= $products_total ?> محصول مستقیم</small>
            </h2>

            <?php if (empty($products)): ?>
                <p class="admin-empty-box">
                    <?= $current['children'] ? 'هیچ محصولی مستقیم توی این دسته نیست؛ محصولات توی زیرمجموعه‌هاش هستن.' : 'هنوز محصولی توی این دسته نیست.' ?>
                </p>
            <?php else: ?>

                <table class="admin-table">
                    <thead>
                        <tr>
                            <th class="admin-check-col"><input type="checkbox" id="selectAllProducts" aria-label="انتخاب همه"></th>
                            <th>عکس</th>
                            <th>نام محصول</th>
                            <th>قیمت (تومان)</th>
                            <th>موجودی</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($products as $product): ?>
                            <tr>
                                <td class="admin-check-col"><input type="checkbox" name="ids[]" value="<?= (int) $product['id'] ?>" form="move-products-form" aria-label="انتخاب «<?= htmlspecialchars($product['name']) ?>»"></td>
                                <td><img src="../<?= htmlspecialchars($product['image']) ?>" alt="" class="admin-thumb"></td>
                                <td><a href="edit.php?id=<?= (int) $product['id'] ?>" class="admin-name-link"><?= htmlspecialchars($product['name']) ?></a></td>
                                <td><?= number_format((int) $product['price']) ?></td>
                                <td><?= (int) $product['stock'] ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <?= admin_pagination($product_page, $product_pages, 'categories.php', ['parent' => $current['id']]) ?>

                <form method="post" action="category-products-move.php" id="move-products-form" class="admin-bulk-bar">
                    <?= csrf_field() ?>
                    <input type="hidden" name="return" value="<?= htmlspecialchars(admin_url('categories.php', ['parent' => $current['id'], 'page' => $product_page > 1 ? $product_page : ''])) ?>">

                    <span>محصولات تیک‌خورده رو ببر به دسته‌ی:</span>

                    <select name="category_id" aria-label="دسته‌ی مقصد" required>
                        <option value="">— انتخاب کن —</option>
                        <?php foreach ($all_categories as $cat): ?>
                            <option value="<?= (int) $cat['id'] ?>" <?= (int) $cat['id'] === (int) $current['id'] ? 'disabled' : '' ?>>
                                <?= htmlspecialchars(category_indented_name($cat)) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <button type="submit" class="btn">انتقال محصولات</button>
                </form>

            <?php endif; ?>

        <?php endif; ?>

    </div>

    <script>
        // تیک «انتخاب همه» بالای جدول‌ها
        function bindSelectAll(masterId, boxName) {
            var master = document.getElementById(masterId);
            if (!master) return;

            master.addEventListener('change', function (e) {
                document.querySelectorAll('input[name="' + boxName + '"]').forEach(function (box) {
                    if (box.getAttribute('form') === (masterId === 'selectAllProducts' ? 'move-products-form' : 'move-form')) {
                        box.checked = e.target.checked;
                    }
                });
            });
        }

        bindSelectAll('selectAllCategories', 'ids[]');
        bindSelectAll('selectAllProducts', 'ids[]');
    </script>

</body>

</html>
