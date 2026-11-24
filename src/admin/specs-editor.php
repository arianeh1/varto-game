<?php
// ویرایشگر جدولی «مشخصات فنی» (توی فرم افزودن و ویرایش محصول)
// هر ردیف: نام مشخصه + مقدار. فرم دو آرایه می‌فرسته: spec_name[] و spec_value[]
// که با specs_build() (فایل specs.php) به متن ذخیره‌شده تبدیل می‌شن.

function render_spec_row(string $name = '', string $value = ''): void
{
    ?>
    <tr>
        <td><input type="text" name="spec_name[]" value="<?= htmlspecialchars($name) ?>" placeholder="مثلاً: سوکت" maxlength="<?= SPECS_NAME_MAX ?>"></td>
        <td><input type="text" name="spec_value[]" value="<?= htmlspecialchars($value) ?>" placeholder="مثلاً: LGA1851" maxlength="<?= SPECS_VALUE_MAX ?>"></td>
        <td><button type="button" class="admin-spec-remove" aria-label="حذف این ردیف" title="حذف این ردیف">×</button></td>
    </tr>
    <?php
}

// $rows: ردیف‌های فعلی (خروجی specs_parse)، $min_rows: حداقل تعداد ردیف (با ردیف خالی پر می‌شه)
function render_specs_editor(array $rows, int $min_rows = 1): void
{
    while (count($rows) < $min_rows) {
        $rows[] = ['name' => '', 'value' => ''];
    }
    ?>
    <div class="admin-specs-box" id="specsEditor">

        <span class="admin-images-title">مشخصات فنی</span>
        <p class="account-hint">برای هر مشخصه یه ردیف پر کن. می‌تونی چند خط «نام: مقدار» رو کپی کنی و توی ستون «نام مشخصه» paste کنی، خودش ردیف‌ها رو می‌سازه.</p>

        <table class="admin-specs-table">
            <thead>
                <tr>
                    <th>نام مشخصه</th>
                    <th>مقدار</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $row): ?>
                    <?php render_spec_row($row['name'], $row['value']); ?>
                <?php endforeach; ?>
            </tbody>
        </table>

        <button type="button" class="admin-color-add-btn" id="addSpecRow">+ افزودن ردیف</button>

        <!-- الگوی ردیف جدید (جاوااسکریپت ازش کپی می‌گیره) -->
        <template id="specRowTemplate">
            <?php render_spec_row(); ?>
        </template>

    </div>

    <script>
        (function () {
            var body = document.querySelector('#specsEditor tbody');
            var template = document.getElementById('specRowTemplate');

            function addRow(name, value, afterRow) {
                var row = template.content.firstElementChild.cloneNode(true);
                row.querySelector('[name="spec_name[]"]').value = name || '';
                row.querySelector('[name="spec_value[]"]').value = value || '';

                if (afterRow && afterRow.nextElementSibling) {
                    body.insertBefore(row, afterRow.nextElementSibling);
                } else {
                    body.appendChild(row);
                }

                return row;
            }

            document.getElementById('addSpecRow').addEventListener('click', function () {
                addRow().querySelector('input').focus();
            });

            // حذف ردیف (اگه آخرین ردیف بود، فقط خالی می‌شه)
            body.addEventListener('click', function (e) {
                var button = e.target.closest('.admin-spec-remove');
                if (!button) return;

                var row = button.closest('tr');

                if (body.children.length > 1) {
                    row.remove();
                } else {
                    row.querySelectorAll('input').forEach(function (input) { input.value = ''; });
                }
            });

            // Enter توی این جدول فرم رو ارسال نمی‌کنه: از «نام» می‌ره «مقدار»، از «مقدار» می‌ره ردیف بعدی (اگه نبود ردیف جدید می‌سازه)
            body.addEventListener('keydown', function (e) {
                if (e.key !== 'Enter' || !e.target.matches('input')) return;

                e.preventDefault();
                var row = e.target.closest('tr');

                if (e.target.name === 'spec_name[]') {
                    row.querySelector('[name="spec_value[]"]').focus();
                } else {
                    var next = row.nextElementSibling || addRow();
                    next.querySelector('input').focus();
                }
            });

            // paste چندخطی توی ستون «نام»: هر خط («نام: مقدار» یا «نام [Tab] مقدار») یه ردیف می‌شه
            body.addEventListener('paste', function (e) {
                if (!e.target.matches('[name="spec_name[]"]')) return;

                var text = (e.clipboardData || window.clipboardData).getData('text');
                if (text.indexOf('\n') === -1) return;

                e.preventDefault();

                var current = e.target.closest('tr');
                var last = current;
                var currentIsEmpty = current.querySelector('[name="spec_name[]"]').value === ''
                    && current.querySelector('[name="spec_value[]"]').value === '';

                text.split(/\r?\n/).forEach(function (line, i) {
                    line = line.trim();
                    if (!line) return;

                    var match = line.match(/^([^\t:]+)[\t:]\s*(.*)$/);
                    var name = match ? match[1].trim() : line;
                    var value = match ? match[2].trim() : '';

                    if (currentIsEmpty && last === current && i === 0) {
                        current.querySelector('[name="spec_name[]"]').value = name;
                        current.querySelector('[name="spec_value[]"]').value = value;
                    } else {
                        last = addRow(name, value, last);
                    }
                });
            });
        })();
    </script>
    <?php
}
