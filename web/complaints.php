<?php
// complaints.php — F6 Passenger complaints (management): see all complaints and resolve them,
// with an optional refund (amount, method, account = the composite attribute "refund").
// Rules: a note is required; refund needs amount > 0 and a method; an account unless cash
//        (PHP + CHECK chk_complaint_refund); only management resolves, and a resolved
//        complaint is final (trigger trg_complaint_bu).
// Tables used: complaint, passenger, app_user, trip, route, bus, driver
require __DIR__ . '/config/db.php';
require __DIR__ . '/includes/auth.php';
$user = require_login(['management']);

$categories = ['late' => 'Late bus', 'rude_staff' => 'Rude staff', 'overcrowding' => 'Overcrowding',
               'cleanliness' => 'Cleanliness', 'safety' => 'Safety', 'fare' => 'Fare problem', 'other' => 'Other'];
$filter = $_GET['status'] ?? 'open';
if (!in_array($filter, ['open', 'resolved', 'all'])) { $filter = 'open'; }
$here = "complaints.php?status=$filter";

// ---------- 1. Resolve a complaint ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $complaint_id = (int)$_POST['complaint_id'];
    $note    = trim($_POST['resolution_note'] ?? '');
    $amount  = trim($_POST['refund_amount'] ?? '');
    $method  = $_POST['refund_method'] ?? '';
    $account = trim($_POST['refund_account'] ?? '');

    if ($note === '') {
        flash_and_go('error', 'Write what was done (resolution note).', $here);
    }
    if ($amount === '') {                     // no refund: all three parts stay NULL
        $amount = null; $method = null; $account = null;
    } else {
        $amount = (float)$amount;
        if ($amount <= 0) { flash_and_go('error', 'Refund amount must be more than 0.', $here); }
        if (!in_array($method, ['cash', 'bkash', 'nagad', 'bank'])) { flash_and_go('error', 'Choose a refund method.', $here); }
        if ($method === 'cash') { $account = null; }
        elseif ($account === '') { flash_and_go('error', 'An account number is needed for ' . $method . '.', $here); }
    }
    try {
        // WHERE status = 'open': only open complaints are changed
        $stmt = $conn->prepare("UPDATE complaint
                                SET status = 'resolved', resolved_by = ?, resolved_at = NOW(), resolution_note = ?,
                                    refund_amount = ?, refund_method = ?, refund_account = ?
                                WHERE complaint_id = ? AND status = 'open'");
        $stmt->bind_param('isdssi', $user['user_id'], $note, $amount, $method, $account, $complaint_id);
        $stmt->execute();
        if ($stmt->affected_rows === 0) {
            flash_and_go('error', 'That complaint is not open any more.', $here);
        }
        flash_and_go('success', "Complaint #$complaint_id resolved.", $here);
    } catch (mysqli_sql_exception $ex) {
        flash_and_go('error', db_error_text($ex), $here);
    }
}

