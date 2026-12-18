-- =====================================================================
--  CityRoute — CSE370 Database Project
--  Database script: database creation, table creation (3NF schema), sample data
--  Import in phpMyAdmin (Import tab) or: mysql -u root < cityroute.sql
-- =====================================================================


-- ---------------------------------------------------------------------
-- 1. DATABASE CREATION
-- ---------------------------------------------------------------------
DROP DATABASE IF EXISTS cityroute;
CREATE DATABASE cityroute;
USE cityroute;


-- ---------------------------------------------------------------------
-- 2. TABLE CREATION (16 relations, all in 3NF)
--    Order matters: a table is created after the tables it references.
-- ---------------------------------------------------------------------

-- APP_USER: superclass of MANAGEMENT, SCHEDULER, DEPOT_MANAGER, PASSENGER
CREATE TABLE app_user (
  user_id       INT AUTO_INCREMENT PRIMARY KEY,
  username      VARCHAR(40)  NOT NULL UNIQUE,
  full_name     VARCHAR(80)  NOT NULL,
  role          ENUM('management','scheduler','depot','passenger') NOT NULL,
  password_hash VARCHAR(100) NOT NULL
);

-- PASSENGER: subclass of APP_USER (shares its key)
CREATE TABLE passenger (
  passenger_id INT PRIMARY KEY,
  phone        VARCHAR(20)  NOT NULL UNIQUE,
  email        VARCHAR(100) NULL,
  FOREIGN KEY (passenger_id) REFERENCES app_user(user_id) ON DELETE CASCADE
);

CREATE TABLE depot (
  depot_id   INT AUTO_INCREMENT PRIMARY KEY,
  name       VARCHAR(80) NOT NULL UNIQUE,
  manager_id INT NOT NULL,                                   -- DEPOT_MANAGER Manages DEPOT
  FOREIGN KEY (manager_id) REFERENCES app_user(user_id)
);

CREATE TABLE bus (
  bus_id            INT AUTO_INCREMENT PRIMARY KEY,
  reg_no            VARCHAR(30) NOT NULL UNIQUE,
  model             VARCHAR(50) NOT NULL,
  capacity          INT NOT NULL CHECK (capacity > 0),
  status            ENUM('active','maintenance','retired') NOT NULL DEFAULT 'active',
  depot_id          INT NOT NULL,                            -- DEPOT Houses BUS
  service_km_limit  INT NOT NULL DEFAULT 10000,
  service_day_limit INT NOT NULL DEFAULT 90,
  FOREIGN KEY (depot_id) REFERENCES depot(depot_id)
);

CREATE TABLE route (
  route_id INT AUTO_INCREMENT PRIMARY KEY,
  code     VARCHAR(10)  NOT NULL UNIQUE,
  name     VARCHAR(100) NOT NULL
);

CREATE TABLE stop (
  stop_id INT AUTO_INCREMENT PRIMARY KEY,
  name    VARCHAR(100) NOT NULL UNIQUE
);

-- ROUTE_STOP: the ordered list of stops on a route (ROUTE Has_Stop STOP)
CREATE TABLE route_stop (
  route_id          INT NOT NULL,
  seq               INT NOT NULL,
  stop_id           INT NOT NULL,
  dist_from_prev_km DECIMAL(6,2) NOT NULL CHECK (dist_from_prev_km >= 0),
  PRIMARY KEY (route_id, seq),
  UNIQUE (route_id, stop_id),
  FOREIGN KEY (route_id) REFERENCES route(route_id) ON DELETE CASCADE,
  FOREIGN KEY (stop_id)  REFERENCES stop(stop_id)
);

-- FARE_RATE: ROUTE Priced_By FARE_RATE, MANAGEMENT Sets FARE_RATE
CREATE TABLE fare_rate (
  rate_id     INT AUTO_INCREMENT PRIMARY KEY,
  route_id    INT NOT NULL,
  rate_per_km DECIMAL(6,2) NOT NULL CHECK (rate_per_km > 0),
  min_fare    DECIMAL(8,2) NOT NULL CHECK (min_fare >= 0),
  valid_from  DATE NOT NULL,
  valid_to    DATE NULL,                                     -- NULL = still in use
  set_by      INT NOT NULL,
  UNIQUE (route_id, valid_from),
  FOREIGN KEY (route_id) REFERENCES route(route_id) ON DELETE CASCADE,
  FOREIGN KEY (set_by)   REFERENCES app_user(user_id)
);

