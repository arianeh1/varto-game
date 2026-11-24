<?php
// توابع بنر تبلیغاتی صفحه اصلی (مشترک بین صفحه اصلی و پنل ادمین)

// جدول بنرها رو (اگه نباشه) می‌سازه. اولین بار که صفحه‌ی «بنرها» توی پنل ادمین باز بشه اجرا می‌شه
function ensure_banners_schema(PDO $pdo): void
{
    static $checked = false;

    if ($checked) {
        return;
    }

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS banners (
            id INT AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(150) NOT NULL,
            image VARCHAR(255) NOT NULL,
            link_url VARCHAR(500) NOT NULL DEFAULT '',
            sort_order INT NOT NULL DEFAULT 0,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $checked = true;
}

// بنرهای فعال برای نمایش توی صفحه اصلی (به ترتیب)
// اگه جدول هنوز ساخته نشده باشه، لیست خالی برمی‌گردونه و صفحه اصلی همون نوشته‌ی قبلی رو نشون می‌ده
function banners_active(PDO $pdo): array
{
    try {
        return $pdo->query("SELECT * FROM banners WHERE is_active = 1 ORDER BY sort_order, id")->fetchAll();
    } catch (PDOException $e) {
        return [];
    }
}

// لینک بنر: خالی (بدون لینک)، آدرس کامل http/https، یا یه صفحه‌ی داخل سایت مثل products.php?category=gpu
function banner_link_valid(string $url): bool
{
    if ($url === '') {
        return true;
    }

    if (strlen($url) > 500) {
        return false;
    }

    if (preg_match('#^https?://#i', $url)) {
        return filter_var($url, FILTER_VALIDATE_URL) !== false;
    }

    return (bool) preg_match('/^[A-Za-z0-9_\-\/]+\.php(\?[A-Za-z0-9_=&%.\-]*)?$/', $url);
}

function banner_link_is_external(string $url): bool
{
    return (bool) preg_match('#^https?://#i', $url);
}

// عکس بنرها توی پوشه‌ی banner-images کنار فایل‌های اصلی سایت ذخیره می‌شن (نه توی پوشه‌ی images)
const BANNER_IMAGE_DIR = 'banner-images';

// الگوی مسیر یه عکس بنر: پوشه‌ی فعلی (banner-images/) + مسیرهای قدیمی‌تر (images/banner-images/، images/banners/ و خود images/)
const BANNER_IMAGE_PATH_PATTERN = '#^(banner-images/|images/(banner-images/|banners/)?)banner-[a-f0-9]{16}\\.(jpg|png|webp)$#';

// پوشه‌ی عکس بنرها رو اگه نبود می‌سازه و یه .htaccess توش می‌ذاره که هیچ اسکریپتی اونجا اجرا نشه
// (مثل پوشه‌ی images). خروجی: مسیر کامل پوشه با / آخرش، یا null اگه ساخته نشد
function banner_ensure_folder(): ?string
{
    $folder = __DIR__ . '/' . BANNER_IMAGE_DIR . '/';

    if (!is_dir($folder) && !mkdir($folder, 0755, true) && !is_dir($folder)) {
        return null;
    }

    $htaccess = $folder . '.htaccess';

    if (!is_file($htaccess)) {
        @file_put_contents($htaccess, "# توی این پوشه هیچ اسکریپتی اجرا نمی‌شه\n"
            . "<FilesMatch \"\\.(php|phtml|php[0-9]|phar|pl|py|cgi|sh)$\">\n"
            . "    <IfModule mod_authz_core.c>\n        Require all denied\n    </IfModule>\n"
            . "    <IfModule !mod_authz_core.c>\n        Order deny,allow\n        Deny from all\n    </IfModule>\n"
            . "</FilesMatch>\n\n"
            . "<IfModule mod_headers.c>\n    Header set X-Content-Type-Options \"nosniff\"\n</IfModule>\n");
    }

    return $folder;
}

// عکس بنر آپلودشده رو اعتبارسنجی و توی پوشه‌ی banner-images ذخیره می‌کنه (اسمش banner-... می‌شه)
// خروجی: ['path' => 'banner-images/banner-xxxx.jpg', 'error' => '']  یا  ['path' => '', 'error' => 'پیام خطا']
function banner_save_image(array $file): array
{
    if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE) {
        return ['path' => '', 'error' => 'حجم عکس از حد مجاز سرور بیشتره (این حد توی php.ini قابل تغییره).'];
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['path' => '', 'error' => 'آپلود عکس با خطا مواجه شد.'];
    }

    if ($file['size'] > 5 * 1024 * 1024) {
        return ['path' => '', 'error' => 'حجم عکس بنر نباید بیشتر از ۵ مگابایت باشه.'];
    }

    // نوع واقعی فایل رو از محتواش می‌فهمیم، نه از اسمش
    $info = @getimagesize($file['tmp_name']);

    $allowed_types = [
        IMAGETYPE_JPEG => 'jpg',
        IMAGETYPE_PNG  => 'png',
        IMAGETYPE_WEBP => 'webp',
    ];

    if ($info === false || !isset($allowed_types[$info[2]])) {
        return ['path' => '', 'error' => 'فقط عکس با فرمت JPG، PNG یا WebP قبوله.'];
    }

    // عکس خیلی کوچیک روی صفحه اصلی تار و بد دیده می‌شه
    if ($info[0] < 600) {
        return ['path' => '', 'error' => 'عرض عکس بنر باید حداقل ۶۰۰ پیکسل باشه (پیشنهاد: ۱۹۲۰ پیکسل).'];
    }

    $new_name = 'banner-' . bin2hex(random_bytes(8)) . '.' . $allowed_types[$info[2]];

    $folder = banner_ensure_folder();

    if ($folder === null) {
        return ['path' => '', 'error' => 'ساخت پوشه‌ی banner-images روی سرور ناموفق بود (مجوز نوشتن پوشه‌ی اصلی سایت رو چک کن).'];
    }

    if (!move_uploaded_file($file['tmp_name'], $folder . $new_name)) {
        return ['path' => '', 'error' => 'ذخیره‌ی عکس روی سرور ناموفق بود.'];
    }

    return ['path' => BANNER_IMAGE_DIR . '/' . $new_name, 'error' => ''];
}

