<?php
// توابع کمکی مشترک بخش فروشگاه (و صفحه‌ی ورود ادمین):
//  - توکن CSRF برای فرم‌های کاربر
//  - محدودیت تعداد تلاش ناموفق برای ورود
//  - اعتبارسنجی ایمیل، رمز عبور و شماره تلفن
//  - تبدیل عدد به ارقام فارسی
// بعد از session_start() و require کردن config.php، با require_once include می‌شه.

if (session_status() === PHP_SESSION_NONE) {
    require_once __DIR__ . '/session-start.php';
}

// ---------------------------------------------------------------
// CSRF (برای فرم‌هایی که کاری رو انجام می‌دن: سبد خرید، ثبت سفارش، تماس با ما)
// ---------------------------------------------------------------
function shop_csrf_token(): string
{
    if (empty($_SESSION['shop_csrf'])) {
        $_SESSION['shop_csrf'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['shop_csrf'];
}

function shop_csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . shop_csrf_token() . '">';
}

function shop_csrf_valid(): bool
{
    $sent = $_POST['csrf_token'] ?? '';

    return is_string($sent) && $sent !== '' && hash_equals(shop_csrf_token(), $sent);
}

// ---------------------------------------------------------------
// جدول‌های کمکی (اگه نباشن ساخته می‌شن؛ مثل ensure_color_schema توی variants.php)
// ---------------------------------------------------------------
function ensure_security_tables(PDO $pdo): void
{
    static $done = false;

    if ($done) {
        return;
    }

    $done = true;

    // تلاش‌های ناموفق ورود (برای کاربر عادی و ادمین)
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS login_attempts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            scope VARCHAR(20) NOT NULL,
            ip VARCHAR(45) NOT NULL,
            attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_login_attempts (scope, ip, attempted_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    // پیام‌های فرم «تماس با ما»
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS contact_messages (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(150) NOT NULL,
            email VARCHAR(150) NOT NULL,
            subject VARCHAR(200) NOT NULL,
            message TEXT NOT NULL,
            ip VARCHAR(45) NOT NULL,
            is_read TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_contact_ip (ip, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
}

function client_ip(): string
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown'), 0, 45);
}

// ---------------------------------------------------------------
// محدودیت تلاش ورود: حداکثر LOGIN_MAX_ATTEMPTS بار اشتباه در LOGIN_WINDOW_MINUTES دقیقه
// (برای هر IP و هر نوع ورود جدا: 'user' یا 'admin')
// ---------------------------------------------------------------
const LOGIN_MAX_ATTEMPTS = 5;
const LOGIN_WINDOW_MINUTES = 15;

// چند دقیقه‌ی دیگه باید صبر کنه؟ صفر یعنی مسدود نیست
function login_blocked_minutes(PDO $pdo, string $scope): int
{
    ensure_security_tables($pdo);

    $stmt = $pdo->prepare("
        SELECT COUNT(*) AS attempts,
               TIMESTAMPDIFF(SECOND, NOW(), DATE_ADD(MIN(attempted_at), INTERVAL " . LOGIN_WINDOW_MINUTES . " MINUTE)) AS seconds_left
        FROM login_attempts
        WHERE scope = ? AND ip = ? AND attempted_at > DATE_SUB(NOW(), INTERVAL " . LOGIN_WINDOW_MINUTES . " MINUTE)
    ");
    $stmt->execute([$scope, client_ip()]);
    $row = $stmt->fetch();

    if ((int) $row['attempts'] < LOGIN_MAX_ATTEMPTS) {
        return 0;
    }

    return max(1, (int) ceil(((int) $row['seconds_left']) / 60));
}

function login_blocked_message(int $minutes): string
{
    return 'تعداد تلاش‌های ناموفق زیاد بود. ' . fa_digits($minutes) . ' دقیقه‌ی دیگه دوباره امتحان کن.';
}

function login_record_failure(PDO $pdo, string $scope): void
{
    ensure_security_tables($pdo);

    $stmt = $pdo->prepare("INSERT INTO login_attempts (scope, ip) VALUES (?, ?)");
    $stmt->execute([$scope, client_ip()]);

    // رکوردهای قدیمی‌تر از یک روز دیگه لازم نیستن
    $pdo->exec("DELETE FROM login_attempts WHERE attempted_at < DATE_SUB(NOW(), INTERVAL 1 DAY)");
}

function login_clear_failures(PDO $pdo, string $scope): void
{
    ensure_security_tables($pdo);

    $stmt = $pdo->prepare("DELETE FROM login_attempts WHERE scope = ? AND ip = ?");
    $stmt->execute([$scope, client_ip()]);
}

// ---------------------------------------------------------------
// محدودیت فرم تماس: حداکثر CONTACT_MAX_PER_HOUR پیام در ساعت از هر IP
// ---------------------------------------------------------------
const CONTACT_MAX_PER_HOUR = 5;

function contact_rate_limited(PDO $pdo): bool
{
    ensure_security_tables($pdo);

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM contact_messages WHERE ip = ? AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)");
    $stmt->execute([client_ip()]);

    return (int) $stmt->fetchColumn() >= CONTACT_MAX_PER_HOUR;
}

// ---------------------------------------------------------------
// اعتبارسنجی؛ هر تابع پیام خطا برمی‌گردونه، یا رشته‌ی خالی اگه مشکلی نبود
// ---------------------------------------------------------------
const PASSWORD_MIN_LENGTH = 8;

function validate_email_address(string $email): string
{
    if ($email === '' || mb_strlen($email) > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return 'ایمیل واردشده معتبر نیست.';
    }

    return '';
}

function validate_password_strength(string $password): string
{
    if (mb_strlen($password) < PASSWORD_MIN_LENGTH) {
        return 'رمز عبور باید حداقل ' . fa_digits(PASSWORD_MIN_LENGTH) . ' کاراکتر باشه.';
    }

    // الگوریتم bcrypt بعد از ۷۲ بایت بقیه‌ی رمز رو نادیده می‌گیره
    if (strlen($password) > 72) {
        return 'رمز عبور خیلی طولانیه (حداکثر ۷۲ کاراکتر).';
    }

    return '';
}

// ارقام فارسی و عربی رو به لاتین تبدیل می‌کنه (برای شماره تلفن)
function normalize_digits(string $text): string
{
    return strtr($text, [
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
        '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
        '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
    ]);
}

// $phone باید قبلاً با normalize_digits به ارقام لاتین تبدیل شده باشه
function validate_phone_number(string $phone, bool $required = false): string
{
    if ($phone === '') {
        return $required ? 'شماره تماس رو وارد کن.' : '';
    }

    if (!preg_match('/^\+?[0-9][0-9\s\-()]{5,18}$/', $phone)) {
        return 'شماره تماس معتبر نیست (فقط عدد، حداکثر ۲۰ کاراکتر).';
    }

    return '';
}

// ---------------------------------------------------------------
// عدد (یا رشته) رو با ارقام فارسی برمی‌گردونه
// ---------------------------------------------------------------
function fa_digits($value): string
{
    return strtr((string) $value, [
        '0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴',
        '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹',
    ]);
}