-- MAINTENANCE_LOG: BUS Serviced, DEPOT_MANAGER Records_Service
CREATE TABLE maintenance_log (
  service_id   INT AUTO_INCREMENT PRIMARY KEY,
  bus_id       INT NOT NULL,
  service_date DATE NOT NULL,
  odometer_km  INT NOT NULL CHECK (odometer_km >= 0),
  recorded_by  INT NOT NULL,
  FOREIGN KEY (bus_id)      REFERENCES bus(bus_id),
  FOREIGN KEY (recorded_by) REFERENCES app_user(user_id)
);

-- FUEL_LOG: BUS Refuelled
CREATE TABLE fuel_log (
  fuel_id     INT AUTO_INCREMENT PRIMARY KEY,
  bus_id      INT NOT NULL,
  filled_at   DATETIME NOT NULL,
  odometer_km INT NOT NULL,
  litres      DECIMAL(6,2) NOT NULL CHECK (litres > 0),
  FOREIGN KEY (bus_id) REFERENCES bus(bus_id)
);

CREATE TABLE driver (
  driver_id      INT AUTO_INCREMENT PRIMARY KEY,
  name           VARCHAR(80) NOT NULL,
  licence_no     VARCHAR(30) NOT NULL UNIQUE,
  licence_expiry DATE NOT NULL,
  phone          VARCHAR(20) NULL,
  hourly_wage    DECIMAL(8,2) NOT NULL CHECK (hourly_wage > 0)
);

-- DRIVER_LEAVE: DRIVER Takes, SCHEDULER Approves
CREATE TABLE driver_leave (
  leave_id    INT AUTO_INCREMENT PRIMARY KEY,
  driver_id   INT NOT NULL,
  from_date   DATE NOT NULL,
  to_date     DATE NOT NULL,
  reason      VARCHAR(100) NULL,
  approved_by INT NOT NULL,
  CHECK (to_date >= from_date),
  FOREIGN KEY (driver_id)   REFERENCES driver(driver_id) ON DELETE CASCADE,
  FOREIGN KEY (approved_by) REFERENCES app_user(user_id)
);

-- TRIP: ROUTE Runs, BUS Assigned, DRIVER Drives, SCHEDULER Schedules
CREATE TABLE trip (
  trip_id      INT AUTO_INCREMENT PRIMARY KEY,
  route_id     INT NOT NULL,
  bus_id       INT NOT NULL,
  driver_id    INT NOT NULL,
  sched_start  DATETIME NOT NULL,
  sched_end    DATETIME NOT NULL,
  status       ENUM('scheduled','completed','cancelled') NOT NULL DEFAULT 'scheduled',
  fare_revenue DECIMAL(10,2) NOT NULL DEFAULT 0 CHECK (fare_revenue >= 0),
  created_by   INT NOT NULL,
  CHECK (sched_end > sched_start),
  FOREIGN KEY (route_id)   REFERENCES route(route_id),
  FOREIGN KEY (bus_id)     REFERENCES bus(bus_id),
  FOREIGN KEY (driver_id)  REFERENCES driver(driver_id),
  FOREIGN KEY (created_by) REFERENCES app_user(user_id)
);

-- STOP_ARRIVAL: weak entity of TRIP (partial key seq) — TRIP Records
CREATE TABLE stop_arrival (
  trip_id        INT NOT NULL,
  seq            INT NOT NULL,
  sched_arrival  DATETIME NOT NULL,
  actual_arrival DATETIME NULL,
  boarded        INT NOT NULL DEFAULT 0 CHECK (boarded >= 0),
  departed       INT NOT NULL DEFAULT 0 CHECK (departed >= 0),
  PRIMARY KEY (trip_id, seq),
  FOREIGN KEY (trip_id) REFERENCES trip(trip_id) ON DELETE CASCADE
);

-- COMPLAINT: PASSENGER Files, About TRIP, MANAGEMENT Resolves (+ refund fields)
CREATE TABLE complaint (
  complaint_id    INT AUTO_INCREMENT PRIMARY KEY,
  passenger_id    INT NOT NULL,
  trip_id         INT NOT NULL,
  category        ENUM('late','rude_staff','overcrowding','cleanliness','safety','fare','other') NOT NULL,
  description     VARCHAR(500) NOT NULL,
  filed_at        DATETIME NOT NULL,
  status          ENUM('open','resolved') NOT NULL DEFAULT 'open',
  resolved_by     INT NULL,
  resolved_at     DATETIME NULL,
  resolution_note VARCHAR(300) NULL,
  refund_amount   DECIMAL(8,2) NULL,
  refund_method   ENUM('cash','bkash','nagad','bank') NULL,
  refund_account  VARCHAR(40) NULL,
  -- F6: open = nothing filled in; resolved = who, when and a note are all filled in
  CONSTRAINT chk_complaint_status CHECK (
       (status = 'open'     AND resolved_by IS NULL     AND resolved_at IS NULL)
    OR (status = 'resolved' AND resolved_by IS NOT NULL AND resolved_at IS NOT NULL AND resolution_note IS NOT NULL)),
  -- F6: refund (composite attribute) = all three parts empty, or a full refund on a
  --     resolved complaint (account needed unless the method is cash)
  CONSTRAINT chk_complaint_refund CHECK (
       (refund_amount IS NULL AND refund_method IS NULL AND refund_account IS NULL)
    OR (status = 'resolved' AND refund_amount > 0 AND refund_method IS NOT NULL
        AND (refund_method = 'cash' OR refund_account IS NOT NULL))),
  FOREIGN KEY (passenger_id) REFERENCES passenger(passenger_id),
  FOREIGN KEY (trip_id)      REFERENCES trip(trip_id) ON DELETE CASCADE,
  FOREIGN KEY (resolved_by)  REFERENCES app_user(user_id)
);

