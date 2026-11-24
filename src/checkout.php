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
ensure_discount_schema($pdo);   // قبل از تراکنش: ساختن ستون، تراکنش رو می‌بنده

// خطای «موجودی کافی نیست»؛ پیامش به کاربر نشون داده می‌شه (بقیه‌ی خطاها فقط توی لاگ سرور ثبت می‌شن)
class OutOfStockException extends Exception
{
}

// خطای «کد تخفیف دیگه معتبر نیست» (مثلاً ظرفیتش تموم شده)؛ پیامش به کاربر نشون داده می‌شه
class DiscountException extends Exception
{
}

// ثبت سفارش فقط برای کاربر لاگین‌شده
if (!isset($_SESSION['user_id'])) {
    $_SESSION['after_login'] = 'checkout.php';
    header('Location: login.php');
    exit;
}

$cart = $_SESSION['cart'] ?? [];

// آیتم‌های سبد با قیمت و موجودی واقعی (برای محصول رنگی، قیمت و موجودی همون رنگ)
$cart_items = cart_load_items($pdo, $cart);

if (empty($cart_items)) {
    header('Location: cart.php');
    exit;
}

// اطلاعات کاربر رو از دیتابیس می‌گیریم
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$user = $stmt->fetch();

if (!$user) {
    // مثلاً ادمین این کاربر رو حذف کرده
    session_destroy();
    header('Location: login.php');
    exit;
}

$total = array_sum(array_column($cart_items, 'subtotal'));

