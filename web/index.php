<?php
// index.php — opening http://localhost/cityroute/ sends you to the right page.
require __DIR__ . '/includes/auth.php';
header('Location: ' . (current_user() ? 'dashboard.php' : 'login.php'));
exit;
