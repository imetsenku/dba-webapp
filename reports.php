<?php
require_once __DIR__ . '/includes/helpers.php';

$from = request_str('from', '2026-12-01');
$to = request_str('to', '2026-12-31');
$report = request_str('report', 'billing');
$unpaidOnly = request_str('unpaid') === '1';

$queries = [
    'billing' => [
        'title' => 'Reservation billing summary',
        'why' => 'Show each reservation with billed amount, paid amount, and remaining balance.',
        'sql' => "SELECT r.reservation_id, c.name, t.table_number, r.reservation_date, r.reservation_time, r.status,
                         (SELECT COALESCE(SUM(total_amount),0) FROM purchase WHERE reservation_id = r.reservation_id) AS billed,
                         (SELECT COALESCE(SUM(amount),0) FROM payment WHERE reservation_id = r.reservation_id) AS paid,
                         (SELECT COALESCE(SUM(total_amount),0) FROM purchase WHERE reservation_id = r.reservation_id) -
                         (SELECT COALESCE(SUM(amount),0) FROM payment WHERE reservation_id = r.reservation_id) AS balance
                  FROM reservation r
                  JOIN customer c ON c.customer_id = r.customer_id
                  JOIN dining_table t ON t.table_id = r.table_id
                  WHERE r.reservation_date BETWEEN ? AND ?
                  ORDER BY r.reservation_date, r.reservation_time",
        'params' => [$from, $to],
    ],
    'occupancy' => [
        'title' => 'Daily occupancy',
        'why' => 'Count bookings and guests per day in the date range, skipping cancelled ones.',
        'sql' => "SELECT reservation_date, COUNT(*) AS bookings, SUM(number_of_guests) AS guests
                  FROM reservation
                  WHERE status <> 'cancelled' AND reservation_date BETWEEN ? AND ?
                  GROUP BY reservation_date
                  ORDER BY reservation_date",
        'params' => [$from, $to],
    ],
    'packages' => [
        'title' => 'Revenue by package',
        'why' => 'Sum heads sold and revenue for each buffet package in the date range.',
        'sql' => "SELECT bp.package_name, SUM(p.quantity) AS heads_sold, SUM(p.total_amount) AS revenue
                  FROM purchase p
                  JOIN buffet_package bp ON bp.package_id = p.package_id
                  JOIN reservation r ON r.reservation_id = p.reservation_id
                  WHERE r.status <> 'cancelled' AND r.reservation_date BETWEEN ? AND ?
                  GROUP BY bp.package_id, bp.package_name
                  ORDER BY revenue DESC",
        'params' => [$from, $to],
    ],
    'methods' => [
        'title' => 'Payments by method',
        'why' => 'Total how much was collected by cash, card, GCash, and bank transfer.',
        'sql' => "SELECT payment_method, COUNT(*) AS txns, SUM(amount) AS collected
                  FROM payment
                  WHERE DATE(payment_date) BETWEEN ? AND ?
                  GROUP BY payment_method
                  ORDER BY collected DESC",
        'params' => [$from, $to],
    ],
    'upcoming' => [
        'title' => 'Upcoming vs past',
        'why' => 'Split bookings in the range into upcoming (today or later) versus past.',
        'sql' => "SELECT
                    CASE WHEN reservation_date >= CURDATE() THEN 'upcoming' ELSE 'past' END AS period,
                    COUNT(*) AS bookings,
                    SUM(number_of_guests) AS guests
                  FROM reservation
                  WHERE status <> 'cancelled' AND reservation_date BETWEEN ? AND ?
                  GROUP BY CASE WHEN reservation_date >= CURDATE() THEN 'upcoming' ELSE 'past' END",
        'params' => [$from, $to],
    ],
    'customers' => [
        'title' => 'Top customers',
        'why' => 'Rank customers by visits and amount billed in the date range.',
        'sql' => "SELECT c.name, COUNT(DISTINCT r.reservation_id) AS visits,
                         COALESCE(SUM(p.total_amount), 0) AS billed
                  FROM customer c
                  JOIN reservation r ON r.customer_id = c.customer_id
                  LEFT JOIN purchase p ON p.reservation_id = r.reservation_id
                  WHERE r.status <> 'cancelled' AND r.reservation_date BETWEEN ? AND ?
                  GROUP BY c.customer_id, c.name
                  ORDER BY billed DESC, visits DESC",
        'params' => [$from, $to],
    ],
    'cancelled' => [
        'title' => 'Cancelled bookings',
        'why' => 'List cancelled reservations and the billed amount that was lost.',
        'sql' => "SELECT r.reservation_id, c.name, r.reservation_date,
                         COALESCE((SELECT SUM(total_amount) FROM purchase WHERE reservation_id = r.reservation_id), 0) AS lost_billed
                  FROM reservation r
                  JOIN customer c ON c.customer_id = r.customer_id
                  WHERE r.status = 'cancelled' AND r.reservation_date BETWEEN ? AND ?
                  ORDER BY r.reservation_date",
        'params' => [$from, $to],
    ],
];

if (!isset($queries[$report])) {
    $report = 'billing';
}

$meta = $queries[$report];
$rows = q($meta['sql'], $meta['params'], $meta['why'] ?? $meta['title'])->fetchAll();
if ($report === 'billing' && $unpaidOnly) {
    $rows = array_values(array_filter($rows, fn($r) => (float) $r['balance'] > 0));
}

$pageTitle = 'Reports';
$nav = 'reports';
$showSqlOpen = true;
require __DIR__ . '/includes/header.php';
?>
<div class="row">
    <div>
        <h1>Reports</h1>
        <p class="lede">Named SELECT queries. Default range covers the sample booking (2026-12-05).</p>
    </div>
</div>

<form method="get" class="card actions" style="align-items:end">
    <label>Report
        <select name="report">
            <?php foreach ($queries as $key => $qdef): ?>
                <option value="<?= h($key) ?>" <?= $report === $key ? 'selected' : '' ?>><?= h($qdef['title']) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label>From <input type="date" name="from" value="<?= h($from) ?>"></label>
    <label>To <input type="date" name="to" value="<?= h($to) ?>"></label>
    <?php if ($report === 'billing'): ?>
        <label style="flex-direction:row; align-items:center; gap:0.4rem">
            <input type="checkbox" name="unpaid" value="1" <?= $unpaidOnly ? 'checked' : '' ?>> Unpaid only
        </label>
    <?php endif; ?>
    <button type="submit">Run</button>
</form>

<h2><?= h($meta['title']) ?></h2>
<div class="table-wrap">
    <table>
        <?php if (!$rows): ?>
            <tbody><tr><td class="empty">No rows for this filter.</td></tr></tbody>
        <?php else: ?>
            <thead>
                <tr>
                    <?php foreach (array_keys($rows[0]) as $col): ?>
                        <th><?= h($col) ?></th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <?php foreach ($r as $col => $val): ?>
                        <td><?php
                            if (in_array($col, ['billed', 'paid', 'balance', 'revenue', 'collected', 'lost_billed'], true)) {
                                echo money((float) $val);
                            } else {
                                echo h((string) $val);
                            }
                        ?></td>
                    <?php endforeach; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        <?php endif; ?>
    </table>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
