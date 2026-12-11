<?php
// login.php — one login page for ALL roles (management, scheduler, depot, passenger).
require __DIR__ . '/config/db.php';
require __DIR__ . '/includes/auth.php';

if (current_user()) {               // already logged in
    header('Location: dashboard.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    // 1. Find the user by username (prepared statement = safe from SQL injection)
    $stmt = $conn->prepare('SELECT user_id, username, full_name, role, password_hash
                            FROM app_user WHERE username = ?');
    $stmt->bind_param('s', $username);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();

    // 2. Check the password against the stored bcrypt hash
    if ($row && password_verify($password, $row['password_hash'])) {
        // 3. Remember the user in the session (never store the password)
        session_regenerate_id(true);
        $_SESSION['user'] = [
            'user_id'   => $row['user_id'],
            'username'  => $row['username'],
            'full_name' => $row['full_name'],
            'role'      => $row['role'],
        ];
        header('Location: dashboard.php');
        exit;
    }
    $error = 'Wrong username or password.';
}

require __DIR__ . '/includes/header.php';
?>
<h1>Login</h1>

<?php if ($error): ?><p class="error"><?= e($error) ?></p><?php endif; ?>
<?php if (isset($_GET['registered'])): ?><p class="success">Account created. Please log in.</p><?php endif; ?>

<form method="post" class="card">
  <label>Username <input name="username" required value="<?= e($_POST['username'] ?? '') ?>"></label>
  <label>Password <input type="password" name="password" required></label>
  <button type="submit">Login</button>
</form>
<p>New passenger? <a href="register.php">Create an account</a></p>

<?php require __DIR__ . '/includes/footer.php'; ?>
