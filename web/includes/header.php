<?php
// includes/header.php
// Top of every page: HTML head + menu. The menu changes with the user's role.
$user = current_user();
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
    <!-- Feature links will be added here in the next steps, per role -->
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
