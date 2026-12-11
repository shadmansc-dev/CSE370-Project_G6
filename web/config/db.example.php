<?php
// config/db.example.php  ->  copy this file to config/db.php and put your own values there.
// config/db.php is in .gitignore, so your real password never goes to GitHub.
// Opens ONE connection to MySQL that every page can use as $conn.

$DB_HOST = 'localhost';
$DB_USER = 'root';      // XAMPP default user
$DB_PASS = '';          // XAMPP default password is empty
$DB_NAME = 'cityroute';

// Make mysqli throw an error (exception) when a query fails, instead of failing silently.
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$conn = new mysqli($DB_HOST, $DB_USER, $DB_PASS, $DB_NAME);
$conn->set_charset('utf8mb4');
