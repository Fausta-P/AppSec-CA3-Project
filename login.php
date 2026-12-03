<?php
// Login System: checks the email and password against the User Table.
// Customers and admins use the same login page; the role decides what they can see.
require 'config.php';

$error = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    $stmt = $pdo->prepare('SELECT * FROM users WHERE email = ?');
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if ($user && password_verify($password, $user['password_hash'])) {
        session_regenerate_id(true); // stops session fixation
        $_SESSION['user'] = [
            'id'    => (int)$user['id'],
            'name'  => $user['name'],
            'email' => $user['email'],
            'role'  => $user['role'],
        ];
        flash('Logged in. Welcome back, ' . $user['name'] . '!');
        header('Location: ' . ($user['role'] === 'admin' ? 'admin/index.php' : 'index.php'));
        exit;
    }
    $error = 'Wrong email or password.';
}

$pageTitle = 'Log in';
require 'includes/header.php';
?>

<h1>Log in</h1>

<?php if ($error): ?>
    <div class="error"><?= e($error) ?></div>
<?php endif; ?>

<form class="box" method="post">
    <label>Email <input type="email" name="email" value="<?= e($email) ?>" required></label>
    <label>Password <input type="password" name="password" required></label>
    <button type="submit">Log in</button>
    <p>New here? <a href="register.php">Create an account</a></p>
</form>

<?php require 'includes/footer.php'; ?>
