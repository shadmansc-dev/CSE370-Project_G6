<?php
// revenue.php — F3 Revenue and passenger load (management).
//   * revenue per route, by day or by month, for a date range (completed trips)
//   * load per trip = peak number of people on the bus / bus capacity
//   * trips whose time has passed but whose results are not recorded yet -> trip_results.php
// Read-only page. Tables used: trip, route, bus, stop_arrival
require __DIR__ . '/config/db.php';
require __DIR__ . '/includes/auth.php';
$user = require_login(['management']);

// ---------- 1. Filters (GET) ----------
$from = $_GET['from'] ?? date('Y-m-d', strtotime('-60 days'));
$to   = $_GET['to']   ?? date('Y-m-d');
$by   = (($_GET['by'] ?? 'day') === 'month') ? 'month' : 'day';      // only these two values
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) { $from = date('Y-m-d', strtotime('-60 days')); }
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to))   { $to = date('Y-m-d'); }

// The grouping column. It is chosen from two FIXED texts (never from user input),
// so it is safe to put into the SQL text.
$period_sql = ($by === 'month') ? "DATE_FORMAT(t.sched_start, '%Y-%m')" : 'DATE(t.sched_start)';

// ---------- 2. Peak on board per trip (used by both tables) ----------
// on_bus after each stop = running total of (boarded - departed) along the stops: a WINDOW FUNCTION.
// peak = the highest on_bus of the trip.
$peak_cte = "WITH on_board AS (
                 SELECT sa.trip_id, sa.seq,
                        SUM(sa.boarded - sa.departed) OVER (PARTITION BY sa.trip_id ORDER BY sa.seq) AS on_bus
                 FROM stop_arrival sa),
             peak AS (
                 SELECT trip_id, MAX(on_bus) AS peak_on_bus FROM on_board GROUP BY trip_id)";

