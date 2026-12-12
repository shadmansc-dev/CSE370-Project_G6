<?php
// includes/header.php — page layout (frontend only).
// Logged in  -> sidebar menu (depends on the role) + top bar + content area.
// Logged out -> two-column login layout.
// Each page sets $page_title before including this file.
$user  = current_user();
$title = $page_title ?? 'CityRoute';
$page  = basename($_SERVER['PHP_SELF']);

// One-time message saved by flash_and_go() (shown once, then removed)
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

// Small line icons for the menu
$icons = [
    'home'  => '<path d="M3 11l9-7 9 7v9a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/>',
    'route' => '<circle cx="6" cy="19" r="2"/><circle cx="18" cy="5" r="2"/><path d="M8 19h8a3 3 0 0 0 0-6H8a3 3 0 0 1 0-6h8"/>',
    'stop'  => '<path d="M12 21s-7-6.2-7-11a7 7 0 0 1 14 0c0 4.8-7 11-7 11z"/><circle cx="12" cy="10" r="2.5"/>',
    'bus'   => '<rect x="4" y="3" width="16" height="15" rx="3"/><path d="M4 11h16M8 18v2M16 18v2"/><circle cx="8" cy="14.5" r="1"/><circle cx="16" cy="14.5" r="1"/>',
    'trip'  => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
    'leave' => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-6 8-6s8 2 8 6"/>',
    'out'   => '<path d="M15 4h4a1 1 0 0 1 1 1v14a1 1 0 0 1-1 1h-4M10 17l5-5-5-5M15 12H3"/>',
];
function icon($svg) {
    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' . $svg . '</svg>';
}

// Menu per role: [file, label, icon, tag]
$menu = [
    'management' => [['routes.php', 'Routes', 'route', 'F1'], ['stops.php', 'Stops', 'stop', 'F1']],
    'depot'      => [['buses.php', 'Buses & maintenance', 'bus', 'F4']],
    'scheduler'  => [['trips.php', 'Trip scheduling', 'trip', 'F7'], ['leave.php', 'Driver leave', 'leave', 'F7']],
    'passenger'  => [],
];
// Pages that belong to a menu item (for highlighting)
$parent = ['route_view.php' => 'routes.php', 'bus_view.php' => 'buses.php', 'trip_view.php' => 'trips.php'];
$active = $parent[$page] ?? $page;
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($title) ?> · CityRoute</title>
  <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<?php if ($user): ?>
<div class="shell" id="shell">
  <aside class="sidebar">
    <div class="brand">
      <div class="brand-mark">CR</div>
      <div><b>CityRoute</b><small>Bus operations</small></div>
    </div>
    <nav class="nav">
      <a href="dashboard.php" class="<?= $active === 'dashboard.php' ? 'active' : '' ?>"><?= icon($icons['home']) ?>Dashboard</a>
      <?php if ($menu[$user['role']]): ?>
        <div class="nav-section"><?= e(ucfirst($user['role'])) ?></div>
        <?php foreach ($menu[$user['role']] as [$file, $label, $ic, $tag]): ?>
          <a href="<?= $file ?>" class="<?= $active === $file ? 'active' : '' ?>"><?= icon($icons[$ic]) ?><?= e($label) ?><span class="tag"><?= $tag ?></span></a>
        <?php endforeach; ?>
      <?php endif; ?>
    </nav>
    <div class="sidebar-foot">
      Signed in as <b style="color:#fff"><?= e($user['username']) ?></b><br>
      <a href="logout.php" style="color:#9FE3E8">Log out</a>
    </div>
  </aside>

  <div class="main">
    <header class="topbar">
      <button class="btn sm menu-btn" type="button" onclick="document.getElementById('shell').classList.toggle('nav-open')">☰</button>
      <span class="crumbs"><?= e($title) ?></span>
      <span class="spacer"></span>
      <span class="userchip">
        <span class="avatar"><?= e(strtoupper(substr($user['full_name'], 0, 1))) ?></span>
        <span class="uname"><?= e($user['full_name']) ?> <span class="role">· <?= e($user['role']) ?></span></span>
      </span>
      <a class="btn sm ghost" href="logout.php" title="Log out"><?= icon($icons['out']) ?></a>
    </header>
    <div class="content">
      <?php if ($flash): ?>
        <div class="callout flash <?= $flash['type'] === 'success' ? 'good' : 'bad' ?>"><?= e($flash['message']) ?></div>
      <?php endif; ?>
<?php else: ?>
<div class="login">
  <div class="login-art">
    <div class="brand" style="padding:0">
      <div class="brand-mark">CR</div>
      <div><b>CityRoute</b><small>Bus operations</small></div>
    </div>
    <div>
      <h1>Run the city's buses from one place.</h1>
      <p>Routes and stops, buses and maintenance, and trip scheduling with conflict checks — for management, depot managers and schedulers.</p>
      <ul>
        <li><?= icon($icons['route']) ?> F1 Routes and stops</li>
        <li><?= icon($icons['bus']) ?> F4 Buses and maintenance</li>
        <li><?= icon($icons['trip']) ?> F7 Trip scheduling</li>
      </ul>
    </div>
    <small style="color:#8FA6BF">CSE370 Database Systems · BRAC University</small>
  </div>
  <div class="login-form">
    <div class="login-card">
      <?php if ($flash): ?>
        <div class="callout flash <?= $flash['type'] === 'success' ? 'good' : 'bad' ?>"><?= e($flash['message']) ?></div>
      <?php endif; ?>
<?php endif; ?>
