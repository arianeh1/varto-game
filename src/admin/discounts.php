<?php
require 'auth-check.php';
require '../config.php';
require_once '../shop-helpers.php';
require_once '../discount-helpers.php';

ensure_discount_schema($pdo);

$error = '';
$old = ['code' => '', 'type' => 'percent', 'value' => '', 'min_order' => '', 'max_discount' => '',
        'usage_limit' => '', 'per_user_limit' => '1', 'starts_at' => '', 'expires_at' => ''];

// عدد صحیح از فیلد فرم (اعداد فارسی و ویرگول قبول می‌شه). اگه عدد نبود null برمی‌گردونه؛ خالی = ''
function discount_int_field($raw)
{
    if (!is_string($raw)) {
        return null;
    }

    $clean = str_replace([',', '،', ' '], '', normalize_digits(trim($raw)));

    if ($clean === '') {
        return '';
    }

    return ctype_digit($clean) && strlen($clean) <= 15 ? (int) $clean : null;
}

// «2026-11-30T23:59» (از datetime-local) رو به فرمت دیتابیس تبدیل می‌کنه؛ خالی = ''، نامعتبر = null
function discount_datetime_field($raw)
{
    if (!is_string($raw) || trim($raw) === '') {
        return '';
    }

    $date = DateTime::createFromFormat('Y-m-d\TH:i', trim($raw));

    return $date ? $date->format('Y-m-d H:i:00') : null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($old as $key => $default) {
        $old[$key] = isset($_POST[$key]) && is_string($_POST[$key]) ? trim($_POST[$key]) : $default;
    }

    $code = discount_normalize_code($old['code']);
    $type = $old['type'];
    $value = discount_int_field($old['value']);
    $min_order = discount_int_field($old['min_order']);
    $max_discount = discount_int_field($old['max_discount']);
    $usage_limit = discount_int_field($old['usage_limit']);
    $per_user_limit = discount_int_field($old['per_user_limit']);
    $starts_at = discount_datetime_field($old['starts_at']);
    $expires_at = discount_datetime_field($old['expires_at']);

    if (!csrf_valid()) {
        $error = 'درخواست معتبر نبود. صفحه رو رفرش کن و دوباره امتحان کن.';
    } elseif (!preg_match('/^[A-Z0-9_\-]{3,40}$/', $code)) {
        $error = 'کد باید ۳ تا ۴۰ حرف انگلیسی، عدد یا _ - باشه (مثلاً WELCOME10).';
    } elseif (!isset(DISCOUNT_TYPES[$type])) {
        $error = 'نوع تخفیف معتبر نیست.';
    } elseif (!is_int($value) || $value < 1) {
        $error = 'مقدار تخفیف باید یه عدد بزرگ‌تر از صفر باشه.';
    } elseif ($type === 'percent' && $value > 100) {
        $error = 'تخفیف درصدی نمی‌تونه بیشتر از ۱۰۰ باشه.';
    } elseif ($min_order === null || $max_discount === null || $usage_limit === null || $per_user_limit === null) {
        $error = 'حداقل سفارش، سقف تخفیف و محدودیت‌ها باید عدد (یا خالی) باشن.';
    } elseif ($starts_at === null || $expires_at === null) {
        $error = 'تاریخ‌ها معتبر نیستن.';
    } elseif ($starts_at !== '' && $expires_at !== '' && $expires_at <= $starts_at) {
        $error = 'تاریخ پایان باید بعد از تاریخ شروع باشه.';
    } else {
        try {
            $stmt = $pdo->prepare("
                INSERT INTO discount_codes (code, type, value, min_order, max_discount, usage_limit, per_user_limit, starts_at, expires_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $code,
                $type,
                $value,
                $min_order === '' ? 0 : $min_order,
                ($type === 'percent' && $max_discount !== '' && $max_discount > 0) ? $max_discount : null,
                ($usage_limit === '' || $usage_limit < 1) ? null : $usage_limit,
                $per_user_limit === '' ? 1 : $per_user_limit,
                $starts_at === '' ? null : $starts_at,
                $expires_at === '' ? null : $expires_at,
            ]);

            flash_set('success', 'کد تخفیف «' . $code . '» ساخته شد.');
            header('Location: discounts.php');
            exit;
        } catch (PDOException $e) {
            $error = $e->getCode() === '23000' ? 'این کد قبلاً ساخته شده.' : 'ساخت کد با خطا مواجه شد.';
        }
    }
}

