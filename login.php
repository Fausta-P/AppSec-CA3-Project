<?php
// Login System: checks the email and password against the User Table.
// Customers and admins use the same login page; the role decides what they can see.
//
// Brute-force protection: after MAX_ATTEMPTS failed logins for the same email
// from the same IP address, login is blocked for LOCKOUT_SECONDS.
require 'config.php';

define('MAX_ATTEMPTS', 3);        // failed attempts allowed
define('LOCKOUT_SECONDS', 60);   // how long the lockout lasts (5 minutes)
define('ATTEMPT_WINDOW', 900);    // failures older than this (15 min) are forgotten

$error = '';
$email = '';
$ip    = $_SERVER['REMOTE_ADDR'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $key      = strtolower($email);

    // How many recent failures for this email + IP, and when was the last one?
    // (Time is calculated by MySQL itself so PHP/MySQL timezones can't disagree.)
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) AS attempts,
                UNIX_TIMESTAMP(MAX(attempted_at)) AS last_try,
                UNIX_TIMESTAMP() AS now_ts
         FROM login_attempts
         WHERE email = ? AND ip = ? AND attempted_at > NOW() - INTERVAL ? SECOND'
    );
    $stmt->execute([$key, $ip, ATTEMPT_WINDOW]);
    $info     = $stmt->fetch();
    $attempts = (int)$info['attempts'];
    $locked   = false;

    if ($attempts >= MAX_ATTEMPTS) {
        $remaining = (int)$info['last_try'] + LOCKOUT_SECONDS - (int)$info['now_ts'];
        if ($remaining > 0) {
            $locked = true;
            $error  = sprintf(
                'Too many failed attempts. Please try again in %d:%02d.',
                intdiv($remaining, 60),
                $remaining % 60
            );
        } else {
            // Lockout has expired: start fresh
            $pdo->prepare('DELETE FROM login_attempts WHERE email = ? AND ip = ?')->execute([$key, $ip]);
            $attempts = 0;
        }
    }

    if (!$locked) {
        $stmt = $pdo->prepare('SELECT * FROM users WHERE email = ?');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password_hash'])) {
            // Success: clear the failure count
            $pdo->prepare('DELETE FROM login_attempts WHERE email = ? AND ip = ?')->execute([$key, $ip]);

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

        // Failure: record it (unknown emails are recorded too, so the lockout
        // doesn't reveal which emails have accounts)
        $pdo->prepare('INSERT INTO login_attempts (email, ip) VALUES (?, ?)')->execute([$key, $ip]);
        $left = MAX_ATTEMPTS - ($attempts + 1);

        if ($left <= 0) {
            $error = 'Too many failed attempts. Please try again in ' . (LOCKOUT_SECONDS / 60) . ' minutes.';
        } else {
            $error = 'Wrong email or password. ' . $left . ' attempt' . ($left === 1 ? '' : 's') . ' left.';
        }
    }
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