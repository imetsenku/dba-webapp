<?php
require_once __DIR__ . '/includes/helpers.php';

$date = request_str('date', date('Y-m-d'));
$slot = request_str('slot', '18:00:00');
if (strlen($slot) === 5) {
    $slot .= ':00';
}

$bookings = (int) q(
    "SELECT COUNT(*) FROM reservation
     WHERE reservation_date = ? AND status <> 'cancelled'",
    [$date],
    'Count non-cancelled bookings on the selected date.'
)->fetchColumn();

$guests = (int) q(
    "SELECT COALESCE(SUM(number_of_guests), 0) FROM reservation
     WHERE reservation_date = ? AND status <> 'cancelled'",
    [$date],
    'Sum guest counts for non-cancelled bookings on the selected date.'
)->fetchColumn();

$pending = (int) q(
    "SELECT COUNT(*) FROM reservation WHERE status = 'pending'",
    [],
    'Count reservations that are still pending confirmation.'
)->fetchColumn();

$unpaid = (int) q(
    "SELECT COUNT(*) FROM reservation r
     WHERE r.status <> 'cancelled'
       AND (
         (SELECT COALESCE(SUM(total_amount),0) FROM purchase WHERE reservation_id = r.reservation_id) -
         (SELECT COALESCE(SUM(amount),0) FROM payment WHERE reservation_id = r.reservation_id)
       ) > 0",
    [],
    'Count unpaid reservations that still have a balance.'
)->fetchColumn();

$collected = (float) q(
    "SELECT COALESCE(SUM(amount), 0) FROM payment WHERE DATE(payment_date) = ?",
    [$date],
    'Sum payments collected on this date.'
)->fetchColumn();

$expected = (float) q(
    "SELECT COALESCE(SUM(p.total_amount), 0)
     FROM purchase p
     JOIN reservation r ON r.reservation_id = p.reservation_id
     WHERE r.reservation_date = ? AND r.status <> 'cancelled'",
    [$date],
    'Sum package charges for non-cancelled bookings on this date.'
)->fetchColumn();

$free = available_tables($date, $slot, 1);
$totalTables = (int) q("SELECT COUNT(*) FROM dining_table", [], 'Count how many dining tables exist.')->fetchColumn();

$weekStart = date('Y-m-d', strtotime($date . ' -6 days'));
$top = q(
    "SELECT bp.package_name, SUM(p.quantity) AS heads
     FROM purchase p
     JOIN buffet_package bp ON bp.package_id = p.package_id
     JOIN reservation r ON r.reservation_id = p.reservation_id
     WHERE r.status <> 'cancelled'
       AND r.reservation_date BETWEEN ? AND ?
     GROUP BY bp.package_id, bp.package_name
     ORDER BY heads DESC
     LIMIT 1",
    [$weekStart, $date],
    'Find the buffet package with the most heads sold in the last 7 days.'
)->fetch();

$trend = q(
    "SELECT reservation_date AS d, COUNT(*) AS bookings, SUM(number_of_guests) AS guests
     FROM reservation
     WHERE status <> 'cancelled'
       AND reservation_date BETWEEN ? AND ?
     GROUP BY reservation_date
     ORDER BY reservation_date",
    [$weekStart, $date],
    'List booking and guest counts for each day in the last 7 days.'
)->fetchAll();

$pageTitle = 'Dashboard';
$nav = 'dashboard';
require __DIR__ . '/includes/header.php';
?>
<div class="row">
    <div>
        <h1>Dashboard</h1>
        <p class="lede">Overview of bookings, guests, payments, and open tables for the date you pick.</p>
    </div>
    <form method="get" class="actions">
        <label>Date
            <input type="date" name="date" value="<?= h($date) ?>">
        </label>
        <label>Free-table slot
            <input type="time" name="slot" value="<?= h(substr($slot, 0, 5)) ?>">
        </label>
        <button type="submit">Refresh</button>
    </form>
</div>

<div class="cards">
    <div class="card"><div class="k">Bookings</div><div class="v"><?= $bookings ?></div></div>
    <div class="card"><div class="k">Guests</div><div class="v"><?= $guests ?></div></div>
    <div class="card"><div class="k">Pending (all dates)</div><div class="v"><?= $pending ?></div></div>
    <div class="card"><div class="k">Unpaid reservations</div><div class="v"><?= $unpaid ?></div></div>
    <div class="card"><div class="k">Collected this date</div><div class="v"><?= money($collected) ?></div></div>
    <div class="card"><div class="k">Expected revenue</div><div class="v"><?= money($expected) ?></div></div>
    <div class="card"><div class="k">Free tables at <?= h(substr($slot, 0, 5)) ?></div><div class="v"><?= count($free) ?> / <?= $totalTables ?></div></div>
    <div class="card"><div class="k">Top package (7 days)</div><div class="v"><?= h($top['package_name'] ?? '—') ?></div></div>
</div>

<section class="card">
    <h2>Last 7 days</h2>
    <?php if (!$trend): ?>
        <p class="empty">No non-cancelled bookings in this window. Try date 2026-12-05.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Date</th><th>Bookings</th><th>Guests</th></tr></thead>
                <tbody>
                <?php foreach ($trend as $row): ?>
                    <tr>
                        <td><?= h($row['d']) ?></td>
                        <td><?= h((string) $row['bookings']) ?></td>
                        <td><?= h((string) $row['guests']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
