<?php
require 'config.php';

// Clear the session (this also empties the cart) and start a fresh one for the message
$_SESSION = [];
session_destroy();
session_start();
flash('You have been logged out.');
header('Location: index.php');
exit;
