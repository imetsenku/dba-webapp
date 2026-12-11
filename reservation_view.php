<?php
require_once __DIR__ . '/includes/helpers.php';

$id = (int) request_str('id', '0');
$row = $id ? reservation_totals($id) : [];
if (!$row) {
    flash('Reservation not found.', 'err');
    redirect('reservations.php');
}

$locked = reservation_locked($row);

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $action = post('action', '');
    try {
        if ($action === 'status') {
            $next = post('status');
            $allowed = ['pending', 'confirmed', 'completed', 'cancelled'];
            if (!in_array($next, $allowed, true)) {
                throw new RuntimeException('Invalid status.');
            }
            q('UPDATE reservation SET status = ? WHERE reservation_id = ?', [$next, $id], 'Change this reservation status (pending, confirmed, completed, or cancelled).');
            flash('Status updated to ' . $next . '.');
        } elseif ($action === 'delete_reservation') {
            q('DELETE FROM reservation WHERE reservation_id = ?', [$id], 'Delete this reservation; purchases and payments are removed with it.');
            flash('Reservation deleted (purchases and payments cascaded).');
            redirect('reservations.php');
        } elseif ($action === 'add_purchase') {
            if ($locked) {
                throw new RuntimeException('Cannot change purchases on a completed or cancelled reservation.');
            }
            $packageId = (int) post('package_id', '0');
            $qty = (int) post('quantity', '0');
            if ($qty < 1) {
                throw new RuntimeException('Quantity must be at least 1.');
            }
            $pkg = q('SELECT price_per_head FROM buffet_package WHERE package_id = ?', [$packageId], 'Get the package price to compute the purchase total.')->fetch();
            if (!$pkg) {
                throw new RuntimeException('Package not found.');
            }
            q(
                'INSERT INTO purchase (reservation_id, package_id, quantity, total_amount) VALUES (?, ?, ?, ?)',
                [$id, $packageId, $qty, $qty * (float) $pkg['price_per_head']],
                'Add a package line to this reservation.'
            );
            flash('Purchase added.');
        } elseif ($action === 'update_purchase') {
            if ($locked) {
                throw new RuntimeException('Cannot change purchases on a completed or cancelled reservation.');
            }
            $pid = (int) post('purchase_id', '0');
            $packageId = (int) post('package_id', '0');
            $qty = (int) post('quantity', '0');
            if ($qty < 1) {
                throw new RuntimeException('Quantity must be at least 1.');
            }
            $pkg = q('SELECT price_per_head FROM buffet_package WHERE package_id = ?', [$packageId], 'Get the package price to recompute the purchase total.')->fetch();
            if (!$pkg) {
                throw new RuntimeException('Package not found.');
            }
            q(
                'UPDATE purchase SET package_id = ?, quantity = ?, total_amount = ? WHERE purchase_id = ? AND reservation_id = ?',
                [$packageId, $qty, $qty * (float) $pkg['price_per_head'], $pid, $id],
                'Update this purchase line and recalculate its total.'
            );
            flash('Purchase updated.');
        } elseif ($action === 'delete_purchase') {
            if ($locked) {
                throw new RuntimeException('Cannot change purchases on a completed or cancelled reservation.');
            }
            q('DELETE FROM purchase WHERE purchase_id = ? AND reservation_id = ?', [(int) post('purchase_id', '0'), $id], 'Remove this package line from the reservation.');
            flash('Purchase removed.');
        } elseif ($action === 'add_payment') {
            if (($row['status'] ?? '') === 'cancelled') {
                throw new RuntimeException('Cannot take payment on a cancelled reservation.');
            }
            $amount = (float) post('amount', '0');
            $method = post('payment_method');
            $methods = ['cash', 'card', 'gcash', 'bank_transfer'];
            if ($amount <= 0 || !in_array($method, $methods, true)) {
                throw new RuntimeException('Enter a positive amount and a payment method.');
            }
            $remaining = (float) $row['balance'];
            if ($amount > $remaining + 0.009) {
                throw new RuntimeException('Amount exceeds remaining balance of ' . money($remaining) . '.');
            }
            q(
                'INSERT INTO payment (reservation_id, amount, payment_method) VALUES (?, ?, ?)',
                [$id, $amount, $method],
                'Record a payment against this reservation.'
            );
            flash('Payment recorded.');
        } elseif ($action === 'delete_payment') {
            q('DELETE FROM payment WHERE payment_id = ? AND reservation_id = ?', [(int) post('payment_id', '0'), $id], 'Remove this payment record.');
            flash('Payment removed.');
        }
    } catch (PDOException $e) {
        flash(constraint_message($e), 'err');
    } catch (RuntimeException $e) {
        flash($e->getMessage(), 'err');
    }
    redirect('reservation_view.php?id=' . $id);
}

