<?php
// fuel.php — F5 Fuel and efficiency (depot manager): buses of MY depots only.
//   * record a fuel fill-up (bus, time, odometer, litres)
//   * rank my buses by km per litre (best first)
//   * fuel history with km since the previous fill
// Rules: litres > 0 (CHECK), odometer higher than the bus's last fill (trigger trg_fuel_log_bi).
// Tables used: fuel_log, bus, depot
require __DIR__ . '/config/db.php';
require __DIR__ . '/includes/auth.php';
$user = require_login(['depot']);
$me = $user['user_id'];

// My buses (Manages DEPOT, Houses BUS), with each bus's last fill reading
$stmt = $conn->prepare("SELECT b.bus_id, b.reg_no, b.status,
                               (SELECT MAX(f.odometer_km) FROM fuel_log f WHERE f.bus_id = b.bus_id) AS last_fill_km
                        FROM bus b JOIN depot d ON d.depot_id = b.depot_id
                        WHERE d.manager_id = ? ORDER BY b.reg_no");
$stmt->bind_param('i', $me);
$stmt->execute();
$my_buses = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$by_id = array_column($my_buses, null, 'bus_id');      // bus_id => row

// ---------- 1. Record a fill-up ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $bus_id    = (int)$_POST['bus_id'];
    $filled_at = str_replace('T', ' ', $_POST['filled_at']) . ':00';     // from <input type="datetime-local">
    $odometer  = (int)$_POST['odometer_km'];
    $litres    = (float)$_POST['litres'];

    if (!isset($by_id[$bus_id])) {
        flash_and_go('error', 'You can only record fuel for buses in your own depots.', 'fuel.php');
    }
    if ($litres <= 0) {
        flash_and_go('error', 'Litres must be more than 0.', 'fuel.php');
    }
    if ($filled_at > date('Y-m-d H:i:s')) {
        flash_and_go('error', 'The fill time cannot be in the future.', 'fuel.php');
    }
    try {
        // the trigger refuses an odometer that is not higher than the last fill
        $stmt = $conn->prepare('INSERT INTO fuel_log (bus_id, filled_at, odometer_km, litres) VALUES (?, ?, ?, ?)');
        $stmt->bind_param('isid', $bus_id, $filled_at, $odometer, $litres);
        $stmt->execute();
        flash_and_go('success', 'Fuel fill-up recorded for ' . $by_id[$bus_id]['reg_no'] . '.', 'fuel.php');
    } catch (mysqli_sql_exception $ex) {
        flash_and_go('error', db_error_text($ex), 'fuel.php');
    }
}

// ---------- 2. Ranking: km per litre for each of my buses ----------
// LAG() looks at the PREVIOUS fill of the same bus (PARTITION BY bus, ORDER BY time):
//   km for this fill = this odometer - previous odometer
// The first fill of a bus has no previous fill, so its km is NULL and is skipped.
// RANK() numbers the buses from best (1) to worst.
$stmt = $conn->prepare(
    "WITH legs AS (
         SELECT f.bus_id, f.litres,
                f.odometer_km - LAG(f.odometer_km) OVER (PARTITION BY f.bus_id ORDER BY f.filled_at) AS km
         FROM fuel_log f
     )
     SELECT b.reg_no, b.model, SUM(l.km) AS km, SUM(l.litres) AS litres,
            ROUND(SUM(l.km) / SUM(l.litres), 2) AS km_per_litre,
            RANK() OVER (ORDER BY SUM(l.km) / SUM(l.litres) DESC) AS rnk
     FROM legs l
     JOIN bus b   ON b.bus_id = l.bus_id
     JOIN depot d ON d.depot_id = b.depot_id
     WHERE l.km IS NOT NULL AND d.manager_id = ?
     GROUP BY b.bus_id, b.reg_no, b.model
     ORDER BY rnk");
