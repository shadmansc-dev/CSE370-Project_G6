<?php
// bus_view.php — F4 Buses and maintenance (depot manager): one bus in detail.
//   * edit the bus (model, capacity, depot, service limits)
//   * record a service           -> INSERT INTO maintenance_log
//   * service history
//   * delete the bus (only if nothing refers to it)
// Tables used: bus, depot, maintenance_log, fuel_log (odometer readings only), app_user
require __DIR__ . '/config/db.php';
require __DIR__ . '/includes/auth.php';
$user = require_login(['depot']);
$me = $user['user_id'];

$bus_id = (int)($_GET['id'] ?? 0);
$here = "bus_view.php?id=$bus_id";

// ---------- 0. Load the bus, only if it is in one of MY depots ----------
$stmt = $conn->prepare('SELECT b.*, d.name AS depot_name,
                               GREATEST(
                                 COALESCE((SELECT MAX(odometer_km) FROM fuel_log        WHERE bus_id = b.bus_id), 0),
                                 COALESCE((SELECT MAX(odometer_km) FROM maintenance_log WHERE bus_id = b.bus_id), 0)
                               ) AS current_odometer
                        FROM bus b JOIN depot d ON d.depot_id = b.depot_id
                        WHERE b.bus_id = ? AND d.manager_id = ?');
$stmt->bind_param('ii', $bus_id, $me);
$stmt->execute();
$bus = $stmt->get_result()->fetch_assoc();
if (!$bus) {
    flash_and_go('error', 'Bus not found in your depots.', 'buses.php');
}
$odo = (int)$bus['current_odometer'];

// My depots (for the "edit bus" depot dropdown)
$stmt = $conn->prepare('SELECT depot_id, name FROM depot WHERE manager_id = ? ORDER BY name');
$stmt->bind_param('i', $me);
$stmt->execute();
$my_depots = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// ---------- 1. Handle the forms ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    try {

        // 1a. Record a service
        if ($action === 'add_service') {
            $date     = $_POST['service_date'];
            $odometer = (int)$_POST['odometer_km'];

            // An odometer never goes backwards, and a service cannot be in the future
            if ($odometer < $odo) {
                flash_and_go('error', "Odometer cannot be less than the current reading ($odo km).", $here);
            }
            if ($date > date('Y-m-d')) {
                flash_and_go('error', 'Service date cannot be in the future.', $here);
            }
            $conn->begin_transaction();
            $stmt = $conn->prepare('INSERT INTO maintenance_log (bus_id, service_date, odometer_km, recorded_by)
                                    VALUES (?, ?, ?, ?)');
            $stmt->bind_param('isii', $bus_id, $date, $odometer, $me);
            $stmt->execute();

            // optional: the bus is back in service after the maintenance
            if (!empty($_POST['back_to_active'])) {
                $stmt = $conn->prepare("UPDATE bus SET status = 'active' WHERE bus_id = ?");
                $stmt->bind_param('i', $bus_id);
                $stmt->execute();
            }
            $conn->commit();
            flash_and_go('success', 'Service recorded.', $here);
        }

        // 1b. Edit the bus
        if ($action === 'edit_bus') {
            $model     = trim($_POST['model']);
            $capacity  = (int)$_POST['capacity'];
            $depot_id  = (int)$_POST['depot_id'];
            $km_limit  = (int)$_POST['service_km_limit'];
            $day_limit = (int)$_POST['service_day_limit'];
            if (!in_array($depot_id, array_column($my_depots, 'depot_id'))) {
                flash_and_go('error', 'You can only move a bus to one of your own depots.', $here);
            }
            if ($model === '' || $capacity <= 0 || $km_limit <= 0 || $day_limit <= 0) {
                flash_and_go('error', 'Fill every field; capacity and limits must be more than 0.', $here);
            }
            $stmt = $conn->prepare('UPDATE bus SET model = ?, capacity = ?, depot_id = ?,
                                           service_km_limit = ?, service_day_limit = ?
                                    WHERE bus_id = ?');
            $stmt->bind_param('siiiii', $model, $capacity, $depot_id, $km_limit, $day_limit, $bus_id);
            $stmt->execute();
            flash_and_go('success', 'Bus details saved.', $here);
        }

        // 1c. Delete the bus. If it has trips, services or fuel records, the
        //     foreign keys refuse the delete (error 1451) — retire it instead.
        if ($action === 'delete_bus') {
            $stmt = $conn->prepare('DELETE FROM bus WHERE bus_id = ?');
            $stmt->bind_param('i', $bus_id);
            $stmt->execute();
            flash_and_go('success', "Bus {$bus['reg_no']} deleted.", 'buses.php');
        }

    } catch (mysqli_sql_exception $ex) {
        if ($action === 'add_service') { $conn->rollback(); }
        $msg = ($ex->getCode() == 1451)
            ? 'This bus has trips or service/fuel records, so it cannot be deleted. Set its status to "retired" instead.'
            : db_error_text($ex);
        flash_and_go('error', $msg, $here);
    }
}

// ---------- 2. Read the service history ----------
$stmt = $conn->prepare('SELECT m.service_date, m.odometer_km, u.full_name AS recorded_by_name
                        FROM maintenance_log m JOIN app_user u ON u.user_id = m.recorded_by
                        WHERE m.bus_id = ? ORDER BY m.service_date DESC, m.service_id DESC');
$stmt->bind_param('i', $bus_id);
$stmt->execute();
$services = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$status_pill = ['active' => 'good', 'maintenance' => 'warn', 'retired' => 'neutral'];

$page_title = 'Bus ' . $bus['reg_no'];
require __DIR__ . '/includes/header.php';
?>
<p><a href="buses.php">← My buses</a></p>
<div class="page-head">
  <div>
    <h1><?= e($bus['reg_no']) ?> <span class="pill <?= $status_pill[$bus['status']] ?>"><?= e($bus['status']) ?></span></h1>
    <p><?= e($bus['model']) ?> · <?= e($bus['capacity']) ?> seats · <?= e($bus['depot_name']) ?></p>
  </div>
</div>

<div class="kpis">
  <div class="kpi"><div class="label">Odometer (derived)</div><div class="value"><?= e(number_format($odo)) ?> km</div></div>
  <div class="kpi"><div class="label">Service every</div><div class="value"><?= e(number_format($bus['service_km_limit'])) ?> km</div><div class="sub">or <?= e($bus['service_day_limit']) ?> days</div></div>
  <div class="kpi"><div class="label">Last service</div><div class="value"><?= e($services[0]['service_date'] ?? 'never') ?></div></div>
</div>

<div class="grid g2">
  <form method="post" class="card">
    <div class="card-head"><h2>Record a service</h2></div>
    <div class="card-body form">
      <input type="hidden" name="action" value="add_service">
      <div class="form-row">
        <div class="field"><label>Service date</label><input class="input" type="date" name="service_date" required value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>"></div>
        <div class="field"><label>Odometer (km)</label><input class="input" type="number" name="odometer_km" required min="<?= e($odo) ?>" value="<?= e($odo) ?>"></div>
      </div>
      <label class="row small"><input type="checkbox" name="back_to_active" value="1"> Bus is back in service (set status to active)</label>
      <button class="btn primary" type="submit" style="justify-self:start">Save service</button>
    </div>
  </form>

  <form method="post" class="card">
    <div class="card-head"><h2>Edit bus</h2></div>
    <div class="card-body form">
      <input type="hidden" name="action" value="edit_bus">
      <div class="form-row">
        <div class="field"><label>Model</label><input class="input" name="model" required value="<?= e($bus['model']) ?>"></div>
        <div class="field"><label>Capacity</label><input class="input" type="number" name="capacity" min="1" required value="<?= e($bus['capacity']) ?>"></div>
      </div>
      <div class="form-row">
        <div class="field"><label>Depot</label>
          <select class="input" name="depot_id">
            <?php foreach ($my_depots as $d): ?>
              <option value="<?= e($d['depot_id']) ?>" <?= $d['depot_id'] == $bus['depot_id'] ? 'selected' : '' ?>><?= e($d['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field"><label>Km limit</label><input class="input" type="number" name="service_km_limit" min="1000" max="100000" required value="<?= e($bus['service_km_limit']) ?>"></div>
        <div class="field"><label>Days limit</label><input class="input" type="number" name="service_day_limit" min="7" max="730" required value="<?= e($bus['service_day_limit']) ?>"></div>
      </div>
      <button class="btn primary" type="submit" style="justify-self:start">Save bus</button>
    </div>
  </form>
</div>

<div class="card">
  <div class="card-head"><h2>Service history</h2></div>
  <div class="card-body flush table-wrap">
    <table class="t">
      <thead><tr><th>Date</th><th class="num">Odometer</th><th>Recorded by</th></tr></thead>
      <tbody>
      <?php foreach ($services as $s): ?>
        <tr><td><?= e($s['service_date']) ?></td><td class="num"><?= e(number_format($s['odometer_km'])) ?> km</td><td><?= e($s['recorded_by_name']) ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$services): ?><tr><td colspan="3" class="muted">No service recorded yet.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<form method="post" class="card" onsubmit="return confirm('Delete this bus?')">
  <div class="card-head">
    <div><h2>Delete bus</h2><p>Only possible if the bus has no trips, services or fuel records. Otherwise set it to "retired".</p></div>
    <input type="hidden" name="action" value="delete_bus">
    <button class="btn danger" type="submit">Delete bus</button>
  </div>
</form>

<?php require __DIR__ . '/includes/footer.php'; ?>
