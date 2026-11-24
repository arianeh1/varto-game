<?php
require_once 'auth-check.php';
require_once '../config.php';
require_once '../variants.php';
require_once 'upload-helper.php';
require_once 'colors.php';
require_once '../specs.php';
require_once '../categories.php';
require_once 'specs-editor.php';

ensure_color_schema($pdo);

$id = isset($_GET['id']) && is_string($_GET['id']) && ctype_digit($_GET['id']) ? (int) $_GET['id'] : 0;

$stmt = $pdo->prepare("SELECT * FROM products WHERE id = ?");
$stmt->execute([$id]);
$product = $stmt->fetch();

if (!$product) {
    die('محصول یافت نشد.');
}

// دسته‌ها به‌صورت لیست درختی (زیرشاخه‌ها با تورفتگی)؛ محصول رو می‌شه به هر سطحی وصل کرد
$categories = category_flat(category_tree($pdo));
$error = '';

// رنگ‌های فعلی محصول (با کلید آیدی)
$existing_colors = get_product_colors($pdo, $id);
$existing_by_id = array_column($existing_colors, null, 'id');
$render_colors = $existing_colors;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (empty($_POST) && empty($_FILES)) {
        // وقتی حجم کل فرم از post_max_size بیشتر باشه، PHP همه‌چیز رو دور می‌ریزه
        $error = 'حجم کل فایل‌ها از حد مجاز سرور بیشتره. عکس‌ها رو کوچیک‌تر کن.';
    } elseif (!csrf_valid()) {
        $error = 'نشست منقضی شده؛ صفحه رو رفرش کن و دوباره امتحان کن.';
    } else {

        $name = trim($_POST['name'] ?? '');
        $category_id = $_POST['category_id'] ?? $product['category_id'];
        $price = $_POST['price'] ?? '';
        $old_price = ($_POST['old_price'] ?? '') !== '' ? $_POST['old_price'] : null;
        $description = $_POST['description'] ?? '';
        // مشخصات از جدول فرم (spec_name[] و spec_value[]) به متن «نام: مقدار» تبدیل می‌شه
        $specs = specs_build($_POST['spec_name'] ?? [], $_POST['spec_value'] ?? []);
        $stock = $_POST['stock'] ?? 0;

        $old_image = $product['image'];
        $image = $old_image;          // اگه عکس جدیدی آپلود نشه، همون عکس فعلی می‌مونه
        $new_gallery_paths = [];
        $uploaded_now = [];     // فایل‌هایی که توی همین درخواست آپلود شدن (برای پاک کردن در صورت خطا)
        $files_to_delete = [];  // فایل‌هایی که بعد از ذخیره‌ی موفق باید از پوشه پاک بشن

        // رنگ‌های فرم؛ اگه بعد از ذخیره حداقل یه رنگ مونده باشه، قیمت/موجودی/عکس اصلی از روی رنگ‌ها حساب می‌شن
        $parsed = parse_posted_colors($existing_by_id);
        $render_colors = $parsed['colors'];
        $error = $parsed['error'];

        $active_keys = [];
        foreach ($parsed['colors'] as $k => $col) {
            if (!$col['delete']) {
                $active_keys[] = $k;
            }
        }
        $has_colors = count($active_keys) > 0;

        if ($error === '' && ($name === '' || (!$has_colors && $price === ''))) {
            $error = 'نام و قیمت محصول اجباری هستن.';
        }

        // عکس اصلی جدید (اختیاری، فقط وقتی محصول رنگ نداره)
        if ($error === '' && !$has_colors && isset($_FILES['image']) && $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE) {
            $result = save_uploaded_image($_FILES['image']);

            if ($result['error'] !== '') {
                $error = $result['error'];
            } else {
                $image = $result['path'];
                $uploaded_now[] = $image;
            }
        }

        // عکس‌های جدید گالری (اختیاری، فقط وقتی محصول رنگ نداره)
        if ($error === '' && !$has_colors) {
            foreach (normalize_files_array($_FILES['gallery'] ?? []) as $file) {
                $result = save_uploaded_image($file);

                if ($result['error'] !== '') {
                    $error = $result['error'];
                    break;
                }

                $new_gallery_paths[] = $result['path'];
                $uploaded_now[] = $result['path'];
            }
        }

        // عکس‌های جدید هر رنگ
        if ($error === '' && $has_colors) {
            foreach ($active_keys as $k) {
                foreach ($parsed['colors'][$k]['files'] as $file) {
                    $result = save_uploaded_image($file);

                    if ($result['error'] !== '') {
                        $error = $result['error'];
                        break 2;
                    }

                    $parsed['colors'][$k]['paths'][] = $result['path'];
                    $uploaded_now[] = $result['path'];
                }
            }
        }

        // ذخیره توی دیتابیس
        if ($error === '') {

            if ($has_colors) {
                // خلاصه‌ی رنگ‌ها (بعد از ذخیره‌ی رنگ‌ها دوباره دقیق حساب می‌شه)
                $prices = [];
                $stock = 0;
                foreach ($active_keys as $k) {
                    $prices[] = (int) $parsed['colors'][$k]['price'];
                    $stock += (int) $parsed['colors'][$k]['stock'];
                }
                $price = min($prices);
                $old_price = null;
            }

            $pdo->beginTransaction();

            try {
                $stmt = $pdo->prepare("
                    UPDATE products
                    SET category_id = ?, name = ?, price = ?, old_price = ?, image = ?, description = ?, specs = ?, stock = ?
                    WHERE id = ?
                ");
                $stmt->execute([$category_id, $name, $price, $old_price, $image, $description, $specs, $stock, $id]);

                // عکس‌های گالری که کنارشون تیک «حذف» خورده (مسیر فایلشون رو نگه می‌داریم تا بعد از ذخیره پاک بشه)
                $select_image = $pdo->prepare("SELECT image FROM product_images WHERE id = ? AND product_id = ? AND color_id IS NULL");
                $stmt = $pdo->prepare("DELETE FROM product_images WHERE id = ? AND product_id = ? AND color_id IS NULL");
                foreach ((array) ($_POST['delete_images'] ?? []) as $img_id) {
                    $select_image->execute([(int) $img_id, $id]);
                    $removed_path = $select_image->fetchColumn();

                    if ($removed_path !== false) {
                        $files_to_delete[] = $removed_path;
                    }

                    $stmt->execute([(int) $img_id, $id]);
                }

                // عکس‌های جدید گالری
                $stmt = $pdo->prepare("INSERT INTO product_images (product_id, image) VALUES (?, ?)");
                foreach ($new_gallery_paths as $path) {
                    $stmt->execute([$id, $path]);
                }

                // ---- رنگ‌ها ----
                $select_color_images = $pdo->prepare("SELECT image FROM product_images WHERE color_id = ? AND product_id = ?");
                $position = 0;

                foreach ($parsed['colors'] as $k => $col) {

                    // رنگی که حذفش کردن: عکس‌هاش و خودش پاک می‌شن
                    if ($col['id'] > 0 && $col['delete']) {
                        $select_color_images->execute([$col['id'], $id]);
                        foreach ($select_color_images->fetchAll(PDO::FETCH_COLUMN) as $path) {
                            $files_to_delete[] = $path;
                        }

                        $stmt = $pdo->prepare("DELETE FROM product_images WHERE color_id = ? AND product_id = ?");
                        $stmt->execute([$col['id'], $id]);

                        $stmt = $pdo->prepare("DELETE FROM product_colors WHERE id = ? AND product_id = ?");
                        $stmt->execute([$col['id'], $id]);

                        continue;
                    }

                    $hex = $col['hex'] !== '' ? $col['hex'] : null;
                    $col_old_price = $col['old_price'] !== '' ? $col['old_price'] : null;

                    if ($col['id'] > 0) {
                        $color_id = $col['id'];

                        $stmt = $pdo->prepare("
                            UPDATE product_colors
                            SET name = ?, hex = ?, price = ?, old_price = ?, stock = ?, sort_order = ?
                            WHERE id = ? AND product_id = ?
                        ");
                        $stmt->execute([$col['name'], $hex, $col['price'], $col_old_price, $col['stock'], $position, $color_id, $id]);

                        // عکس‌های این رنگ که تیک «حذف» خوردن
                        $select_image = $pdo->prepare("SELECT image FROM product_images WHERE id = ? AND color_id = ? AND product_id = ?");
                        $stmt = $pdo->prepare("DELETE FROM product_images WHERE id = ? AND color_id = ? AND product_id = ?");
                        foreach ($col['delete_image_ids'] as $img_id) {
                            $select_image->execute([$img_id, $color_id, $id]);
                            $removed_path = $select_image->fetchColumn();

                            if ($removed_path !== false) {
                                $files_to_delete[] = $removed_path;
                            }

                            $stmt->execute([$img_id, $color_id, $id]);
                        }
                    } else {
                        $stmt = $pdo->prepare("
                            INSERT INTO product_colors (product_id, name, hex, price, old_price, stock, sort_order)
                            VALUES (?, ?, ?, ?, ?, ?, ?)
                        ");
                        $stmt->execute([$id, $col['name'], $hex, $col['price'], $col_old_price, $col['stock'], $position]);
                        $color_id = (int) $pdo->lastInsertId();
                    }

                    // عکس‌های جدید این رنگ
                    $stmt = $pdo->prepare("INSERT INTO product_images (product_id, image, color_id) VALUES (?, ?, ?)");
                    foreach ($col['paths'] as $path) {
                        $stmt->execute([$id, $path, $color_id]);
                    }

                    $position++;
                }

                // عکس اصلی نهایی: بدون رنگ همون عکس فعلی/جدیده، با رنگ اولین عکس اولین رنگ
                $final_image = $image;

                if ($has_colors) {
                    sync_product_from_colors($pdo, $id);

                    $stmt = $pdo->prepare("SELECT image FROM products WHERE id = ?");
                    $stmt->execute([$id]);
                    $final_image = $stmt->fetchColumn();
                }

                // اگه عکس اصلی عوض شد، کپی قدیمیش رو هم از گالری پاک می‌کنیم
                // (موقع ساخت جدول گالری، عکس اصلی هر محصول یه‌بار توی گالری کپی شده بود)
                if ($final_image !== $old_image) {
                    $stmt = $pdo->prepare("DELETE FROM product_images WHERE product_id = ? AND image = ? AND color_id IS NULL");
                    $stmt->execute([$id, $old_image]);

                    // فایل عکس اصلی قبلی هم دیگه لازم نیست (اگه هنوز جایی استفاده بشه، پاک نمی‌شه)
                    $files_to_delete[] = $old_image;
                }

                $pdo->commit();

                // بعد از موفق بودن ذخیره، فایل عکس‌های حذف‌شده از پوشه‌ی images پاک می‌شن
                $deleted_files = 0;

                foreach (array_unique($files_to_delete) as $path) {
                    if (delete_image_file($pdo, (string) $path)) {
                        $deleted_files++;
                    }
                }

                $message = 'تغییرات محصول «' . $name . '» ذخیره شد.';

                if ($deleted_files > 0) {
                    $message .= ' (' . $deleted_files . ' فایل عکس هم از پوشه‌ی images پاک شد.)';
                }

                flash_set('success', $message);
                header('Location: index.php');
                exit;

            } catch (PDOException $e) {
                $pdo->rollBack();
                $error = 'ذخیره‌ی تغییرات با خطا مواجه شد.';
            }
        }

        // اگه ذخیره شکست خورد، عکس‌هایی که همین الان آپلود شده بودن (و به هیچ محصولی وصل نشدن) پاک می‌شن
        if ($error !== '') {
            foreach ($uploaded_now as $path) {
                delete_image_file($pdo, $path);
            }
        }

        // اگه به اینجا رسیدیم یعنی خطایی بوده؛ مقادیر تایپ‌شده رو نگه می‌داریم تا فرم خالی نشه
        $product['name'] = $name;
        $product['category_id'] = $category_id;
        $product['price'] = $price;
        $product['old_price'] = $old_price;
        $product['description'] = $description;
        $product['specs'] = $specs;
        $product['stock'] = $stock;
    }
}

// عکس‌های فعلی گالری (به‌جز خود عکس اصلی که جداگانه نشون داده می‌شه، و بدون عکس‌های رنگ‌ها)
$stmt = $pdo->prepare("SELECT id, image FROM product_images WHERE product_id = ? AND color_id IS NULL AND image != ? ORDER BY id");
$stmt->execute([$id, $product['image']]);
$gallery_images = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="fa" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ویرایش محصول - Varto Game</title>
    <!-- ?v=... باعث می‌شه هر بار style.css عوض شد، مرورگر نسخه‌ی تازه رو بگیره (نه کش قدیمی) -->
    <link rel="stylesheet" href="../style.css?v=<?= @filemtime(__DIR__ . '/../style.css') ?>">
</head>

<body class="admin-page">

    <?php require 'admin-nav.php'; ?>

    <div class="admin-wrapper">

        <h1>ویرایش محصول</h1>

        <?php if ($error): ?>
            <p class="admin-error"><?= htmlspecialchars($error) ?></p>
        <?php endif; ?>

        <form method="post" enctype="multipart/form-data" class="admin-form admin-form-wide admin-form-compact">
            <?= csrf_field() ?>

            <div class="admin-form-grid">

                <div class="admin-field admin-col-4">
                    <label for="name">نام محصول</label>
                    <input type="text" id="name" name="name" value="<?= htmlspecialchars($product['name']) ?>" required>
                </div>

                <div class="admin-field admin-col-2">
                    <label for="category_id">دسته‌بندی</label>
                    <select id="category_id" name="category_id" required>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= $cat['id'] ?>" <?= $cat['id'] == $product['category_id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars(category_indented_name($cat)) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- قیمت و موجودی: وقتی رنگ تعریف بشه (هر رنگ قیمت و موجودی خودش رو داره) پنهان می‌شن -->
                <div class="admin-form-row admin-col-6" data-hide-with-colors>

                    <div class="admin-field">
                        <label for="price">قیمت (تومان)</label>
                        <input type="number" id="price" name="price" value="<?= htmlspecialchars($product['price']) ?>" required>
                    </div>

                    <div class="admin-field">
                        <label for="old_price">قیمت قبل از تخفیف (اختیاری)</label>
                        <input type="number" id="old_price" name="old_price" value="<?= htmlspecialchars($product['old_price'] ?? '') ?>">
                    </div>

                    <div class="admin-field">
                        <label for="stock">موجودی</label>
                        <input type="number" id="stock" name="stock" value="<?= htmlspecialchars($product['stock']) ?>" required>
                    </div>

                </div>

                <div class="admin-field admin-col-6">
                    <label for="description">توضیح کوتاه</label>
                    <textarea id="description" name="description" rows="3"><?= htmlspecialchars($product['description'] ?? '') ?></textarea>
                </div>

                <!-- مشخصات فنی: جدول نام/مقدار -->
                <div class="admin-col-6">
                    <?php render_specs_editor(specs_parse($product['specs'] ?? '')); ?>
                </div>

                <!-- رنگ‌ها: هر رنگ قیمت، موجودی و عکس‌های خودش رو داره -->
                <div class="admin-col-6">
                    <?php render_colors_section($render_colors); ?>
                </div>

                <!-- عکس‌ها آخر فرم، درست قبل از دکمه‌ی ذخیره -->
                <div class="admin-images-box admin-col-6" data-hide-with-colors>

                    <span class="admin-images-title">تصاویر محصول</span>

                    <div class="admin-images-grid">

                        <!-- ستون اول: عکس اصلی -->
                        <div class="admin-images-col">

                            <span class="admin-form-label">عکس اصلی</span>

                            <div class="admin-main-image-row">
                                <img src="../<?= htmlspecialchars($product['image']) ?>" alt="" width="72" height="72" class="admin-current-image">

                                <div class="admin-field">
                                    <label for="image">تعویض (اختیاری؛ اگه انتخاب نکنی عکس فعلی می‌مونه)</label>
                                    <input type="file" id="image" name="image" accept="image/jpeg,image/png,image/webp">
                                </div>
                            </div>

                        </div>

                        <!-- ستون دوم: گالری -->
                        <div class="admin-images-col">

                            <?php if (!empty($gallery_images)): ?>
                                <span class="admin-form-label">گالری فعلی (تیک بزنی، با ذخیره حذف می‌شه)</span>
                                <div class="admin-gallery-edit">
                                    <?php foreach ($gallery_images as $g): ?>
                                        <label class="admin-gallery-item">
                                            <img src="../<?= htmlspecialchars($g['image']) ?>" alt="" width="56" height="56">
                                            <span><input type="checkbox" name="delete_images[]" value="<?= $g['id'] ?>"> حذف</span>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>

                            <div class="admin-field">
                                <label for="gallery">افزودن عکس به گالری (اختیاری؛ چندتا رو یکجا انتخاب کن)</label>
                                <input type="file" id="gallery" name="gallery[]" accept="image/jpeg,image/png,image/webp" multiple>
                            </div>

                        </div>

                    </div>

                    <p class="account-hint">فرمت‌های مجاز: JPG، PNG و WebP — حداکثر ۵ مگابایت برای هر عکس.</p>

                </div>

            </div>

            <div class="admin-form-actions">
                <button type="submit" class="btn">ذخیره تغییرات</button>
                <a href="index.php" class="btn admin-cancel-btn">انصراف</a>
            </div>

        </form>

    </div>

</body>

</html>