-- WAGE_PAYMENT: DRIVER Receives, MANAGEMENT Pays
-- (amount is NOT stored: it is hours_paid * rate_per_hour — removed for 3NF)
CREATE TABLE wage_payment (
  payment_id    INT AUTO_INCREMENT PRIMARY KEY,
  driver_id     INT NOT NULL,
  paid_by       INT NOT NULL,
  period_month  CHAR(7) NOT NULL,                            -- e.g. '2026-11'
  hours_paid    DECIMAL(6,2) NOT NULL CHECK (hours_paid > 0),
  rate_per_hour DECIMAL(8,2) NOT NULL CHECK (rate_per_hour > 0),
  paid_on       DATE NOT NULL,
  UNIQUE (driver_id, period_month),
  FOREIGN KEY (driver_id) REFERENCES driver(driver_id) ON DELETE CASCADE,
  FOREIGN KEY (paid_by)   REFERENCES app_user(user_id)
);



-- ---------------------------------------------------------------------
-- 2b. VIEW (F9 Daily overview)
--    A view is a saved SELECT that can be read like a table. This one adds
--    each trip's worst delay (in minutes) at any of its stops.
-- ---------------------------------------------------------------------
CREATE VIEW v_trip_delay AS
SELECT t.trip_id, t.route_id, t.bus_id, t.driver_id, t.sched_start, t.sched_end, t.status,
       (SELECT MAX(TIMESTAMPDIFF(MINUTE, sa.sched_arrival, sa.actual_arrival))
          FROM stop_arrival sa
         WHERE sa.trip_id = t.trip_id) AS max_delay_min
FROM trip t;


-- ---------------------------------------------------------------------
-- 3. TRIGGERS
--    a) Role checks: a foreign key only says "this user exists". It cannot
--       say "this user is a scheduler". check_role() refuses a row whose
--       user has the wrong role.
--    b) F1 rules: the stops of a route that has trips are locked, and a
--       route keeps at least 2 stops.
--    c) F7 rules: trip conflict checks and the driver-leave rule, checked on
--       INSERT and on UPDATE, so the database itself refuses a bad trip.
--    d) F8 rules: max 8 hours per day and min 10 hours rest (inside check_trip),
--       wages only for an ended month.
--    e) F5 rule: fuel odometer must increase.  F6 rules: complaint only about a
--       started trip; a resolved complaint is final.
-- ---------------------------------------------------------------------
DELIMITER $$

-- One shared procedure: raise an error if user uid does not have role need_role
CREATE PROCEDURE check_role(IN uid INT, IN need_role VARCHAR(20), IN msg VARCHAR(120))
BEGIN
  IF uid IS NOT NULL AND
     (SELECT role FROM app_user WHERE user_id = uid) <> need_role THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = msg;
  END IF;
END$$

CREATE TRIGGER trg_passenger_bi BEFORE INSERT ON passenger FOR EACH ROW
  CALL check_role(NEW.passenger_id, 'passenger', 'NOT_PASSENGER: passenger_id must be a passenger user')$$

CREATE TRIGGER trg_passenger_bu BEFORE UPDATE ON passenger FOR EACH ROW
  CALL check_role(NEW.passenger_id, 'passenger', 'NOT_PASSENGER: passenger_id must be a passenger user')$$

CREATE TRIGGER trg_depot_bi BEFORE INSERT ON depot FOR EACH ROW
  CALL check_role(NEW.manager_id, 'depot', 'NOT_DEPOT_MANAGER: depot.manager_id must be a depot manager')$$

CREATE TRIGGER trg_depot_bu BEFORE UPDATE ON depot FOR EACH ROW
  CALL check_role(NEW.manager_id, 'depot', 'NOT_DEPOT_MANAGER: depot.manager_id must be a depot manager')$$

CREATE TRIGGER trg_fare_rate_bi BEFORE INSERT ON fare_rate FOR EACH ROW
  CALL check_role(NEW.set_by, 'management', 'NOT_MANAGEMENT: only management can set a fare rate')$$

