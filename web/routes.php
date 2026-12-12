<?php
// routes.php — F1 Routes and stops (management): list routes + create a new route.
// Tables used: route, route_stop, stop, fare_rate, trip
//
// Our EER says ROUTE is TOTAL in Has_Stop and in Priced_By: every route must have
// stops and a fare. So "Create route" saves the route, its stops (2 to 6) and its
// fare in ONE transaction. If any insert fails, everything is undone (rollback).
require __DIR__ . '/config/db.php';
require __DIR__ . '/includes/auth.php';
$user = require_login(['management']);

const MAX_STOPS_ON_CREATE = 6;     // the create form has 6 stop rows

// ---------- 1. Handle the "Create route" form ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $code     = strtoupper(trim($_POST['code'] ?? ''));
    $name     = trim($_POST['name'] ?? '');
    $rate     = (float)($_POST['rate_per_km'] ?? 0);
    $min_fare = (float)($_POST['min_fare'] ?? 0);

    // Collect the stop rows that were filled in, in order
    $stops = [];                                    // each: [stop_id, distance]
    for ($i = 1; $i <= MAX_STOPS_ON_CREATE; $i++) {
        $stop_id = (int)($_POST["stop_$i"] ?? 0);
        if ($stop_id > 0) {
            $stops[] = [$stop_id, (float)($_POST["dist_$i"] ?? 0)];
        }
    }

    // Check the input
    if ($code === '' || $name === '') {
        flash_and_go('error', 'Route code and name are required.', 'routes.php');
    }
    if (count($stops) < 2) {
        flash_and_go('error', 'A route needs at least 2 stops.', 'routes.php');
    }
    $ids = array_column($stops, 0);
    if (count($ids) !== count(array_unique($ids))) {
        flash_and_go('error', 'The same stop was chosen twice on this route.', 'routes.php');
    }
    for ($k = 1; $k < count($stops); $k++) {        // every stop after the first
        if ($stops[$k][1] <= 0) {
            flash_and_go('error', 'Every stop after the first needs a distance of more than 0 km.', 'routes.php');
        }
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

        // b) its stops, seq = 1, 2, 3 ... (first stop: distance 0)
        $stmt = $conn->prepare('INSERT INTO route_stop (route_id, seq, stop_id, dist_from_prev_km) VALUES (?, ?, ?, ?)');
        foreach ($stops as $k => [$stop_id, $dist]) {
            $seq  = $k + 1;
            $dist = ($seq === 1) ? 0 : $dist;
            $stmt->bind_param('iiid', $route_id, $seq, $stop_id, $dist);
            $stmt->execute();
        }

        // c) its fare, valid from today, set by the logged-in management user
        $stmt = $conn->prepare('INSERT INTO fare_rate (route_id, rate_per_km, min_fare, valid_from, valid_to, set_by)
                                VALUES (?, ?, ?, CURDATE(), NULL, ?)');
        $stmt->bind_param('iddi', $route_id, $rate, $min_fare, $user['user_id']);
        $stmt->execute();

        $conn->commit();
        flash_and_go('success', "Route $code created with " . count($stops) . ' stops.', "route_view.php?id=$route_id");
    } catch (mysqli_sql_exception $ex) {
        $conn->rollback();
        $msg = ($ex->getCode() == 1062) ? "Route code $code already exists." : db_error_text($ex);
        flash_and_go('error', $msg, 'routes.php');
    }
}

// ---------- 2. Read the routes for the table ----------
// For each route: number of stops, total distance, first and last stop,
// the CURRENT fare (valid_to IS NULL) and how many trips use it.
$routes = $conn->query(
    "SELECT r.route_id, r.code, r.name,
            (SELECT COUNT(*) FROM route_stop x WHERE x.route_id = r.route_id)               AS stop_count,
            (SELECT SUM(x.dist_from_prev_km) FROM route_stop x WHERE x.route_id = r.route_id) AS total_km,
            (SELECT s.name FROM route_stop x JOIN stop s ON s.stop_id = x.stop_id
              WHERE x.route_id = r.route_id ORDER BY x.seq ASC  LIMIT 1) AS first_stop,
            (SELECT s.name FROM route_stop x JOIN stop s ON s.stop_id = x.stop_id
              WHERE x.route_id = r.route_id ORDER BY x.seq DESC LIMIT 1) AS last_stop,
            (SELECT COUNT(*) FROM trip t WHERE t.route_id = r.route_id)                      AS trip_count,
            f.rate_per_km, f.min_fare
     FROM route r
     LEFT JOIN fare_rate f ON f.route_id = r.route_id AND f.valid_to IS NULL
     ORDER BY r.code"
)->fetch_all(MYSQLI_ASSOC);

