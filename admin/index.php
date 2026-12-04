<?php
// Admin panel home. Only admins can open anything in the admin/ folder.
require '../config.php';
require_admin();

$productCount = $pdo->query('SELECT COUNT(*) FROM products')->fetchColumn();
$userCount    = $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
$orderCount   = $pdo->query("SELECT COUNT(*) FROM orders WHERE status = 'paid'")->fetchColumn();
$revenue      = $pdo->query("SELECT COALESCE(SUM(total), 0) FROM orders WHERE status = 'paid'")->fetchColumn();

$pageTitle = 'Admin panel';
require '../includes/header.php';
?>

<h1>Admin panel</h1>

<div class="stats">
    <div class="box"><span class="big"><?= (int)$productCount ?></span> products</div>
    <div class="box"><span class="big"><?= (int)$userCount ?></span> users</div>
    <div class="box"><span class="big"><?= (int)$orderCount ?></span> paid orders</div>
    <div class="box"><span class="big"><?= money($revenue) ?></span> revenue</div>
</div>

<ul class="adminlinks">
    <li><a class="button" href="products.php">Manage products</a> add, edit and remove shoes</li>
    <li><a class="button" href="users.php">View users</a> customer and admin accounts</li>
    <li><a class="button" href="orders.php">Transaction history</a> all orders and payments</li>
    <li><a class="button" href="security_log.php">Security log</a> logins, failures and lockouts</li>
</ul>

<?php require '../includes/footer.php'; ?>
