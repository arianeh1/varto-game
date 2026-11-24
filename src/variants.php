<?php
// منطق مشترک «رنگ‌های محصول» (هم فروشگاه، هم پنل ادمین)
//
// ایده‌ی کلی:
//  - هر محصول می‌تونه چند رنگ داشته باشه؛ هر رنگ قیمت، موجودی و عکس‌های خودش رو داره (جدول product_colors)
//  - عکس‌های هر رنگ توی همون جدول product_images ذخیره می‌شن، با ستون color_id
//    (color_id خالی = عکس‌های خود محصول، برای محصولی که رنگ نداره)
//  - ستون‌های price / old_price / stock / image خود جدول products برای محصول رنگی «خلاصه‌ی رنگ‌ها» هستن
//    (ارزون‌ترین قیمت، جمع موجودی، اولین عکس)، تا لیست محصولات، فیلتر قیمت و مرتب‌سازی مثل قبل کار کنن

// جدول رنگ‌ها و ستون color_id رو می‌سازه، اگه هنوز نباشن (فقط بار اول کاری انجام می‌ده)
function ensure_color_schema(PDO $pdo): void
{
    static $checked = false;

    if ($checked) {
        return;
    }

    $checked = true;

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS product_colors (
            id INT AUTO_INCREMENT PRIMARY KEY,
            product_id INT NOT NULL,
            name VARCHAR(100) NOT NULL,
            hex VARCHAR(7) NULL DEFAULT NULL,
            price BIGINT UNSIGNED NOT NULL DEFAULT 0,
            old_price BIGINT UNSIGNED NULL DEFAULT NULL,
            stock INT NOT NULL DEFAULT 0,
            sort_order INT NOT NULL DEFAULT 0,
            INDEX idx_product_colors_product (product_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $has_column = $pdo->query("SHOW COLUMNS FROM product_images LIKE 'color_id'")->fetch();

    if (!$has_column) {
        $pdo->exec("ALTER TABLE product_images ADD COLUMN color_id INT NULL DEFAULT NULL, ADD INDEX idx_product_images_color (color_id)");
    }

    // ستون color_id توی اقلام سفارش: با لغو سفارش، موجودی «همون رنگ» به انبار برمی‌گرده
    $has_column = $pdo->query("SHOW COLUMNS FROM order_items LIKE 'color_id'")->fetch();

    if (!$has_column) {
        $pdo->exec("ALTER TABLE order_items ADD COLUMN color_id INT NULL DEFAULT NULL AFTER product_id");
    }

    ensure_money_columns($pdo);
}

// ستون‌های قیمت و جمع سفارش اگه هنوز int هستن (سقف حدود ۲.۱ میلیارد)، به BIGINT تبدیل می‌شن،
// تا سبد خریدهای بزرگ موقع ثبت سفارش خطا ندن. اگه قبلاً تبدیل شده باشن، کاری انجام نمی‌شه.
function ensure_money_columns(PDO $pdo): void
{
    $definitions = [
        'products.price'          => 'BIGINT NOT NULL',
        'products.old_price'      => 'BIGINT NULL DEFAULT NULL',
        'orders.total_price'      => 'BIGINT NOT NULL',
        'order_items.price'       => 'BIGINT NOT NULL',
    ];

    try {
        $stmt = $pdo->query("
            SELECT TABLE_NAME AS t, COLUMN_NAME AS c
            FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND DATA_TYPE = 'int'
              AND ((TABLE_NAME = 'products' AND COLUMN_NAME IN ('price', 'old_price'))
                OR (TABLE_NAME = 'orders' AND COLUMN_NAME = 'total_price')
                OR (TABLE_NAME = 'order_items' AND COLUMN_NAME = 'price'))
        ");

        foreach ($stmt->fetchAll() as $row) {
            $table = strtolower($row['t']);
            $column = strtolower($row['c']);

            if (isset($definitions["$table.$column"])) {
                $pdo->exec("ALTER TABLE `$table` MODIFY `$column` " . $definitions["$table.$column"]);
            }
        }
    } catch (PDOException $e) {
        // اگه تبدیل انجام نشد (مثلاً دسترسی ALTER نیست) سایت کارش رو ادامه می‌ده
        error_log('ensure_money_columns: ' . $e->getMessage());
    }
}

// کد رنگ معتبر (#rrggbb) یا مقدار پیش‌فرض
function color_hex($hex, string $default = '#cccccc'): string
{
    return is_string($hex) && preg_match('/^#[0-9a-fA-F]{6}$/', $hex) ? strtolower($hex) : $default;
}

// رنگ‌های یه محصول، هرکدوم با لیست عکس‌های خودش: $color['images'] = [['id' => .., 'image' => ..], ...]
function get_product_colors(PDO $pdo, int $product_id): array
{
    $stmt = $pdo->prepare("SELECT * FROM product_colors WHERE product_id = ? ORDER BY sort_order, id");
    $stmt->execute([$product_id]);
    $colors = $stmt->fetchAll();

    if (!$colors) {
        return [];
    }

    $ids = array_column($colors, 'id');
    $placeholders = implode(',', array_fill(0, count($ids), '?'));

    $stmt = $pdo->prepare("SELECT id, color_id, image FROM product_images WHERE color_id IN ($placeholders) ORDER BY id");
    $stmt->execute($ids);

    $images = [];
    foreach ($stmt->fetchAll() as $row) {
        $images[$row['color_id']][] = ['id' => $row['id'], 'image' => $row['image']];
    }

    foreach ($colors as $i => $color) {
        $colors[$i]['images'] = $images[$color['id']] ?? [];
    }

    return $colors;
}

// ستون‌های خلاصه‌ی جدول products رو از روی رنگ‌ها به‌روز می‌کنه:
// قیمت = ارزون‌ترین رنگ، موجودی = جمع موجودی رنگ‌ها، عکس اصلی = اولین عکس اولین رنگ
function sync_product_from_colors(PDO $pdo, int $product_id): void
{
    $colors = get_product_colors($pdo, $product_id);

    if (!$colors) {
        return;
    }

    $cheapest = $colors[0];
    $stock = 0;
    $image = null;

    foreach ($colors as $color) {
        $stock += (int) $color['stock'];

        if ((int) $color['price'] < (int) $cheapest['price']) {
            $cheapest = $color;
        }

        if ($image === null && !empty($color['images'])) {
            $image = $color['images'][0]['image'];
        }
    }

    $old_price = !empty($cheapest['old_price']) && $cheapest['old_price'] > $cheapest['price'] ? $cheapest['old_price'] : null;

    $sql = "UPDATE products SET price = ?, old_price = ?, stock = ?" . ($image !== null ? ", image = ?" : "") . " WHERE id = ?";
    $params = [$cheapest['price'], $old_price, $stock];

    if ($image !== null) {
        $params[] = $image;
    }

    $params[] = $product_id;

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
}

// ---------------------------------------------------------------
// سبد خرید: کلید هر آیتم «آیدی محصول» یا (برای محصول رنگی) «آیدی محصول-آیدی رنگ» ئه
// ---------------------------------------------------------------
function cart_key(int $product_id, int $color_id = 0): string
{
    return $color_id > 0 ? $product_id . '-' . $color_id : (string) $product_id;
}

// خروجی: [آیدی محصول, آیدی رنگ (صفر یعنی بدون رنگ)]
function cart_parse_key($key): array
{
    $parts = explode('-', (string) $key);

    return [(int) $parts[0], (int) ($parts[1] ?? 0)];
}

// آیتم‌های سبد رو با قیمت، موجودی و عکس واقعی از دیتابیس برمی‌گردونه.
// آیتمی که محصول یا رنگش دیگه وجود نداره (یا رنگ‌دار شده و رنگش انتخاب نشده) نادیده گرفته می‌شه.
function cart_load_items(PDO $pdo, array $cart): array
{
    $parsed = [];
    $product_ids = [];

    foreach ($cart as $key => $qty) {
        [$product_id, $color_id] = cart_parse_key($key);

        if ($product_id > 0 && (int) $qty > 0) {
            $parsed[] = [$key, $product_id, $color_id, (int) $qty];
            $product_ids[$product_id] = true;
        }
    }

    if (!$parsed) {
        return [];
    }

    $ids = array_keys($product_ids);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));

    $stmt = $pdo->prepare("SELECT * FROM products WHERE id IN ($placeholders)");
    $stmt->execute($ids);

    $products = [];
    foreach ($stmt->fetchAll() as $product) {
        $products[$product['id']] = $product;
    }

    $stmt = $pdo->prepare("
        SELECT product_colors.*,
               (SELECT image FROM product_images WHERE color_id = product_colors.id ORDER BY id LIMIT 1) AS main_image
        FROM product_colors
        WHERE product_id IN ($placeholders)
    ");
    $stmt->execute($ids);

    $colors = [];
    $products_with_colors = [];
    foreach ($stmt->fetchAll() as $color) {
        $colors[$color['id']] = $color;
        $products_with_colors[$color['product_id']] = true;
    }

    $items = [];

    foreach ($parsed as [$key, $product_id, $color_id, $qty]) {
        if (!isset($products[$product_id])) {
            continue;
        }

        $product = $products[$product_id];

        if (isset($products_with_colors[$product_id])) {
            if ($color_id <= 0 || !isset($colors[$color_id]) || (int) $colors[$color_id]['product_id'] !== $product_id) {
                continue;
            }

            $color = $colors[$color_id];
            $price = (int) $color['price'];
            $stock = (int) $color['stock'];
            $image = $color['main_image'] ?: $product['image'];
            $label = $product['name'] . ' (رنگ: ' . $color['name'] . ')';
        } else {
            if ($color_id > 0) {
                continue;
            }

            $color = null;
            $price = (int) $product['price'];
            $stock = (int) $product['stock'];
            $image = $product['image'];
            $label = $product['name'];
        }

        $items[] = [
            'key'       => $key,
            'product'   => $product,
            'color'     => $color,
            'label'     => $label,
            'image'     => $image,
            'price'     => $price,
            'stock'     => $stock,
            'quantity'  => $qty,
            'subtotal'  => $price * $qty,
        ];
    }

    return $items;
}