$all_stops = $conn->query('SELECT stop_id, name FROM stop ORDER BY name')->fetch_all(MYSQLI_ASSOC);

$page_title = 'Routes';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head">
  <div>
    <h1><span class="feature-tag">F1</span>Routes and stops</h1>
    <p>Each route is an ordered list of stops with distances, and has a fare set by management. Routes that already have trips are locked (their stops cannot change).</p>
  </div>
</div>

<div class="card">
  <div class="card-head"><h2>All routes (<?= count($routes) ?>)</h2></div>
  <div class="card-body flush table-wrap">
    <table class="t">
      <thead><tr><th>Code</th><th>Name</th><th>From → To</th><th class="num">Stops</th><th class="num">Total km</th><th>Fare</th><th>Trips</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($routes as $r): ?>
        <tr>
          <td><span class="code-chip"><?= e($r['code']) ?></span></td>
          <td><b><?= e($r['name']) ?></b></td>
          <td><?= e($r['first_stop']) ?> → <?= e($r['last_stop']) ?></td>
          <td class="num"><?= e($r['stop_count']) ?></td>
          <td class="num"><?= e(number_format((float)$r['total_km'], 2)) ?></td>
          <td>Tk <?= e($r['rate_per_km']) ?>/km · min <?= e($r['min_fare']) ?></td>
          <td>
            <?php if ($r['trip_count'] > 0): ?>
              <span class="pill warn">🔒 <?= e($r['trip_count']) ?> trip<?= $r['trip_count'] == 1 ? '' : 's' ?></span>
            <?php else: ?>
              <span class="pill good">editable</span>
            <?php endif; ?>
          </td>
          <td><a class="btn sm" href="route_view.php?id=<?= e($r['route_id']) ?>">Open</a></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<form method="post" class="card">
  <div class="card-head">
    <div><h2>Create a new route</h2><p>Pick 2 to 6 stops in order. You can add, move or remove stops later on the route's page.</p></div>
  </div>
  <div class="card-body form">
    <div class="form-row">
      <div class="field"><label>Route code</label><input class="input" name="code" required maxlength="10" placeholder="e.g. R5"></div>
      <div class="field" style="grid-column: span 2"><label>Route name</label><input class="input" name="name" required placeholder="e.g. Mirpur 1 - Motijheel"></div>
      <div class="field"><label>Fare (Tk per km)</label><input class="input" type="number" name="rate_per_km" step="0.01" min="0.01" required value="2.45"></div>
      <div class="field"><label>Minimum fare (Tk)</label><input class="input" type="number" name="min_fare" step="0.01" min="0" required value="10"></div>
    </div>

    <table class="t" style="max-width:640px">
      <thead><tr><th>#</th><th>Stop</th><th>Km from previous stop</th></tr></thead>
      <tbody>
      <?php for ($i = 1; $i <= MAX_STOPS_ON_CREATE; $i++): ?>
        <tr>
          <td><?= $i ?></td>
          <td>
            <select class="input" name="stop_<?= $i ?>" <?= $i <= 2 ? 'required' : '' ?>>
              <option value="">— <?= $i <= 2 ? 'choose a stop' : 'none' ?> —</option>
              <?php foreach ($all_stops as $s): ?>
                <option value="<?= e($s['stop_id']) ?>"><?= e($s['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </td>
          <td>
            <?php if ($i === 1): ?>
              <span class="muted">0 (first stop)</span>
            <?php else: ?>
              <input class="input" type="number" name="dist_<?= $i ?>" step="0.01" min="0.01" placeholder="km">
            <?php endif; ?>
          </td>
        </tr>
      <?php endfor; ?>
      </tbody>
    </table>
    <div class="row">
      <button class="btn primary" type="submit">Create route</button>
      <span class="small muted">A stop that is not in the list? Add it first on the <a href="stops.php">Stops</a> page.</span>
    </div>
  </div>
</form>

<?php require __DIR__ . '/includes/footer.php'; ?>
