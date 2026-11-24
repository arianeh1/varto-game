<?php
require 'auth-check.php';
require '../config.php';
require_once __DIR__ . '/../banner-helpers.php';

// جدول بنرها اولین بار که این صفحه باز بشه خودکار ساخته می‌شه
try {
    ensure_banners_schema($pdo);
} catch (PDOException $e) {
    error_log('banners table: ' . $e->getMessage());
    die('ساخت جدول بنرها ناموفق بود. کاربر دیتابیس باید اجازه‌ی CREATE داشته باشه.');
}

// عکس‌های بنری که دیگه به هیچ بنری وصل نیستن (مثلاً از حذف‌های قبلی) پاک می‌شن
banner_cleanup_orphans($pdo);

$error = '';
$form = ['title' => '', 'link_url' => '', 'sort_order' => '0', 'is_active' => '1'];

// ساخت بنر جدید
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_banner'])) {

    $form['title'] = is_string($_POST['title'] ?? null) ? trim($_POST['title']) : '';
    $form['link_url'] = is_string($_POST['link_url'] ?? null) ? trim($_POST['link_url']) : '';
    $form['sort_order'] = (string) (int) ($_POST['sort_order'] ?? 0);
    $form['is_active'] = isset($_POST['is_active']) ? '1' : '0';

    if (!csrf_valid()) {
        $error = 'نشست منقضی شده؛ صفحه رو رفرش کن و دوباره امتحان کن.';
    } elseif ($form['title'] === '') {
        $error = 'عنوان بنر اجباریه.';
    } elseif (mb_strlen($form['title']) > 150) {
        $error = 'عنوان بنر نباید بیشتر از ۱۵۰ حرف باشه.';
    } elseif (!banner_link_valid($form['link_url'])) {
        $error = 'آدرس لینک معتبر نیست. یا خالی بذار، یا آدرس کامل (https://...) یا یه صفحه‌ی سایت مثل products.php?category=gpu بنویس.';
    } elseif (!isset($_FILES['image']) || $_FILES['image']['error'] === UPLOAD_ERR_NO_FILE) {
        $error = 'عکس بنر اجباریه.';
    } else {
        $saved = banner_save_image($_FILES['image']);

        if ($saved['error'] !== '') {
            $error = $saved['error'];
        } else {
            $stmt = $pdo->prepare("INSERT INTO banners (title, image, link_url, sort_order, is_active) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([$form['title'], $saved['path'], $form['link_url'], (int) $form['sort_order'], (int) $form['is_active']]);

            flash_set('success', 'بنر «' . $form['title'] . '» ساخته شد.');
            header('Location: banners.php');
            exit;
        }
    }
}

$banners = $pdo->query("SELECT * FROM banners ORDER BY sort_order, id")->fetchAll();
$active_count = 0;

foreach ($banners as $banner) {
    if ((int) $banner['is_active'] === 1) {
        $active_count++;
    }
}
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>بنرهای تبلیغاتی - Varto Game</title>
    <link rel="stylesheet" href="../style.css?v=<?= @filemtime(__DIR__ . '/../style.css') ?>">
</head>

