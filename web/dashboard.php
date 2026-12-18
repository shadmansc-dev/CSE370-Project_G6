<?php
// dashboard.php — first page after login. Shows a few numbers for the user's role.
require __DIR__ . '/config/db.php';
require __DIR__ . '/includes/auth.php';
$user = require_login();          // any logged-in role may open this page
$me = $user['user_id'];

// Run a query with one integer parameter and return the first column of the first row
function one_number($conn, $sql, $param = null) {
    $stmt = $conn->prepare($sql);
    if ($param !== null) { $stmt->bind_param('i', $param); }
    $stmt->execute();
    return $stmt->get_result()->fetch_row()[0] ?? 0;
}

$kpis = [];      // [label, value, link]
$profile = null;

if ($user['role'] === 'management') {
    $kpis[] = ['Routes', one_number($conn, 'SELECT COUNT(*) FROM route'), 'routes.php'];
    $kpis[] = ['Stops', one_number($conn, 'SELECT COUNT(*) FROM stop'), 'stops.php'];
    $kpis[] = ['Routes locked (have trips)', one_number($conn, 'SELECT COUNT(DISTINCT route_id) FROM trip'), 'routes.php'];
    $kpis[] = ['Open complaints', one_number($conn, "SELECT COUNT(*) FROM complaint WHERE status = 'open'"), 'complaints.php'];
}
if ($user['role'] === 'depot') {
    $kpis[] = ['My depots', one_number($conn, 'SELECT COUNT(*) FROM depot WHERE manager_id = ?', $me), 'buses.php'];
    $kpis[] = ['My buses', one_number($conn, 'SELECT COUNT(*) FROM bus b JOIN depot d ON d.depot_id = b.depot_id WHERE d.manager_id = ?', $me), 'buses.php'];
    $kpis[] = ['In maintenance', one_number($conn, "SELECT COUNT(*) FROM bus b JOIN depot d ON d.depot_id = b.depot_id WHERE d.manager_id = ? AND b.status = 'maintenance'", $me), 'buses.php'];
}
if ($user['role'] === 'scheduler') {
    $kpis[] = ['Upcoming trips', one_number($conn, "SELECT COUNT(*) FROM trip WHERE status = 'scheduled' AND sched_start >= NOW()"), 'trips.php'];
    $kpis[] = ['Drivers on leave today', one_number($conn, 'SELECT COUNT(*) FROM driver_leave WHERE CURDATE() BETWEEN from_date AND to_date'), 'leave.php'];
    $kpis[] = ['Expired licences', one_number($conn, 'SELECT COUNT(*) FROM driver WHERE licence_expiry < CURDATE()'), 'leave.php'];
}
if ($user['role'] === 'passenger') {
    $kpis[] = ['My complaints', one_number($conn, 'SELECT COUNT(*) FROM complaint WHERE passenger_id = ?', $me), 'my_complaints.php'];
    // JOIN of the superclass (app_user) and subclass (passenger) tables
    $stmt = $conn->prepare('SELECT u.full_name, u.username, p.phone, p.email
                            FROM app_user u
                            JOIN passenger p ON p.passenger_id = u.user_id
                            WHERE u.user_id = ?');
    $stmt->bind_param('i', $me);
    $stmt->execute();
    $profile = $stmt->get_result()->fetch_assoc();
}

$page_title = 'Dashboard';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head">
  <div>
    <h1>Welcome, <?= e($user['full_name']) ?></h1>
    <p>You are signed in as <span class="pill teal"><?= e($user['role']) ?></span></p>
  </div>
</div>

<?php if ($kpis): ?>
<div class="kpis">
  <?php foreach ($kpis as [$label, $value, $link]): ?>
    <a class="kpi" href="<?= e($link) ?>" style="text-decoration:none">
      <div class="label"><?= e($label) ?></div>
      <div class="value"><?= e($value) ?></div>
    </a>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if ($profile): ?>
<div class="card" style="max-width:520px">
  <div class="card-head"><h2>My profile</h2></div>
  <div class="card-body flush">
    <table class="t">
      <tr><th>Name</th><td><?= e($profile['full_name']) ?></td></tr>
      <tr><th>Username</th><td><?= e($profile['username']) ?></td></tr>
      <tr><th>Phone</th><td><?= e($profile['phone']) ?></td></tr>
      <tr><th>Email</th><td><?= e($profile['email'] ?? '—') ?></td></tr>
    </table>
  </div>
</div>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
