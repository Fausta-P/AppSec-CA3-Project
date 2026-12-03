<?php
// Customer registration: adds a new row to the User Table.
require 'config.php';

$errors = [];
$name = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name     = trim($_POST['name'] ?? '');
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['confirm'] ?? '';

    if ($name === '') {
        $errors[] = 'Please enter your name.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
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

        session_regenerate_id(true);
        $_SESSION['user'] = [
            'id'    => (int)$pdo->lastInsertId(),
            'name'  => $name,
            'email' => $email,
            'role'  => 'customer',
        ];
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
    <label>Name <input type="text" name="name" value="<?= e($name) ?>" required></label>
    <label>Email <input type="email" name="email" value="<?= e($email) ?>" required></label>
    <label>Password <input type="password" name="password" required minlength="6"></label>
    <label>Confirm password <input type="password" name="confirm" required></label>
    <button type="submit">Register</button>
    <p>Already have an account? <a href="login.php">Log in</a></p>
</form>

<?php require 'includes/footer.php'; ?>
