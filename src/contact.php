<?php
if (session_status() === PHP_SESSION_NONE) {
    require_once __DIR__ . '/session-start.php';
}
require 'config.php';
require_once 'shop-helpers.php';
require_once __DIR__ . '/seo-helpers.php';
$site_info = require __DIR__ . '/site-info.php';

$error = '';
$old = ['name' => '', 'email' => '', 'subject' => '', 'message' => ''];

// بعد از ارسال موفق، به همین صفحه redirect می‌شه (تا با رفرش، پیام دوباره ثبت نشه)
$sent = !empty($_SESSION['contact_sent']);
unset($_SESSION['contact_sent']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    foreach ($old as $field => $unused) {
        $value = $_POST[$field] ?? '';
        $old[$field] = is_string($value) ? trim($value) : '';
    }

    if (!shop_csrf_valid()) {
        $error = 'نشست منقضی شده؛ صفحه رو رفرش کن و دوباره امتحان کن.';
    } elseif (!empty($_POST['website'])) {
        // فیلد «website» برای کاربر دیده نمی‌شه و فقط ربات‌ها پرش می‌کنن؛ بی‌صدا نادیده‌اش می‌گیریم
        $_SESSION['contact_sent'] = true;
        header('Location: contact.php');
        exit;
    } elseif ($old['name'] === '' || $old['email'] === '' || $old['subject'] === '' || $old['message'] === '') {
        $error = 'همه‌ی فیلدها اجباری هستن.';
    } elseif ($error = validate_email_address($old['email'])) {
        // پیام خطا توی خود شرط ست شد
    } elseif (mb_strlen($old['name']) > 150 || mb_strlen($old['subject']) > 200) {
        $error = 'نام یا موضوع خیلی طولانیه.';
    } elseif (mb_strlen($old['message']) < 10 || mb_strlen($old['message']) > 3000) {
        $error = 'متن پیام باید بین ۱۰ تا ۳۰۰۰ کاراکتر باشه.';
    } elseif (contact_rate_limited($pdo)) {
        $error = 'پیام‌های زیادی فرستادی؛ کمی بعد دوباره امتحان کن.';
    } else {
        try {
            $stmt = $pdo->prepare("
                INSERT INTO contact_messages (name, email, subject, message, ip)
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmt->execute([$old['name'], $old['email'], $old['subject'], $old['message'], client_ip()]);

            $_SESSION['contact_sent'] = true;
            header('Location: contact.php');
            exit;
        } catch (PDOException $e) {
            error_log('contact form error: ' . $e->getMessage());
            $error = 'ارسال پیام انجام نشد. دوباره امتحان کن.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?= seo_head(['title' => 'تماس با ما - Varto Game', 'description' => 'راه‌های ارتباط با پشتیبانی فروشگاه Varto Game؛ پیام بفرستید یا تماس بگیرید.', 'canonical' => 'contact.php']) ?>

    <link rel="stylesheet" href="style.css">
</head>

<body class="shop-page">

    <!-- Header -->
    <?php include 'header.php'; ?>

    <!-- Main -->
    <main>

        <section class="contact-hero">
            <h2>با ما در ارتباط باش</h2>
            <p>سوالی درباره‌ی سفارش، محصول یا هر چیز دیگه‌ای داری؟ برامون پیام بفرست.</p>
        </section>

        <section class="contact-container">

            <!-- Contact Form -->
            <form class="contact-form" action="contact.php" method="post">
                <?= shop_csrf_field() ?>

                <?php if ($sent): ?>
                    <p class="account-success">پیامت ثبت شد. به‌زودی از طریق ایمیل جوابت رو می‌دیم.</p>
                <?php endif; ?>

                <?php if ($error): ?>
                    <p class="admin-error"><?= htmlspecialchars($error) ?></p>
                <?php endif; ?>

                <label for="name">نام و نام خانوادگی</label>
                <input type="text" id="name" name="name" placeholder="نام شما" maxlength="150" value="<?= htmlspecialchars($old['name']) ?>" required>

                <label for="email">آدرس ایمیل</label>
                <input type="email" id="email" name="email" placeholder="you@example.com" maxlength="150" value="<?= htmlspecialchars($old['email']) ?>" required>

                <label for="subject">موضوع</label>
                <input type="text" id="subject" name="subject" placeholder="موضوع پیام چیه؟" maxlength="200" value="<?= htmlspecialchars($old['subject']) ?>" required>

                <label for="message">پیام</label>
                <textarea id="message" name="message" rows="6" placeholder="پیامت رو اینجا بنویس..." maxlength="3000" required><?= htmlspecialchars($old['message']) ?></textarea>

                <!-- تله‌ی ربات: کاربر عادی این فیلد رو نمی‌بینه و خالی می‌ذاره -->
                <div style="position: absolute; left: -9999px;" aria-hidden="true">
                    <label for="website">وب‌سایت</label>
                    <input type="text" id="website" name="website" tabindex="-1" autocomplete="off">
                </div>

                <button type="submit" class="btn">
                    ارسال پیام
                </button>

                <p class="form-note">
                    پیامت برای ما ثبت می‌شه و از طریق ایمیلی که وارد کردی جواب می‌دیم.
                </p>

            </form>

            <!-- Contact Info Card -->
            <aside class="contact-info">

                <h3>اطلاعات تماس</h3>

                <ul class="contact-info-list">
                    <li>
                        <span class="contact-icon">&#9993;</span>
                        <div>
                            <strong>ایمیل</strong>
                            <p><?= htmlspecialchars($site_info['email']) ?></p>
                        </div>
                    </li>
                    <li>
                        <span class="contact-icon">&#128222;</span>
                        <div>
                            <strong>تلفن</strong>
                            <p><?= htmlspecialchars($site_info['phone_display']) ?></p>
                        </div>
                    </li>
                    <li>
                        <span class="contact-icon">&#128205;</span>
                        <div>
                            <strong>آدرس</strong>
                            <p><?= htmlspecialchars($site_info['address']) ?></p>
                        </div>
                    </li>
                    <li>
                        <span class="contact-icon">&#128337;</span>
                        <div>
                            <strong>ساعات کاری</strong>
                            <p><?= htmlspecialchars($site_info['hours']) ?></p>
                        </div>
                    </li>
                </ul>

                <div class="contact-social">
                    <a href="<?= htmlspecialchars($site_info['instagram']) ?>" aria-label="Instagram" target="_blank" rel="noopener">IG</a>
                    <a href="<?= htmlspecialchars($site_info['telegram']) ?>" aria-label="Telegram" target="_blank" rel="noopener">TG</a>
                    <a href="<?= htmlspecialchars($site_info['whatsapp']) ?>" aria-label="WhatsApp" target="_blank" rel="noopener">WA</a>
                </div>

            </aside>

        </section>

    </main>

    <!-- Footer -->
    <?php require 'footer.php'; ?>

</body>

</html>