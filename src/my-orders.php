<?php
if (session_status() === PHP_SESSION_NONE) {
    require_once __DIR__ . '/session-start.php';
require_once __DIR__ . '/seo-helpers.php';
}
require 'config.php';

if (!isset($_SESSION['user_id'])) {
    $_SESSION['after_login'] = 'my-orders.php';
    header('Location: login.php');
    exit;
}

// اول از قدیمی‌ترین سفارش این کاربر می‌خونیم تا بشه شماره‌ی ترتیبی خودش رو حساب کرد
$stmt = $pdo->prepare("SELECT * FROM orders WHERE user_id = ? ORDER BY id ASC");
$stmt->execute([$_SESSION['user_id']]);
$orders = $stmt->fetchAll();

// شماره‌ی سفارش مخصوص همین کاربر (نه id سراسری دیتابیس)
foreach ($orders as $i => &$order) {
    $order['my_order_number'] = $i + 1;
}
unset($order);

// برای نمایش، جدیدترین سفارش بالاتر باشه
$orders = array_reverse($orders);
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?= seo_head(['title' => 'سفارش‌های من - Varto Game', 'noindex' => true]) ?>
    <link rel="stylesheet" href="style.css">
</head>

<body class="shop-page">

    <?php require 'header.php'; ?>

    <main>

        <div class="admin-wrapper">

            <h1>سفارش‌های من</h1>

            <?php if (empty($orders)): ?>

                <p>هنوز سفارشی ثبت نکردی.</p>
                <a href="index.php" class="btn">مشاهده محصولات</a>

            <?php endif; ?>

            <?php foreach ($orders as $order): ?>

                <?php
                    $stmt = $pdo->prepare("SELECT * FROM order_items WHERE order_id = ?");
                    $stmt->execute([$order['id']]);
                    $items = $stmt->fetchAll();
                ?>

                <div class="order-box">
                    <div class="order-box-header">
                        <p><strong>سفارش شماره <?= $order['my_order_number'] ?></strong> — <?= $order['created_at'] ?></p>
                        <?php
                            $status_class = match ($order['status']) {
                                'انجام شد' => 'status-done',
                                'لغو شده' => 'status-cancelled',
                                default => 'status-pending',
                            };
                        ?>
                        <span class="status-badge <?= $status_class ?>"><?= $order['status'] ?></span>
                    </div>

                    <ul class="order-items">
                        <?php foreach ($items as $item): ?>
                            <li><?= htmlspecialchars($item['product_name'], ENT_QUOTES, 'UTF-8') ?> × <?= (int) $item['quantity'] ?> — <?= number_format($item['price'] * $item['quantity']) ?> تومان</li>
                        <?php endforeach; ?>
                    </ul>

                    <?php if (!empty($order['discount_amount'])): ?>
                        <p>تخفیف (<?= htmlspecialchars((string) $order['discount_code']) ?>): − <?= number_format($order['discount_amount']) ?> تومان</p>
                    <?php endif; ?>

                    <p>جمع کل: <?= number_format($order['total_price']) ?> تومان</p>
                </div>

            <?php endforeach; ?>

        </div>

    </main>

    <?php require 'footer.php'; ?>

</body>

</html>