CREATE TRIGGER trg_fare_rate_bu BEFORE UPDATE ON fare_rate FOR EACH ROW
  CALL check_role(NEW.set_by, 'management', 'NOT_MANAGEMENT: only management can set a fare rate')$$

CREATE TRIGGER trg_maintenance_log_bi BEFORE INSERT ON maintenance_log FOR EACH ROW
  CALL check_role(NEW.recorded_by, 'depot', 'NOT_DEPOT_MANAGER: only a depot manager can record a service')$$

CREATE TRIGGER trg_maintenance_log_bu BEFORE UPDATE ON maintenance_log FOR EACH ROW
  CALL check_role(NEW.recorded_by, 'depot', 'NOT_DEPOT_MANAGER: only a depot manager can record a service')$$

-- ---- F1 rules: a route's stop list ----------------------------------
-- Trips copy their route's stop list (stop_arrival.seq = route_stop.seq), so the
-- stops of a route that already has trips must not change. A route without
-- trips (for example a newly created one) can be edited freely.
CREATE PROCEDURE check_route_unlocked(IN p_route INT)
BEGIN
  IF EXISTS (SELECT 1 FROM trip WHERE route_id = p_route) THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'ROUTE_HAS_TRIPS: this route already has trips, so its stops cannot be changed';
  END IF;
END$$

CREATE TRIGGER trg_route_stop_bi BEFORE INSERT ON route_stop FOR EACH ROW
  CALL check_route_unlocked(NEW.route_id)$$

CREATE TRIGGER trg_route_stop_bu BEFORE UPDATE ON route_stop FOR EACH ROW
  CALL check_route_unlocked(NEW.route_id)$$

-- Deleting one stop: the route must keep at least 2 stops (ROUTE is total in Has_Stop).
-- (Deleting a whole route removes its stops through ON DELETE CASCADE; foreign-key
--  cascades do not fire triggers, so that is allowed.)
CREATE TRIGGER trg_route_stop_bd BEFORE DELETE ON route_stop FOR EACH ROW
BEGIN
  CALL check_route_unlocked(OLD.route_id);
  IF (SELECT COUNT(*) FROM route_stop WHERE route_id = OLD.route_id) <= 2 THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'MIN_TWO_STOPS: a route must keep at least 2 stops';
  END IF;
END$$

-- ---- F7 rules: driver leave ------------------------------------------
-- Leave cannot be approved while the driver has a scheduled trip in those days.
CREATE PROCEDURE check_leave(IN p_leave_id INT, IN p_driver INT, IN p_from DATE, IN p_to DATE)
BEGIN
  IF EXISTS (SELECT 1 FROM trip
             WHERE driver_id = p_driver AND status = 'scheduled'
               AND DATE(sched_start) BETWEEN p_from AND p_to) THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'LEAVE_CLASH: the driver has a scheduled trip in these days';
  END IF;
END$$

CREATE TRIGGER trg_driver_leave_bi BEFORE INSERT ON driver_leave FOR EACH ROW
BEGIN
  CALL check_role(NEW.approved_by, 'scheduler', 'NOT_SCHEDULER: only a scheduler can approve leave');
  CALL check_leave(NULL, NEW.driver_id, NEW.from_date, NEW.to_date);
END$$

CREATE TRIGGER trg_driver_leave_bu BEFORE UPDATE ON driver_leave FOR EACH ROW
BEGIN
  CALL check_role(NEW.approved_by, 'scheduler', 'NOT_SCHEDULER: only a scheduler can approve leave');
  CALL check_leave(NEW.leave_id, NEW.driver_id, NEW.from_date, NEW.to_date);
END$$

-- ---- F7 + F8 rules: trip checks (run on INSERT and on UPDATE) --------
-- Rules 1-5 are F7 (conflicts), rules 6-7 are F8 (driver duty rules).
-- Only checked while the trip is 'scheduled' (a cancelled or completed trip
-- does not block anything). p_trip_id is NULL for a new trip.
CREATE PROCEDURE check_trip(IN p_trip_id INT, IN p_status VARCHAR(20),
                            IN p_bus INT, IN p_driver INT,
                            IN p_start DATETIME, IN p_end DATETIME)
