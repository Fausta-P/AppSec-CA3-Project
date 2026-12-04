<?php
// Shared page header. Set $pageTitle before including this file.
$pageTitle = $pageTitle ?? 'Shoes4You';
$msg = flash();
?>
<?php if (is_logged_in()): ?>
<meta http-equiv="refresh" content="<?= SESSION_IDLE_TIMEOUT + 5 ?>;url=<?= e(url('login.php')) ?>">
<?php endif; ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> | Shoes4You</title>
    <link rel="stylesheet" href="<?= url('style.css') ?>">
</head>
<body>
<header class="topbar">
    <a class="logo" href="<?= url('index.php') ?>">Shoes4You</a>
    <nav>
        <a href="<?= url('index.php') ?>">Shop</a>
        <a href="<?= url('cart.php') ?>">Cart (<?= cart_count() ?>)</a>
        <?php if (is_logged_in()): ?>
            <a href="<?= url('my_orders.php') ?>">My orders</a>
            <?php if (is_admin()): ?>
                <a href="<?= url('admin/index.php') ?>">Admin panel</a>
            <?php endif; ?>
            <span class="hello">Hi, <?= e(current_user()['name']) ?></span>
            <a href="<?= url('logout.php') ?>">Log out</a>
        <?php else: ?>
            <a href="<?= url('login.php') ?>">Log in</a>
            <a href="<?= url('register.php') ?>">Register</a>
        <?php endif; ?>
    </nav>
</header>
<main class="container">
<?php if ($msg): ?>
    <div class="flash"><?= e($msg) ?></div>
<?php endif; ?>
