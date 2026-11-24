<?php
require 'auth-check.php';
require '../config.php';
require_once __DIR__ . '/admin-accounts.php';

ensure_admin_schema($pdo);

// فقط «مدیر اصلی» می‌تونه حساب‌های ادمین رو مدیریت کنه
if (!admin_is_owner()) {
    flash_set('error', 'فقط مدیر اصلی به این بخش دسترسی داره.');
    header('Location: dashboard.php');
    exit;
}

$my_id = (int) $_SESSION['admin_id'];
$error = '';
$old = ['username' => '', 'full_name' => '', 'role' => 'admin'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = isset($_POST['action']) && is_string($_POST['action']) ? $_POST['action'] : '';

    if (!csrf_valid()) {
        flash_set('error', 'درخواست معتبر نبود. صفحه رو رفرش کن و دوباره امتحان کن.');
        header('Location: admins.php');
        exit;
    }

    if ($action === 'add') {
        // ---------- افزودن ادمین جدید (اگه خطا داشت، همین صفحه با فرم پر شده نشون داده می‌شه) ----------
        $username = isset($_POST['username']) && is_string($_POST['username']) ? trim($_POST['username']) : '';
        $full_name = isset($_POST['full_name']) && is_string($_POST['full_name']) ? trim($_POST['full_name']) : '';
        $role = isset($_POST['role']) && is_string($_POST['role']) ? $_POST['role'] : '';
        $password = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';
        $password2 = isset($_POST['password2']) && is_string($_POST['password2']) ? $_POST['password2'] : '';

        $old = ['username' => $username, 'full_name' => $full_name, 'role' => $role];

        if (!preg_match('/^[A-Za-z0-9_.\-]{3,30}$/', $username)) {
            $error = 'نام کاربری باید ۳ تا ۳۰ حرف انگلیسی، عدد یا _ . - باشه.';
        } elseif (strlen($full_name) > 100) {
            $error = 'نام خیلی طولانیه.';
        } elseif (!isset(ADMIN_ROLES[$role])) {
            $error = 'نقش انتخاب‌شده معتبر نیست.';
        } elseif ($password !== $password2) {
            $error = 'رمز و تکرارش یکی نیست.';
        } elseif (($password_error = admin_validate_password($password, $username)) !== '') {
            $error = $password_error;
        } else {
            try {
                $stmt = $pdo->prepare('INSERT INTO admins (username, password_hash, full_name, role) VALUES (?, ?, ?, ?)');
                $stmt->execute([$username, password_hash($password, PASSWORD_DEFAULT), $full_name, $role]);

                flash_set('success', 'ادمین «' . $username . '» ساخته شد.');
                header('Location: admins.php');
                exit;
            } catch (PDOException $e) {
                // خطای 23000 یعنی نام کاربری تکراریه
                $error = $e->getCode() === '23000' ? 'این نام کاربری قبلاً استفاده شده.' : 'ساخت حساب با خطا مواجه شد.';
            }
        }
    } else {
        // ---------- عملیات روی یه ادمین موجود: فعال/غیرفعال، تغییر رمز، حذف ----------
        $id = post_id();
        $target = $id > 0 ? admin_find_by_id($pdo, $id) : null;

        // آخرین مدیر اصلیِ فعال نباید غیرفعال یا حذف بشه
        $is_last_owner = $target !== null
            && $target['role'] === 'owner'
            && (int) $target['is_active'] === 1
            && admin_count_active_owners($pdo) <= 1;

        if ($target === null) {
            flash_set('error', 'این ادمین پیدا نشد.');
        } elseif ($action === 'toggle') {
            if ($id === $my_id) {
                flash_set('error', 'نمی‌تونی حساب خودت رو غیرفعال کنی.');
            } elseif ($is_last_owner) {
                flash_set('error', 'حداقل یک مدیر اصلی فعال باید باقی بمونه.');
            } else {
                $new_state = (int) $target['is_active'] === 1 ? 0 : 1;
                $stmt = $pdo->prepare('UPDATE admins SET is_active = ? WHERE id = ?');
                $stmt->execute([$new_state, $id]);
                flash_set('success', $new_state === 1 ? 'حساب فعال شد.' : 'حساب غیرفعال شد.');
            }
        } elseif ($action === 'reset_password') {
            $new_password = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';
            $password_error = admin_validate_password($new_password, $target['username']);

            if ($id === $my_id) {
                flash_set('error', 'رمز خودت رو از بخش «رمز من» عوض کن.');
            } elseif ($password_error !== '') {
                flash_set('error', $password_error);
            } else {
                $stmt = $pdo->prepare('UPDATE admins SET password_hash = ? WHERE id = ?');
                $stmt->execute([password_hash($new_password, PASSWORD_DEFAULT), $id]);
                flash_set('success', 'رمز «' . $target['username'] . '» عوض شد.');
            }
        } elseif ($action === 'delete') {
            if ($id === $my_id) {
                flash_set('error', 'نمی‌تونی حساب خودت رو حذف کنی.');
            } elseif ($is_last_owner) {
                flash_set('error', 'حداقل یک مدیر اصلی فعال باید باقی بمونه.');
            } else {
                $stmt = $pdo->prepare('DELETE FROM admins WHERE id = ?');
                $stmt->execute([$id]);
                flash_set('success', 'حساب «' . $target['username'] . '» حذف شد.');
            }
        }

        header('Location: admins.php');
        exit;
    }
}

