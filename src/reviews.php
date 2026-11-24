<?php
// توابع دیدگاه کاربران روی صفحه محصول (ساخت جدول، میانگین امتیاز، گرفتن دیدگاه‌ها)

const REVIEW_MIN_LENGTH = 10;
const REVIEW_MAX_LENGTH = 1000;
const REVIEW_RATING_LABELS = [5 => 'عالی', 4 => 'خوب', 3 => 'متوسط', 2 => 'ضعیف', 1 => 'خیلی بد'];

// جدول دیدگاه‌ها رو می‌سازه (اگه نبود). هر کاربر برای هر محصول فقط یک دیدگاه می‌تونه بذاره.
function ensure_review_schema(PDO $pdo): void
{
    static $done = false;

    if ($done) {
        return;
    }

    $done = true;

    $columns = "
        id INT AUTO_INCREMENT PRIMARY KEY,
        product_id INT NOT NULL,
        user_id INT NOT NULL,
        rating TINYINT NOT NULL,
        comment TEXT NOT NULL,
        is_approved TINYINT(1) NOT NULL DEFAULT 0,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_review_user_product (product_id, user_id),
        INDEX idx_review_status (is_approved, created_at)
    ";

    try {
        // با کلید خارجی: با حذف محصول یا کاربر، دیدگاه‌هاشون هم خودکار پاک می‌شه
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS product_reviews (
                $columns,
                CONSTRAINT fk_reviews_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE,
                CONSTRAINT fk_reviews_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    } catch (PDOException $e) {
        // اگه روی این سرور کلید خارجی ساخته نشد، جدول بدون اون ساخته می‌شه (سایت بازم کار می‌کنه)
        $pdo->exec("CREATE TABLE IF NOT EXISTS product_reviews ($columns) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
}

// تعداد دیدگاه‌های تأییدشده و میانگین امتیاز یه محصول
function review_stats(PDO $pdo, int $product_id): array
{
    $stmt = $pdo->prepare('SELECT COUNT(*) AS total, AVG(rating) AS average FROM product_reviews WHERE product_id = ? AND is_approved = 1');
    $stmt->execute([$product_id]);
    $row = $stmt->fetch();

    return [
        'count' => (int) ($row['total'] ?? 0),
        'average' => (float) ($row['average'] ?? 0),
    ];
}

// دیدگاه‌های تأییدشده (جدیدترین اول). is_buyer یعنی نویسنده این محصول رو (سفارش لغوشده نه) خریده
function get_approved_reviews(PDO $pdo, int $product_id, int $limit = 30): array
{
    $stmt = $pdo->prepare("
        SELECT r.rating, r.comment, r.created_at, u.name,
               EXISTS (
                   SELECT 1 FROM orders o
                   JOIN order_items oi ON oi.order_id = o.id
                   WHERE o.user_id = r.user_id AND oi.product_id = r.product_id AND o.status <> 'لغو شده'
               ) AS is_buyer
        FROM product_reviews r
        LEFT JOIN users u ON u.id = r.user_id
        WHERE r.product_id = ? AND r.is_approved = 1
        ORDER BY r.id DESC
        LIMIT " . (int) $limit
    );
    $stmt->execute([$product_id]);

    return $stmt->fetchAll();
}

// دیدگاهی که این کاربر قبلاً برای این محصول گذاشته (تأییدشده یا نه)
function get_user_review(PDO $pdo, int $product_id, int $user_id): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM product_reviews WHERE product_id = ? AND user_id = ? LIMIT 1');
    $stmt->execute([$product_id, $user_id]);
    $row = $stmt->fetch();

    return $row ?: null;
}

// تعداد دیدگاه‌های منتظر تأیید (برای نشان توی منوی پنل ادمین)
function count_pending_reviews(PDO $pdo): int
{
    return (int) $pdo->query('SELECT COUNT(*) FROM product_reviews WHERE is_approved = 0')->fetchColumn();
}

// ستاره‌ها به‌صورت متن: مثلاً امتیاز 4 → ★★★★☆
function review_stars(float $rating): string
{
    $full = (int) max(0, min(5, round($rating)));

    return str_repeat('★', $full) . str_repeat('☆', 5 - $full);
}

// متن دیدگاه رو مرتب می‌کنه: فاصله‌های اضافه‌ی اول و آخر و خط‌های خالی پشت‌سرهم حذف می‌شن
function review_clean_comment(string $text): string
{
    $text = str_replace(["\r\n", "\r"], "\n", trim($text));

    return preg_replace("/\n{3,}/", "\n\n", $text);
}

// تعداد حرف‌های متن (نه بایت). با preg_match_all حروف فارسی درست شمرده می‌شن
// حتی روی هاستی که mbstring نصب نداره؛ اگه متن UTF-8 معتبر نباشه، طولش صفر حساب می‌شه
function review_text_length(string $text): int
{
    $count = preg_match_all('/./su', $text);

    return $count === false ? 0 : $count;
}
