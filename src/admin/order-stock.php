<?php
// هماهنگ‌کردن موجودی انبار با وضعیت سفارش (وقتی سفارش لغو، دوباره فعال یا حذف می‌شه)
//
// قاعده: سفارشی که «لغو نشده» باشه، موجودی کالاهاش از انبار کم شده؛
//  - لغو شدن   → موجودی برمی‌گرده
//  - برگشتن از لغو به وضعیت دیگه → دوباره از انبار کم می‌شه (اگه موجودی کافی باشه)
//  - حذف سفارشِ «در حال بررسی» → موجودی برمی‌گرده (کالا هنوز نرفته)
//  - حذف سفارشِ «انجام شد» → موجودی دست نمی‌خوره (کالا تحویل داده شده)
//
// همه‌ی این توابع باید داخل یه تراکنش (beginTransaction) صدا زده بشن،
// و قبلش ensure_color_schema($pdo) اجرا شده باشه (ستون color_id توی order_items).

// موجودی اقلام سفارش رو برمی‌گردونه ($mode = 'restore') یا دوباره کم می‌کنه ($mode = 'deduct').
// خروجی: اسم اقلامی که خودکار انجام نشدن (مثلاً رنگشون دیگه وجود نداره)
// اگه موقع 'deduct' موجودی کافی نباشه، RuntimeException پرت می‌شه
function change_order_stock(PDO $pdo, int $order_id, string $mode): array
{
    $stmt = $pdo->prepare("SELECT * FROM order_items WHERE order_id = ?");
    $stmt->execute([$order_id]);
    $items = $stmt->fetchAll();

    $skipped = [];

    foreach ($items as $item) {
        $qty = (int) $item['quantity'];
        $product_id = (int) $item['product_id'];

        $stmt = $pdo->prepare("SELECT id FROM products WHERE id = ?");
        $stmt->execute([$product_id]);

        if (!$stmt->fetch()) {
            $skipped[] = $item['product_name'];
            continue;
        }

        // رنگ‌های این محصول (اگه رنگ داشته باشه، موجودی هر رنگ جداست)
        $stmt = $pdo->prepare("SELECT id, name FROM product_colors WHERE product_id = ?");
        $stmt->execute([$product_id]);
        $colors = $stmt->fetchAll();

        $color_id = 0;

        if ($colors) {
            if (!empty($item['color_id'])) {
                foreach ($colors as $color) {
                    if ((int) $color['id'] === (int) $item['color_id']) {
                        $color_id = (int) $color['id'];
                    }
                }
            } else {
                // سفارش‌های قدیمی (قبل از ذخیره‌ی color_id): رنگ رو از روی اسم آیتم پیدا می‌کنیم
                // اسم آیتم به این شکله: «نام محصول (رنگ: مشکی)»
                foreach ($colors as $color) {
                    if (str_ends_with($item['product_name'], ' (رنگ: ' . $color['name'] . ')')) {
                        $color_id = (int) $color['id'];
                        break;
                    }
                }
            }

            if ($color_id === 0) {
                // رنگ این آیتم پیدا نشد (مثلاً بعداً حذف شده)؛ بهتره ادمین دستی نگاه کنه
                $skipped[] = $item['product_name'];
                continue;
            }
        } elseif (!empty($item['color_id'])) {
            // آیتم رنگ داشته ولی الان هیچ رنگی برای محصول نمونده
            $skipped[] = $item['product_name'];
            continue;
        }

        if ($mode === 'restore') {
            if ($color_id > 0) {
                $stmt = $pdo->prepare("UPDATE product_colors SET stock = stock + ? WHERE id = ? AND product_id = ?");
                $stmt->execute([$qty, $color_id, $product_id]);
            }

            // موجودی کل محصول (برای محصول رنگی، مجموع رنگ‌ها) هم هم‌گام می‌شه
            $stmt = $pdo->prepare("UPDATE products SET stock = stock + ? WHERE id = ?");
            $stmt->execute([$qty, $product_id]);
        } else {
            if ($color_id > 0) {
                $stmt = $pdo->prepare("UPDATE product_colors SET stock = stock - ? WHERE id = ? AND product_id = ? AND stock >= ?");
                $stmt->execute([$qty, $color_id, $product_id, $qty]);

                $stmt_ok = $stmt->rowCount() > 0;

                if ($stmt_ok) {
                    $stmt = $pdo->prepare("UPDATE products SET stock = GREATEST(stock - ?, 0) WHERE id = ?");
                    $stmt->execute([$qty, $product_id]);
                }
            } else {
                $stmt = $pdo->prepare("UPDATE products SET stock = stock - ? WHERE id = ? AND stock >= ?");
                $stmt->execute([$qty, $product_id, $qty]);

                $stmt_ok = $stmt->rowCount() > 0;
            }

            if (!$stmt_ok) {
                throw new RuntimeException('موجودی «' . $item['product_name'] . '» برای فعال کردن دوباره‌ی این سفارش کافی نیست.');
            }
        }
    }

    return $skipped;
}

// وضعیت سفارش رو عوض می‌کنه و موجودی انبار رو با اون هماهنگ می‌کنه.
// خروجی: جمله‌ی توضیحی برای پیام موفقیت (مثلاً «موجودی کالاها به انبار برگشت.») یا رشته‌ی خالی
// اگه سفارش پیدا نشه یا موجودی کافی نباشه، RuntimeException پرت می‌شه
function set_order_status(PDO $pdo, int $order_id, string $new_status): string
{
    $stmt = $pdo->prepare("SELECT status FROM orders WHERE id = ? FOR UPDATE");
    $stmt->execute([$order_id]);
    $old_status = $stmt->fetchColumn();

    if ($old_status === false) {
        throw new RuntimeException('این سفارش پیدا نشد.');
    }

    if ($old_status === $new_status) {
        return '';
    }

    $note = '';
    $skipped = [];

    if ($new_status === 'لغو شده') {
        $skipped = change_order_stock($pdo, $order_id, 'restore');
        $note = ' موجودی کالاها به انبار برگشت.';
    } elseif ($old_status === 'لغو شده') {
        $skipped = change_order_stock($pdo, $order_id, 'deduct');
        $note = ' موجودی کالاها دوباره از انبار کم شد.';
    }

    $stmt = $pdo->prepare("UPDATE orders SET status = ? WHERE id = ?");
    $stmt->execute([$new_status, $order_id]);

    if ($skipped) {
        $note .= ' (برای این اقلام خودکار انجام نشد، دستی موجودیشون رو بررسی کن: ' . implode('، ', $skipped) . ')';
    }

    return $note;
}
