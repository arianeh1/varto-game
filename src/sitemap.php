<?php
// نقشه‌ی سایت برای موتورهای جستجو (آدرس‌دهی: /sitemap.xml یا /sitemap.php)
require __DIR__ . '/config.php';
require_once __DIR__ . '/seo-helpers.php';

header('Content-Type: application/xml; charset=utf-8');

function sitemap_url(string $path, string $lastmod = ''): string
{
    $xml = '  <url><loc>' . htmlspecialchars(seo_abs($path), ENT_XML1) . '</loc>';

    if ($lastmod !== '') {
        $xml .= '<lastmod>' . htmlspecialchars($lastmod, ENT_XML1) . '</lastmod>';
    }

    return $xml . "</url>\n";
}

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

echo sitemap_url('');
echo sitemap_url('products.php');
echo sitemap_url('about.php');
echo sitemap_url('contact.php');

try {
    foreach ($pdo->query('SELECT slug FROM categories ORDER BY id')->fetchAll(PDO::FETCH_COLUMN) as $slug) {
        echo sitemap_url('products.php?category=' . rawurlencode($slug));
    }

    // حداکثر ۵۰ هزار آدرس توی یه نقشه‌ی سایت مجازه
    foreach ($pdo->query('SELECT id, created_at FROM products ORDER BY id DESC LIMIT 49000')->fetchAll() as $row) {
        echo sitemap_url('product.php?id=' . (int) $row['id'], substr((string) $row['created_at'], 0, 10));
    }
} catch (PDOException $e) {
    error_log('Sitemap failed: ' . $e->getMessage());
}

echo "</urlset>\n";
