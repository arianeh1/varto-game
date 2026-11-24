<?php
// محصولات مرتبط پرفروش: محصول‌های هم‌دسته (بعد، دسته‌ی بزرگ‌تر بالاش) که بیشتر از همه فروخته شدن
// «فروش» از روی سفارش‌های لغو‌نشده شمرده می‌شه. اگه فروشی نبود، جدیدترین محصول‌ها میان.

// محصول‌های یه گروه دسته رو (به‌جز محصول‌های $exclude) از پرفروش به کم‌فروش برمی‌گردونه
function related_fetch(PDO $pdo, array $category_ids, array $exclude, int $limit): array
{
    if (!$category_ids || $limit < 1) {
        return [];
    }

    $in_categories = implode(',', array_fill(0, count($category_ids), '?'));
    $not_products = implode(',', array_fill(0, count($exclude), '?'));

    $stmt = $pdo->prepare("
        SELECT products.*, categories.name AS category_name, COALESCE(sales.sold, 0) AS sold
        FROM products
        LEFT JOIN categories ON products.category_id = categories.id
        LEFT JOIN (
            SELECT order_items.product_id, SUM(order_items.quantity) AS sold
            FROM order_items
            JOIN orders ON orders.id = order_items.order_id
            WHERE orders.status <> 'لغو شده'
            GROUP BY order_items.product_id
        ) AS sales ON sales.product_id = products.id
        WHERE products.category_id IN ($in_categories)
          AND products.id NOT IN ($not_products)
        ORDER BY sold DESC, products.id DESC
        LIMIT " . (int) $limit
    );
    $stmt->execute(array_merge(array_map('intval', $category_ids), array_map('intval', $exclude)));

    return $stmt->fetchAll();
}

// حداکثر $limit محصول مرتبط با $product
function get_related_bestsellers(PDO $pdo, array $product, int $limit = 10): array
{
    $product_id = (int) $product['id'];
    $category_id = (int) ($product['category_id'] ?? 0);

    if ($category_id < 1) {
        return [];
    }

    $tree = category_tree($pdo);
    $path = category_path($tree, $category_id);

    // اول همون دسته (و زیرشاخه‌هاش)، بعد اگه کم بود کل دسته‌ی والد
    $groups = [category_descendant_ids($tree, $category_id)];

    if (count($path) >= 2) {
        $parent_id = (int) $path[count($path) - 2]['id'];
        $groups[] = category_descendant_ids($tree, $parent_id);
    }

    $result = [];
    $exclude = [$product_id];

    foreach ($groups as $category_ids) {
        foreach (related_fetch($pdo, $category_ids, $exclude, $limit - count($result)) as $row) {
            $result[] = $row;
            $exclude[] = (int) $row['id'];
        }

        if (count($result) >= $limit) {
            break;
        }
    }

    return $result;
}
