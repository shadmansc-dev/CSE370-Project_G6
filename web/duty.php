<?php
// duty.php — F8 Driver duty rules (scheduler and management). Read-only page.
//   * the two rules (fixed values, checked by the database in procedure check_trip)
//   * hours of every driver on a chosen day
//   * violations report: any driver-day that breaks a rule (catches old data)
// Tables used: driver, trip
require __DIR__ . '/config/db.php';
require __DIR__ . '/includes/auth.php';
$user = require_login(['scheduler', 'management']);

// The rule values. They are fixed numbers (the lecturer asked to remove the SETTINGS table),
// and the SAME numbers are written in the trigger procedure check_trip (rules 6 and 7).
const MAX_HOURS_PER_DAY = 8;
const MIN_REST_HOURS    = 10;

$day = $_GET['day'] ?? date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) { $day = date('Y-m-d'); }

// ---------- 1. Hours of each driver on the chosen day (cancelled trips don't count) ----------
// LEFT JOIN keeps drivers with no trips that day (0 hours).
$stmt = $conn->prepare(
    "SELECT d.driver_id, d.name,
            COUNT(t.trip_id) AS trips,
            COALESCE(SUM(TIMESTAMPDIFF(MINUTE, t.sched_start, t.sched_end)), 0) AS minutes,
            MIN(t.sched_start) AS first_start, MAX(t.sched_end) AS last_end
     FROM driver d
     LEFT JOIN trip t ON t.driver_id = d.driver_id AND t.status <> 'cancelled'
                     AND DATE(t.sched_start) = ?
     GROUP BY d.driver_id, d.name
     ORDER BY minutes DESC, d.name");
$stmt->bind_param('s', $day);
$stmt->execute();
$hours = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// ---------- 2. Violations report ----------
// days  = one row per driver per day: hours worked, first start, last end
// gaps  = LAG() brings the PREVIOUS working day's last end onto the same row
// a row is a violation if hours > 8 or the rest since the previous day's last trip < 10 h
$max_min  = MAX_HOURS_PER_DAY * 60;
$rest_min = MIN_REST_HOURS * 60;
$stmt = $conn->prepare(
    "WITH days AS (
         SELECT driver_id, DATE(sched_start) AS work_day,
                SUM(TIMESTAMPDIFF(MINUTE, sched_start, sched_end)) AS minutes,
                MIN(sched_start) AS first_start, MAX(sched_end) AS last_end
         FROM trip WHERE status <> 'cancelled'
         GROUP BY driver_id, DATE(sched_start)
     ),
     gaps AS (
         SELECT days.*, LAG(last_end) OVER (PARTITION BY driver_id ORDER BY work_day) AS prev_end
         FROM days
     )
     SELECT d.name, g.work_day, g.minutes, g.prev_end, g.first_start,
            TIMESTAMPDIFF(MINUTE, g.prev_end, g.first_start) AS rest_min
     FROM gaps g JOIN driver d ON d.driver_id = g.driver_id
     WHERE g.minutes > ? OR TIMESTAMPDIFF(MINUTE, g.prev_end, g.first_start) < ?
     ORDER BY g.work_day DESC");
$stmt->bind_param('ii', $max_min, $rest_min);
$stmt->execute();
$violations = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$page_title = 'Driver duty';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head">
  <div>
    <h1><span class="feature-tag">F8</span>Driver duty rules</h1>
    <p>The database refuses any new or changed trip that breaks these rules (procedure <code>check_trip</code>, rules 6 and 7).</p>
  </div>
</div>

<div class="kpis">
  <div class="kpi"><div class="label">Max working hours per day</div><div class="value"><?= MAX_HOURS_PER_DAY ?> h</div></div>
  <div class="kpi"><div class="label">Min rest between shifts</div><div class="value"><?= MIN_REST_HOURS ?> h</div></div>
  <div class="kpi"><div class="label">Violations found</div><div class="value" style="color:<?= $violations ? 'var(--bad)' : 'inherit' ?>"><?= count($violations) ?></div></div>
</div>

<div class="card">
  <div class="card-head">
    <h2>Hours on <?= e($day) ?></h2>
    <form method="get" class="acts"><input class="input" type="date" name="day" value="<?= e($day) ?>" style="width:auto; height:32px"><button class="btn sm" type="submit">Show</button></form>
  </div>
  <div class="card-body flush table-wrap">
    <table class="t">
      <thead><tr><th>Driver</th><th class="num">Trips</th><th class="num">Hours</th><th>First start</th><th>Last end</th><th class="num">Hours left today</th></tr></thead>
      <tbody>
      <?php foreach ($hours as $h): $hrs = round($h['minutes'] / 60, 2); ?>
        <tr><td><b><?= e($h['name']) ?></b></td><td class="num"><?= e($h['trips']) ?></td><td class="num"><?= e($hrs) ?></td>
            <td><?= $h['first_start'] ? e(substr($h['first_start'], 11, 5)) : '—' ?></td><td><?= $h['last_end'] ? e(substr($h['last_end'], 11, 5)) : '—' ?></td>
            <td class="num"><?= e(max(0, MAX_HOURS_PER_DAY - $hrs)) ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="card">
  <div class="card-head"><div><h2>Violations</h2><p>Driver-days that break a rule, for example old trips saved before a rule was added, or completed trips that ran differently.</p></div></div>
  <div class="card-body flush table-wrap">
    <table class="t">
      <thead><tr><th>Driver</th><th>Day</th><th class="num">Hours</th><th>Previous day's last end</th><th class="num">Rest (h)</th><th>Broken rule</th></tr></thead>
      <tbody>
      <?php foreach ($violations as $v): ?>
        <tr><td><b><?= e($v['name']) ?></b></td><td><?= e($v['work_day']) ?></td><td class="num"><?= e(round($v['minutes'] / 60, 2)) ?></td>
            <td><?= e($v['prev_end'] ?? '—') ?></td><td class="num"><?= $v['rest_min'] === null ? '—' : e(round($v['rest_min'] / 60, 1)) ?></td>
            <td>
              <?php if ($v['minutes'] > $max_min): ?><span class="pill bad">over <?= MAX_HOURS_PER_DAY ?> h</span><?php endif; ?>
              <?php if ($v['rest_min'] !== null && $v['rest_min'] < $rest_min): ?><span class="pill bad">rest under <?= MIN_REST_HOURS ?> h</span><?php endif; ?>
            </td></tr>
      <?php endforeach; ?>
      <?php if (!$violations): ?><tr><td colspan="6" class="muted">No violations: every driver-day follows both rules.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