BEGIN
  IF p_status = 'scheduled' THEN

    -- 1. the bus must be active (not in maintenance or retired)
    IF (SELECT status FROM bus WHERE bus_id = p_bus) <> 'active' THEN
      SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'BUS_NOT_ACTIVE: this bus is in maintenance or retired';
    END IF;

    -- 2. the bus must not be on another scheduled trip at an overlapping time
    IF EXISTS (SELECT 1 FROM trip
               WHERE bus_id = p_bus AND status = 'scheduled'
                 AND (p_trip_id IS NULL OR trip_id <> p_trip_id)
                 AND sched_start < p_end AND sched_end > p_start) THEN
      SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'BUS_BUSY: this bus already has a trip at that time';
    END IF;

    -- 3. the driver must not be on another scheduled trip at an overlapping time
    IF EXISTS (SELECT 1 FROM trip
               WHERE driver_id = p_driver AND status = 'scheduled'
                 AND (p_trip_id IS NULL OR trip_id <> p_trip_id)
                 AND sched_start < p_end AND sched_end > p_start) THEN
      SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'DRIVER_BUSY: this driver already has a trip at that time';
    END IF;

    -- 4. the driver must not be on approved leave that day
    IF EXISTS (SELECT 1 FROM driver_leave
               WHERE driver_id = p_driver
                 AND DATE(p_start) BETWEEN from_date AND to_date) THEN
      SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'DRIVER_ON_LEAVE: this driver is on leave that day';
    END IF;

    -- 5. the driver's licence must still be valid on the trip date
    IF (SELECT licence_expiry FROM driver WHERE driver_id = p_driver) < DATE(p_start) THEN
      SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'LICENCE_EXPIRED: the driver''s licence has expired';
    END IF;

    -- 6. (F8) at most 8 working hours (480 minutes) per driver per day
    IF (SELECT COALESCE(SUM(TIMESTAMPDIFF(MINUTE, sched_start, sched_end)), 0)
          FROM trip
         WHERE driver_id = p_driver AND status <> 'cancelled'
           AND DATE(sched_start) = DATE(p_start)
           AND (p_trip_id IS NULL OR trip_id <> p_trip_id))
       + TIMESTAMPDIFF(MINUTE, p_start, p_end) > 480 THEN
      SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'MAX_HOURS: the driver would work more than 8 hours that day';
    END IF;

    -- 7. (F8) at least 10 hours of rest between shifts on different days:
    --    no trip on another day may end less than 10 h before this one starts,
    --    or start less than 10 h after this one ends
    IF EXISTS (SELECT 1 FROM trip
               WHERE driver_id = p_driver AND status <> 'cancelled'
                 AND (p_trip_id IS NULL OR trip_id <> p_trip_id)
                 AND DATE(sched_start) <> DATE(p_start)
                 AND sched_end   > p_start - INTERVAL 10 HOUR
                 AND sched_start < p_end   + INTERVAL 10 HOUR) THEN
      SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'MIN_REST: the driver needs at least 10 hours of rest between shifts';
    END IF;

  END IF;
END$$

CREATE TRIGGER trg_trip_bi BEFORE INSERT ON trip FOR EACH ROW
BEGIN
  CALL check_role(NEW.created_by, 'scheduler', 'NOT_SCHEDULER: only a scheduler can create a trip');
  CALL check_trip(NULL, NEW.status, NEW.bus_id, NEW.driver_id, NEW.sched_start, NEW.sched_end);
END$$

CREATE TRIGGER trg_trip_bu BEFORE UPDATE ON trip FOR EACH ROW
BEGIN
  CALL check_role(NEW.created_by, 'scheduler', 'NOT_SCHEDULER: only a scheduler can create a trip');
  CALL check_trip(NEW.trip_id, NEW.status, NEW.bus_id, NEW.driver_id, NEW.sched_start, NEW.sched_end);
END$$

-- ---- F5 rule: fuel odometer must go up ---------------------------------
-- A new fill's odometer must be higher than every earlier fill of that bus.
CREATE TRIGGER trg_fuel_log_bi BEFORE INSERT ON fuel_log FOR EACH ROW
BEGIN
  IF NEW.odometer_km <= (SELECT COALESCE(MAX(odometer_km), -1) FROM fuel_log WHERE bus_id = NEW.bus_id) THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'ODOMETER_NOT_INCREASING: the odometer must be higher than the last fill';
  END IF;
END$$

-- ---- F6 rules: complaints ----------------------------------------------
-- A complaint can only be about a trip that had already started, and a
-- resolved complaint is final (it cannot be changed again).
CREATE TRIGGER trg_complaint_bi BEFORE INSERT ON complaint FOR EACH ROW
BEGIN
  CALL check_role(NEW.resolved_by, 'management', 'NOT_MANAGEMENT: only management can resolve a complaint');
  IF (SELECT sched_start FROM trip WHERE trip_id = NEW.trip_id) > NEW.filed_at THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'TRIP_NOT_STARTED: you can only complain about a trip that has started';
  END IF;
END$$

