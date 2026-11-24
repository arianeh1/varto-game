<?php
require 'auth-check.php';
require '../config.php';

$section_id = post_id('section_id');
$redirect = $section_id > 0 ? 'section-products.php?id=' . $section_id : 'sections.php';

require_post_with_csrf($redirect);

$link_id = post_id('link_id');

if ($link_id > 0) {
    $stmt = $pdo->prepare("DELETE FROM section_products WHERE id = ?");
    $stmt->execute([$link_id]);

    flash_set('success', 'محصول از این ردیف برداشته شد.');
}

header('Location: ' . $redirect);
exit;
