<?php
// dashboard.php — the first page after login. Shows what each role can do.
require __DIR__ . '/config/db.php';
require __DIR__ . '/includes/auth.php';
$user = require_login();          // any logged-in role may open this page

// What each role will be able to do (links are added as we build each feature)
$tasks = [
    'management' => ['routes.php' => 'F1 Routes and stops: create routes, put stops in order, set fares',
                     'stops.php'  => 'Add and list bus stops'],
    'scheduler'  => ['trips.php'  => 'F7 Trip scheduling: create trips with conflict checks',
                     'leave.php'  => 'Approve driver leave'],
    'depot'      => ['buses.php'  => 'F4 Buses and maintenance + F5 Fuel: service-due alerts, services, fill-ups'],
    'passenger'  => ['' => 'View your profile (below)'],
];

// Passengers: also show their passenger details (JOIN of the superclass and subclass tables)
$profile = null;
if ($user['role'] === 'passenger') {
    $stmt = $conn->prepare('SELECT u.full_name, u.username, p.phone, p.email
                            FROM app_user u
                            JOIN passenger p ON p.passenger_id = u.user_id
                            WHERE u.user_id = ?');
    $stmt->bind_param('i', $user['user_id']);
    $stmt->execute();
    $profile = $stmt->get_result()->fetch_assoc();
}

require __DIR__ . '/includes/header.php';
?>
<h1>Welcome, <?= e($user['full_name']) ?></h1>
<p>You are logged in as <strong><?= e($user['role']) ?></strong>.</p>

<div class="card">
  <h2>What you can do</h2>
  <ul>
    <?php foreach ($tasks[$user['role']] as $link => $task): ?>
      <li><?= $link ? '<a href="' . e($link) . '">' . e($task) . '</a>' : e($task) ?></li>
    <?php endforeach; ?>
  </ul>
</div>

<?php if ($profile): ?>
<div class="card">
  <h2>My profile</h2>
  <table>
    <tr><th>Name</th><td><?= e($profile['full_name']) ?></td></tr>
    <tr><th>Username</th><td><?= e($profile['username']) ?></td></tr>
    <tr><th>Phone</th><td><?= e($profile['phone']) ?></td></tr>
    <tr><th>Email</th><td><?= e($profile['email'] ?? '—') ?></td></tr>
  </table>
</div>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
