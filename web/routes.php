<?php
// routes.php — F1 Routes and stops (management): list routes + create a new route.
// Tables used: route, route_stop, stop, fare_rate
//
// Our EER says ROUTE is TOTAL in Has_Stop and in Priced_By: every route must have
// stops and a fare. So "Create route" saves FOUR rows in ONE transaction:
//   1 route + its first 2 stops (route_stop) + its fare (fare_rate).
// If any insert fails, everything is undone (rollback): no route without stops or fare.
require __DIR__ . '/config/db.php';
require __DIR__ . '/includes/auth.php';
$user = require_login(['management']);

// ---------- 1. Handle the "Create route" form ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $code        = strtoupper(trim($_POST['code'] ?? ''));
    $name        = trim($_POST['name'] ?? '');
    $first_stop  = (int)($_POST['first_stop'] ?? 0);
    $second_stop = (int)($_POST['second_stop'] ?? 0);
    $distance    = (float)($_POST['distance'] ?? 0);
    $rate        = (float)($_POST['rate_per_km'] ?? 0);
    $min_fare    = (float)($_POST['min_fare'] ?? 0);

    // Check the input first (simple rules, clear messages)
    if ($code === '' || $name === '') {
        flash_and_go('error', 'Route code and name are required.', 'routes.php');
    }
    if ($first_stop === $second_stop) {
        flash_and_go('error', 'The first and second stop must be different.', 'routes.php');
    }
    if ($distance <= 0) {
        flash_and_go('error', 'Distance between the two stops must be more than 0 km.', 'routes.php');
    }
    if ($rate <= 0 || $min_fare < 0) {
        flash_and_go('error', 'Rate per km must be more than 0 and minimum fare cannot be negative.', 'routes.php');
    }

    $conn->begin_transaction();
    try {
        // a) the route
        $stmt = $conn->prepare('INSERT INTO route (code, name) VALUES (?, ?)');
        $stmt->bind_param('ss', $code, $name);
        $stmt->execute();
        $route_id = $conn->insert_id;

        // b) first stop: seq 1, distance from previous = 0
        $stmt = $conn->prepare('INSERT INTO route_stop (route_id, seq, stop_id, dist_from_prev_km)
                                VALUES (?, 1, ?, 0)');
        $stmt->bind_param('ii', $route_id, $first_stop);
        $stmt->execute();

        // c) second stop: seq 2
        $stmt = $conn->prepare('INSERT INTO route_stop (route_id, seq, stop_id, dist_from_prev_km)
                                VALUES (?, 2, ?, ?)');
        $stmt->bind_param('iid', $route_id, $second_stop, $distance);
        $stmt->execute();

        // d) the fare, valid from today, set by the logged-in management user
        $stmt = $conn->prepare('INSERT INTO fare_rate (route_id, rate_per_km, min_fare, valid_from, valid_to, set_by)
                                VALUES (?, ?, ?, CURDATE(), NULL, ?)');
        $stmt->bind_param('iddi', $route_id, $rate, $min_fare, $user['user_id']);
        $stmt->execute();

        $conn->commit();
        flash_and_go('success', "Route $code created. Add more stops below.", "route_view.php?id=$route_id");
    } catch (mysqli_sql_exception $ex) {
        $conn->rollback();
        $msg = $ex->getCode() == 1062 ? "Route code $code already exists." : db_error_text($ex);
        flash_and_go('error', $msg, 'routes.php');
    }
}

// ---------- 2. Read the routes for the table ----------
// For each route: number of stops, total distance (SUM), first and last stop,
// and the CURRENT fare (the fare_rate row whose valid_to is NULL).
$routes = $conn->query(
    "SELECT r.route_id, r.code, r.name,
            COUNT(rs.seq)                AS stop_count,
            SUM(rs.dist_from_prev_km)    AS total_km,
            (SELECT s.name FROM route_stop x JOIN stop s ON s.stop_id = x.stop_id
              WHERE x.route_id = r.route_id ORDER BY x.seq ASC  LIMIT 1) AS first_stop,
            (SELECT s.name FROM route_stop x JOIN stop s ON s.stop_id = x.stop_id
              WHERE x.route_id = r.route_id ORDER BY x.seq DESC LIMIT 1) AS last_stop,
            f.rate_per_km, f.min_fare
     FROM route r
     LEFT JOIN route_stop rs ON rs.route_id = r.route_id
     LEFT JOIN fare_rate f   ON f.route_id = r.route_id AND f.valid_to IS NULL
     GROUP BY r.route_id, r.code, r.name, f.rate_per_km, f.min_fare
     ORDER BY r.code"
)->fetch_all(MYSQLI_ASSOC);

// All stops, for the dropdowns
$stops = $conn->query('SELECT stop_id, name FROM stop ORDER BY name')->fetch_all(MYSQLI_ASSOC);

require __DIR__ . '/includes/header.php';
?>
<h1>F1 Routes and stops</h1>

<table>
  <tr><th>Code</th><th>Name</th><th>From → To</th><th>Stops</th><th>Total km</th><th>Fare (Tk/km, min)</th><th></th></tr>
  <?php foreach ($routes as $r): ?>
    <tr>
      <td><?= e($r['code']) ?></td>
      <td><?= e($r['name']) ?></td>
      <td><?= e($r['first_stop']) ?> → <?= e($r['last_stop']) ?></td>
      <td><?= e($r['stop_count']) ?></td>
      <td><?= e(number_format((float)$r['total_km'], 2)) ?></td>
      <td><?= e($r['rate_per_km']) ?> / <?= e($r['min_fare']) ?></td>
      <td><a href="route_view.php?id=<?= e($r['route_id']) ?>">Open</a></td>
    </tr>
  <?php endforeach; ?>
</table>

<form method="post" class="card" style="margin-top:20px">
  <h2>Create a new route</h2>
  <label>Route code <input name="code" required maxlength="10" placeholder="e.g. R4"></label>
  <label>Route name <input name="name" required placeholder="e.g. Banani - Motijheel"></label>

  <label>First stop
    <select name="first_stop" required>
      <?php foreach ($stops as $s): ?>
        <option value="<?= e($s['stop_id']) ?>"><?= e($s['name']) ?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <label>Second stop
    <select name="second_stop" required>
      <?php foreach ($stops as $s): ?>
        <option value="<?= e($s['stop_id']) ?>"><?= e($s['name']) ?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <label>Distance first → second stop (km) <input type="number" name="distance" step="0.01" min="0.01" required></label>

  <label>Fare rate (Tk per km) <input type="number" name="rate_per_km" step="0.01" min="0.01" required value="2.45"></label>
  <label>Minimum fare (Tk) <input type="number" name="min_fare" step="0.01" min="0" required value="10"></label>
  <button type="submit">Create route</button>
  <p><small>A stop that is not in the list? Add it first on the <a href="stops.php">Stops</a> page.</small></p>
</form>

<?php require __DIR__ . '/includes/footer.php'; ?>
