<?php
// توابع لیست علاقه‌مندی‌ها (جدول wishlist: هر کاربر هر محصول رو حداکثر یک بار می‌تونه اضافه کنه)

// جدول رو می‌سازه (اگه نبود). با حذف کاربر یا محصول، ردیف‌های مربوطه خودکار پاک می‌شن
function ensure_wishlist_schema(PDO $pdo): void
{
    static $done = false;

    if ($done) {
        return;
    }

    $done = true;

    $columns = "
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        product_id INT NOT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_wishlist_user_product (user_id, product_id)
    ";

    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS wishlist (
                $columns,
                CONSTRAINT fk_wishlist_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
                CONSTRAINT fk_wishlist_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    } catch (PDOException $e) {
        // اگه روی این سرور کلید خارجی ساخته نشد، جدول بدون اون ساخته می‌شه
        $pdo->exec("CREATE TABLE IF NOT EXISTS wishlist ($columns) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
}

// شناسه‌ی محصول‌های علاقه‌مندی یه کاربر (برای پر کردن قلب‌ها)
function wishlist_ids(PDO $pdo, int $user_id): array
{
    $stmt = $pdo->prepare('SELECT product_id FROM wishlist WHERE user_id = ?');
    $stmt->execute([$user_id]);

    return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}

// محصول‌های علاقه‌مندی (جدیدترین اول) با همون ستون‌هایی که product-card.php لازم داره
function get_wishlist_products(PDO $pdo, int $user_id): array
{
    $stmt = $pdo->prepare("
        SELECT products.*, categories.name AS category_name
        FROM wishlist
        JOIN products ON products.id = wishlist.product_id
        LEFT JOIN categories ON products.category_id = categories.id
        WHERE wishlist.user_id = ?
        ORDER BY wishlist.id DESC
    ");
    $stmt->execute([$user_id]);

    return $stmt->fetchAll();
}

// آدرس برگشت بعد از افزودن/حذف: فقط مسیر داخل همین سایت قبول می‌شه (جلوگیری از redirect به سایت دیگه)
function wishlist_safe_return($url, string $default = 'favorites.php'): string
{
    if (!is_string($url) || $url === '' || strlen($url) > 300) {
        return $default;
    }

    $is_local_path = $url[0] === '/' && !preg_match('#^//#', $url);
    $is_relative = (bool) preg_match('#^[A-Za-z0-9_\-]+\.php(\?[^\s\\\\]*)?(\#[\w\-]*)?$#', $url);
    $has_bad_chars = (bool) preg_match('/[\x00-\x1F\x7F\\\\]/', $url);

    return (($is_local_path || $is_relative) && !$has_bad_chars) ? $url : $default;
}