$stmt->bind_param('i', $me);
$stmt->execute();
$ranking = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// ---------- 3. Fuel history of my buses (newest first) ----------
$stmt = $conn->prepare(
    "SELECT x.* FROM (
         SELECT b.reg_no, f.filled_at, f.odometer_km, f.litres,
                f.odometer_km - LAG(f.odometer_km) OVER (PARTITION BY f.bus_id ORDER BY f.filled_at) AS km_since
         FROM fuel_log f
         JOIN bus b   ON b.bus_id = f.bus_id
         JOIN depot d ON d.depot_id = b.depot_id
         WHERE d.manager_id = ?
     ) AS x
     ORDER BY x.filled_at DESC");
$stmt->bind_param('i', $me);
$stmt->execute();
$history = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$page_title = 'Fuel & efficiency';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head">
  <div>
    <h1><span class="feature-tag">F5</span>Fuel and efficiency</h1>
    <p>Efficiency = km driven between two fills ÷ litres put in. Buses are ranked from most to least efficient.</p>
  </div>
</div>

<div class="grid g-side-l">
  <form method="post" class="card">
    <div class="card-head"><h2>Record a fill-up</h2></div>
    <div class="card-body form">
      <div class="field"><label>Bus</label>
        <select class="input" name="bus_id">
          <?php foreach ($my_buses as $b): ?>
            <option value="<?= e($b['bus_id']) ?>"><?= e($b['reg_no']) ?> (last fill <?= $b['last_fill_km'] === null ? 'none' : e(number_format($b['last_fill_km'])) . ' km' ?>)</option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field"><label>Date and time</label><input class="input" type="datetime-local" name="filled_at" required value="<?= date('Y-m-d\TH:i') ?>" max="<?= date('Y-m-d\TH:i') ?>"></div>
      <div class="form-row">
        <div class="field"><label>Odometer (km)</label><input class="input" type="number" name="odometer_km" min="0" required></div>
        <div class="field"><label>Litres</label><input class="input" type="number" name="litres" step="0.01" min="0.01" required></div>
      </div>
      <button class="btn primary" type="submit">Save fill-up</button>
    </div>
  </form>

  <div class="card">
    <div class="card-head"><div><h2>Ranking: km per litre</h2><p>A bus needs at least 2 fills to be ranked.</p></div></div>
    <div class="card-body flush table-wrap">
      <table class="t">
        <thead><tr><th>Rank</th><th>Bus</th><th class="num">Km</th><th class="num">Litres</th><th class="num">Km per litre</th></tr></thead>
        <tbody>
        <?php foreach ($ranking as $r): ?>
          <tr><td><span class="pill <?= $r['rnk'] == 1 ? 'good' : 'neutral' ?>">#<?= e($r['rnk']) ?></span></td>
              <td><b><?= e($r['reg_no']) ?></b> <span class="muted small"><?= e($r['model']) ?></span></td>
              <td class="num"><?= e(number_format($r['km'])) ?></td><td class="num"><?= e($r['litres']) ?></td>
              <td class="num"><b><?= e($r['km_per_litre']) ?></b></td></tr>
        <?php endforeach; ?>
        <?php if (!$ranking): ?><tr><td colspan="5" class="muted">No bus has 2 fills yet.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<div class="card">
  <div class="card-head"><h2>Fuel history</h2></div>
  <div class="card-body flush table-wrap">
    <table class="t">
      <thead><tr><th>Bus</th><th>Filled at</th><th class="num">Odometer</th><th class="num">Litres</th><th class="num">Km since previous fill</th><th class="num">Km per litre</th></tr></thead>
      <tbody>
      <?php foreach ($history as $h): ?>
        <tr><td class="small"><?= e($h['reg_no']) ?></td><td><?= e(substr($h['filled_at'], 0, 16)) ?></td>
            <td class="num"><?= e(number_format($h['odometer_km'])) ?></td><td class="num"><?= e($h['litres']) ?></td>
            <td class="num"><?= $h['km_since'] === null ? '<span class="muted">first fill</span>' : e(number_format($h['km_since'])) ?></td>
            <td class="num"><?= $h['km_since'] === null ? '—' : e(round($h['km_since'] / $h['litres'], 2)) ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
