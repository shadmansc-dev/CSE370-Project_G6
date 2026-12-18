<?php
// wages.php — F8 Driver wages (management): pay drivers for a month that has ended.
// hours  = the driver's COMPLETED trip hours in that month
// amount = hours x hourly wage. It is NOT stored (that would break 3NF); it is
//          worked out from hours_paid x rate_per_hour whenever it is shown.
// Rules: one payment per driver per month (UNIQUE), hours > 0 (CHECK), only an ended month
//        and only management (trigger trg_wage_payment_bi).
// Tables used: driver, trip, wage_payment, app_user
require __DIR__ . '/config/db.php';
require __DIR__ . '/includes/auth.php';
$user = require_login(['management']);

$this_month = date('Y-m');
$month = $_GET['month'] ?? date('Y-m', strtotime('first day of last month'));
if (!preg_match('/^\d{4}-\d{2}$/', $month)) { $month = date('Y-m', strtotime('first day of last month')); }
$here = "wages.php?month=$month";

// Each driver's completed hours in a month, their rate, and whether they are paid
function wage_rows($conn, $month) {
    $stmt = $conn->prepare(
        "SELECT d.driver_id, d.name, d.hourly_wage,
                ROUND(COALESCE(SUM(TIMESTAMPDIFF(MINUTE, t.sched_start, t.sched_end)), 0) / 60, 2) AS hours,
                w.payment_id, w.hours_paid, w.rate_per_hour, w.paid_on
         FROM driver d
         LEFT JOIN trip t ON t.driver_id = d.driver_id AND t.status = 'completed'
                         AND DATE_FORMAT(t.sched_start, '%Y-%m') = ?
         LEFT JOIN wage_payment w ON w.driver_id = d.driver_id AND w.period_month = ?
         GROUP BY d.driver_id, d.name, d.hourly_wage, w.payment_id, w.hours_paid, w.rate_per_hour, w.paid_on
         ORDER BY d.name");
    $stmt->bind_param('ss', $month, $month);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

// ---------- 1. Pay one driver, or everyone unpaid ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($month >= $this_month) {
        flash_and_go('error', 'Wages can only be paid for a month that has ended.', $here);
    }
    $only = isset($_POST['driver_id']) ? (int)$_POST['driver_id'] : null;    // null = pay all
    $to_pay = [];
    foreach (wage_rows($conn, $month) as $r) {
        if ($r['payment_id'] === null && $r['hours'] > 0 && ($only === null || $only == $r['driver_id'])) {
            $to_pay[] = $r;
        }
    }
    if (!$to_pay) {
        flash_and_go('error', 'Nothing to pay: already paid, or no completed hours that month.', $here);
    }
    $conn->begin_transaction();          // "Pay all" = all payments or none
    try {
        $stmt = $conn->prepare('INSERT INTO wage_payment (driver_id, paid_by, period_month, hours_paid, rate_per_hour, paid_on)
                                VALUES (?, ?, ?, ?, ?, CURDATE())');
        foreach ($to_pay as $r) {
            // rate_per_hour is a SNAPSHOT of the driver's wage today (hourly_wage may change later)
            $stmt->bind_param('iisdd', $r['driver_id'], $user['user_id'], $month, $r['hours'], $r['hourly_wage']);
            $stmt->execute();
        }
        $conn->commit();
        flash_and_go('success', count($to_pay) . " payment(s) saved for $month.", $here);
    } catch (mysqli_sql_exception $ex) {
        $conn->rollback();
        $msg = $ex->getCode() == 1062 ? 'This driver is already paid for that month.' : db_error_text($ex);
        flash_and_go('error', $msg, $here);
    }
}

$rows = wage_rows($conn, $month);

// ---------- 2. Payment history; amount is calculated here (not stored) ----------
$history = $conn->query(
    "SELECT w.period_month, d.name, w.hours_paid, w.rate_per_hour,
            ROUND(w.hours_paid * w.rate_per_hour, 2) AS amount, w.paid_on, u.full_name AS paid_by_name
     FROM wage_payment w JOIN driver d ON d.driver_id = w.driver_id JOIN app_user u ON u.user_id = w.paid_by
     ORDER BY w.period_month DESC, d.name"
)->fetch_all(MYSQLI_ASSOC);

$page_title = 'Driver wages';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head">
  <div>
    <h1><span class="feature-tag">F8</span>Driver wages</h1>
    <p>Each driver is paid for their completed trip hours in a month that has ended. Amount = hours × hourly wage.</p>
  </div>
  <form method="get" class="acts"><input class="input" type="month" name="month" value="<?= e($month) ?>" style="width:auto; height:34px"><button class="btn" type="submit">Show month</button></form>
</div>

<div class="card">
  <div class="card-head">
    <h2><?= e($month) ?><?= $month >= $this_month ? ' <span class="pill warn">not ended yet</span>' : '' ?></h2>
    <form method="post" onsubmit="return confirm('Pay every unpaid driver for <?= e($month) ?>?')"><button class="btn primary" type="submit">Pay all unpaid</button></form>
  </div>
  <div class="card-body flush table-wrap">
    <table class="t">
      <thead><tr><th>Driver</th><th class="num">Completed hours</th><th class="num">Hourly wage</th><th class="num">Amount</th><th>Status</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr><td><b><?= e($r['name']) ?></b></td><td class="num"><?= e($r['hours']) ?></td><td class="num">Tk <?= e($r['hourly_wage']) ?></td>
            <td class="num">Tk <?= e(number_format(($r['payment_id'] ? $r['hours_paid'] * $r['rate_per_hour'] : $r['hours'] * $r['hourly_wage']), 2)) ?></td>
            <td><?= $r['payment_id'] ? '<span class="pill good">paid ' . e($r['paid_on']) . '</span>' : ($r['hours'] > 0 ? '<span class="pill warn">unpaid</span>' : '<span class="pill neutral">no hours</span>') ?></td>
            <td><?php if (!$r['payment_id'] && $r['hours'] > 0): ?>
              <form method="post"><input type="hidden" name="driver_id" value="<?= e($r['driver_id']) ?>"><button class="btn sm primary" type="submit">Pay</button></form>
            <?php endif; ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="card">
  <div class="card-head"><h2>Payment history</h2></div>
  <div class="card-body flush table-wrap">
    <table class="t">
      <thead><tr><th>Month</th><th>Driver</th><th class="num">Hours paid</th><th class="num">Rate</th><th class="num">Amount (calculated)</th><th>Paid on</th><th>Paid by</th></tr></thead>
      <tbody>
      <?php foreach ($history as $h): ?>
        <tr><td><?= e($h['period_month']) ?></td><td><?= e($h['name']) ?></td><td class="num"><?= e($h['hours_paid']) ?></td><td class="num">Tk <?= e($h['rate_per_hour']) ?></td>
            <td class="num"><b>Tk <?= e(number_format($h['amount'], 2)) ?></b></td><td><?= e($h['paid_on']) ?></td><td><?= e($h['paid_by_name']) ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
