<?php
// Shopping cart. Kept in the session as [product_id => quantity],
// so guests can fill a cart and only need to log in at checkout.
require 'config.php';

if (!isset($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $id     = (int)($_POST['product_id'] ?? 0);
    $qty    = max(1, (int)($_POST['quantity'] ?? 1));

    // Make sure the product exists and get its stock
    $stmt = $pdo->prepare('SELECT id, name, stock FROM products WHERE id = ?');
    $stmt->execute([$id]);
    $product = $stmt->fetch();

    if ($action === 'add' && $product) {
        $newQty = ($_SESSION['cart'][$id] ?? 0) + $qty;
        $_SESSION['cart'][$id] = min($newQty, (int)$product['stock']);
        flash($product['name'] . ' added to your cart.');
        header('Location: index.php');
        exit;
    }

    if ($action === 'update' && $product) {
        $_SESSION['cart'][$id] = min($qty, (int)$product['stock']);
        flash('Cart updated.');
    }

    if ($action === 'remove') {
        unset($_SESSION['cart'][$id]);
        flash('Item removed.');
    }

    if ($action === 'clear') {
        $_SESSION['cart'] = [];
        flash('Cart emptied.');
    }

    // Drop any lines that ended up at 0 (e.g. product now out of stock)
    $_SESSION['cart'] = array_filter($_SESSION['cart']);
    header('Location: cart.php');
    exit;
}

[$items, $total] = cart_items($pdo);

$pageTitle = 'Your cart';
require 'includes/header.php';
?>

<h1>Your cart</h1>

<?php if (!$items): ?>
    <p>Your cart is empty. <a href="index.php">Go shopping</a>.</p>
<?php else: ?>
    <table>
        <tr><th>Shoe</th><th>Price</th><th>Quantity</th><th>Subtotal</th><th></th></tr>
        <?php foreach ($items as $item): ?>
        <tr>
            <td><?= e($item['name']) ?> <span class="muted">(<?= e($item['size']) ?>)</span></td>
            <td><?= money($item['price']) ?></td>
            <td>
                <form method="post" class="inline">
                    <input type="hidden" name="action" value="update">
                    <input type="hidden" name="product_id" value="<?= (int)$item['id'] ?>">
                    <input type="number" name="quantity" value="<?= (int)$item['quantity'] ?>" min="1" max="<?= (int)$item['stock'] ?>">
                    <button type="submit">Update</button>
                </form>
            </td>
            <td><?= money($item['line_total']) ?></td>
            <td>
                <form method="post" class="inline">
                    <input type="hidden" name="action" value="remove">
                    <input type="hidden" name="product_id" value="<?= (int)$item['id'] ?>">
                    <button type="submit" class="danger">Remove</button>
                </form>
            </td>
        </tr>
        <?php endforeach; ?>
        <tr class="total"><td colspan="3">Total</td><td colspan="2"><?= money($total) ?></td></tr>
    </table>

    <div class="actions">
        <form method="post" class="inline">
            <input type="hidden" name="action" value="clear">
            <button type="submit" class="secondary">Empty cart</button>
        </form>
        <a class="button" href="checkout.php">Proceed to checkout</a>
    </div>
<?php endif; ?>

<?php require 'includes/footer.php'; ?>
