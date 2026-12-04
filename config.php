<?php
// Shoes4You - shared settings and helper functions.
// Every page includes this file first.

// SS-06: generic error handling. Loaded first so every error on every page
// is logged on the server and the user only sees a generic message.
require __DIR__ . '/includes/error_handler.php';

// ---- Database settings (XAMPP/WAMP defaults: user "root", empty password) ----
define('DB_HOST', 'localhost');
define('DB_NAME', 'shoes4you');
define('DB_USER', 'root');
define('DB_PASS', '');

// ---- Security log file (second, independent copy of the security_log table) ----
// Kept OUTSIDE the web root: two folders above this one (e.g. C:\xampp\shoes4you_logs\).
// Change the path if your folder layout is different. The folder is created automatically.
define('SECURITY_LOG_FILE', dirname(__DIR__, 2) . '/shoes4you_logs/security.log');

// ---- Session security settings ----
define('SESSION_IDLE_TIMEOUT',     900);   // log out after 15 minutes of inactivity
define('SESSION_ABSOLUTE_TIMEOUT', 7200);  // log out 2 hours after login, however active
define('SESSION_REGEN_INTERVAL',   600);   // issue a fresh session ID every 10 minutes

ini_set('session.use_strict_mode', '1');   // reject session IDs the server did not create
ini_set('session.use_only_cookies', '1');  // never accept a session ID from the URL
ini_set('session.use_trans_sid', '0');
ini_set('session.gc_maxlifetime', (string)SESSION_ABSOLUTE_TIMEOUT);

$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (int)($_SERVER['SERVER_PORT'] ?? 0) === 443;

session_name('SHOES4YOU_SID');             // own cookie name, avoids clashing with other apps on localhost
session_set_cookie_params([
    'lifetime' => 0,                       // cookie dies when the browser closes
    'path'     => '/',
    'secure'   => $isHttps,                // HTTPS only when the site is served over HTTPS
    'httponly' => true,                    // JavaScript cannot read the cookie
    'samesite' => 'Lax',                   // not sent on cross-site POSTs
]);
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
    // SS-06 (AC-2): the real reason (wrong password, server down, unknown
    // database...) is logged; the user only sees the generic error page.
    handle_exception($e);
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

// ---- SS-05: input handling helpers (injection prevention, ASVS 1.2.4) ----
// Rule used everywhere: user input is NEVER joined into SQL text. Every query
// uses a PDO prepared statement with ? placeholders, and ATTR_EMULATE_PREPARES
// is false, so MySQL receives the SQL and the values separately and a value
// can never change the query. The helpers below add input validation on top.

// Read one text field from $_GET or $_POST.
// Returns '' if the field is missing or is not a plain string (e.g. ?q[]=x),
// removes invisible control characters (newlines and tabs are kept) and
// rejects text that is not valid UTF-8, then trims spaces.
function input_text(array $source, $key)
{
    $value = $source[$key] ?? '';
    if (!is_string($value)) {
        return '';
    }
    $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value);
    return $value === null ? '' : trim($value);   // null = invalid UTF-8
}

// True if the text is longer than the database column allows
function too_long($value, $max)
{
    return mb_strlen($value, 'UTF-8') > $max;
}

