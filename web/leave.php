<?php
// leave.php — F7 Trip scheduling (scheduler): approve driver leave + see drivers.
// Tables used: driver_leave, driver, app_user
// Rule (trigger trg_driver_leave_bi, procedure check_leave): leave is refused
// if the driver already has a scheduled trip on one of those days.
require __DIR__ . '/config/db.php';
require __DIR__ . '/includes/auth.php';
$user = require_login(['scheduler']);

// ---------- 1. Approve a leave ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $driver_id = (int)$_POST['driver_id'];
    $from      = $_POST['from_date'];
    $to        = $_POST['to_date'];
    $reason    = trim($_POST['reason'] ?? '');

    if ($to < $from) {
        flash_and_go('error', '"To" date cannot be before "from" date.', 'leave.php');
    }
    try {
        $stmt = $conn->prepare('INSERT INTO driver_leave (driver_id, from_date, to_date, reason, approved_by)
                                VALUES (?, ?, ?, ?, ?)');
        $stmt->bind_param('isssi', $driver_id, $from, $to, $reason, $user['user_id']);
        $stmt->execute();
        flash_and_go('success', 'Leave approved.', 'leave.php');
    } catch (mysqli_sql_exception $ex) {
        flash_and_go('error', 'Leave refused: ' . db_error_text($ex), 'leave.php');
    }
}

// ---------- 2. Read data ----------
$leaves = $conn->query(
    'SELECT l.leave_id, d.name AS driver_name, l.from_date, l.to_date, l.reason, u.full_name AS approved_by_name
     FROM driver_leave l
     JOIN driver d   ON d.driver_id = l.driver_id
     JOIN app_user u ON u.user_id   = l.approved_by
     ORDER BY l.from_date DESC'
)->fetch_all(MYSQLI_ASSOC);

$drivers = $conn->query(
    'SELECT driver_id, name, licence_no, licence_expiry, phone,
            licence_expiry < CURDATE() AS expired
     FROM driver ORDER BY name'
)->fetch_all(MYSQLI_ASSOC);

$page_title = 'Driver leave';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head">
  <div>
    <h1><span class="feature-tag">F7</span>Driver leave</h1>
    <p>Leave is refused if the driver already has a scheduled trip on one of those days. A driver on leave cannot be given a trip.</p>
  </div>
</div>

<div class="grid g-side-l">
  <form method="post" class="card">
    <div class="card-head"><h2>Approve leave</h2></div>
    <div class="card-body form">
      <div class="field"><label>Driver</label>
        <select class="input" name="driver_id">
          <?php foreach ($drivers as $d): ?>
            <option value="<?= e($d['driver_id']) ?>"><?= e($d['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-row">
        <div class="field"><label>From</label><input class="input" type="date" name="from_date" required></div>
        <div class="field"><label>To</label><input class="input" type="date" name="to_date" required></div>
      </div>
      <div class="field"><label>Reason</label><input class="input" name="reason" maxlength="100" placeholder="e.g. Family event"></div>
      <button class="btn primary" type="submit">Approve leave</button>
    </div>
  </form>

  <div class="stack">
    <div class="card">
      <div class="card-head"><h2>Approved leave</h2></div>
      <div class="card-body flush table-wrap">
        <table class="t">
          <thead><tr><th>Driver</th><th>From</th><th>To</th><th>Reason</th><th>Approved by</th></tr></thead>
          <tbody>
          <?php foreach ($leaves as $l): ?>
            <tr><td><b><?= e($l['driver_name']) ?></b></td><td><?= e($l['from_date']) ?></td><td><?= e($l['to_date']) ?></td><td><?= e($l['reason']) ?></td><td><?= e($l['approved_by_name']) ?></td></tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
    <div class="card">
      <div class="card-head"><h2>Drivers</h2></div>
      <div class="card-body flush table-wrap">
        <table class="t">
          <thead><tr><th>Name</th><th>Licence no</th><th>Licence valid to</th><th>Phone</th></tr></thead>
          <tbody>
          <?php foreach ($drivers as $d): ?>
            <tr>
              <td><b><?= e($d['name']) ?></b></td>
              <td class="mono"><?= e($d['licence_no']) ?></td>
              <td><?= e($d['licence_expiry']) ?> <?= $d['expired'] ? '<span class="pill bad">expired</span>' : '' ?></td>
              <td><?= e($d['phone'] ?? '—') ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
