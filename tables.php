<?php
require_once __DIR__ . '/includes/helpers.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && post('action') === 'delete') {
    $id = (int) post('table_id', '0');
    try {
        q('DELETE FROM dining_table WHERE table_id = ?', [$id], 'Delete this table if it has no reservations.');
        flash('Table deleted.');
    } catch (PDOException $e) {
        flash(constraint_message($e), 'err');
    }
    redirect('tables.php');
}

$rows = q('SELECT * FROM dining_table ORDER BY table_id', [], 'List all dining tables and their seat counts, oldest id first.')->fetchAll();

$pageTitle = 'Dining tables';
$nav = 'tables';
require __DIR__ . '/includes/header.php';
?>
<div class="row">
    <div>
        <h1>Dining tables</h1>
        <p class="lede">Physical tables and seat counts.</p>
    </div>
    <a class="btn" href="table_form.php">New table</a>
</div>

<div class="table-wrap">
    <table>
        <thead><tr><th>ID</th><th>Number</th><th>Capacity</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($rows as $row): ?>
            <tr>
                <td><?= (int) $row['table_id'] ?></td>
                <td><?= h($row['table_number']) ?></td>
                <td><?= (int) $row['capacity'] ?></td>
                <td class="actions">
                    <a class="btn small ghost" href="table_form.php?id=<?= (int) $row['table_id'] ?>">Edit</a>
                    <form method="post" onsubmit="return confirm('Delete this table?')">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="table_id" value="<?= (int) $row['table_id'] ?>">
                        <button class="btn small danger" type="submit">Delete</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