// فایل عکس یه بنر رو پاک می‌کنه (بعد از حذف بنر یا عوض شدن عکسش)
//  - فقط فایل‌هایی با اسم banner-<۱۶ کاراکتر>.jpg/png/webp پاک می‌شن، نه عکس محصولات
//    (الگوی بالا هیچ ../ یا پوشه‌ی دیگه‌ای قبول نمی‌کنه، پس مسیر امنه)
//  - اگه بنر دیگه‌ای هنوز از همین فایل استفاده کنه، پاک نمی‌شه
function banner_delete_file(PDO $pdo, string $path): bool
{
    if (!preg_match(BANNER_IMAGE_PATH_PATTERN, $path)) {
        return false;
    }

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM banners WHERE image = ?");
    $stmt->execute([$path]);

    if ((int) $stmt->fetchColumn() > 0) {
        return false;
    }

    $file = __DIR__ . '/' . $path;

    if (!is_file($file)) {
        return false;
    }

    if (@unlink($file)) {
        return true;
    }

    // مثلاً مجوز پاک کردن نداریم؛ توی لاگ سرور ثبت می‌شه تا بشه دلیلش رو پیدا کرد
    error_log('banner_delete_file: could not delete ' . $file);

    return false;
}

// عکس‌های بنری که دیگه هیچ بنری بهشون وصل نیست رو پاک می‌کنه (مثلاً اگه موقع حذف بنر، پاک شدن فایل ناموفق بوده)
//  - فقط فایل‌هایی با اسم banner-<۱۶ کاراکتر>.jpg/png/webp توی پوشه‌ی بنرها (و پوشه‌های قدیمیش) بررسی می‌شن
//  - اگه جدول بنرها خونده نشه، هیچ فایلی پاک نمی‌شه
// خروجی: تعداد فایل‌های پاک‌شده
function banner_cleanup_orphans(PDO $pdo): int
{
    try {
        $used = array_flip($pdo->query("SELECT image FROM banners")->fetchAll(PDO::FETCH_COLUMN));
    } catch (PDOException $e) {
        return 0;
    }

    $deleted = 0;

    foreach (['banner-images', 'images/banner-images', 'images/banners', 'images'] as $dir) {
        foreach (glob(__DIR__ . '/' . $dir . '/banner-*') ?: [] as $file) {
            $name = basename($file);

            if (!is_file($file) || !preg_match('/^banner-[a-f0-9]{16}\\.(jpg|png|webp)$/', $name)) {
                continue;
            }

            if (isset($used[$dir . '/' . $name])) {
                continue;
            }

            if (@unlink($file)) {
                $deleted++;
            }
        }
    }

    return $deleted;
}
