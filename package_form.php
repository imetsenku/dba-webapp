<?php
require_once __DIR__ . '/includes/helpers.php';

$id = (int) request_str('id', '0');
$row = $id ? q('SELECT * FROM buffet_package WHERE package_id = ?', [$id], 'Load this package for editing.')->fetch() : null;
if ($id && !$row) {
    flash('Package not found.', 'err');
    redirect('packages.php');
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $name = post('package_name');
    $desc = post('description', '');
    $price = post('price_per_head', '0');
    $active = post('is_active') === '1' ? 1 : 0;
    if (!$name || (float) $price < 0) {
        flash('Name and a non-negative price are required.', 'err');
    } else {
        try {
            if ($id) {
                q(
                    'UPDATE buffet_package SET package_name = ?, description = ?, price_per_head = ?, is_active = ? WHERE package_id = ?',
                    [$name, $desc, $price, $active, $id],
                    'Save this package name, price, and active flag.'
                );
                flash('Package updated.');
            } else {
                q(
                    'INSERT INTO buffet_package (package_name, description, price_per_head, is_active) VALUES (?, ?, ?, ?)',
                    [$name, $desc, $price, $active],
                    'Add a new buffet package.'
                );
                flash('Package created.');
            }
            redirect('packages.php');
        } catch (PDOException $e) {
            flash(constraint_message($e), 'err');
        }
    }
    $row = [
        'package_name' => $name,
        'description' => $desc,
        'price_per_head' => $price,
        'is_active' => $active,
    ];
}

$pageTitle = $id ? 'Edit package' : 'New package';
$nav = 'packages';
require __DIR__ . '/includes/header.php';
?>
<h1><?= $id ? 'Edit package' : 'New package' ?></h1>
<p class="lede"><a href="packages.php">Back to list</a></p>
<form method="post" class="stack card">
    <label>Package name
        <input name="package_name" required value="<?= h($row['package_name'] ?? '') ?>">
    </label>
    <label>Description
        <input name="description" value="<?= h($row['description'] ?? '') ?>">
    </label>
    <div class="grid-2">
        <label>Price per head
            <input type="number" step="0.01" min="0" name="price_per_head" required value="<?= h((string) ($row['price_per_head'] ?? '0')) ?>">
        </label>
        <label>Active
            <select name="is_active">
                <option value="1" <?= ((int) ($row['is_active'] ?? 1)) ? 'selected' : '' ?>>Yes</option>
                <option value="0" <?= !((int) ($row['is_active'] ?? 1)) ? 'selected' : '' ?>>No</option>
            </select>
        </label>
    </div>
    <button type="submit">Save</button>
</form>
<?php require __DIR__ . '/includes/footer.php'; ?>
