<?php
require 'auth-check.php';
require '../config.php';
require_once __DIR__ . '/admin-accounts.php';

$error = '';
$my_id = (int) $_SESSION['admin_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $current = isset($_POST['current_password']) && is_string($_POST['current_password']) ? $_POST['current_password'] : '';
    $new = isset($_POST['new_password']) && is_string($_POST['new_password']) ? $_POST['new_password'] : '';
    $new2 = isset($_POST['new_password2']) && is_string($_POST['new_password2']) ? $_POST['new_password2'] : '';

    $admin = admin_find_by_id($pdo, $my_id);

    if (!csrf_valid()) {
        $error = 'درخواست معتبر نبود. صفحه رو رفرش کن و دوباره امتحان کن.';
    } elseif ($admin === null || !password_verify($current, $admin['password_hash'])) {
        $error = 'رمز فعلی اشتباه است.';
    } elseif ($new !== $new2) {
        $error = 'رمز جدید و تکرارش یکی نیست.';
    } elseif ($new === $current) {
        $error = 'رمز جدید باید با رمز فعلی فرق داشته باشه.';
    } elseif (($password_error = admin_validate_password($new, $admin['username'])) !== '') {
        $error = $password_error;
    } else {
        $stmt = $pdo->prepare('UPDATE admins SET password_hash = ? WHERE id = ?');
        $stmt->execute([password_hash($new, PASSWORD_DEFAULT), $my_id]);

        session_regenerate_id(true);
        flash_set('success', 'رمز عبور عوض شد.');
        header('Location: change-password.php');
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تغییر رمز من - Varto Game</title>
    <link rel="stylesheet" href="../style.css?v=<?= @filemtime(__DIR__ . '/../style.css') ?>">
</head>

<body class="admin-page">

    <?php require 'admin-nav.php'; ?>

    <div class="admin-wrapper">

        <h1>تغییر رمز عبور من</h1>

        <?php if ($error): ?>
            <p class="admin-error"><?= htmlspecialchars($error) ?></p>
        <?php endif; ?>

        <form method="post" class="admin-form">

            <?= csrf_field() ?>

            <label for="current_password">رمز فعلی</label>
            <input type="password" id="current_password" name="current_password" autocomplete="current-password" required>

            <label for="new_password">رمز جدید (حداقل ۸ کاراکتر)</label>
            <input type="password" id="new_password" name="new_password" autocomplete="new-password" minlength="8" required>

            <label for="new_password2">تکرار رمز جدید</label>
            <input type="password" id="new_password2" name="new_password2" autocomplete="new-password" minlength="8" required>

            <button type="submit" class="btn">تغییر رمز</button>

        </form>

    </div>

</body>

</html>
