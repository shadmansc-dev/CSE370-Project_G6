<?php
// fares.php — F2 Fare calculation (everyone who is logged in: management, scheduler, depot, passenger).
// Pick a route, a boarding stop, a destination stop and a travel date:
//   distance = sum of the legs after the boarding stop up to the destination
//   rate     = the route's fare_rate row that was valid on that date
//   fare     = MAX(distance x rate_per_km, min_fare)
// This page only READS data (fares are set by management in F1).
// Tables used: route, route_stop, stop, fare_rate, app_user
require __DIR__ . '/config/db.php';
require __DIR__ . '/includes/auth.php';
$user = require_login();

// ---------- 1. Read the choices from the address bar (GET form) ----------
$route_id = (int)($_GET['route_id'] ?? 0);
$from     = (int)($_GET['from'] ?? 0);           // boarding stop's seq on the route
$to       = (int)($_GET['to'] ?? 0);             // destination stop's seq
$date     = $_GET['date'] ?? date('Y-m-d');      // travel date, default today
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) { $date = date('Y-m-d'); }

$routes = $conn->query('SELECT route_id, code, name FROM route ORDER BY code')->fetch_all(MYSQLI_ASSOC);
if ($route_id === 0 && $routes) { $route_id = (int)$routes[0]['route_id']; }

// The chosen route's stops in order (for the two dropdowns)
$stmt = $conn->prepare('SELECT rs.seq, s.name FROM route_stop rs JOIN stop s ON s.stop_id = rs.stop_id
                        WHERE rs.route_id = ? ORDER BY rs.seq');
$stmt->bind_param('i', $route_id);
$stmt->execute();
$stops = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// ---------- 2. Calculate the fare (only when both stops were chosen) ----------
$result = null;          // ['km', 'rate', 'min', 'raw', 'fare', 'from_name', 'to_name']
$error  = null;
if ($from > 0 && $to > 0) {
    if ($from >= $to) {
        // rule: you cannot travel backwards on a route
        $error = 'The destination must come after the boarding stop on this route.';
    } else {
        // a) distance: the leg stored on stop k is the distance from stop k-1 to k,
        //    so we add the legs of the stops AFTER the boarding stop, up to the destination
        $stmt = $conn->prepare('SELECT SUM(dist_from_prev_km) FROM route_stop
                                WHERE route_id = ? AND seq > ? AND seq <= ?');
        $stmt->bind_param('iii', $route_id, $from, $to);
        $stmt->execute();
        $km = (float)$stmt->get_result()->fetch_row()[0];

        // b) the rate that was valid on the travel date (valid_to NULL = still valid)
        $stmt = $conn->prepare('SELECT rate_per_km, min_fare FROM fare_rate
                                WHERE route_id = ? AND valid_from <= ?
                                  AND (valid_to IS NULL OR valid_to >= ?)');
        $stmt->bind_param('iss', $route_id, $date, $date);
        $stmt->execute();
        $rate = $stmt->get_result()->fetch_assoc();

        if (!$rate) {
            $error = "This route had no fare on $date.";
        } else {
            $raw  = $km * $rate['rate_per_km'];
            $fare = max($raw, (float)$rate['min_fare']);     // never below the minimum fare
            $names = array_column($stops, 'name', 'seq');
            $result = ['km' => $km, 'rate' => $rate['rate_per_km'], 'min' => $rate['min_fare'],
                       'raw' => $raw, 'fare' => round($fare), 'from_name' => $names[$from] ?? '',
                       'to_name' => $names[$to] ?? '', 'min_used' => $raw < $rate['min_fare']];
        }
    }
}

// ---------- 3. Rate history of the route (read-only) ----------
$stmt = $conn->prepare('SELECT f.rate_per_km, f.min_fare, f.valid_from, f.valid_to, u.full_name AS set_by_name
                        FROM fare_rate f JOIN app_user u ON u.user_id = f.set_by
                        WHERE f.route_id = ? ORDER BY f.valid_from DESC');
$stmt->bind_param('i', $route_id);
$stmt->execute();
$history = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$page_title = 'Fare calculator';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head">
  <div>
    <h1><span class="feature-tag">F2</span>Fare calculator</h1>
    <p>Fare = distance between the two stops × the route's rate per km on the travel date, but never below the minimum fare.</p>
  </div>
  <a class="btn" href="compare.php">Compare routes →</a>
</div>

<div class="grid g-side-l">
  <form method="get" class="card">
    <div class="card-head"><h2>Calculate a fare</h2></div>
    <div class="card-body form">
      <div class="field"><label>Route</label>
        <select class="input" name="route_id" onchange="this.form.from.value='';this.form.to.value='';this.form.submit()">
          <?php foreach ($routes as $r): ?>
            <option value="<?= e($r['route_id']) ?>" <?= $r['route_id'] == $route_id ? 'selected' : '' ?>><?= e($r['code'] . ' — ' . $r['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-row">
        <div class="field"><label>From (boarding)</label>
          <select class="input" name="from">
            <option value="">— choose —</option>
            <?php foreach ($stops as $s): ?>
              <option value="<?= e($s['seq']) ?>" <?= $s['seq'] == $from ? 'selected' : '' ?>><?= e($s['seq'] . '. ' . $s['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field"><label>To (destination)</label>
          <select class="input" name="to">
            <option value="">— choose —</option>
            <?php foreach ($stops as $s): ?>
              <option value="<?= e($s['seq']) ?>" <?= $s['seq'] == $to ? 'selected' : '' ?>><?= e($s['seq'] . '. ' . $s['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <div class="field"><label>Travel date</label><input class="input" type="date" name="date" value="<?= e($date) ?>"></div>
      <button class="btn primary" type="submit">Calculate fare</button>

      <?php if ($error): ?>
        <div class="callout bad"><?= e($error) ?></div>
      <?php elseif ($result): ?>
        <div class="callout good">
          <b><?= e($result['from_name']) ?> → <?= e($result['to_name']) ?></b><br>
          <?= e(number_format($result['km'], 2)) ?> km × Tk <?= e($result['rate']) ?>/km = Tk <?= e(number_format($result['raw'], 2)) ?><br>
          <?php if ($result['min_used']): ?>below the minimum fare, so the minimum Tk <?= e($result['min']) ?> applies<br><?php endif; ?>
          Fare: <b style="font-size:20px">Tk <?= e($result['fare']) ?></b> <span class="muted small">(rounded to whole taka)</span>
        </div>
      <?php endif; ?>
    </div>
  </form>

  <div class="card">
    <div class="card-head"><div><h2>Fare history of this route</h2><p>Management changes fares in F1. Old fares are kept, so a past date uses the fare that was valid then.</p></div></div>
    <div class="card-body flush table-wrap">
      <table class="t">
        <thead><tr><th>Tk/km</th><th>Minimum</th><th>Valid from</th><th>Valid to</th><th>Set by</th></tr></thead>
        <tbody>
        <?php foreach ($history as $h): ?>
          <tr>
            <td><?= e($h['rate_per_km']) ?></td><td><?= e($h['min_fare']) ?></td><td><?= e($h['valid_from']) ?></td>
            <td><?= $h['valid_to'] ? e($h['valid_to']) : '<span class="pill good">current</span>' ?></td>
            <td><?= e($h['set_by_name']) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
