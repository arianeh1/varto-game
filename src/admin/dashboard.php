<?php
require 'auth-check.php';
require '../config.php';

const DASH_LOW_STOCK = 3; // موجودی این عدد یا کمتر = «کم‌موجود»

// ---------- آمار کلی ----------
$products_count = (int) $pdo->query("SELECT COUNT(*) FROM products")->fetchColumn();
$users_count = (int) $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
$orders_count = (int) $pdo->query("SELECT COUNT(*) FROM orders")->fetchColumn();
$pending_count = (int) $pdo->query("SELECT COUNT(*) FROM orders WHERE status = 'در حال بررسی'")->fetchColumn();

// فروش فقط از سفارش‌های «انجام شد» حساب می‌شه
$revenue_total = (int) $pdo->query("SELECT COALESCE(SUM(total_price), 0) FROM orders WHERE status = 'انجام شد'")->fetchColumn();
$revenue_30 = (int) $pdo->query("
    SELECT COALESCE(SUM(total_price), 0) FROM orders
    WHERE status = 'انجام شد' AND created_at >= (NOW() - INTERVAL 30 DAY)
")->fetchColumn();

// ---------- لیست‌ها ----------
$recent_orders = $pdo->query("SELECT * FROM orders ORDER BY id DESC LIMIT 5")->fetchAll();

$low_stock = $pdo->query("
    SELECT id, name, stock FROM products
    WHERE stock <= " . DASH_LOW_STOCK . "
    ORDER BY stock ASC, id DESC
    LIMIT 8
")->fetchAll();

$low_stock_total = (int) $pdo->query("SELECT COUNT(*) FROM products WHERE stock <= " . DASH_LOW_STOCK)->fetchColumn();

$top_products = $pdo->query("
    SELECT order_items.product_name, SUM(order_items.quantity) AS qty
    FROM order_items
    JOIN orders ON orders.id = order_items.order_id
    WHERE orders.status <> 'لغو شده'
    GROUP BY order_items.product_name
    ORDER BY qty DESC
    LIMIT 5
")->fetchAll();
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>داشبورد - پنل مدیریت Varto Game</title>
    <link rel="stylesheet" href="../style.css?v=<?= @filemtime(__DIR__ . '/../style.css') ?>">
</head>

<body class="admin-page">

    <?php require 'admin-nav.php'; ?>

    <div class="admin-wrapper">

        <div class="admin-topbar">
            <h1>داشبورد</h1>
            <div class="admin-topbar-actions">
                <a href="add.php" class="btn">+ افزودن محصول</a>
                <a href="sections.php" class="btn admin-cancel-btn">ردیف‌های صفحه اصلی</a>
            </div>
        </div>

        <!-- کارت‌های آمار -->
        <div class="admin-stats">

            <div class="admin-stat is-blue">
                <span class="admin-stat-label">محصولات</span>
                <span class="admin-stat-value"><?= number_format($products_count) ?></span>
                <span class="admin-stat-sub"><a href="index.php">مدیریت محصولات</a></span>
            </div>

            <div class="admin-stat is-amber">
                <span class="admin-stat-label">سفارش‌های در انتظار بررسی</span>
                <span class="admin-stat-value"><?= number_format($pending_count) ?></span>
                <span class="admin-stat-sub">از <?= number_format($orders_count) ?> سفارش کل</span>
            </div>

            <div class="admin-stat is-purple">
                <span class="admin-stat-label">کاربران</span>
                <span class="admin-stat-value"><?= number_format($users_count) ?></span>
                <span class="admin-stat-sub"><a href="users.php">مدیریت کاربران</a></span>
            </div>

            <div class="admin-stat is-teal">
                <span class="admin-stat-label">فروش ۳۰ روز اخیر</span>
                <span class="admin-stat-value"><?= number_format($revenue_30) ?></span>
                <span class="admin-stat-sub">تومان — کل فروش: <?= number_format($revenue_total) ?></span>
            </div>

        </div>

        <div class="admin-dash-grid">

            <!-- سفارش‌های اخیر -->
            <section class="admin-panel">
                <div class="admin-panel-head">
                    <h2>آخرین سفارش‌ها</h2>
                    <a href="orders.php">مشاهده همه</a>
                </div>

                <?php if (empty($recent_orders)): ?>
                    <p class="admin-empty">هنوز سفارشی ثبت نشده.</p>
                <?php else: ?>
                    <ul class="admin-mini-list">
                        <?php foreach ($recent_orders as $order): ?>
                            <?php
                            $status_class = match ($order['status']) {
                                'انجام شد' => 'status-done',
                                'لغو شده' => 'status-cancelled',
                                default => 'status-pending',
                            };
                            ?>
                            <li>
                                <span class="admin-mini-main">
                                    <a href="orders.php?q=<?= (int) $order['id'] ?>">#<?= (int) $order['id'] ?></a>
                                    — <?= htmlspecialchars($order['customer_name']) ?>
                                </span>
                                <span class="admin-mini-meta"><?= number_format($order['total_price']) ?> تومان</span>
                                <span class="status-badge <?= $status_class ?>"><?= htmlspecialchars($order['status']) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>

            <!-- کم‌موجود / ناموجود -->
            <section class="admin-panel">
                <div class="admin-panel-head">
                    <h2>موجودی کم یا تمام‌شده</h2>
                    <a href="index.php?stock=low_out">مشاهده همه (<?= number_format($low_stock_total) ?>)</a>
                </div>

                <?php if (empty($low_stock)): ?>
                    <p class="admin-empty">همه‌ی محصولات موجودی کافی دارن.</p>
                <?php else: ?>
                    <ul class="admin-mini-list">
                        <?php foreach ($low_stock as $product): ?>
                            <li>
                                <span class="admin-mini-main">
                                    <a href="edit.php?id=<?= (int) $product['id'] ?>"><?= htmlspecialchars($product['name']) ?></a>
                                </span>
                                <?php if ($product['stock'] <= 0): ?>
                                    <span class="stock-badge stock-out">ناموجود</span>
                                <?php else: ?>
                                    <span class="stock-badge stock-low"><?= (int) $product['stock'] ?> عدد</span>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>

            <!-- پرفروش‌ترین‌ها -->
            <section class="admin-panel">
                <div class="admin-panel-head">
                    <h2>پرفروش‌ترین محصولات</h2>
                </div>

                <?php if (empty($top_products)): ?>
                    <p class="admin-empty">هنوز فروشی ثبت نشده.</p>
                <?php else: ?>
                    <ul class="admin-mini-list">
                        <?php foreach ($top_products as $row): ?>
                            <li>
                                <span class="admin-mini-main"><?= htmlspecialchars($row['product_name']) ?></span>
                                <span class="admin-mini-meta"><?= (int) $row['qty'] ?> عدد فروخته شده</span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>

            <!-- دسترسی سریع -->
            <section class="admin-panel">
                <div class="admin-panel-head">
                    <h2>دسترسی سریع</h2>
                </div>
                <ul class="admin-mini-list">
                    <li><a href="add.php">+ افزودن محصول جدید</a></li>
                    <li><a href="sections.php">مدیریت ردیف‌های صفحه اصلی</a></li>
                    <li><a href="orders.php?status=<?= urlencode('در حال بررسی') ?>">سفارش‌های در انتظار بررسی</a></li>
                    <li><a href="../products.php" target="_blank" rel="noopener">مشاهده صفحه‌ی محصولات سایت ↗</a></li>
                </ul>
            </section>

        </div>

    </div>

</body>

</html>