$codes = $pdo->query("
    SELECT d.*,
           (d.expires_at IS NOT NULL AND d.expires_at < NOW()) AS is_expired,
           (d.starts_at IS NOT NULL AND d.starts_at > NOW()) AS not_started,
           (SELECT COUNT(*) FROM orders o WHERE o.discount_code = d.code AND o.status <> 'لغو شده') AS used_count
    FROM discount_codes d
    ORDER BY d.id DESC
")->fetchAll();
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>کدهای تخفیف - Varto Game</title>
    <link rel="stylesheet" href="../style.css?v=<?= @filemtime(__DIR__ . '/../style.css') ?>">
</head>

<body class="admin-page">

    <?php require 'admin-nav.php'; ?>

    <div class="admin-wrapper">

        <div class="admin-topbar">
            <h1>کدهای تخفیف</h1>
        </div>

        <?php if (empty($codes)): ?>
            <p class="admin-empty-box">هنوز کد تخفیفی نساختی.</p>
        <?php else: ?>
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>کد</th>
                        <th>تخفیف</th>
                        <th>حداقل سفارش</th>
                        <th>استفاده</th>
                        <th>اعتبار</th>
                        <th>وضعیت</th>
                        <th>عملیات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($codes as $row): ?>
                        <tr>
                            <td><strong><?= htmlspecialchars($row['code']) ?></strong></td>
                            <td>
                                <?php if ($row['type'] === 'percent'): ?>
                                    <?= (int) $row['value'] ?>٪
                                    <?php if (!empty($row['max_discount'])): ?>
                                        <small>(حداکثر <?= number_format((int) $row['max_discount']) ?> تومان)</small>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <?= number_format((int) $row['value']) ?> تومان
                                <?php endif; ?>
                            </td>
                            <td><?= (int) $row['min_order'] > 0 ? number_format((int) $row['min_order']) . ' تومان' : '-' ?></td>
                            <td>
                                <?= (int) $row['used_count'] ?><?= $row['usage_limit'] !== null ? ' از ' . (int) $row['usage_limit'] : '' ?>
                                <br><small>هر کاربر: <?= (int) $row['per_user_limit'] > 0 ? (int) $row['per_user_limit'] . ' بار' : 'نامحدود' ?></small>
                            </td>
                            <td>
                                <small>
                                    <?= $row['starts_at'] ? 'از <span dir="ltr">' . htmlspecialchars(substr($row['starts_at'], 0, 16)) . '</span>' : 'از همین الان' ?><br>
                                    <?= $row['expires_at'] ? 'تا <span dir="ltr">' . htmlspecialchars(substr($row['expires_at'], 0, 16)) . '</span>' : 'بدون تاریخ پایان' ?>
                                </small>
                            </td>
                            <td>
                                <?php if (!(int) $row['is_active']): ?>
                                    <span class="status-badge status-cancelled">غیرفعال</span>
                                <?php elseif ((int) $row['is_expired']): ?>
                                    <span class="status-badge status-cancelled">منقضی</span>
                                <?php elseif ((int) $row['not_started']): ?>
                                    <span class="status-badge status-pending">شروع نشده</span>
                                <?php else: ?>
                                    <span class="status-badge status-done">فعال</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="admin-actions">
                                    <?= admin_action_form('discount-action.php', ['id' => $row['id'], 'do' => 'toggle'], (int) $row['is_active'] ? 'غیرفعال کردن' : 'فعال کردن') ?>
                                    <?= admin_action_form('discount-action.php', ['id' => $row['id'], 'do' => 'delete'], 'حذف', 'مطمئنی می‌خوای کد «' . $row['code'] . '» حذف بشه؟', 'admin-delete-link') ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <h2 style="margin-top: 32px;">ساخت کد تخفیف جدید</h2>

        <?php if ($error): ?>
            <p class="admin-error"><?= htmlspecialchars($error) ?></p>
        <?php endif; ?>

        <form method="post" class="admin-form">

            <?= csrf_field() ?>

            <label for="code">کد (انگلیسی)</label>
            <input type="text" id="code" name="code" value="<?= htmlspecialchars($old['code']) ?>" maxlength="40" autocomplete="off" placeholder="مثلاً WELCOME10" required>

            <label for="type">نوع تخفیف</label>
            <select id="type" name="type">
                <?php foreach (DISCOUNT_TYPES as $type_key => $type_label): ?>
                    <option value="<?= $type_key ?>" <?= $old['type'] === $type_key ? 'selected' : '' ?>><?= $type_label ?></option>
                <?php endforeach; ?>
            </select>

            <label for="value">مقدار (درصد، یا مبلغ به تومان)</label>
            <input type="text" id="value" name="value" value="<?= htmlspecialchars($old['value']) ?>" inputmode="numeric" placeholder="مثلاً 10 یا 500000" required>

            <label for="min_order">حداقل مبلغ سفارش (تومان، اختیاری)</label>
            <input type="text" id="min_order" name="min_order" value="<?= htmlspecialchars($old['min_order']) ?>" inputmode="numeric">

            <label for="max_discount">سقف تخفیف (تومان، فقط برای درصدی، اختیاری)</label>
            <input type="text" id="max_discount" name="max_discount" value="<?= htmlspecialchars($old['max_discount']) ?>" inputmode="numeric">

            <label for="usage_limit">حداکثر تعداد کل استفاده (اختیاری، خالی = نامحدود)</label>
            <input type="text" id="usage_limit" name="usage_limit" value="<?= htmlspecialchars($old['usage_limit']) ?>" inputmode="numeric">

            <label for="per_user_limit">حداکثر استفاده‌ی هر کاربر (۰ = نامحدود)</label>
            <input type="text" id="per_user_limit" name="per_user_limit" value="<?= htmlspecialchars($old['per_user_limit']) ?>" inputmode="numeric">

            <label for="starts_at">شروع اعتبار (اختیاری)</label>
            <input type="datetime-local" id="starts_at" name="starts_at" value="<?= htmlspecialchars($old['starts_at']) ?>">

            <label for="expires_at">پایان اعتبار (اختیاری)</label>
            <input type="datetime-local" id="expires_at" name="expires_at" value="<?= htmlspecialchars($old['expires_at']) ?>">

            <button type="submit" class="btn">ساخت کد</button>

        </form>

    </div>

</body>

</html>
