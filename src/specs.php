<?php
// مشخصات فنی محصول
//
// توی ستون specs جدول products به‌صورت متن ذخیره می‌شه، هر خط یه مشخصه با فرمت «نام: مقدار»
// (همون فرمت قبلی، پس محصولات قدیمی بدون هیچ تغییری کار می‌کنن).
// این توابع متن رو به ردیف‌های جدول تبدیل می‌کنن و برعکس:
//   specs_parse()  → برای نمایش توی صفحه‌ی محصول و پر کردن فرم ادمین
//   specs_build()  → برای ذخیره‌ی ردیف‌هایی که ادمین توی جدول وارد کرده

const SPECS_MAX_ROWS = 60;
const SPECS_NAME_MAX = 100;
const SPECS_VALUE_MAX = 500;

// متن specs → لیست ردیف‌ها: [['name' => 'سوکت', 'value' => 'LGA1851'], ...]
// خطی که «:» نداشته باشه، فقط name داره و value خالیه (توی صفحه‌ی محصول تمام‌عرض نشون داده می‌شه)
function specs_parse(?string $text): array
{
    $rows = [];

    foreach (preg_split('/\r\n|\r|\n/', (string) $text) as $line) {
        $line = trim($line);

        if ($line === '') {
            continue;
        }

        // فقط اولین «:» جداکننده‌ست؛ خود مقدار می‌تونه «:» داشته باشه (مثلاً نسبت 16:9)
        $pos = mb_strpos($line, ':');

        if ($pos === false) {
            $rows[] = ['name' => $line, 'value' => ''];
        } else {
            $rows[] = [
                'name'  => trim(mb_substr($line, 0, $pos)),
                'value' => trim(mb_substr($line, $pos + 1)),
            ];
        }
    }

    return $rows;
}

// آرایه‌ی نام‌ها و مقدارها (از فرم) → متن آماده‌ی ذخیره توی ستون specs
function specs_build($names, $values): string
{
    if (!is_array($names)) {
        return '';
    }

    $values = is_array($values) ? $values : [];
    $lines = [];

    foreach ($names as $i => $name) {
        if (count($lines) >= SPECS_MAX_ROWS) {
            break;
        }

        $name = is_string($name) ? $name : '';
        $value = isset($values[$i]) && is_string($values[$i]) ? $values[$i] : '';

        // «:» جداکننده‌ی نام و مقداره، پس توی نام جایی نداره؛ خط‌های جدید و فاصله‌های اضافه هم حذف می‌شن
        $name = trim((string) preg_replace('/\s+/u', ' ', str_replace(':', ' ', $name)));
        $value = trim((string) preg_replace('/\s+/u', ' ', $value));

        $name = mb_substr($name, 0, SPECS_NAME_MAX);
        $value = mb_substr($value, 0, SPECS_VALUE_MAX);

        if ($name === '' && $value === '') {
            continue;
        }

        if ($name === '') {
            // فقط مقدار نوشته شده: به‌عنوان یه خط تنها ذخیره می‌شه
            $lines[] = str_replace(':', ' ', $value);
        } elseif ($value === '') {
            $lines[] = $name;
        } else {
            $lines[] = $name . ': ' . $value;
        }
    }

    return implode("\n", $lines);
}