// ---------- 3. Revenue and average load per route per period ----------
$stmt = $conn->prepare(
    "$peak_cte
     SELECT r.code, r.name, $period_sql AS period,
            COUNT(*)                AS trips,
            SUM(t.fare_revenue)     AS revenue,
            ROUND(AVG(p.peak_on_bus / b.capacity * 100), 1) AS avg_load_pct
     FROM trip t
     JOIN route r  ON r.route_id = t.route_id
     JOIN bus b    ON b.bus_id   = t.bus_id
     LEFT JOIN peak p ON p.trip_id = t.trip_id
     WHERE t.status = 'completed' AND DATE(t.sched_start) BETWEEN ? AND ?
     GROUP BY r.route_id, r.code, r.name, period
     ORDER BY period, r.code");
$stmt->bind_param('ss', $from, $to);
$stmt->execute();
$rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$total_revenue = array_sum(array_column($rows, 'revenue'));
$total_trips   = array_sum(array_column($rows, 'trips'));

// ---------- 4. Load of each completed trip ----------
$stmt = $conn->prepare(
    "$peak_cte
     SELECT t.trip_id, t.sched_start, t.fare_revenue, r.code, b.reg_no, b.capacity, p.peak_on_bus,
            ROUND(p.peak_on_bus / b.capacity * 100, 1) AS load_pct
     FROM trip t
     JOIN route r ON r.route_id = t.route_id
     JOIN bus b   ON b.bus_id   = t.bus_id
     LEFT JOIN peak p ON p.trip_id = t.trip_id
     WHERE t.status = 'completed' AND DATE(t.sched_start) BETWEEN ? AND ?
     ORDER BY t.sched_start DESC");
$stmt->bind_param('ss', $from, $to);
$stmt->execute();
$trips = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// ---------- 5. Trips that have started but have no results yet ----------
$waiting = $conn->query(
    "SELECT t.trip_id, t.sched_start, r.code, b.reg_no, d.name AS driver_name
     FROM trip t
     JOIN route r  ON r.route_id  = t.route_id
     JOIN bus b    ON b.bus_id    = t.bus_id
     JOIN driver d ON d.driver_id = t.driver_id
     WHERE t.status = 'scheduled' AND t.sched_start <= NOW()
     ORDER BY t.sched_start"
)->fetch_all(MYSQLI_ASSOC);

$page_title = 'Revenue & load';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head">
  <div>
    <h1><span class="feature-tag">F3</span>Revenue and passenger load</h1>
    <p>Revenue per route by day or month. Load = the most people on the bus at once ÷ the bus's seats.</p>
  </div>
</div>

<form method="get" class="card">
  <div class="card-body form">
    <div class="form-row">
      <div class="field"><label>From</label><input class="input" type="date" name="from" value="<?= e($from) ?>"></div>
      <div class="field"><label>To</label><input class="input" type="date" name="to" value="<?= e($to) ?>"></div>
      <div class="field"><label>Group by</label>
        <select class="input" name="by">
          <option value="day" <?= $by === 'day' ? 'selected' : '' ?>>day</option>
          <option value="month" <?= $by === 'month' ? 'selected' : '' ?>>month</option>
        </select>
      </div>
      <div class="field" style="align-self:end"><button class="btn primary" type="submit">Show report</button></div>
    </div>
  </div>
</form>

<div class="kpis">
  <div class="kpi"><div class="label">Completed trips</div><div class="value"><?= e($total_trips) ?></div></div>
  <div class="kpi"><div class="label">Revenue</div><div class="value">Tk <?= e(number_format($total_revenue, 2)) ?></div></div>
  <div class="kpi"><div class="label">Waiting for results</div><div class="value"><?= count($waiting) ?></div></div>
</div>

<?php if ($waiting): ?>
<div class="card">
  <div class="card-head"><div><h2>Trips waiting for results</h2><p>These trips have started. Record the passengers and revenue to complete them.</p></div></div>
  <div class="card-body flush table-wrap">
    <table class="t">
      <thead><tr><th>#</th><th>Start</th><th>Route</th><th>Bus</th><th>Driver</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($waiting as $w): ?>
        <tr><td><?= e($w['trip_id']) ?></td><td><?= e(substr($w['sched_start'], 0, 16)) ?></td><td><span class="code-chip"><?= e($w['code']) ?></span></td>
            <td class="small"><?= e($w['reg_no']) ?></td><td><?= e($w['driver_name']) ?></td>
            <td><a class="btn sm primary" href="trip_results.php?id=<?= e($w['trip_id']) ?>">Record results</a></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>

<div class="card">
  <div class="card-head"><h2>Revenue per route, by <?= e($by) ?></h2></div>
  <div class="card-body flush table-wrap">
    <table class="t">
      <thead><tr><th><?= $by === 'month' ? 'Month' : 'Day' ?></th><th>Route</th><th class="num">Trips</th><th class="num">Revenue</th><th class="num">Average load</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr><td><?= e($r['period']) ?></td><td><span class="code-chip"><?= e($r['code']) ?></span> <?= e($r['name']) ?></td>
            <td class="num"><?= e($r['trips']) ?></td><td class="num">Tk <?= e(number_format($r['revenue'], 2)) ?></td>
            <td class="num"><?= $r['avg_load_pct'] === null ? '—' : e($r['avg_load_pct']) . '%' ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?><tr><td colspan="5" class="muted">No completed trips in this period.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="card">
  <div class="card-head"><h2>Load of each completed trip</h2></div>
  <div class="card-body flush table-wrap">
    <table class="t">
      <thead><tr><th>#</th><th>Start</th><th>Route</th><th>Bus</th><th class="num">Seats</th><th class="num">Peak on board</th><th class="num">Load</th><th class="num">Revenue</th></tr></thead>
      <tbody>
      <?php foreach ($trips as $t): ?>
        <tr><td><?= e($t['trip_id']) ?></td><td><?= e(substr($t['sched_start'], 0, 16)) ?></td><td><span class="code-chip"><?= e($t['code']) ?></span></td>
            <td class="small"><?= e($t['reg_no']) ?></td><td class="num"><?= e($t['capacity']) ?></td><td class="num"><?= e($t['peak_on_bus'] ?? '—') ?></td>
            <td class="num"><?php if ($t['load_pct'] !== null): ?><span class="pill <?= $t['load_pct'] > 100 ? 'bad' : ($t['load_pct'] >= 80 ? 'warn' : 'good') ?>"><?= e($t['load_pct']) ?>%</span><?php else: ?>—<?php endif; ?></td>
            <td class="num">Tk <?= e(number_format($t['fare_revenue'], 2)) ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
