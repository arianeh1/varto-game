<?php $site_info = require __DIR__ . '/site-info.php'; ?>
<footer class="footer">
    <div class="footer-container">
        <div class="footer-column">
            <img src="logo/logo-light.svg" alt="Varto Game" class="footer-logo" width="215" height="40">
            <p>فروشگاه معتبر قطعات کامپیوتر و لوازم جانبی گیمینگ، با بهترین قیمت‌ها.</p>
            <div class="footer-social">
                <a href="<?= htmlspecialchars($site_info['instagram']) ?>" aria-label="Instagram" target="_blank" rel="noopener">IG</a>
                <a href="<?= htmlspecialchars($site_info['telegram']) ?>" aria-label="Telegram" target="_blank" rel="noopener">TG</a>
                <a href="<?= htmlspecialchars($site_info['whatsapp']) ?>" aria-label="WhatsApp" target="_blank" rel="noopener">WA</a>
            </div>
        </div>
        <div class="footer-column">
            <h4>دسترسی سریع</h4>
            <ul class="footer-links">
                <li><a href="index.php">خانه</a></li>
                <li><a href="products.php">محصولات</a></li>
                <li><a href="about.php">درباره ما</a></li>
                <li><a href="contact.php">تماس با ما</a></li>
            </ul>
        </div>
        <div class="footer-column">
            <h4>تماس با ما</h4>
            <p>
                ایمیل: <?= htmlspecialchars($site_info['email']) ?><br>
                تلفن: <?= htmlspecialchars($site_info['phone_display']) ?><br>
                آدرس: <?= htmlspecialchars($site_info['address']) ?>
            </p>
        </div>
    </div>
    <div class="footer-bottom">
        &copy; ۲۰۲۶ Varto Game. تمامی حقوق محفوظ است.
    </div>
</footer>