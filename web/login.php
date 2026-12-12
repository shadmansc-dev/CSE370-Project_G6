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

$page_title = 'Sign in';
require __DIR__ . '/includes/header.php';
?>
<h1>Sign in</h1>
<p class="sub">Use your CityRoute account.</p>

<?php if ($error): ?><div class="callout bad flash"><?= e($error) ?></div><?php endif; ?>
<?php if (isset($_GET['registered'])): ?><div class="callout good flash">Account created. Please sign in.</div><?php endif; ?>

<form method="post" class="form card" style="padding:18px">
  <div class="field"><label for="u">Username</label>
    <input class="input" id="u" name="username" required value="<?= e($_POST['username'] ?? '') ?>"></div>
  <div class="field"><label for="p">Password</label>
    <input class="input" id="p" type="password" name="password" required></div>
  <button class="btn primary" type="submit">Sign in</button>
</form>
<p class="small" style="margin-top:12px">New passenger? <a href="register.php">Create an account</a></p>

<table class="demo-table">
  <tr><td colspan="2" class="muted">Demo accounts</td></tr>
  <tr><td>Management</td><td class="mono">admin</td></tr>
  <tr><td>Scheduler</td><td class="mono">scheduler</td></tr>
  <tr><td>Depot manager</td><td class="mono">depot1 · depot2</td></tr>
  <tr><td>Passenger</td><td class="mono">tanvir</td></tr>
</table>
<?php require __DIR__ . '/includes/footer.php'; ?>