$purchases = q(
    'SELECT p.*, bp.package_name, bp.price_per_head
     FROM purchase p
     JOIN buffet_package bp ON bp.package_id = p.package_id
     WHERE p.reservation_id = ?
     ORDER BY p.purchase_id',
    [$id],
    'List package lines on this reservation with names and totals.'
)->fetchAll();

$payments = q(
    'SELECT * FROM payment WHERE reservation_id = ? ORDER BY payment_date, payment_id',
    [$id],
    'List payments recorded for this reservation.'
)->fetchAll();

$allPackages = q('SELECT package_id, package_name, price_per_head, is_active FROM buffet_package ORDER BY package_name', [], 'List packages so a new purchase line can be added.')->fetchAll();
$activePackages = array_filter($allPackages, fn($p) => (int) $p['is_active'] === 1);
$editPurchaseId = (int) request_str('edit_purchase', '0');

$pageTitle = 'Reservation #' . $id;
$nav = 'reservations';
require __DIR__ . '/includes/header.php';
?>
<div class="row">
    <div>
        <h1>Reservation #<?= $id ?></h1>
        <p class="lede">
            <?= h($row['customer_name']) ?> · table <?= h($row['table_number']) ?>
            · <?= h($row['reservation_date']) ?> <?= h(substr((string) $row['reservation_time'], 0, 5)) ?>
            · <?= (int) $row['number_of_guests'] ?> guests
        </p>
    </div>
    <div class="actions">
        <a class="btn ghost" href="reservation_form.php?id=<?= $id ?>">Edit slot</a>
        <a class="btn secondary" href="reservations.php">Back</a>
    </div>
</div>

<div class="cards">
    <div class="card"><div class="k">Status</div><div class="v"><?= status_badge($row['status']) ?></div></div>
    <div class="card"><div class="k">Billed</div><div class="v"><?= money($row['billed']) ?></div></div>
    <div class="card"><div class="k">Paid</div><div class="v"><?= money($row['paid']) ?></div></div>
    <div class="card"><div class="k">Balance</div><div class="v"><?= money($row['balance']) ?></div></div>
</div>

<section class="card stack">
    <h2>Status</h2>
    <div class="actions">
        <?php
        $statusButtons = [
            'pending' => ['label' => 'Set pending', 'class' => 'btn ghost'],
            'confirmed' => ['label' => 'Confirm', 'class' => ''],
            'completed' => ['label' => 'Complete', 'class' => 'secondary'],
            'cancelled' => ['label' => 'Cancel', 'class' => 'danger'],
        ];
        foreach ($statusButtons as $value => $btn):
            if ($value === $row['status']) {
                continue;
            }
        ?>
            <form method="post">
                <input type="hidden" name="action" value="status">
                <input type="hidden" name="status" value="<?= h($value) ?>">
                <button type="submit"<?= $btn['class'] !== '' ? ' class="' . h($btn['class']) . '"' : '' ?>><?= h($btn['label']) ?></button>
            </form>
        <?php endforeach; ?>
        <form method="post" onsubmit="return confirm('Delete this reservation and its purchases/payments? Prefer Cancel.')">
            <input type="hidden" name="action" value="delete_reservation">
            <button class="btn ghost danger" type="submit">Delete</button>
        </form>
    </div>
    <?php if ($row['status'] === 'cancelled'): ?>
        <p class="muted">Cancelled bookings stay in reports. Use Set pending if this was a mistake. Delete only removes the row (CASCADE).</p>
    <?php endif; ?>
    <?php if (!empty($row['notes'])): ?><p>Notes: <?= h($row['notes']) ?></p><?php endif; ?>
    <p class="muted"><?= h($row['contact_number']) ?> · <?= h($row['email']) ?></p>
</section>

