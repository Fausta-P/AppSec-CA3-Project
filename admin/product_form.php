<?php
// Admin: Add Product and Edit Product share this one form.
// With ?id=5 it edits product 5, without an id it adds a new product.
require '../config.php';
require_admin();

$id = (int)($_GET['id'] ?? 0);
$product = ['name' => '', 'brand' => '', 'description' => '', 'size' => '', 'price' => '', 'stock' => 0, 'image_url' => ''];

if ($id) {
    $stmt = $pdo->prepare('SELECT * FROM products WHERE id = ?');
    $stmt->execute([$id]);
    $product = $stmt->fetch();
    if (!$product) {
        flash('Product not found.');
        header('Location: products.php');
        exit;
    }
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // SS-05: every field must be a plain string; lengths and formats match the products table
    $product = [
        'name'        => input_text($_POST, 'name'),
        'brand'       => input_text($_POST, 'brand'),
        'description' => input_text($_POST, 'description'),
        'size'        => input_text($_POST, 'size'),
        'price'       => input_text($_POST, 'price'),
        'stock'       => input_text($_POST, 'stock'),
        'image_url'   => input_text($_POST, 'image_url'),
    ];

    if ($product['name'] === '' || $product['brand'] === '' || $product['size'] === '') {
        $errors[] = 'Name, brand and size are required.';
    }
    if (too_long($product['name'], 150) || too_long($product['brand'], 100)
        || too_long($product['size'], 20) || too_long($product['description'], 2000)) {
        $errors[] = 'Name max 150, brand max 100, size max 20 and description max 2000 characters.';
    }
    // Price: up to 8 digits and 2 decimals (fits DECIMAL(10,2)), e.g. 79.99
    if (!preg_match('/^\d{1,8}(\.\d{1,2})?$/', $product['price'])) {
        $errors[] = 'Price must be a number of 0 or more with up to 2 decimal places, e.g. 79.99.';
    }
    if (filter_var($product['stock'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 1000000]]) === false) {
        $errors[] = 'Stock must be a whole number from 0 to 1,000,000.';
    }
    // Image URL: empty, a web address (http/https) or a simple path like images/shoe.jpg
    $img = $product['image_url'];
    if ($img !== '' && (too_long($img, 255) || (preg_match('#^https?://#i', $img)
            ? filter_var($img, FILTER_VALIDATE_URL) === false
            : !preg_match('#^[A-Za-z0-9_\-./]+$#', $img)))) {
        $errors[] = 'Image URL must be an http(s) address or a path like images/shoe.jpg (max 255 characters).';
    }

    if (!$errors) {
        $values = [
            $product['name'], $product['brand'], $product['description'], $product['size'],
            $product['price'], (int)$product['stock'], $product['image_url'] !== '' ? $product['image_url'] : null,
        ];

        if ($id) {
            $values[] = $id;
            $stmt = $pdo->prepare(
                'UPDATE products SET name = ?, brand = ?, description = ?, size = ?, price = ?, stock = ?, image_url = ?
                 WHERE id = ?'
            );
            $stmt->execute($values);
            flash('Product updated.');
        } else {
            $stmt = $pdo->prepare(
                'INSERT INTO products (name, brand, description, size, price, stock, image_url) VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute($values);
            flash('Product added.');
        }
        header('Location: products.php');
        exit;
    }
}

$pageTitle = $id ? 'Edit product' : 'Add product';
require '../includes/header.php';
?>

<h1><?= $id ? 'Edit product #' . $id : 'Add product' ?></h1>

<?php foreach ($errors as $err): ?>
    <div class="error"><?= e($err) ?></div>
<?php endforeach; ?>

<form class="box" method="post">
    <label>Name <input type="text" name="name" maxlength="150" value="<?= e($product['name']) ?>" required></label>
    <label>Brand <input type="text" name="brand" maxlength="100" value="<?= e($product['brand']) ?>" required></label>
    <label>Description <textarea name="description" rows="3" maxlength="2000"><?= e($product['description']) ?></textarea></label>
    <div class="row">
        <label>Size <input type="text" name="size" maxlength="20" value="<?= e($product['size']) ?>" placeholder="UK 8" required></label>
        <label>Price (£) <input type="number" name="price" step="0.01" min="0" value="<?= e($product['price']) ?>" required></label>
        <label>Stock <input type="number" name="stock" min="0" max="1000000" value="<?= e($product['stock']) ?>" required></label>
    </div>
    <label>Image URL (optional) <input type="text" name="image_url" maxlength="255" value="<?= e($product['image_url']) ?>" placeholder="images/my-shoe.jpg or https://..."></label>
    <button type="submit"><?= $id ? 'Save changes' : 'Add product' ?></button>
    <a href="products.php">Cancel</a>
</form>

<?php require '../includes/footer.php'; ?>
