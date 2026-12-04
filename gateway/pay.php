<?php
// ===================== DUMMY PAYMENT GATEWAY =====================
// Pretends to be an external payment provider. No real money moves and
// card numbers are never stored (only the last 4 digits).
//
// Flow from the diagram:
//   Order --(Payment Request)--> Payment Gateway --(Payment Confirmation)--> Order
//
// Test cards:
//   any 16-digit number           -> approved  (e.g. 4242 4242 4242 4242)
//   a number ending in 0000       -> declined  (e.g. 4000 0000 0000 0000)
require '../config.php';
require_login();

$orderId = (int)($_GET['order_id'] ?? 0);

// Load the order being paid for. It must belong to this user and not be paid yet.
$stmt = $pdo->prepare('SELECT * FROM orders WHERE id = ? AND user_id = ?');
$stmt->execute([$orderId, current_user()['id']]);
$order = $stmt->fetch();

if (!$order || $order['status'] === 'paid') {
    flash('That order cannot be paid.');
    header('Location: ../my_orders.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // SS-05: only plain strings are accepted (an array would crash trim/strlen)
    $cardName = input_text($_POST, 'card_name');
    $cardNum  = preg_replace('/\D/', '', input_text($_POST, 'card_number'));
    $expiry   = input_text($_POST, 'expiry');
    $cvv      = input_text($_POST, 'cvv');

    // Basic validation, like a real gateway would do
    if ($cardName === '' || too_long($cardName, 100) || strlen($cardNum) !== 16) {
        $error = 'Enter the name on the card and a 16-digit card number.';
    } elseif (!preg_match('/^(0[1-9]|1[0-2])\/(\d{2})$/', $expiry, $m)
        || mktime(0, 0, 0, (int)$m[1] + 1, 1, 2000 + (int)$m[2]) <= time()) {
        $error = 'Enter a valid expiry date in MM/YY format that is not in the past.';
    } elseif (!preg_match('/^\d{3}$/', $cvv)) {
        $error = 'CVV must be 3 digits.';
    } else {
        // "Process" the payment
        $approved = substr($cardNum, -4) !== '0000';
        $status   = $approved ? 'approved' : 'declined';
        $ref      = 'TXN-' . strtoupper(bin2hex(random_bytes(6)));

        $stmt = $pdo->prepare(
            'INSERT INTO payments (order_id, transaction_ref, amount, card_last4, status) VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([$orderId, $ref, $order['total'], substr($cardNum, -4), $status]);

        if ($approved) {
            // Payment Confirmation: send the customer back to the shop with the transaction reference
            header('Location: ../order_complete.php?ref=' . urlencode($ref));
            exit;
        }
        $error = 'Payment declined by the bank (test card). Please try another card.';
    }
}

$pageTitle = 'Secure payment';
require '../includes/header.php';
?>

<div class="gateway">
    <h1>DummyPay secure checkout</h1>
    <p class="muted">Simulated payment gateway. No real payment is taken.</p>
    <p>Paying <strong><?= money($order['total']) ?></strong> to Shoes4You for order #<?= (int)$order['id'] ?></p>

    <?php if ($error): ?>
        <div class="error"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="post">
        <label>Name on card <input type="text" name="card_name" required></label>
        <label>Card number <input type="text" name="card_number" placeholder="4242 4242 4242 4242" required></label>
        <div class="row">
            <label>Expiry (MM/YY) <input type="text" name="expiry" placeholder="12/29" required></label>
            <label>CVV <input type="text" name="cvv" placeholder="123" required></label>
        </div>
        <button type="submit">Pay <?= money($order['total']) ?></button>
    </form>
    <p class="muted small">Test cards: 4242 4242 4242 4242 is approved. Any number ending in 0000 is declined.</p>
</div>

<?php require '../includes/footer.php'; ?>
