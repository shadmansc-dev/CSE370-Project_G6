<?php
// trips.php — F7 Trip scheduling (scheduler): list trips, create a trip, cancel a trip.
// Tables used: trip, route, route_stop, bus, driver, stop_arrival
//
// The conflict checks are done by the DATABASE (trigger trg_trip_bi / trg_trip_bu,
// procedure check_trip in cityroute.sql):
//   bus not active, bus busy, driver busy, driver on leave, licence expired.
// PHP only catches the error and shows its message.
require __DIR__ . '/config/db.php';
require __DIR__ . '/includes/auth.php';
$user = require_login(['scheduler']);

// ---------- 1. Handle the forms ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // 1a. Create a trip + its stop-by-stop times (one transaction)
    if ($action === 'create') {
        $route_id  = (int)$_POST['route_id'];
        $bus_id    = (int)$_POST['bus_id'];
        $driver_id = (int)$_POST['driver_id'];
        $start     = $_POST['trip_date'] . ' ' . $_POST['start_time'] . ':00';
        $end       = $_POST['trip_date'] . ' ' . $_POST['end_time'] . ':00';

        if ($end <= $start) {
            flash_and_go('error', 'End time must be after start time.', 'trips.php');
        }

        $conn->begin_transaction();
        try {
            // a) the trip — the trigger checks all conflict rules here
            $stmt = $conn->prepare("INSERT INTO trip (route_id, bus_id, driver_id, sched_start, sched_end, status, fare_revenue, created_by)
                                    VALUES (?, ?, ?, ?, ?, 'scheduled', 0, ?)");
            $stmt->bind_param('iiissi', $route_id, $bus_id, $driver_id, $start, $end, $user['user_id']);
            $stmt->execute();
            $trip_id = $conn->insert_id;

            // b) one stop_arrival row per stop of the route (weak entity, key = trip_id + seq).
            //    The planned time at each stop is spread by distance:
            //    time at stop = start + (km from first stop / total km) * trip length
            $stmt = $conn->prepare('SELECT seq, SUM(dist_from_prev_km) OVER (ORDER BY seq) AS km_from_start
                                    FROM route_stop WHERE route_id = ? ORDER BY seq');
            $stmt->bind_param('i', $route_id);
            $stmt->execute();
            $stops = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

            $total_km = (float)end($stops)['km_from_start'];
            $minutes  = (strtotime($end) - strtotime($start)) / 60;

            $ins = $conn->prepare('INSERT INTO stop_arrival (trip_id, seq, sched_arrival) VALUES (?, ?, ?)');
            foreach ($stops as $s) {
                $offset = $total_km > 0 ? round($minutes * $s['km_from_start'] / $total_km) : 0;
                $arrival = date('Y-m-d H:i:s', strtotime($start) + $offset * 60);
                $ins->bind_param('iis', $trip_id, $s['seq'], $arrival);
                $ins->execute();
            }

            $conn->commit();
            flash_and_go('success', "Trip #$trip_id scheduled with " . count($stops) . ' stops.', "trip_view.php?id=$trip_id");
        } catch (mysqli_sql_exception $ex) {
            $conn->rollback();
            flash_and_go('error', 'Trip refused: ' . db_error_text($ex), 'trips.php');
        }
    }

    // 1b. Cancel a scheduled trip (an UPDATE; a cancelled trip no longer blocks the bus or driver)
    if ($action === 'cancel') {
        $trip_id = (int)$_POST['trip_id'];
        $stmt = $conn->prepare("UPDATE trip SET status = 'cancelled' WHERE trip_id = ? AND status = 'scheduled'");
        $stmt->bind_param('i', $trip_id);
        $stmt->execute();
        flash_and_go('success', "Trip #$trip_id cancelled.", 'trips.php');
    }
}

// ---------- 2. Read data for the page ----------
$trips = $conn->query(
    "SELECT t.trip_id, t.sched_start, t.sched_end, t.status,
            r.code AS route_code, b.reg_no, d.name AS driver_name
     FROM trip t
     JOIN route r  ON r.route_id  = t.route_id
     JOIN bus b    ON b.bus_id    = t.bus_id
     JOIN driver d ON d.driver_id = t.driver_id
     ORDER BY t.sched_start DESC"
)->fetch_all(MYSQLI_ASSOC);

$routes  = $conn->query('SELECT route_id, code, name FROM route ORDER BY code')->fetch_all(MYSQLI_ASSOC);
$buses   = $conn->query('SELECT bus_id, reg_no, status FROM bus ORDER BY reg_no')->fetch_all(MYSQLI_ASSOC);
$drivers = $conn->query('SELECT driver_id, name, licence_expiry FROM driver ORDER BY name')->fetch_all(MYSQLI_ASSOC);

$page_title = 'Trip scheduling';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head">
  <div>
    <h1><span class="feature-tag">F7</span>Trip scheduling</h1>
    <p>Pick a route, bus, driver and time. The database refuses the trip if the bus is not active, the bus or driver is already busy, the driver is on leave, or the licence has expired.</p>
  </div>
</div>

<div class="grid g-side-l">
  <form method="post" class="card">
    <div class="card-head"><h2>Schedule a trip</h2></div>
    <div class="card-body form">
      <input type="hidden" name="action" value="create">
      <div class="field"><label>Route</label>
        <select class="input" name="route_id">
          <?php foreach ($routes as $r): ?>
            <option value="<?= e($r['route_id']) ?>"><?= e($r['code'] . ' — ' . $r['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field"><label>Bus</label>
        <select class="input" name="bus_id">
          <?php foreach ($buses as $b): ?>
            <option value="<?= e($b['bus_id']) ?>"><?= e($b['reg_no'] . ' (' . $b['status'] . ')') ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field"><label>Driver</label>
        <select class="input" name="driver_id">
          <?php foreach ($drivers as $d): ?>
            <option value="<?= e($d['driver_id']) ?>"><?= e($d['name'] . ' (licence to ' . $d['licence_expiry'] . ')') ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field"><label>Date</label><input class="input" type="date" name="trip_date" required value="<?= date('Y-m-d', strtotime('+1 day')) ?>"></div>
      <div class="form-row">
        <div class="field"><label>Start</label><input class="input" type="time" name="start_time" required value="08:00"></div>
        <div class="field"><label>End</label><input class="input" type="time" name="end_time" required value="08:50"></div>
      </div>
      <button class="btn primary" type="submit">Schedule trip</button>
      <span class="hint small muted">Every bus and driver is listed on purpose: pick one that is not allowed and the database tells you why.</span>
    </div>
  </form>

  <div class="card">
    <div class="card-head"><h2>Trips</h2></div>
    <div class="card-body flush table-wrap">
      <table class="t">
        <thead><tr><th>#</th><th>Route</th><th>Bus</th><th>Driver</th><th>Start</th><th>End</th><th>Status</th><th></th></tr></thead>
        <tbody>
        <?php $pill = ['scheduled' => 'info', 'completed' => 'good', 'cancelled' => 'neutral']; ?>
        <?php foreach ($trips as $t): ?>
          <tr>
            <td><?= e($t['trip_id']) ?></td>
            <td><span class="code-chip"><?= e($t['route_code']) ?></span></td>
            <td class="small nowrap"><?= e(substr($t['reg_no'], -7)) ?></td>
            <td><?= e($t['driver_name']) ?></td>
            <td class="nowrap"><?= e(substr($t['sched_start'], 0, 16)) ?></td>
            <td class="nowrap"><?= e(substr($t['sched_end'], 11, 5)) ?></td>
            <td><span class="pill <?= $pill[$t['status']] ?>"><?= e($t['status']) ?></span></td>
            <td class="acts-cell"><div class="acts">
              <a class="btn sm" href="trip_view.php?id=<?= e($t['trip_id']) ?>">Open</a>
              <?php if ($t['status'] === 'scheduled'): ?>
                <form method="post" class="inline" onsubmit="return confirm('Cancel this trip?')">
                  <input type="hidden" name="action" value="cancel">
                  <input type="hidden" name="trip_id" value="<?= e($t['trip_id']) ?>">
                  <button class="btn sm danger" type="submit">Cancel</button>
                </form>
              <?php endif; ?>
            </div></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
