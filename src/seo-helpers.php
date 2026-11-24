<?php
// کمک‌های سئو: عنوان، توضیح صفحه، آدرس canonical، تگ‌های اشتراک‌گذاری (Open Graph) و داده‌ی ساختاریافته (JSON-LD)

const SEO_SITE_NAME = 'Varto Game';
const SEO_DEFAULT_DESCRIPTION = 'وارتو گیم؛ فروشگاه اینترنتی لوازم و قطعات کامپیوتر و گیمینگ. خرید کیس، مادربرد، پردازنده، کارت گرافیک و بیشتر با قیمت مناسب.';

// آدرس پایه‌ی سایت، مثل https://example.com یا http://localhost/my-folder (بدون / آخر)
// نام دامنه از هدر درخواست خونده می‌شه؛ فقط اگه شکلش معتبر بود قبول می‌شه
function seo_base_url(): string
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

    $host = isset($_SERVER['HTTP_HOST']) && is_string($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'localhost';

    if (!preg_match('/^[A-Za-z0-9.\-]+(:\d{1,5})?$/', $host)) {
        $host = 'localhost';
    }

    return ($https ? 'https' : 'http') . '://' . $host . seo_base_path();
}

// مسیر پوشه‌ی سایت روی دامنه (روی هاست معمولاً خالیه؛ توی لوکال مثلاً /Online%20Store%20Website)
function seo_base_path(): string
{
    $dir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
    $dir = trim($dir, '/');

    if ($dir === '' || $dir === '.') {
        return '';
    }

    return '/' . implode('/', array_map('rawurlencode', explode('/', $dir)));
}

// آدرس کامل یه مسیر نسبی (مثلاً images/a.webp یا products.php?category=case)
function seo_abs(string $path = ''): string
{
    return seo_base_url() . '/' . ltrim($path, '/');
}

// متن رو برای توضیح صفحه آماده می‌کنه: بدون تگ HTML، فاصله‌های اضافه حذف، کوتاه‌شده
function seo_text($text, int $max = 160): string
{
    $text = trim(preg_replace('/\s+/u', ' ', strip_tags((string) $text)));

    if ($text === '' || preg_match('/^.{0,' . $max . '}$/su', $text)) {
        return $text;
    }

    preg_match('/^.{1,' . ($max - 1) . '}/su', $text, $m);

    return rtrim($m[0] ?? '') . '…';
}

// تگ‌های داخل <head> رو به‌صورت یه رشته‌ی HTML برمی‌گردونه
// گزینه‌ها: title، description، canonical (مسیر نسبی)، image (مسیر نسبی)، type، noindex، jsonld (آرایه)
function seo_head(array $o): string
{
    $e = function ($text): string {
        return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
    };

    $title = $o['title'] ?? SEO_SITE_NAME;
    $description = seo_text($o['description'] ?? SEO_DEFAULT_DESCRIPTION);
    $noindex = !empty($o['noindex']);
    $robots = $o['robots'] ?? ($noindex ? 'noindex, nofollow' : '');
    $canonical = !$noindex && isset($o['canonical']) ? seo_abs($o['canonical']) : '';
    $image = !empty($o['image']) ? seo_abs($o['image']) : '';

    $html = '<title>' . $e($title) . "</title>\n";
    $html .= '    <meta name="description" content="' . $e($description) . "\">\n";

    if ($robots !== '') {
        $html .= '    <meta name="robots" content="' . $e($robots) . "\">\n";
    }

    if ($canonical !== '') {
        $html .= '    <link rel="canonical" href="' . $e($canonical) . "\">\n";
    }

    // آیکون سایت (favicon)
    $html .= '    <link rel="icon" type="image/svg+xml" href="' . $e(seo_abs('logo/logo-icon.svg')) . "\">\n";
    $html .= '    <link rel="apple-touch-icon" href="' . $e(seo_abs('logo/logo-icon-512.png')) . "\">\n";

    // اشتراک‌گذاری (تلگرام، واتساپ، توییتر و ...)
    $html .= '    <meta property="og:site_name" content="' . $e(SEO_SITE_NAME) . "\">\n";
    $html .= '    <meta property="og:locale" content="fa_IR">' . "\n";
    $html .= '    <meta property="og:type" content="' . $e($o['type'] ?? 'website') . "\">\n";
    $html .= '    <meta property="og:title" content="' . $e($title) . "\">\n";
    $html .= '    <meta property="og:description" content="' . $e($description) . "\">\n";

    if ($canonical !== '') {
        $html .= '    <meta property="og:url" content="' . $e($canonical) . "\">\n";
    }

    if ($image !== '') {
        $html .= '    <meta property="og:image" content="' . $e($image) . "\">\n";
    }

    $html .= '    <meta name="twitter:card" content="' . ($image !== '' ? 'summary_large_image' : 'summary') . "\">\n";

    if (!empty($o['jsonld']) && is_array($o['jsonld'])) {
        // JSON_HEX_TAG جلوی بسته شدن زودهنگام تگ script رو می‌گیره
        $json = json_encode($o['jsonld'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG);
        $html .= '    <script type="application/ld+json">' . $json . "</script>\n";
    }

    return rtrim($html, "\n");
}
