<?php
// stops.php — F1 Routes and stops (management): the list of all bus stops.
// Tables used: stop (read + insert), route_stop (to count routes per stop)
require __DIR__ . '/config/db.php';
require __DIR__ . '/includes/auth.php';
$user = require_login(['management']);

// ---------- 1. Handle the "Add stop" form ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');

    if ($name === '') {
        flash_and_go('error', 'Stop name is required.', 'stops.php');
    }
    try {
        $stmt = $conn->prepare('INSERT INTO stop (name) VALUES (?)');
        $stmt->bind_param('s', $name);
        $stmt->execute();
        flash_and_go('success', "Stop \"$name\" added.", 'stops.php');
    } catch (mysqli_sql_exception $ex) {
        // stop.name is UNIQUE, so a second "Farmgate" is refused by the database
        $msg = $ex->getCode() == 1062 ? "A stop called \"$name\" already exists." : db_error_text($ex);
        flash_and_go('error', $msg, 'stops.php');
    }
}

// ---------- 2. Read all stops, with how many routes use each ----------
$stops = $conn->query(
    'SELECT s.stop_id, s.name, COUNT(rs.route_id) AS route_count
     FROM stop s
     LEFT JOIN route_stop rs ON rs.stop_id = s.stop_id
     GROUP BY s.stop_id, s.name
     ORDER BY s.name'
)->fetch_all(MYSQLI_ASSOC);

require __DIR__ . '/includes/header.php';
?>
<h1>Stops</h1>

<form method="post" class="card">
  <h2>Add a stop</h2>
  <label>Stop name <input name="name" required placeholder="e.g. Banani"></label>
  <button type="submit">Add stop</button>
</form>

<table>
  <tr><th>ID</th><th>Stop</th><th>Used on routes</th></tr>
  <?php foreach ($stops as $s): ?>
    <tr>
      <td><?= e($s['stop_id']) ?></td>
      <td><?= e($s['name']) ?></td>
      <td><?= e($s['route_count']) ?></td>
    </tr>
  <?php endforeach; ?>
</table>

<?php require __DIR__ . '/includes/footer.php'; ?>
