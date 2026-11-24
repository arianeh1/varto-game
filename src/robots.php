<?php
// فایل robots.txt (با .htaccess به آدرس /robots.txt وصل شده): به موتورهای جستجو می‌گه کدوم بخش‌ها رو نخونن
require_once __DIR__ . '/seo-helpers.php';

header('Content-Type: text/plain; charset=utf-8');

$base = seo_base_path();

echo "User-agent: *\n";

foreach (['admin/', 'cart.php', 'checkout.php', 'account.php', 'my-orders.php', 'favorites.php', 'login.php', 'register.php', 'search.php'] as $path) {
    echo 'Disallow: ' . $base . '/' . $path . "\n";
}

echo "\nSitemap: " . seo_abs('sitemap.xml') . "\n";
