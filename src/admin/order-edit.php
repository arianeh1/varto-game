<?php
require 'auth-check.php';
require '../config.php';
require_once '../variants.php';
require 'order-stock.php';

// ستون color_id توی order_items باید قبل از تراکنش آماده باشه (ساختن ستون، تراکنش رو می‌بنده)
ensure_color_schema($pdo);

$id = $_GET['id'] ?? null;

$stmt = $pdo->prepare("SELECT * FROM orders WHERE id = ?");
$stmt->execute([$id]);
$order = $stmt->fetch();

if (!$order) {
    die('سفارش یافت نشد.');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $customer_name = trim($_POST['customer_name'] ?? '');
    $customer_phone = trim($_POST['customer_phone'] ?? '');
    $customer_address = trim($_POST['customer_address'] ?? '');
    $status = $_POST['status'] ?? 'در حال بررسی';

    if (!csrf_valid()) {
        $error = 'نشست منقضی شده؛ صفحه رو رفرش کن و دوباره امتحان کن.';
    } elseif ($customer_name === '' || $customer_phone === '' || $customer_address === '') {
        $error = 'همه‌ی فیلدها اجباری هستن.';
    } elseif (!in_array($status, ['در حال بررسی', 'انجام شد', 'لغو شده'], true)) {
        $error = 'وضعیت انتخاب‌شده معتبر نیست.';
    } else {
        try {
            // ذخیره‌ی اطلاعات و تغییر وضعیت (همراه با هماهنگ‌شدن موجودی انبار) یا با هم انجام می‌شن یا هیچ‌کدوم
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                UPDATE orders
                SET customer_name = ?, customer_phone = ?, customer_address = ?
                WHERE id = ?
            ");
            $stmt->execute([$customer_name, $customer_phone, $customer_address, $id]);

            $stock_note = set_order_status($pdo, (int) $order['id'], $status);

            $pdo->commit();

            flash_set('success', 'سفارش شماره ' . $order['id'] . ' ذخیره شد.' . $stock_note);
            header('Location: orders.php');
            exit;
        } catch (PDOException $e) {
            // PDOException زیرمجموعه‌ی RuntimeException هست، پس باید اول گرفته بشه
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $error = 'ذخیره‌ی سفارش با خطا مواجه شد.';
        } catch (RuntimeException $e) {
            // پیام‌های خودمون (مثلاً موجودی برای فعال‌کردن دوباره کافی نیست)
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $error = $e->getMessage();
        }
    }

    $order['customer_name'] = $customer_name;
    $order['customer_phone'] = $customer_phone;
    $order['customer_address'] = $customer_address;
    $order['status'] = $status;
}

$statuses = ['در حال بررسی', 'انجام شد', 'لغو شده'];
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ویرایش سفارش - Varto Game</title>
    <link rel="stylesheet" href="../style.css?v=<?= @filemtime(__DIR__ . '/../style.css') ?>">
</head>

<body class="admin-page">

    <?php require 'admin-nav.php'; ?>

    <div class="admin-wrapper">

        <h1>ویرایش سفارش شماره <?= $order['id'] ?></h1>

        <?php if ($error): ?>
            <p class="admin-error"><?= htmlspecialchars($error) ?></p>
        <?php endif; ?>

        <form method="post" class="admin-form">
            <?= csrf_field() ?>

            <label for="customer_name">نام مشتری</label>
            <input type="text" id="customer_name" name="customer_name" value="<?= htmlspecialchars($order['customer_name']) ?>" required>

            <label for="customer_phone">شماره تماس</label>
            <input type="text" id="customer_phone" name="customer_phone" value="<?= htmlspecialchars($order['customer_phone']) ?>" required>

            <label for="customer_address">آدرس</label>
            <textarea id="customer_address" name="customer_address" rows="4" required><?= htmlspecialchars($order['customer_address']) ?></textarea>

            <label for="status">وضعیت سفارش</label>
            <select id="status" name="status">
                <?php foreach ($statuses as $s): ?>
                    <option value="<?= $s ?>" <?= $order['status'] === $s ? 'selected' : '' ?>><?= $s ?></option>
                <?php endforeach; ?>
            </select>

            <button type="submit" class="btn">ذخیره تغییرات</button>
            <a href="orders.php" class="btn admin-cancel-btn">انصراف</a>

        </form>

    </div>

</body>

</html>
