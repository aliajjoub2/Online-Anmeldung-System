<?php
/**
 * admin/parents.php
 * -----------------------------------------------------------------------------
 * Parent & student management: a searchable/filterable data table of every
 * registered parent together with their students and contract class type.
 *
 * Search (?q=) matches parent name, email or student name.
 * Filter (?class_type=) narrows by contract class type.
 * Both are passed to prepared statements as bound parameters (injection-safe).
 */
require __DIR__ . '/../includes/bootstrap.php';
require_role('admin');

$pdo = db();

$q         = clean_string($_GET['q'] ?? '');
$classType = $_GET['class_type'] ?? '';
if (!in_array($classType, ['individual', 'group'], true)) {
    $classType = '';
}

// Build the query dynamically but ALWAYS with bound placeholders.
$sql = "SELECT p.id AS parent_id, p.full_name AS parent_name, p.phone, p.address,
               u.email, u.created_at,
               s.full_name AS student_name, s.grade, s.dob AS student_dob,
               c.class_type, c.duration_months, c.status AS contract_status
        FROM parents p
        JOIN users u    ON u.id = p.user_id
        LEFT JOIN students s ON s.parent_id = p.id
        LEFT JOIN contracts c ON c.student_id = s.id
        WHERE 1 = 1";
$params = [];

if ($q !== '') {
    $sql .= ' AND (p.full_name LIKE ? OR u.email LIKE ? OR s.full_name LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like);
}
if ($classType !== '') {
    $sql .= ' AND c.class_type = ?';
    $params[] = $classType;
}
$sql .= ' ORDER BY p.full_name, s.full_name';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$page_title = t('ap_title');
require __DIR__ . '/../includes/header.php';
?>

<h1><?= e(t('ap_title')) ?></h1>

<form class="filters" method="get" action="/admin/parents.php">
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="<?= e(t('ap_search_ph')) ?>">
    <select name="class_type">
        <option value=""><?= e(t('ap_all_class_types')) ?></option>
        <option value="individual" <?= $classType === 'individual' ? 'selected' : '' ?>><?= e(t('opt_individual')) ?></option>
        <option value="group" <?= $classType === 'group' ? 'selected' : '' ?>><?= e(t('opt_group')) ?></option>
    </select>
    <button type="submit" class="btn btn-primary"><?= e(t('btn_search')) ?></button>
    <a class="btn btn-outline" href="/admin/parents.php"><?= e(t('btn_reset')) ?></a>
</form>

<section class="card">
    <?php if (!$rows): ?>
        <p class="muted"><?= e(t('ap_no_results')) ?></p>
    <?php else: ?>
        <table class="table">
            <thead>
                <tr>
                    <th><?= e(t('th_parent')) ?></th>
                    <th><?= e(t('th_email')) ?></th>
                    <th><?= e(t('th_phone')) ?></th>
                    <th><?= e(t('th_student')) ?></th>
                    <th><?= e(t('th_grade')) ?></th>
                    <th><?= e(t('th_class_type')) ?></th>
                    <th><?= e(t('th_duration')) ?></th>
                    <th><?= e(t('th_contract_status')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $r): ?>
                    <tr>
                        <td><?= e($r['parent_name']) ?></td>
                        <td><?= e($r['email']) ?></td>
                        <td><?= e($r['phone']) ?></td>
                        <td><?= e($r['student_name'] ?? '—') ?></td>
                        <td><?= e($r['grade'] ?? '—') ?></td>
                        <td><?= $r['class_type'] ? e(class_type_label($r['class_type'])) : '—' ?></td>
                        <td><?= $r['duration_months'] ? e(duration_label((int) $r['duration_months'])) : '—' ?></td>
                        <td>
                            <?php if ($r['contract_status']): ?>
                                <span class="pill pill-<?= e($r['contract_status']) ?>"><?= e(status_label($r['contract_status'])) ?></span>
                            <?php else: ?>—<?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
