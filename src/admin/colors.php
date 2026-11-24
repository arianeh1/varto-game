<?php
// کمک‌های «رنگ‌های محصول» برای فرم‌های افزودن و ویرایش محصول:
//  - parse_posted_colors(): خوندن و اعتبارسنجی رنگ‌هایی که از فرم اومدن
//  - render_colors_section(): نمایش بخش «رنگ‌ها» توی فرم

const MAX_COLORS_PER_PRODUCT = 12;

// فایل‌های آپلودشده‌ی یه رنگ (فیلد color_images[N][]) رو به لیست ساده تبدیل می‌کنه
function normalize_color_files(array $files, $index): array
{
    $list = [];

    if (!isset($files['name'][$index]) || !is_array($files['name'][$index])) {
        return $list;
    }

    foreach ($files['name'][$index] as $i => $name) {
        if ($files['error'][$index][$i] === UPLOAD_ERR_NO_FILE) {
            continue;
        }

        $list[] = [
            'name'     => $name,
            'tmp_name' => $files['tmp_name'][$index][$i],
            'error'    => $files['error'][$index][$i],
            'size'     => $files['size'][$index][$i],
        ];
    }

    return $list;
}

// رنگ‌های ارسال‌شده از فرم رو تمیز و اعتبارسنجی می‌کنه.
// $existing_by_id: رنگ‌های فعلی محصول (با کلید آیدی)؛ برای محصول جدید آرایه‌ی خالی.
// خروجی: ['colors' => [...], 'error' => '']
// هر رنگ: id (صفر = رنگ جدید)، delete، name، hex، price، old_price، stock، delete_image_ids، files، images (عکس‌های فعلی)
function parse_posted_colors(array $existing_by_id): array
{
    $result = ['colors' => [], 'error' => ''];
    $posted = $_POST['colors'] ?? [];

    if (!is_array($posted)) {
        return $result;
    }

    $text = function (array $row, string $key): string {
        return isset($row[$key]) && is_string($row[$key]) ? trim($row[$key]) : '';
    };

    $number = 0;
    $active = 0;

    foreach ($posted as $index => $row) {
        if (!is_array($row)) {
            continue;
        }

        $number++;

        $id = ctype_digit($text($row, 'id')) ? (int) $text($row, 'id') : 0;

        // آیدی رنگی که مال این محصول نیست قبول نمی‌شه (به‌عنوان رنگ جدید حساب می‌شه)
        if ($id > 0 && !isset($existing_by_id[$id])) {
            $id = 0;
        }

        $delete_ids = [];
        if (isset($row['delete_images']) && is_array($row['delete_images'])) {
            foreach ($row['delete_images'] as $image_id) {
                if (is_string($image_id) && ctype_digit($image_id)) {
                    $delete_ids[] = (int) $image_id;
                }
            }
        }

        $color = [
            'id'               => $id,
            'delete'           => $id > 0 && !empty($row['delete']),
            'name'             => mb_substr($text($row, 'name'), 0, 100),
            'hex'              => color_hex($text($row, 'hex'), ''),
            'price'            => $text($row, 'price'),
            'old_price'        => $text($row, 'old_price'),
            'stock'            => $text($row, 'stock') !== '' ? $text($row, 'stock') : '0',
            'delete_image_ids' => $delete_ids,
            'files'            => normalize_color_files($_FILES['color_images'] ?? [], $index),
            'images'           => $id > 0 ? $existing_by_id[$id]['images'] : [],
            'paths'            => [],
        ];

        $color['deleted'] = $color['delete']; // برای نمایش دوباره‌ی فرم

        if (!$color['delete'] && $result['error'] === '') {
            $label = 'رنگ شماره ' . $number;

            if ($color['name'] === '') {
                $result['error'] = 'نام ' . $label . ' رو وارد کن.';
            } elseif (!ctype_digit($color['price'])) {
                $result['error'] = 'قیمت رنگ «' . $color['name'] . '» باید یه عدد باشه.';
            } elseif ($color['old_price'] !== '' && !ctype_digit($color['old_price'])) {
                $result['error'] = 'قیمت قبل از تخفیف رنگ «' . $color['name'] . '» باید یه عدد باشه.';
            } elseif (!ctype_digit($color['stock'])) {
                $result['error'] = 'موجودی رنگ «' . $color['name'] . '» باید یه عدد باشه.';
            } else {
                $remaining = 0;

                foreach ($color['images'] as $image) {
                    if (!in_array((int) $image['id'], $delete_ids, true)) {
                        $remaining++;
                    }
                }

                if ($remaining + count($color['files']) < 1) {
                    $result['error'] = 'برای رنگ «' . $color['name'] . '» حداقل یه عکس لازمه.';
                }
            }
        }

        if (!$color['delete']) {
            $active++;
        }

        $result['colors'][] = $color;
    }

    if ($result['error'] === '' && $active > MAX_COLORS_PER_PRODUCT) {
        $result['error'] = 'حداکثر ' . MAX_COLORS_PER_PRODUCT . ' رنگ برای هر محصول مجازه.';
    }

    return $result;
}

