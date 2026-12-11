<?php
// includes/auth.php
// Session helpers: who is logged in, and is this user allowed on this page?

session_start();

// Returns the logged-in user (array) or null.
function current_user() {
    return $_SESSION['user'] ?? null;
}

// Put this at the top of a page. If nobody is logged in -> go to login.
// If $roles is given, only those roles may open the page.
// Example: require_login(['scheduler']);
function require_login($roles = []) {
    $user = current_user();
    if ($user === null) {
        header('Location: login.php');
        exit;
    }
    if (!empty($roles) && !in_array($user['role'], $roles)) {
        http_response_code(403);
        exit('Access denied: this page is not for your role.');
    }
    return $user;
}

// Escape text before printing it in HTML (stops XSS).
function e($text) {
    return htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8');
}
