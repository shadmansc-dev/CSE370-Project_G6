<?php
// register.php — passenger self sign-up.
// Staff accounts (management, scheduler, depot) are created in database/cityroute.sql.
// A passenger is a SUBCLASS of app_user, so sign-up inserts into TWO tables:
//   app_user  (username, name, role='passenger', password)
//   passenger (passenger_id = the new user_id, phone, email)
require __DIR__ . '/config/db.php';
require __DIR__ . '/includes/auth.php';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $full_name = trim($_POST['full_name'] ?? '');
    $username  = trim($_POST['username'] ?? '');
    $phone     = trim($_POST['phone'] ?? '');
    $email     = trim($_POST['email'] ?? '');
    $password  = $_POST['password'] ?? '';
    $confirm   = $_POST['confirm'] ?? '';

    // ---- 1. Check the input ----
    if ($full_name === '' || $username === '' || $phone === '') {
        $error = 'Name, username and phone are required.';
    } elseif (!preg_match('/^01[3-9][0-9]{8}$/', $phone)) {
        $error = 'Phone must be an 11-digit Bangladeshi number, e.g. 01711000000.';
    } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Email is not valid.';
    } elseif (strlen($password) < 6) {
        $error = 'Password must be at least 6 characters.';
    } elseif ($password !== $confirm) {
        $error = 'Passwords do not match.';
    } else {
        // ---- 2. Insert into both tables inside ONE transaction ----
        // If the second insert fails, the first is undone (all or nothing).
        $conn->begin_transaction();
        try {
            $hash = password_hash($password, PASSWORD_DEFAULT);

            $stmt = $conn->prepare("INSERT INTO app_user (username, full_name, role, password_hash)
                                    VALUES (?, ?, 'passenger', ?)");
            $stmt->bind_param('sss', $username, $full_name, $hash);
            $stmt->execute();

            $new_id = $conn->insert_id;          // the user_id MySQL just created
            $email_or_null = $email === '' ? null : $email;

            $stmt = $conn->prepare('INSERT INTO passenger (passenger_id, phone, email) VALUES (?, ?, ?)');
            $stmt->bind_param('iss', $new_id, $phone, $email_or_null);
            $stmt->execute();

            $conn->commit();
            header('Location: login.php?registered=1');
            exit;
        } catch (mysqli_sql_exception $ex) {
            $conn->rollback();
            // 1062 = duplicate entry -> the UNIQUE constraint on username or phone
            if ($ex->getCode() == 1062) {
                $error = strpos($ex->getMessage(), 'phone') !== false
                    ? 'This phone number is already registered.'
                    : 'This username is already taken.';
            } else {
                $error = 'Could not create the account. Please try again.';
            }
        }
    }
}

$page_title = 'Passenger sign up';
require __DIR__ . '/includes/header.php';
?>
<h1>Passenger sign up</h1>
<p class="sub">Create your passenger account.</p>

<?php if ($error): ?><div class="callout bad flash"><?= e($error) ?></div><?php endif; ?>

<form method="post" class="form card" style="padding:18px">
  <div class="field"><label>Full name</label><input class="input" name="full_name" required value="<?= e($_POST['full_name'] ?? '') ?>"></div>
  <div class="form-row">
    <div class="field"><label>Username</label><input class="input" name="username" required value="<?= e($_POST['username'] ?? '') ?>"></div>
    <div class="field"><label>Phone</label><input class="input" name="phone" required placeholder="01XXXXXXXXX" value="<?= e($_POST['phone'] ?? '') ?>"></div>
  </div>
  <div class="field"><label>Email <span class="hint">(optional)</span></label><input class="input" type="email" name="email" value="<?= e($_POST['email'] ?? '') ?>"></div>
  <div class="form-row">
    <div class="field"><label>Password</label><input class="input" type="password" name="password" required></div>
    <div class="field"><label>Confirm password</label><input class="input" type="password" name="confirm" required></div>
  </div>
  <button class="btn primary" type="submit">Create account</button>
</form>
<p class="small" style="margin-top:12px">Already have an account? <a href="login.php">Sign in</a></p>
<?php require __DIR__ . '/includes/footer.php'; ?>