CREATE TRIGGER trg_complaint_bu BEFORE UPDATE ON complaint FOR EACH ROW
BEGIN
  CALL check_role(NEW.resolved_by, 'management', 'NOT_MANAGEMENT: only management can resolve a complaint');
  IF OLD.status = 'resolved' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'ALREADY_RESOLVED: a resolved complaint cannot be changed';
  END IF;
END$$

-- ---- F8 rule: wages are paid only for a month that has ended ------------
CREATE TRIGGER trg_wage_payment_bi BEFORE INSERT ON wage_payment FOR EACH ROW
BEGIN
  CALL check_role(NEW.paid_by, 'management', 'NOT_MANAGEMENT: only management can pay wages');
  IF NEW.period_month >= DATE_FORMAT(CURDATE(), '%Y-%m') THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'MONTH_NOT_ENDED: wages can only be paid for a month that has ended';
  END IF;
END$$

CREATE TRIGGER trg_wage_payment_bu BEFORE UPDATE ON wage_payment FOR EACH ROW
  CALL check_role(NEW.paid_by, 'management', 'NOT_MANAGEMENT: only management can pay wages')$$


DELIMITER ;

-- ---------------------------------------------------------------------
-- 4. INSERTING SAMPLE DATA
-- ---------------------------------------------------------------------

-- Users: 1 management, 1 scheduler, 2 depot managers, 3 passengers
-- Passwords are stored as bcrypt hashes (PHP password_hash). Plain passwords for the demo:
--   admin      / admin123
--   scheduler  / sched123
--   depot1     / depot123
--   depot2     / depot456
--   tanvir     / tanvir123
--   mim        / mim123
--   arif       / arif123
INSERT INTO app_user (user_id, username, full_name, role, password_hash) VALUES
 (1, 'admin', 'Rahim Uddin', 'management', '$2y$10$iEwlqXNF5qkUjnfoPszjhOfJQnpTlqzzNOumD8k7FIXDze6n9gLbq'),
 (2, 'scheduler', 'Nusrat Jahan', 'scheduler', '$2y$10$jnkYmF/XV9ZpY9.zqwyBpO8nAuL5xDa/40IDs8PdiLQn5c4QuM2um'),
 (3, 'depot1', 'Karim Hossain', 'depot', '$2y$10$BOkham844NetujY.v2a2peMJ/.zL3t8UzRsX1O5g.ge02fGEUxUgG'),
 (4, 'depot2', 'Sadia Islam', 'depot', '$2y$10$uAAwWmRWZLSi8hWED2vJ6.ryLa00RIWO8KAbXq/PN6Y2mzd1ys2hO'),
 (5, 'tanvir', 'Tanvir Ahmed', 'passenger', '$2y$10$E1.y9MwEg.dWatTeTs96ZOVNa4lLuqySjML9DtzFuqTmiS3XmE9pa'),
 (6, 'mim', 'Mim Akter', 'passenger', '$2y$10$tSX2v51qHF3SS9JJuX3JJ.njmnSFZK2AEctPtoPrLZKogNWzo.qPG'),
 (7, 'arif', 'Arif Chowdhury', 'passenger', '$2y$10$ACGrEWE8Nz1CZUPTJnxcOOZoFoMLrUN4gejbB0ERVbze1mSYvCcaW');

INSERT INTO passenger (passenger_id, phone, email) VALUES
 (5, '01711000001', 'tanvir@mail.com'),
 (6, '01811000002', 'mim@mail.com'),
 (7, '01911000003', NULL);

INSERT INTO depot (depot_id, name, manager_id) VALUES
 (1, 'Mohakhali Depot', 3),
 (2, 'Mirpur Depot',    4),
 (3, 'Motijheel Depot', 3);

INSERT INTO bus (bus_id, reg_no, model, capacity, status, depot_id, service_km_limit, service_day_limit) VALUES
 (1, 'DHAKA-METRO-BA-11-0001', 'Ashok Leyland Viking', 52, 'active',      1, 10000, 90),
 (2, 'DHAKA-METRO-BA-11-0002', 'Tata LP 909',          40, 'active',      1,  8000, 60),
 (3, 'DHAKA-METRO-BA-11-0003', 'Hino AK1J',            48, 'maintenance', 2, 12000, 120),
 (4, 'DHAKA-METRO-BA-11-0004', 'Ashok Leyland Viking', 52, 'active',      3, 10000, 90);

INSERT INTO route (route_id, code, name) VALUES
 (1, 'R1', 'Gulshan 2 - Motijheel'),
 (2, 'R2', 'Mirpur 10 - Shahbag'),
 (3, 'R3', 'Uttara - Mohakhali'),
 (4, 'R4', 'Badda - Motijheel');

