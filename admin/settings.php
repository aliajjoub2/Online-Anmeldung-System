<?php
/**
 * admin/settings.php
 * -----------------------------------------------------------------------------
 * Admin control panel for site configuration:
 *   1. General   — institute name + logo (upload / remove).
 *   2. Options   — family/sibling discount %, lesson length, notes.
 *   3. Pricing   — the plan matrix (class type x duration), per-session price,
 *                  sessions per month, and optional time-limited offers.
 *
 * Each section is its own POST form (hidden `form` field) protected by CSRF.
 * All writes use prepared statements; we redirect after POST (PRG pattern).
 */
require __DIR__ . '/../includes/bootstrap.php';
require_role('admin');

$pdo = db();

/** Parse a user-entered price ("30", "30.00", "30,00") to float or null. */
function parse_price(string $raw): ?float
{
    $raw = trim($raw);
    if ($raw === '') {
        return null;
    }
    $raw = str_replace(',', '.', preg_replace('/[^\d,.\-]/', '', $raw));
    return is_numeric($raw) ? round((float) $raw, 2) : null;
}

/** Normalise a date field: valid YYYY-MM-DD or null. */
function date_or_null(?string $raw): ?string
{
    $raw = trim((string) $raw);
    return $raw === '' ? null : valid_date($raw);
}

