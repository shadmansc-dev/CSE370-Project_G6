<?php
// route_view.php — F1 Routes and stops (management): one route in detail.
//   * its stops in order (with running distance)
//   * add a stop at the end / remove the last stop
//   * change the fare (keeps the old fare as history)
//   * fare calculator between two stops of this route
// Tables used: route, route_stop, stop, fare_rate, trip
require __DIR__ . '/config/db.php';
require __DIR__ . '/includes/auth.php';
$user = require_login(['management']);

$route_id = (int)($_GET['id'] ?? 0);
$here = "route_view.php?id=$route_id";       // this page's address, for redirects

// ---------- 0. Load the route (stop if it does not exist) ----------
$stmt = $conn->prepare('SELECT route_id, code, name FROM route WHERE route_id = ?');
$stmt->bind_param('i', $route_id);
$stmt->execute();
$route = $stmt->get_result()->fetch_assoc();
if (!$route) {
    flash_and_go('error', 'Route not found.', 'routes.php');
}

// ---------- 1. Handle the forms (each form sends an "action") ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    try {

        // 1a. Add a stop at the END of the route
        if ($action === 'add_stop') {
            $stop_id  = (int)$_POST['stop_id'];
            $distance = (float)$_POST['distance'];
            if ($distance <= 0) {
                flash_and_go('error', 'Distance from the previous stop must be more than 0 km.', $here);
            }
            // next seq = current highest seq + 1
            $stmt = $conn->prepare('SELECT COALESCE(MAX(seq), 0) + 1 AS next_seq FROM route_stop WHERE route_id = ?');
            $stmt->bind_param('i', $route_id);
            $stmt->execute();
            $next_seq = $stmt->get_result()->fetch_assoc()['next_seq'];

            $stmt = $conn->prepare('INSERT INTO route_stop (route_id, seq, stop_id, dist_from_prev_km) VALUES (?, ?, ?, ?)');
            $stmt->bind_param('iiid', $route_id, $next_seq, $stop_id, $distance);
            $stmt->execute();
            flash_and_go('success', "Stop added as stop number $next_seq.", $here);
        }

        // 1b. Remove the LAST stop (only if the route keeps at least 2 stops
        //     and has no trips yet, because trips copied this route's stop list)
        if ($action === 'remove_last') {
            $stmt = $conn->prepare('SELECT COUNT(*) AS n, MAX(seq) AS last_seq FROM route_stop WHERE route_id = ?');
            $stmt->bind_param('i', $route_id);
            $stmt->execute();
            $info = $stmt->get_result()->fetch_assoc();

            $stmt = $conn->prepare('SELECT COUNT(*) AS n FROM trip WHERE route_id = ?');
            $stmt->bind_param('i', $route_id);
            $stmt->execute();
            $trip_count = $stmt->get_result()->fetch_assoc()['n'];

            if ($info['n'] <= 2) {
                flash_and_go('error', 'A route must keep at least 2 stops.', $here);
            }
            if ($trip_count > 0) {
                flash_and_go('error', 'This route already has trips, so its stops cannot be removed.', $here);
            }
            $stmt = $conn->prepare('DELETE FROM route_stop WHERE route_id = ? AND seq = ?');
            $stmt->bind_param('ii', $route_id, $info['last_seq']);
            $stmt->execute();
            flash_and_go('success', 'Last stop removed.', $here);
        }

        // 1c. Change the fare. The old fare is kept as history:
        //     old row gets valid_to = yesterday, new row starts today (valid_to NULL).
        if ($action === 'set_fare') {
            $rate     = (float)$_POST['rate_per_km'];
            $min_fare = (float)$_POST['min_fare'];
            if ($rate <= 0 || $min_fare < 0) {
                flash_and_go('error', 'Rate must be more than 0 and minimum fare cannot be negative.', $here);
            }
            $conn->begin_transaction();

            // If the current fare was already set TODAY, just update it
            // (route_id + valid_from is UNIQUE, so we cannot add a second row for today).
            $stmt = $conn->prepare('UPDATE fare_rate SET rate_per_km = ?, min_fare = ?, set_by = ?
                                    WHERE route_id = ? AND valid_to IS NULL AND valid_from = CURDATE()');
            $stmt->bind_param('ddii', $rate, $min_fare, $user['user_id'], $route_id);
            $stmt->execute();

            if ($stmt->affected_rows === 0) {
                // close the current fare ...
                $stmt = $conn->prepare('UPDATE fare_rate SET valid_to = CURDATE() - INTERVAL 1 DAY
                                        WHERE route_id = ? AND valid_to IS NULL');
                $stmt->bind_param('i', $route_id);
                $stmt->execute();
                // ... and add the new one from today
                $stmt = $conn->prepare('INSERT INTO fare_rate (route_id, rate_per_km, min_fare, valid_from, valid_to, set_by)
                                        VALUES (?, ?, ?, CURDATE(), NULL, ?)');
                $stmt->bind_param('iddi', $route_id, $rate, $min_fare, $user['user_id']);
                $stmt->execute();
            }
            $conn->commit();
            flash_and_go('success', 'Fare updated.', $here);
        }

    } catch (mysqli_sql_exception $ex) {
        if ($action === 'set_fare') { $conn->rollback(); }
        // route_id + stop_id is UNIQUE: the same stop cannot be on a route twice
        $msg = $ex->getCode() == 1062 ? 'This stop is already on this route.' : db_error_text($ex);
        flash_and_go('error', $msg, $here);
    }
}

// ---------- 2. Read the data for the page ----------

// Stops in order, with the running (cumulative) distance from the first stop
$stmt = $conn->prepare('SELECT rs.seq, rs.stop_id, s.name, rs.dist_from_prev_km,
                               SUM(rs.dist_from_prev_km) OVER (ORDER BY rs.seq) AS km_from_start
                        FROM route_stop rs
                        JOIN stop s ON s.stop_id = rs.stop_id
                        WHERE rs.route_id = ?
                        ORDER BY rs.seq');
$stmt->bind_param('i', $route_id);
$stmt->execute();
$route_stops = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Stops NOT on this route yet (for the "add stop" dropdown)
$stmt = $conn->prepare('SELECT stop_id, name FROM stop
                        WHERE stop_id NOT IN (SELECT stop_id FROM route_stop WHERE route_id = ?)
                        ORDER BY name');
$stmt->bind_param('i', $route_id);
$stmt->execute();
$other_stops = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Fare history (newest first); the row with valid_to NULL is the current fare
$stmt = $conn->prepare('SELECT f.rate_per_km, f.min_fare, f.valid_from, f.valid_to, u.full_name AS set_by_name
                        FROM fare_rate f
                        JOIN app_user u ON u.user_id = f.set_by
                        WHERE f.route_id = ?
                        ORDER BY f.valid_from DESC');
$stmt->bind_param('i', $route_id);
$stmt->execute();
$fares = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$current = null;
foreach ($fares as $f) {
    if ($f['valid_to'] === null) { $current = $f; }
}

// Fare calculator (uses GET so the result can be shown without changing data)
$calc = null;
if (isset($_GET['from'], $_GET['to']) && $current) {
    $from = (int)$_GET['from'];
    $to   = (int)$_GET['to'];
    if ($from >= $to) {
        $calc = ['error' => 'The "to" stop must come after the "from" stop on this route.'];
    } else {
        // distance = sum of the legs after the "from" stop up to and including the "to" stop
        $stmt = $conn->prepare('SELECT SUM(dist_from_prev_km) AS km FROM route_stop
                                WHERE route_id = ? AND seq > ? AND seq <= ?');
        $stmt->bind_param('iii', $route_id, $from, $to);
        $stmt->execute();
        $km   = (float)$stmt->get_result()->fetch_assoc()['km'];
        $fare = max($current['min_fare'], $km * $current['rate_per_km']);   // never below the minimum fare
        $calc = ['km' => $km, 'fare' => round($fare)];
    }
}

require __DIR__ . '/includes/header.php';
?>
<p><a href="routes.php">← All routes</a></p>
<h1>Route <?= e($route['code']) ?>: <?= e($route['name']) ?></h1>

<h2>Stops in order</h2>
<table>
  <tr><th>#</th><th>Stop</th><th>Km from previous</th><th>Km from start</th></tr>
  <?php foreach ($route_stops as $rs): ?>
    <tr>
      <td><?= e($rs['seq']) ?></td>
      <td><?= e($rs['name']) ?></td>
      <td><?= e($rs['dist_from_prev_km']) ?></td>
      <td><?= e(number_format((float)$rs['km_from_start'], 2)) ?></td>
    </tr>
  <?php endforeach; ?>
</table>

<div style="display:flex; gap:16px; flex-wrap:wrap; margin-top:16px">
  <form method="post" class="card">
    <h2>Add a stop at the end</h2>
    <input type="hidden" name="action" value="add_stop">
    <label>Stop
      <select name="stop_id" required>
        <?php foreach ($other_stops as $s): ?>
          <option value="<?= e($s['stop_id']) ?>"><?= e($s['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label>Km from the previous stop <input type="number" name="distance" step="0.01" min="0.01" required></label>
    <button type="submit">Add stop</button>
  </form>

  <form method="post" class="card">
    <h2>Remove the last stop</h2>
    <input type="hidden" name="action" value="remove_last">
    <p>Allowed only if the route keeps at least 2 stops and has no trips.</p>
    <button type="submit">Remove last stop</button>
  </form>
</div>

<h2>Fare</h2>
<table>
  <tr><th>Tk per km</th><th>Minimum fare</th><th>Valid from</th><th>Valid to</th><th>Set by</th></tr>
  <?php foreach ($fares as $f): ?>
    <tr>
      <td><?= e($f['rate_per_km']) ?></td>
      <td><?= e($f['min_fare']) ?></td>
      <td><?= e($f['valid_from']) ?></td>
      <td><?= e($f['valid_to'] ?? 'current') ?></td>
      <td><?= e($f['set_by_name']) ?></td>
    </tr>
  <?php endforeach; ?>
</table>

<div style="display:flex; gap:16px; flex-wrap:wrap; margin-top:16px">
  <form method="post" class="card">
    <h2>Change the fare</h2>
    <input type="hidden" name="action" value="set_fare">
    <label>Tk per km <input type="number" name="rate_per_km" step="0.01" min="0.01" required value="<?= e($current['rate_per_km'] ?? '') ?>"></label>
    <label>Minimum fare (Tk) <input type="number" name="min_fare" step="0.01" min="0" required value="<?= e($current['min_fare'] ?? '') ?>"></label>
    <button type="submit">Save new fare</button>
  </form>

  <form method="get" class="card">
    <h2>Fare calculator</h2>
    <input type="hidden" name="id" value="<?= e($route_id) ?>">
    <label>From
      <select name="from">
        <?php foreach ($route_stops as $rs): ?>
          <option value="<?= e($rs['seq']) ?>" <?= (isset($_GET['from']) && $_GET['from'] == $rs['seq']) ? 'selected' : '' ?>><?= e($rs['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label>To
      <select name="to">
        <?php foreach ($route_stops as $rs): ?>
          <option value="<?= e($rs['seq']) ?>" <?= (isset($_GET['to']) && $_GET['to'] == $rs['seq']) ? 'selected' : '' ?>><?= e($rs['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <button type="submit">Calculate</button>
    <?php if ($calc && isset($calc['error'])): ?>
      <p class="error"><?= e($calc['error']) ?></p>
    <?php elseif ($calc): ?>
      <p class="success">Distance <?= e(number_format($calc['km'], 2)) ?> km → fare <strong>Tk <?= e($calc['fare']) ?></strong></p>
    <?php endif; ?>
  </form>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
