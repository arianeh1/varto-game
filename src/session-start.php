<?php
// شروع امن نشست: همه‌ی صفحه‌ها به‌جای session_start() مستقیم، این فایل رو require_once می‌کنن
// (اگه نشست از قبل شروع شده باشه، کاری انجام نمی‌ده)
//  - httponly: جاوااسکریپت صفحه به کوکی نشست دسترسی نداره (اگه کسی XSS پیدا کرد، نشست رو نمی‌دزده)
//  - samesite: کوکی توی درخواست‌هایی که از سایت دیگه می‌رسن فرستاده نمی‌شه (یه لایه‌ی اضافه روی CSRF)
//  - secure: فقط وقتی سایت روی HTTPS باشه روشن می‌شه (روی لوکال بدون HTTPS هم کار می‌کنه)
//  - strict_mode: سرور شناسه‌ی نشستی که خودش نساخته رو قبول نمی‌کنه

if (session_status() === PHP_SESSION_NONE) {
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();
}
