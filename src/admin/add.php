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

// دسته‌ها به‌صورت لیست درختی (زیرشاخه‌ها با تورفتگی)؛ محصول رو می‌شه به هر سطحی وصل کرد
$categories = category_flat(category_tree($pdo));
$error = '';
$specs = ''; // متن مشخصات (برای پر کردن دوباره‌ی جدول وقتی فرم خطا داد)
$render_colors = []; // رنگ‌هایی که توی فرم نشون داده می‌شن

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (empty($_POST) && empty($_FILES)) {
        // وقتی حجم کل فرم از post_max_size بیشتر باشه، PHP همه‌چیز رو دور می‌ریزه
        $error = 'حجم کل فایل‌ها از حد مجاز سرور بیشتره. عکس‌ها رو کوچیک‌تر کن.';
    } elseif (!csrf_valid()) {
        $error = 'نشست منقضی شده؛ صفحه رو رفرش کن و دوباره امتحان کن.';
    } else {

        $name = trim($_POST['name'] ?? '');
        $category_id = $_POST['category_id'] ?? '';
        $price = $_POST['price'] ?? '';
        $old_price = ($_POST['old_price'] ?? '') !== '' ? $_POST['old_price'] : null;
        $description = $_POST['description'] ?? '';
        // مشخصات از جدول فرم (spec_name[] و spec_value[]) به متن «نام: مقدار» تبدیل می‌شه
        $specs = specs_build($_POST['spec_name'] ?? [], $_POST['spec_value'] ?? []);
        $stock = $_POST['stock'] ?? 0;

        $image = '';
        $gallery_paths = [];
        $uploaded_now = []; // فایل‌هایی که توی همین درخواست آپلود شدن (برای پاک کردن در صورت خطا)

        // رنگ‌های فرم (اگه محصول رنگ داشته باشه، قیمت/موجودی/عکس اصلی از روی رنگ‌ها حساب می‌شن)
        $parsed = parse_posted_colors([]);
        $render_colors = $parsed['colors'];
        $error = $parsed['error'];

        $colors_in = [];
        foreach ($parsed['colors'] as $k => $c) {
            if (!$c['delete']) {
                $colors_in[] = $k;
            }
        }
        $has_colors = count($colors_in) > 0;

        if ($error === '') {
            if ($name === '' || (!$has_colors && $price === '')) {
                $error = 'نام و قیمت محصول اجباری هستن.';
            } elseif (!$has_colors && (!isset($_FILES['image']) || $_FILES['image']['error'] === UPLOAD_ERR_NO_FILE)) {
                $error = 'عکس اصلی محصول اجباریه.';
            }
        }

        // عکس اصلی (فقط وقتی محصول رنگ نداره)
        if ($error === '' && !$has_colors) {
            $result = save_uploaded_image($_FILES['image']);

            if ($result['error'] !== '') {
                $error = $result['error'];
            } else {
                $image = $result['path'];
                $uploaded_now[] = $image;
            }
        }

        // عکس‌های گالری (اختیاری، فقط وقتی محصول رنگ نداره)
        if ($error === '' && !$has_colors) {
            foreach (normalize_files_array($_FILES['gallery'] ?? []) as $file) {
                $result = save_uploaded_image($file);

                if ($result['error'] !== '') {
                    $error = $result['error'];
                    break;
                }

                $gallery_paths[] = $result['path'];
                $uploaded_now[] = $result['path'];
            }
        }

        // عکس‌های هر رنگ
        if ($error === '' && $has_colors) {
            foreach ($colors_in as $k) {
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
                foreach ($colors_in as $k) {
                    $prices[] = (int) $parsed['colors'][$k]['price'];
                    $stock += (int) $parsed['colors'][$k]['stock'];
                }
                $price = min($prices);
                $old_price = null;
                $image = $parsed['colors'][$colors_in[0]]['paths'][0];
            }

            $pdo->beginTransaction();

            try {
                $stmt = $pdo->prepare("
                    INSERT INTO products (category_id, name, price, old_price, image, description, specs, stock)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([$category_id, $name, $price, $old_price, $image, $description, $specs, $stock]);

                $product_id = (int) $pdo->lastInsertId();

                $stmt = $pdo->prepare("INSERT INTO product_images (product_id, image) VALUES (?, ?)");
                foreach ($gallery_paths as $path) {
                    $stmt->execute([$product_id, $path]);
                }

                if ($has_colors) {
                    $insert_color = $pdo->prepare("
                        INSERT INTO product_colors (product_id, name, hex, price, old_price, stock, sort_order)
                        VALUES (?, ?, ?, ?, ?, ?, ?)
                    ");
                    $insert_image = $pdo->prepare("INSERT INTO product_images (product_id, image, color_id) VALUES (?, ?, ?)");

                    foreach ($colors_in as $position => $k) {
                        $c = $parsed['colors'][$k];

                        $insert_color->execute([
                            $product_id,
                            $c['name'],
                            $c['hex'] !== '' ? $c['hex'] : null,
                            $c['price'],
                            $c['old_price'] !== '' ? $c['old_price'] : null,
                            $c['stock'],
                            $position,
                        ]);

                        $color_id = (int) $pdo->lastInsertId();

                        foreach ($c['paths'] as $path) {
                            $insert_image->execute([$product_id, $path, $color_id]);
                        }
                    }

                    sync_product_from_colors($pdo, $product_id);
                }

                $pdo->commit();

                flash_set('success', 'محصول «' . $name . '» اضافه شد.');
                header('Location: index.php');
                exit;

            } catch (PDOException $e) {
                $pdo->rollBack();
                $error = 'ذخیره‌ی محصول با خطا مواجه شد.';
            }
        }

        // اگه ذخیره شکست خورد، عکس‌هایی که همین الان آپلود شده بودن (و به هیچ محصولی وصل نشدن) پاک می‌شن
        if ($error !== '') {
            foreach ($uploaded_now as $path) {
                delete_image_file($pdo, $path);
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="fa" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>افزودن محصول - Varto Game</title>
    <!-- ?v=... باعث می‌شه هر بار style.css عوض شد، مرورگر نسخه‌ی تازه رو بگیره (نه کش قدیمی) -->
    <link rel="stylesheet" href="../style.css?v=<?= @filemtime(__DIR__ . '/../style.css') ?>">
</head>

<body class="admin-page">

    <?php require 'admin-nav.php'; ?>

    <div class="admin-wrapper">

        <h1>افزودن محصول جدید</h1>

        <?php if ($error): ?>
            <p class="admin-error"><?= htmlspecialchars($error) ?></p>
        <?php endif; ?>

        <form method="post" enctype="multipart/form-data" class="admin-form admin-form-wide admin-form-compact">
            <?= csrf_field() ?>

            <div class="admin-form-grid">

                <div class="admin-field admin-col-4">
                    <label for="name">نام محصول</label>
                    <input type="text" id="name" name="name" value="<?= htmlspecialchars($_POST['name'] ?? '') ?>" required>
                </div>

                <div class="admin-field admin-col-2">
                    <label for="category_id">دسته‌بندی</label>
                    <select id="category_id" name="category_id" required>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= $cat['id'] ?>" <?= ($_POST['category_id'] ?? '') == $cat['id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars(category_indented_name($cat)) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- قیمت و موجودی: وقتی رنگ تعریف بشه (هر رنگ قیمت و موجودی خودش رو داره) پنهان می‌شن -->
                <div class="admin-form-row admin-col-6" data-hide-with-colors>

                    <div class="admin-field">
                        <label for="price">قیمت (تومان)</label>
                        <input type="number" id="price" name="price" value="<?= htmlspecialchars($_POST['price'] ?? '') ?>" required>
                    </div>

                    <div class="admin-field">
                        <label for="old_price">قیمت قبل از تخفیف (اختیاری)</label>
                        <input type="number" id="old_price" name="old_price" value="<?= htmlspecialchars($_POST['old_price'] ?? '') ?>">
                    </div>

                    <div class="admin-field">
                        <label for="stock">موجودی</label>
                        <input type="number" id="stock" name="stock" value="<?= htmlspecialchars($_POST['stock'] ?? '0') ?>" required>
                    </div>

                </div>

                <div class="admin-field admin-col-6">
                    <label for="description">توضیح کوتاه</label>
                    <textarea id="description" name="description" rows="3"><?= htmlspecialchars($_POST['description'] ?? '') ?></textarea>
                </div>

                <!-- مشخصات فنی: جدول نام/مقدار -->
                <div class="admin-col-6">
                    <?php render_specs_editor(specs_parse($specs), 3); ?>
                </div>

                <!-- رنگ‌ها: هر رنگ قیمت، موجودی و عکس‌های خودش رو داره -->
                <div class="admin-col-6">
                    <?php render_colors_section($render_colors); ?>
                </div>

                <!-- عکس‌ها آخر فرم، درست قبل از دکمه‌ی ذخیره -->
                <div class="admin-images-box admin-col-6" data-hide-with-colors>

                    <span class="admin-images-title">تصاویر محصول</span>

                    <div class="admin-images-grid">

                        <div class="admin-field">
                            <label for="image">عکس اصلی (همونی که توی لیست محصولات نشون داده می‌شه)</label>
                            <input type="file" id="image" name="image" accept="image/jpeg,image/png,image/webp" required>
                        </div>

                        <div class="admin-field">
                            <label for="gallery">عکس‌های گالری (اختیاری؛ چندتا رو یکجا انتخاب کن)</label>
                            <input type="file" id="gallery" name="gallery[]" accept="image/jpeg,image/png,image/webp" multiple>
                        </div>

                    </div>

                    <p class="account-hint">فرمت‌های مجاز: JPG، PNG و WebP — حداکثر ۵ مگابایت برای هر عکس.</p>

                </div>

            </div>

            <div class="admin-form-actions">
                <button type="submit" class="btn">ذخیره محصول</button>
                <a href="index.php" class="btn admin-cancel-btn">انصراف</a>
            </div>

        </form>

    </div>

</body>

</html>
