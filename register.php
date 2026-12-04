<?php
// Customer registration: adds a new row to the User Table.
require 'config.php';

$errors = [];
$name = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // SS-05: only plain strings are accepted, and lengths match the users table
    $name     = input_text($_POST, 'name');
    $email    = input_text($_POST, 'email');
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $confirm  = is_string($_POST['confirm'] ?? null) ? $_POST['confirm'] : '';

    if ($name === '' || too_long($name, 100)) {
        $errors[] = 'Please enter your name (up to 100 characters).';
    }
    if (too_long($email, 150) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    }
    if (strlen($password) < 6) {
        $errors[] = 'Password must be at least 6 characters.';
    }
    if ($password !== $confirm) {
        $errors[] = 'Passwords do not match.';
    }

    if (!$errors) {
        $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ?');
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            $errors[] = 'An account with that email already exists.';
        }
    }

    if (!$errors) {
        // New accounts are always customers; admins are created in the database
        $stmt = $pdo->prepare('INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, ?)');
        $stmt->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), 'customer']);

        login_user([
            'id'    => (int)$pdo->lastInsertId(),
            'name'  => $name,
            'email' => $email,
            'role'  => 'customer',
        ]);
        flash('Welcome to Shoes4You, ' . $name . '!');
        header('Location: index.php');
        exit;
    }
}

$pageTitle = 'Register';
require 'includes/header.php';
?>

<h1>Create an account</h1>

<?php foreach ($errors as $err): ?>
    <div class="error"><?= e($err) ?></div>
<?php endforeach; ?>

<form class="box" method="post">
    <label>Name <input type="text" name="name" maxlength="100" value="<?= e($name) ?>" required></label>
    <label>Email <input type="email" name="email" maxlength="150" value="<?= e($email) ?>" required></label>
    <label>Password <input type="password" name="password" required minlength="6"></label>
    <label>Confirm password <input type="password" name="confirm" required></label>
    <button type="submit">Register</button>
    <p>Already have an account? <a href="login.php">Log in</a></p>
</form>

<?php require 'includes/footer.php'; ?>
