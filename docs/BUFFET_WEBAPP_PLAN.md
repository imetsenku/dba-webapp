# Buffet Reservation Web App Plan

Staff-facing PHP app that **runs and displays** queries against the `buffet_reservation` MySQL 8 database. Full **CRUD** on all six tables, plus **Reports** and a **Dashboard**. Each screen includes a **Show SQL** panel so the assignment showcases the queries, not only the UI.

**v1 stack (locked):** PHP 8 + PDO + local MySQL 8. **No login.**

**Source of truth:** `sql/buffet_reservation.sql` (copied from the class script). Database name: `buffet_reservation`.

---

## Goal

Demonstrate JOIN, `GROUP BY`, `LEFT JOIN` + `COALESCE`, unique-slot conflicts, ENUM workflow, and FK-safe deletes through a small buffet booking UI.

---

## Data model (schema unchanged in v1)

```
customer ──┐
           ├── reservation ──┬── purchase ── buffet_package
dining_table ─┘              └── payment
```

| Table | Role |
|---|---|
| `customer` | Guests who book (`name`, `contact_number`, unique `email`) |
| `dining_table` | Physical tables (`table_number` unique, `capacity > 0`) |
| `buffet_package` | Catalog (`package_name` unique, `price_per_head`, `is_active`) |
| `reservation` | Customer + table + date + time + guests + `status` |
| `purchase` | Package line on a reservation (`quantity`, stored `total_amount`) |
| `payment` | Money against a **reservation** (partial payments allowed) |

### Constraints the app must respect

| Constraint | App behavior |
|---|---|
| `UNIQUE (table_id, reservation_date, reservation_time)` | Catch duplicate slot; message “This table is already booked at that time.” |
| Customer / table / package `ON DELETE RESTRICT` | Block delete if rows are referenced; show a plain reason |
| Purchase / payment `ON DELETE CASCADE` | Deleting a reservation removes its lines and payments |
| Reservation status ENUM | `pending` → `confirmed` → `completed` or `cancelled` |
| Payment method ENUM | `cash`, `card`, `gcash`, `bank_transfer` |
| `CHECK` amounts / counts | Guests, quantity, capacity, prices, payment amount must be &gt; 0 |

### App-level rules (not in the SQL file)

- `number_of_guests <= dining_table.capacity`
- `purchase.total_amount = quantity * buffet_package.price_per_head` (computed on insert/update)
- Availability ignores `cancelled` (and `completed`) so cancelled bookings do not occupy a table in the UI
- New payments cannot exceed remaining balance
- Prefer **cancel** over **delete** on reservations so reports keep history
- Deactivate packages (`is_active = 0`) instead of deleting used ones

---

## Layout and files

Plain PHP (no framework). Shared header/footer, PDO in `config/db.php`.

```
config/db.php
includes/header.php
includes/footer.php
includes/helpers.php
css/style.css
index.php                 Dashboard
customers.php             List + delete
customer_form.php         Create / edit
tables.php
table_form.php
packages.php
package_form.php
reservations.php          List + filters
reservation_form.php      New / edit wizard
reservation_view.php      Detail + purchases + payments + status
reports.php
sql/buffet_reservation.sql
```

**Nav:** Dashboard | Customers | Tables | Packages | Reservations | Reports

### Booking flow

1. Dashboard or Reservations
2. New reservation: pick/create customer → date, time, guests → available tables → first package
3. Reservation detail: confirm/complete/cancel, add purchases, take payments
4. Reports for aggregates

---

## CRUD and queries

All writes use **prepared statements**. Failed unique/FK errors are translated into staff-facing messages.

### 1. Customer

| Op | Query |
|---|---|
| List / search | `SELECT * FROM customer WHERE name LIKE ? OR email LIKE ? OR contact_number LIKE ? ORDER BY created_at DESC` |
| Create | `INSERT INTO customer (name, contact_number, email) VALUES (?, ?, ?)` |
| Update | `UPDATE customer SET name=?, contact_number=?, email=? WHERE customer_id=?` |
| Delete | `DELETE FROM customer WHERE customer_id=?` (fails if reservations exist) |
| History | Reservations for one customer, joined to `dining_table` |

### 2. Dining table

| Op | Query |
|---|---|
| List | `SELECT * FROM dining_table ORDER BY table_number` |
| Create / update | `table_number`, `capacity` |
| Delete | Blocked if any reservation references the table |
| **Available tables** | Capacity ≥ guests and table not in an active booking for that date/time |

