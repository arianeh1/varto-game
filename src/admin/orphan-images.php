<?php
require 'auth-check.php';
require '../config.php';
require 'upload-helper.php';

// عکس‌هایی که از پنل آپلود شدن (اسمشون product-<کد>.jpg/png/webp هست) ولی دیگه هیچ محصول یا گالری‌ای بهشون وصل نیست.
// عکس‌های دیگه‌ی پوشه‌ی images (مثلاً عکس‌های دستی) هیچ‌وقت اینجا لیست یا پاک نمی‌شن.
function find_orphan_images(PDO $pdo): array
{
    $used = [];

    foreach ($pdo->query("SELECT image FROM products UNION SELECT image FROM product_images")->fetchAll(PDO::FETCH_COLUMN) as $path) {
        $used[$path] = true;
    }

    $orphans = [];

    foreach (glob(__DIR__ . '/../images/product-*') ?: [] as $file) {
        $name = basename($file);

        if (!is_file($file) || !preg_match('/^product-[0-9a-f]{16}\.(jpg|png|webp)$/', $name)) {
            continue;
        }

        if (isset($used['images/' . $name])) {
            continue;
        }

        $orphans[] = ['name' => $name, 'path' => 'images/' . $name, 'size' => (int) filesize($file)];
    }

    return $orphans;
}

function format_file_size(int $bytes): string
{
    if ($bytes >= 1024 * 1024) {
        return number_format($bytes / (1024 * 1024), 1) . ' مگابایت';
    }

    return number_format(max(1, round($bytes / 1024))) . ' کیلوبایت';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_post_with_csrf('orphan-images.php');

    // لیست رو دوباره از سرور می‌گیریم (به لیست نمایش‌داده‌شده اعتماد نمی‌کنیم)
    $deleted = 0;
    $freed = 0;

    foreach (find_orphan_images($pdo) as $orphan) {
        if (delete_image_file($pdo, $orphan['path'])) {
            $deleted++;
            $freed += $orphan['size'];
        }
    }

    flash_set('success', $deleted > 0
        ? $deleted . ' عکس بدون استفاده پاک شد و ' . format_file_size($freed) . ' فضا آزاد شد.'
        : 'عکس بدون استفاده‌ای برای پاک کردن پیدا نشد.');

    header('Location: orphan-images.php');
    exit;
}

$orphans = find_orphan_images($pdo);
$total_size = array_sum(array_column($orphans, 'size'));
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>پاکسازی عکس‌های بدون استفاده - Varto Game</title>
    <link rel="stylesheet" href="../style.css?v=<?= @filemtime(__DIR__ . '/../style.css') ?>">
</head>

<body class="admin-page">

    <?php require 'admin-nav.php'; ?>

    <div class="admin-wrapper">

        <div class="admin-topbar">
            <h1>پاکسازی عکس‌های بدون استفاده</h1>
            <div class="admin-topbar-actions">
                <a href="index.php" class="btn admin-cancel-btn">بازگشت به محصولات</a>
            </div>
        </div>

        <p class="account-hint">
            از این به بعد عکس محصول با حذف محصول یا حذف عکس از صفحهٔ ویرایش، خودکار از پوشهٔ images هم پاک می‌شه.
            این صفحه برای عکس‌هایی‌ه که قبل از این قابلیت آپلود شدن و الان به هیچ محصولی وصل نیستن.
            فقط عکس‌هایی که از همین پنل آپلود شدن (با اسم product-...) بررسی می‌شن؛ بقیهٔ فایل‌های پوشه دست‌نخورده می‌مونن.
        </p>

        <?php if (empty($orphans)): ?>

            <p class="admin-empty-box">عکس بدون استفاده‌ای توی پوشه نیست. همه‌چیز مرتبه ✓</p>

        <?php else: ?>

            <div class="admin-panel">

                <div class="admin-panel-head">
                    <h2><?= count($orphans) ?> عکس بدون استفاده (<?= format_file_size($total_size) ?>)</h2>
                </div>

                <div class="admin-orphan-grid">
                    <?php foreach ($orphans as $orphan): ?>
                        <figure class="admin-orphan-item">
                            <img src="../<?= htmlspecialchars($orphan['path']) ?>" alt="" loading="lazy">
                            <figcaption><?= format_file_size($orphan['size']) ?></figcaption>
                        </figure>
                    <?php endforeach; ?>
                </div>

                <form method="post" onsubmit="return confirm('این عکس‌ها برای همیشه از پوشه پاک می‌شن. مطمئنی؟');">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn">پاک کردن همهٔ این عکس‌ها</button>
                </form>

            </div>

        <?php endif; ?>

    </div>

</body>

</html>
