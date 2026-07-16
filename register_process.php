<?php
/**
 * register_process.php
 * -----------------------------------------------------------------------------
 * Server-side handler for the registration form. Flow:
 *   1. Verify request method + CSRF token.
 *   2. Validate parent fields and one-or-more children (each with a plan).
 *   3. On error: flash old input + errors, redirect back to the form.
 *   4. On success: create user + parent, then a student + contract + invoices
 *      per child, inside ONE transaction. Prices are computed here (never
 *      trusted from the client), including the family/sibling discount and any
 *      active offer. Log the parent in.
 */
require __DIR__ . '/includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('/index.php');
}
verify_csrf();

$errors = [];

/* ----------------------- 1. Parent fields -------------------------------- */
$parentFirst = post_string('parent_first_name');
$parentLast  = post_string('parent_last_name');
$parentName  = trim($parentFirst . ' ' . $parentLast);
$email      = valid_email($_POST['email'] ?? '');
$phone      = post_string('phone');
$address    = post_string('address');
$parentDob  = valid_date($_POST['parent_dob'] ?? '');
$password   = (string) ($_POST['password'] ?? '');
$passwordConfirm = (string) ($_POST['password_confirm'] ?? '');

if ($parentFirst === '' || $parentLast === '') { $errors[] = t('err_parent_name'); }
if ($email === null)                { $errors[] = t('err_email'); }
if ($phone === '')                  { $errors[] = t('err_phone'); }
if ($address === '')                { $errors[] = t('err_address'); }
if (strlen($password) < 6)          { $errors[] = t('err_password_len'); }
if ($password !== $passwordConfirm) { $errors[] = t('err_password_match'); }

/* ----------------------- 2. Children ------------------------------------- */
// The form sends parallel arrays keyed by a child index.
$firstNames = (array) ($_POST['student_first'] ?? []);
$lastNames  = (array) ($_POST['student_last'] ?? []);
$dobs   = (array) ($_POST['student_dob'] ?? []);
$grades = (array) ($_POST['grade'] ?? []);
$planIds= (array) ($_POST['plan_id'] ?? []);

$children = [];
foreach ($planIds as $idx => $rawPlanId) {
    $first = clean_string((string) ($firstNames[$idx] ?? ''));
    $last  = clean_string((string) ($lastNames[$idx] ?? ''));
    $dob   = valid_date((string) ($dobs[$idx] ?? ''));
    $grade = clean_string((string) ($grades[$idx] ?? ''));
    $plan  = get_plan((int) $rawPlanId);

    // Skip fully-empty rows; validate partially-filled ones.
    if ($first === '' && $last === '' && $dob === null && $grade === '' && !$plan) {
        continue;
    }
    if ($first === '' || $last === '') { $errors[] = t('err_student_name'); }
    if ($dob === null) { $errors[] = t('err_student_dob'); }
    if ($grade === '') { $errors[] = t('err_grade'); }
    if (!$plan || !$plan['is_active']) { $errors[] = t('err_plan'); continue; }

    $children[] = [
        'first' => $first,
        'last'  => $last,
        'name'  => trim($first . ' ' . $last),
        'dob'   => $dob,
        'grade' => $grade,
        'plan'  => $plan,
    ];
}

if (!$children) {
    $errors[] = t('err_no_children');
}

/* ----------------------- 3. Payment / funding / legal -------------------- */
$paymentMethod = post_string('payment_method');
$activePmKeys  = array_column(get_active_payment_methods(), 'method_key');
if (!$activePmKeys) { $activePmKeys = ['bank_transfer']; }
if (!in_array($paymentMethod, $activePmKeys, true)) { $errors[] = t('err_payment_method'); }

$assistance       = !empty($_POST['assistance']);
$assistanceSource = post_string('assistance_source');
if ($assistance && !in_array($assistanceSource, funding_sources(), true)) {
    $assistanceSource = 'other';
}

$agreeTerms        = !empty($_POST['agree_terms']);
$agreeCancellation = !empty($_POST['agree_cancellation']);
if (!$agreeTerms || !$agreeCancellation) { $errors[] = t('err_legal'); }

$signature = (string) ($_POST['signature_data'] ?? '');
if (!preg_match('#^data:image/png;base64,[A-Za-z0-9+/=]+$#', $signature) || strlen($signature) < 200) {
    $errors[] = t('err_signature');
}

