<?php
// برداشتن یه آیتم از سبد خرید (فقط با POST و توکن CSRF)
require_once __DIR__ . '/session-start.php';
require_once 'shop-helpers.php';

// کلید آیتم سبد: «آیدی محصول» یا «آیدی محصول-آیدی رنگ»
$key = $_POST['key'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && shop_csrf_valid() && is_string($key) && preg_match('/^\d+(-\d+)?$/', $key)) {
    unset($_SESSION['cart'][$key]);
}

header('Location: cart.php');
exit;
