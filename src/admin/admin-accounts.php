<?php
// توابع حساب‌های ادمین: ساخت جدول، پیدا کردن ادمین، بررسی نقش و رمز
// این فایل فقط include می‌شه (دسترسی مستقیم از مرورگر توی admin/.htaccess بسته شده)

const ADMIN_PASSWORD_MIN = 8;
const ADMIN_ROLES = ['owner' => 'مدیر اصلی', 'admin' => 'ادمین'];

// جدول admins رو می‌سازه (اگه نبود) و اولین بار حساب «admin» رو از روی رمز قدیمی پنل می‌سازه
function ensure_admin_schema(PDO $pdo): void
{
    static $checked = false;

    if ($checked) {
        return;
    }

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS admins (
            id INT AUTO_INCREMENT PRIMARY KEY,
            username VARCHAR(30) NOT NULL,
            password_hash VARCHAR(255) NOT NULL,
            full_name VARCHAR(100) NOT NULL DEFAULT '',
            role VARCHAR(20) NOT NULL DEFAULT 'admin',
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            last_login_at DATETIME NULL DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_admins_username (username)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    // جدول خالیه؟ پس رمز فعلی پنل (فایل admin-password.php) می‌شه رمز حساب «admin» با نقش مدیر اصلی
    $count = (int) $pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn();

    if ($count === 0) {
        $password_file = __DIR__ . '/admin-password.php';
        $old_hash = is_file($password_file) ? require $password_file : '';

        if (is_string($old_hash) && $old_hash !== '') {
            try {
                $stmt = $pdo->prepare("INSERT INTO admins (username, password_hash, full_name, role) VALUES ('admin', ?, 'مدیر اصلی', 'owner')");
                $stmt->execute([$old_hash]);
            } catch (PDOException $e) {
                // اگه همزمان یه درخواست دیگه همین حساب رو ساخته باشه، مشکلی نیست
            }
        }
    }

    $checked = true;
}

function admin_find_by_username(PDO $pdo, string $username): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM admins WHERE username = ? LIMIT 1');
    $stmt->execute([$username]);
    $row = $stmt->fetch();

    return $row ?: null;
}

function admin_find_by_id(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM admins WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $row = $stmt->fetch();

    return $row ?: null;
}

// تعداد مدیران اصلیِ فعال (همیشه باید حداقل یکی بمونه)
function admin_count_active_owners(PDO $pdo): int
{
    return (int) $pdo->query("SELECT COUNT(*) FROM admins WHERE role = 'owner' AND is_active = 1")->fetchColumn();
}

// ادمینی که الان وارد شده «مدیر اصلی» هست؟
function admin_is_owner(): bool
{
    return ($_SESSION['admin_role'] ?? '') === 'owner';
}

// اگه رمز مشکلی داشت متن خطا رو برمی‌گردونه، وگرنه رشته‌ی خالی
function admin_validate_password(string $password, string $username = ''): string
{
    if (strlen($password) < ADMIN_PASSWORD_MIN) {
        return 'رمز عبور باید حداقل ' . ADMIN_PASSWORD_MIN . ' کاراکتر باشه.';
    }

    // الگوریتم bcrypt بیشتر از ۷۲ بایت رو نادیده می‌گیره
    if (strlen($password) > 72) {
        return 'رمز عبور خیلی طولانیه (حداکثر ۷۲ کاراکتر انگلیسی).';
    }

    if ($username !== '' && strcasecmp($password, $username) === 0) {
        return 'رمز عبور نباید با نام کاربری یکی باشه.';
    }

    return '';
}
