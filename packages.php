<?php
require_once __DIR__ . '/includes/helpers.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && post('action') === 'delete') {
    $id = (int) post('package_id', '0');
    try {
        q('DELETE FROM buffet_package WHERE package_id = ?', [$id], 'Delete this package if it is not used on a purchase.');
        flash('Package deleted.');
    } catch (PDOException $e) {
        flash(constraint_message($e), 'err');
    }
    redirect('packages.php');
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && post('action') === 'toggle') {
    $id = (int) post('package_id', '0');
    q('UPDATE buffet_package SET is_active = NOT is_active WHERE package_id = ?', [$id], 'Turn this package on or off without deleting it.');
    flash('Package status updated.');
    redirect('packages.php');
}

$rows = q('SELECT * FROM buffet_package ORDER BY package_name', [], 'List all buffet packages and prices.')->fetchAll();

$pageTitle = 'Buffet packages';
$nav = 'packages';
require __DIR__ . '/includes/header.php';
?>
<div class="row">
    <div>
        <h1>Buffet packages</h1>
        <p class="lede">Catalog of price-per-head offerings. Deactivate instead of deleting used packages.</p>
    </div>
    <a class="btn" href="package_form.php">New package</a>
</div>

<div class="table-wrap">
    <table>
        <thead><tr><th>ID</th><th>Name</th><th>Description</th><th>Price / head</th><th>Active</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($rows as $row): ?>
            <tr>
                <td><?= (int) $row['package_id'] ?></td>
                <td><?= h($row['package_name']) ?></td>
                <td><?= h($row['description']) ?></td>
                <td><?= money($row['price_per_head']) ?></td>
                <td><?= ((int) $row['is_active']) ? 'Yes' : 'No' ?></td>
                <td class="actions">
                    <a class="btn small ghost" href="package_form.php?id=<?= (int) $row['package_id'] ?>">Edit</a>
                    <form method="post">
                        <input type="hidden" name="action" value="toggle">
                        <input type="hidden" name="package_id" value="<?= (int) $row['package_id'] ?>">
                        <button class="btn small secondary" type="submit"><?= ((int) $row['is_active']) ? 'Deactivate' : 'Activate' ?></button>
                    </form>
                    <form method="post" onsubmit="return confirm('Delete this package?')">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="package_id" value="<?= (int) $row['package_id'] ?>">
                        <button class="btn small danger" type="submit">Delete</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
