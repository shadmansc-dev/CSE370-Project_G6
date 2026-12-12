<?php
// stops.php — F1 Routes and stops (management): all bus stops.
//   add a stop, rename a stop, delete a stop that no route uses
// Tables used: stop, route_stop, route
require __DIR__ . '/config/db.php';
require __DIR__ . '/includes/auth.php';
$user = require_login(['management']);

// ---------- 1. Handle the forms ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action  = $_POST['action'] ?? '';
    $stop_id = (int)($_POST['stop_id'] ?? 0);
    $name    = trim($_POST['name'] ?? '');

    try {
        // 1a. Add a stop
        if ($action === 'add') {
            if ($name === '') {
                flash_and_go('error', 'Stop name is required.', 'stops.php');
            }
            $stmt = $conn->prepare('INSERT INTO stop (name) VALUES (?)');
            $stmt->bind_param('s', $name);
            $stmt->execute();
            flash_and_go('success', "Stop \"$name\" added.", 'stops.php');
        }

        // 1b. Rename a stop (the new name is shown on every route that uses it)
        if ($action === 'rename') {
            if ($name === '') {
                flash_and_go('error', 'Stop name is required.', 'stops.php');
            }
            $stmt = $conn->prepare('UPDATE stop SET name = ? WHERE stop_id = ?');
            $stmt->bind_param('si', $name, $stop_id);
            $stmt->execute();
            flash_and_go('success', "Stop renamed to \"$name\".", 'stops.php');
        }

        // 1c. Delete a stop. If a route still uses it, the foreign key
        //     route_stop.stop_id -> stop refuses the delete (error 1451).
        if ($action === 'delete') {
            $stmt = $conn->prepare('DELETE FROM stop WHERE stop_id = ?');
            $stmt->bind_param('i', $stop_id);
            $stmt->execute();
            flash_and_go('success', 'Stop deleted.', 'stops.php');
        }

    } catch (mysqli_sql_exception $ex) {
        if ($ex->getCode() == 1062) {            // stop.name is UNIQUE
            $msg = "A stop called \"$name\" already exists.";
        } elseif ($ex->getCode() == 1451) {      // still used by route_stop
            $msg = 'This stop is used on a route. Remove it from the route first.';
        } else {
            $msg = db_error_text($ex);
        }
        flash_and_go('error', $msg, 'stops.php');
    }
}

// ---------- 2. Read all stops, with the routes that use each one ----------
$stops = $conn->query(
    "SELECT s.stop_id, s.name,
            COUNT(rs.route_id) AS route_count,
            GROUP_CONCAT(r.code ORDER BY r.code SEPARATOR ', ') AS route_codes
     FROM stop s
     LEFT JOIN route_stop rs ON rs.stop_id = s.stop_id
     LEFT JOIN route r       ON r.route_id = rs.route_id
     GROUP BY s.stop_id, s.name
     ORDER BY s.name"
)->fetch_all(MYSQLI_ASSOC);

$page_title = 'Stops';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head">
  <div>
    <h1><span class="feature-tag">F1</span>Stops</h1>
    <p>Every bus stop in the city. A stop can be on many routes; a stop that no route uses can be deleted.</p>
  </div>
</div>

<div class="grid g-side">
  <div class="card">
    <div class="card-head"><h2>All stops (<?= count($stops) ?>)</h2></div>
    <div class="card-body flush table-wrap">
      <table class="t">
        <thead><tr><th>Stop</th><th>Used on routes</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($stops as $s): ?>
          <tr>
            <td><b><?= e($s['name']) ?></b></td>
            <td>
              <?php if ($s['route_count'] > 0): ?>
                <?php foreach (explode(', ', $s['route_codes']) as $code): ?>
                  <span class="code-chip"><?= e($code) ?></span>
                <?php endforeach; ?>
              <?php else: ?>
                <span class="pill neutral">not used</span>
              <?php endif; ?>
            </td>
            <td class="acts-cell">
              <div class="acts">
                <details class="edit">
                  <summary class="btn sm">Rename</summary>
                  <form method="post" class="edit-box">
                    <input type="hidden" name="action" value="rename">
                    <input type="hidden" name="stop_id" value="<?= e($s['stop_id']) ?>">
                    <input class="input" name="name" required value="<?= e($s['name']) ?>">
                    <button class="btn primary sm" type="submit">Save</button>
                  </form>
                </details>
                <form method="post" class="inline" onsubmit="return confirm('Delete this stop?')">
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="stop_id" value="<?= e($s['stop_id']) ?>">
                  <button class="btn sm danger" type="submit">Delete</button>
                </form>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <form method="post" class="card">
    <div class="card-head"><h2>Add a stop</h2></div>
    <div class="card-body form">
      <input type="hidden" name="action" value="add">
      <div class="field"><label>Stop name</label><input class="input" name="name" required placeholder="e.g. Mirpur 2"></div>
      <button class="btn primary" type="submit">Add stop</button>
    </div>
  </form>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
