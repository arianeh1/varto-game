<?php
// اعمال یا حذف کد تخفیف روی سبد خرید (فقط POST + توکن CSRF)
require_once __DIR__ . '/session-start.php';
require 'config.php';
require_once 'variants.php';
require_once 'shop-helpers.php';
require_once 'discount-helpers.php';

// بعد از انجام کار به همون صفحه‌ای برمی‌گردیم که کاربر توش بود (فقط این دو صفحه مجازن)
$back = isset($_POST['return']) && $_POST['return'] === 'checkout' ? 'checkout.php' : 'cart.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . $back);
    exit;
}

function discount_notice(string $type, string $text): void
{
    $_SESSION['discount_notice'] = ['type' => $type, 'text' => $text];
}

$do = isset($_POST['do']) && is_string($_POST['do']) ? $_POST['do'] : '';

if (!shop_csrf_valid()) {
    discount_notice('error', 'نشست منقضی شده؛ دوباره امتحان کن.');
} elseif ($do === 'remove') {
    unset($_SESSION['discount_code']);
    discount_notice('success', 'کد تخفیف حذف شد.');
} elseif ($do === 'apply') {
    $code = discount_normalize_code($_POST['code'] ?? '');

    if ($code === '' || strlen($code) > 40) {
        discount_notice('error', 'کد تخفیف رو وارد کن.');
    } else {
        try {
            ensure_discount_schema($pdo);
            ensure_color_schema($pdo);

            $cart_items = cart_load_items($pdo, $_SESSION['cart'] ?? []);
            $subtotal = (int) array_sum(array_column($cart_items, 'subtotal'));
            $user_id = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;

            $check = discount_evaluate($pdo, $code, $subtotal, $user_id);

            if ($check['ok']) {
                $_SESSION['discount_code'] = $check['row']['code'];
                discount_notice('success', 'کد تخفیف اعمال شد.');
            } else {
                discount_notice('error', $check['error']);
            }
        } catch (PDOException $e) {
            error_log('Discount apply failed: ' . $e->getMessage());
            discount_notice('error', 'اعمال کد تخفیف با خطا مواجه شد. کمی بعد دوباره امتحان کن.');
        }
    }
}

header('Location: ' . $back);
exit;
