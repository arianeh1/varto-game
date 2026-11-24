<?php
require 'auth-check.php';
require '../config.php';

const ORDERS_PER_PAGE = 10;

$statuses = ['در حال بررسی', 'انجام شد', 'لغو شده'];

// ---------- فیلترها از URL ----------
$status_filter = isset($_GET['status']) && is_string($_GET['status']) && in_array($_GET['status'], $statuses, true) ? $_GET['status'] : '';
$search = isset($_GET['q']) && is_string($_GET['q']) ? trim($_GET['q']) : '';

// تعداد سفارش‌ها در هر وضعیت، برای تب‌ها
$status_counts = array_fill_keys($statuses, 0);
foreach ($pdo->query("SELECT status, COUNT(*) AS c FROM orders GROUP BY status")->fetchAll() as $row) {
    if (isset($status_counts[$row['status']])) {
        $status_counts[$row['status']] = (int) $row['c'];
    }
}
$all_count = array_sum($status_counts);

$where = [];
$params = [];

if ($status_filter !== '') {
    $where[] = 'orders.status = ?';
    $params[] = $status_filter;
}

if ($search !== '') {
    // جستجو بر اساس شماره سفارش، نام مشتری یا تلفن
    $where[] = '(orders.id = ? OR orders.customer_name LIKE ? OR orders.customer_phone LIKE ?)';
    $params[] = ctype_digit($search) ? (int) $search : 0;
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
}

$where_sql = $where ? ' WHERE ' . implode(' AND ', $where) : '';

// ---------- صفحه‌بندی ----------
$stmt = $pdo->prepare("SELECT COUNT(*) FROM orders $where_sql");
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();

$pages = max(1, (int) ceil($total / ORDERS_PER_PAGE));
$raw_page = isset($_GET['page']) && is_string($_GET['page']) ? $_GET['page'] : '';
$page = ctype_digit($raw_page) ? min(max(1, (int) $raw_page), $pages) : 1;
$offset = ($page - 1) * ORDERS_PER_PAGE;

$stmt = $pdo->prepare("SELECT * FROM orders $where_sql ORDER BY orders.id DESC LIMIT " . ORDERS_PER_PAGE . " OFFSET " . $offset);
$stmt->execute($params);
$orders = $stmt->fetchAll();

// آیتم‌های سفارش‌های همین صفحه، با یک کوئری
$items_by_order = [];
if ($orders) {
    $ids = array_column($orders, 'id');
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("SELECT * FROM order_items WHERE order_id IN ($placeholders)");
    $stmt->execute($ids);

    foreach ($stmt->fetchAll() as $item) {
        $items_by_order[$item['order_id']][] = $item;
    }
}

$state = ['status' => $status_filter, 'q' => $search];
$return_url = admin_url('orders.php', array_merge($state, ['page' => $page > 1 ? $page : '']));
$has_filters = $status_filter !== '' || $search !== '';
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>مدیریت سفارش‌ها - Varto Game</title>
    <link rel="stylesheet" href="../style.css?v=<?= @filemtime(__DIR__ . '/../style.css') ?>">
</head>

