<?php
require 'auth-check.php';
require '../config.php';
require_once '../categories.php';

$section_id = isset($_GET['id']) && is_string($_GET['id']) && ctype_digit($_GET['id']) ? (int) $_GET['id'] : 0;

$stmt = $pdo->prepare("SELECT * FROM sections WHERE id = ?");
$stmt->execute([$section_id]);
$section = $stmt->fetch();

if (!$section) {
    die('ردیف یافت نشد.');
}

$error = '';
$posted_ids = [];

// محصول‌های فعلی این ردیف (برای تعداد و جایگاه پیش‌فرض)
$stmt = $pdo->prepare("SELECT COUNT(*) FROM section_products WHERE section_id = ?");
$stmt->execute([$section_id]);
$current_count = (int) $stmt->fetchColumn();

// افزودن یک یا چند محصول به این ردیف
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // شناسه‌های انتخاب‌شده (تکراری‌ها و مقدارهای نامعتبر حذف می‌شن؛ ترتیب انتخاب حفظ می‌شه)
    $raw_ids = $_POST['product_ids'] ?? [];
    $ids = [];

    if (is_array($raw_ids)) {
        foreach ($raw_ids as $value) {
            if (is_string($value) && ctype_digit($value) && (int) $value > 0) {
                $ids[(int) $value] = true;
            }
        }
    }

    $ids = array_keys($ids);
    $posted_ids = $ids;

    $raw_position = isset($_POST['position']) && is_string($_POST['position']) ? trim($_POST['position']) : '';
    $start_position = preg_match('/^-?\d{1,6}$/', $raw_position) ? (int) $raw_position : $current_count;

    if (!csrf_valid()) {
        $error = 'نشست منقضی شده؛ صفحه رو رفرش کن و دوباره امتحان کن.';
    } elseif (!$ids) {
        $error = 'حداقل یه محصول انتخاب کن.';
    } elseif (count($ids) > 100) {
        $error = 'در هر بار حداکثر ۱۰۰ محصول رو می‌تونی اضافه کنی.';
    } else {
        // فقط محصول‌هایی که وجود دارن و هنوز توی این ردیف نیستن
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $pdo->prepare("
            SELECT id FROM products
            WHERE id IN ($placeholders)
              AND id NOT IN (SELECT product_id FROM section_products WHERE section_id = ?)
        ");
        $stmt->execute(array_merge($ids, [$section_id]));
        $valid = array_flip(array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN)));
        $to_add = array_values(array_filter($ids, function ($id) use ($valid) {
            return isset($valid[$id]);
        }));

        if (!$to_add) {
            $error = 'محصول‌های انتخاب‌شده معتبر نیستن یا از قبل توی این ردیف هستن.';
        } else {
            $pdo->beginTransaction();

            try {
                $stmt = $pdo->prepare("INSERT INTO section_products (section_id, product_id, position) VALUES (?, ?, ?)");

                foreach ($to_add as $offset => $product_id) {
                    $stmt->execute([$section_id, $product_id, $start_position + $offset]);
                }

                $pdo->commit();
            } catch (PDOException $e) {
                $pdo->rollBack();
                error_log('Section products insert failed: ' . $e->getMessage());
                $to_add = [];
                $error = 'افزودن محصول‌ها با خطا مواجه شد.';
            }

            if ($to_add) {
                $skipped = count($ids) - count($to_add);
                flash_set('success', count($to_add) . ' محصول به ردیف اضافه شد.' . ($skipped > 0 ? ' (' . $skipped . ' محصول از قبل توی ردیف بود یا معتبر نبود)' : ''));
                header('Location: section-products.php?id=' . $section_id);
                exit;
            }
        }
    }
}

