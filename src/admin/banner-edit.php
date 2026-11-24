<?php
require 'auth-check.php';
require '../config.php';
require_once __DIR__ . '/../banner-helpers.php';

try {
    ensure_banners_schema($pdo);
} catch (PDOException $e) {
    error_log('banners table: ' . $e->getMessage());
    die('ساخت جدول بنرها ناموفق بود.');
}

$id = isset($_GET['id']) && is_string($_GET['id']) && ctype_digit($_GET['id']) ? (int) $_GET['id'] : 0;

$stmt = $pdo->prepare("SELECT * FROM banners WHERE id = ?");
$stmt->execute([$id]);
$banner = $stmt->fetch();

if (!$banner) {
    die('بنر یافت نشد.');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $title = is_string($_POST['title'] ?? null) ? trim($_POST['title']) : '';
    $link_url = is_string($_POST['link_url'] ?? null) ? trim($_POST['link_url']) : '';
    $sort_order = (int) ($_POST['sort_order'] ?? 0);
    $is_active = isset($_POST['is_active']) ? 1 : 0;
    $new_image = $banner['image'];

    if (!csrf_valid()) {
        $error = 'نشست منقضی شده؛ صفحه رو رفرش کن و دوباره امتحان کن.';
    } elseif ($title === '') {
        $error = 'عنوان بنر اجباریه.';
    } elseif (mb_strlen($title) > 150) {
        $error = 'عنوان بنر نباید بیشتر از ۱۵۰ حرف باشه.';
    } elseif (!banner_link_valid($link_url)) {
        $error = 'آدرس لینک معتبر نیست. یا خالی بذار، یا آدرس کامل (https://...) یا یه صفحه‌ی سایت مثل products.php?category=gpu بنویس.';
    } elseif (isset($_FILES['image']) && $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE) {
        // عکس جدید انتخاب شده
        $saved = banner_save_image($_FILES['image']);

        if ($saved['error'] !== '') {
            $error = $saved['error'];
        } else {
            $new_image = $saved['path'];
        }
    }

    if ($error === '') {
        $stmt = $pdo->prepare("UPDATE banners SET title = ?, image = ?, link_url = ?, sort_order = ?, is_active = ? WHERE id = ?");
        $stmt->execute([$title, $new_image, $link_url, $sort_order, $is_active, $id]);

        // عکس قبلی دیگه استفاده نمی‌شه، از پوشه‌ی banner-images پاکش می‌کنیم
        if ($new_image !== $banner['image']) {
            banner_delete_file($pdo, $banner['image']);
            banner_cleanup_orphans($pdo);
        }

        flash_set('success', 'بنر «' . $title . '» ذخیره شد.');
        header('Location: banners.php');
        exit;
    }

    $banner['title'] = $title;
    $banner['link_url'] = $link_url;
    $banner['sort_order'] = $sort_order;
    $banner['is_active'] = $is_active;
}
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ویرایش بنر - Varto Game</title>
    <link rel="stylesheet" href="../style.css?v=<?= @filemtime(__DIR__ . '/../style.css') ?>">
</head>

<body class="admin-page">

    <?php require 'admin-nav.php'; ?>

    <div class="admin-wrapper">

        <h1>ویرایش بنر</h1>

        <?php if ($error): ?>
            <p class="admin-error"><?= htmlspecialchars($error) ?></p>
        <?php endif; ?>

        <form method="post" class="admin-form" enctype="multipart/form-data">
            <?= csrf_field() ?>

            <label for="title">عنوان بنر</label>
            <input type="text" id="title" name="title" value="<?= htmlspecialchars($banner['title']) ?>" maxlength="150" required>

            <span class="admin-form-label">عکس فعلی</span>
            <img src="../<?= htmlspecialchars($banner['image']) ?>" alt="" class="admin-banner-preview">

            <label for="image">عکس جدید (اگه نمی‌خوای عوضش کنی، خالی بذار)</label>
            <input type="file" id="image" name="image" accept="image/jpeg,image/png,image/webp">

            <label for="link_url">لینک بنر (اختیاری)</label>
            <input type="text" id="link_url" name="link_url" value="<?= htmlspecialchars($banner['link_url']) ?>" maxlength="500" dir="ltr">

            <label for="sort_order">ترتیب نمایش (عدد کوچیک‌تر = زودتر)</label>
            <input type="number" id="sort_order" name="sort_order" value="<?= (int) $banner['sort_order'] ?>" required>

            <label class="admin-check">
                <input type="checkbox" name="is_active" value="1" <?= (int) $banner['is_active'] === 1 ? 'checked' : '' ?>>
                <span>فعال (توی صفحه اصلی نشون داده بشه)</span>
            </label>

            <button type="submit" class="btn">ذخیره تغییرات</button>
            <a href="banners.php" class="btn admin-cancel-btn">انصراف</a>
        </form>

    </div>

</body>

</html>