$error = '';
$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $phone = normalize_digits(trim((string) ($_POST['phone'] ?? '')));
    $address = trim((string) ($_POST['address'] ?? ''));

    if (!shop_csrf_valid()) {
        $error = 'نشست منقضی شده؛ صفحه رو رفرش کن و دوباره امتحان کن.';
    } elseif ($phone === '' || $address === '') {
        $error = 'شماره تماس و آدرس اجباری هستن.';
    } elseif ($error = validate_phone_number($phone, true)) {
        // پیام خطا توی خود شرط ست شد
    } elseif (mb_strlen($address) > 1000) {
        $error = 'آدرس خیلی طولانیه (حداکثر ۱۰۰۰ کاراکتر).';
    } else {

        // همه‌ی مراحل ثبت سفارش یا با هم انجام می‌شن یا هیچ‌کدوم (Transaction)
        $pdo->beginTransaction();

        try {
            // کد تخفیف: داخل تراکنش و با قفل ردیف کد دوباره بررسی می‌شه (دو سفارش همزمان از ظرفیت رد نمی‌شن)
            $discount_amount = 0;
            $discount_code = null;
            $session_code = isset($_SESSION['discount_code']) && is_string($_SESSION['discount_code']) ? $_SESSION['discount_code'] : '';

            if ($session_code !== '') {
                $check = discount_evaluate($pdo, $session_code, (int) $total, (int) $user['id'], true);

                if (!$check['ok']) {
                    throw new DiscountException($check['error']);
                }

                $discount_amount = $check['discount'];
                $discount_code = $check['row']['code'];
            }

            // total_price مبلغ نهایی قابل پرداخته (بعد از تخفیف)
            $payable = $total - $discount_amount;

            $stmt = $pdo->prepare("
                INSERT INTO orders (user_id, customer_name, customer_phone, customer_address, total_price, discount_code, discount_amount)
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([$user['id'], $user['name'], $phone, $address, $payable, $discount_code, $discount_amount]);
            $order_id = $pdo->lastInsertId();

            foreach ($cart_items as $item) {
                $qty = $item['quantity'];
                $product_id = $item['product']['id'];

                if ($item['color']) {
                    // موجودی همون رنگ رو کم می‌کنیم؛ اگه موجودی کافی نباشه، تغییری اعمال نمی‌شه
                    $stmt = $pdo->prepare("UPDATE product_colors SET stock = stock - ? WHERE id = ? AND product_id = ? AND stock >= ?");
                    $stmt->execute([$qty, $item['color']['id'], $product_id, $qty]);

                    if ($stmt->rowCount() === 0) {
                        throw new OutOfStockException('موجودی «' . $item['label'] . '» کافی نیست.');
                    }

                    // موجودی کل محصول (مجموع رنگ‌ها) هم هم‌گام می‌شه
                    $stmt = $pdo->prepare("UPDATE products SET stock = GREATEST(stock - ?, 0) WHERE id = ?");
                    $stmt->execute([$qty, $product_id]);
                } else {
                    // موجودی رو کم می‌کنیم؛ اگه موجودی کافی نباشه، تغییری اعمال نمی‌شه
                    $stmt = $pdo->prepare("UPDATE products SET stock = stock - ? WHERE id = ? AND stock >= ?");
                    $stmt->execute([$qty, $product_id, $qty]);

                    if ($stmt->rowCount() === 0) {
                        throw new OutOfStockException('موجودی «' . $item['label'] . '» کافی نیست.');
                    }
                }

                // اسم آیتم سفارش شامل رنگ هم هست: «نام محصول (رنگ: مشکی)»
                // آیدی رنگ هم جدا ذخیره می‌شه، تا با لغو سفارش موجودی همون رنگ برگرده
                $stmt = $pdo->prepare("
                    INSERT INTO order_items (order_id, product_id, color_id, product_name, quantity, price)
                    VALUES (?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([
                    $order_id,
                    $product_id,
                    $item['color'] ? (int) $item['color']['id'] : null,
                    $item['label'],
                    $qty,
                    $item['price'],
                ]);
            }

            $pdo->commit();
            unset($_SESSION['cart'], $_SESSION['discount_code']);
            $success = true;

            // شماره‌ی سفارش مخصوص همین کاربر (چندمین سفارشیه که خودش ثبت کرده)
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE user_id = ?");
            $stmt->execute([$user['id']]);
            $my_order_number = $stmt->fetchColumn();

        } catch (DiscountException $e) {
            // سفارش ثبت نشده؛ کد از نشست پاک می‌شه و کاربر با مبلغ درست دوباره تأیید می‌کنه
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            unset($_SESSION['discount_code']);
            $error = $e->getMessage() . ' کد حذف شد؛ سفارش ثبت نشد، مبلغ رو بررسی کن و دوباره ثبت کن.';
        } catch (OutOfStockException $e) {
            // پیام موجودی برای کاربر مفیده؛ سفارش ثبت نمی‌شه
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = $e->getMessage();
        } catch (Throwable $e) {
            // هر خطای دیگه (مثلاً دیتابیس): جزئیاتش فقط توی لاگ سرور می‌ره، نه صفحه‌ی کاربر
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('checkout error: ' . $e->getMessage());
            $error = 'ثبت سفارش انجام نشد. دوباره امتحان کن؛ اگه مشکل ادامه داشت با ما تماس بگیر.';
        }
    }
}

// نمایش تخفیف توی صفحه (بعد از بخش ثبت سفارش، تا اگه کد توی همین درخواست حذف شد درست نشون داده بشه)
$discount = discount_current($pdo, (int) $total, (int) $user['id']);
$discount_notice = $_SESSION['discount_notice'] ?? null;
unset($_SESSION['discount_notice']);
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?= seo_head(['title' => 'تسویه حساب - Varto Game', 'noindex' => true]) ?>
    <link rel="stylesheet" href="style.css">
</head>

<body class="shop-page">

    <?php require 'header.php'; ?>

    <main>

        <div class="admin-wrapper">

            <?php if ($success): ?>

                <h1>سفارش شما ثبت شد ✅</h1>
                <p>شماره سفارش: <?= $my_order_number ?></p>
                <p>به‌زودی باهات تماس می‌گیریم.</p>
                <a href="my-orders.php" class="btn">مشاهده سفارش‌های من</a>
                <a href="index.php" class="btn admin-cancel-btn">بازگشت به فروشگاه</a>

            <?php else: ?>

                <h1>تکمیل سفارش</h1>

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
                            <input type="hidden" name="return" value="checkout">
                            <span>کد تخفیف <strong><?= htmlspecialchars($discount['code']) ?></strong> اعمال شده</span>
                            <button type="submit" class="admin-link-btn">حذف کد</button>
                        </form>
                    <?php else: ?>
                        <form action="discount-action.php" method="post" class="cart-discount-form">
                            <?= shop_csrf_field() ?>
                            <input type="hidden" name="do" value="apply">
                            <input type="hidden" name="return" value="checkout">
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

                <?php if ($error): ?>
                    <p class="admin-error"><?= htmlspecialchars($error) ?></p>
                <?php endif; ?>

                <form method="post" class="admin-form">
                    <?= shop_csrf_field() ?>

                    <label>نام</label>
                    <input type="text" value="<?= htmlspecialchars($user['name']) ?>" disabled>

                    <label for="phone">شماره تماس</label>
                    <input type="text" id="phone" name="phone" maxlength="20" value="<?= htmlspecialchars($_POST['phone'] ?? ($user['phone'] ?? '')) ?>" required>

                    <label for="address">آدرس کامل</label>
                    <textarea id="address" name="address" rows="4" required><?= htmlspecialchars($_POST['address'] ?? '') ?></textarea>

                    <button type="submit" class="btn">ثبت نهایی سفارش</button>

                </form>

            <?php endif; ?>

        </div>

    </main>

    <?php require 'footer.php'; ?>

</body>

</html>
