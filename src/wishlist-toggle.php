<?php
// افزودن یا حذف یه محصول از علاقه‌مندی‌ها (فقط POST + توکن CSRF + کاربر واردشده)
// دو حالت جواب می‌ده: اگه درخواست از جاوااسکریپت صفحه بیاد JSON، وگرنه redirect به صفحه‌ی قبلی
require_once __DIR__ . '/session-start.php';
require 'config.php';
require_once 'shop-helpers.php';
require_once 'wishlist-helpers.php';

$wants_json = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch';
$back = wishlist_safe_return($_POST['return'] ?? '');

function wishlist_respond(bool $wants_json, int $status, array $payload, string $redirect): void
{
    if ($wants_json) {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    } else {
        header('Location: ' . $redirect);
    }

    exit;
}

$product_id = isset($_POST['product_id']) && is_string($_POST['product_id']) && ctype_digit($_POST['product_id']) ? (int) $_POST['product_id'] : 0;

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || $product_id < 1) {
    wishlist_respond($wants_json, 400, ['ok' => false], 'index.php');
}

if (empty($_SESSION['user_id'])) {
    wishlist_respond($wants_json, 401, ['ok' => false, 'login' => true], 'login.php');
}

if (!shop_csrf_valid()) {
    wishlist_respond($wants_json, 403, ['ok' => false], $back);
}

$user_id = (int) $_SESSION['user_id'];

try {
    ensure_wishlist_schema($pdo);

    $stmt = $pdo->prepare('SELECT id FROM products WHERE id = ?');
    $stmt->execute([$product_id]);

    if (!$stmt->fetch()) {
        wishlist_respond($wants_json, 404, ['ok' => false], $back);
    }

    // اول حذف رو امتحان می‌کنیم؛ اگه چیزی حذف نشد یعنی توی لیست نبود و باید اضافه بشه
    $stmt = $pdo->prepare('DELETE FROM wishlist WHERE user_id = ? AND product_id = ?');
    $stmt->execute([$user_id, $product_id]);
    $added = $stmt->rowCount() === 0;

    if ($added) {
        try {
            $stmt = $pdo->prepare('INSERT INTO wishlist (user_id, product_id) VALUES (?, ?)');
            $stmt->execute([$user_id, $product_id]);
        } catch (PDOException $e) {
            // کد 23000 یعنی همزمان یه درخواست دیگه همین محصول رو اضافه کرده؛ مشکلی نیست
            if ($e->getCode() !== '23000') {
                throw $e;
            }
        }
    }

    $count = count(wishlist_ids($pdo, $user_id));
} catch (PDOException $e) {
    error_log('Wishlist toggle failed: ' . $e->getMessage());
    wishlist_respond($wants_json, 500, ['ok' => false], $back);
}

wishlist_respond($wants_json, 200, ['ok' => true, 'added' => $added, 'count' => $count], $back);