// Escape the LIKE wildcards % and _ (and the escape character \) so a search
// for "%" or "_" matches those characters literally instead of everything.
function like_escape($value)
{
    return addcslashes($value, '\\%_');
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

// Record a security event. Written to TWO places so one copy survives if the other is lost:
//   1. the security_log table (append-only: triggers block UPDATE and DELETE)
//   2. an append-only file outside the web root (one JSON object per line)
// Event types used: login_success, login_failure, login_locked, logout, session_timeout.
// NEVER pass a password to this function.
function security_log($event, $email = null, $userId = null, $details = null)
{
    global $pdo;

    $ip      = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);   // REMOTE_ADDR only: X-Forwarded-For can be faked
    $agent   = mb_substr(mb_scrub((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 'UTF-8'), 0, 255, 'UTF-8');
    $email   = $email === null   ? null : mb_substr(mb_strtolower(mb_scrub((string)$email, 'UTF-8'), 'UTF-8'), 0, 150, 'UTF-8');
    $details = $details === null ? null : mb_substr(mb_scrub((string)$details, 'UTF-8'), 0, 255, 'UTF-8');

    // Copy 1: database. A logging failure must never break the page, so errors go to the PHP error log.
    try {
        $pdo->prepare(
            'INSERT INTO security_log (event_type, user_id, email, ip, user_agent, details) VALUES (?, ?, ?, ?, ?, ?)'
        )->execute([$event, $userId, $email, $ip, $agent, $details]);
    } catch (Throwable $e) {
        error_log('security_log: database write failed: ' . $e->getMessage());
    }

    // Copy 2: file. json_encode escapes newlines, so input cannot forge extra log lines.
    $dir = dirname(SECURITY_LOG_FILE);
    if (!is_dir($dir)) {
        @mkdir($dir, 0750, true);
    }
    $line = json_encode([
        'time'    => date('c'),
        'event'   => $event,
        'user_id' => $userId,
        'email'   => $email,
        'ip'      => $ip,
        'agent'   => $agent,
        'details' => $details,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) . PHP_EOL;
    if (@file_put_contents(SECURITY_LOG_FILE, $line, FILE_APPEND | LOCK_EX) === false) {
        error_log('security_log: could not write to ' . SECURITY_LOG_FILE);
    }
}

// Completely end the current session (data, server file and browser cookie),
// then start a clean one so a flash message can be shown on the next page.
function end_session($message = null)
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires'  => time() - 42000,
            'path'     => $p['path'],
            'domain'   => $p['domain'],
            'secure'   => $p['secure'],
            'httponly' => $p['httponly'],
            'samesite' => $p['samesite'],
        ]);
    }
    session_destroy();
    session_start();
    session_regenerate_id(true);
    if ($message !== null) {
        flash($message);
    }
}

// Log a user in. Call this from login.php and register.php.
// A new session ID is issued (stops session fixation) and the timers start.
function login_user(array $user)
{
    session_regenerate_id(true);
    $_SESSION['user'] = [
        'id'    => (int)$user['id'],
        'name'  => $user['name'],
        'email' => $user['email'],
        'role'  => $user['role'],
    ];
    $_SESSION['login_time'] = $_SESSION['last_activity'] = $_SESSION['regenerated_at'] = time();
}

// Runs on every request. Logs out idle or too-old sessions and rotates the session ID.
function enforce_session_timeouts()
{
    if (!isset($_SESSION['user'])) {
        return;
    }
    $now = time();

    if (!isset($_SESSION['login_time'], $_SESSION['last_activity'])) {
        end_session('Please log in again.');       // session without timers: not trusted
        return;
    }
    if ($now - $_SESSION['last_activity'] > SESSION_IDLE_TIMEOUT) {
        security_log('session_timeout', $_SESSION['user']['email'], (int)$_SESSION['user']['id'], 'idle timeout');
        end_session('You were logged out after ' . (SESSION_IDLE_TIMEOUT / 60) . ' minutes of inactivity.');
        return;
    }
    if ($now - $_SESSION['login_time'] > SESSION_ABSOLUTE_TIMEOUT) {
        security_log('session_timeout', $_SESSION['user']['email'], (int)$_SESSION['user']['id'], 'absolute timeout');
        end_session('Your session has expired. Please log in again.');
        return;
    }

    $_SESSION['last_activity'] = $now;

    if ($now - ($_SESSION['regenerated_at'] ?? 0) > SESSION_REGEN_INTERVAL) {
        session_regenerate_id(true);
        $_SESSION['regenerated_at'] = $now;
    }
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

// Check the session timeouts on every page load (config.php is included first by every page)
enforce_session_timeouts();
