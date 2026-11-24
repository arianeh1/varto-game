<?php
require 'auth-check.php';
require '../config.php';
require_once '../shop-helpers.php';
require_once '../reviews.php';

ensure_review_schema($pdo);

const REVIEWS_PER_PAGE = 15;

// ---------- فیلتر: منتظر تأیید (پیش‌فرض)، تأییدشده یا همه ----------
$status = isset($_GET['status']) && is_string($_GET['status']) && in_array($_GET['status'], ['approved', 'all'], true) ? $_GET['status'] : 'pending';

$all_count = (int) $pdo->query('SELECT COUNT(*) FROM product_reviews')->fetchColumn();
$pending_count = count_pending_reviews($pdo);
$approved_count = $all_count - $pending_count;

$where_sql = $status === 'pending' ? ' WHERE r.is_approved = 0' : ($status === 'approved' ? ' WHERE r.is_approved = 1' : '');
$total = $status === 'pending' ? $pending_count : ($status === 'approved' ? $approved_count : $all_count);

// ---------- صفحه‌بندی ----------
$pages = max(1, (int) ceil($total / REVIEWS_PER_PAGE));
$raw_page = isset($_GET['page']) && is_string($_GET['page']) ? $_GET['page'] : '';
$page = ctype_digit($raw_page) ? min(max(1, (int) $raw_page), $pages) : 1;
$offset = ($page - 1) * REVIEWS_PER_PAGE;

$reviews = $pdo->query("
    SELECT r.*, p.name AS product_name, u.name AS user_name
    FROM product_reviews r
    LEFT JOIN products p ON p.id = r.product_id
    LEFT JOIN users u ON u.id = r.user_id
    $where_sql
    ORDER BY r.id DESC
    LIMIT " . REVIEWS_PER_PAGE . " OFFSET " . $offset
)->fetchAll();

$state = ['status' => $status === 'pending' ? '' : $status];
$return_url = admin_url('reviews.php', array_merge($state, ['page' => $page > 1 ? $page : '']));
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>دیدگاه‌ها - Varto Game</title>
    <link rel="stylesheet" href="../style.css?v=<?= @filemtime(__DIR__ . '/../style.css') ?>">
</head>

<body class="admin-page">

    <?php require 'admin-nav.php'; ?>

    <div class="admin-wrapper">

        <div class="admin-topbar">
            <h1>دیدگاه کاربران</h1>
        </div>

        <!-- تب‌ها -->
        <nav class="admin-tabs" aria-label="فیلتر دیدگاه‌ها">
            <a href="reviews.php" class="admin-tab <?= $status === 'pending' ? 'active' : '' ?>">منتظر تأیید <small><?= $pending_count ?></small></a>
            <a href="<?= htmlspecialchars(admin_url('reviews.php', ['status' => 'approved'])) ?>"
               class="admin-tab <?= $status === 'approved' ? 'active' : '' ?>">تأییدشده <small><?= $approved_count ?></small></a>
            <a href="<?= htmlspecialchars(admin_url('reviews.php', ['status' => 'all'])) ?>"
               class="admin-tab <?= $status === 'all' ? 'active' : '' ?>">همه <small><?= $all_count ?></small></a>
        </nav>

        <?php if (empty($reviews)): ?>
            <p class="admin-empty-box"><?= $status === 'pending' ? 'دیدگاهی منتظر تأیید نیست.' : 'دیدگاهی پیدا نشد.' ?></p>
        <?php endif; ?>

        <?php foreach ($reviews as $review): ?>

            <div class="order-box <?= $review['is_approved'] ? '' : 'message-unread' ?>">

                <div class="order-box-header">
                    <p>
                        <strong><?= htmlspecialchars($review['product_name'] ?? 'محصول حذف‌شده') ?></strong>
                        <?php if (!empty($review['product_name'])): ?>
                            — <a href="../product.php?id=<?= (int) $review['product_id'] ?>#reviews" target="_blank" rel="noopener">مشاهده در سایت ↗</a>
                        <?php endif; ?>
                    </p>

                    <?php if ($review['is_approved']): ?>
                        <span class="status-badge status-done">تأییدشده</span>
                    <?php else: ?>
                        <span class="status-badge status-pending">منتظر تأیید</span>
                    <?php endif; ?>
                </div>

                <p>
                    <span class="review-stars" title="<?= (int) $review['rating'] ?> از ۵"><?= review_stars((float) $review['rating']) ?></span>
                    — <?= htmlspecialchars($review['user_name'] ?? 'کاربر حذف‌شده') ?>
                    — <?= htmlspecialchars($review['created_at']) ?>
                </p>

                <p class="message-body"><?= nl2br(htmlspecialchars($review['comment'])) ?></p>

                <div class="admin-actions order-actions">
                    <?php if ($review['is_approved']): ?>
                        <?= admin_action_form('review-action.php', ['id' => $review['id'], 'do' => 'hide', 'return' => $return_url], 'مخفی کردن از سایت') ?>
                    <?php else: ?>
                        <?= admin_action_form('review-action.php', ['id' => $review['id'], 'do' => 'approve', 'return' => $return_url], 'تأیید و نمایش') ?>
                    <?php endif; ?>

                    <?= admin_action_form('review-action.php', ['id' => $review['id'], 'do' => 'delete', 'return' => $return_url], 'حذف', 'مطمئنی می‌خوای این دیدگاه حذف بشه؟', 'admin-delete-link') ?>
                </div>

            </div>

        <?php endforeach; ?>

        <?= admin_pagination($page, $pages, 'reviews.php', $state) ?>

    </div>

</body>

</html>
