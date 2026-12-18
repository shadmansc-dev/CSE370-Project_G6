<?php
// trip_results.php — F3 Revenue and passenger load (management): record what happened on a trip.
// For each stop: actual arrival time, people who boarded, people who got off (departed).
// Plus the fare revenue. Saving marks the trip 'completed'.
// Checks (PHP): counts not negative, nobody gets off who isn't on the bus (on board never
// below 0), everyone is off at the last stop, times in order and not before the trip start.
// Tables used: trip, stop_arrival, route_stop, stop, route, bus
require __DIR__ . '/config/db.php';
require __DIR__ . '/includes/auth.php';
$user = require_login(['management']);

$trip_id = (int)($_GET['id'] ?? 0);
$here = "trip_results.php?id=$trip_id";

// ---------- 0. Load the trip: it must be scheduled and already started ----------
$stmt = $conn->prepare("SELECT t.*, r.code, r.name AS route_name, b.reg_no, b.capacity
                        FROM trip t JOIN route r ON r.route_id = t.route_id JOIN bus b ON b.bus_id = t.bus_id
                        WHERE t.trip_id = ? AND t.status = 'scheduled' AND t.sched_start <= NOW()");
$stmt->bind_param('i', $trip_id);
$stmt->execute();
$trip = $stmt->get_result()->fetch_assoc();
if (!$trip) {
    flash_and_go('error', 'That trip cannot take results (not started yet, or already completed/cancelled).', 'revenue.php');
}

// The trip's stops: its stop_arrival rows, with the stop names through the route
$stmt = $conn->prepare('SELECT sa.seq, s.name, sa.sched_arrival
                        FROM stop_arrival sa
                        JOIN route_stop rs ON rs.route_id = ? AND rs.seq = sa.seq
                        JOIN stop s ON s.stop_id = rs.stop_id
                        WHERE sa.trip_id = ? ORDER BY sa.seq');
$stmt->bind_param('ii', $trip['route_id'], $trip_id);
$stmt->execute();
$stops = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$trip_date = substr($trip['sched_start'], 0, 10);

// ---------- 1. Save the results ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $revenue = (float)$_POST['fare_revenue'];
    $rows = [];                       // checked values per stop
    $on_bus = 0;                      // running count of people on the bus
    $last_time = $trip['sched_start'];
    $n = count($stops);

    foreach ($stops as $i => $s) {
        $seq      = (int)$s['seq'];
        $boarded  = (int)($_POST['boarded'][$seq] ?? -1);
        $departed = (int)($_POST['departed'][$seq] ?? -1);
        $actual   = $trip_date . ' ' . ($_POST['actual'][$seq] ?? '') . ':00';

        if ($boarded < 0 || $departed < 0) {
            flash_and_go('error', "Stop $seq: counts cannot be negative.", $here);
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:00$/', $actual)) {
            flash_and_go('error', "Stop $seq: enter the actual arrival time.", $here);
        }
        if ($actual < $last_time) {
            flash_and_go('error', "Stop $seq: the arrival time cannot be before the trip start or the previous stop.", $here);
        }
        // people get off first, then get on: you cannot drop more people than are on the bus
        if ($departed > $on_bus) {
            flash_and_go('error', "Stop $seq: $departed people cannot get off; only $on_bus are on the bus.", $here);
        }
        $on_bus = $on_bus - $departed + $boarded;
        $last_time = $actual;
        $rows[] = [$seq, $actual, $boarded, $departed];
    }
    if ($on_bus !== 0) {
        flash_and_go('error', "Everyone must get off at the last stop ($on_bus people are still on the bus).", $here);
    }
    if ($revenue < 0) {
        flash_and_go('error', 'Revenue cannot be negative.', $here);
    }

    // all checks passed: save everything in ONE transaction
    $conn->begin_transaction();
    try {
        $upd = $conn->prepare('UPDATE stop_arrival SET actual_arrival = ?, boarded = ?, departed = ?
                               WHERE trip_id = ? AND seq = ?');
        foreach ($rows as [$seq, $actual, $boarded, $departed]) {
            $upd->bind_param('siiii', $actual, $boarded, $departed, $trip_id, $seq);
            $upd->execute();
        }
        $stmt = $conn->prepare("UPDATE trip SET status = 'completed', fare_revenue = ?
                                WHERE trip_id = ? AND status = 'scheduled'");
        $stmt->bind_param('di', $revenue, $trip_id);
        $stmt->execute();
        $conn->commit();
        flash_and_go('success', "Trip #$trip_id completed and its results saved.", 'revenue.php');
    } catch (mysqli_sql_exception $ex) {
        $conn->rollback();
        flash_and_go('error', db_error_text($ex), $here);
    }
}

$page_title = 'Record trip results';
require __DIR__ . '/includes/header.php';
?>
<p><a href="revenue.php">← Revenue & load</a></p>
<div class="page-head">
  <div>
    <h1><span class="feature-tag">F3</span>Trip #<?= e($trip_id) ?> results</h1>
    <p><span class="code-chip"><?= e($trip['code']) ?></span> <?= e($trip['route_name']) ?> · <?= e(substr($trip['sched_start'], 0, 16)) ?> · bus <?= e($trip['reg_no']) ?> (<?= e($trip['capacity']) ?> seats)</p>
  </div>
</div>

<form method="post" class="card">
  <div class="card-head"><div><h2>Passengers and arrival times</h2><p>At each stop, people get off first, then get on. Everyone must be off at the last stop.</p></div></div>
  <div class="card-body flush table-wrap">
    <table class="t">
      <thead><tr><th>#</th><th>Stop</th><th>Planned</th><th>Actual arrival</th><th>Got off (departed)</th><th>Got on (boarded)</th></tr></thead>
      <tbody>
      <?php foreach ($stops as $i => $s): ?>
        <tr>
          <td><?= e($s['seq']) ?></td>
          <td><b><?= e($s['name']) ?></b></td>
          <td><?= e(substr($s['sched_arrival'], 11, 5)) ?></td>
          <td><input class="input" type="time" name="actual[<?= e($s['seq']) ?>]" required value="<?= e(substr($s['sched_arrival'], 11, 5)) ?>"></td>
          <td><input class="input" type="number" min="0" name="departed[<?= e($s['seq']) ?>]" required value="0"></td>
          <td><input class="input" type="number" min="0" name="boarded[<?= e($s['seq']) ?>]" required value="0"></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <div class="card-body form">
    <div class="field" style="max-width:260px"><label>Fare revenue (Tk)</label><input class="input" type="number" step="0.01" min="0" name="fare_revenue" required value="0"></div>
    <button class="btn primary" type="submit" style="justify-self:start">Save results and complete trip</button>
  </div>
</form>

<?php require __DIR__ . '/includes/footer.php'; ?>
