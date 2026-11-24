<?php
require 'auth-check.php';
require '../config.php';

$id = isset($_GET['id']) && is_string($_GET['id']) && ctype_digit($_GET['id']) ? (int) $_GET['id'] : 0;

$stmt = $pdo->prepare("SELECT * FROM sections WHERE id = ?");
$stmt->execute([$id]);
$section = $stmt->fetch();

if (!$section) {
    die('ردیف یافت نشد.');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $title = trim($_POST['title'] ?? '');
    $sort_order = (int) ($_POST['sort_order'] ?? 0);

    if (!csrf_valid()) {
        $error = 'نشست منقضی شده؛ صفحه رو رفرش کن و دوباره امتحان کن.';
    } elseif ($title === '') {
        $error = 'عنوان ردیف اجباریه.';
    } else {
        $stmt = $pdo->prepare("UPDATE sections SET title = ?, sort_order = ? WHERE id = ?");
        $stmt->execute([$title, $sort_order, $id]);

        flash_set('success', 'ردیف «' . $title . '» ذخیره شد.');
        header('Location: sections.php');
        exit;
    }

    $section['title'] = $title;
    $section['sort_order'] = $sort_order;
}
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ویرایش ردیف - Varto Game</title>
    <link rel="stylesheet" href="../style.css?v=<?= @filemtime(__DIR__ . '/../style.css') ?>">
</head>

<body class="admin-page">

    <?php require 'admin-nav.php'; ?>

    <div class="admin-wrapper">

        <h1>ویرایش ردیف</h1>

        <?php if ($error): ?>
            <p class="admin-error"><?= htmlspecialchars($error) ?></p>
        <?php endif; ?>

        <form method="post" class="admin-form">
            <?= csrf_field() ?>

            <label for="title">عنوان ردیف</label>
            <input type="text" id="title" name="title" value="<?= htmlspecialchars($section['title']) ?>" required>

            <label for="sort_order">ترتیب نمایش (عدد کوچیک‌تر = بالاتر)</label>
            <input type="number" id="sort_order" name="sort_order" value="<?= (int) $section['sort_order'] ?>" required>

            <button type="submit" class="btn">ذخیره تغییرات</button>
            <a href="sections.php" class="btn admin-cancel-btn">انصراف</a>
        </form>

    </div>

</body>

</html>
