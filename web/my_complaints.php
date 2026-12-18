<?php
// my_complaints.php — F6 Passenger complaints (passenger): file a complaint about a trip and
// see the replies and refunds. A passenger sees ONLY their own complaints.
// Rules: the trip must have started (PHP list + trigger trg_complaint_bi),
//        category from a fixed list (ENUM), description 10-500 characters.
// Tables used: complaint, trip, route, bus, passenger, app_user
require __DIR__ . '/config/db.php';
require __DIR__ . '/includes/auth.php';
$user = require_login(['passenger']);
$me = $user['user_id'];                          // = passenger_id (the subclass shares the key)

$categories = ['late' => 'Late bus', 'rude_staff' => 'Rude staff', 'overcrowding' => 'Overcrowding',
               'cleanliness' => 'Cleanliness', 'safety' => 'Safety', 'fare' => 'Fare problem', 'other' => 'Other'];

// ---------- 1. File a complaint ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $trip_id     = (int)$_POST['trip_id'];
    $category    = $_POST['category'] ?? '';
    $description = trim($_POST['description'] ?? '');

    if (!isset($categories[$category])) {
        flash_and_go('error', 'Choose a category.', 'my_complaints.php');
    }
    if (strlen($description) < 10 || strlen($description) > 500) {
        flash_and_go('error', 'Describe the problem in 10 to 500 characters.', 'my_complaints.php');
    }
    try {
        // filed_at = NOW(); status starts as 'open' (column default)
        $stmt = $conn->prepare('INSERT INTO complaint (passenger_id, trip_id, category, description, filed_at)
                                VALUES (?, ?, ?, ?, NOW())');
        $stmt->bind_param('iiss', $me, $trip_id, $category, $description);
        $stmt->execute();
        flash_and_go('success', 'Complaint #' . $conn->insert_id . ' filed. Management will reply here.', 'my_complaints.php');
    } catch (mysqli_sql_exception $ex) {
        flash_and_go('error', db_error_text($ex), 'my_complaints.php');
    }
}

// ---------- 2. Trips that can be complained about: started, not cancelled (newest 30) ----------
$trips = $conn->query(
    "SELECT t.trip_id, t.sched_start, r.code, r.name, b.reg_no
     FROM trip t JOIN route r ON r.route_id = t.route_id JOIN bus b ON b.bus_id = t.bus_id
     WHERE t.sched_start <= NOW() AND t.status <> 'cancelled'
     ORDER BY t.sched_start DESC LIMIT 30"
)->fetch_all(MYSQLI_ASSOC);

// ---------- 3. My details and my complaints ----------
$stmt = $conn->prepare('SELECT u.full_name, p.phone, p.email FROM app_user u
                        JOIN passenger p ON p.passenger_id = u.user_id WHERE u.user_id = ?');
$stmt->bind_param('i', $me);
$stmt->execute();
$profile = $stmt->get_result()->fetch_assoc();

$stmt = $conn->prepare('SELECT c.*, r.code, t.sched_start
                        FROM complaint c
                        JOIN trip t  ON t.trip_id = c.trip_id
                        JOIN route r ON r.route_id = t.route_id
                        WHERE c.passenger_id = ?
                        ORDER BY c.filed_at DESC');
$stmt->bind_param('i', $me);
$stmt->execute();
$mine = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$page_title = 'My complaints';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head">
  <div>
    <h1><span class="feature-tag">F6</span>My complaints</h1>
    <p><?= e($profile['full_name']) ?> · <?= e($profile['phone']) ?><?= $profile['email'] ? ' · ' . e($profile['email']) : '' ?>. Refunds by bKash/Nagad go to this phone unless management uses another account.</p>
  </div>
</div>

<div class="grid g-side-l">
  <form method="post" class="card">
    <div class="card-head"><h2>File a complaint</h2></div>
    <div class="card-body form">
      <div class="field"><label>Trip</label>
        <select class="input" name="trip_id">
          <?php foreach ($trips as $t): ?>
            <option value="<?= e($t['trip_id']) ?>"><?= e(substr($t['sched_start'], 0, 16) . ' · ' . $t['code'] . ' ' . $t['name'] . ' · bus ' . substr($t['reg_no'], -7)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field"><label>What went wrong?</label>
        <select class="input" name="category">
          <?php foreach ($categories as $k => $label): ?><option value="<?= $k ?>"><?= $label ?></option><?php endforeach; ?>
        </select>
      </div>
      <div class="field"><label>Description</label><textarea class="input" name="description" rows="4" minlength="10" maxlength="500" required placeholder="What happened, at which stop, what time?"></textarea></div>
      <button class="btn primary" type="submit">Send complaint</button>
    </div>
  </form>

  <div class="stack">
    <?php if (!$mine): ?><div class="card"><div class="card-body muted">You have not filed any complaints.</div></div><?php endif; ?>
    <?php foreach ($mine as $c): ?>
      <div class="card">
        <div class="card-head">
          <div><h2>#<?= e($c['complaint_id']) ?> · <?= e($categories[$c['category']]) ?></h2>
               <p>Trip <?= e($c['trip_id']) ?> (<span class="code-chip"><?= e($c['code']) ?></span> <?= e(substr($c['sched_start'], 0, 16)) ?>) · filed <?= e(substr($c['filed_at'], 0, 16)) ?></p></div>
          <span class="pill <?= $c['status'] === 'open' ? 'warn' : 'good' ?>"><?= e($c['status']) ?></span>
        </div>
        <div class="card-body">
          <p><?= e($c['description']) ?></p>
          <?php if ($c['status'] === 'resolved'): ?>
            <div class="callout good"><b>Reply:</b> <?= e($c['resolution_note']) ?>
              <?php if ($c['refund_amount'] !== null): ?><br><b>Refund:</b> Tk <?= e($c['refund_amount']) ?> by <?= e($c['refund_method']) ?><?= $c['refund_account'] ? ' to ' . e($c['refund_account']) : '' ?><?php endif; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
