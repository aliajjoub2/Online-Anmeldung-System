<?php
/**
 * admin/contracts.php
 * -----------------------------------------------------------------------------
 * Contract management: list every signed contract with duration, dates and the
 * captured digital signature (rendered from the stored base64 image).
 */
require __DIR__ . '/../includes/bootstrap.php';
require_role('admin');

$pdo = db();

$stmt = $pdo->query(
    'SELECT c.*, p.full_name AS parent_name, s.full_name AS student_name
     FROM contracts c
     JOIN parents  p ON p.id = c.parent_id
     JOIN students s ON s.id = c.student_id
     ORDER BY c.created_at DESC'
);
$contracts = $stmt->fetchAll();

$page_title = t('ac_title');
require __DIR__ . '/../includes/header.php';
?>

<h1><?= e(t('ac_title')) ?></h1>

<?php if (!$contracts): ?>
    <div class="card"><p class="muted"><?= e(t('ac_no_contracts')) ?></p></div>
<?php else: ?>
    <?php foreach ($contracts as $c): ?>
        <?php $total = (float) $c['monthly_fee'] * (int) $c['duration_months']; ?>
        <section class="card contract-card">
            <div class="contract-head">
                <h2><?= e(t('ac_contract_num', ['id' => (int) $c['id'], 'name' => $c['student_name']])) ?></h2>
                <span class="pill pill-<?= e($c['status']) ?>"><?= e(status_label($c['status'])) ?></span>
            </div>
            <div class="details-grid">
                <div><span class="dt"><?= e(t('lbl_parent')) ?></span><span class="dd"><?= e($c['parent_name']) ?></span></div>
                <div><span class="dt"><?= e(t('lbl_class_type')) ?></span><span class="dd"><?= e(class_type_label($c['class_type'])) ?></span></div>
                <div><span class="dt"><?= e(t('th_duration')) ?></span><span class="dd"><?= e(duration_label((int) $c['duration_months'])) ?></span></div>
                <div><span class="dt"><?= e(t('lbl_from')) ?></span><span class="dd"><?= e($c['start_date']) ?></span></div>
                <div><span class="dt"><?= e(t('lbl_to')) ?></span><span class="dd"><?= e($c['end_date']) ?></span></div>
                <?php if ($c['price_per_session'] !== null): ?>
                    <div><span class="dt"><?= e(t('set_price_per_session')) ?></span><span class="dd"><?= e(money((float) $c['price_per_session'])) ?> × <?= (int) $c['sessions_per_month'] ?></span></div>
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
