<?php
// Receives the Payment Confirmation from the gateway.
// Checks the transaction really exists and was approved, then marks the order as paid.
require 'config.php';
require_login();

// SS-05: the reference must look exactly like one the gateway creates (TXN- + 12 hex)
$ref = input_text($_GET, 'ref');
if (!preg_match('/^TXN-[0-9A-F]{12}$/', $ref)) {
    $ref = '';   // matches no payment, so the user is sent back below
}

$stmt = $pdo->prepare(
    'SELECT p.*, o.user_id, o.status AS order_status, o.total
     FROM payments p JOIN orders o ON o.id = p.order_id
     WHERE p.transaction_ref = ? AND o.user_id = ? AND p.status = ?'
);
$stmt->execute([$ref, current_user()['id'], 'approved']);
$payment = $stmt->fetch();

if (!$payment) {
    flash('Payment could not be confirmed.');
    header('Location: my_orders.php');
    exit;
}

$orderId = (int)$payment['order_id'];

// Only do this once (refreshing the page should not take stock twice)
if ($payment['order_status'] !== 'paid') {
    // SS-06 (AC-2): all-or-nothing. If a query fails, nothing is changed
    // (order stays unpaid, stock untouched) and the generic error page is shown.
    $pdo->beginTransaction();
    try {
        $pdo->prepare('UPDATE orders SET status = ? WHERE id = ?')->execute(['paid', $orderId]);

        $items = $pdo->prepare('SELECT product_id, quantity FROM order_items WHERE order_id = ?');
        $items->execute([$orderId]);
        $reduce = $pdo->prepare('UPDATE products SET stock = GREATEST(stock - ?, 0) WHERE id = ?');
        foreach ($items->fetchAll() as $item) {
            if ($item['product_id']) {
                $reduce->execute([$item['quantity'], $item['product_id']]);
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;   // logged by handle_exception(), user sees a generic message
    }

    $_SESSION['cart'] = [];
}

$pageTitle = 'Order confirmed';
require 'includes/header.php';
?>

<div class="box">
    <h1>Thank you, payment received!</h1>
    <p>Order number: <strong>#<?= $orderId ?></strong></p>
    <p>Amount paid: <strong><?= money($payment['amount']) ?></strong> (card ending <?= e($payment['card_last4']) ?>)</p>
    <p>Transaction reference: <strong><?= e($payment['transaction_ref']) ?></strong></p>
    <p><a href="my_orders.php">View my orders</a> or <a href="index.php">keep shopping</a>.</p>
</div>

<?php require 'includes/footer.php'; ?>
