<?php
require 'auth-check.php';
require '../config.php';
require_once '../shop-helpers.php';

// جدول پیام‌ها (اگه هنوز کسی از فرم «تماس با ما» استفاده نکرده، ساخته می‌شه)
ensure_security_tables($pdo);

const MESSAGES_PER_PAGE = 15;

// ---------- فیلتر: همه یا فقط خوانده‌نشده‌ها ----------
$filter = isset($_GET['filter']) && $_GET['filter'] === 'unread' ? 'unread' : 'all';

$all_count = (int) $pdo->query("SELECT COUNT(*) FROM contact_messages")->fetchColumn();
$unread_count = (int) $pdo->query("SELECT COUNT(*) FROM contact_messages WHERE is_read = 0")->fetchColumn();

$where_sql = $filter === 'unread' ? ' WHERE is_read = 0' : '';
$total = $filter === 'unread' ? $unread_count : $all_count;

// ---------- صفحه‌بندی ----------
$pages = max(1, (int) ceil($total / MESSAGES_PER_PAGE));
$raw_page = isset($_GET['page']) && is_string($_GET['page']) ? $_GET['page'] : '';
$page = ctype_digit($raw_page) ? min(max(1, (int) $raw_page), $pages) : 1;
$offset = ($page - 1) * MESSAGES_PER_PAGE;

$messages = $pdo->query("
    SELECT * FROM contact_messages $where_sql
    ORDER BY id DESC
    LIMIT " . MESSAGES_PER_PAGE . " OFFSET " . $offset
)->fetchAll();

$state = ['filter' => $filter === 'unread' ? 'unread' : ''];
$return_url = admin_url('messages.php', array_merge($state, ['page' => $page > 1 ? $page : '']));
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>پیام‌ها - Varto Game</title>
    <link rel="stylesheet" href="../style.css?v=<?= @filemtime(__DIR__ . '/../style.css') ?>">
</head>

<body class="admin-page">

    <?php require 'admin-nav.php'; ?>

    <div class="admin-wrapper">

        <div class="admin-topbar">
            <h1>پیام‌های تماس با ما</h1>
        </div>

        <!-- تب‌ها -->
        <nav class="admin-tabs" aria-label="فیلتر پیام‌ها">
            <a href="messages.php" class="admin-tab <?= $filter === 'all' ? 'active' : '' ?>">همه <small><?= $all_count ?></small></a>
            <a href="<?= htmlspecialchars(admin_url('messages.php', ['filter' => 'unread'])) ?>"
               class="admin-tab <?= $filter === 'unread' ? 'active' : '' ?>">خوانده‌نشده <small><?= $unread_count ?></small></a>
        </nav>

        <?php if (empty($messages)): ?>
            <p class="admin-empty-box"><?= $filter === 'unread' ? 'پیام خوانده‌نشده‌ای نیست.' : 'هنوز پیامی نیومده.' ?></p>
        <?php endif; ?>

        <?php foreach ($messages as $message): ?>

            <div class="order-box <?= $message['is_read'] ? '' : 'message-unread' ?>">

                <div class="order-box-header">
                    <p><strong><?= htmlspecialchars($message['subject']) ?></strong></p>

                    <?php if (!$message['is_read']): ?>
                        <span class="status-badge status-pending">جدید</span>
                    <?php endif; ?>
                </div>

                <p>
                    از طرف: <?= htmlspecialchars($message['name']) ?> —
                    <a href="mailto:<?= htmlspecialchars($message['email']) ?>"><?= htmlspecialchars($message['email']) ?></a> —
                    <?= htmlspecialchars($message['created_at']) ?>
                </p>

                <p class="message-body"><?= nl2br(htmlspecialchars($message['message'])) ?></p>

                <div class="admin-actions order-actions">
                    <?php if ($message['is_read']): ?>
                        <?= admin_action_form('message-action.php', ['id' => $message['id'], 'do' => 'unread', 'return' => $return_url], 'علامت‌گذاری به‌عنوان خوانده‌نشده') ?>
                    <?php else: ?>
                        <?= admin_action_form('message-action.php', ['id' => $message['id'], 'do' => 'read', 'return' => $return_url], 'علامت‌گذاری به‌عنوان خوانده‌شده') ?>
                    <?php endif; ?>

                    <?= admin_action_form('message-action.php', ['id' => $message['id'], 'do' => 'delete', 'return' => $return_url], 'حذف', 'مطمئنی می‌خوای این پیام حذف بشه؟', 'admin-delete-link') ?>
                </div>

            </div>

        <?php endforeach; ?>

        <?= admin_pagination($page, $pages, 'messages.php', $state) ?>

    </div>

</body>

</html>
