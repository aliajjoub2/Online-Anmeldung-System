<?php
/**
 * admin/dashboard.php
 * -----------------------------------------------------------------------------
 * Administrator landing page: high-level KPIs across the whole system.
 */
require __DIR__ . '/../includes/bootstrap.php';
require_role('admin');

$pdo = db();

// Aggregate counts / totals in a few small queries.
$parentsCount   = (int) $pdo->query('SELECT COUNT(*) FROM parents')->fetchColumn();
$studentsCount  = (int) $pdo->query('SELECT COUNT(*) FROM students')->fetchColumn();
$contractsCount = (int) $pdo->query("SELECT COUNT(*) FROM contracts WHERE status = 'active'")->fetchColumn();

$totals = $pdo->query(
    "SELECT
        COALESCE(SUM(CASE WHEN status = 'paid'    THEN amount END), 0) AS total_paid,
        COALESCE(SUM(CASE WHEN status = 'pending' THEN amount END), 0) AS total_pending
     FROM invoices_payments"
)->fetch();

// Latest registrations for a quick glance.
$recent = $pdo->query(
    'SELECT p.full_name, u.email, u.created_at
     FROM parents p JOIN users u ON u.id = p.user_id
     ORDER BY u.created_at DESC LIMIT 5'
)->fetchAll();

$page_title = t('ad_title');
require __DIR__ . '/../includes/header.php';
?>

<h1><?= e(t('ad_title')) ?></h1>

<div class="stats-grid">
    <div class="stat-card"><span class="stat-label"><?= e(t('ad_parents')) ?></span><span class="stat-value"><?= $parentsCount ?></span></div>
    <div class="stat-card"><span class="stat-label"><?= e(t('ad_students')) ?></span><span class="stat-value"><?= $studentsCount ?></span></div>
    <div class="stat-card"><span class="stat-label"><?= e(t('ad_active_contracts')) ?></span><span class="stat-value"><?= $contractsCount ?></span></div>
    <div class="stat-card"><span class="stat-label"><?= e(t('ad_total_collected')) ?></span><span class="stat-value paid"><?= e(money((float) $totals['total_paid'])) ?></span></div>
    <div class="stat-card"><span class="stat-label"><?= e(t('ad_total_due')) ?></span><span class="stat-value pending"><?= e(money((float) $totals['total_pending'])) ?></span></div>
</div>

<section class="card">
    <h2><?= e(t('ad_recent')) ?></h2>
    <?php if (!$recent): ?>
        <p class="muted"><?= e(t('ad_no_regs')) ?></p>
    <?php else: ?>
        <table class="table">
            <thead><tr><th><?= e(t('th_parent')) ?></th><th><?= e(t('th_email')) ?></th><th><?= e(t('th_reg_date')) ?></th></tr></thead>
            <tbody>
                <?php foreach ($recent as $r): ?>
                    <tr>
                        <td><?= e($r['full_name']) ?></td>
                        <td><?= e($r['email']) ?></td>
                        <td><?= e($r['created_at']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
    <p>
        <a class="btn btn-outline" href="/admin/parents.php"><?= e(t('btn_manage_parents')) ?></a>
        <a class="btn btn-outline" href="/admin/contracts.php"><?= e(t('btn_contracts')) ?></a>
        <a class="btn btn-outline" href="/admin/payments.php"><?= e(t('btn_payments')) ?></a>
    </p>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
