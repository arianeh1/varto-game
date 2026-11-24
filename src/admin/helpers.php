<?php
// توابع کمکی مشترک بین صفحه‌های پنل ادمین:
// توکن CSRF، پیام‌های flash، فرم‌های اکشن (حذف و ...) و صفحه‌بندی

if (session_status() === PHP_SESSION_NONE) {
    require_once __DIR__ . '/../session-start.php';
}

// ---------------------------------------------------------------
// CSRF: هر فرم تغییردهنده یه توکن مخفی می‌فرسته و سرور چک می‌کنه
// ---------------------------------------------------------------
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . csrf_token() . '">';
}

function csrf_valid(): bool
{
    $sent = $_POST['csrf_token'] ?? '';

    return is_string($sent) && $sent !== '' && hash_equals(csrf_token(), $sent);
}

// برای هندلرهای حذف و تغییر وضعیت: فقط POST با توکن معتبر قبول می‌شه
function require_post_with_csrf(string $redirect): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_valid()) {
        flash_set('error', 'درخواست معتبر نبود. صفحه رو رفرش کن و دوباره امتحان کن.');
        header('Location: ' . $redirect);
        exit;
    }
}

// آیدی عددی از فیلد POST (اگه معتبر نبود صفر برمی‌گردونه)
function post_id(string $key = 'id'): int
{
    $value = $_POST[$key] ?? '';

    return is_string($value) && ctype_digit($value) ? (int) $value : 0;
}

// آدرس برگشت بعد از عملیات (مثلاً همون صفحه و فیلتر قبلی)؛ فقط صفحه‌های داخل پنل قبول می‌شه
function safe_return(string $default): string
{
    $return = $_POST['return'] ?? '';

    if (is_string($return) && preg_match('/^[a-z\-]+\.php(\?[A-Za-z0-9_=&%.\-]*)?$/', $return)) {
        return $return;
    }

    return $default;
}

// ---------------------------------------------------------------
// پیام‌های flash (موفقیت / خطا) که بعد از ریدایرکت یه‌بار نشون داده می‌شن
// ---------------------------------------------------------------
function flash_set(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function flash_render(): void
{
    if (empty($_SESSION['flash'])) {
        return;
    }

    foreach ($_SESSION['flash'] as $flash) {
        $type = $flash['type'] === 'success' ? 'success' : 'error';
        echo '<div class="admin-flash admin-flash-' . $type . '" role="status">'
            . htmlspecialchars($flash['message']) . '</div>';
    }

    unset($_SESSION['flash']);
}

// ---------------------------------------------------------------
// لینک‌ها و فرم‌ها
// ---------------------------------------------------------------

// ساخت آدرس یه صفحه‌ی ادمین با پارامترها (مقدارهای خالی حذف می‌شن)
function admin_url(string $page, array $params = []): string
{
    $params = array_filter($params, function ($value) {
        return $value !== '' && $value !== null;
    });

    $query = http_build_query($params);

    return $page . ($query !== '' ? '?' . $query : '');
}

// دکمه‌ای که شبیه لینکه ولی با POST و توکن CSRF کار می‌کنه (حذف، تغییر وضعیت و ...)
function admin_action_form(string $action, array $fields, string $label, string $confirm = '', string $class = 'admin-link-btn'): string
{
    $html = '<form method="post" action="' . htmlspecialchars($action) . '" class="admin-inline-form"';

    if ($confirm !== '') {
        $js = json_encode($confirm, JSON_UNESCAPED_UNICODE);
        $html .= ' onsubmit="return confirm(' . htmlspecialchars($js, ENT_QUOTES) . ');"';
    }

    $html .= '>' . csrf_field();

    foreach ($fields as $name => $value) {
        $html .= '<input type="hidden" name="' . htmlspecialchars((string) $name) . '" value="' . htmlspecialchars((string) $value) . '">';
    }

    $html .= '<button type="submit" class="' . htmlspecialchars($class) . '">' . htmlspecialchars($label) . '</button></form>';

    return $html;
}

// صفحه‌بندی: همون استایل صفحه‌بندی فروشگاه
function admin_pagination(int $page, int $pages, string $base, array $params = []): string
{
    if ($pages <= 1) {
        return '';
    }

    $url = function (int $p) use ($base, $params): string {
        return admin_url($base, array_merge($params, ['page' => $p > 1 ? $p : '']));
    };

    $html = '<nav class="shop-pagination" aria-label="صفحه‌بندی">';

    if ($page > 1) {
        $html .= '<a href="' . htmlspecialchars($url($page - 1)) . '" class="page-link" aria-label="صفحه‌ی قبل">‹</a>';
    }

    $prev = 0;

    for ($i = 1; $i <= $pages; $i++) {
        if ($i !== 1 && $i !== $pages && abs($i - $page) > 2) {
            continue;
        }

        if ($prev && $i - $prev > 1) {
            $html .= '<span class="page-gap">…</span>';
        }

        $html .= '<a href="' . htmlspecialchars($url($i)) . '" class="page-link' . ($i === $page ? ' active' : '') . '">' . $i . '</a>';
        $prev = $i;
    }

    if ($page < $pages) {
        $html .= '<a href="' . htmlspecialchars($url($page + 1)) . '" class="page-link" aria-label="صفحه‌ی بعد">›</a>';
    }

    return $html . '</nav>';
}
