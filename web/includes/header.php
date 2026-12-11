<?php
// includes/header.php
// Top of every page: HTML head + menu. The menu changes with the user's role.
$user = current_user();

// One-time message saved by flash_and_go() (shown once, then removed)
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>CityRoute</title>
  <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<nav>
  <strong>CityRoute</strong>
  <?php if ($user): ?>
    <a href="dashboard.php">Dashboard</a>

    <?php if ($user['role'] === 'management'): ?>
      <a href="routes.php">F1 Routes</a>
      <a href="stops.php">Stops</a>
    <?php elseif ($user['role'] === 'depot'): ?>
      <a href="buses.php">F4/F5 Buses</a>
    <?php elseif ($user['role'] === 'scheduler'): ?>
      <a href="trips.php">F7 Trips</a>
      <a href="leave.php">Driver leave</a>
    <?php endif; ?>

    <span class="right">
      <?= e($user['full_name']) ?> (<?= e($user['role']) ?>)
      <a href="logout.php">Logout</a>
    </span>
  <?php else: ?>
    <span class="right">
      <a href="login.php">Login</a>
      <a href="register.php">Passenger sign up</a>
    </span>
  <?php endif; ?>
</nav>
<main>
<?php if ($flash): ?>
  <p class="<?= e($flash['type']) ?>"><?= e($flash['message']) ?></p>
<?php endif; ?>
