<?php
require 'auth-check.php';
require '../config.php';
require_once '../categories.php';

$id = isset($_GET['id']) && is_string($_GET['id']) && ctype_digit($_GET['id']) ? (int) $_GET['id'] : 0;

$tree = category_tree($pdo, true);
$node = category_find_node($tree, $id);

if (!$node) {
    die('دسته‌بندی یافت نشد.');
}

$error = '';
$form = [
    'name'         => $node['name'],
    'slug'         => $node['slug'],
    'parent_id'    => $node['parent_id'] !== null ? (string) $node['parent_id'] : '',
    'sort_order'   => (string) $node['sort_order'],
    'show_on_home' => (int) $node['show_on_home'] === 1 ? '1' : '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $form['name'] = trim((string) ($_POST['name'] ?? ''));
    $form['slug'] = strtolower(trim((string) ($_POST['slug'] ?? '')));
    $form['parent_id'] = (string) ($_POST['parent_id'] ?? '');
    $form['sort_order'] = trim((string) ($_POST['sort_order'] ?? '0'));
    $form['show_on_home'] = !empty($_POST['show_on_home']) ? '1' : '';

    // آدرس نباید خالی بشه (توی لینک‌های سایت استفاده می‌شه)؛ خالی بمونه، همون قبلی می‌مونه
    if ($form['slug'] === '') {
        $form['slug'] = $node['slug'];
    }

    $parent_id = ctype_digit($form['parent_id']) && (int) $form['parent_id'] > 0 ? (int) $form['parent_id'] : null;

    if (!csrf_valid()) {
        $error = 'نشست منقضی شده؛ صفحه رو رفرش کن و دوباره امتحان کن.';
    } elseif (!preg_match('/^-?\d{1,6}$/', $form['sort_order'])) {
        $error = 'ترتیب باید یه عدد باشه (مثلاً ۰، ۱، ۲).';
    } elseif ($error = category_validate($pdo, $tree, $form['name'], $form['slug'], $parent_id, $id)) {
        // پیام خطا توی خود شرط ست شد
    } else {
        try {
            $stmt = $pdo->prepare("
                UPDATE categories
                SET name = ?, slug = ?, parent_id = ?, sort_order = ?, show_on_home = ?
                WHERE id = ?
            ");
            $stmt->execute([$form['name'], $form['slug'], $parent_id, (int) $form['sort_order'], $form['show_on_home'] === '1' ? 1 : 0, $id]);

            flash_set('success', 'دسته‌بندی «' . $form['name'] . '» ذخیره شد.');
            // برمی‌گرده به سطحی که دسته توش قرار گرفته (والد جدیدش)
            header('Location: ' . admin_url('categories.php', ['parent' => $parent_id]));
            exit;
        } catch (PDOException $e) {
            error_log('category update error: ' . $e->getMessage());
            $error = 'ذخیره‌ی دسته‌بندی با خطا مواجه شد.';
        }
    }
}

// گزینه‌های «زیرمجموعه‌ی»: خود دسته و زیرشاخه‌هاش حذف می‌شن (وگرنه حلقه می‌شه)
$excluded_ids = category_descendant_ids($tree, $id);
$categories = category_flat($tree);
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ویرایش دسته‌بندی - Varto Game</title>
    <link rel="stylesheet" href="../style.css?v=<?= @filemtime(__DIR__ . '/../style.css') ?>">
</head>

<body class="admin-page">

    <?php require 'admin-nav.php'; ?>

    <div class="admin-wrapper">

        <h1>ویرایش دسته‌بندی</h1>

        <?php if ($error): ?>
            <p class="admin-error"><?= htmlspecialchars($error) ?></p>
        <?php endif; ?>

        <form method="post" class="admin-form admin-form-wide admin-form-compact">
            <?= csrf_field() ?>

            <div class="admin-form-grid">

                <div class="admin-field admin-col-3">
                    <label for="name">نام دسته‌بندی</label>
                    <input type="text" id="name" name="name" value="<?= htmlspecialchars($form['name']) ?>" maxlength="100" required>
                </div>

                <div class="admin-field admin-col-3">
                    <label for="parent_id">زیرمجموعه‌ی</label>
                    <select id="parent_id" name="parent_id">
                        <option value="">— دسته‌ی اصلی (بدون والد) —</option>
                        <?php foreach ($categories as $cat): ?>
                            <?php if (in_array((int) $cat['id'], $excluded_ids, true)) continue; ?>
                            <option value="<?= (int) $cat['id'] ?>"
                                    <?= $form['parent_id'] === (string) $cat['id'] ? 'selected' : '' ?>
                                    <?= $cat['depth'] >= CATEGORY_MAX_DEPTH ? 'disabled' : '' ?>>
                                <?= htmlspecialchars(category_indented_name($cat)) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="admin-field admin-col-2">
                    <label for="slug">آدرس انگلیسی</label>
                    <input type="text" id="slug" name="slug" value="<?= htmlspecialchars($form['slug']) ?>" maxlength="100" dir="ltr">
                </div>

                <div class="admin-field admin-col-2">
                    <label for="sort_order">ترتیب نمایش</label>
                    <input type="number" id="sort_order" name="sort_order" value="<?= htmlspecialchars($form['sort_order']) ?>">
                </div>

                <div class="admin-field admin-field-check admin-col-2">
                    <label class="admin-check">
                        <input type="checkbox" name="show_on_home" value="1" <?= $form['show_on_home'] === '1' ? 'checked' : '' ?>>
                        <span>کاشی صفحه اصلی</span>
                    </label>
                </div>

            </div>

            <p class="account-hint">
                با عوض کردن «آدرس»، لینک‌های قبلی این دسته (مثلاً توی بوکمارک کاربرها) دیگه کار نمی‌کنن.
                محصولات و زیرشاخه‌های این دسته، با جابه‌جا شدنش، همراهش می‌رن.
            </p>

            <div class="admin-form-actions">
                <button type="submit" class="btn">ذخیره تغییرات</button>
                <a href="<?= htmlspecialchars(admin_url('categories.php', ['parent' => $node['parent_id']])) ?>" class="btn admin-cancel-btn">انصراف</a>
            </div>

        </form>

    </div>

</body>

</html>