-- 22 stops: 20 are used by routes, 2 (Mirpur 1, Dhanmondi 27) are not used yet
INSERT INTO stop (stop_id, name) VALUES
 (1, 'Gulshan 2'),
 (2, 'Gulshan 1'),
 (3, 'Mohakhali'),
 (4, 'Farmgate'),
 (5, 'Shahbag'),
 (6, 'Motijheel'),
 (7, 'Mirpur 10'),
 (8, 'Agargaon'),
 (9, 'Bijoy Sarani'),
 (10, 'Karwan Bazar'),
 (11, 'Uttara'),
 (12, 'Airport'),
 (13, 'Khilkhet'),
 (14, 'Kuril'),
 (15, 'Banani'),
 (16, 'Badda'),
 (17, 'Rampura'),
 (18, 'Malibagh'),
 (19, 'Kakrail'),
 (20, 'Paltan'),
 (21, 'Mirpur 1'),
 (22, 'Dhanmondi 27');

-- 6 stops per route (ROUTE is total in Has_Stop); first stop distance = 0
-- R1, R2, R3 have trips (their stops are locked); R4 has no trips (fully editable)
INSERT INTO route_stop (route_id, seq, stop_id, dist_from_prev_km) VALUES
 (1, 1,  1, 0.00),
 (1, 2,  2, 1.50),
 (1, 3,  3, 2.80),
 (1, 4,  4, 3.20),
 (1, 5,  5, 2.60),
 (1, 6,  6, 3.40),
 (2, 1,  7, 0.00),
 (2, 2,  8, 3.00),
 (2, 3,  9, 2.20),
 (2, 4,  4, 1.50),
 (2, 5, 10, 1.00),
 (2, 6,  5, 1.80),
 (3, 1, 11, 0.00),
 (3, 2, 12, 3.50),
 (3, 3, 13, 2.00),
 (3, 4, 14, 2.20),
 (3, 5, 15, 3.00),
 (3, 6,  3, 2.00),
 (4, 1, 16, 0.00),
 (4, 2, 17, 2.50),
 (4, 3, 18, 2.00),
 (4, 4, 19, 1.50),
 (4, 5, 20, 1.20),
 (4, 6,  6, 1.30);

-- every route has a fare rate (ROUTE is total in Priced_By); route 1 shows a rate change
INSERT INTO fare_rate (rate_id, route_id, rate_per_km, min_fare, valid_from, valid_to, set_by) VALUES
 (1, 1, 2.20, 10.00, '2026-01-01', '2026-06-30', 1),
 (2, 1, 2.45, 10.00, '2026-07-01', NULL,         1),
 (3, 2, 2.45, 10.00, '2026-07-01', NULL,         1),
 (4, 3, 2.50, 12.00, '2026-07-01', NULL,         1),
 (5, 4, 2.45, 10.00, '2026-07-01', NULL,         1);

INSERT INTO maintenance_log (service_id, bus_id, service_date, odometer_km, recorded_by) VALUES
 (1, 1, '2026-09-15', 45200, 3),
 (2, 2, '2026-10-02', 31800, 3),
 (3, 3, '2026-08-20', 60500, 4);

INSERT INTO fuel_log (fuel_id, bus_id, filled_at, odometer_km, litres) VALUES
 (1, 1, '2026-11-18 07:30:00', 48900, 60.00),
 (2, 2, '2026-11-18 07:45:00', 34100, 45.50),
 (3, 4, '2026-11-19 06:50:00', 22300, 58.00),
 (4, 1, '2026-11-25 07:20:00', 49450, 61.00),
 (5, 2, '2026-11-26 07:40:00', 34520, 44.00),
 (6, 3, '2026-08-22 07:10:00', 60600, 58.00),
 (7, 3, '2026-08-30 07:15:00', 60950, 61.50);

INSERT INTO driver (driver_id, name, licence_no, licence_expiry, phone, hourly_wage) VALUES
 (1, 'Jamal Mia',     'DK-0123456', '2028-05-31', '01712345678', 180.00),
 (2, 'Shafiq Rahman', 'DK-0234567', '2027-03-15', '01812345678', 190.00),
 (3, 'Babul Sheikh',  'DK-0345678', '2026-12-01', '01912345678', 175.00),
 (4, 'Rafiq Hasan',   'DK-0456789', '2029-01-20', NULL,          200.00);

INSERT INTO driver_leave (leave_id, driver_id, from_date, to_date, reason, approved_by) VALUES
 (1, 3, '2026-11-10', '2026-11-12', 'Family event', 2),
 (2, 1, '2026-12-01', '2026-12-03', 'Sick',         2),
 (3, 4, '2026-12-20', '2026-12-24', 'Vacation',     2);