// یک بلوک رنگ (برای رنگ‌های موجود، رنگ‌های جدید و قالب جاوااسکریپت)
function render_color_block($index, ?array $color = null): void
{
    $is_existing = $color !== null && !empty($color['id']);
    $i = htmlspecialchars((string) $index);
    $hex = color_hex($color['hex'] ?? '', '#000000');
    ?>
    <div class="admin-color-block" data-index="<?= $i ?>">

        <div class="admin-color-head">
            <span class="admin-color-dot" style="--swatch: <?= $hex ?>"></span>
            <strong class="admin-color-title">رنگ</strong>

            <?php if ($is_existing): ?>
                <label class="admin-color-remove" title="با ذخیره، این رنگ و عکس‌هاش پاک می‌شن">
                    <input type="checkbox" name="colors[<?= $i ?>][delete]" value="1" <?= !empty($color['deleted']) ? 'checked' : '' ?>>
                    حذف این رنگ
                </label>
            <?php else: ?>
                <button type="button" class="admin-color-remove-btn" data-remove>حذف</button>
            <?php endif; ?>
        </div>

        <input type="hidden" name="colors[<?= $i ?>][id]" value="<?= $is_existing ? (int) $color['id'] : '' ?>">

        <div class="admin-color-grid">

            <label class="admin-field admin-field-name">
                <span>نام رنگ</span>
                <input type="text" name="colors[<?= $i ?>][name]" value="<?= htmlspecialchars($color['name'] ?? '') ?>" maxlength="100" placeholder="مثلاً مشکی" required>
            </label>

            <label class="admin-field admin-field-hex">
                <span>نمونه رنگ</span>
                <input type="color" name="colors[<?= $i ?>][hex]" value="<?= $hex ?>">
            </label>

            <label class="admin-field">
                <span>قیمت (تومان)</span>
                <input type="number" name="colors[<?= $i ?>][price]" value="<?= htmlspecialchars((string) ($color['price'] ?? '')) ?>" min="0" required>
            </label>

            <label class="admin-field">
                <span>قیمت قبل از تخفیف</span>
                <input type="number" name="colors[<?= $i ?>][old_price]" value="<?= htmlspecialchars((string) ($color['old_price'] ?? '')) ?>" min="0" placeholder="اختیاری">
            </label>

            <label class="admin-field">
                <span>موجودی</span>
                <input type="number" name="colors[<?= $i ?>][stock]" value="<?= htmlspecialchars((string) ($color['stock'] ?? '0')) ?>" min="0" required>
            </label>

        </div>

        <!-- عکس‌های فعلی این رنگ + انتخاب عکس جدید، کنار هم -->
        <div class="admin-color-files">

            <?php if (!empty($color['images'])): ?>
                <div class="admin-color-images">
                    <?php foreach ($color['images'] as $image): ?>
                        <label class="admin-color-image" title="تیک بزنی، با ذخیره حذف می‌شه">
                            <img src="../<?= htmlspecialchars($image['image']) ?>" alt="">
                            <span><input type="checkbox" name="colors[<?= $i ?>][delete_images][]" value="<?= (int) $image['id'] ?>"> حذف</span>
                        </label>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <label class="admin-field admin-color-upload">
                <span>عکس‌های این رنگ (اولی، عکس اصلی این رنگه)</span>
                <input type="file" name="color_images[<?= $i ?>][]" accept="image/jpeg,image/png,image/webp" multiple>
            </label>

        </div>

    </div>
    <?php
}

// بخش «رنگ‌ها» توی فرم افزودن/ویرایش. $colors: رنگ‌هایی که باید از اول نشون داده بشن (می‌تونه خالی باشه)
function render_colors_section(array $colors): void
{
    ?>
    <div class="admin-colors-box" id="colorsBox">

        <div class="admin-colors-head">
            <span class="admin-images-title">رنگ‌ها (اختیاری)</span>
            <button type="button" class="admin-color-add-btn" id="addColorBtn">+ افزودن رنگ</button>
        </div>

        <div id="colorsList" data-next="<?= count($colors) ?>">
            <?php foreach (array_values($colors) as $i => $color): ?>
                <?php render_color_block($i, $color); ?>
            <?php endforeach; ?>
        </div>

        <template id="colorTemplate">
            <?php render_color_block('__INDEX__', null); ?>
        </template>

    </div>

    <script>
        (function () {
            var list = document.getElementById('colorsList');
            var template = document.getElementById('colorTemplate');
            var addButton = document.getElementById('addColorBtn');
            var next = parseInt(list.dataset.next, 10) || 0;

            // وقتی رنگی تعریف شده باشه، فیلدهای قیمت/موجودی/عکس کلی لازم نیستن و پنهان می‌شن
            function refresh() {
                var blocks = Array.prototype.slice.call(list.querySelectorAll('.admin-color-block'));

                var active = blocks.filter(function (b) {
                    var del = b.querySelector('input[name$="[delete]"]');
                    return !(del && del.checked);
                });

                var hasColors = active.length > 0;

                document.querySelectorAll('[data-hide-with-colors]').forEach(function (box) {
                    box.hidden = hasColors;

                    box.querySelectorAll('input, select, textarea').forEach(function (field) {
                        if (hasColors) {
                            if (field.required) field.dataset.wasRequired = '1';
                            field.required = false;
                        } else if (field.dataset.wasRequired === '1') {
                            field.required = true;
                        }
                    });
                });

                blocks.forEach(function (block, i) {
                    block.querySelector('.admin-color-title').textContent = 'رنگ ' + (i + 1);
                });
            }

            addButton.addEventListener('click', function () {
                list.insertAdjacentHTML('beforeend', template.innerHTML.replace(/__INDEX__/g, next++));
                refresh();
            });

            list.addEventListener('click', function (e) {
                var remove = e.target.closest('[data-remove]');

                if (remove) {
                    remove.closest('.admin-color-block').remove();
                    refresh();
                }
            });

            list.addEventListener('change', refresh);

            // دایره‌ی کنار عنوان، رنگ انتخاب‌شده رو زنده نشون می‌ده
            list.addEventListener('input', function (e) {
                if (e.target.matches('input[type="color"]')) {
                    e.target.closest('.admin-color-block').querySelector('.admin-color-dot').style.setProperty('--swatch', e.target.value);
                }
            });

            refresh();
        })();
    </script>
    <?php
}