<div class="split" style="margin-top:1rem">
    <section class="card">
        <h2>Purchases</h2>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Package</th><th>Qty</th><th>Total</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($purchases as $p): ?>
                    <?php $isEditing = !$locked && $editPurchaseId === (int) $p['purchase_id']; ?>
                    <tr>
                        <td>
                            <?php if ($isEditing): ?>
                            <form method="post" class="actions">
                                <input type="hidden" name="action" value="update_purchase">
                                <input type="hidden" name="purchase_id" value="<?= (int) $p['purchase_id'] ?>">
                                <select name="package_id">
                                    <?php foreach ($allPackages as $pkg): ?>
                                        <option value="<?= (int) $pkg['package_id'] ?>" <?= (int) $pkg['package_id'] === (int) $p['package_id'] ? 'selected' : '' ?>>
                                            <?= h($pkg['package_name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <input type="number" min="1" name="quantity" value="<?= (int) $p['quantity'] ?>" style="width:5rem">
                                <button class="btn small" type="submit">Save</button>
                                <a class="btn small ghost" href="reservation_view.php?id=<?= $id ?>">Cancel</a>
                            </form>
                            <?php else: ?>
                                <?= h($p['package_name']) ?>
                            <?php endif; ?>
                        </td>
                        <td><?= (int) $p['quantity'] ?></td>
                        <td><?= money($p['total_amount']) ?></td>
                        <td>
                            <?php if (!$locked): ?>
                            <div class="actions">
                                <?php if (!$isEditing): ?>
                                    <a class="btn small ghost" href="reservation_view.php?id=<?= $id ?>&amp;edit_purchase=<?= (int) $p['purchase_id'] ?>">Edit</a>
                                <?php endif; ?>
                                <form method="post" onsubmit="return confirm('Remove this package line?')">
                                    <input type="hidden" name="action" value="delete_purchase">
                                    <input type="hidden" name="purchase_id" value="<?= (int) $p['purchase_id'] ?>">
                                    <button class="btn small danger" type="submit">Remove</button>
                                </form>
                            </div>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$purchases): ?>
                    <tr><td colspan="4" class="empty">No packages yet.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php if (!$locked): ?>
        <form method="post" class="actions" style="margin-top:0.8rem">
            <input type="hidden" name="action" value="add_purchase">
            <select name="package_id">
                <?php foreach ($activePackages as $pkg): ?>
                    <option value="<?= (int) $pkg['package_id'] ?>"><?= h($pkg['package_name']) ?> · <?= money($pkg['price_per_head']) ?></option>
                <?php endforeach; ?>
            </select>
            <input type="number" min="1" name="quantity" value="<?= (int) $row['number_of_guests'] ?>" style="width:5rem">
            <button type="submit"><?= $purchases ? 'Add another package' : 'Add package' ?></button>
        </form>
        <?php endif; ?>
    </section>

    <section class="card">
        <h2>Payments</h2>
        <div class="table-wrap">
            <table>
                <thead><tr><th>When</th><th>Method</th><th>Amount</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($payments as $pay): ?>
                    <tr>
                        <td><?= h($pay['payment_date']) ?></td>
                        <td><?= h($pay['payment_method']) ?></td>
                        <td><?= money($pay['amount']) ?></td>
                        <td>
                            <form method="post" onsubmit="return confirm('Remove this payment?')">
                                <input type="hidden" name="action" value="delete_payment">
                                <input type="hidden" name="payment_id" value="<?= (int) $pay['payment_id'] ?>">
                                <button class="btn small danger" type="submit">Remove</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$payments): ?>
                    <tr><td colspan="4" class="empty">No payments yet.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php if ($row['status'] !== 'cancelled' && (float) $row['balance'] > 0): ?>
        <form method="post" class="actions" style="margin-top:0.8rem">
            <input type="hidden" name="action" value="add_payment">
            <input type="number" step="0.01" min="0.01" name="amount" placeholder="Amount" value="<?= h((string) $row['balance']) ?>" style="width:8rem">
            <select name="payment_method">
                <option value="cash">cash</option>
                <option value="card">card</option>
                <option value="gcash">gcash</option>
                <option value="bank_transfer">bank_transfer</option>
            </select>
            <button type="submit">Record payment</button>
        </form>
        <?php elseif ((float) $row['balance'] <= 0): ?>
            <p class="muted">Fully paid.</p>
        <?php endif; ?>
    </section>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