-- created_by = the scheduler; trip 4 is not run yet
INSERT INTO trip (trip_id, route_id, bus_id, driver_id, sched_start, sched_end, status, fare_revenue, created_by) VALUES
 (1, 1, 1, 1, '2026-11-20 08:00:00', '2026-11-20 08:50:00', 'completed', 1850.00, 2),
 (2, 2, 2, 2, '2026-11-20 09:00:00', '2026-11-20 09:40:00', 'completed', 1240.00, 2),
 (3, 3, 4, 4, '2026-11-21 10:00:00', '2026-11-21 10:45:00', 'completed',  760.00, 2),
 (4, 1, 1, 2, '2026-12-28 08:00:00', '2026-12-28 08:50:00', 'scheduled',    0.00, 2);

-- one row per stop of the trip's route (seq matches route_stop.seq)
INSERT INTO stop_arrival (trip_id, seq, sched_arrival, actual_arrival, boarded, departed) VALUES
 (1, 1, '2026-11-20 08:00:00', '2026-11-20 08:02:00', 30,  0),
 (1, 2, '2026-11-20 08:06:00', '2026-11-20 08:10:00', 12,  6),
 (1, 3, '2026-11-20 08:16:00', '2026-11-20 08:23:00', 15, 14),
 (1, 4, '2026-11-20 08:28:00', '2026-11-20 08:37:00',  8, 18),
 (1, 5, '2026-11-20 08:37:00', '2026-11-20 08:48:00',  5, 12),
 (1, 6, '2026-11-20 08:50:00', '2026-11-20 09:03:00',  0, 20),
 (2, 1, '2026-11-20 09:00:00', '2026-11-20 09:00:00', 25,  0),
 (2, 2, '2026-11-20 09:13:00', '2026-11-20 09:14:00', 10,  5),
 (2, 3, '2026-11-20 09:22:00', '2026-11-20 09:24:00',  6,  8),
 (2, 4, '2026-11-20 09:28:00', '2026-11-20 09:30:00',  9, 10),
 (2, 5, '2026-11-20 09:32:00', '2026-11-20 09:35:00',  4,  9),
 (2, 6, '2026-11-20 09:40:00', '2026-11-20 09:43:00',  0, 22),
 (3, 1, '2026-11-21 10:00:00', '2026-11-21 10:01:00', 20,  0),
 (3, 2, '2026-11-21 10:12:00', '2026-11-21 10:14:00',  8,  4),
 (3, 3, '2026-11-21 10:19:00', '2026-11-21 10:21:00',  5,  6),
 (3, 4, '2026-11-21 10:27:00', '2026-11-21 10:30:00',  6,  9),
 (3, 5, '2026-11-21 10:38:00', '2026-11-21 10:42:00',  3, 10),
 (3, 6, '2026-11-21 10:45:00', '2026-11-21 10:49:00',  0, 13),
 (4, 1, '2026-12-28 08:00:00', NULL,  0,  0),
 (4, 2, '2026-12-28 08:06:00', NULL,  0,  0),
 (4, 3, '2026-12-28 08:16:00', NULL,  0,  0),
 (4, 4, '2026-12-28 08:28:00', NULL,  0,  0),
 (4, 5, '2026-12-28 08:37:00', NULL,  0,  0),
 (4, 6, '2026-12-28 08:50:00', NULL,  0,  0);

-- one resolved with a refund, one resolved without refund, one still open
INSERT INTO complaint (complaint_id, passenger_id, trip_id, category, description, filed_at, status,
                       resolved_by, resolved_at, resolution_note, refund_amount, refund_method, refund_account) VALUES
 (1, 5, 1, 'late',         'Bus reached Motijheel 13 minutes late.',     '2026-11-20 09:10:00', 'resolved',
     1, '2026-11-21 11:00:00', 'Delay confirmed; fare refunded.',        24.00, 'bkash', '01711000001'),
 (2, 6, 2, 'overcrowding', 'Too many standing passengers near Farmgate.', '2026-11-20 10:05:00', 'resolved',
     1, '2026-11-22 12:30:00', 'Extra bus added in the morning slot.',   NULL,  NULL,    NULL),
 (3, 7, 3, 'cleanliness',  'Seats were dirty.',                           '2026-11-21 11:00:00', 'open',
     NULL, NULL, NULL, NULL, NULL, NULL);

-- hours_paid = the driver's completed trip hours in that month (trip 1: 50 min, trip 2: 40 min).
-- Rafiq Hasan's November (trip 3, 45 min) is NOT paid yet, so F8 can show "Pay".
INSERT INTO wage_payment (payment_id, driver_id, paid_by, period_month, hours_paid, rate_per_hour, paid_on) VALUES
 (1, 1, 1, '2026-11', 0.83, 180.00, '2026-12-01'),
 (2, 2, 1, '2026-11', 0.67, 190.00, '2026-12-01');
