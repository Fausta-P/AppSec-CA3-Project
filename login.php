<?php
// Login System: checks the email and password against the User Table.
// Customers and admins use the same login page; the role decides what they can see.
//
// Brute-force protection: after MAX_ATTEMPTS failed logins for the same email
// from the same IP address, login is blocked for LOCKOUT_SECONDS.
require 'config.php';

define('MAX_ATTEMPTS', 3);        // failed attempts allowed
define('LOCKOUT_SECONDS', 60);   // how long the lockout lasts
define('ATTEMPT_WINDOW', 900);    // failures older than this are forgotten

$error = '';
$email = '';
$ip    = $_SERVER['REMOTE_ADDR'] ?? '';

// SS-05 (AC-2): validate the login fields before they reach the database.
// The email must be a plain string, a valid email address and fit the column
// (150 chars), so SQL such as  admin'--  or  ' OR '1'='1  is rejected here.
// Even if it got through, the queries below are prepared statements: the
// email is only compared as a value and the password is only checked with
// password_verify(), so SQL in either field can never bypass the login.
$formOk = true;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = input_text($_POST, 'email');
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';

    if ($password === '' || too_long($email, 150) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error  = 'Wrong email or password.';
        $formOk = false;
        security_log('login_failure', $email, null, 'invalid input');
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $formOk) {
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
            security_log('login_locked', $email, null, 'attempt while locked out');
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

            login_user($user);   // new session ID + starts the timeout timers
            security_log('login_success', $user['email'], (int)$user['id']);
            flash('Logged in. Welcome back, ' . $user['name'] . '!');
            header('Location: ' . ($user['role'] === 'admin' ? 'admin/index.php' : 'index.php'));
            exit;
        }

        // Failure: record it (unknown emails are recorded too, so the lockout
        // doesn't reveal which emails have accounts)
        $pdo->prepare('INSERT INTO login_attempts (email, ip) VALUES (?, ?)')->execute([$key, $ip]);
        $left = MAX_ATTEMPTS - ($attempts + 1);

        // Security log (the real reason is kept here only; the user always sees the same generic message)
        $uid = $user ? (int)$user['id'] : null;
        security_log('login_failure', $email, $uid, $user ? 'wrong password' : 'unknown email');
        if ($left <= 0) {
            security_log('login_locked', $email, $uid, 'lockout started after ' . MAX_ATTEMPTS . ' failed attempts');
        }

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
    <label>Email <input type="email" name="email" maxlength="150" value="<?= e($email) ?>" required></label>
    <label>Password <input type="password" name="password" required></label>
    <button type="submit">Log in</button>
    <p>New here? <a href="register.php">Create an account</a></p>
</form>

<?php require 'includes/footer.php'; ?>