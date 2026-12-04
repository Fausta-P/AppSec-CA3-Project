<?php
// Shoes4You - shared settings and helper functions.
// Every page includes this file first.

// ---- Database settings (XAMPP/WAMP defaults: user "root", empty password) ----
define('DB_HOST', 'localhost');
define('DB_NAME', 'shoes4you');
define('DB_USER', 'root');
define('DB_PASS', '');

session_start();

// One shared PDO connection
try {
    $pdo = new PDO(
        'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
} catch (PDOException $e) {
    die('Database connection failed. Check the settings in config.php and that you imported schema.sql.');
}

// Escape text before printing it into HTML (prevents XSS)
function e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// Format a number as a price
function money($amount)
{
    return '£' . number_format((float)$amount, 2);
}

function current_user()
{
    return $_SESSION['user'] ?? null;
}

function is_logged_in()
{
    return isset($_SESSION['user']);
}

// SS-04: the role is read from the database on every request, not trusted from
// the session. If an admin is demoted (or the account is deleted) in the users
// table, they lose admin access on their very next request, without logging out.
function is_admin()
{
    global $pdo;
    if (!is_logged_in()) {
        return false;
    }
    $stmt = $pdo->prepare('SELECT role FROM users WHERE id = ?');
    $stmt->execute([$_SESSION['user']['id']]);
    $role = $stmt->fetchColumn();   // false if the account no longer exists

    $_SESSION['user']['role'] = $role ?: 'customer';   // keep the session copy in step
    return $role === 'admin';
}

// Send users who are not logged in to the login page
function require_login()
{
    if (!is_logged_in()) {
        flash('Please log in first.');
        header('Location: ' . url('login.php'));
        exit;
    }
}

// SS-04: Only admins may continue. Call this at the very top of every admin
// script, BEFORE any GET or POST action is handled, so it protects both
// viewing admin pages and performing admin actions (add/edit/delete).
//   - Guests (not logged in) are sent to the login page.
//   - Logged-in users without the admin role get HTTP 403 Forbidden and
//     the script stops (exit), so nothing below it ever runs.
function require_admin()
{
    if (!is_logged_in()) {
        flash('Please log in first.');
        header('Location: ' . url('login.php'));
        exit;
    }
    if (!is_admin()) {
        http_response_code(403);
        $pageTitle = 'Access denied';
        require __DIR__ . '/includes/header.php';
        echo '<h1>403 - Access denied</h1>';
        echo '<p>You do not have permission to view this page or perform this action.</p>';
        echo '<p><a href="' . e(url('index.php')) . '">Back to the shop</a></p>';
        require __DIR__ . '/includes/footer.php';
        exit;
    }
}

// One-time message shown at the top of the next page
function flash($message = null)
{
    if ($message !== null) {
        $_SESSION['flash'] = $message;
        return null;
    }
    $msg = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $msg;
}

// Build a link that works from both the main folder and the admin/ and gateway/ subfolders
function url($path)
{
    $base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
    $sub = basename($base);
    if ($sub === 'admin' || $sub === 'gateway') {
        $base = rtrim(dirname($base), '/');
    }
    return $base . '/' . $path;
}

// Cart is stored in the session as [product_id => quantity]
function cart_count()
{
    return array_sum($_SESSION['cart'] ?? []);
}

// Look up the products in the cart. Returns [items, total].
function cart_items($pdo)
{
    $cart = $_SESSION['cart'] ?? [];
    if (!$cart) {
        return [[], 0];
    }
    $ids = array_keys($cart);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("SELECT * FROM products WHERE id IN ($placeholders)");
    $stmt->execute($ids);

    $items = [];
    $total = 0;
    foreach ($stmt->fetchAll() as $p) {
        $qty = $cart[$p['id']];
        $p['quantity'] = $qty;
        $p['line_total'] = $qty * $p['price'];
        $total += $p['line_total'];
        $items[] = $p;
    }
    return [$items, $total];
}
