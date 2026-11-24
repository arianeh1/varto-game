<?php
// دسته‌بندی‌های درختی (زیرشاخه‌دار)، مثلاً: قطعات کامپیوتر ‹ مادربرد ‹ اینتل ‹ سری 800
//
// جدول categories سه ستون جدید می‌گیره (خودکار ساخته می‌شن):
//   parent_id     → دسته‌ی والد (خالی = دسته‌ی اصلی)
//   sort_order    → ترتیب نمایش بین دسته‌های هم‌سطح (عدد کمتر، بالاتر)
//   show_on_home  → آیا به‌صورت کاشی توی صفحه اصلی نشون داده بشه؟
//
// هر محصول به یه دسته (هر سطحی) وصله؛ وقتی کاربر یه دسته‌ی والد رو باز می‌کنه،
// محصولات همه‌ی زیرشاخه‌هاش هم نشون داده می‌شن.

const CATEGORY_MAX_DEPTH = 5; // حداکثر تعداد سطح‌های تو در تو

// ستون‌های جدید رو (اگه نبودن) می‌سازه
function ensure_category_schema(PDO $pdo): void
{
    static $done = false;

    if ($done) {
        return;
    }

    $done = true;

    $has_column = $pdo->query("SHOW COLUMNS FROM categories LIKE 'parent_id'")->fetch();

    if (!$has_column) {
        $pdo->exec("
            ALTER TABLE categories
                ADD COLUMN parent_id INT NULL DEFAULT NULL AFTER slug,
                ADD COLUMN sort_order INT NOT NULL DEFAULT 0 AFTER parent_id,
                ADD COLUMN show_on_home TINYINT(1) NOT NULL DEFAULT 0 AFTER sort_order,
                ADD INDEX idx_categories_parent (parent_id)
        ");

        // دسته‌هایی که از قبل بودن، مثل قبل توی کاشی‌های صفحه اصلی می‌مونن
        $pdo->exec("UPDATE categories SET show_on_home = 1");
    }
}

// همه‌ی دسته‌ها به‌صورت لیست ساده (برای هر درخواست یه بار از دیتابیس خونده می‌شه)
// بعد از تغییر دسته‌ها (افزودن، ویرایش، حذف) با $refresh = true دوباره خونده می‌شه
function category_rows(PDO $pdo, bool $refresh = false): array
{
    static $rows = null;

    if ($rows === null || $refresh) {
        ensure_category_schema($pdo);
        $rows = $pdo->query("
            SELECT id, name, slug, parent_id, sort_order, show_on_home
            FROM categories
            ORDER BY sort_order ASC, id ASC
        ")->fetchAll();
    }

    return $rows;
}

// درخت دسته‌ها: لیست دسته‌های اصلی؛ هر کدوم کلید 'children' (زیرشاخه‌ها) و 'depth' (سطح، از ۱) دارن
function category_tree(PDO $pdo, bool $refresh = false): array
{
    $rows = category_rows($pdo, $refresh);

    $existing = [];
    foreach ($rows as $row) {
        $existing[(int) $row['id']] = true;
    }

    // گروه‌بندی بر اساس والد (دسته‌ای که والدش پیدا نشه، مثل دسته‌ی اصلی رفتار می‌کنه)
    $by_parent = [];
    foreach ($rows as $row) {
        $parent = $row['parent_id'] !== null && isset($existing[(int) $row['parent_id']]) ? (int) $row['parent_id'] : 0;
        $by_parent[$parent][] = $row;
    }

    return category_build_branch($by_parent, 0, 1, []);
}

function category_build_branch(array $by_parent, int $parent_id, int $depth, array $seen): array
{
    $branch = [];

    foreach ($by_parent[$parent_id] ?? [] as $row) {
        $id = (int) $row['id'];

        if (isset($seen[$id])) {
            continue; // محافظ در برابر حلقه (دسته‌ای که خودش والد خودش بشه)
        }

        $row['depth'] = $depth;
        $row['children'] = category_build_branch($by_parent, $id, $depth + 1, $seen + [$id => true]);
        $branch[] = $row;
    }

    return $branch;
}

// درخت رو به یه لیست ساده تبدیل می‌کنه (به ترتیب نمایش: والد، بعد زیرشاخه‌هاش) برای select و جدول‌ها
function category_flat(array $tree): array
{
    $flat = [];

    foreach ($tree as $node) {
        $flat[] = $node;

        foreach (category_flat($node['children']) as $child) {
            $flat[] = $child;
        }
    }

    return $flat;
}

function category_find_node(array $tree, int $id): ?array
{
    foreach ($tree as $node) {
        if ((int) $node['id'] === $id) {
            return $node;
        }

        $found = category_find_node($node['children'], $id);

        if ($found !== null) {
            return $found;
        }
    }

    return null;
}

// آیدی خود دسته + آیدی همه‌ی زیرشاخه‌هاش (در هر عمقی)
function category_descendant_ids(array $tree, int $id): array
{
    $node = category_find_node($tree, $id);

    if ($node === null) {
        return [$id];
    }

    $ids = [(int) $node['id']];

    foreach ($node['children'] as $child) {
        $ids = array_merge($ids, category_descendant_ids([$child], (int) $child['id']));
    }

    return $ids;
}

// مسیر از دسته‌ی اصلی تا همین دسته: [قطعات کامپیوتر, مادربرد, سری 800]؛ اگه پیدا نشه لیست خالی
function category_path(array $tree, int $id): array
{
    foreach ($tree as $node) {
        if ((int) $node['id'] === $id) {
            return [$node];
        }

        $sub = category_path($node['children'], $id);

        if ($sub) {
            return array_merge([$node], $sub);
        }
    }

    return [];
}

// تعداد سطح‌هایی که این دسته با زیرشاخه‌هاش داره (دسته‌ی بدون زیرشاخه = ۱)
function category_height(array $node): int
{
    $max = 0;

    foreach ($node['children'] as $child) {
        $max = max($max, category_height($child));
    }

    return 1 + $max;
}

// دسته‌هایی که باید توی کاشی‌های صفحه اصلی نشون داده بشن
function category_home_tiles(PDO $pdo): array
{
    return array_values(array_filter(category_rows($pdo), function ($row) {
        return (int) $row['show_on_home'] === 1;
    }));
}

// اسم دسته با تورفتگی به اندازه‌ی عمقش (برای select ها): «— — سری 800»
function category_indented_name(array $node): string
{
    return str_repeat('— ', max(0, (int) $node['depth'] - 1)) . $node['name'];
}

// ---------------------------------------------------------------
// اعتبارسنجی فرم افزودن / ویرایش دسته (توی پنل ادمین)
// پیام خطا برمی‌گردونه، یا رشته‌ی خالی اگه مشکلی نبود
// $self_id: آیدی دسته‌ای که ویرایش می‌شه (برای افزودن صفر)
// ---------------------------------------------------------------
function category_validate(PDO $pdo, array $tree, string $name, string $slug, ?int $parent_id, int $self_id = 0): string
{
    if ($name === '') {
        return 'نام دسته‌بندی اجباریه.';
    }

    if (mb_strlen($name) > 100) {
        return 'نام دسته‌بندی خیلی طولانیه (حداکثر ۱۰۰ کاراکتر).';
    }

    if ($slug !== '') {
        if (strlen($slug) > 100 || !preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $slug)) {
            return 'آدرس (slug) فقط می‌تونه حروف کوچیک انگلیسی، عدد و خط تیره داشته باشه (مثلاً motherboard-intel).';
        }

        $stmt = $pdo->prepare("SELECT id FROM categories WHERE slug = ? AND id != ?");
        $stmt->execute([$slug, $self_id]);

        if ($stmt->fetch()) {
            return 'این آدرس (slug) قبلاً برای یه دسته‌ی دیگه استفاده شده.';
        }
    }

    if ($parent_id !== null) {
        $parent_path = category_path($tree, $parent_id);

        if (!$parent_path) {
            return 'دسته‌ی والد پیدا نشد.';
        }

        $subtree_height = 1;

        if ($self_id > 0) {
            // والد نمی‌تونه خود دسته یا یکی از زیرشاخه‌های خودش باشه (حلقه می‌شه)
            foreach ($parent_path as $ancestor) {
                if ((int) $ancestor['id'] === $self_id) {
                    return 'یه دسته نمی‌تونه زیرمجموعه‌ی خودش یا زیرشاخه‌هاش باشه.';
                }
            }

            $self_node = category_find_node($tree, $self_id);
            $subtree_height = $self_node ? category_height($self_node) : 1;
        }

        if (count($parent_path) + $subtree_height > CATEGORY_MAX_DEPTH) {
            return 'حداکثر ' . CATEGORY_MAX_DEPTH . ' سطح دسته‌بندی تو در تو مجازه.';
        }
    }

    return '';
}

// ---------------------------------------------------------------
// آیا می‌شه دسته‌ی $id رو زیر $parent_id برد؟ (null = تبدیل به دسته‌ی اصلی)
// پیام خطا برمی‌گردونه، یا رشته‌ی خالی اگه مشکلی نبود
// ---------------------------------------------------------------
function category_move_error(array $tree, int $id, ?int $parent_id): string
{
    $node = category_find_node($tree, $id);

    if ($node === null) {
        return 'دسته پیدا نشد.';
    }

    if ($parent_id === null) {
        return '';
    }

    $parent_path = category_path($tree, $parent_id);

    if (!$parent_path) {
        return 'دسته‌ی والد پیدا نشد.';
    }

    foreach ($parent_path as $ancestor) {
        if ((int) $ancestor['id'] === $id) {
            return 'یه دسته رو نمی‌شه زیر خودش (یا زیرشاخه‌هاش) برد.';
        }
    }

    if (count($parent_path) + category_height($node) > CATEGORY_MAX_DEPTH) {
        return 'با این جابه‌جایی از ' . CATEGORY_MAX_DEPTH . ' سطح تو در تو بیشتر می‌شه.';
    }

    return '';
}

// ---------------------------------------------------------------
// منوی بزرگ هدر: زیرلیست تو در توی دسته‌های سطح ۳ به بعد
// ---------------------------------------------------------------
function render_mega_sublist(array $nodes, string $selected): void
{
    if (!$nodes) {
        return;
    }

    echo '<ul class="mega-sublist">';

    foreach ($nodes as $node) {
        $current = $selected === $node['slug'] ? ' class="is-current"' : '';

        echo '<li><a href="products.php?category=' . urlencode($node['slug']) . '"' . $current . '>'
            . htmlspecialchars($node['name']) . '</a>';

        render_mega_sublist($node['children'], $selected);

        echo '</li>';
    }

    echo '</ul>';
}

// ---------------------------------------------------------------
// دسته‌های پیشنهادی «قطعات کامپیوتر» (با دکمه‌ای که بالای صفحه‌ی دسته‌بندی‌های ادمین نشون داده می‌شه)
// هر چیزی که از قبل باشه دوباره ساخته نمی‌شه؛ دسته‌ای که با همین اسم جای دیگه‌ای باشه
// (مثلاً دسته‌های قدیمی)، با محصولاتش زیر «قطعات کامپیوتر» منتقل می‌شه.
// ---------------------------------------------------------------
const PC_ROOT_NAME = 'قطعات کامپیوتر';

// name: اسم دسته | slug: آدرس (مطابق آیکون کاشی صفحه اصلی) | aliases: اسم‌های دیگه‌ای که یعنی همین دسته
// tile: کاشی صفحه اصلی فعال بشه؟ | order: ترتیب نمایش
function pc_setup_wanted(): array
{
    return [
        ['name' => 'کیس',              'slug' => 'case',        'aliases' => ['کیس'],                         'tile' => false, 'order' => 0],
        ['name' => 'پردازنده',          'slug' => 'cpu',         'aliases' => ['پردازنده'],                     'tile' => true,  'order' => 1],
        ['name' => 'مادربرد',           'slug' => 'motherboard', 'aliases' => ['مادربرد'],                      'tile' => true,  'order' => 2],
        ['name' => 'رم',                'slug' => 'ram',         'aliases' => ['رم'],                           'tile' => true,  'order' => 3],
        ['name' => 'کارت گرافیک',       'slug' => 'gpu',         'aliases' => ['کارت گرافیک', 'کارتگرافیک'],    'tile' => true,  'order' => 4],
        ['name' => 'پاور',              'slug' => 'psu',         'aliases' => ['پاور'],                         'tile' => true,  'order' => 5],
        ['name' => 'حافظه ذخیره‌سازی',  'slug' => 'storage',     'aliases' => ['حافظه ذخیره‌سازی', 'حافظه'],    'tile' => true,  'order' => 6],
        ['name' => 'خنک‌کننده',         'slug' => 'cooling',     'aliases' => ['خنک‌کننده', 'خنک کننده'],       'tile' => true,  'order' => 7],
    ];
}

// اسم رو برای مقایسه ساده می‌کنه (فاصله و نیم‌فاصله و «ی/ک» عربی رو نادیده می‌گیره)
function pc_setup_normalize(string $name): string
{
    return str_replace([' ', "\u{200C}", 'ي', 'ك'], ['', '', 'ی', 'ک'], trim($name));
}

// آدرسی که هنوز استفاده نشده؛ اگه $slug گرفته شده باشه، شماره می‌گیره
function pc_setup_unique_slug(PDO $pdo, string $slug): string
{
    $candidate = $slug;
    $counter = 2;

    while (true) {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM categories WHERE slug = ?");
        $stmt->execute([$candidate]);

        if ((int) $stmt->fetchColumn() === 0) {
            return $candidate;
        }

        $candidate = $slug . '-' . $counter++;
    }
}

// وضعیت فعلی رو می‌خونه و می‌گه چه کاری لازمه (بدون هیچ تغییری).
// خروجی: root (دسته‌ی «قطعات کامپیوتر» یا null)، items (هر مورد با action: create / move / tile / ok)،
// pending (تعداد کارهای باقی‌مونده)
function pc_setup_plan(PDO $pdo): array
{
    $rows = category_rows($pdo, true);
    $root_key = pc_setup_normalize(PC_ROOT_NAME);

    // دسته‌ی «قطعات کامپیوتر» (اگه چندتا بود، اونی که دسته‌ی اصلیه)
    $root = null;

    foreach ($rows as $row) {
        if (pc_setup_normalize($row['name']) === $root_key && ($root === null || $row['parent_id'] === null)) {
            $root = $row;
        }
    }

    $plan = ['root' => $root, 'items' => [], 'pending' => $root === null ? 1 : 0];

    foreach (pc_setup_wanted() as $item) {
        $keys = array_map('pc_setup_normalize', $item['aliases']);
        $match = null;

        foreach ($rows as $row) {
            if ($root !== null && (int) $row['id'] === (int) $root['id']) {
                continue;
            }

            if (!in_array(pc_setup_normalize($row['name']), $keys, true)) {
                continue;
            }

            // اگه چندتا هم‌اسم بود، اونی که الان زیر «قطعات کامپیوتر» هست ترجیح داده می‌شه
            $under_root = $root !== null && $row['parent_id'] !== null && (int) $row['parent_id'] === (int) $root['id'];

            if ($match === null || $under_root) {
                $match = $row;
            }
        }

        if ($match === null) {
            $action = 'create';
        } elseif ($root !== null && $match['parent_id'] !== null && (int) $match['parent_id'] === (int) $root['id']) {
            $action = $item['tile'] && (int) $match['show_on_home'] !== 1 ? 'tile' : 'ok';
        } else {
            $action = 'move';
        }

        if ($action !== 'ok') {
            $plan['pending']++;
        }

        $plan['items'][] = ['item' => $item, 'match' => $match, 'action' => $action];
    }

    return $plan;
}

// کارهای pc_setup_plan رو انجام می‌ده (همه با هم یا هیچ‌کدوم).
// خروجی: ['log' => کارهای انجام‌شده، 'problems' => خطاها]
function pc_setup_apply(PDO $pdo): array
{
    // قبل از تراکنش، ستون‌های دسته‌بندی آماده می‌شن (ساخت ستون، تراکنش رو می‌بنده)
    $plan = pc_setup_plan($pdo);
    $log = [];
    $problems = [];

    try {
        $pdo->beginTransaction();

        if ($plan['root'] === null) {
            $slug = pc_setup_unique_slug($pdo, 'pc-parts');
            $stmt = $pdo->prepare("INSERT INTO categories (name, slug, parent_id, sort_order, show_on_home) VALUES (?, ?, NULL, 0, 0)");
            $stmt->execute([PC_ROOT_NAME, $slug]);
            $root_id = (int) $pdo->lastInsertId();
            $log[] = 'دسته‌ی اصلی «' . PC_ROOT_NAME . '» ساخته شد';
        } else {
            $root_id = (int) $plan['root']['id'];
        }

        foreach ($plan['items'] as $step) {
            $item = $step['item'];
            $match = $step['match'];
            $tile = $item['tile'] ? 1 : 0;

            if ($step['action'] === 'create') {
                $slug = pc_setup_unique_slug($pdo, $item['slug']);
                $stmt = $pdo->prepare("INSERT INTO categories (name, slug, parent_id, sort_order, show_on_home) VALUES (?, ?, ?, ?, ?)");
                $stmt->execute([$item['name'], $slug, $root_id, $item['order'], $tile]);
                $log[] = '«' . $item['name'] . '» ساخته شد';
            } elseif ($step['action'] === 'move') {
                $error = category_move_error(category_tree($pdo, true), (int) $match['id'], $root_id);

                if ($error !== '') {
                    $problems[] = '«' . $item['name'] . '»: ' . $error;
                    continue;
                }

                $stmt = $pdo->prepare("UPDATE categories SET parent_id = ?, sort_order = ?, show_on_home = ? WHERE id = ?");
                $stmt->execute([$root_id, $item['order'], $tile ?: (int) $match['show_on_home'], $match['id']]);
                $log[] = '«' . $match['name'] . '» با محصولاتش منتقل شد';
            } elseif ($step['action'] === 'tile') {
                $stmt = $pdo->prepare("UPDATE categories SET show_on_home = 1 WHERE id = ?");
                $stmt->execute([$match['id']]);
                $log[] = 'کاشی صفحه اصلی «' . $match['name'] . '» فعال شد';
            }
        }

        $pdo->commit();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        error_log('pc setup error: ' . $e->getMessage());
        $log = [];
        $problems[] = 'ساخت دسته‌ها با خطا مواجه شد و هیچ تغییری ذخیره نشد.';
    }

    return ['log' => $log, 'problems' => $problems];
}

