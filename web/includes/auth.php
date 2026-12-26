<?php


session_start();


function current_user() {
    return $_SESSION['user'] ?? null;
}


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


function e($text) {
    return htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8');
}


function flash_and_go($type, $message, $url) {
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
    header('Location: ' . $url);
    exit;
}


function db_error_text(mysqli_sql_exception $ex) {
    $msg = $ex->getMessage();
    if ($ex->getCode() == 1644) {                       
        $parts = explode(': ', $msg, 2);
        return ucfirst($parts[1] ?? $msg) . '.';
    }
    if ($ex->getCode() == 1062) {                       
        return 'This value already exists (duplicate).';
    }
    if ($ex->getCode() == 1451) {                       
        return 'It is still used by other records, so it cannot be deleted.';
    }
    if ($ex->getCode() == 4025) {                       
        return 'A value is not allowed (check constraint).';
    }
    return 'Database error: ' . $msg;
}