<body class="admin-page">

    <?php require 'admin-nav.php'; ?>

    <div class="admin-wrapper">

        <div class="admin-topbar">
            <h1>بنرهای تبلیغاتی</h1>
        </div>

        <p class="account-hint">
            بنرهای فعال بالای صفحه اصلی نشون داده می‌شن. اگه چند بنر فعال باشه هر ۵ ثانیه عوض می‌شن
            (عدد «ترتیب» کوچیک‌تر = زودتر). اگه هیچ بنر فعالی نباشه، چیزی نشون داده نمی‌شه.
            اندازه‌ی پیشنهادی عکس: ۱۹۲۰×۴۰۰ پیکسل (JPG، PNG یا WebP، حداکثر ۵ مگابایت). مطلب مهم عکس رو وسطش بذار، چون توی موبایل لبه‌ها کمی بریده می‌شن.
            عکس بنرها توی پوشه‌ی جدای banner-images (کنار فایل‌های اصلی سایت) ذخیره می‌شن.
        </p>

        <table class="admin-table">
            <thead>
                <tr>
                    <th>عکس</th>
                    <th>عنوان</th>
                    <th>لینک</th>
                    <th>ترتیب</th>
                    <th>وضعیت</th>
                    <th>عملیات</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($banners as $banner): ?>
                    <tr>
                        <td><img src="../<?= htmlspecialchars($banner['image']) ?>" alt="" class="admin-banner-thumb"></td>
                        <td><?= htmlspecialchars($banner['title']) ?></td>
                        <td>
                            <?php if ($banner['link_url'] !== ''): ?>
                                <span dir="ltr"><?= htmlspecialchars($banner['link_url']) ?></span>
                            <?php else: ?>
                                بدون لینک
                            <?php endif; ?>
                        </td>
                        <td><?= (int) $banner['sort_order'] ?></td>
                        <td>
                            <?php if ((int) $banner['is_active'] === 1): ?>
                                <span class="stock-badge stock-ok">فعال</span>
                            <?php else: ?>
                                <span class="stock-badge stock-out">غیرفعال</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div class="admin-actions">
                                <a href="banner-edit.php?id=<?= (int) $banner['id'] ?>">ویرایش</a>
                                <?= admin_action_form(
                                    'banner-action.php',
                                    ['id' => $banner['id'], 'action' => 'toggle'],
                                    (int) $banner['is_active'] === 1 ? 'غیرفعال کردن' : 'فعال کردن'
                                ) ?>
                                <?= admin_action_form(
                                    'banner-action.php',
                                    ['id' => $banner['id'], 'action' => 'delete'],
                                    'حذف',
                                    'مطمئنی؟ این بنر و عکسش پاک می‌شه.',
                                    'admin-delete-link'
                                ) ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>

                <?php if (empty($banners)): ?>
                    <tr>
                        <td colspan="6" style="text-align: center;">هنوز هیچ بنری نساختی.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <?php if (!empty($banners) && $active_count === 0): ?>
            <p class="account-hint">الان هیچ بنر فعالی نداری، برای همین توی صفحه اصلی نوشته‌ی قبلی نشون داده می‌شه.</p>
        <?php endif; ?>

        <h2 class="admin-section-heading">ساخت بنر جدید</h2>

        <?php if ($error): ?>
            <p class="admin-error"><?= htmlspecialchars($error) ?></p>
        <?php endif; ?>

        <form method="post" class="admin-form" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <input type="hidden" name="add_banner" value="1">

            <label for="title">عنوان بنر (توضیح کوتاه عکس؛ برای نابینایان و موتورهای جستجو)</label>
            <input type="text" id="title" name="title" value="<?= htmlspecialchars($form['title']) ?>" maxlength="150" required>

            <label for="image">عکس بنر</label>
            <input type="file" id="image" name="image" accept="image/jpeg,image/png,image/webp" required>

            <label for="link_url">لینک بنر (اختیاری؛ مثلاً products.php?category=gpu یا https://...)</label>
            <input type="text" id="link_url" name="link_url" value="<?= htmlspecialchars($form['link_url']) ?>" maxlength="500" dir="ltr">

            <label for="sort_order">ترتیب نمایش (عدد کوچیک‌تر = زودتر)</label>
            <input type="number" id="sort_order" name="sort_order" value="<?= htmlspecialchars($form['sort_order']) ?>" required>

            <label class="admin-check">
                <input type="checkbox" name="is_active" value="1" <?= $form['is_active'] === '1' ? 'checked' : '' ?>>
                <span>فعال (توی صفحه اصلی نشون داده بشه)</span>
            </label>

            <button type="submit" class="btn">ساخت بنر</button>
        </form>

    </div>

</body>

</html>
