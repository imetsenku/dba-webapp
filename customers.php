<?php
require_once __DIR__ . '/includes/helpers.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && post('action') === 'delete') {
    $id = (int) post('customer_id', '0');
    try {
        q('DELETE FROM customer WHERE customer_id = ?', [$id], 'Delete this customer if they have no reservations.');
        flash('Customer deleted.');
    } catch (PDOException $e) {
        flash(constraint_message($e), 'err');
    }
    redirect('customers.php');
}

$qtext = request_str('q', '');
if ($qtext) {
    $like = '%' . $qtext . '%';
    $rows = q(
        'SELECT * FROM customer
         WHERE name LIKE ? OR email LIKE ? OR contact_number LIKE ?
         ORDER BY created_at DESC',
        [$like, $like, $like],
        'Search customers by name, email, or phone.'
    )->fetchAll();
} else {
    $rows = q('SELECT * FROM customer ORDER BY created_at DESC', [], 'List all customers, newest first.')->fetchAll();
}

$pageTitle = 'Customers';
$nav = 'customers';
require __DIR__ . '/includes/header.php';
?>
<div class="row">
    <div>
        <h1>Customers</h1>
        <p class="lede">People who book tables.</p>
    </div>
    <div class="actions">
        <form method="get">
            <input type="search" name="q" value="<?= h($qtext) ?>" placeholder="Name, email, phone">
            <button type="submit" class="secondary">Search</button>
        </form>
        <a class="btn" href="customer_form.php">New customer</a>
    </div>
</div>

<div class="table-wrap">
    <table>
        <thead>
            <tr><th>ID</th><th>Name</th><th>Contact</th><th>Email</th><th>Created</th><th></th></tr>
        </thead>
        <tbody>
        <?php if (!$rows): ?>
            <tr><td colspan="6" class="empty">No customers found.</td></tr>
        <?php endif; ?>
        <?php foreach ($rows as $row): ?>
            <tr>
                <td><?= (int) $row['customer_id'] ?></td>
                <td><?= h($row['name']) ?></td>
                <td><?= h($row['contact_number']) ?></td>
                <td><?= h($row['email']) ?></td>
                <td><?= h($row['created_at']) ?></td>
                <td class="actions">
                    <a class="btn small ghost" href="customer_form.php?id=<?= (int) $row['customer_id'] ?>">Edit</a>
                    <form method="post" onsubmit="return confirm('Delete this customer?')">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="customer_id" value="<?= (int) $row['customer_id'] ?>">
                        <button class="btn small danger" type="submit">Delete</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
