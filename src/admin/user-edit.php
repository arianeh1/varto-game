<?php
require 'auth-check.php';
require '../config.php';

$id = $_GET['id'] ?? null;

$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$id]);
$user = $stmt->fetch();

if (!$user) {
    die('کاربر یافت نشد.');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $new_password = $_POST['password'] ?? '';

    if (!csrf_valid()) {
        $error = 'نشست منقضی شده؛ صفحه رو رفرش کن و دوباره امتحان کن.';
    } elseif ($name === '' || $email === '') {
        $error = 'نام و ایمیل اجباری هستن.';
    } else {

        if ($new_password !== '') {
            // ادمین رمز جدیدی وارد کرده، پس هشش می‌کنیم و به‌روزش می‌کنیم
            $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("UPDATE users SET name = ?, email = ?, phone = ?, password = ? WHERE id = ?");
            $stmt->execute([$name, $email, $phone, $hashed_password, $id]);
        } else {
            // فیلد رمز خالی مونده، یعنی رمز قبلی دست نمی‌خوره
            $stmt = $pdo->prepare("UPDATE users SET name = ?, email = ?, phone = ? WHERE id = ?");
            $stmt->execute([$name, $email, $phone, $id]);
        }

        flash_set('success', 'اطلاعات کاربر ذخیره شد.');
        header('Location: users.php');
        exit;
    }

    $user['name'] = $name;
    $user['email'] = $email;
    $user['phone'] = $phone;
}
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ویرایش کاربر - Varto Game</title>
    <link rel="stylesheet" href="../style.css?v=<?= @filemtime(__DIR__ . '/../style.css') ?>">
</head>

<body class="admin-page">

    <?php require 'admin-nav.php'; ?>

    <div class="admin-wrapper">

        <h1>ویرایش کاربر</h1>

        <?php if ($error): ?>
            <p class="admin-error"><?= htmlspecialchars($error) ?></p>
        <?php endif; ?>

        <form method="post" class="admin-form">
            <?= csrf_field() ?>

            <label for="name">نام و نام خانوادگی</label>
            <input type="text" id="name" name="name" value="<?= htmlspecialchars($user['name']) ?>" required>

            <label for="email">ایمیل</label>
            <input type="email" id="email" name="email" value="<?= htmlspecialchars($user['email']) ?>" required>

            <label for="phone">شماره تماس</label>
            <input type="text" id="phone" name="phone" value="<?= htmlspecialchars($user['phone']) ?>">

            <label for="password">رمز عبور جدید (اگه خالی بذاری، رمز قبلی تغییر نمی‌کنه)</label>
            <input type="password" id="password" name="password">

            <button type="submit" class="btn">ذخیره تغییرات</button>
            <a href="users.php" class="btn admin-cancel-btn">انصراف</a>

        </form>

    </div>

</body>

</html>
