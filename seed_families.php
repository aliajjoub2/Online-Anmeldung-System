<?php
/**
 * seed_families.php
 * -----------------------------------------------------------------------------
 * Development helper: insert fake families (parents + children + contracts +
 * invoices) so the dashboards, search/filter, pricing, family discount and
 * funding features can be tested with realistic volume.
 *
 * It mirrors the business logic of register_process.php:
 *   - prices are taken from the active pricing plans (offer-aware),
 *   - a family/sibling discount applies when a family has 2+ children,
 *   - invoices whose due date has passed are marked as paid.
 *
 * All seeded parents use the email domain "@seed.test" so they are easy to
 * remove again:
 *   Usage:  php seed_families.php [count]        (default 25)
 *   Clean:  php seed_families.php --clean
 *
 * The default login password for every seeded parent is: test1234
 */
require __DIR__ . '/config/database.php';   // also loads config.php (CURRENCY, ...)
require __DIR__ . '/includes/functions.php';
require __DIR__ . '/includes/i18n.php';
require __DIR__ . '/includes/settings.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    die('This script may only be run from the command line.');
}

$pdo = db();

/* ----------------------- Clean-up mode ----------------------------------- */
if (in_array('--clean', $argv, true)) {
    $n = $pdo->exec("DELETE FROM users WHERE email LIKE '%@seed.test'");
    echo "Removed {$n} seeded parent account(s) (children/contracts/invoices cascade).\n";
    exit(0);
}

$count = isset($argv[1]) && ctype_digit((string) $argv[1]) ? (int) $argv[1] : 25;

$plans = get_active_plans();
if (!$plans) {
    fwrite(STDERR, "No active pricing plans found. Run the migration/seed first.\n");
    exit(1);
}
$discountPercent = sibling_discount_percent();

/* ----------------------- Fake data pools --------------------------------- */
$firstNames = ['Mohammed', 'Ahmed', 'Fatima', 'Layla', 'Omar', 'Yusuf', 'Nour', 'Sara', 'Ali', 'Maryam',
               'Hassan', 'Amina', 'Karim', 'Leila', 'Tariq', 'Zainab', 'Bilal', 'Huda', 'Samir', 'Rania',
               'Jonas', 'Lena', 'Felix', 'Marie', 'Lukas', 'Emma', 'Paul', 'Mia', 'Elias', 'Hanna'];
$lastNames  = ['Al-Sayed', 'Khan', 'Haddad', 'Nasser', 'Yilmaz', 'Demir', 'Kaya', 'Schmidt', 'Müller', 'Weber',
               'Fischer', 'Hoffmann', 'Ibrahim', 'Saleh', 'Aydin', 'Öztürk', 'Wagner', 'Becker', 'Farah', 'Mansour'];
$cities     = ['Berlin', 'Hamburg', 'München', 'Köln', 'Essen', 'Dortmund', 'Duisburg', 'Bochum', 'Wuppertal', 'Bonn'];
$streets    = ['Hauptstraße', 'Bahnhofstraße', 'Schulstraße', 'Gartenweg', 'Lindenallee', 'Ringstraße', 'Marktplatz', 'Kirchweg'];
$grades     = ['Klasse 1', 'Klasse 2', 'Klasse 3', 'Klasse 4', 'Klasse 5', 'Klasse 6', 'Klasse 7', 'Klasse 8', 'Klasse 9', 'Klasse 10'];
$fundingSrc = funding_sources();

$signature    = 'data:image/png;base64,' . str_repeat('iVBORw0KGgoAAAANSUhEUg', 25);
$passwordHash = password_hash('test1234', PASSWORD_DEFAULT);
$today        = new DateTime('today');

/** Weighted number of children: mostly 1-2, some 3, a few 4. */
function random_children_count(): int
{
    $r = random_int(1, 100);
    if ($r <= 40) return 1;   // 40%
    if ($r <= 75) return 2;   // 35%
    if ($r <= 92) return 3;   // 17%
    return 4;                 // 8%
}

