<?php
// A customer's own order history.
require 'config.php';
require_login();

$stmt = $pdo->prepare('SELECT * FROM orders WHERE user_id = ? ORDER BY created_at DESC, id DESC');
$stmt->execute([current_user()['id']]);
$orders = $stmt->fetchAll();

$itemStmt = $pdo->prepare('SELECT * FROM order_items WHERE order_id = ?');

$pageTitle = 'My orders';
require 'includes/header.php';
?>

<h1>My orders</h1>

<?php if (!$orders): ?>
    <p>You have not placed any orders yet.</p>
<?php endif; ?>

<?php foreach ($orders as $order): ?>
    <?php $itemStmt->execute([$order['id']]); ?>
    <div class="box order">
        <h3>Order #<?= (int)$order['id'] ?>
            <span class="status <?= e($order['status']) ?>"><?= e($order['status']) ?></span></h3>
        <p class="muted"><?= e($order['created_at']) ?></p>
        <ul>
            <?php foreach ($itemStmt->fetchAll() as $item): ?>
                <li><?= (int)$item['quantity'] ?> x <?= e($item['product_name']) ?> @ <?= money($item['unit_price']) ?></li>
            <?php endforeach; ?>
        </ul>
        <p><strong>Total: <?= money($order['total']) ?></strong></p>
        <?php if ($order['status'] === 'pending'): ?>
            <a class="button" href="gateway/pay.php?order_id=<?= (int)$order['id'] ?>">Pay now</a>
        <?php endif; ?>
    </div>
<?php endforeach; ?>

<?php require 'includes/footer.php'; ?>
