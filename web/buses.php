<?php
// buses.php — F4 Buses and maintenance (depot manager): the buses of MY depots.
//   * service-due alert list
//   * all my buses with their derived odometer and service status
//   * change a bus's status, add a new bus
// Tables used: depot, bus, maintenance_log, fuel_log (odometer readings only)
require __DIR__ . '/config/db.php';
require __DIR__ . '/includes/auth.php';
$user = require_login(['depot']);
$me = $user['user_id'];

// The depots this manager manages (DEPOT_MANAGER Manages DEPOT)
$stmt = $conn->prepare('SELECT depot_id, name FROM depot WHERE manager_id = ? ORDER BY name');
$stmt->bind_param('i', $me);
$stmt->execute();
$my_depots = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$my_depot_ids = array_column($my_depots, 'depot_id');

// ---------- 1. Handle the forms ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    try {

        // 1a. Add a new bus to one of my depots
        if ($action === 'add_bus') {
            $reg_no    = strtoupper(trim($_POST['reg_no']));
            $model     = trim($_POST['model']);
            $capacity  = (int)$_POST['capacity'];
            $depot_id  = (int)$_POST['depot_id'];
            $km_limit  = (int)$_POST['service_km_limit'];
            $day_limit = (int)$_POST['service_day_limit'];

            if (!in_array($depot_id, $my_depot_ids)) {
                flash_and_go('error', 'You can only add buses to your own depots.', 'buses.php');
            }
            if ($reg_no === '' || $model === '' || $capacity <= 0 || $km_limit <= 0 || $day_limit <= 0) {
                flash_and_go('error', 'Fill every field; capacity and limits must be more than 0.', 'buses.php');
            }
            $stmt = $conn->prepare("INSERT INTO bus (reg_no, model, capacity, status, depot_id, service_km_limit, service_day_limit)
                                    VALUES (?, ?, ?, 'active', ?, ?, ?)");
            $stmt->bind_param('ssiiii', $reg_no, $model, $capacity, $depot_id, $km_limit, $day_limit);
            $stmt->execute();
            flash_and_go('success', "Bus $reg_no added.", 'buses.php');
        }

        // 1b. Change a bus's status (active / maintenance / retired)
        if ($action === 'set_status') {
            $bus_id = (int)$_POST['bus_id'];
            $status = $_POST['status'];
            // the JOIN + manager_id check make sure the bus is in one of MY depots
            $stmt = $conn->prepare('UPDATE bus b JOIN depot d ON d.depot_id = b.depot_id
                                    SET b.status = ?
                                    WHERE b.bus_id = ? AND d.manager_id = ?');
            $stmt->bind_param('sii', $status, $bus_id, $me);
            $stmt->execute();
            if ($stmt->affected_rows === 0) {
                flash_and_go('error', 'Nothing changed (not your bus, or it already had this status).', 'buses.php');
            }
            flash_and_go('success', 'Bus status changed to ' . $status . '.', 'buses.php');
        }

    } catch (mysqli_sql_exception $ex) {
        $msg = ($ex->getCode() == 1062) ? 'A bus with this registration number already exists.' : db_error_text($ex);
        flash_and_go('error', $msg, 'buses.php');
    }
}

