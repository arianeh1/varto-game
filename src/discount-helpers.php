<?php
// توابع کد تخفیف: ساخت جدول، پیدا کردن کد، بررسی شرط‌ها و محاسبه‌ی مبلغ تخفیف
//
// نکته‌ی مهم: مبلغ تخفیف هیچ‌وقت از سمت کاربر نمی‌یاد. توی نشست فقط «خود کد» ذخیره می‌شه
// و هر بار (توی سبد و موقع ثبت نهایی سفارش) از روی قانون‌های کد توی دیتابیس دوباره حساب می‌شه.

const DISCOUNT_TYPES = ['percent' => 'درصدی', 'fixed' => 'مبلغ ثابت'];

// جدول کدها رو می‌سازه (اگه نبود) و دو ستون تخفیف رو به جدول سفارش‌ها اضافه می‌کنه
// باید قبل از beginTransaction صدا زده بشه (ALTER TABLE تراکنش رو می‌بنده)
function ensure_discount_schema(PDO $pdo): void
{
    static $done = false;

    if ($done) {
        return;
    }

    $done = true;

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS discount_codes (
            id INT AUTO_INCREMENT PRIMARY KEY,
            code VARCHAR(40) NOT NULL,
            type VARCHAR(10) NOT NULL DEFAULT 'percent',
            value BIGINT NOT NULL,
            min_order BIGINT NOT NULL DEFAULT 0,
            max_discount BIGINT NULL DEFAULT NULL,
            usage_limit INT NULL DEFAULT NULL,
            per_user_limit INT NOT NULL DEFAULT 1,
            starts_at DATETIME NULL DEFAULT NULL,
            expires_at DATETIME NULL DEFAULT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_discount_code (code)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $stmt = $pdo->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders'");
    $columns = $stmt->fetchAll(PDO::FETCH_COLUMN);

    if (!in_array('discount_code', $columns, true)) {
        $pdo->exec("ALTER TABLE orders ADD COLUMN discount_code VARCHAR(40) NULL DEFAULT NULL");
    }

    if (!in_array('discount_amount', $columns, true)) {
        $pdo->exec("ALTER TABLE orders ADD COLUMN discount_amount BIGINT NOT NULL DEFAULT 0");
    }
}

// کدی که کاربر (یا ادمین) نوشته رو استاندارد می‌کنه: بدون فاصله، حروف بزرگ، اعداد انگلیسی
function discount_normalize_code($raw): string
{
    if (!is_string($raw)) {
        return '';
    }

    return strtoupper(preg_replace('/\s+/u', '', normalize_digits($raw)));
}

function discount_find(PDO $pdo, string $code, bool $lock = false): ?array
{
    $stmt = $pdo->prepare("
        SELECT *,
               (starts_at IS NOT NULL AND starts_at > NOW()) AS not_started,
               (expires_at IS NOT NULL AND expires_at < NOW()) AS expired
        FROM discount_codes
        WHERE code = ?
        LIMIT 1" . ($lock ? ' FOR UPDATE' : '')
    );
    $stmt->execute([$code]);
    $row = $stmt->fetch();

    return $row ?: null;
}

// چند بار این کد توی سفارش‌های «لغو نشده» استفاده شده (اختیاری: فقط برای یه کاربر)
// چون از روی خود سفارش‌ها شمرده می‌شه، با لغو یا حذف سفارش، یک بار استفاده خودکار آزاد می‌شه
function discount_count_uses(PDO $pdo, string $code, ?int $user_id = null): int
{
    $sql = "SELECT COUNT(*) FROM orders WHERE discount_code = ? AND status <> 'لغو شده'";
    $params = [$code];

    if ($user_id !== null) {
        $sql .= ' AND user_id = ?';
        $params[] = $user_id;
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return (int) $stmt->fetchColumn();
}

// بررسی کامل یه کد برای یه سبد؛ خروجی: ['ok', 'error', 'discount', 'row']
// $lock = true فقط توی تراکنش ثبت سفارش: ردیف کد قفل می‌شه تا دو سفارش همزمان از ظرفیت رد نشن
function discount_evaluate(PDO $pdo, string $code, int $subtotal, ?int $user_id, bool $lock = false): array
{
    $fail = function (string $message): array {
        return ['ok' => false, 'error' => $message, 'discount' => 0, 'row' => null];
    };

    $row = $code === '' ? null : discount_find($pdo, $code, $lock);

    if ($row === null || (int) $row['is_active'] !== 1) {
        return $fail('کد تخفیف معتبر نیست.');
    }

    if ((int) $row['not_started'] === 1) {
        return $fail('این کد تخفیف هنوز فعال نشده.');
    }

    if ((int) $row['expired'] === 1) {
        return $fail('مهلت استفاده از این کد تخفیف تموم شده.');
    }

    if ($subtotal < (int) $row['min_order']) {
        return $fail('این کد برای سفارش‌های حداقل ' . number_format((int) $row['min_order']) . ' تومان قابل استفاده‌ست.');
    }

    if ($row['usage_limit'] !== null && discount_count_uses($pdo, $row['code']) >= (int) $row['usage_limit']) {
        return $fail('ظرفیت استفاده از این کد تخفیف تموم شده.');
    }

    if ($user_id !== null && (int) $row['per_user_limit'] > 0
        && discount_count_uses($pdo, $row['code'], $user_id) >= (int) $row['per_user_limit']) {
        return $fail('قبلاً از این کد تخفیف استفاده کردی.');
    }

    if ($row['type'] === 'percent') {
        $discount = intdiv($subtotal * (int) $row['value'], 100);

        if (!empty($row['max_discount'])) {
            $discount = min($discount, (int) $row['max_discount']);
        }
    } else {
        $discount = (int) $row['value'];
    }

    // تخفیف هیچ‌وقت از جمع سبد بیشتر نمی‌شه
    $discount = max(0, min($discount, $subtotal));

    if ($discount <= 0) {
        return $fail('این کد روی این سبد تخفیفی نداره.');
    }

    return ['ok' => true, 'error' => '', 'discount' => $discount, 'row' => $row];
}

// تخفیفِ فعلیِ نشست (برای نشون دادن توی سبد و تسویه). اگه کد دیگه معتبر نبود از نشست پاک می‌شه
// خروجی: ['code' => کد اعمال‌شده یا '', 'amount' => مبلغ تخفیف, 'error' => پیام خطا (اگه کد حذف شد)]
function discount_current(PDO $pdo, int $subtotal, ?int $user_id): array
{
    $code = isset($_SESSION['discount_code']) && is_string($_SESSION['discount_code']) ? $_SESSION['discount_code'] : '';

    if ($code === '') {
        return ['code' => '', 'amount' => 0, 'error' => ''];
    }

    $check = discount_evaluate($pdo, $code, $subtotal, $user_id);

    if (!$check['ok']) {
        unset($_SESSION['discount_code']);

        return ['code' => '', 'amount' => 0, 'error' => $check['error'] . ' کد از سبدت حذف شد.'];
    }

    return ['code' => $check['row']['code'], 'amount' => $check['discount'], 'error' => ''];
}
