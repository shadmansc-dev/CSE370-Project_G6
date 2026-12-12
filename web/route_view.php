<?php
// route_view.php — F1 Routes and stops (management): one route in detail.
//   * edit the route's code and name, delete the route
//   * stops: add a stop at any position, change a stop, move up/down, delete
//   * fare: change it (the old fare is kept as history)
// Tables used: route, route_stop, stop, fare_rate, trip
//
// Database rules that protect this page (in cityroute.sql):
//   * trigger trg_route_stop_bi/bu/bd: a route that has trips cannot change its stops
//   * trigger trg_route_stop_bd: a route must keep at least 2 stops
//   * foreign key trip.route_id: a route that has trips cannot be deleted
//   * UNIQUE (route_id, stop_id): the same stop cannot be on a route twice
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

// Small helper: the first stop always has distance 0
function fix_first_stop($conn, $route_id) {
    $stmt = $conn->prepare('UPDATE route_stop SET dist_from_prev_km = 0 WHERE route_id = ? AND seq = 1');
    $stmt->bind_param('i', $route_id);
    $stmt->execute();
}

// ---------- 1. Handle the forms (each form sends an "action") ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $seq    = (int)($_POST['seq'] ?? 0);

    $conn->begin_transaction();       // every action below is all-or-nothing
    try {

        // 1a. Edit the route's code and name
        if ($action === 'edit_route') {
            $code = strtoupper(trim($_POST['code']));
            $name = trim($_POST['name']);
            if ($code === '' || $name === '') {
                throw new RuntimeException('Route code and name are required.');
            }
            $stmt = $conn->prepare('UPDATE route SET code = ?, name = ? WHERE route_id = ?');
            $stmt->bind_param('ssi', $code, $name, $route_id);
            $stmt->execute();
            $conn->commit();
            flash_and_go('success', 'Route details saved.', $here);
        }

        // 1b. Delete the whole route. route_stop and fare_rate rows go with it
        //     (ON DELETE CASCADE). If the route has trips, the foreign key
        //     trip.route_id refuses the delete (error 1451).
        if ($action === 'delete_route') {
            $stmt = $conn->prepare('DELETE FROM route WHERE route_id = ?');
            $stmt->bind_param('i', $route_id);
            $stmt->execute();
            $conn->commit();
            flash_and_go('success', "Route {$route['code']} deleted.", 'routes.php');
        }

        // 1c. Add a stop at a chosen position (1 = new first stop, last+1 = at the end)
        if ($action === 'add_stop') {
            $stop_id  = (int)$_POST['stop_id'];
            $position = (int)$_POST['position'];
            $distance = (float)$_POST['distance'];
            if ($distance <= 0) {
                throw new RuntimeException('Distance must be more than 0 km.');
            }
            // make room: move every stop at this position or later one place down.
            // ORDER BY seq DESC so no two rows ever have the same seq (it is part of the key)
            $stmt = $conn->prepare('UPDATE route_stop SET seq = seq + 1
                                    WHERE route_id = ? AND seq >= ? ORDER BY seq DESC');
            $stmt->bind_param('ii', $route_id, $position);
            $stmt->execute();

            if ($position === 1) {
                // new first stop: its distance is 0, and the old first stop (now 2nd)
                // gets the distance typed (from the new first stop to it)
                $zero = 0.0;
                $stmt = $conn->prepare('INSERT INTO route_stop (route_id, seq, stop_id, dist_from_prev_km) VALUES (?, 1, ?, ?)');
                $stmt->bind_param('iid', $route_id, $stop_id, $zero);
                $stmt->execute();
                $stmt = $conn->prepare('UPDATE route_stop SET dist_from_prev_km = ? WHERE route_id = ? AND seq = 2');
                $stmt->bind_param('di', $distance, $route_id);
                $stmt->execute();
            } else {
                $stmt = $conn->prepare('INSERT INTO route_stop (route_id, seq, stop_id, dist_from_prev_km) VALUES (?, ?, ?, ?)');
                $stmt->bind_param('iiid', $route_id, $position, $stop_id, $distance);
                $stmt->execute();
            }
            $conn->commit();
            flash_and_go('success', "Stop added at position $position. Check the distance of the stop after it.", $here);
        }

        // 1d. Change one stop: which stop it is, and its distance from the previous stop
        if ($action === 'edit_stop') {
            $stop_id  = (int)$_POST['stop_id'];
            $distance = ($seq === 1) ? 0 : (float)$_POST['distance'];
            if ($seq > 1 && $distance <= 0) {
                throw new RuntimeException('Distance must be more than 0 km.');
            }
            $stmt = $conn->prepare('UPDATE route_stop SET stop_id = ?, dist_from_prev_km = ?
                                    WHERE route_id = ? AND seq = ?');
            $stmt->bind_param('idii', $stop_id, $distance, $route_id, $seq);
            $stmt->execute();
            $conn->commit();
            flash_and_go('success', "Stop $seq updated.", $here);
        }

        // 1e. Move a stop up or down = swap it with its neighbour.
        //     seq is part of the primary key, so we use a temporary seq 0:
        //     A -> 0, B -> A's place, 0 -> B's place.
        //     The distances stay with the POSITIONS (leg 1, leg 2 ...), so we put them back.
        if ($action === 'move') {
            $other = ($_POST['dir'] === 'up') ? $seq - 1 : $seq + 1;

            $stmt = $conn->prepare('SELECT seq, dist_from_prev_km FROM route_stop WHERE route_id = ? AND seq IN (?, ?)');
            $stmt->bind_param('iii', $route_id, $seq, $other);
            $stmt->execute();
            $dist = array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'dist_from_prev_km', 'seq');
            if (count($dist) !== 2) {
                throw new RuntimeException('That stop cannot move further.');
            }

            $move = $conn->prepare('UPDATE route_stop SET seq = ? WHERE route_id = ? AND seq = ?');
            foreach ([[0, $seq], [$seq, $other], [$other, 0]] as [$to, $from]) {
                $move->bind_param('iii', $to, $route_id, $from);
                $move->execute();
            }
            $back = $conn->prepare('UPDATE route_stop SET dist_from_prev_km = ? WHERE route_id = ? AND seq = ?');
            foreach ([$seq, $other] as $s) {
                $back->bind_param('dii', $dist[$s], $route_id, $s);
                $back->execute();
            }
            fix_first_stop($conn, $route_id);
            $conn->commit();
            flash_and_go('success', 'Stop moved. Check the distances.', $here);
        }

        // 1f. Delete one stop (any position).
        //     The stop after it now comes straight from the stop before it,
        //     so it gets both distances added together. Later stops move up one place.
        if ($action === 'delete_stop') {
            $stmt = $conn->prepare('SELECT dist_from_prev_km FROM route_stop WHERE route_id = ? AND seq = ?');
            $stmt->bind_param('ii', $route_id, $seq);
            $stmt->execute();
            $removed_km = (float)$stmt->get_result()->fetch_row()[0];

            // the trigger refuses this if the route has trips or would keep fewer than 2 stops
            $stmt = $conn->prepare('DELETE FROM route_stop WHERE route_id = ? AND seq = ?');
            $stmt->bind_param('ii', $route_id, $seq);
            $stmt->execute();

            $next = $seq + 1;
            $stmt = $conn->prepare('UPDATE route_stop SET dist_from_prev_km = dist_from_prev_km + ?
                                    WHERE route_id = ? AND seq = ?');
            $stmt->bind_param('dii', $removed_km, $route_id, $next);
            $stmt->execute();

            // close the gap: seq - 1 for every later stop (ORDER BY seq ASC: no duplicate keys)
            $stmt = $conn->prepare('UPDATE route_stop SET seq = seq - 1
                                    WHERE route_id = ? AND seq > ? ORDER BY seq ASC');
            $stmt->bind_param('ii', $route_id, $seq);
            $stmt->execute();

            fix_first_stop($conn, $route_id);
            $conn->commit();
            flash_and_go('success', 'Stop removed from the route.', $here);
        }

        // 1g. Change the fare. The old fare is kept as history:
        //     old row gets valid_to = yesterday, new row starts today (valid_to NULL).
        if ($action === 'set_fare') {
            $rate     = (float)$_POST['rate_per_km'];
            $min_fare = (float)$_POST['min_fare'];
            if ($rate <= 0 || $min_fare < 0) {
                throw new RuntimeException('Rate must be more than 0 and minimum fare cannot be negative.');
            }
            // If the current fare was already set TODAY, just update it
            // ((route_id, valid_from) is UNIQUE, so there cannot be a second row for today).
            $stmt = $conn->prepare('UPDATE fare_rate SET rate_per_km = ?, min_fare = ?, set_by = ?
                                    WHERE route_id = ? AND valid_to IS NULL AND valid_from = CURDATE()');
            $stmt->bind_param('ddii', $rate, $min_fare, $user['user_id'], $route_id);
            $stmt->execute();

            if ($stmt->affected_rows === 0) {
                $stmt = $conn->prepare('UPDATE fare_rate SET valid_to = CURDATE() - INTERVAL 1 DAY
                                        WHERE route_id = ? AND valid_to IS NULL');
                $stmt->bind_param('i', $route_id);
                $stmt->execute();
                $stmt = $conn->prepare('INSERT INTO fare_rate (route_id, rate_per_km, min_fare, valid_from, valid_to, set_by)
                                        VALUES (?, ?, ?, CURDATE(), NULL, ?)');
                $stmt->bind_param('iddi', $route_id, $rate, $min_fare, $user['user_id']);
                $stmt->execute();
            }
            $conn->commit();
            flash_and_go('success', 'Fare updated.', $here);
        }

        $conn->rollback();      // unknown action: nothing to save

    } catch (mysqli_sql_exception $ex) {        // refused by the database
        // (this catch must come FIRST: mysqli_sql_exception is also a RuntimeException)
        $conn->rollback();
        if ($ex->getCode() == 1062) {
            $msg = ($action === 'edit_route') ? 'Another route already has this code.' : 'This stop is already on this route.';
        } elseif ($ex->getCode() == 1451) {
            $msg = 'This route has trips, so it cannot be deleted.';
        } else {
            $msg = db_error_text($ex);
        }
        flash_and_go('error', $msg, $here);
    } catch (RuntimeException $ex) {            // our own input checks
        $conn->rollback();
        flash_and_go('error', $ex->getMessage(), $here);
    }
}

// ---------- 2. Read the data for the page ----------

// Does the route have trips? (then its stops are locked)
$stmt = $conn->prepare('SELECT COUNT(*) FROM trip WHERE route_id = ?');
$stmt->bind_param('i', $route_id);
$stmt->execute();
$trip_count = $stmt->get_result()->fetch_row()[0];
$locked = $trip_count > 0;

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
$n = count($route_stops);

$all_stops = $conn->query('SELECT stop_id, name FROM stop ORDER BY name')->fetch_all(MYSQLI_ASSOC);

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

$page_title = 'Route ' . $route['code'];
require __DIR__ . '/includes/header.php';
?>
<p><a href="routes.php">← All routes</a></p>
<div class="page-head">
  <div>
    <h1><span class="code-chip"><?= e($route['code']) ?></span> <?= e($route['name']) ?></h1>
    <p><?= $n ?> stops · <?= e(number_format((float)($route_stops[$n - 1]['km_from_start'] ?? 0), 2)) ?> km ·
       <?= $locked ? "<span class=\"pill warn\">🔒 $trip_count trip(s) — stops locked</span>" : '<span class="pill good">no trips — fully editable</span>' ?></p>
  </div>
</div>

<?php if ($locked): ?>
  <div class="callout warn flash">This route already has trips, and each trip copied this stop list. So the stops cannot be changed and the route cannot be deleted. You can still edit its name and fare.</div>
<?php endif; ?>

<div class="grid g-side">
  <!-- Left: the stops -->
  <div class="card">
    <div class="card-head"><h2>Stops in order</h2></div>
    <div class="card-body route-line stop-list">
      <?php foreach ($route_stops as $i => $rs): ?>
        <div class="stop-row <?= ($i === 0 || $i === $n - 1) ? 'end' : '' ?>">
          <span class="node"><?= e($rs['seq']) ?></span>
          <div>
            <b><?= e($rs['name']) ?></b>
            <div class="meta">
              <?= $rs['seq'] == 1 ? 'first stop' : e($rs['dist_from_prev_km']) . ' km from previous' ?>
              · <?= e(number_format((float)$rs['km_from_start'], 2)) ?> km from start
            </div>
          </div>
          <?php if (!$locked): ?>
          <div class="acts">
            <?php foreach (['up' => '↑', 'down' => '↓'] as $dir => $arrow): ?>
              <?php if (($dir === 'up' && $i > 0) || ($dir === 'down' && $i < $n - 1)): ?>
                <form method="post" class="inline">
                  <input type="hidden" name="action" value="move">
                  <input type="hidden" name="seq" value="<?= e($rs['seq']) ?>">
                  <input type="hidden" name="dir" value="<?= $dir ?>">
                  <button class="btn sm icon" type="submit" title="Move <?= $dir ?>"><?= $arrow ?></button>
                </form>
              <?php endif; ?>
            <?php endforeach; ?>
            <details class="edit">
              <summary class="btn sm">Edit</summary>
              <form method="post" class="edit-box">
                <input type="hidden" name="action" value="edit_stop">
                <input type="hidden" name="seq" value="<?= e($rs['seq']) ?>">
                <select class="input" name="stop_id">
                  <?php foreach ($all_stops as $s): ?>
                    <option value="<?= e($s['stop_id']) ?>" <?= $s['stop_id'] == $rs['stop_id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option>
                  <?php endforeach; ?>
                </select>
                <?php if ($rs['seq'] > 1): ?>
                  <input class="input" type="number" name="distance" step="0.01" min="0.01" value="<?= e($rs['dist_from_prev_km']) ?>" title="Km from previous stop">
                <?php endif; ?>
                <button class="btn primary sm" type="submit">Save stop</button>
              </form>
            </details>
            <form method="post" class="inline" onsubmit="return confirm('Remove this stop from the route?')">
              <input type="hidden" name="action" value="delete_stop">
              <input type="hidden" name="seq" value="<?= e($rs['seq']) ?>">
              <button class="btn sm danger" type="submit">Delete</button>
            </form>
          </div>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <!-- Right: details, add stop, fare -->
  <div class="stack">
    <form method="post" class="card">
      <div class="card-head"><h2>Route details</h2></div>
      <div class="card-body form">
        <input type="hidden" name="action" value="edit_route">
        <div class="form-row">
          <div class="field"><label>Code</label><input class="input" name="code" required maxlength="10" value="<?= e($route['code']) ?>"></div>
          <div class="field"><label>Name</label><input class="input" name="name" required value="<?= e($route['name']) ?>"></div>
        </div>
        <button class="btn primary" type="submit">Save details</button>
      </div>
    </form>

    <?php if (!$locked): ?>
    <form method="post" class="card">
      <div class="card-head"><h2>Add a stop</h2></div>
      <div class="card-body form">
        <input type="hidden" name="action" value="add_stop">
        <div class="field"><label>Stop</label>
          <select class="input" name="stop_id">
            <?php foreach ($all_stops as $s): ?>
              <option value="<?= e($s['stop_id']) ?>"><?= e($s['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-row">
          <div class="field"><label>Position</label>
            <select class="input" name="position">
              <?php for ($p = 1; $p <= $n + 1; $p++): ?>
                <option value="<?= $p ?>" <?= $p === $n + 1 ? 'selected' : '' ?>><?= $p === $n + 1 ? "$p (at the end)" : ($p === 1 ? '1 (new first stop)' : "$p (before " . e($route_stops[$p - 1]['name']) . ')') ?></option>
              <?php endfor; ?>
            </select>
          </div>
          <div class="field"><label>Km from previous stop</label><input class="input" type="number" name="distance" step="0.01" min="0.01" required></div>
        </div>
        <span class="hint small muted">If you add it as the new first stop, type the km to the stop after it.</span>
        <button class="btn primary" type="submit">Add stop</button>
      </div>
    </form>
    <?php endif; ?>

    <div class="card">
      <div class="card-head"><h2>Fare</h2>
        <?php if ($current): ?><span class="pill teal">Tk <?= e($current['rate_per_km']) ?>/km · min Tk <?= e($current['min_fare']) ?></span><?php endif; ?>
      </div>
      <form method="post" class="card-body form">
        <input type="hidden" name="action" value="set_fare">
        <div class="form-row">
          <div class="field"><label>Tk per km</label><input class="input" type="number" name="rate_per_km" step="0.01" min="0.01" required value="<?= e($current['rate_per_km'] ?? '') ?>"></div>
          <div class="field"><label>Minimum fare</label><input class="input" type="number" name="min_fare" step="0.01" min="0" required value="<?= e($current['min_fare'] ?? '') ?>"></div>
        </div>
        <button class="btn primary" type="submit">Save new fare</button>
      </form>
      <div class="card-body flush table-wrap">
        <table class="t">
          <thead><tr><th>Tk/km</th><th>Min</th><th>From</th><th>To</th><th>Set by</th></tr></thead>
          <tbody>
          <?php foreach ($fares as $f): ?>
            <tr>
              <td><?= e($f['rate_per_km']) ?></td>
              <td><?= e($f['min_fare']) ?></td>
              <td><?= e($f['valid_from']) ?></td>
              <td><?= $f['valid_to'] ? e($f['valid_to']) : '<span class="pill good">current</span>' ?></td>
              <td><?= e($f['set_by_name']) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

    <?php if (!$locked): ?>
    <form method="post" class="card" onsubmit="return confirm('Delete route <?= e($route['code']) ?> with all its stops and fares?')">
      <div class="card-head"><div><h2>Delete route</h2><p>Removes the route, its stop list and its fares.</p></div>
        <input type="hidden" name="action" value="delete_route">
        <button class="btn danger" type="submit">Delete route</button>
      </div>
    </form>
    <?php endif; ?>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