// محصولات فعلی این ردیف، به ترتیب جایگاه
$stmt = $pdo->prepare("
    SELECT section_products.id AS link_id, section_products.position, products.*
    FROM section_products
    JOIN products ON section_products.product_id = products.id
    WHERE section_products.section_id = ?
    ORDER BY section_products.position
");
$stmt->execute([$section_id]);
$current_products = $stmt->fetchAll();

// محصولاتی که هنوز توی این ردیف نیستن (برای انتخاب): جدیدترین اول
$stmt = $pdo->prepare("
    SELECT products.id, products.name, products.image, products.price, products.category_id,
           categories.name AS category_name
    FROM products
    LEFT JOIN categories ON categories.id = products.category_id
    WHERE products.id NOT IN (SELECT product_id FROM section_products WHERE section_id = ?)
    ORDER BY products.id DESC
");
$stmt->execute([$section_id]);
$available_products = $stmt->fetchAll();

// لیست دسته‌بندی‌ها برای فیلتر (با تورفتگی زیرشاخه‌ها) و تعداد محصول قابل انتخاب هر دسته
$tree = category_tree($pdo);
$category_options = [];
$descendants = [];

function picker_flatten_categories(array $nodes, int $depth, array &$out): void
{
    foreach ($nodes as $node) {
        $out[] = ['id' => (int) $node['id'], 'name' => $node['name'], 'depth' => $depth];
        picker_flatten_categories($node['children'], $depth + 1, $out);
    }
}

picker_flatten_categories($tree, 0, $category_options);

foreach ($category_options as $i => $option) {
    // انتخاب یه دسته، محصول‌های زیرشاخه‌هاش رو هم نشون می‌ده
    $descendants[$option['id']] = category_descendant_ids($tree, $option['id']);
    $category_options[$i]['count'] = count(array_filter($available_products, function ($p) use ($descendants, $option) {
        return in_array((int) $p['category_id'], $descendants[$option['id']], true);
    }));
}
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>محصولات ردیف «<?= htmlspecialchars($section['title']) ?>» - Varto Game</title>
    <link rel="stylesheet" href="../style.css?v=<?= @filemtime(__DIR__ . '/../style.css') ?>">
</head>

<body class="admin-page">

    <?php require 'admin-nav.php'; ?>

    <div class="admin-wrapper">

        <div class="admin-topbar">
            <h1>محصولات ردیف «<?= htmlspecialchars($section['title']) ?>»</h1>
            <div class="admin-topbar-actions">
                <a href="sections.php" class="btn admin-cancel-btn">بازگشت به ردیف‌ها</a>
            </div>
        </div>

        <p class="account-hint">
            <?= $current_count ?> محصول توی این ردیفه.
            صفحه اصلی فقط ۱۰ محصول اول (به ترتیب جایگاه) رو نشون می‌ده؛ بقیه توی لینک «مشاهده بیشتر» دیده می‌شن.
        </p>

        <table class="admin-table">
            <thead>
                <tr>
                    <th>عکس</th>
                    <th>نام محصول</th>
                    <th>جایگاه</th>
                    <th>عملیات</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($current_products as $product): ?>
                    <tr>
                        <td><img src="../<?= htmlspecialchars($product['image']) ?>" alt="" class="admin-thumb"></td>
                        <td><?= htmlspecialchars($product['name']) ?></td>
                        <td><?= (int) $product['position'] ?></td>
                        <td>
                            <div class="admin-actions">
                                <?= admin_action_form(
                                    'section-product-remove.php',
                                    ['link_id' => $product['link_id'], 'section_id' => $section_id],
                                    'حذف از این ردیف',
                                    'این محصول از ردیف برداشته بشه؟ (خود محصول پاک نمی‌شه)',
                                    'admin-delete-link'
                                ) ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>

                <?php if (empty($current_products)): ?>
                    <tr>
                        <td colspan="4" style="text-align: center;">هنوز محصولی به این ردیف اضافه نشده.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <h2 class="admin-section-heading">افزودن محصول به این ردیف</h2>

        <?php if ($error): ?>
            <p class="admin-error"><?= htmlspecialchars($error) ?></p>
        <?php endif; ?>

        <?php if (empty($available_products)): ?>
            <p class="admin-empty-box">همه‌ی محصول‌های فروشگاه از قبل توی این ردیف هستن.</p>
        <?php else: ?>

            <form method="post" class="picker-form">
                <?= csrf_field() ?>

                <!-- فیلتر دسته‌بندی و جستجو -->
                <div class="picker-filters">
                    <select id="pickerCategory" aria-label="فیلتر دسته‌بندی">
                        <option value="">همه‌ی دسته‌بندی‌ها (<?= count($available_products) ?>)</option>
                        <?php foreach ($category_options as $option): ?>
                            <option value="<?= $option['id'] ?>"><?= str_repeat('— ', $option['depth']) . htmlspecialchars($option['name']) ?> (<?= $option['count'] ?>)</option>
                        <?php endforeach; ?>
                    </select>

                    <input type="search" id="pickerSearch" placeholder="جستجوی نام یا کد محصول..." autocomplete="off" aria-label="جستجوی محصول">
                </div>

                <div class="picker-toolbar">
                    <span><strong id="pickerShown"><?= count($available_products) ?></strong> محصول نمایش داده می‌شه ·
                        <strong id="pickerSelected">0</strong> انتخاب‌شده</span>
                    <span class="picker-tools">
                        <button type="button" class="admin-link-btn" id="pickerSelectVisible">انتخاب همه‌ی نتیجه‌ها</button>
                        <button type="button" class="admin-link-btn" id="pickerClear">پاک کردن انتخاب</button>
                    </span>
                </div>

                <ul class="picker-list" id="pickerList" data-descendants="<?= htmlspecialchars(json_encode($descendants), ENT_QUOTES) ?>">
                    <?php foreach ($available_products as $p): ?>
                        <li class="picker-item" data-id="<?= (int) $p['id'] ?>" data-cat="<?= (int) $p['category_id'] ?>"
                            data-name="<?= htmlspecialchars($p['name']) ?>">
                            <label>
                                <input type="checkbox" name="product_ids[]" value="<?= (int) $p['id'] ?>"
                                    <?= in_array((int) $p['id'], $posted_ids, true) ? 'checked' : '' ?>>
                                <?php if (!empty($p['image'])): ?>
                                    <img src="../<?= htmlspecialchars($p['image']) ?>" alt="" class="picker-thumb" loading="lazy">
                                <?php else: ?>
                                    <span class="picker-thumb picker-thumb-empty">بدون عکس</span>
                                <?php endif; ?>
                                <span class="picker-info">
                                    <span class="picker-name"><?= htmlspecialchars($p['name']) ?></span>
                                    <small>کد <?= (int) $p['id'] ?><?= $p['category_name'] ? ' · ' . htmlspecialchars($p['category_name']) : '' ?> · <?= number_format((int) $p['price']) ?> تومان</small>
                                </span>
                            </label>
                        </li>
                    <?php endforeach; ?>
                </ul>

                <p class="picker-empty" id="pickerEmpty" hidden>محصولی با این شرایط پیدا نشد. اسم یا دسته‌بندی دیگه‌ای امتحان کن.</p>

                <div class="picker-submit">
                    <div>
                        <label for="position">جایگاه شروع</label>
                        <input type="number" id="position" name="position" value="<?= $current_count ?>" required>
                        <small>عدد کوچیک‌تر = سمت راست‌تر / جلوتر. اگه چند محصول انتخاب کنی، پشت‌سرهم از همین عدد شماره می‌خورن.</small>
                    </div>
                    <button type="submit" class="btn">افزودن انتخاب‌شده‌ها به ردیف</button>
                </div>
            </form>

            <script>
                // فیلتر دسته‌بندی + جستجو + شمارنده‌ی انتخاب (همه‌ی محصول‌ها توی صفحه هستن و فقط نمایش‌شون فیلتر می‌شه)
                (function () {
                    var list = document.getElementById('pickerList');
                    var catSelect = document.getElementById('pickerCategory');
                    var search = document.getElementById('pickerSearch');
                    var shownEl = document.getElementById('pickerShown');
                    var selectedEl = document.getElementById('pickerSelected');
                    var emptyEl = document.getElementById('pickerEmpty');
                    if (!list) return;

                    var items = Array.prototype.slice.call(list.querySelectorAll('.picker-item'));
                    var descendants = JSON.parse(list.getAttribute('data-descendants') || '{}');

                    // حروف عربی و اعداد فارسی/عربی رو یکسان می‌کنه تا جستجو درست جواب بده
                    function normalize(text) {
                        return String(text)
                            .replace(/ي/g, 'ی').replace(/ك/g, 'ک')
                            .replace(/[۰-۹]/g, function (d) { return '۰۱۲۳۴۵۶۷۸۹'.indexOf(d); })
                            .replace(/[٠-٩]/g, function (d) { return '٠١٢٣٤٥٦٧٨٩'.indexOf(d); })
                            .toLowerCase().replace(/\s+/g, ' ').trim();
                    }

                    items.forEach(function (item) {
                        item.searchText = normalize(item.getAttribute('data-name') + ' ' + item.getAttribute('data-id'));
                    });

                    function applyFilters() {
                        var terms = normalize(search.value).split(' ').filter(Boolean);
                        var allowed = catSelect.value ? descendants[catSelect.value] : null;
                        var shown = 0;

                        items.forEach(function (item) {
                            var ok = !allowed || allowed.indexOf(parseInt(item.getAttribute('data-cat'), 10)) !== -1;

                            for (var i = 0; ok && i < terms.length; i++) {
                                if (item.searchText.indexOf(terms[i]) === -1) ok = false;
                            }

                            item.hidden = !ok;
                            if (ok) shown++;
                        });

                        shownEl.textContent = shown;
                        emptyEl.hidden = shown !== 0;
                    }

                    function updateSelected() {
                        var count = 0;

                        items.forEach(function (item) {
                            var checked = item.querySelector('input').checked;
                            item.classList.toggle('is-checked', checked);
                            if (checked) count++;
                        });

                        selectedEl.textContent = count;
                    }

                    catSelect.addEventListener('change', applyFilters);
                    search.addEventListener('input', applyFilters);
                    list.addEventListener('change', updateSelected);

                    document.getElementById('pickerSelectVisible').addEventListener('click', function () {
                        items.forEach(function (item) { if (!item.hidden) item.querySelector('input').checked = true; });
                        updateSelected();
                    });

                    document.getElementById('pickerClear').addEventListener('click', function () {
                        items.forEach(function (item) { item.querySelector('input').checked = false; });
                        updateSelected();
                    });

                    // Enter توی کادر جستجو فرم رو ارسال نکنه
                    search.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });

                    applyFilters();
                    updateSelected();
                })();
            </script>

        <?php endif; ?>

    </div>

</body>

</html>