/* -------------------------------------------------------------------------- */
/* POST handling                                                              */
/* -------------------------------------------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['form'] ?? '';

    // ---- 1. General (name + logo) --------------------------------------
    if ($action === 'general') {
        set_setting('site_name', post_string('site_name'));

        if (!empty($_POST['remove_logo'])) {
            set_setting('logo_path', '');
        }
        if (isset($_FILES['logo']) && $_FILES['logo']['error'] === UPLOAD_ERR_OK) {
            $tmp  = $_FILES['logo']['tmp_name'];
            $size = (int) $_FILES['logo']['size'];

            // Detect type without the fileinfo extension.
            $ext  = null;
            $info = @getimagesize($tmp);
            if ($info !== false) {
                $ext = match ($info[2]) {
                    IMAGETYPE_PNG  => 'png',
                    IMAGETYPE_JPEG => 'jpg',
                    IMAGETYPE_WEBP => 'webp',
                    default        => null,
                };
            }
            if ($ext === null) {
                $head = (string) file_get_contents($tmp, false, null, 0, 1024);
                if (stripos($head, '<svg') !== false) {
                    $ext = 'svg';
                }
            }

            if ($size > 0 && $size <= 1048576 && $ext !== null) {
                $name = 'logo_' . time() . '.' . $ext;
                if (move_uploaded_file($tmp, __DIR__ . '/../assets/uploads/' . $name)) {
                    set_setting('logo_path', '/assets/uploads/' . $name);
                } else {
                    set_flash('error', t('set_logo_invalid'));
                }
            } else {
                set_flash('error', t('set_logo_invalid'));
            }
        }
        set_flash('success', t('set_general_saved'));
        redirect('/admin/settings.php');
    }

    // ---- 2. Options ----------------------------------------------------
    if ($action === 'options') {
        $disc = parse_price($_POST['sibling_discount_percent'] ?? '');
        set_setting('sibling_discount_percent', $disc !== null ? (string) $disc : '0');
        $min = (int) ($_POST['session_minutes'] ?? 45);
        set_setting('session_minutes', (string) max(1, $min));
        set_setting('assistance_note', trim((string) ($_POST['assistance_note'] ?? '')));
        set_setting('price_intro', trim((string) ($_POST['price_intro'] ?? '')));
        set_flash('success', t('set_options_saved'));
        redirect('/admin/settings.php');
    }

    // ---- 3a. Update existing plans -------------------------------------
    if ($action === 'plans') {
        $ids       = array_map('intval', (array) ($_POST['plan_ids'] ?? []));
        $activeIds = array_map('intval', (array) ($_POST['active'] ?? []));
        $stmt = $pdo->prepare(
            'UPDATE pricing_plans
             SET price_per_session = ?, sessions_per_month = ?, offer_price_per_session = ?,
                 offer_start = ?, offer_end = ?, is_active = ?
             WHERE id = ?'
        );
        foreach ($ids as $id) {
            $price = parse_price($_POST['price'][$id] ?? '');
            if ($price === null) {
                continue;
            }
            $sessions = max(1, (int) ($_POST['sessions'][$id] ?? 1));
            $stmt->execute([
                $price,
                $sessions,
                parse_price($_POST['offer'][$id] ?? ''),
                date_or_null($_POST['offer_start'][$id] ?? ''),
                date_or_null($_POST['offer_end'][$id] ?? ''),
                in_array($id, $activeIds, true) ? 1 : 0,
                $id,
            ]);
        }
        set_flash('success', t('set_plans_saved'));
        redirect('/admin/settings.php');
    }

    // ---- 3b. Add a plan ------------------------------------------------
    if ($action === 'add_plan') {
        $classType = ($_POST['class_type'] ?? '') === 'group' ? 'group' : 'individual';
        // Duration is entered as a value + unit (months or years) -> months.
        $durValue = (int) ($_POST['duration_value'] ?? 0);
        $unit     = ($_POST['duration_unit'] ?? 'month') === 'year' ? 'year' : 'month';
        $duration = $unit === 'year' ? $durValue * 12 : $durValue;

        $price      = parse_price($_POST['price_per_session'] ?? '');
        $sessions   = max(1, (int) ($_POST['sessions_per_month'] ?? 8));
        $offer      = parse_price($_POST['offer_price'] ?? '');
        $offerStart = date_or_null($_POST['offer_start'] ?? '');
        $offerEnd   = date_or_null($_POST['offer_end'] ?? '');

        if ($duration >= 1 && $duration <= 120 && $price !== null) {
            $max  = (int) $pdo->query('SELECT COALESCE(MAX(sort_order),0) FROM pricing_plans')->fetchColumn();
            $stmt = $pdo->prepare(
                'INSERT INTO pricing_plans
                    (class_type, duration_months, price_per_session, sessions_per_month,
                     offer_price_per_session, offer_start, offer_end, sort_order)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE price_per_session = VALUES(price_per_session),
                                         sessions_per_month = VALUES(sessions_per_month),
                                         offer_price_per_session = VALUES(offer_price_per_session),
                                         offer_start = VALUES(offer_start),
                                         offer_end = VALUES(offer_end),
                                         is_active = 1'
            );
            $stmt->execute([$classType, $duration, $price, $sessions, $offer, $offerStart, $offerEnd, $max + 1]);
            set_flash('success', t('set_plan_added'));
        } else {
            set_flash('error', t('set_duration_invalid'));
        }
        redirect('/admin/settings.php');
    }

    // ---- 3c. Delete a plan ---------------------------------------------
    if ($action === 'delete_plan') {
        $stmt = $pdo->prepare('DELETE FROM pricing_plans WHERE id = ?');
        $stmt->execute([(int) ($_POST['id'] ?? 0)]);
        set_flash('success', t('set_plan_deleted'));
        redirect('/admin/settings.php');
    }

    // ---- 4a. Update payment methods ------------------------------------
    if ($action === 'payments') {
        $ids       = array_map('intval', (array) ($_POST['pm_ids'] ?? []));
        $activeIds = array_map('intval', (array) ($_POST['pm_active'] ?? []));
        $stmt = $pdo->prepare(
            'UPDATE payment_methods SET label = ?, description = ?, is_active = ? WHERE id = ?'
        );
        foreach ($ids as $id) {
            $label = trim((string) ($_POST['pm_label'][$id] ?? ''));
            $desc  = trim((string) ($_POST['pm_desc'][$id] ?? ''));
            $stmt->execute([
                $label !== '' ? $label : null,
                $desc !== '' ? $desc : null,
                in_array($id, $activeIds, true) ? 1 : 0,
                $id,
            ]);
        }
        set_flash('success', t('set_payments_saved'));
        redirect('/admin/settings.php');
    }

    // ---- 4b. Add a payment method --------------------------------------
    if ($action === 'add_payment') {
        // Normalise the key to a safe slug (letters, digits, underscore).
        $key = strtolower(trim((string) ($_POST['method_key'] ?? '')));
        $key = preg_replace('/[^a-z0-9_]+/', '_', $key);
        $key = trim((string) $key, '_');
        $label = trim((string) ($_POST['label'] ?? ''));
        $desc  = trim((string) ($_POST['description'] ?? ''));

        if ($key !== '' && strlen($key) <= 32) {
            $max  = (int) $pdo->query('SELECT COALESCE(MAX(sort_order),0) FROM payment_methods')->fetchColumn();
            $stmt = $pdo->prepare(
                'INSERT INTO payment_methods (method_key, label, description, is_active, sort_order)
                 VALUES (?, ?, ?, 1, ?)
                 ON DUPLICATE KEY UPDATE label = VALUES(label), description = VALUES(description), is_active = 1'
            );
            $stmt->execute([$key, $label !== '' ? $label : null, $desc !== '' ? $desc : null, $max + 1]);
            set_flash('success', t('set_pm_added'));
        } else {
            set_flash('error', t('err_pm_key'));
        }
        redirect('/admin/settings.php');
    }

    // ---- 4c. Delete a payment method -----------------------------------
    if ($action === 'delete_payment') {
        $stmt = $pdo->prepare('DELETE FROM payment_methods WHERE id = ?');
        $stmt->execute([(int) ($_POST['id'] ?? 0)]);
        set_flash('success', t('set_pm_deleted'));
        redirect('/admin/settings.php');
    }

    redirect('/admin/settings.php');
}

/* -------------------------------------------------------------------------- */
/* Load current data for display                                              */
/* -------------------------------------------------------------------------- */
$allPlans   = get_all_plans();
$allMethods = get_all_payment_methods();
$logo       = logo_path();

