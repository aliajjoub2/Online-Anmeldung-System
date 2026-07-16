<?php
/**
 * admin/payments.php
 * -----------------------------------------------------------------------------
 * Financial control: view all instalments and manually mark a pending due as
 * "paid" (used once a bank transfer has been received).
 *
 * Marking as paid is a POST action protected by CSRF; the state change is done
 * with a prepared UPDATE statement.
 */
require __DIR__ . '/../includes/bootstrap.php';
require_role('admin');

$pdo = db();

// ---- Handle "mark as paid" action -------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $invoiceId = (int) ($_POST['invoice_id'] ?? 0);
    if ($invoiceId > 0) {
        $stmt = $pdo->prepare(
            "UPDATE invoices_payments
             SET status = 'paid', paid_at = NOW()
             WHERE id = ? AND status = 'pending'"
        );
        $stmt->execute([$invoiceId]);
        set_flash('success', t('flash_marked_paid'));
    }
    // Preserve the current filter after the redirect (PRG pattern).
    $status = in_array($_POST['return_status'] ?? '', ['pending', 'paid'], true) ? $_POST['return_status'] : '';
    redirect('/admin/payments.php' . ($status ? '?status=' . $status : ''));
}

// ---- Read filter ------------------------------------------------------------
$status = $_GET['status'] ?? '';
if (!in_array($status, ['pending', 'paid'], true)) {
    $status = '';
}

$sql = 'SELECT ip.*, p.full_name AS parent_name, s.full_name AS student_name
        FROM invoices_payments ip
        JOIN contracts c ON c.id = ip.contract_id
        JOIN parents   p ON p.id = c.parent_id
        JOIN students  s ON s.id = c.student_id
        WHERE 1 = 1';
$params = [];
if ($status !== '') {
    $sql .= ' AND ip.status = ?';
    $params[] = $status;
}
$sql .= ' ORDER BY ip.status ASC, ip.due_date ASC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$page_title = t('apay_title');
require __DIR__ . '/../includes/header.php';
?>

<h1><?= e(t('apay_title')) ?></h1>

<form class="filters" method="get" action="/admin/payments.php">
    <select name="status" onchange="this.form.submit()">
        <option value=""><?= e(t('apay_all_statuses')) ?></option>
        <option value="pending" <?= $status === 'pending' ? 'selected' : '' ?>><?= e(t('status_pending')) ?></option>
        <option value="paid" <?= $status === 'paid' ? 'selected' : '' ?>><?= e(t('status_paid')) ?></option>
    </select>
    <noscript><button type="submit" class="btn btn-primary"><?= e(t('noscript_filter')) ?></button></noscript>
</form>

<section class="card">
    <?php if (!$rows): ?>
        <p class="muted"><?= e(t('apay_no_results')) ?></p>
    <?php else: ?>
        <table class="table">
            <thead>
                <tr>
                    <th><?= e(t('th_num')) ?></th>
                    <th><?= e(t('th_parent')) ?></th>
                    <th><?= e(t('th_student')) ?></th>
                    <th><?= e(t('th_amount')) ?></th>
                    <th><?= e(t('th_due_date')) ?></th>
                    <th><?= e(t('th_method')) ?></th>
                    <th><?= e(t('th_status')) ?></th>
                    <th><?= e(t('th_action')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $r): ?>
                    <tr>
                        <td><?= (int) $r['id'] ?></td>
                        <td><?= e($r['parent_name']) ?></td>
                        <td><?= e($r['student_name']) ?></td>
                        <td><?= e(money((float) $r['amount'])) ?></td>
                        <td><?= e($r['due_date']) ?></td>
                        <td><?= e(payment_method_label($r['payment_method'])) ?></td>
                        <td><span class="pill pill-<?= e($r['status']) ?>"><?= e(status_label($r['status'])) ?></span></td>
                        <td>
                            <?php if ($r['status'] === 'pending'): ?>
                                <form method="post" action="/admin/payments.php" class="inline-form"
                                      onsubmit="return confirm('<?= e(t('confirm_mark_paid')) ?>');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="invoice_id" value="<?= (int) $r['id'] ?>">
                                    <input type="hidden" name="return_status" value="<?= e($status) ?>">
                                    <button type="submit" class="btn btn-primary btn-sm"><?= e(t('btn_mark_paid')) ?></button>
                                </form>
                            <?php else: ?>
                                <span class="muted"><?= e(t('paid_on', ['date' => $r['paid_at'] ?? ''])) ?></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
