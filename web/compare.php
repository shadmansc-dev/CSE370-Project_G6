<?php
// compare.php — F2 Route comparison (everyone who is logged in).
// Pick two stops. The page lists every route that goes from the first stop to the second
// (both stops on the route, and the first one comes earlier), with:
//   distance, today's fare, the timetable (scheduled) time and the real average time
// and marks the quickest and the cheapest. Below: all routes ranked by real average speed.
// Read-only. Tables used: route, route_stop, stop, fare_rate, trip, stop_arrival
require __DIR__ . '/config/db.php';
require __DIR__ . '/includes/auth.php';
$user = require_login();

$from_stop = (int)($_GET['from_stop'] ?? 0);    // stop_id
$to_stop   = (int)($_GET['to_stop'] ?? 0);      // stop_id

$all_stops = $conn->query('SELECT stop_id, name FROM stop ORDER BY name')->fetch_all(MYSQLI_ASSOC);

// ---------- 1. Routes that connect the two stops ----------
// route_stop is joined to ITSELF: a = the "from" stop, b = the "to" stop, same route, a before b.
$options = [];
$error = null;
if ($from_stop && $to_stop) {
    if ($from_stop === $to_stop) {
        $error = 'Choose two different stops.';
    } else {
        $stmt = $conn->prepare(
           "SELECT r.route_id, r.code, r.name, a.seq AS from_seq, b.seq AS to_seq,
                   (SELECT SUM(x.dist_from_prev_km) FROM route_stop x
                     WHERE x.route_id = r.route_id AND x.seq > a.seq AND x.seq <= b.seq) AS km,
                   f.rate_per_km, f.min_fare,
                   -- timetable time: average planned minutes between the two stops over this route's trips
                   (SELECT AVG(TIMESTAMPDIFF(MINUTE, s1.sched_arrival, s2.sched_arrival))
                      FROM stop_arrival s1
                      JOIN stop_arrival s2 ON s2.trip_id = s1.trip_id AND s2.seq = b.seq
                      JOIN trip t ON t.trip_id = s1.trip_id
                     WHERE t.route_id = r.route_id AND s1.seq = a.seq AND t.status <> 'cancelled') AS sched_min,
                   -- real time: average ACTUAL minutes over completed trips
                   (SELECT AVG(TIMESTAMPDIFF(MINUTE, s1.actual_arrival, s2.actual_arrival))
                      FROM stop_arrival s1
                      JOIN stop_arrival s2 ON s2.trip_id = s1.trip_id AND s2.seq = b.seq
                      JOIN trip t ON t.trip_id = s1.trip_id
                     WHERE t.route_id = r.route_id AND s1.seq = a.seq AND t.status = 'completed'
                       AND s1.actual_arrival IS NOT NULL AND s2.actual_arrival IS NOT NULL) AS real_min
            FROM route_stop a
            JOIN route_stop b ON b.route_id = a.route_id AND b.seq > a.seq
            JOIN route r      ON r.route_id = a.route_id
            LEFT JOIN fare_rate f ON f.route_id = r.route_id AND f.valid_to IS NULL
            WHERE a.stop_id = ? AND b.stop_id = ?
            ORDER BY km");
        $stmt->bind_param('ii', $from_stop, $to_stop);
        $stmt->execute();
        $options = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

        // fare per option, then find the quickest (real time if known, else timetable) and the cheapest
        foreach ($options as $i => $o) {
            $options[$i]['fare'] = $o['rate_per_km'] === null ? null
                : round(max($o['km'] * $o['rate_per_km'], (float)$o['min_fare']));
            $options[$i]['time'] = $o['real_min'] ?? $o['sched_min'];
        }
        $times = array_filter(array_column($options, 'time'), fn($t) => $t !== null);
        $fares = array_filter(array_column($options, 'fare'), fn($f) => $f !== null);
        $best_time = $times ? min($times) : null;
        $best_fare = $fares ? min($fares) : null;
        if (!$options) {
            $error = 'No route goes from the first stop to the second (in that direction).';
        }
    }
}

// ---------- 2. All routes ranked by real average speed (completed trips) ----------
// trip duration = actual arrival at the last stop - actual arrival at the first stop
$speeds = $conn->query(
   "SELECT r.code, r.name,
           (SELECT SUM(dist_from_prev_km) FROM route_stop WHERE route_id = r.route_id) AS km,
           AVG(TIMESTAMPDIFF(MINUTE, fs.actual_arrival, ls.actual_arrival)) AS avg_min,
           COUNT(*) AS trips
    FROM route r
    JOIN trip t ON t.route_id = r.route_id AND t.status = 'completed'
    JOIN stop_arrival fs ON fs.trip_id = t.trip_id AND fs.seq = 1
    JOIN stop_arrival ls    ON ls.trip_id  = t.trip_id
                           AND ls.seq = (SELECT MAX(seq) FROM stop_arrival WHERE trip_id = t.trip_id)
    WHERE fs.actual_arrival IS NOT NULL AND ls.actual_arrival IS NOT NULL
    GROUP BY r.route_id, r.code, r.name
    ORDER BY km / AVG(TIMESTAMPDIFF(MINUTE, fs.actual_arrival, ls.actual_arrival)) DESC"
)->fetch_all(MYSQLI_ASSOC);
$max_speed = 0;
foreach ($speeds as $i => $s) {
    $speeds[$i]['kmh'] = $s['avg_min'] > 0 ? round($s['km'] / ($s['avg_min'] / 60), 1) : 0;
    $max_speed = max($max_speed, $speeds[$i]['kmh']);
}

$page_title = 'Compare routes';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head">
  <div>
    <h1><span class="feature-tag">F2</span>Compare routes</h1>
    <p>Pick two stops to see every route that goes from the first to the second, which is quickest and which is cheapest.</p>
  </div>
  <a class="btn" href="fares.php">← Fare calculator</a>
</div>

<form method="get" class="card">
  <div class="card-body form">
    <div class="form-row">
      <div class="field"><label>From stop</label>
        <select class="input" name="from_stop">
          <?php foreach ($all_stops as $s): ?>
            <option value="<?= e($s['stop_id']) ?>" <?= $s['stop_id'] == $from_stop ? 'selected' : '' ?>><?= e($s['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field"><label>To stop</label>
        <select class="input" name="to_stop">
          <?php foreach ($all_stops as $s): ?>
            <option value="<?= e($s['stop_id']) ?>" <?= $s['stop_id'] == $to_stop ? 'selected' : '' ?>><?= e($s['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field" style="align-self:end"><button class="btn primary" type="submit">Compare</button></div>
    </div>
  </div>
</form>

<?php if ($error): ?>
  <div class="callout bad flash"><?= e($error) ?></div>
<?php elseif ($options): ?>
<div class="card">
  <div class="card-head"><h2>Routes from <?= e(array_column($all_stops, 'name', 'stop_id')[$from_stop]) ?> to <?= e(array_column($all_stops, 'name', 'stop_id')[$to_stop]) ?></h2></div>
  <div class="card-body flush table-wrap">
    <table class="t">
      <thead><tr><th>Route</th><th>Stops</th><th class="num">Distance</th><th class="num">Fare today</th><th class="num">Timetable time</th><th class="num">Real average time</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($options as $o): ?>
        <tr>
          <td><span class="code-chip"><?= e($o['code']) ?></span> <?= e($o['name']) ?></td>
          <td>stop <?= e($o['from_seq']) ?> → <?= e($o['to_seq']) ?> (<?= e($o['to_seq'] - $o['from_seq']) ?> leg<?= $o['to_seq'] - $o['from_seq'] == 1 ? '' : 's' ?>)</td>
          <td class="num"><?= e(number_format($o['km'], 2)) ?> km</td>
          <td class="num"><?= $o['fare'] === null ? '—' : 'Tk ' . e($o['fare']) ?></td>
          <td class="num"><?= $o['sched_min'] === null ? '<span class="muted">no trips yet</span>' : e(round($o['sched_min'])) . ' min' ?></td>
          <td class="num"><?= $o['real_min'] === null ? '<span class="muted">no completed trips</span>' : e(round($o['real_min'])) . ' min' ?></td>
          <td>
            <?php if ($o['time'] !== null && $o['time'] == $best_time): ?><span class="pill good">quickest</span><?php endif; ?>
            <?php if ($o['fare'] !== null && $o['fare'] == $best_fare): ?><span class="pill info">cheapest</span><?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>

<div class="card">
  <div class="card-head"><div><h2>All routes by real average speed</h2><p>Route length ÷ average actual time from the first to the last stop, over completed trips.</p></div></div>
  <div class="card-body">
    <?php if (!$speeds): ?><p class="muted">No completed trips yet.</p><?php endif; ?>
    <?php foreach ($speeds as $s): ?>
      <div style="display:grid; grid-template-columns: 200px 1fr 120px; gap:10px; align-items:center; margin-bottom:8px">
        <div><span class="code-chip"><?= e($s['code']) ?></span> <span class="small"><?= e($s['name']) ?></span></div>
        <div style="background:var(--surface-2); border-radius:6px; height:14px">
          <div style="width:<?= $max_speed ? round($s['kmh'] / $max_speed * 100) : 0 ?>%; height:14px; border-radius:6px; background:var(--teal)"></div>
        </div>
        <div class="small"><b><?= e($s['kmh']) ?> km/h</b> · <?= e($s['trips']) ?> trip(s)</div>
      </div>
    <?php endforeach; ?>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
