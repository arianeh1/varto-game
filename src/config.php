<?php

// تنظیمات اتصال به دیتابیس (مقادیر پیش‌فرض برای XAMPP روی کامپیوتر خودت)
$host = 'sql213.infinityfree.com';
$dbname = 'if0_43636493_varto_game';
$username = 'if0_43636493';
$password = 'daBxzwMrNR';

// روی هاست واقعی، مقادیر بالا رو اینجا تغییر نده؛ فایل config.local.php رو بساز
// (نمونه‌اش: config.local.example.php). اگه این فایل وجود داشته باشه، مقادیر بالا رو جایگزین می‌کنه
// و چون فقط روی همون سرور هست، رمز دیتابیس هیچ‌وقت توی پروژه‌ای که به کسی می‌دی نمی‌مونه.
if (file_exists(__DIR__ . '/config.local.php')) {
    require __DIR__ . '/config.local.php';
}

try {
    $pdo = new PDO(
        "mysql:host=$host;dbname=$dbname;charset=utf8mb4",
        $username,
        $password
    );
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    // جزئیات خطا فقط توی لاگ سرور ثبت می‌شه؛ به کاربر نشون داده نمی‌شه (ممکنه اطلاعات حساس داشته باشه)
    error_log('DB connection failed: ' . $e->getMessage());
    die('خطا در اتصال به دیتابیس. لطفاً کمی بعد دوباره امتحان کنید.');
}
