<?php
/**
 * parent/dashboard.php
 * -----------------------------------------------------------------------------
 * Parent overview: shows the parent's own details, their children (students)
 * and the active course types, plus a quick billing summary.
 */
require __DIR__ . '/../includes/bootstrap.php';
require_role('parent');

$pdo    = db();
$userId = (int) $_SESSION['user_id'];

// Resolve the parent profile from the logged-in user.
$stmt = $pdo->prepare('SELECT * FROM parents WHERE user_id = ? LIMIT 1');
$stmt->execute([$userId]);
$parent = $stmt->fetch();

if (!$parent) {
    // Should not happen, but fail gracefully.
    logout_user();
    redirect('/login.php');
}
$parentId = (int) $parent['id'];

// Students belonging to this parent, with their active contract (if any).
$stmt = $pdo->prepare(
    'SELECT s.*, c.class_type, c.duration_months, c.status AS contract_status
     FROM students s
     LEFT JOIN contracts c ON c.student_id = s.id
     WHERE s.parent_id = ?
     ORDER BY s.id'
);
$stmt->execute([$parentId]);
$students = $stmt->fetchAll();

// Billing summary across all of the parent's contracts.
$stmt = $pdo->prepare(
    "SELECT
        COALESCE(SUM(CASE WHEN ip.status = 'paid'    THEN ip.amount END), 0) AS total_paid,
        COALESCE(SUM(CASE WHEN ip.status = 'pending' THEN ip.amount END), 0) AS total_pending
     FROM invoices_payments ip
     JOIN contracts c ON c.id = ip.contract_id
     WHERE c.parent_id = ?"
);
$stmt->execute([$parentId]);
$summary = $stmt->fetch();

$page_title = t('nav_parent_home');
require __DIR__ . '/../includes/header.php';
?>

<h1><?= e(t('pd_welcome', ['name' => $parent['full_name']])) ?></h1>

<div class="stats-grid">
    <div class="stat-card">
        <span class="stat-label"><?= e(t('pd_total_paid')) ?></span>
        <span class="stat-value paid"><?= e(money((float) $summary['total_paid'])) ?></span>
    </div>
    <div class="stat-card">
        <span class="stat-label"><?= e(t('pd_total_due')) ?></span>
        <span class="stat-value pending"><?= e(money((float) $summary['total_pending'])) ?></span>
    </div>
    <div class="stat-card">
        <span class="stat-label"><?= e(t('pd_students_count')) ?></span>
        <span class="stat-value"><?= count($students) ?></span>
    </div>
</div>

<section class="card">
    <h2><?= e(t('pd_my_info')) ?></h2>
    <div class="details-grid">
        <div><span class="dt"><?= e(t('lbl_name')) ?></span><span class="dd"><?= e($parent['full_name']) ?></span></div>
        <div><span class="dt"><?= e(t('lbl_phone_short')) ?></span><span class="dd"><?= e($parent['phone']) ?></span></div>
        <div><span class="dt"><?= e(t('lbl_address_short')) ?></span><span class="dd"><?= e($parent['address']) ?></span></div>
    </div>
</section>

<section class="card">
    <h2><?= e(t('pd_students_courses')) ?></h2>
    <?php if (!$students): ?>
        <p class="muted"><?= e(t('pd_no_students')) ?></p>
    <?php else: ?>
        <table class="table">
            <thead>
                <tr>
                    <th><?= e(t('th_student_name')) ?></th>
                    <th><?= e(t('th_grade')) ?></th>
                    <th><?= e(t('th_dob')) ?></th>
                    <th><?= e(t('th_class_type')) ?></th>
                    <th><?= e(t('th_duration')) ?></th>
                    <th><?= e(t('th_contract_status')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($students as $s): ?>
                    <tr>
                        <td><?= e($s['full_name']) ?></td>
                        <td><?= e($s['grade']) ?></td>
                        <td><?= e($s['dob']) ?></td>
                        <td><?= $s['class_type'] ? e(class_type_label($s['class_type'])) : '—' ?></td>
                        <td><?= $s['duration_months'] ? e(duration_label((int) $s['duration_months'])) : '—' ?></td>
                        <td>
                            <?php if ($s['contract_status']): ?>
                                <span class="pill pill-<?= e($s['contract_status']) ?>"><?= e(status_label($s['contract_status'])) ?></span>
                            <?php else: ?>—<?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
    <p><a class="btn btn-outline" href="/parent/contract.php"><?= e(t('btn_view_contract')) ?></a>
       <a class="btn btn-outline" href="/parent/billing.php"><?= e(t('btn_view_billing')) ?></a></p>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
