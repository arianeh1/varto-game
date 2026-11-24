<?php
require 'auth-check.php';
require '../config.php';

const USERS_PER_PAGE = 20;

$search = isset($_GET['q']) && is_string($_GET['q']) ? trim($_GET['q']) : '';

$where_sql = '';
$params = [];

if ($search !== '') {
    $where_sql = ' WHERE (users.name LIKE ? OR users.email LIKE ? OR users.phone LIKE ?)';
    $params = ['%' . $search . '%', '%' . $search . '%', '%' . $search . '%'];
}

$stmt = $pdo->prepare("SELECT COUNT(*) FROM users $where_sql");
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();

$pages = max(1, (int) ceil($total / USERS_PER_PAGE));
$raw_page = isset($_GET['page']) && is_string($_GET['page']) ? $_GET['page'] : '';
$page = ctype_digit($raw_page) ? min(max(1, (int) $raw_page), $pages) : 1;
$offset = ($page - 1) * USERS_PER_PAGE;

$stmt = $pdo->prepare("
    SELECT users.*, COUNT(orders.id) AS orders_count
    FROM users
    LEFT JOIN orders ON orders.user_id = users.id
    $where_sql
    GROUP BY users.id
    ORDER BY users.id DESC
    LIMIT " . USERS_PER_PAGE . " OFFSET " . $offset
);
$stmt->execute($params);
$users = $stmt->fetchAll();

$state = ['q' => $search];
$return_url = admin_url('users.php', array_merge($state, ['page' => $page > 1 ? $page : '']));
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>مدیریت کاربران - Varto Game</title>
    <link rel="stylesheet" href="../style.css?v=<?= @filemtime(__DIR__ . '/../style.css') ?>">
</head>

<body class="admin-page">

    <?php require 'admin-nav.php'; ?>

    <div class="admin-wrapper">

        <div class="admin-topbar">
            <h1>مدیریت کاربران</h1>
        </div>

        <form method="get" class="admin-toolbar">
            <input type="search" name="q" value="<?= htmlspecialchars($search) ?>" placeholder="نام، ایمیل یا تلفن..." aria-label="جستجوی کاربر">
            <button type="submit" class="btn">جستجو</button>

            <?php if ($search !== ''): ?>
                <a href="users.php" class="admin-filter-clear">پاک کردن جستجو</a>
            <?php endif; ?>

            <span class="admin-toolbar-count"><?= number_format($total) ?> کاربر</span>
        </form>

        <table class="admin-table">
            <thead>
                <tr>
                    <th>نام</th>
                    <th>ایمیل</th>
                    <th>تلفن</th>
                    <th>سفارش‌ها</th>
                    <th>تاریخ عضویت</th>
                    <th>عملیات</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($users as $user): ?>
                    <tr>
                        <td><?= htmlspecialchars($user['name']) ?></td>
                        <td><?= htmlspecialchars($user['email']) ?></td>
                        <td><?= htmlspecialchars($user['phone'] ?: '-') ?></td>
                        <td><?= (int) $user['orders_count'] ?></td>
                        <td><?= htmlspecialchars($user['created_at']) ?></td>
                        <td>
                            <div class="admin-actions">
                                <a href="user-edit.php?id=<?= (int) $user['id'] ?>">ویرایش</a>
                                <?= admin_action_form(
                                    'user-delete.php',
                                    ['id' => $user['id'], 'return' => $return_url],
                                    'حذف',
                                    'مطمئنی می‌خوای این کاربر حذف بشه؟',
                                    'admin-delete-link'
                                ) ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>

                <?php if (empty($users)): ?>
                    <tr>
                        <td colspan="6" style="text-align: center;">
                            <?= $search !== '' ? 'کاربری با این مشخصات پیدا نشد.' : 'هنوز هیچ کاربری ثبت‌نام نکرده.' ?>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <?= admin_pagination($page, $pages, 'users.php', $state) ?>

    </div>

</body>

</html>
