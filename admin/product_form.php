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
    $product = [
        'name'        => trim($_POST['name'] ?? ''),
        'brand'       => trim($_POST['brand'] ?? ''),
        'description' => trim($_POST['description'] ?? ''),
        'size'        => trim($_POST['size'] ?? ''),
        'price'       => $_POST['price'] ?? '',
        'stock'       => $_POST['stock'] ?? '',
        'image_url'   => trim($_POST['image_url'] ?? ''),
    ];

    if ($product['name'] === '' || $product['brand'] === '' || $product['size'] === '') {
        $errors[] = 'Name, brand and size are required.';
    }
    if (!is_numeric($product['price']) || $product['price'] < 0) {
        $errors[] = 'Price must be a number of 0 or more.';
    }
    if (filter_var($product['stock'], FILTER_VALIDATE_INT) === false || $product['stock'] < 0) {
        $errors[] = 'Stock must be a whole number of 0 or more.';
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
    <label>Name <input type="text" name="name" value="<?= e($product['name']) ?>" required></label>
    <label>Brand <input type="text" name="brand" value="<?= e($product['brand']) ?>" required></label>
    <label>Description <textarea name="description" rows="3"><?= e($product['description']) ?></textarea></label>
    <div class="row">
        <label>Size <input type="text" name="size" value="<?= e($product['size']) ?>" placeholder="UK 8" required></label>
        <label>Price (£) <input type="number" name="price" step="0.01" min="0" value="<?= e($product['price']) ?>" required></label>
        <label>Stock <input type="number" name="stock" min="0" value="<?= e($product['stock']) ?>" required></label>
    </div>
    <label>Image URL (optional) <input type="text" name="image_url" value="<?= e($product['image_url']) ?>" placeholder="images/my-shoe.jpg or https://..."></label>
    <button type="submit"><?= $id ? 'Save changes' : 'Add product' ?></button>
    <a href="products.php">Cancel</a>
</form>

<?php require '../includes/footer.php'; ?>