$page_title = t('nav_settings');
require __DIR__ . '/../includes/header.php';
?>

<h1><?= e(t('nav_settings')) ?></h1>

<!-- ================= 1. General ================= -->
<section class="card">
    <h2><?= e(t('set_general')) ?></h2>
    <form method="post" action="/admin/settings.php" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <input type="hidden" name="form" value="general">
        <label><?= e(t('set_site_name')) ?>
            <input type="text" name="site_name" value="<?= e(get_setting('site_name', '')) ?>">
            <small><?= e(t('set_site_name_hint')) ?></small>
        </label>
        <div class="logo-row">
            <div class="logo-preview">
                <span class="dt"><?= e(t('set_logo_current')) ?></span>
                <?php if ($logo): ?>
                    <img src="<?= e($logo) ?>" alt="logo" class="logo-img">
                <?php else: ?>
                    <span class="muted"><?= e(t('set_logo_none')) ?></span>
                <?php endif; ?>
            </div>
            <div class="logo-controls">
                <label><?= e(t('set_logo')) ?>
                    <input type="file" name="logo" accept="image/png,image/jpeg,image/webp,image/svg+xml">
                    <small><?= e(t('set_logo_hint')) ?></small>
                </label>
                <?php if ($logo): ?>
                    <label class="checkbox">
                        <input type="checkbox" name="remove_logo" value="1">
                        <span><?= e(t('set_logo_remove')) ?></span>
                    </label>
                <?php endif; ?>
            </div>
        </div>
        <button type="submit" class="btn btn-primary"><?= e(t('btn_save')) ?></button>
    </form>
</section>

<!-- ================= 2. Options ================= -->
<section class="card">
    <h2><?= e(t('set_options')) ?></h2>
    <form method="post" action="/admin/settings.php">
        <?= csrf_field() ?>
        <input type="hidden" name="form" value="options">
        <div class="grid-2">
            <label><?= e(t('set_sibling_discount')) ?>
                <input type="text" name="sibling_discount_percent" value="<?= e((string) sibling_discount_percent()) ?>">
            </label>
            <label><?= e(t('set_session_minutes')) ?>
                <input type="number" name="session_minutes" min="1" value="<?= (int) session_minutes() ?>">
            </label>
            <label class="span-2"><?= e(t('set_price_intro')) ?>
                <input type="text" name="price_intro" value="<?= e(get_setting('price_intro', '')) ?>">
            </label>
            <label class="span-2"><?= e(t('set_assistance_note')) ?>
                <textarea name="assistance_note" rows="3"><?= e(get_setting('assistance_note', '')) ?></textarea>
            </label>
        </div>
        <button type="submit" class="btn btn-primary"><?= e(t('btn_save')) ?></button>
    </form>