/* ----------------------- Prepared statements ----------------------------- */
$userStmt = $pdo->prepare('INSERT INTO users (role, email, password_hash) VALUES (?, ?, ?)');
$parStmt  = $pdo->prepare('INSERT INTO parents (user_id, first_name, last_name, full_name, address, phone, dob) VALUES (?, ?, ?, ?, ?, ?, ?)');
$stuStmt  = $pdo->prepare('INSERT INTO students (parent_id, first_name, last_name, full_name, dob, grade) VALUES (?, ?, ?, ?, ?, ?)');
$conStmt  = $pdo->prepare(
    'INSERT INTO contracts
        (parent_id, student_id, duration_months, class_type, signature_data, agreed_to_terms,
         start_date, end_date, price_per_session, sessions_per_month, discount_percent,
         monthly_fee, funding_status, funding_source, status, created_at)
     VALUES (?, ?, ?, ?, ?, 1, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
);
$invStmt = $pdo->prepare(
    'INSERT INTO invoices_payments (contract_id, amount, due_date, status, payment_method, paid_at)
     VALUES (?, ?, ?, ?, ?, ?)'
);

/* ----------------------- Generate ---------------------------------------- */
$stats = ['families' => 0, 'children' => 0, 'contracts' => 0, 'invoices' => 0, 'paid' => 0, 'funded' => 0];
$used  = [];

$pdo->beginTransaction();
try {
    for ($f = 1; $f <= $count; $f++) {
        $fn   = $firstNames[array_rand($firstNames)];
        $ln   = $lastNames[array_rand($lastNames)];
        $city = $cities[array_rand($cities)];

        // Unique email (retry until free within this domain).
        do {
            $email = strtolower($fn . '.' . str_replace([' ', '-'], '', $ln) . random_int(1, 99999) . '@seed.test');
        } while (isset($used[$email]));
        $used[$email] = true;

        $userStmt->execute(['parent', $email, $passwordHash]);
        $userId = (int) $pdo->lastInsertId();

        $parentName = $fn . ' ' . $ln;
        $address    = $streets[array_rand($streets)] . ' ' . random_int(1, 199) . ', ' . random_int(10000, 99999) . ' ' . $city;
        $phone      = '01' . random_int(50, 79) . str_pad((string) random_int(0, 9999999), 7, '0', STR_PAD_LEFT);
        $parentDob  = sprintf('%04d-%02d-%02d', random_int(1975, 1992), random_int(1, 12), random_int(1, 28));
        $parStmt->execute([$userId, $fn, $ln, $parentName, $address, $phone, $parentDob]);
        $parentId = (int) $pdo->lastInsertId();

        $numChildren = random_children_count();
        $discount    = $numChildren >= 2 ? $discountPercent : 0.0;

        // ~25% of families apply for social-assistance funding.
        $isFunded      = random_int(1, 100) <= 25;
        $fundingStatus = $isFunded ? (random_int(0, 1) ? 'requested' : 'approved') : 'none';
        $fundingSource = $isFunded ? $fundingSrc[array_rand($fundingSrc)] : null;

        // Registration date somewhere in the last 8 months.
        $startDate = (clone $today)->modify('-' . random_int(0, 8) . ' months')->modify('-' . random_int(0, 27) . ' days');

        for ($c = 0; $c < $numChildren; $c++) {
            $plan     = $plans[array_rand($plans)];
            $duration = (int) $plan['duration_months'];
            $m        = plan_monthly($plan);
            $monthly  = apply_discount((float) $m['monthly'], $discount);
            $endDate  = (clone $startDate)->modify("+{$duration} months");

            $childFirst = $firstNames[array_rand($firstNames)];
            $childName  = $childFirst . ' ' . $ln;
            $childDob   = sprintf('%04d-%02d-%02d', random_int(2008, 2019), random_int(1, 12), random_int(1, 28));
            $stuStmt->execute([$parentId, $childFirst, $ln, $childName, $childDob, $grades[array_rand($grades)]]);
            $studentId = (int) $pdo->lastInsertId();

            $conStmt->execute([
                $parentId, $studentId, $duration, $plan['class_type'], $signature,
                $startDate->format('Y-m-d'), $endDate->format('Y-m-d'),
                $m['session']['price'], (int) $plan['sessions_per_month'], $discount,
                $monthly, $fundingStatus, $fundingSource, 'active',
                $startDate->format('Y-m-d H:i:s'),
            ]);
            $contractId = (int) $pdo->lastInsertId();

            for ($i = 0; $i < $duration; $i++) {
                $due    = (clone $startDate)->modify("+{$i} months");
                $isPast = $due < $today;
                // Past instalments: mostly paid; leave a few as pending (overdue).
                $paid   = $isPast && random_int(1, 100) <= 85;
                $status = $paid ? 'paid' : 'pending';
                $paidAt = $paid ? $due->format('Y-m-d H:i:s') : null;
                $invStmt->execute([$contractId, $monthly, $due->format('Y-m-d'), $status, 'bank_transfer', $paidAt]);
                $stats['invoices']++;
                if ($paid) { $stats['paid']++; }
            }

            $stats['children']++;
            $stats['contracts']++;
        }

        if ($fundingStatus !== 'none') { $stats['funded']++; }
        $stats['families']++;
    }

    $pdo->commit();
} catch (Throwable $ex) {
    $pdo->rollBack();
    fwrite(STDERR, 'Seeding failed: ' . $ex->getMessage() . "\n");
    exit(1);
}

echo "Seeded fake data (@seed.test):\n";
echo "  Families : {$stats['families']}\n";
echo "  Children : {$stats['children']}\n";
echo "  Contracts: {$stats['contracts']}\n";
echo "  Invoices : {$stats['invoices']} ({$stats['paid']} paid)\n";
echo "  Funded   : {$stats['funded']} families\n";
echo "Login password for all seeded parents: test1234\n";
echo "Remove again with: php seed_families.php --clean\n";
