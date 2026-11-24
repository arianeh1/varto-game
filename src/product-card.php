<?php
require_once __DIR__ . '/shop-helpers.php';
// کارت محصول (مشترک بین صفحه اصلی، نتایج دسته‌بندی و جستجو)
// انتظار داره متغیر $product آماده باشه (با ستون‌های products و category_name)

$card_url = 'product.php?id=' . (int) $product['id'];
$card_has_discount = !empty($product['old_price']) && $product['old_price'] > $product['price'];
$card_in_stock = $product['stock'] > 0;
$card_wished = in_array((int) $product['id'], $wishlist_ids ?? [], true);

if ($card_has_discount) {
    $card_discount = round((($product['old_price'] - $product['price']) / $product['old_price']) * 100);
}
?>
<article class="card">

    <!-- قلب علاقه‌مندی -->
    <form action="wishlist-toggle.php" method="post" class="wish-form" <?= !empty($wish_remove_card) ? 'data-remove-card' : '' ?>>
        <?= shop_csrf_field() ?>
        <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">
        <input type="hidden" name="return" value="<?= htmlspecialchars($_SERVER['REQUEST_URI'] ?? 'favorites.php') ?>">
        <button type="submit" class="wish-btn <?= $card_wished ? 'is-active' : '' ?>" aria-label="علاقه‌مندی" title="<?= $card_wished ? 'حذف از علاقه‌مندی‌ها' : 'افزودن به علاقه‌مندی‌ها' ?>">
            <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.7l-1-1.1a5.5 5.5 0 0 0-7.8 7.8l1 1.1L12 21.2l7.8-7.7 1-1.1a5.5 5.5 0 0 0 0-7.8z"></path>
            </svg>
        </button>
    </form>

    <?php if (!empty($card_badge)): ?>
        <span class="card-badge"><?= htmlspecialchars($card_badge) ?></span>
    <?php endif; ?>

    <a href="<?= $card_url ?>" class="card-image" draggable="false">
        <img src="<?= htmlspecialchars($product['image']) ?>" alt="<?= htmlspecialchars($product['name']) ?>" loading="lazy" draggable="false">
    </a>

    <?php if (!empty($product['category_name'])): ?>
        <span class="card-category"><?= htmlspecialchars($product['category_name']) ?></span>
    <?php endif; ?>

    <h3 class="card-title">
        <a href="<?= $card_url ?>" draggable="false"><?= htmlspecialchars($product['name']) ?></a>
    </h3>

    <div class="card-footer">

        <div class="card-prices">

            <?php if ($card_has_discount): ?>
                <div class="card-price-top">
                    <span class="card-discount">%<?= $card_discount ?></span>
                    <span class="card-price-old"><?= number_format($product['old_price']) ?></span>
                </div>
            <?php endif; ?>

            <div class="card-price-main">
                <span class="card-price-value"><?= number_format($product['price']) ?></span>
                <span class="card-price-unit">تومان</span>
            </div>

        </div>

        <?php if ($card_in_stock): ?>
            <form action="cart-add.php" method="post" class="card-cart-form">
                <?= shop_csrf_field() ?>
                <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">
                <input type="hidden" name="quantity" value="1">
                <button type="submit" class="card-cart" aria-label="افزودن به سبد خرید" title="افزودن به سبد خرید">
                    <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"></path>
                        <path d="M3 6h18"></path>
                        <path d="M16 10a4 4 0 0 1-8 0"></path>
                    </svg>
                </button>
            </form>
        <?php else: ?>
            <span class="card-cart card-cart-disabled" title="ناموجود" aria-label="ناموجود">
                <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"></path>
                    <path d="M3 6h18"></path>
                    <path d="M16 10a4 4 0 0 1-8 0"></path>
                </svg>
            </span>
        <?php endif; ?>

    </div>

</article>
