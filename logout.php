<?php
require 'config.php';

// Log it first: end_session() wipes the user from the session.
if (is_logged_in()) {
    $u = current_user();
    security_log('logout', $u['email'], (int)$u['id']);
}

// Destroys the session data, the server-side session file and the browser cookie
// (this also empties the cart), then starts a fresh session for the message.
end_session('You have been logged out.');
header('Location: index.php');
exit;
