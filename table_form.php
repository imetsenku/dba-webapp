<?php
require_once __DIR__ . '/includes/helpers.php';

$id = (int) request_str('id', '0');
$row = $id ? q('SELECT * FROM dining_table WHERE table_id = ?', [$id], 'Load this table for editing.')->fetch() : null;
if ($id && !$row) {
    flash('Table not found.', 'err');
    redirect('tables.php');
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $number = post('table_number');
    $capacity = (int) post('capacity', '0');
    if (!$number || $capacity < 1) {
        flash('Table number and a capacity greater than 0 are required.', 'err');
    } else {
        try {
            if ($id) {
                q(
                    'UPDATE dining_table SET table_number = ?, capacity = ? WHERE table_id = ?',
                    [$number, $capacity, $id],
                    'Save this table number and capacity.'
                );
                flash('Table updated.');
            } else {
                q(
                    'INSERT INTO dining_table (table_number, capacity) VALUES (?, ?)',
                    [$number, $capacity],
                    'Add a new dining table.'
                );
                flash('Table created.');
            }
            redirect('tables.php');
        } catch (PDOException $e) {
            flash(constraint_message($e), 'err');
        }
    }
    $row = ['table_number' => $number, 'capacity' => $capacity];
}

$pageTitle = $id ? 'Edit table' : 'New table';
$nav = 'tables';
require __DIR__ . '/includes/header.php';
?>
<h1><?= $id ? 'Edit table' : 'New table' ?></h1>
<p class="lede"><a href="tables.php">Back to list</a></p>
<form method="post" class="stack card">
    <div class="grid-2">
        <label>Table number
            <input name="table_number" required value="<?= h((string) ($row['table_number'] ?? '')) ?>" placeholder="T4">
        </label>
        <label>Capacity
            <input type="number" min="1" name="capacity" required value="<?= h((string) ($row['capacity'] ?? '4')) ?>">
        </label>
    </div>
    <button type="submit">Save</button>
</form>
<?php require __DIR__ . '/includes/footer.php'; ?>
