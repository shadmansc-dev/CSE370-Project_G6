# CityRoute website (PHP + MySQL/MariaDB on XAMPP)

All PHP lives in this `web/` folder. The database script is `../database/cityroute.sql`.

## Setup on your laptop
1. The repo clone must be inside XAMPP's `htdocs`, e.g. `C:\xampp\htdocs\CSE370-Project_G6\`.
   (Apache only runs PHP from `htdocs`.)
2. Copy `web/config/db.example.php` to `web/config/db.php`. With default XAMPP you don't need to change anything.
   `db.php` is in `.gitignore`, so it is never committed.
3. XAMPP Control Panel: start **Apache** and **MySQL**.
4. http://localhost/phpmyadmin → **Import** → choose `database/cityroute.sql` → **Import/Go**.
   This creates the `cityroute` database: 16 tables, triggers (role checks + F7 rules), sample data.
   Re-importing resets the database to the sample data.
5. Open http://localhost/CSE370-Project_G6/web/

## Demo logins (passwords are stored as bcrypt hashes in the database)
| Role | Username | Password |
|---|---|---|
| Management | admin | admin123 |
| Scheduler | scheduler | sched123 |
| Depot manager | depot1 | depot123 |
| Depot manager | depot2 | depot456 |
| Passenger | tanvir | tanvir123 |
| Passenger | mim | mim123 |
| Passenger | arif | arif123 |

New passengers can sign up on "Passenger sign up". Staff accounts come from the SQL file.

## Files
```
web/
├── index.php            → sends you to login or dashboard
├── login.php            → login for all 4 roles
├── register.php         → passenger sign-up (app_user + passenger in one transaction)
├── logout.php
├── dashboard.php        → first page after login, depends on role
├── stops.php, routes.php, route_view.php      → F1 Routes and stops (management)
├── buses.php, bus_view.php                    → F4 Buses and maintenance + F5 Fuel (depot manager)
├── trips.php, trip_view.php, leave.php        → F7 Trip scheduling (scheduler)
├── config/
│   ├── db.example.php   → committed template
│   └── db.php           → your local copy (ignored by git)
├── includes/
│   ├── auth.php         → session, require_login(), e(), flash_and_go(), db_error_text()
│   ├── header.php       → page top + menu
│   └── footer.php
└── assets/style.css
```

## Progress
- [x] Step 1: login, passenger sign-up, logout, role-based dashboard
- [x] F1 Routes and stops (management)            → docs/guides/01_F1_Routes_and_Stops.md
- [x] F4 Buses and maintenance + F5 Fuel (depot)  → docs/guides/02_F4_F5_Buses_Maintenance_Fuel.md
- [x] F7 Trip scheduling with conflict checks     → docs/guides/03_F7_Trip_Scheduling.md
Start with docs/guides/00_START_HERE.md.
