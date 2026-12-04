<?php
// Checkout / Order: turns the cart into a pending order, then sends a
// Payment Request to the (dummy) payment gateway.
require 'config.php';
require_login();

[$items, $total] = cart_items($pdo);

if (!$items) {
    flash('Your cart is empty.');
    header('Location: cart.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Check there is still enough stock for everything
    foreach ($items as $item) {
        if ($item['quantity'] > $item['stock']) {
            flash('Sorry, only ' . $item['stock'] . ' left of ' . $item['name'] . '. Please update your cart.');
            header('Location: cart.php');
            exit;
        }
    }

    // Save the order and its items together
    // SS-06 (AC-2): if any query fails, undo the whole order (no half-saved
    // order) and let the error handler show the generic error page.
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('INSERT INTO orders (user_id, total, status) VALUES (?, ?, ?)');
        $stmt->execute([current_user()['id'], $total, 'pending']);
        $orderId = (int)$pdo->lastInsertId();

        $stmt = $pdo->prepare(
            'INSERT INTO order_items (order_id, product_id, product_name, quantity, unit_price) VALUES (?, ?, ?, ?, ?)'
        );
        foreach ($items as $item) {
            $stmt->execute([$orderId, $item['id'], $item['name'], $item['quantity'], $item['price']]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;   // logged by handle_exception(), user sees a generic message
    }

    // Payment Request: hand the order over to the payment gateway
    header('Location: gateway/pay.php?order_id=' . $orderId);
    exit;
}

$pageTitle = 'Checkout';
require 'includes/header.php';
?>

<h1>Checkout</h1>

<table>
    <tr><th>Shoe</th><th>Price</th><th>Qty</th><th>Subtotal</th></tr>
    <?php foreach ($items as $item): ?>
    <tr>
        <td><?= e($item['name']) ?> <span class="muted">(<?= e($item['size']) ?>)</span></td>
        <td><?= money($item['price']) ?></td>
        <td><?= (int)$item['quantity'] ?></td>
        <td><?= money($item['line_total']) ?></td>
    </tr>
    <?php endforeach; ?>
    <tr class="total"><td colspan="3">Total to pay</td><td><?= money($total) ?></td></tr>
</table>

<p>Ordering as <strong><?= e(current_user()['name']) ?></strong> (<?= e(current_user()['email']) ?>).</p>

<form method="post">
    <button type="submit">Place order and pay</button>
    <a href="cart.php">Back to cart</a>
</form>

<?php require 'includes/footer.php'; ?>
