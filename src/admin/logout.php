<?php
require_once __DIR__ . '/../session-start.php';

unset($_SESSION['is_admin'], $_SESSION['admin_id'], $_SESSION['admin_username'], $_SESSION['admin_role'], $_SESSION['admin_checked_at']);

header('Location: login.php');
exit;
