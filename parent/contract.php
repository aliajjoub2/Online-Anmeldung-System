<?php
/**
 * parent/contract.php
 * -----------------------------------------------------------------------------
 * Shows the parent's contract(s): duration, start/end dates, class type,
 * fees and the captured digital signature image.
 */
require __DIR__ . '/../includes/bootstrap.php';
require_role('parent');

$pdo    = db();
$userId = (int) $_SESSION['user_id'];

$stmt = $pdo->prepare('SELECT id FROM parents WHERE user_id = ? LIMIT 1');
$stmt->execute([$userId]);
$parentId = (int) ($stmt->fetchColumn() ?: 0);

// All contracts for this parent, joined with the student they belong to.
$stmt = $pdo->prepare(
    'SELECT c.*, s.full_name AS student_name
     FROM contracts c
     JOIN students s ON s.id = c.student_id
     WHERE c.parent_id = ?
     ORDER BY c.created_at DESC'
);
$stmt->execute([$parentId]);
$contracts = $stmt->fetchAll();

$page_title = t('pc_title');
require __DIR__ . '/../includes/header.php';
?>

<h1><?= e(t('pc_title')) ?></h1>

<?php if (!$contracts): ?>
    <div class="card"><p class="muted"><?= e(t('pc_no_contracts')) ?></p></div>
<?php else: ?>
    <?php foreach ($contracts as $c): ?>
        <?php $total = (float) $c['monthly_fee'] * (int) $c['duration_months']; ?>
        <section class="card contract-card">
            <div class="contract-head">
                <h2><?= e(t('pc_contract_of', ['name' => $c['student_name']])) ?></h2>
                <span class="pill pill-<?= e($c['status']) ?>"><?= e(status_label($c['status'])) ?></span>
            </div>

            <div class="details-grid">
                <div><span class="dt"><?= e(t('lbl_class_type')) ?></span><span class="dd"><?= e(class_type_label($c['class_type'])) ?></span></div>
                <div><span class="dt"><?= e(t('lbl_duration')) ?></span><span class="dd"><?= e(duration_label((int) $c['duration_months'])) ?></span></div>
                <div><span class="dt"><?= e(t('lbl_start')) ?></span><span class="dd"><?= e($c['start_date']) ?></span></div>
                <div><span class="dt"><?= e(t('lbl_end')) ?></span><span class="dd"><?= e($c['end_date']) ?></span></div>
                <?php if ($c['price_per_session'] !== null): ?>
                    <div><span class="dt"><?= e(t('set_price_per_session')) ?></span><span class="dd"><?= e(money((float) $c['price_per_session'])) ?></span></div>
                    <div><span class="dt"><?= e(t('set_sessions_per_month')) ?></span><span class="dd"><?= (int) $c['sessions_per_month'] ?></span></div>
                <?php endif; ?>
                <?php if ((float) $c['discount_percent'] > 0): ?>
                    <div><span class="dt"><?= e(t('lbl_discount')) ?></span><span class="dd"><?= e(rtrim(rtrim(number_format((float) $c['discount_percent'], 2, '.', ''), '0'), '.')) ?>%</span></div>
                <?php endif; ?>
                <div><span class="dt"><?= e(t('lbl_monthly_fee')) ?></span><span class="dd"><?= e(money((float) $c['monthly_fee'])) ?></span></div>
                <div><span class="dt"><?= e(t('lbl_total_value')) ?></span><span class="dd"><?= e(money($total)) ?></span></div>
                <?php if (($c['funding_status'] ?? 'none') !== 'none'): ?>
                    <div><span class="dt"><?= e(t('lbl_funding')) ?></span><span class="dd"><?= e(t('funding_status_' . $c['funding_status'])) ?><?= $c['funding_source'] ? ' — ' . e(t('funding_' . $c['funding_source'])) : '' ?></span></div>
                <?php endif; ?>
                <div><span class="dt"><?= e(t('lbl_agreed_terms')) ?></span><span class="dd"><?= $c['agreed_to_terms'] ? e(t('yes')) . ' ✔' : e(t('no')) ?></span></div>
            </div>

            <div class="signature-view">
                <span class="dt"><?= e(t('lbl_signature')) ?></span>
                <?php if (!empty($c['signature_data'])): ?>
                    <img src="<?= e($c['signature_data']) ?>" alt="<?= e(t('lbl_signature')) ?>" class="signature-img">
                <?php else: ?>
                    <span class="muted"><?= e(t('no_signature')) ?></span>
                <?php endif; ?>
            </div>
        </section>
    <?php endforeach; ?>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
