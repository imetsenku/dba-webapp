<?php
require_once __DIR__ . '/includes/helpers.php';

$from = request_str('from', date('Y-m-d', strtotime('-30 days')));
$to = request_str('to', date('Y-m-d', strtotime('+60 days')));
$status = request_str('status');

$sql = "SELECT r.reservation_id, c.name, t.table_number,
               r.reservation_date, r.reservation_time,
               r.number_of_guests, r.status
        FROM reservation r
        JOIN customer c ON c.customer_id = r.customer_id
        JOIN dining_table t ON t.table_id = r.table_id
        WHERE r.reservation_date BETWEEN ? AND ?";
$params = [$from, $to];
if ($status) {
    $sql .= ' AND r.status = ?';
    $params[] = $status;
}
$sql .= ' ORDER BY r.reservation_date, r.reservation_time';
$rows = q($sql, $params, 'List reservations in the date range with customer name, table, and status.')->fetchAll();

$pageTitle = 'Reservations';
$nav = 'reservations';
require __DIR__ . '/includes/header.php';
?>
<div class="row">
    <div>
        <h1>Reservations</h1>
        <p class="lede">Bookings with customer and table (not raw IDs).</p>
    </div>
    <a class="btn" href="reservation_form.php">New reservation</a>
</div>

<form method="get" class="card actions" style="align-items:end">
    <label>From <input type="date" name="from" value="<?= h($from) ?>"></label>
    <label>To <input type="date" name="to" value="<?= h($to) ?>"></label>
    <label>Status
        <select name="status">
            <option value="">All</option>
            <?php foreach (['pending','confirmed','completed','cancelled'] as $s): ?>
                <option value="<?= $s ?>" <?= $status === $s ? 'selected' : '' ?>><?= $s ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <button type="submit" class="secondary">Filter</button>
</form>

<div class="table-wrap">
    <table>
        <thead>
            <tr><th>ID</th><th>Customer</th><th>Table</th><th>Date</th><th>Time</th><th>Guests</th><th>Status</th></tr>
        </thead>
        <tbody>
        <?php if (!$rows): ?>
            <tr><td colspan="7" class="empty">No reservations in this range. Try 2026-12-05.</td></tr>
        <?php endif; ?>
        <?php foreach ($rows as $row): ?>
            <tr>
                <td><a href="reservation_view.php?id=<?= (int) $row['reservation_id'] ?>">#<?= (int) $row['reservation_id'] ?></a></td>
                <td><?= h($row['name']) ?></td>
                <td><?= h($row['table_number']) ?></td>
                <td><?= h($row['reservation_date']) ?></td>
                <td><?= h(substr((string) $row['reservation_time'], 0, 5)) ?></td>
                <td><?= (int) $row['number_of_guests'] ?></td>
                <td><?= status_badge($row['status']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
