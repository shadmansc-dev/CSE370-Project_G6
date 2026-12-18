<?php
// overview.php — F9 Daily overview (management, scheduler, depot manager). READ-ONLY:
// this page only runs SELECT queries; it never inserts, updates or deletes.
// For one day (default today): trips by status, delayed trips, buses out of service,
// drivers on duty, open complaints.
// "Delayed" = a completed trip where some stop was more than 5 minutes late. The delay of
// each trip comes from the VIEW v_trip_delay (created in cityroute.sql).
// Tables/views used: v_trip_delay, trip, route, bus, driver, depot, complaint
require __DIR__ . '/config/db.php';
require __DIR__ . '/includes/auth.php';
$user = require_login(['management', 'scheduler', 'depot']);

const LATE_MINUTES = 5;
$day = $_GET['day'] ?? date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) { $day = date('Y-m-d'); }
$late = LATE_MINUTES;

// ---------- 1. Counts for the day (one query, conditional sums) ----------
// SUM(condition) counts the rows where the condition is true (true = 1, false = 0).
$stmt = $conn->prepare(
    "SELECT COUNT(*) AS total,
            COALESCE(SUM(status = 'scheduled'), 0) AS scheduled,
            COALESCE(SUM(status = 'completed'), 0) AS completed,
            COALESCE(SUM(status = 'completed' AND max_delay_min > ?), 0) AS late_count,
            COALESCE(SUM(status = 'cancelled'), 0) AS cancelled
     FROM v_trip_delay
     WHERE DATE(sched_start) = ?");
$stmt->bind_param('is', $late, $day);
$stmt->execute();
$c = $stmt->get_result()->fetch_assoc();

// ---------- 2. The day's trips with their worst delay ----------
$stmt = $conn->prepare(
    "SELECT v.trip_id, v.sched_start, v.sched_end, v.status, v.max_delay_min,
            r.code, b.reg_no, d.name AS driver_name
     FROM v_trip_delay v
     JOIN route r  ON r.route_id  = v.route_id
     JOIN bus b    ON b.bus_id    = v.bus_id
     JOIN driver d ON d.driver_id = v.driver_id
     WHERE DATE(v.sched_start) = ?
     ORDER BY v.sched_start");
$stmt->bind_param('s', $day);
$stmt->execute();
$trips = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// ---------- 3. Buses out of service (status is not active) ----------
$out = $conn->query(
    "SELECT b.reg_no, b.model, b.status, dp.name AS depot_name
     FROM bus b JOIN depot dp ON dp.depot_id = b.depot_id
     WHERE b.status <> 'active' ORDER BY b.status, b.reg_no"
)->fetch_all(MYSQLI_ASSOC);

// ---------- 4. Drivers on duty: at least one non-cancelled trip that day ----------
$stmt = $conn->prepare(
    "SELECT d.name, COUNT(*) AS trips, MIN(t.sched_start) AS first_start, MAX(t.sched_end) AS last_end
     FROM trip t JOIN driver d ON d.driver_id = t.driver_id
     WHERE DATE(t.sched_start) = ? AND t.status <> 'cancelled'
     GROUP BY d.driver_id, d.name ORDER BY first_start");
$stmt->bind_param('s', $day);
$stmt->execute();
$on_duty = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$open_complaints = $conn->query("SELECT COUNT(*) FROM complaint WHERE status = 'open'")->fetch_row()[0];

$page_title = 'Daily overview';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head">
  <div>
    <h1><span class="feature-tag">F9</span>Daily overview</h1>
    <p>A read-only summary of one day. A completed trip counts as delayed if any stop was more than <?= LATE_MINUTES ?> minutes late.</p>
  </div>
  <form method="get" class="acts">
    <input class="input" type="date" name="day" value="<?= e($day) ?>" style="width:auto; height:34px">
    <button class="btn" type="submit">Show day</button>
    <a class="btn ghost" href="overview.php">Today</a>
  </form>
</div>

<div class="kpis">
  <div class="kpi"><div class="label">Trips</div><div class="value"><?= e($c['total']) ?></div></div>
  <div class="kpi"><div class="label">Scheduled</div><div class="value"><?= e($c['scheduled']) ?></div></div>
  <div class="kpi"><div class="label">Completed</div><div class="value" style="color:var(--good)"><?= e($c['completed']) ?></div></div>
  <div class="kpi"><div class="label">Delayed</div><div class="value" style="color:var(--warn)"><?= e($c['late_count']) ?></div></div>
  <div class="kpi"><div class="label">Cancelled</div><div class="value" style="color:var(--bad)"><?= e($c['cancelled']) ?></div></div>
  <div class="kpi"><div class="label">Open complaints</div><div class="value"><?= e($open_complaints) ?></div></div>
</div>

<div class="card">
  <div class="card-head"><h2>Trips on <?= e($day) ?></h2></div>
  <div class="card-body flush table-wrap">
    <table class="t">
      <thead><tr><th>#</th><th>Time</th><th>Route</th><th>Bus</th><th>Driver</th><th>Status</th><th class="num">Worst delay</th></tr></thead>
      <tbody>
      <?php foreach ($trips as $t): ?>
        <tr><td><?= e($t['trip_id']) ?></td><td><?= e(substr($t['sched_start'], 11, 5)) ?>–<?= e(substr($t['sched_end'], 11, 5)) ?></td>
            <td><span class="code-chip"><?= e($t['code']) ?></span></td><td class="small"><?= e(substr($t['reg_no'], -7)) ?></td><td><?= e($t['driver_name']) ?></td>
            <td><span class="pill <?= ['scheduled' => 'info', 'completed' => 'good', 'cancelled' => 'neutral'][$t['status']] ?>"><?= e($t['status']) ?></span></td>
            <td class="num"><?php if ($t['max_delay_min'] === null): ?>—<?php else: ?><span class="pill <?= $t['max_delay_min'] > LATE_MINUTES ? 'bad' : 'good' ?>"><?= e($t['max_delay_min']) ?> min</span><?php endif; ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$trips): ?><tr><td colspan="7" class="muted">No trips on this day. (Sample trips are on 2026-11-20, 2026-11-21 and 2026-12-28.)</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="grid g2">
  <div class="card">
    <div class="card-head"><h2>Buses out of service</h2></div>
    <div class="card-body flush table-wrap">
      <table class="t">
        <thead><tr><th>Bus</th><th>Depot</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($out as $b): ?>
          <tr><td><b><?= e($b['reg_no']) ?></b> <span class="muted small"><?= e($b['model']) ?></span></td><td><?= e($b['depot_name']) ?></td>
              <td><span class="pill <?= $b['status'] === 'maintenance' ? 'warn' : 'neutral' ?>"><?= e($b['status']) ?></span></td></tr>
        <?php endforeach; ?>
        <?php if (!$out): ?><tr><td colspan="3" class="muted">Every bus is active.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
  <div class="card">
    <div class="card-head"><h2>Drivers on duty</h2></div>
    <div class="card-body flush table-wrap">
      <table class="t">
        <thead><tr><th>Driver</th><th class="num">Trips</th><th>From</th><th>To</th></tr></thead>
        <tbody>
        <?php foreach ($on_duty as $d): ?>
          <tr><td><b><?= e($d['name']) ?></b></td><td class="num"><?= e($d['trips']) ?></td><td><?= e(substr($d['first_start'], 11, 5)) ?></td><td><?= e(substr($d['last_end'], 11, 5)) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$on_duty): ?><tr><td colspan="4" class="muted">No driver has a trip on this day.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
