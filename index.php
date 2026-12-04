<?php
// Browse Products: lists shoes from the Product Table, with a basic search.
require 'config.php';

// SS-05 (AC-1): the search text is only ever sent as a bound value, never as
// part of the SQL. It must be a plain string of at most 100 characters.
$search = mb_substr(input_text($_GET, 'q'), 0, 100, 'UTF-8');

if ($search !== '') {
    $stmt = $pdo->prepare(
        'SELECT * FROM products
         WHERE name LIKE ? OR brand LIKE ? OR description LIKE ?
         ORDER BY name'
    );
    $like = '%' . like_escape($search) . '%';   // % and _ in the search are literal
    $stmt->execute([$like, $like, $like]);
} else {
    $stmt = $pdo->query('SELECT * FROM products ORDER BY name');
}
$products = $stmt->fetchAll();

$pageTitle = 'Shop';
require 'includes/header.php';
?>

<h1>Shop shoes</h1>

<form class="search" method="get" action="index.php">
    <input type="text" name="q" placeholder="Search by name, brand or description" maxlength="100" value="<?= e($search) ?>">
    <button type="submit">Search</button>
    <?php if ($search !== ''): ?>
        <a href="index.php">Clear</a>
    <?php endif; ?>
</form>

<?php if (!$products): ?>
    <p>No shoes found<?= $search !== '' ? ' for "' . e($search) . '"' : '' ?>.</p>
<?php endif; ?>

<div class="grid">
<?php foreach ($products as $p): ?>
    <div class="card">
        <?php if ($p['image_url']): ?>
            <img src="<?= e($p['image_url']) ?>" alt="<?= e($p['name']) ?>">
        <?php else: ?>
            <div class="noimg">No image</div>
        <?php endif; ?>
        <h3><?= e($p['name']) ?></h3>
        <p class="muted"><?= e($p['brand']) ?> &middot; <?= e($p['size']) ?></p>
        <p><?= e($p['description']) ?></p>
        <p class="price"><?= money($p['price']) ?></p>
        <?php if ($p['stock'] > 0): ?>
            <form method="post" action="cart.php">
                <input type="hidden" name="action" value="add">
                <input type="hidden" name="product_id" value="<?= (int)$p['id'] ?>">
                <input type="number" name="quantity" value="1" min="1" max="<?= (int)$p['stock'] ?>">
                <button type="submit">Add to cart</button>
            </form>
            <p class="muted small"><?= (int)$p['stock'] ?> in stock</p>
        <?php else: ?>
            <p class="out">Out of stock</p>
        <?php endif; ?>
    </div>
<?php endforeach; ?>
</div>

<?php require 'includes/footer.php'; ?>
