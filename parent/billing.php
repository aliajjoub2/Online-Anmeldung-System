<?php
/**
 * parent/billing.php
 * -----------------------------------------------------------------------------
 * Payment schedule for the parent. Splits the instalments into two clear
 * tables: outstanding dues (pending) and paid history.
 */
require __DIR__ . '/../includes/bootstrap.php';
require_role('parent');

$pdo    = db();
$userId = (int) $_SESSION['user_id'];

$stmt = $pdo->prepare('SELECT id FROM parents WHERE user_id = ? LIMIT 1');
$stmt->execute([$userId]);
$parentId = (int) ($stmt->fetchColumn() ?: 0);

// All instalments for this parent, with student name for context.
$stmt = $pdo->prepare(
    'SELECT ip.*, s.full_name AS student_name
     FROM invoices_payments ip
     JOIN contracts c ON c.id = ip.contract_id
     JOIN students  s ON s.id = c.student_id
     WHERE c.parent_id = ?
     ORDER BY ip.due_date ASC'
);
$stmt->execute([$parentId]);
$rows = $stmt->fetchAll();

// Split into pending vs paid.
$pending = array_filter($rows, fn($r) => $r['status'] === 'pending');
$paid    = array_filter($rows, fn($r) => $r['status'] === 'paid');

$totalPending = array_sum(array_map(fn($r) => (float) $r['amount'], $pending));
$totalPaid    = array_sum(array_map(fn($r) => (float) $r['amount'], $paid));

$page_title = t('pb_title');
require __DIR__ . '/../includes/header.php';
?>

<h1><?= e(t('pb_title')) ?></h1>

<div class="alert alert-info">
    <?= e(t('pb_note_1')) ?> <strong><?= e(t('pm_bank')) ?></strong>. <?= e(t('pb_note_2')) ?>
</div>

<!-- ============== Outstanding dues (pending) ============== -->
<section class="card">
    <h2><?= e(t('pb_outstanding')) ?> — <?= e(money($totalPending)) ?></h2>
    <?php if (!$pending): ?>
        <p class="muted"><?= e(t('pb_no_outstanding')) ?></p>
    <?php else: ?>
        <table class="table">
            <thead>
                <tr><th><?= e(t('th_student')) ?></th><th><?= e(t('th_amount')) ?></th><th><?= e(t('th_due_date')) ?></th><th><?= e(t('th_method')) ?></th><th><?= e(t('th_status')) ?></th></tr>
            </thead>
            <tbody>
                <?php foreach ($pending as $r): ?>
                    <tr>
                        <td><?= e($r['student_name']) ?></td>
                        <td><?= e(money((float) $r['amount'])) ?></td>
                        <td><?= e($r['due_date']) ?></td>
                        <td><?= e(payment_method_label($r['payment_method'])) ?></td>
                        <td><span class="pill pill-pending"><?= e(status_label($r['status'])) ?></span></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</section>

<!-- ============== Paid history ============== -->
<section class="card">
    <h2><?= e(t('pb_paid_history')) ?> — <?= e(money($totalPaid)) ?></h2>
    <?php if (!$paid): ?>
        <p class="muted"><?= e(t('pb_no_paid')) ?></p>
    <?php else: ?>
        <table class="table">
            <thead>
                <tr><th><?= e(t('th_student')) ?></th><th><?= e(t('th_amount')) ?></th><th><?= e(t('th_due_date')) ?></th><th><?= e(t('th_paid_date')) ?></th><th><?= e(t('th_status')) ?></th></tr>
            </thead>
            <tbody>
                <?php foreach ($paid as $r): ?>
                    <tr>
                        <td><?= e($r['student_name']) ?></td>
                        <td><?= e(money((float) $r['amount'])) ?></td>
                        <td><?= e($r['due_date']) ?></td>
                        <td><?= e($r['paid_at'] ?? '—') ?></td>
                        <td><span class="pill pill-paid"><?= e(status_label($r['status'])) ?></span></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