// ---------- 2. Read my buses with their service status ----------
// current_odometer is a DERIVED attribute: it is not stored in bus, it is the
// highest reading found in fuel_log or maintenance_log for that bus.
// The inner query works out the numbers; the outer query compares them with
// the bus's own limits (service_km_limit, service_day_limit).
$stmt = $conn->prepare(
   "SELECT x.*,
           x.current_odometer - COALESCE(x.last_service_km, 0) AS km_since_service,
           DATEDIFF(CURDATE(), x.last_service_date)           AS days_since_service,
           -- due if EITHER limit is reached. A bus never serviced has no date,
           -- so only its km count (from 0) is checked.
           (x.current_odometer - COALESCE(x.last_service_km, 0) >= x.service_km_limit
            OR DATEDIFF(CURDATE(), x.last_service_date) >= x.service_day_limit) AS is_due
    FROM (
        SELECT b.bus_id, b.reg_no, b.model, b.capacity, b.status,
               b.service_km_limit, b.service_day_limit, d.name AS depot_name,
               GREATEST(
                 COALESCE((SELECT MAX(f.odometer_km) FROM fuel_log f        WHERE f.bus_id = b.bus_id), 0),
                 COALESCE((SELECT MAX(m.odometer_km) FROM maintenance_log m WHERE m.bus_id = b.bus_id), 0)
               ) AS current_odometer,
               (SELECT MAX(m.service_date) FROM maintenance_log m WHERE m.bus_id = b.bus_id) AS last_service_date,
               (SELECT MAX(m.odometer_km)  FROM maintenance_log m WHERE m.bus_id = b.bus_id) AS last_service_km
        FROM bus b
        JOIN depot d ON d.depot_id = b.depot_id
        WHERE d.manager_id = ?
    ) AS x
    ORDER BY is_due DESC, x.reg_no");
$stmt->bind_param('i', $me);
$stmt->execute();
$buses = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Service-due alert list = the buses with is_due = 1 that are not retired
$due = array_filter($buses, fn($b) => $b['is_due'] && $b['status'] !== 'retired');

$status_pill = ['active' => 'good', 'maintenance' => 'warn', 'retired' => 'neutral'];

$page_title = 'Buses & maintenance';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head">
  <div>
    <h1><span class="feature-tag">F4</span>Buses and maintenance</h1>
    <p>Your depots: <?= e(implode(', ', array_column($my_depots, 'name'))) ?>. A bus is due for service when it reaches its own km limit or days limit since the last service.</p>
  </div>
</div>

<div class="kpis">
  <div class="kpi"><div class="label">My buses</div><div class="value"><?= count($buses) ?></div></div>
  <div class="kpi"><div class="label">Due for service</div><div class="value" style="color:var(--bad)"><?= count($due) ?></div></div>
  <div class="kpi"><div class="label">In maintenance</div><div class="value"><?= count(array_filter($buses, fn($b) => $b['status'] === 'maintenance')) ?></div></div>
</div>

<div class="card">
  <div class="card-head"><h2>⚠ Due for service</h2></div>
  <div class="card-body">
    <?php if (!$due): ?>
      <div class="callout good">No bus is due for service.</div>
    <?php else: ?>
      <div class="list">
      <?php foreach ($due as $b): ?>
        <div class="list-item">
          <span class="pill bad">due</span>
          <div class="grow">
            <a href="bus_view.php?id=<?= e($b['bus_id']) ?>"><b><?= e($b['reg_no']) ?></b></a>
            <span class="muted small">—
            <?php if ($b['last_service_date'] === null): ?>
              never serviced, <?= e($b['km_since_service']) ?> km (limit <?= e($b['service_km_limit']) ?>)
            <?php else: ?>
              <?= e($b['km_since_service']) ?> km (limit <?= e($b['service_km_limit']) ?>),
              <?= e($b['days_since_service']) ?> days (limit <?= e($b['service_day_limit']) ?>) since last service
            <?php endif; ?>
            </span>
          </div>
          <a class="btn sm primary" href="bus_view.php?id=<?= e($b['bus_id']) ?>">Record service</a>
        </div>
      <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</div>

<div class="card">
  <div class="card-head"><h2>My buses</h2></div>
  <div class="card-body flush table-wrap">
    <table class="t">
      <thead><tr><th>Reg. no</th><th>Model</th><th>Depot</th><th class="num">Odometer</th><th>Last service</th>
          <th>Since service</th><th>Status</th><th>Change status</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($buses as $b): ?>
        <tr class="<?= $b['is_due'] && $b['status'] !== 'retired' ? 'hl' : '' ?>">
          <td><b><?= e($b['reg_no']) ?></b></td>
          <td><?= e($b['model']) ?> <span class="muted">(<?= e($b['capacity']) ?> seats)</span></td>
          <td><?= e($b['depot_name']) ?></td>
          <td class="num"><?= e(number_format($b['current_odometer'])) ?> km</td>
          <td><?= e($b['last_service_date'] ?? 'never') ?></td>
          <td>
            <?= e(number_format($b['km_since_service'])) ?> km · <?= e($b['days_since_service'] ?? '—') ?> days
            <?php if ($b['is_due']): ?><span class="pill bad">due</span><?php endif; ?>
          </td>
          <td><span class="pill <?= $status_pill[$b['status']] ?>"><?= e($b['status']) ?></span></td>
          <td>
            <form method="post" class="acts" style="flex-wrap:nowrap">
              <input type="hidden" name="action" value="set_status">
              <input type="hidden" name="bus_id" value="<?= e($b['bus_id']) ?>">
              <select class="input" name="status" style="width:auto; height:30px">
                <?php foreach (['active', 'maintenance', 'retired'] as $s): ?>
                  <option <?= $b['status'] === $s ? 'selected' : '' ?>><?= $s ?></option>
                <?php endforeach; ?>
              </select>
              <button class="btn sm" type="submit">Save</button>
            </form>
          </td>
          <td><a class="btn sm" href="bus_view.php?id=<?= e($b['bus_id']) ?>">Open</a></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<form method="post" class="card">
  <div class="card-head"><h2>Add a bus</h2></div>
  <div class="card-body form">
    <input type="hidden" name="action" value="add_bus">
    <div class="form-row">
      <div class="field"><label>Registration number</label><input class="input" name="reg_no" required placeholder="DHAKA-METRO-BA-11-0005"></div>
      <div class="field"><label>Model</label><input class="input" name="model" required placeholder="Hino AK1J"></div>
      <div class="field"><label>Capacity (seats)</label><input class="input" type="number" name="capacity" min="1" required value="48"></div>
    </div>
    <div class="form-row">
      <div class="field"><label>Depot</label>
        <select class="input" name="depot_id">
          <?php foreach ($my_depots as $d): ?>
            <option value="<?= e($d['depot_id']) ?>"><?= e($d['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field"><label>Service every … km</label><input class="input" type="number" name="service_km_limit" min="1000" max="100000" required value="10000"></div>
      <div class="field"><label>… or every … days</label><input class="input" type="number" name="service_day_limit" min="7" max="730" required value="90"></div>
    </div>
    <button class="btn primary" type="submit" style="justify-self:start">Add bus</button>
  </div>
</form>

<?php require __DIR__ . '/includes/footer.php'; ?>
