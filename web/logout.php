<?php
// logout.php — forget the logged-in user and go back to login.
require __DIR__ . '/includes/auth.php';

$_SESSION = [];
session_destroy();
header('Location: login.php');
exit;