<body class="admin-page">

    <?php require 'admin-nav.php'; ?>

    <div class="admin-wrapper">

        <div class="admin-topbar">
            <h1>مدیریت سفارش‌ها</h1>
        </div>

        <!-- تب‌های وضعیت -->
        <nav class="admin-tabs" aria-label="فیلتر وضعیت سفارش">
            <a href="<?= htmlspecialchars(admin_url('orders.php', ['q' => $search])) ?>"
               class="admin-tab <?= $status_filter === '' ? 'active' : '' ?>">همه <small><?= $all_count ?></small></a>
            <?php foreach ($statuses as $s): ?>
                <a href="<?= htmlspecialchars(admin_url('orders.php', ['status' => $s, 'q' => $search])) ?>"
                   class="admin-tab <?= $status_filter === $s ? 'active' : '' ?>"><?= $s ?> <small><?= $status_counts[$s] ?></small></a>
            <?php endforeach; ?>
        </nav>

        <!-- جستجو -->
        <form method="get" class="admin-toolbar">
            <?php if ($status_filter !== ''): ?>
                <input type="hidden" name="status" value="<?= htmlspecialchars($status_filter) ?>">
            <?php endif; ?>

            <input type="search" name="q" value="<?= htmlspecialchars($search) ?>" placeholder="شماره سفارش، نام مشتری یا تلفن..." aria-label="جستجوی سفارش">
            <button type="submit" class="btn">جستجو</button>

            <?php if ($has_filters): ?>
                <a href="orders.php" class="admin-filter-clear">پاک کردن فیلترها</a>
            <?php endif; ?>

            <span class="admin-toolbar-count"><?= number_format($total) ?> سفارش</span>
        </form>

        <?php if (empty($orders)): ?>
            <p class="admin-empty-box"><?= $has_filters ? 'سفارشی با این فیلترها پیدا نشد.' : 'هنوز سفارشی ثبت نشده.' ?></p>
        <?php endif; ?>

        <?php foreach ($orders as $order): ?>

            <?php
            $items = $items_by_order[$order['id']] ?? [];

            $status_class = match ($order['status']) {
                'انجام شد' => 'status-done',
                'لغو شده' => 'status-cancelled',
                default => 'status-pending',
            };
            ?>

            <div class="order-box">

                <div class="order-box-header">
                    <p><strong>سفارش شماره <?= (int) $order['id'] ?></strong> — <?= htmlspecialchars($order['created_at']) ?></p>
                    <span class="status-badge <?= $status_class ?>"><?= htmlspecialchars($order['status']) ?></span>
                </div>

                <p>مشتری: <?= htmlspecialchars($order['customer_name']) ?> — تلفن: <?= htmlspecialchars($order['customer_phone']) ?></p>
                <p>آدرس: <?= htmlspecialchars($order['customer_address']) ?></p>

                <ul class="order-items">
                    <?php foreach ($items as $item): ?>
                        <li><?= htmlspecialchars($item['product_name']) ?> × <?= (int) $item['quantity'] ?> — <?= number_format($item['price'] * $item['quantity']) ?> تومان</li>
                    <?php endforeach; ?>
                </ul>

                <?php if (!empty($order['discount_amount'])): ?>
                    <p>تخفیف (<?= htmlspecialchars((string) $order['discount_code']) ?>): − <?= number_format($order['discount_amount']) ?> تومان</p>
                <?php endif; ?>

                <p>جمع کل (قابل پرداخت): <?= number_format($order['total_price']) ?> تومان</p>

                <div class="admin-actions order-actions">
                    <?php if ($order['status'] !== 'انجام شد'): ?>
                        <?= admin_action_form('order-status.php', ['id' => $order['id'], 'status' => 'انجام شد', 'return' => $return_url], 'علامت‌گذاری به‌عنوان انجام‌شده') ?>
                    <?php endif; ?>

                    <?php if ($order['status'] !== 'لغو شده'): ?>
                        <?= admin_action_form('order-status.php', ['id' => $order['id'], 'status' => 'لغو شده', 'return' => $return_url], 'لغو سفارش', 'این سفارش لغو بشه؟ (موجودی کالاها به انبار برمی‌گرده)', 'admin-delete-link') ?>
                    <?php endif; ?>

                    <a href="order-edit.php?id=<?= (int) $order['id'] ?>">ویرایش</a>

                    <?= admin_action_form('order-delete.php', ['id' => $order['id'], 'return' => $return_url], 'حذف', 'مطمئنی می‌خوای این سفارش حذف بشه؟ (فقط اگه «در حال بررسی» باشه، موجودی کالاها به انبار برمی‌گرده)', 'admin-delete-link') ?>
                </div>

            </div>

        <?php endforeach; ?>

        <?= admin_pagination($page, $pages, 'orders.php', $state) ?>

    </div>

</body>

</html>
