<?php
if (session_status() === PHP_SESSION_NONE) {
    require_once __DIR__ . '/session-start.php';
require_once __DIR__ . '/seo-helpers.php';
}
require 'config.php';
require_once 'variants.php';
require_once 'shop-helpers.php';
require_once 'discount-helpers.php';

ensure_color_schema($pdo);
ensure_discount_schema($pdo);

$cart = $_SESSION['cart'] ?? [];
$cart_items = cart_load_items($pdo, $cart);
$total = array_sum(array_column($cart_items, 'subtotal'));

// کد تخفیف اعمال‌شده (مبلغش هر بار از روی قانون‌های کد توی دیتابیس دوباره حساب می‌شه)
$discount = discount_current($pdo, (int) $total, isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null);
$discount_notice = $_SESSION['discount_notice'] ?? null;
unset($_SESSION['discount_notice']);
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?= seo_head(['title' => 'سبد خرید - Varto Game', 'noindex' => true]) ?>
    <link rel="stylesheet" href="style.css">
</head>

<body class="shop-page">

    <?php require 'header.php'; ?>

    <main>

        <div class="admin-wrapper">

            <h1>سبد خرید</h1>

            <?php if (empty($cart_items)): ?>

                <p>سبد خریدت خالیه.</p>
                <a href="index.php" class="btn">مشاهده محصولات</a>

            <?php else: ?>

                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>عکس</th>
                            <th>محصول</th>
                            <th>قیمت واحد</th>
                            <th>تعداد</th>
                            <th>جمع</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($cart_items as $item): ?>
                            <tr>
                                <td><img src="<?= htmlspecialchars($item['image']) ?>" alt="" class="admin-thumb"></td>
                                <td>
                                    <?= htmlspecialchars($item['product']['name']) ?>
                                    <?php if ($item['color']): ?>
                                        <span class="cart-color">
                                            <span class="color-dot" style="--swatch: <?= color_hex($item['color']['hex']) ?>"></span>
                                            رنگ: <?= htmlspecialchars($item['color']['name']) ?>
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td><?= number_format($item['price']) ?> تومان</td>
                                <td>
                                    <!-- تغییر تعداد: کم / زیاد (حداکثر تا موجودی انبار) -->
                                    <form action="cart-update.php" method="post" class="cart-qty-form">
                                        <?= shop_csrf_field() ?>
                                        <input type="hidden" name="key" value="<?= htmlspecialchars((string) $item['key']) ?>">

                                        <button type="submit" name="action" value="dec" class="cart-qty-btn" aria-label="کم کردن تعداد"
                                                <?= $item['quantity'] <= 1 ? 'disabled' : '' ?>>−</button>

                                        <span class="cart-qty-value"><?= (int) $item['quantity'] ?></span>

                                        <button type="submit" name="action" value="inc" class="cart-qty-btn" aria-label="زیاد کردن تعداد"
                                                <?= $item['quantity'] >= $item['stock'] ? 'disabled' : '' ?>>+</button>
                                    </form>

                                    <?php if ($item['quantity'] > $item['stock']): ?>
                                        <span class="cart-stock-note">
                                            <?= $item['stock'] > 0 ? 'موجودی فعلی فقط ' . (int) $item['stock'] . ' عدد است' : 'فعلاً ناموجود است' ?>
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td><?= number_format($item['subtotal']) ?> تومان</td>
                                <td>
                                    <form action="cart-remove.php" method="post" class="cart-remove-form">
                                        <?= shop_csrf_field() ?>
                                        <input type="hidden" name="key" value="<?= htmlspecialchars((string) $item['key']) ?>">
                                        <button type="submit" class="admin-delete-link cart-remove-btn">حذف</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

<div class="cart-discount">

                    <?php if ($discount_notice && $discount_notice['type'] === 'error'): ?>
                    <p class="review-notice review-notice-error"><?= htmlspecialchars($discount_notice['text']) ?></p>
                <?php elseif ($discount['error'] !== ''): ?>
                    <p class="review-notice review-notice-error"><?= htmlspecialchars($discount['error']) ?></p>
                <?php endif; ?>

                    <?php if ($discount['code'] !== ''): ?>
                        <form action="discount-action.php" method="post" class="cart-discount-applied">
                            <?= shop_csrf_field() ?>
                            <input type="hidden" name="do" value="remove">
                            
                            <span>کد تخفیف <strong><?= htmlspecialchars($discount['code']) ?></strong> اعمال شده</span>
                            <button type="submit" class="admin-link-btn">حذف کد</button>
                        </form>
                    <?php else: ?>
                        <form action="discount-action.php" method="post" class="cart-discount-form">
                            <?= shop_csrf_field() ?>
                            <input type="hidden" name="do" value="apply">
                            
                            <input type="text" name="code" placeholder="کد تخفیف دارید؟" maxlength="40" autocomplete="off" aria-label="کد تخفیف">
                            <button type="submit" class="btn">اعمال کد</button>
                        </form>
                    <?php endif; ?>

                </div>

                <p class="cart-summary">جمع کل: <?= number_format($total) ?> تومان</p>
                <?php if ($discount['amount'] > 0): ?>
                    <p class="cart-summary cart-summary-discount">تخفیف (<?= htmlspecialchars($discount['code']) ?>): − <?= number_format($discount['amount']) ?> تومان</p>
                    <p class="cart-summary cart-summary-final">مبلغ قابل پرداخت: <?= number_format($total - $discount['amount']) ?> تومان</p>
                <?php endif; ?>

                <a href="checkout.php" class="btn">ادامه و ثبت سفارش</a>

            <?php endif; ?>

        </div>

    </main>

    <?php require 'footer.php'; ?>

</body>

</html>
