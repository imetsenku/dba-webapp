<?php
require_once __DIR__ . '/includes/helpers.php';

$id = (int) request_str('id', '0');
$existing = $id ? reservation_totals($id) : null;
if ($id && !$existing) {
    flash('Reservation not found.', 'err');
    redirect('reservations.php');
}

$customers = q('SELECT customer_id, name, contact_number FROM customer ORDER BY name', [], 'List customers to pick who is booking.')->fetchAll();
$packages = q('SELECT * FROM buffet_package WHERE is_active = 1 ORDER BY package_name', [], 'List active buffet packages for the first purchase.')->fetchAll();

$date = request_str('reservation_date', $existing['reservation_date'] ?? date('Y-m-d'));
$timeRaw = request_str('reservation_time', isset($existing['reservation_time']) ? substr((string) $existing['reservation_time'], 0, 5) : '18:00');
$time = strlen($timeRaw) === 5 ? $timeRaw . ':00' : $timeRaw;
$guests = (int) request_str('number_of_guests', (string) ($existing['number_of_guests'] ?? '2'));
if ($guests < 1) {
    $guests = 1;
}

$tables = available_tables($date, $time, $guests, $id ? (int) $existing['table_id'] : null);

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && post('action') === 'save') {
    $customerMode = post('customer_mode', 'existing');
    $customerId = (int) post('customer_id', '0');
    $tableId = (int) post('table_id', '0');
    $notes = post('notes', '');
    $packageId = (int) post('package_id', '0');
    $qty = (int) post('quantity', (string) $guests);

    try {
        if ($customerMode === 'new') {
            $name = post('new_name');
            $contact = post('new_contact');
            $email = post('new_email');
            if (!$name || !$contact) {
                throw new RuntimeException('New customer needs a name and contact number.');
            }
            q(
                'INSERT INTO customer (name, contact_number, email) VALUES (?, ?, ?)',
                [$name, $contact, $email],
                'Create a new customer while making this booking.'
            );
            $customerId = (int) db()->lastInsertId();
        }

        if ($customerId < 1 || $tableId < 1) {
            throw new RuntimeException('Choose a customer and an available table.');
        }

        $table = q('SELECT * FROM dining_table WHERE table_id = ?', [$tableId], 'Load the chosen table so guest count can be checked against capacity.')->fetch();
        if (!$table) {
            throw new RuntimeException('Table not found.');
        }
        if ($guests > (int) $table['capacity']) {
            throw new RuntimeException('Guest count exceeds table capacity (' . $table['capacity'] . ').');
        }

        db()->beginTransaction();
        if ($id) {
            q(
                'UPDATE reservation
                 SET customer_id = ?, table_id = ?, reservation_date = ?, reservation_time = ?,
                     number_of_guests = ?, notes = ?
                 WHERE reservation_id = ?',
                [$customerId, $tableId, $date, $time, $guests, $notes, $id],
                'Save the booking customer, table, date, time, guests, and notes.'
            );
            db()->commit();
            flash('Reservation updated.');
            redirect('reservation_view.php?id=' . $id);
        }

        if ($packageId < 1 || $qty < 1) {
            throw new RuntimeException('Add a buffet package and quantity for a new booking.');
        }

        q(
            'INSERT INTO reservation
                (customer_id, table_id, reservation_date, reservation_time, number_of_guests, status, notes)
             VALUES (?, ?, ?, ?, ?, \'pending\', ?)',
            [$customerId, $tableId, $date, $time, $guests, $notes],
            'Create a pending reservation for this customer and table slot.'
        );
        $newId = (int) db()->lastInsertId();
        $pkg = q(
            'SELECT price_per_head FROM buffet_package WHERE package_id = ? AND is_active = TRUE',
            [$packageId],
            'Get the current price per head for the chosen package.'
        )->fetch();
        if (!$pkg) {
            throw new RuntimeException('Package is missing or inactive.');
        }
        q(
            'INSERT INTO purchase (reservation_id, package_id, quantity, total_amount) VALUES (?, ?, ?, ?)',
            [$newId, $packageId, $qty, $qty * (float) $pkg['price_per_head']],
            'Add the first package line and store quantity times price as the total.'
        );
        db()->commit();
        flash('Reservation created as pending.');
        redirect('reservation_view.php?id=' . $newId);
    } catch (PDOException $e) {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
        flash(constraint_message($e), 'err');
    } catch (RuntimeException $e) {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
        flash($e->getMessage(), 'err');
    }
}

$pageTitle = $id ? 'Edit reservation' : 'New reservation';
$nav = 'reservations';
require __DIR__ . '/includes/header.php';
?>
<h1><?= $id ? 'Edit reservation' : 'New reservation' ?></h1>
<p class="lede"><a href="reservations.php">Back to list</a>. Set date, time, and guests then refresh tables.</p>

<form method="get" class="card actions" style="align-items:end">
    <?php if ($id): ?><input type="hidden" name="id" value="<?= $id ?>"><?php endif; ?>
    <label>Date <input type="date" name="reservation_date" value="<?= h($date) ?>"></label>
    <label>Time <input type="time" name="reservation_time" value="<?= h(substr($time, 0, 5)) ?>"></label>
    <label>Guests <input type="number" min="1" name="number_of_guests" value="<?= $guests ?>"></label>
    <button type="submit" class="secondary">Find tables</button>
</form>

<form method="post" class="stack">
    <input type="hidden" name="action" value="save">
    <input type="hidden" name="reservation_date" value="<?= h($date) ?>">
    <input type="hidden" name="reservation_time" value="<?= h(substr($time, 0, 5)) ?>">
    <input type="hidden" name="number_of_guests" value="<?= $guests ?>">

    <fieldset>
        <legend>Customer</legend>
        <?php if (!$id): ?>
        <label>Mode
            <select name="customer_mode" id="customer_mode">
                <option value="existing">Existing customer</option>
                <option value="new">Register new customer</option>
            </select>
        </label>
        <?php else: ?>
            <input type="hidden" name="customer_mode" value="existing">
        <?php endif; ?>
        <div id="existing-customer-fields">
            <label>Existing customer
                <select name="customer_id">
                    <option value="">Select…</option>
                    <?php foreach ($customers as $c): ?>
                        <option value="<?= (int) $c['customer_id'] ?>" <?= (int) ($existing['customer_id'] ?? 0) === (int) $c['customer_id'] ? 'selected' : '' ?>>
                            <?= h($c['name']) ?> (<?= h($c['contact_number']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
        </div>
        <?php if (!$id): ?>
        <div id="new-customer-fields" hidden>
            <div class="grid-3">
                <label>New name <input name="new_name"></label>
                <label>New contact <input name="new_contact"></label>
                <label>New email <input type="email" name="new_email"></label>
            </div>
        </div>
        <?php endif; ?>
    </fieldset>
    <?php if (!$id): ?>
    <script>
    (function () {
        var mode = document.getElementById('customer_mode');
        var existing = document.getElementById('existing-customer-fields');
        var neu = document.getElementById('new-customer-fields');
        if (!mode || !existing || !neu) return;
        function setDisabled(root, disabled) {
            var fields = root.querySelectorAll('input, select, textarea');
            for (var i = 0; i < fields.length; i++) {
                fields[i].disabled = disabled;
            }
        }
        function sync() {
            var isNew = mode.value === 'new';
            existing.hidden = isNew;
            neu.hidden = !isNew;
            setDisabled(existing, isNew);
            setDisabled(neu, !isNew);
        }
        mode.addEventListener('change', sync);
        sync();
    })();
    </script>
    <?php endif; ?>

    <fieldset>
        <legend>Table for <?= h($date) ?> at <?= h(substr($time, 0, 5)) ?> · <?= $guests ?> guest(s)</legend>
        <?php if (!$tables): ?>
            <p class="empty">No table is free for this slot and party size.</p>
        <?php else: ?>
            <label>Available table
                <select name="table_id" required>
                    <?php foreach ($tables as $t): ?>
                        <option value="<?= (int) $t['table_id'] ?>" <?= (int) ($existing['table_id'] ?? 0) === (int) $t['table_id'] ? 'selected' : '' ?>>
                            <?= h($t['table_number']) ?> · seats <?= (int) $t['capacity'] ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
        <?php endif; ?>
        <label>Notes
            <textarea name="notes"><?= h($existing['notes'] ?? '') ?></textarea>
        </label>
    </fieldset>

    <?php if (!$id): ?>
    <fieldset>
        <legend>First package</legend>
        <div class="grid-2">
            <label>Package
                <select name="package_id" required>
                    <?php foreach ($packages as $p): ?>
                        <option value="<?= (int) $p['package_id'] ?>">
                            <?= h($p['package_name']) ?> · <?= money($p['price_per_head']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Quantity (heads)
                <input type="number" min="1" name="quantity" value="<?= $guests ?>">
            </label>
        </div>
    </fieldset>
    <?php endif; ?>

    <button type="submit" <?= !$tables ? 'disabled' : '' ?>><?= $id ? 'Save changes' : 'Create pending reservation' ?></button>
</form>
<?php require __DIR__ . '/includes/footer.php'; ?>
