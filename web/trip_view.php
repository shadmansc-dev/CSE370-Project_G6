<?php
// trip_view.php — F7 Trip scheduling (scheduler): one trip in detail.
//   * its stop-by-stop planned times (stop_arrival)
//   * change the bus or driver -> an UPDATE, so the trigger trg_trip_bu checks the rules again
// Tables used: trip, route, bus, driver, stop_arrival, route_stop, stop
require __DIR__ . '/config/db.php';
require __DIR__ . '/includes/auth.php';
$user = require_login(['scheduler']);

$trip_id = (int)($_GET['id'] ?? 0);
$here = "trip_view.php?id=$trip_id";

// ---------- 1. Change bus / driver (UPDATE -> checked by trg_trip_bu) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $bus_id    = (int)$_POST['bus_id'];
    $driver_id = (int)$_POST['driver_id'];
    try {
        $stmt = $conn->prepare("UPDATE trip SET bus_id = ?, driver_id = ?
                                WHERE trip_id = ? AND status = 'scheduled'");
        $stmt->bind_param('iii', $bus_id, $driver_id, $trip_id);
        $stmt->execute();
        flash_and_go('success', 'Trip updated.', $here);
    } catch (mysqli_sql_exception $ex) {
        flash_and_go('error', 'Change refused: ' . db_error_text($ex), $here);
    }
}

// ---------- 2. Read the trip ----------
$stmt = $conn->prepare('SELECT t.*, r.code AS route_code, r.name AS route_name,
                               b.reg_no, d.name AS driver_name
                        FROM trip t
                        JOIN route r  ON r.route_id  = t.route_id
                        JOIN bus b    ON b.bus_id    = t.bus_id
                        JOIN driver d ON d.driver_id = t.driver_id
                        WHERE t.trip_id = ?');
$stmt->bind_param('i', $trip_id);
$stmt->execute();
$trip = $stmt->get_result()->fetch_assoc();
if (!$trip) {
    flash_and_go('error', 'Trip not found.', 'trips.php');
}

// Stop times: stop_arrival joined to the route's stop list by seq to get each stop's name
$stmt = $conn->prepare('SELECT sa.seq, s.name AS stop_name, sa.sched_arrival, sa.actual_arrival, sa.boarded, sa.departed
                        FROM stop_arrival sa
                        JOIN trip t        ON t.trip_id = sa.trip_id
                        JOIN route_stop rs ON rs.route_id = t.route_id AND rs.seq = sa.seq
                        JOIN stop s        ON s.stop_id = rs.stop_id
                        WHERE sa.trip_id = ?
                        ORDER BY sa.seq');
$stmt->bind_param('i', $trip_id);
$stmt->execute();
$arrivals = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$buses   = $conn->query('SELECT bus_id, reg_no, status FROM bus ORDER BY reg_no')->fetch_all(MYSQLI_ASSOC);
$drivers = $conn->query('SELECT driver_id, name FROM driver ORDER BY name')->fetch_all(MYSQLI_ASSOC);

$page_title = 'Trip details';
require __DIR__ . '/includes/header.php';
?>
<p><a href="trips.php">← All trips</a></p>
<div class="page-head">
  <div>
    <h1>Trip #<?= e($trip['trip_id']) ?> <span class="code-chip"><?= e($trip['route_code']) ?></span> <?= e($trip['route_name']) ?></h1>
    <p><?= e($trip['sched_start']) ?> → <?= e(substr($trip['sched_end'], 11)) ?> · bus <b><?= e($trip['reg_no']) ?></b> · driver <b><?= e($trip['driver_name']) ?></b> ·
       <span class="pill <?= ['scheduled' => 'info', 'completed' => 'good', 'cancelled' => 'neutral'][$trip['status']] ?>"><?= e($trip['status']) ?></span></p>
  </div>
</div>

<div class="grid g-side">
  <div class="card">
    <div class="card-head"><div><h2>Stop-by-stop times</h2><p>STOP_ARRIVAL rows of this trip (weak entity, key = trip + seq).</p></div></div>
    <div class="card-body flush table-wrap">
      <table class="t">
        <thead><tr><th>#</th><th>Stop</th><th>Planned</th><th>Actual</th><th class="num">Boarded</th><th class="num">Departed</th></tr></thead>
        <tbody>
        <?php foreach ($arrivals as $a): ?>
          <tr>
            <td><?= e($a['seq']) ?></td>
            <td><b><?= e($a['stop_name']) ?></b></td>
            <td><?= e(substr($a['sched_arrival'], 11, 5)) ?></td>
            <td><?= $a['actual_arrival'] ? e(substr($a['actual_arrival'], 11, 5)) : '—' ?></td>
            <td class="num"><?= e($a['boarded']) ?></td>
            <td class="num"><?= e($a['departed']) ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$arrivals): ?><tr><td colspan="6" class="muted">No stop times for this trip.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <?php if ($trip['status'] === 'scheduled'): ?>
  <form method="post" class="card">
    <div class="card-head"><div><h2>Change bus or driver</h2><p>This is an UPDATE, so the trigger checks all the rules again.</p></div></div>
    <div class="card-body form">
      <div class="field"><label>Bus</label>
        <select class="input" name="bus_id">
          <?php foreach ($buses as $b): ?>
            <option value="<?= e($b['bus_id']) ?>" <?= $b['bus_id'] == $trip['bus_id'] ? 'selected' : '' ?>><?= e($b['reg_no'] . ' (' . $b['status'] . ')') ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field"><label>Driver</label>
        <select class="input" name="driver_id">
          <?php foreach ($drivers as $d): ?>
            <option value="<?= e($d['driver_id']) ?>" <?= $d['driver_id'] == $trip['driver_id'] ? 'selected' : '' ?>><?= e($d['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <button class="btn primary" type="submit">Save change</button>
    </div>
  </form>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
