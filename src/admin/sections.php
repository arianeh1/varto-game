<?php
require 'auth-check.php';
require '../config.php';

$error = '';

// ساخت ردیف جدید
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_section'])) {

    $title = trim($_POST['title'] ?? '');
    $sort_order = (int) ($_POST['sort_order'] ?? 0);

    if (!csrf_valid()) {
        $error = 'نشست منقضی شده؛ صفحه رو رفرش کن و دوباره امتحان کن.';
    } elseif ($title === '') {
        $error = 'عنوان ردیف اجباریه.';
    } else {
        $stmt = $pdo->prepare("INSERT INTO sections (title, sort_order) VALUES (?, ?)");
        $stmt->execute([$title, $sort_order]);

        flash_set('success', 'ردیف «' . $title . '» ساخته شد. حالا محصولاتش رو اضافه کن.');
        header('Location: sections.php');
        exit;
    }
}

$sections = $pdo->query("
    SELECT sections.*, COUNT(section_products.id) AS products_count
    FROM sections
    LEFT JOIN section_products ON section_products.section_id = sections.id
    GROUP BY sections.id
    ORDER BY sections.sort_order, sections.id
")->fetchAll();
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ردیف‌های صفحه اصلی - Varto Game</title>
    <link rel="stylesheet" href="../style.css?v=<?= @filemtime(__DIR__ . '/../style.css') ?>">
</head>

<body class="admin-page">

    <?php require 'admin-nav.php'; ?>

    <div class="admin-wrapper">

        <div class="admin-topbar">
            <h1>ردیف‌های صفحه اصلی</h1>
        </div>

        <p class="account-hint">
            هر ردیف یه بخش از صفحه اصلیه (مثلاً «پرفروش‌ترین‌ها»). عدد «ترتیب» مشخص می‌کنه کدوم ردیف بالاتر نشون داده بشه (عدد کوچیک‌تر = بالاتر).
            صفحه اصلی از هر ردیف فقط ۱۰ محصول اول رو نشون می‌ده و وقتی ردیف به ۱۰ محصول برسه، لینک «مشاهده بیشتر» هم میاد.
        </p>

        <table class="admin-table">
            <thead>
                <tr>
                    <th>عنوان ردیف</th>
                    <th>ترتیب</th>
                    <th>تعداد محصول</th>
                    <th>عملیات</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($sections as $section): ?>
                    <tr>
                        <td><?= htmlspecialchars($section['title']) ?></td>
                        <td><?= (int) $section['sort_order'] ?></td>
                        <td>
                            <?= (int) $section['products_count'] ?>
                            <?php if ($section['products_count'] >= 10): ?>
                                <span class="stock-badge stock-ok" title="توی صفحه اصلی لینک «مشاهده بیشتر» داره">مشاهده بیشتر</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div class="admin-actions">
                                <a href="section-products.php?id=<?= (int) $section['id'] ?>">مدیریت محصولات</a>
                                <a href="section-edit.php?id=<?= (int) $section['id'] ?>">ویرایش</a>
                                <a href="../products.php?section=<?= (int) $section['id'] ?>" target="_blank" rel="noopener">مشاهده ↗</a>
                                <?= admin_action_form(
                                    'section-delete.php',
                                    ['id' => $section['id']],
                                    'حذف',
                                    'مطمئنی؟ این ردیف و محصولاتش از صفحه اصلی حذف می‌شن (خود محصولات پاک نمی‌شن).',
                                    'admin-delete-link'
                                ) ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>

                <?php if (empty($sections)): ?>
                    <tr>
                        <td colspan="4" style="text-align: center;">هنوز هیچ ردیفی نساختی.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <h2 class="admin-section-heading">ساخت ردیف جدید</h2>

        <?php if ($error): ?>
            <p class="admin-error"><?= htmlspecialchars($error) ?></p>
        <?php endif; ?>

        <form method="post" class="admin-form">
            <?= csrf_field() ?>
            <input type="hidden" name="add_section" value="1">

            <label for="title">عنوان ردیف (مثلاً: پرفروش‌ترین‌ها)</label>
            <input type="text" id="title" name="title" required>

            <label for="sort_order">ترتیب نمایش (عدد کوچیک‌تر = بالاتر)</label>
            <input type="number" id="sort_order" name="sort_order" value="0" required>

            <button type="submit" class="btn">ساخت ردیف</button>
        </form>

    </div>

</body>

</html>
