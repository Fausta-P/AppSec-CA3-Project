<?php
// Admin: list all products, with links to add/edit and a delete button.
require '../config.php';
require_admin();

// Delete (a POST form, so it can't be triggered by just visiting a link)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    $id = (int)($_POST['id'] ?? 0);
    $stmt = $pdo->prepare('DELETE FROM products WHERE id = ?');
    $stmt->execute([$id]);
    unset($_SESSION['cart'][$id]);
    flash('Product deleted.');
    header('Location: products.php');
    exit;
}

$products = $pdo->query('SELECT * FROM products ORDER BY id')->fetchAll();

$pageTitle = 'Manage products';
require '../includes/header.php';
?>

<h1>Manage products</h1>
<p><a class="button" href="product_form.php">+ Add product</a> <a href="index.php">Back to admin panel</a></p>

<table>
    <tr><th>ID</th><th>Name</th><th>Brand</th><th>Size</th><th>Price</th><th>Stock</th><th></th></tr>
    <?php foreach ($products as $p): ?>
    <tr>
        <td><?= (int)$p['id'] ?></td>
        <td><?= e($p['name']) ?></td>
        <td><?= e($p['brand']) ?></td>
        <td><?= e($p['size']) ?></td>
        <td><?= money($p['price']) ?></td>
        <td><?= (int)$p['stock'] ?></td>
        <td class="nowrap">
            <a class="button small" href="product_form.php?id=<?= (int)$p['id'] ?>">Edit</a>
            <form method="post" class="inline" onsubmit="return confirm('Delete this product?');">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                <button type="submit" class="danger small">Delete</button>
            </form>
        </td>
    </tr>
    <?php endforeach; ?>
</table>

<?php require '../includes/footer.php'; ?>