// ---------- 2. Complaints list (with passenger, trip, route, bus, driver) ----------
$where = $filter === 'all' ? '' : 'WHERE c.status = ?';
$stmt = $conn->prepare(
    "SELECT c.*, u.full_name AS passenger_name, p.phone, r.code, t.sched_start,
            b.reg_no, d.name AS driver_name, m.full_name AS resolved_by_name
     FROM complaint c
     JOIN passenger p ON p.passenger_id = c.passenger_id
     JOIN app_user u  ON u.user_id = p.passenger_id
     JOIN trip t      ON t.trip_id = c.trip_id
     JOIN route r     ON r.route_id = t.route_id
     JOIN bus b       ON b.bus_id = t.bus_id
     JOIN driver d    ON d.driver_id = t.driver_id
     LEFT JOIN app_user m ON m.user_id = c.resolved_by
     $where
     ORDER BY c.filed_at DESC");
if ($filter !== 'all') { $stmt->bind_param('s', $filter); }
$stmt->execute();
$list = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// ---------- 3. Summary: complaints per category (GROUP BY) ----------
$summary = $conn->query(
    "SELECT category, COUNT(*) AS total, SUM(status = 'open') AS open_count,
            COALESCE(SUM(refund_amount), 0) AS refunded
     FROM complaint GROUP BY category ORDER BY total DESC"
)->fetch_all(MYSQLI_ASSOC);

$page_title = 'Complaints';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head">
  <div>
    <h1><span class="feature-tag">F6</span>Passenger complaints</h1>
    <p>Passengers file complaints about trips. Management resolves them and can give a refund. A resolved complaint is final.</p>
  </div>
  <div class="row">
    <?php foreach (['open', 'resolved', 'all'] as $f): ?>
      <a class="btn sm <?= $filter === $f ? 'primary' : '' ?>" href="complaints.php?status=<?= $f ?>"><?= ucfirst($f) ?></a>
    <?php endforeach; ?>
  </div>
</div>

<div class="card">
  <div class="card-head"><h2>By category</h2></div>
  <div class="card-body flush table-wrap">
    <table class="t">
      <thead><tr><th>Category</th><th class="num">Complaints</th><th class="num">Still open</th><th class="num">Refunded</th></tr></thead>
      <tbody>
      <?php foreach ($summary as $s): ?>
        <tr><td><?= e($categories[$s['category']]) ?></td><td class="num"><?= e($s['total']) ?></td><td class="num"><?= e($s['open_count']) ?></td><td class="num">Tk <?= e(number_format($s['refunded'], 2)) ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php if (!$list): ?><div class="callout good flash">No <?= $filter === 'all' ? '' : e($filter) ?> complaints.</div><?php endif; ?>
<?php foreach ($list as $c): ?>
  <div class="card">
    <div class="card-head">
      <div><h2>#<?= e($c['complaint_id']) ?> · <?= e($categories[$c['category']]) ?></h2>
        <p><?= e($c['passenger_name']) ?> (<?= e($c['phone']) ?>) · trip <?= e($c['trip_id']) ?> <span class="code-chip"><?= e($c['code']) ?></span>
           <?= e(substr($c['sched_start'], 0, 16)) ?> · bus <?= e(substr($c['reg_no'], -7)) ?> · driver <?= e($c['driver_name']) ?> · filed <?= e(substr($c['filed_at'], 0, 16)) ?></p></div>
      <span class="pill <?= $c['status'] === 'open' ? 'warn' : 'good' ?>"><?= e($c['status']) ?></span>
    </div>
    <div class="card-body">
      <p><?= e($c['description']) ?></p>
      <?php if ($c['status'] === 'resolved'): ?>
        <div class="callout good"><b>Resolved by <?= e($c['resolved_by_name']) ?></b> on <?= e(substr($c['resolved_at'], 0, 16)) ?>: <?= e($c['resolution_note']) ?>
          <?php if ($c['refund_amount'] !== null): ?><br>Refund Tk <?= e($c['refund_amount']) ?> by <?= e($c['refund_method']) ?><?= $c['refund_account'] ? ' to ' . e($c['refund_account']) : '' ?><?php endif; ?>
        </div>
      <?php else: ?>
        <form method="post" class="form">
          <input type="hidden" name="complaint_id" value="<?= e($c['complaint_id']) ?>">
          <div class="field"><label>Resolution note</label><input class="input" name="resolution_note" required placeholder="What was done?"></div>
          <div class="form-row">
            <div class="field"><label>Refund (Tk) <span class="hint">optional</span></label><input class="input" type="number" step="0.01" min="0.01" name="refund_amount"></div>
            <div class="field"><label>Method</label>
              <select class="input" name="refund_method"><option value="">—</option><option>cash</option><option>bkash</option><option>nagad</option><option>bank</option></select>
            </div>
            <div class="field"><label>Account</label><input class="input" name="refund_account" value="<?= e($c['phone']) ?>"></div>
          </div>
          <button class="btn primary" type="submit" style="justify-self:start">Resolve</button>
        </form>
      <?php endif; ?>
    </div>
  </div>
<?php endforeach; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
