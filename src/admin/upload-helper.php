<?php
// توابع کمکی آپلود عکس (مشترک بین add.php و edit.php)

// یه عکس آپلودشده رو اعتبارسنجی می‌کنه و توی پوشه‌ی images ذخیره می‌کنه.
// خروجی: ['path' => 'images/xxxx.jpg', 'error' => '']  یا  ['path' => '', 'error' => 'پیام خطا']
function save_uploaded_image($file)
{
    if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE) {
        return ['path' => '', 'error' => 'حجم عکس از حد مجاز سرور بیشتره (این حد توی php.ini قابل تغییره).'];
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['path' => '', 'error' => 'آپلود عکس با خطا مواجه شد.'];
    }

    if ($file['size'] > 5 * 1024 * 1024) {
        return ['path' => '', 'error' => 'حجم هر عکس نباید بیشتر از ۵ مگابایت باشه.'];
    }

    // نوع واقعی فایل رو از محتواش می‌فهمیم، نه از اسمش (چون اسم رو راحت می‌شه عوض کرد)
    $info = @getimagesize($file['tmp_name']);

    $allowed_types = [
        IMAGETYPE_JPEG => 'jpg',
        IMAGETYPE_PNG  => 'png',
        IMAGETYPE_WEBP => 'webp',
    ];

    if ($info === false || !isset($allowed_types[$info[2]])) {
        return ['path' => '', 'error' => 'فقط عکس با فرمت JPG، PNG یا WebP قبوله.'];
    }

    // اسم تصادفی + پسوند درست (بر اساس نوع واقعی فایل)
    $new_name = 'product-' . bin2hex(random_bytes(8)) . '.' . $allowed_types[$info[2]];

    $folder = __DIR__ . '/../images/';

    if (!is_dir($folder)) {
        mkdir($folder, 0755, true);
    }

    if (!move_uploaded_file($file['tmp_name'], $folder . $new_name)) {
        return ['path' => '', 'error' => 'ذخیره‌ی عکس روی سرور ناموفق بود.'];
    }

    return ['path' => 'images/' . $new_name, 'error' => ''];
}

// وقتی چند فایل با هم آپلود می‌شه، $_FILES ساختار عجیبی داره؛
// این تابع اون رو به یه لیست از فایل‌های جدا تبدیل می‌کنه
function normalize_files_array($files)
{
    $list = [];

    if (!isset($files['name']) || !is_array($files['name'])) {
        return $list;
    }

    foreach ($files['name'] as $i => $name) {
        // برای این ردیف فایلی انتخاب نشده
        if ($files['error'][$i] === UPLOAD_ERR_NO_FILE) {
            continue;
        }

        $list[] = [
            'name'     => $name,
            'tmp_name' => $files['tmp_name'][$i],
            'error'    => $files['error'][$i],
            'size'     => $files['size'][$i],
        ];
    }

    return $list;
}

// فایل یه عکس رو از پوشه‌ی images پاک می‌کنه (بعد از اینکه ردیف مربوطه از دیتابیس حذف شد).
// برای امن بودن:
//  - فقط مسیرهای ساده‌ی images/<اسم‌فایل> قبول می‌شه (نه ../ و نه پوشه‌ی تودرتو)
//  - اگه هنوز یه محصول یا یه عکس گالری از همین فایل استفاده کنه، پاک نمی‌شه
// خروجی: true اگه فایل واقعاً پاک شد
function delete_image_file(PDO $pdo, string $path): bool
{
    if (!preg_match('#^images/[A-Za-z0-9._-]+$#', $path) || strpos($path, '..') !== false) {
        return false;
    }

    $stmt = $pdo->prepare("
        SELECT (SELECT COUNT(*) FROM products WHERE image = ?)
             + (SELECT COUNT(*) FROM product_images WHERE image = ?)
    ");
    $stmt->execute([$path, $path]);

    if ((int) $stmt->fetchColumn() > 0) {
        return false;
    }

    $folder = realpath(__DIR__ . '/../images');
    $file = realpath(__DIR__ . '/../' . $path);

    if ($folder === false || $file === false || !is_file($file) || strpos($file, $folder . DIRECTORY_SEPARATOR) !== 0) {
        return false;
    }

    return @unlink($file);
}