$admins = $pdo->query('SELECT * FROM admins ORDER BY id')->fetchAll();
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>مدیریت ادمین‌ها - Varto Game</title>
    <link rel="stylesheet" href="../style.css?v=<?= @filemtime(__DIR__ . '/../style.css') ?>">
</head>

<body class="admin-page">

    <?php require 'admin-nav.php'; ?>

    <div class="admin-wrapper">

        <div class="admin-topbar">
            <h1>مدیریت ادمین‌ها</h1>
        </div>

        <table class="admin-table">
            <thead>
                <tr>
                    <th>نام کاربری</th>
                    <th>نام</th>
                    <th>نقش</th>
                    <th>وضعیت</th>
                    <th>آخرین ورود</th>
                    <th>عملیات</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($admins as $row): ?>
                    <?php $is_me = (int) $row['id'] === $my_id; ?>
                    <tr>
                        <td><?= htmlspecialchars($row['username']) ?><?= $is_me ? ' (خودت)' : '' ?></td>
                        <td><?= htmlspecialchars($row['full_name'] !== '' ? $row['full_name'] : '-') ?></td>
                        <td><?= htmlspecialchars(ADMIN_ROLES[$row['role']] ?? $row['role']) ?></td>
                        <td><?= (int) $row['is_active'] === 1 ? 'فعال' : 'غیرفعال' ?></td>
                        <td><?= htmlspecialchars($row['last_login_at'] ?: '-') ?></td>
                        <td>
                            <?php if ($is_me): ?>
                                <a href="change-password.php">تغییر رمز من</a>
                            <?php else: ?>
                                <div class="admin-actions">
                                    <?= admin_action_form(
                                        'admins.php',
                                        ['action' => 'toggle', 'id' => $row['id']],
                                        (int) $row['is_active'] === 1 ? 'غیرفعال کردن' : 'فعال کردن'
                                    ) ?>

                                    <form method="post" action="admins.php" class="admin-inline-form">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="reset_password">
                                        <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                                        <input type="password" name="password" placeholder="رمز جدید" minlength="8" autocomplete="new-password" required style="width: 110px;">
                                        <button type="submit" class="admin-link-btn">تغییر رمز</button>
                                    </form>

                                    <?= admin_action_form(
                                        'admins.php',
                                        ['action' => 'delete', 'id' => $row['id']],
                                        'حذف',
                                        'مطمئنی می‌خوای حساب «' . $row['username'] . '» حذف بشه؟',
                                        'admin-delete-link'
                                    ) ?>
                                </div>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <h2 style="margin-top: 32px;">افزودن ادمین جدید</h2>

        <?php if ($error): ?>
            <p class="admin-error"><?= htmlspecialchars($error) ?></p>
        <?php endif; ?>

        <form method="post" class="admin-form">

            <?= csrf_field() ?>
            <input type="hidden" name="action" value="add">

            <label for="username">نام کاربری (انگلیسی)</label>
            <input type="text" id="username" name="username" value="<?= htmlspecialchars($old['username']) ?>" maxlength="30" autocomplete="off" required>

            <label for="full_name">نام و نام خانوادگی</label>
            <input type="text" id="full_name" name="full_name" value="<?= htmlspecialchars($old['full_name']) ?>" maxlength="100">

            <label for="role">نقش</label>
            <select id="role" name="role">
                <?php foreach (ADMIN_ROLES as $role_key => $role_label): ?>
                    <option value="<?= $role_key ?>" <?= $old['role'] === $role_key ? 'selected' : '' ?>><?= $role_label ?></option>
                <?php endforeach; ?>
            </select>

            <label for="password">رمز عبور (حداقل ۸ کاراکتر)</label>
            <input type="password" id="password" name="password" autocomplete="new-password" minlength="8" required>

            <label for="password2">تکرار رمز عبور</label>
            <input type="password" id="password2" name="password2" autocomplete="new-password" minlength="8" required>

            <button type="submit" class="btn">ساخت حساب</button>

        </form>

    </div>

</body>

</html>