</section>

<!-- ================= 3. Pricing matrix ================= -->
<section class="card">
    <h2><?= e(t('set_plans')) ?></h2>
    <form method="post" action="/admin/settings.php">
        <?= csrf_field() ?>
        <input type="hidden" name="form" value="plans">
        <div class="table-scroll">
        <table class="table plans-table">
            <thead>
                <tr>
                    <th><?= e(t('th_class_type')) ?></th>
                    <th><?= e(t('th_duration')) ?></th>
                    <th><?= e(t('set_price_per_session')) ?></th>
                    <th><?= e(t('set_sessions_per_month')) ?></th>
                    <th><?= e(t('set_offer_price')) ?></th>
                    <th><?= e(t('set_offer_start')) ?></th>
                    <th><?= e(t('set_offer_end')) ?></th>
                    <th><?= e(t('set_effective_now')) ?></th>
                    <th><?= e(t('set_active')) ?></th>
                    <th><?= e(t('th_action')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($allPlans as $p): ?>
                    <?php $m = plan_monthly($p); $eff = $m['session']; $id = (int) $p['id']; ?>
                    <tr>
                        <td><?= e(class_type_label($p['class_type'])) ?>
                            <input type="hidden" name="plan_ids[]" value="<?= $id ?>"></td>
                        <td><?= e(duration_label((int) $p['duration_months'])) ?></td>
                        <td><input class="sm-input" type="text" name="price[<?= $id ?>]" value="<?= e(number_format((float) $p['price_per_session'], 2, '.', '')) ?>"></td>
                        <td><input class="sm-input" type="number" min="1" name="sessions[<?= $id ?>]" value="<?= (int) $p['sessions_per_month'] ?>"></td>
                        <td><input class="sm-input" type="text" name="offer[<?= $id ?>]" value="<?= $p['offer_price_per_session'] !== null ? e(number_format((float) $p['offer_price_per_session'], 2, '.', '')) : '' ?>"></td>
                        <td><input type="date" name="offer_start[<?= $id ?>]" value="<?= e((string) ($p['offer_start'] ?? '')) ?>"></td>
                        <td><input type="date" name="offer_end[<?= $id ?>]" value="<?= e((string) ($p['offer_end'] ?? '')) ?>"></td>
                        <td>
                            <?php if ($eff['is_offer']): ?>
                                <span class="price-old"><?= e(money((float) $eff['old'])) ?></span>
                                <span class="price-now"><?= e(money($eff['price'])) ?></span>
                            <?php else: ?>
                                <?= e(money($eff['price'])) ?>
                            <?php endif; ?>
                            <span class="muted">→ <?= e(money($m['monthly'])) ?>/<?= e(t('per_month')) ?></span>
                        </td>
                        <td style="text-align:center"><input type="checkbox" name="active[]" value="<?= $id ?>" <?= $p['is_active'] ? 'checked' : '' ?>></td>
                        <td><button type="submit" form="delp-<?= $id ?>" class="btn btn-outline btn-sm"><?= e(t('remove')) ?></button></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <button type="submit" class="btn btn-primary"><?= e(t('btn_save')) ?></button>
    </form>

    <?php foreach ($allPlans as $p): ?>
        <form id="delp-<?= (int) $p['id'] ?>" method="post" action="/admin/settings.php"
              onsubmit="return confirm('<?= e(t('confirm_delete_plan')) ?>');" class="hidden-form">
            <?= csrf_field() ?>
            <input type="hidden" name="form" value="delete_plan">
            <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
        </form>
    <?php endforeach; ?>

    <h3><?= e(t('set_add_plan')) ?></h3>
    <form method="post" action="/admin/settings.php" class="add-plan-form">
        <?= csrf_field() ?>
        <input type="hidden" name="form" value="add_plan">
        <div class="grid-2">
            <label><?= e(t('th_class_type')) ?>
                <select name="class_type">
                    <option value="individual"><?= e(t('class_individual')) ?></option>
                    <option value="group"><?= e(t('class_group')) ?></option>
                </select>
            </label>
            <label><?= e(t('th_duration')) ?>
                <span class="input-row">
                    <input type="number" name="duration_value" min="1" max="120" value="1" required>
                    <select name="duration_unit">
                        <option value="month"><?= e(t('unit_month')) ?></option>
                        <option value="year"><?= e(t('unit_year')) ?></option>
                    </select>
                </span>
            </label>
            <label><?= e(t('set_price_per_session')) ?>
                <input type="text" name="price_per_session" placeholder="0.00" required>
            </label>
            <label><?= e(t('set_sessions_per_month')) ?>
                <input type="number" name="sessions_per_month" min="1" value="8">
            </label>
            <label><?= e(t('set_offer_price')) ?>
                <input type="text" name="offer_price" placeholder="0.00">
            </label>
            <label><?= e(t('set_offer_start')) ?>
                <input type="date" name="offer_start">
            </label>
            <label><?= e(t('set_offer_end')) ?>
                <input type="date" name="offer_end">
            </label>
        </div>
        <button type="submit" class="btn btn-outline"><?= e(t('set_add_plan')) ?></button>
    </form>
</section>

<!-- ================= 4. Payment methods ================= -->
<section class="card">
    <h2><?= e(t('set_payments')) ?></h2>
    <p class="muted"><?= e(t('set_payments_hint')) ?></p>
    <form method="post" action="/admin/settings.php">
        <?= csrf_field() ?>
        <input type="hidden" name="form" value="payments">
        <div class="table-scroll">
        <table class="table">
            <thead>
                <tr>
                    <th><?= e(t('set_pm_key')) ?></th>
                    <th><?= e(t('set_pm_label')) ?></th>
                    <th><?= e(t('set_pm_desc')) ?></th>
                    <th><?= e(t('set_active')) ?></th>
                    <th><?= e(t('th_action')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($allMethods as $pm): ?>
                    <?php $id = (int) $pm['id']; ?>
                    <tr>
                        <td><code><?= e($pm['method_key']) ?></code>
                            <input type="hidden" name="pm_ids[]" value="<?= $id ?>"></td>
                        <td><input type="text" name="pm_label[<?= $id ?>]" value="<?= e((string) ($pm['label'] ?? '')) ?>" placeholder="<?= e(pm_label($pm)) ?>"></td>
                        <td><input type="text" name="pm_desc[<?= $id ?>]" value="<?= e((string) ($pm['description'] ?? '')) ?>"></td>
                        <td style="text-align:center"><input type="checkbox" name="pm_active[]" value="<?= $id ?>" <?= $pm['is_active'] ? 'checked' : '' ?>></td>
                        <td><button type="submit" form="delpm-<?= $id ?>" class="btn btn-outline btn-sm"><?= e(t('remove')) ?></button></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <button type="submit" class="btn btn-primary"><?= e(t('btn_save')) ?></button>
    </form>

    <?php foreach ($allMethods as $pm): ?>
        <form id="delpm-<?= (int) $pm['id'] ?>" method="post" action="/admin/settings.php"
              onsubmit="return confirm('<?= e(t('confirm_delete_payment')) ?>');" class="hidden-form">
            <?= csrf_field() ?>
            <input type="hidden" name="form" value="delete_payment">
            <input type="hidden" name="id" value="<?= (int) $pm['id'] ?>">
        </form>
    <?php endforeach; ?>

    <h3><?= e(t('set_add_payment')) ?></h3>
    <form method="post" action="/admin/settings.php" class="add-plan-form">
        <?= csrf_field() ?>
        <input type="hidden" name="form" value="add_payment">
        <div class="grid-2">
            <label><?= e(t('set_pm_key')) ?>
                <input type="text" name="method_key" placeholder="z.B. cash / paypal" required>
                <small><?= e(t('set_pm_key_hint')) ?></small>
            </label>
            <label><?= e(t('set_pm_label')) ?>
                <input type="text" name="label" placeholder="<?= e(t('set_pm_label')) ?>">
            </label>
            <label class="span-2"><?= e(t('set_pm_desc')) ?>
                <input type="text" name="description">
            </label>
        </div>
        <button type="submit" class="btn btn-outline"><?= e(t('set_add_payment')) ?></button>
    </form>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
