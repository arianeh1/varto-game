-- اضافه کردن کلید خارجی به رنگ‌ها (یک بار توی phpMyAdmin، تب SQL روی دیتابیس varto_game اجرا کن)
-- قبل از اجرا حتماً از دیتابیس بکاپ (Export) بگیر.

-- ۱) پاک‌سازی ردیف‌های بی‌صاحب (وگرنه ساخت کلید خارجی خطا می‌ده)
DELETE FROM product_colors WHERE product_id NOT IN (SELECT id FROM products);
DELETE FROM product_images WHERE color_id IS NOT NULL AND color_id NOT IN (SELECT id FROM product_colors);
UPDATE order_items SET color_id = NULL WHERE color_id IS NOT NULL AND color_id NOT IN (SELECT id FROM product_colors);

-- ۲) رنگ‌های یک محصول، با حذف محصول پاک می‌شن
ALTER TABLE product_colors
  ADD CONSTRAINT fk_product_colors_product
  FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE;

-- ۳) عکس‌های یک رنگ، با حذف همون رنگ پاک می‌شن
ALTER TABLE product_images
  ADD CONSTRAINT fk_product_images_color
  FOREIGN KEY (color_id) REFERENCES product_colors (id) ON DELETE CASCADE;

-- ۴) سفارش‌های قدیمی بعد از حذف رنگ سر جاشون می‌مونن؛ فقط color_id خالی می‌شه
ALTER TABLE order_items
  ADD CONSTRAINT fk_order_items_color
  FOREIGN KEY (color_id) REFERENCES product_colors (id) ON DELETE SET NULL;