/* ----------------------- 4. Bail out on errors --------------------------- */
if ($errors) {
    $_SESSION['old'] = [
        'parent_first_name' => $parentFirst,
        'parent_last_name'  => $parentLast,
        'email'       => $_POST['email'] ?? '',
        'phone'       => $phone,
        'address'     => $address,
        'parent_dob'  => $_POST['parent_dob'] ?? '',
        'assistance'  => $assistance ? '1' : '',
        'assistance_source' => $assistanceSource,
    ];
    $_SESSION['errors'] = $errors;
    redirect('/index.php');
}

/* ----------------------- 5. Persist atomically --------------------------- */
$pdo = db();

$stmt = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
$stmt->execute([$email]);
if ($stmt->fetch()) {
    $_SESSION['errors'] = [t('err_email_exists')];
    $_SESSION['old'] = ['email' => $email];
    redirect('/index.php');
}

// Family/sibling discount applies when 2+ children are registered together.
$discountPercent = count($children) >= 2 ? sibling_discount_percent() : 0.0;
$fundingStatus   = $assistance ? 'requested' : 'none';
$fundingSource   = $assistance ? $assistanceSource : null;

$startDate    = new DateTime('today');
$passwordHash = password_hash($password, PASSWORD_DEFAULT);

try {
    $pdo->beginTransaction();

    // users + parents
    $stmt = $pdo->prepare('INSERT INTO users (role, email, password_hash) VALUES (?, ?, ?)');
    $stmt->execute(['parent', $email, $passwordHash]);
    $userId = (int) $pdo->lastInsertId();

    $stmt = $pdo->prepare('INSERT INTO parents (user_id, first_name, last_name, full_name, address, phone, dob) VALUES (?, ?, ?, ?, ?, ?, ?)');
    $stmt->execute([$userId, $parentFirst, $parentLast, $parentName, $address, $phone, $parentDob]);
    $parentId = (int) $pdo->lastInsertId();

    $studentStmt  = $pdo->prepare('INSERT INTO students (parent_id, first_name, last_name, full_name, dob, grade) VALUES (?, ?, ?, ?, ?, ?)');
    $contractStmt = $pdo->prepare(
        'INSERT INTO contracts
            (parent_id, student_id, duration_months, class_type, signature_data, agreed_to_terms,
             start_date, end_date, price_per_session, sessions_per_month, discount_percent,
             monthly_fee, funding_status, funding_source, status)
         VALUES (?, ?, ?, ?, ?, 1, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $invoiceStmt = $pdo->prepare(
        'INSERT INTO invoices_payments (contract_id, amount, due_date, status, payment_method)
         VALUES (?, ?, ?, ?, ?)'
    );

    foreach ($children as $child) {
        $plan     = $child['plan'];
        $duration = (int) $plan['duration_months'];
        $m        = plan_monthly($plan);                 // effective monthly (offer-aware, pre-discount)
        $monthly  = apply_discount((float) $m['monthly'], $discountPercent);
        $endDate  = (clone $startDate)->modify("+{$duration} months");

        $studentStmt->execute([$parentId, $child['first'], $child['last'], $child['name'], $child['dob'], $child['grade']]);
        $studentId = (int) $pdo->lastInsertId();

        $contractStmt->execute([
            $parentId,
            $studentId,
            $duration,
            $plan['class_type'],
            $signature,
            $startDate->format('Y-m-d'),
            $endDate->format('Y-m-d'),
            $m['session']['price'],
            (int) $plan['sessions_per_month'],
            $discountPercent,
            $monthly,
            $fundingStatus,
            $fundingSource,
            'active',
        ]);
        $contractId = (int) $pdo->lastInsertId();

        for ($i = 0; $i < $duration; $i++) {
            $dueDate = (clone $startDate)->modify("+{$i} months")->format('Y-m-d');
            $invoiceStmt->execute([$contractId, $monthly, $dueDate, 'pending', $paymentMethod]);
        }
    }

    $pdo->commit();
} catch (Throwable $ex) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $_SESSION['errors'] = [t('err_save')];
    redirect('/index.php');
}

/* ----------------------- 6. Log in --------------------------------------- */
login_user($userId, 'parent');
set_flash('success', t('flash_register_success'));
redirect('/parent/dashboard.php');
