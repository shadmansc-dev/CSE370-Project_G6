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

// ---------- Helpers used by the features (F1, F4, F7) ----------

// Save a one-time message, then send the browser to another page.
// The message is shown once by header.php. (Pattern: POST -> redirect -> GET,
// so pressing F5 does not submit the form again.)
function flash_and_go($type, $message, $url) {
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
    header('Location: ' . $url);
    exit;
}

// Turn a database error into a short message for the user.
// Our triggers send errors like "BUS_BUSY: this bus already has a trip at that time";
// we show only the part after the colon.
function db_error_text(mysqli_sql_exception $ex) {
    $msg = $ex->getMessage();
    if ($ex->getCode() == 1644) {                       // 1644 = SIGNAL from a trigger
        $parts = explode(': ', $msg, 2);
        return ucfirst($parts[1] ?? $msg) . '.';
    }
    if ($ex->getCode() == 1062) {                       // 1062 = UNIQUE constraint
        return 'This value already exists (duplicate).';
    }
    if ($ex->getCode() == 1451) {                       // 1451 = row is still used by a foreign key
        return 'It is still used by other records, so it cannot be deleted.';
    }
    if ($ex->getCode() == 4025) {                       // 4025 = CHECK constraint failed
        return 'A value is not allowed (check constraint).';
    }
    return 'Database error: ' . $msg;
}
