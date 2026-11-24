<?php
// ثبت دیدگاه کاربر برای یه محصول (فقط با POST و توکن CSRF، فقط برای کاربر واردشده)
require_once __DIR__ . '/session-start.php';
require 'config.php';
require_once 'shop-helpers.php';
require_once 'reviews.php';

$product_id = isset($_POST['product_id']) && is_string($_POST['product_id']) && ctype_digit($_POST['product_id']) ? (int) $_POST['product_id'] : 0;

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || $product_id < 1) {
    header('Location: index.php');
    exit;
}

$back = 'product.php?id=' . $product_id . '#reviews';

// پیام نتیجه که بالای فرم دیدگاه نشون داده می‌شه
function review_notice(string $type, string $text): void
{
    $_SESSION['review_notice'] = ['type' => $type, 'text' => $text];
}

if (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$rating = isset($_POST['rating']) && is_string($_POST['rating']) && ctype_digit($_POST['rating']) ? (int) $_POST['rating'] : 0;
$comment = review_clean_comment(isset($_POST['comment']) && is_string($_POST['comment']) ? $_POST['comment'] : '');
$length = review_text_length($comment);

// اگه خطایی بود، متن نوشته‌شده توی فرم حفظ می‌شه
$_SESSION['review_old'] = ['rating' => $rating, 'comment' => $comment];

$stmt = $pdo->prepare('SELECT id FROM products WHERE id = ?');
$stmt->execute([$product_id]);

if (!shop_csrf_valid()) {
    review_notice('error', 'نشست منقضی شده؛ دوباره امتحان کن.');
} elseif (!$stmt->fetch()) {
    review_notice('error', 'این محصول پیدا نشد.');
} elseif ($rating < 1 || $rating > 5) {
    review_notice('error', 'یک امتیاز از ۱ تا ۵ انتخاب کن.');
} elseif ($length < REVIEW_MIN_LENGTH) {
    review_notice('error', 'متن دیدگاه باید حداقل ' . REVIEW_MIN_LENGTH . ' حرف باشه.');
} elseif ($length > REVIEW_MAX_LENGTH) {
    review_notice('error', 'متن دیدگاه خیلی طولانیه (حداکثر ' . REVIEW_MAX_LENGTH . ' حرف).');
} else {
    ensure_review_schema($pdo);

    try {
        $stmt = $pdo->prepare('INSERT INTO product_reviews (product_id, user_id, rating, comment) VALUES (?, ?, ?, ?)');
        $stmt->execute([$product_id, (int) $_SESSION['user_id'], $rating, $comment]);

        unset($_SESSION['review_old']);
        review_notice('success', 'ممنون! دیدگاهت ثبت شد و بعد از تأیید مدیریت نمایش داده می‌شه.');
    } catch (PDOException $e) {
        // کد 23000 یعنی این کاربر قبلاً برای این محصول دیدگاه گذاشته
        if ($e->getCode() === '23000') {
            review_notice('error', 'قبلاً برای این محصول دیدگاه ثبت کردی.');
        } else {
            error_log('Review insert failed: ' . $e->getMessage());
            review_notice('error', 'ثبت دیدگاه با خطا مواجه شد. کمی بعد دوباره امتحان کن.');
        }
    }
}

header('Location: ' . $back);
exit;