```sql
SELECT t.table_id, t.table_number, t.capacity
FROM dining_table t
WHERE t.capacity >= ?
  AND t.table_id NOT IN (
      SELECT r.table_id
      FROM reservation r
      WHERE r.reservation_date = ?
        AND r.reservation_time = ?
        AND r.status IN ('pending', 'confirmed')
  );
```

When **editing** a reservation, the current table stays selectable even if it matches the same slot.

### 3. Buffet package

| Op | Query |
|---|---|
| List | All packages (staff); catalog uses `is_active = TRUE` |
| Create / update | Name, description, `price_per_head`, `is_active` |
| Delete | Blocked if used in `purchase`; prefer deactivate |

### 4. Reservation

**List (never show raw IDs only):**

```sql
SELECT r.reservation_id, c.name, t.table_number,
       r.reservation_date, r.reservation_time,
       r.number_of_guests, r.status
FROM reservation r
JOIN customer c ON c.customer_id = r.customer_id
JOIN dining_table t ON t.table_id = r.table_id
WHERE r.reservation_date BETWEEN ? AND ?
ORDER BY r.reservation_date, r.reservation_time;
```

**Create:** insert `status = 'pending'`, then first `purchase` in a transaction.

**Update:** change guests, table, date/time, notes; re-check capacity and unique slot.

**Status actions:** confirm (from pending), complete, cancel.

**Detail (billed / paid / balance)** — subqueries so multiple purchases do not duplicate payment sums:

```sql
SELECT r.*, c.name, t.table_number,
  (SELECT COALESCE(SUM(total_amount),0) FROM purchase WHERE reservation_id = r.reservation_id) AS billed,
  (SELECT COALESCE(SUM(amount),0) FROM payment WHERE reservation_id = r.reservation_id) AS paid
FROM reservation r
JOIN customer c ON c.customer_id = r.customer_id
JOIN dining_table t ON t.table_id = r.table_id
WHERE r.reservation_id = ?;
```

`balance = billed - paid`.

### 5. Purchase (on reservation detail)

```sql
INSERT INTO purchase (reservation_id, package_id, quantity, total_amount)
SELECT ?, ?, ?, ? * bp.price_per_head
FROM buffet_package bp
WHERE bp.package_id = ?;
```

- Recalculate `total_amount` on quantity/package change
- Block add/edit/delete if reservation is `cancelled` or `completed`

### 6. Payment (on reservation detail)

```sql
INSERT INTO payment (reservation_id, amount, payment_method)
VALUES (?, ?, ?);
```

- Remaining = billed − paid; reject amount &gt; remaining
- Block if reservation is `cancelled`
- List history ordered by `payment_date`

---

## Reports (read-only, date-range filters)

Dropdown of named queries; HTML table; **Show SQL**.

1. **Billing summary** — billed / paid / balance (from the class script); optional unpaid only (`balance > 0`)
2. **Daily occupancy** — `COUNT(*)` bookings, `SUM(number_of_guests)` per date (exclude cancelled)
3. **Revenue by package** — heads sold and `SUM(total_amount)` excluding cancelled reservations
4. **Payments by method** — count and `SUM(amount)` grouped by `payment_method`
5. **Upcoming vs past** — `reservation_date >= CURDATE()` vs earlier
6. **Top customers** — visit count and amount billed
7. **Cancelled bookings** — count and lost billed amount

---

## Dashboard (SELECT only)

Date picker defaults to today. Sample seed reservation is **2026-12-05**, so an empty “today” is expected until that date is selected.

| Card | Idea |
|---|---|
| Today’s bookings | Non-cancelled reservations on the selected date |
| Today’s guests | `SUM(number_of_guests)` |
| Pending | `status = 'pending'` (all dates or selected date) |
| Unpaid | Reservations with `balance > 0` |
| Collected on date | `SUM(payment.amount)` for that calendar day |
| Expected revenue | Sum of purchases for that date’s active reservations |
| Free tables | Tables free at a default dinner slot (`18:00`) on the selected date |
| Top package | Highest `SUM(quantity)` in the last 7 days from the selected date |

Optional: last 7 days booking counts as a simple table.

---

## How to run (after implementation)

1. Create the database in MySQL 8 (phpMyAdmin or CLI):

   ```sql
   SOURCE sql/buffet_reservation.sql;
   ```

2. Set credentials in `config/db.php` (XAMPP default is often `root` / empty password).

3. From the project folder:

   ```bash
   php -S localhost:8080
   ```

4. Open `http://localhost:8080`

---

## Out of scope for v1 (later)

- Staff login
- Schema changes (`payment.reference_no`, table maintenance flag, generated `total_amount`, relaxing unique slot for cancelled rows)
- Time-slot ENUM instead of free `TIME`
- CSV export

These stay documented only until the schema is allowed to change.
