<?php
// Admin: transaction history. Every order, who placed it, what was in it,
// and the payment attempts recorded by the gateway.
require '../config.php';
require_admin();

$userId = (int)($_GET['user_id'] ?? 0);

$sql = 'SELECT o.*, u.name AS customer_name, u.email AS customer_email
        FROM orders o JOIN users u ON u.id = o.user_id';
$params = [];
if ($userId) {
    $sql .= ' WHERE o.user_id = ?';
    $params[] = $userId;
}
$sql .= ' ORDER BY o.created_at DESC, o.id DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$orders = $stmt->fetchAll();

$itemStmt = $pdo->prepare('SELECT * FROM order_items WHERE order_id = ?');
$payStmt  = $pdo->prepare('SELECT * FROM payments WHERE order_id = ? ORDER BY created_at, id');

$pageTitle = 'Transaction history';
require '../includes/header.php';
?>

<h1>Transaction history</h1>
<p>
    <a href="index.php">Back to admin panel</a>
    <?php if ($userId): ?> &middot; Showing one user's orders. <a href="orders.php">Show all</a><?php endif; ?>
</p>

<?php if (!$orders): ?>
    <p>No orders yet.</p>
<?php else: ?>
<table>
    <tr><th>Order</th><th>Date</th><th>Customer</th><th>Items</th><th>Total</th><th>Status</th><th>Payments</th></tr>
    <?php foreach ($orders as $o): ?>
        <?php
        $itemStmt->execute([$o['id']]);
        $payStmt->execute([$o['id']]);
        ?>
    <tr>
        <td>#<?= (int)$o['id'] ?></td>
        <td><?= e($o['created_at']) ?></td>
        <td><?= e($o['customer_name']) ?><br><span class="muted small"><?= e($o['customer_email']) ?></span></td>
        <td>
            <?php foreach ($itemStmt->fetchAll() as $item): ?>
                <?= (int)$item['quantity'] ?> x <?= e($item['product_name']) ?><br>
            <?php endforeach; ?>
        </td>
        <td><?= money($o['total']) ?></td>
        <td><span class="status <?= e($o['status']) ?>"><?= e($o['status']) ?></span></td>
        <td class="small">
            <?php foreach ($payStmt->fetchAll() as $pay): ?>
                <?= e($pay['transaction_ref']) ?> &middot; card *<?= e($pay['card_last4']) ?> &middot;
                <span class="status <?= e($pay['status']) ?>"><?= e($pay['status']) ?></span><br>
            <?php endforeach; ?>
        </td>
    </tr>
    <?php endforeach; ?>
</table>
<?php endif; ?>

<?php require '../includes/footer.php'; ?>
