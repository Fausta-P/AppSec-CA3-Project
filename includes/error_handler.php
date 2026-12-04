<?php
// SS-06: secure, generic error handling (ASVS 16.5.1).
// config.php includes this file FIRST, so it covers every page.
//
// Rule: the user only ever sees a short generic message and a reference code.
// The full technical details (exception, SQL error, file, line, stack trace)
// are written to a log file on the server, never to the browser.

// 1. Never print PHP errors to the browser; log them instead.
//    (XAMPP's php.ini has display_errors=On by default, so we switch it off here.)
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
ini_set('html_errors', '0');
ini_set('log_errors', '1');
ini_set('zend.exception_ignore_args', '1');   // keep function arguments (e.g. passwords) out of stack traces
error_reporting(E_ALL);                        // still notice every problem, so it can be logged

// Log file outside the public pages (logs/.htaccess blocks web access to it).
// If the folder is missing or not writable, PHP's default error log is used.
$logDir = dirname(__DIR__) . '/logs';
if (is_dir($logDir) && is_writable($logDir)) {
    ini_set('error_log', $logDir . '/php-errors.log');
}
unset($logDir);

header_remove('X-Powered-By');   // don't advertise the PHP version

// Buffer the page, so that if an error happens halfway through, the half-built
// page (which may contain technical output) can be thrown away.
ob_start();

// Write the full details to the server log with a short random reference code
// and return the code, so the user can quote it without seeing any details.
function log_error_details($details)
{
    $ref = strtoupper(bin2hex(random_bytes(4)));
    $request = ($_SERVER['REQUEST_METHOD'] ?? 'CLI') . ' ' . ($_SERVER['REQUEST_URI'] ?? '');
    error_log('[ref ' . $ref . '] ' . str_replace(["\r", "\n"], ' ', $request) . "\n" . $details);
    return $ref;
}

// Throw away any half-built page and show one generic error page, then stop.
// Contains no technical information and does not touch the database.
function show_error_page($status = 500, $ref = null)
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    $messages = [
        400 => 'Sorry, we could not process that request.',
        404 => 'Sorry, the page you are looking for could not be found.',
        500 => 'Sorry, something went wrong on our side. Please try again later.',
    ];
    if (!isset($messages[$status])) {
        $status = 500;
    }
    if (!headers_sent()) {
        header_remove('Location');            // cancel any redirect that was about to happen
        http_response_code($status);
        header('Content-Type: text/html; charset=UTF-8');
        header('Cache-Control: no-store');
    }
    $home = function_exists('url') ? url('index.php') : '/';
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">'
       . '<meta name="viewport" content="width=device-width, initial-scale=1">'
       . '<title>Error | Shoes4You</title>'
       . '<style>body{font-family:Arial,sans-serif;background:#f5f5f5;color:#222;margin:0}'
       . '.box{max-width:520px;margin:80px auto;background:#fff;padding:30px;border-radius:8px;text-align:center}'
       . 'a{color:#c0392b}.muted{color:#777;font-size:14px}</style></head><body><div class="box">'
       . '<h1>Something went wrong</h1>'
       . '<p>' . $messages[$status] . '</p>';
    if ($ref !== null) {
        echo '<p class="muted">If you contact us about this, please quote reference <strong>'
           . htmlspecialchars($ref, ENT_QUOTES, 'UTF-8') . '</strong>.</p>';
    }
    echo '<p><a href="' . htmlspecialchars($home, ENT_QUOTES, 'UTF-8') . '">Back to the shop</a></p>'
       . '</div></body></html>';
    exit;
}

// 2. Exception handler: any exception nobody caught (including every
//    PDOException from the database) ends up here.
function handle_exception(Throwable $e)
{
    global $pdo;
    // Undo a half-finished database transaction so no partial order is saved
    if (isset($pdo) && $pdo instanceof PDO) {
        try {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
        } catch (Throwable $ignored) {
        }
    }
    $ref = log_error_details(
        get_class($e) . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine()
        . "\n" . $e->getTraceAsString()
    );
    show_error_page(500, $ref);
}
set_exception_handler('handle_exception');

// 3. Error handler: PHP warnings and notices (e.g. "Undefined array key",
//    "Array to string conversion") are turned into exceptions, so the request
//    stops safely (fails closed) and goes through the handler above instead
//    of carrying on with bad data. Deprecation notices are only logged.
function handle_php_error($severity, $message, $file, $line)
{
    if (!(error_reporting() & $severity)) {
        return false;                         // error was silenced with @
    }
    if ($severity & (E_DEPRECATED | E_USER_DEPRECATED)) {
        log_error_details("Deprecated: $message in $file:$line");
        return true;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
}
set_error_handler('handle_php_error');

// 4. Shutdown handler: fatal errors (out of memory, time limit, calling a
//    missing function...) can't be caught by the handlers above, but this
//    runs at the very end of every request and still shows the generic page.
function handle_shutdown()
{
    $err = error_get_last();
    $fatal = E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR | E_USER_ERROR | E_RECOVERABLE_ERROR;
    if ($err !== null && ($err['type'] & $fatal)) {
        $ref = log_error_details('Fatal error: ' . $err['message'] . ' in ' . $err['file'] . ':' . $err['line']);
        show_error_page(500, $ref);
    }
}
register_shutdown_function('handle_shutdown');
