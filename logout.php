<?php
require 'config.php';

// Destroys the session data, the server-side session file and the browser cookie
// (this also empties the cart), then starts a fresh session for the message.
end_session('You have been logged out.');
header('Location: index.php');
exit;