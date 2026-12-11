-- Buffet Reservation System (MySQL 8)
CREATE DATABASE IF NOT EXISTS buffet_reservation;
USE buffet_reservation;

-- Drop in reverse dependency order so the script can be re-run
DROP TABLE IF EXISTS payment;
DROP TABLE IF EXISTS purchase;
DROP TABLE IF EXISTS reservation;
DROP TABLE IF EXISTS buffet_package;
DROP TABLE IF EXISTS dining_table;
DROP TABLE IF EXISTS customer;

CREATE TABLE customer (
    customer_id     INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name            VARCHAR(100) NOT NULL,
    contact_number  VARCHAR(20)  NOT NULL,
    email           VARCHAR(100) UNIQUE,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE dining_table (
    table_id      INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    table_number  VARCHAR(10) NOT NULL UNIQUE,
    capacity      TINYINT UNSIGNED NOT NULL,
    CHECK (capacity > 0)
);

CREATE TABLE buffet_package (
    package_id      INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    package_name    VARCHAR(100) NOT NULL UNIQUE,
    description     VARCHAR(255),
    price_per_head  DECIMAL(10,2) NOT NULL,
    is_active       BOOLEAN NOT NULL DEFAULT TRUE,
    CHECK (price_per_head >= 0)
);

CREATE TABLE reservation (
    reservation_id   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    customer_id      INT UNSIGNED NOT NULL,
    table_id         INT UNSIGNED NOT NULL,
    reservation_date DATE NOT NULL,
    reservation_time TIME NOT NULL,
    number_of_guests TINYINT UNSIGNED NOT NULL,
    status           ENUM('pending','confirmed','completed','cancelled')
                     NOT NULL DEFAULT 'pending',
    notes            VARCHAR(255),
    created_at       TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CHECK (number_of_guests > 0),
    -- one table can't be booked twice for the same date and time
    UNIQUE KEY uq_table_slot (table_id, reservation_date, reservation_time),
    CONSTRAINT fk_reservation_customer
        FOREIGN KEY (customer_id) REFERENCES customer(customer_id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_reservation_table
        FOREIGN KEY (table_id) REFERENCES dining_table(table_id)
        ON UPDATE CASCADE ON DELETE RESTRICT
);

CREATE TABLE purchase (
    purchase_id     INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    reservation_id  INT UNSIGNED NOT NULL,
    package_id      INT UNSIGNED NOT NULL,
    quantity        SMALLINT UNSIGNED NOT NULL,          -- number of heads
    total_amount    DECIMAL(10,2) NOT NULL,              -- quantity * price_per_head
    CHECK (quantity > 0),
    CONSTRAINT fk_purchase_reservation
        FOREIGN KEY (reservation_id) REFERENCES reservation(reservation_id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_purchase_package
        FOREIGN KEY (package_id) REFERENCES buffet_package(package_id)
        ON UPDATE CASCADE ON DELETE RESTRICT
);

CREATE TABLE payment (
    payment_id      INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    reservation_id  INT UNSIGNED NOT NULL,
    amount          DECIMAL(10,2) NOT NULL,
    payment_method  ENUM('cash','card','gcash','bank_transfer') NOT NULL,
    payment_date    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CHECK (amount > 0),
    CONSTRAINT fk_payment_reservation
        FOREIGN KEY (reservation_id) REFERENCES reservation(reservation_id)
        ON UPDATE CASCADE ON DELETE CASCADE
);

-- Sample data
INSERT INTO customer (name, contact_number, email) VALUES
    ('Juan Dela Cruz', '09171234567', 'juan@example.com'),
    ('Maria Santos',   '09181234567', 'maria@example.com');

INSERT INTO dining_table (table_number, capacity) VALUES
    ('T4-01', 4), ('T4-02', 4), ('T4-03', 4), ('T4-04', 4),
    ('T4-05', 4), ('T4-06', 4), ('T4-07', 4), ('T4-08', 4),
    ('T6-01', 6), ('T6-02', 6), ('T6-03', 6),
    ('T6-04', 6), ('T6-05', 6), ('T6-06', 6),
    ('T10-01', 10), ('T10-02', 10), ('T10-03', 10), ('T10-04', 10),
    ('T14-01', 14), ('T14-02', 14);

INSERT INTO buffet_package (package_name, description, price_per_head) VALUES
    ('Lunch Buffet',  'Weekday lunch, unlimited',    499.00),
    ('Dinner Buffet', 'Dinner with premium dishes',  799.00);

INSERT INTO reservation (customer_id, table_id, reservation_date, reservation_time, number_of_guests, status)
SELECT 1, table_id, '2026-12-05', '18:00:00', 5, 'confirmed'
FROM dining_table WHERE table_number = 'T6-01';

INSERT INTO purchase (reservation_id, package_id, quantity, total_amount)
VALUES (1, 2, 5, 3995.00);

INSERT INTO payment (reservation_id, amount, payment_method)
VALUES (1, 1000.00, 'gcash');

-- Example: reservation summary with total paid and balance
SELECT r.reservation_id, c.name, t.table_number, r.reservation_date, r.reservation_time,
       p.total_amount,
       COALESCE(SUM(pay.amount), 0) AS paid,
       p.total_amount - COALESCE(SUM(pay.amount), 0) AS balance
FROM reservation r
JOIN customer c       ON c.customer_id = r.customer_id
JOIN dining_table t   ON t.table_id = r.table_id
JOIN purchase p       ON p.reservation_id = r.reservation_id
LEFT JOIN payment pay ON pay.reservation_id = r.reservation_id
GROUP BY r.reservation_id, c.name, t.table_number, r.reservation_date,
         r.reservation_time, p.total_amount;
