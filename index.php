<?php
/**
 * index.php
 * -----------------------------------------------------------------------------
 * Public registration & contract page.
 *
 * Sections:
 *   1. Parent information (incl. account password for later login)
 *   2. Children — one or more, each with its own pricing plan (class type +
 *      duration). A family/sibling discount applies automatically for 2+ kids.
 *   3. Payment method (bank transfer active; PayPal & card "coming soon")
 *   4. Social-assistance funding (optional)
 *   5. Legal & compliance (AGB + Widerruf checkboxes, disclaimer, signature)
 *
 * All prices are computed on the server (register_process.php) — the client
 * only sends the chosen plan id per child.
 */
require __DIR__ . '/includes/bootstrap.php';

if (is_logged_in()) {
    redirect(current_role() === 'admin' ? '/admin/dashboard.php' : '/parent/dashboard.php');
}

$old    = $_SESSION['old'] ?? [];
$errors = $_SESSION['errors'] ?? [];
unset($_SESSION['old'], $_SESSION['errors']);

function old(string $key, string $default = ''): string
{
    global $old;
    return e($old[$key] ?? $default);
}

$plans    = get_active_plans();
$discount = sibling_discount_percent();

/**
 * Render the plan radio cards for one child block.
 * $index may be a real number or the "__INDEX__" placeholder used by the
 * JavaScript template.
 */
function render_plan_options(array $plans, string $index): string
{
    $html = '';
    foreach ($plans as $plan) {
        $m   = plan_monthly($plan);
        $eff = $m['session'];
        $label = class_type_label($plan['class_type']) . ' — ' . duration_label((int) $plan['duration_months']);

        $price = '<span class="price">';
        if ($eff['is_offer']) {
            $price .= '<span class="price-old">' . e(money((float) $eff['old'])) . '</span>';
            $price .= '<span class="price-now">' . e(money($eff['price'])) . '</span>';
            $price .= '<span class="offer-badge">' . e(t('offer_badge')) . '</span>';
        } else {
            $price .= '<span class="price-now">' . e(money($eff['price'])) . '</span>';
        }
        $price .= '<span class="per">/ ' . e(t('per_session')) . '</span></span>';

        $monthly = '<span class="plan-monthly">' . e(t('approx_monthly', ['amount' => money($m['monthly'])])) . '</span>';

        $html .= '<label class="plan-card ' . ($eff['is_offer'] ? 'has-offer' : '') . '">'
            . '<input type="radio" name="plan_id[' . e($index) . ']" value="' . (int) $plan['id'] . '" required>'
            . '<span class="plan-title">' . e($label) . '</span>'
            . $price . $monthly
            . '</label>';
    }
    return $html;
}

$page_title = t('reg_page_title');
require __DIR__ . '/includes/header.php';
?>

<section class="hero">
    <h1><?= e(t('reg_hero_title')) ?></h1>
    <p class="lead"><?= e(t('reg_hero_lead')) ?></p>
    <p><a class="btn btn-outline" href="/pricing.php"><?= e(t('nav_pricing')) ?></a></p>
</section>

<?php if ($errors): ?>
    <div class="alert alert-error">
        <strong><?= e(t('reg_errors_title')) ?></strong>
        <ul>
            <?php foreach ($errors as $err): ?>
                <li><?= e($err) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<?php if (!$plans): ?>
    <div class="alert alert-error"><?= e(t('no_plans_available')) ?></div>
<?php else: ?>

<form id="registration-form" class="card form" action="/register_process.php" method="post" novalidate
      data-msg-pw="<?= e(t('err_password_match')) ?>" data-msg-sig="<?= e(t('err_signature')) ?>"
      data-child-label="<?= e(t('child_n', ['n' => '%N%'])) ?>">
    <input type="hidden" id="max-children" value="10">
    <?= csrf_field() ?>

    <!-- ================= 1. Parent information ================= -->
    <fieldset>
        <legend><?= e(t('sec_parent')) ?></legend>
        <div class="grid-2">
            <label><?= e(t('lbl_full_name')) ?> *
                <input type="text" name="parent_name" value="<?= old('parent_name') ?>" required>
            </label>
            <label><?= e(t('lbl_email')) ?> *
                <input type="email" name="email" value="<?= old('email') ?>" required>
            </label>
            <label><?= e(t('lbl_phone')) ?> *
                <input type="tel" name="phone" value="<?= old('phone') ?>" required>
            </label>
            <label><?= e(t('lbl_dob')) ?>
                <input type="date" name="parent_dob" value="<?= old('parent_dob') ?>">
            </label>
            <label class="span-2"><?= e(t('lbl_address')) ?> *
                <input type="text" name="address" value="<?= old('address') ?>" required>
            </label>
        </div>
        <div class="grid-2">
            <label><?= e(t('lbl_password')) ?> * <small><?= e(t('hint_password_login')) ?></small>
                <input type="password" name="password" minlength="6" required>
            </label>
            <label><?= e(t('lbl_password_confirm')) ?> *
                <input type="password" name="password_confirm" minlength="6" required>
            </label>
        </div>
    </fieldset>

    <!-- ================= 2. Children ================= -->
    <fieldset>
        <legend><?= e(t('sec_students')) ?></legend>
        <p class="sibling-note"><?= e(t('sibling_note', ['percent' => rtrim(rtrim(number_format($discount, 2, '.', ''), '0'), '.')])) ?></p>

        <div id="children" data-next-index="1">
            <!-- First child (index 0) -->
            <div class="child-block" data-index="0">
                <div class="child-head">
                    <h3 class="child-title"><?= e(t('child_n', ['n' => 1])) ?></h3>
                </div>
                <div class="grid-2">
                    <label><?= e(t('lbl_student_name')) ?> *
                        <input type="text" name="student_name[0]" required>
                    </label>
                    <label><?= e(t('lbl_student_dob')) ?> *
                        <input type="date" name="student_dob[0]" required>
                    </label>
                    <label class="span-2"><?= e(t('lbl_grade')) ?> *
                        <input type="text" name="grade[0]" placeholder="<?= e(t('ph_grade')) ?>" required>
                    </label>
                </div>
                <span class="field-label"><?= e(t('lbl_plan')) ?> *</span>
                <div class="plan-grid"><?= render_plan_options($plans, '0') ?></div>
            </div>
        </div>

        <button type="button" id="add-child" class="btn btn-outline">+ <?= e(t('add_child')) ?></button>
    </fieldset>

    <!-- Template used by JS to add more children -->
    <template id="child-template">
        <div class="child-block" data-index="__INDEX__">
            <div class="child-head">
                <h3 class="child-title"><?= e(t('child_n', ['n' => '__N__'])) ?></h3>
                <button type="button" class="btn btn-outline btn-sm remove-child"><?= e(t('remove_child')) ?></button>
            </div>
            <div class="grid-2">
                <label><?= e(t('lbl_student_name')) ?> *
                    <input type="text" name="student_name[__INDEX__]" required>
                </label>
                <label><?= e(t('lbl_student_dob')) ?> *
                    <input type="date" name="student_dob[__INDEX__]" required>
                </label>
                <label class="span-2"><?= e(t('lbl_grade')) ?> *
                    <input type="text" name="grade[__INDEX__]" placeholder="<?= e(t('ph_grade')) ?>" required>
                </label>
            </div>
            <span class="field-label"><?= e(t('lbl_plan')) ?> *</span>
            <div class="plan-grid"><?= render_plan_options($plans, '__INDEX__') ?></div>
        </div>
    </template>

    <!-- ================= 3. Payment method ================= -->
    <fieldset>
        <legend><?= e(t('sec_payment')) ?></legend>
        <div class="payment-methods">
            <label class="pay-option active">
                <input type="radio" name="payment_method" value="bank_transfer" checked>
                <span class="pay-title"><?= e(t('pay_bank_title')) ?></span>
                <span class="pay-desc"><?= e(t('pay_bank_desc')) ?></span>
            </label>
            <label class="pay-option disabled">
                <input type="radio" name="payment_method" value="paypal" disabled>
                <span class="pay-title"><?= e(t('pay_paypal_title')) ?> <span class="badge"><?= e(t('coming_soon')) ?></span></span>
                <span class="pay-desc"><?= e(t('pay_unavailable')) ?></span>
            </label>
            <label class="pay-option disabled">
                <input type="radio" name="payment_method" value="credit_card" disabled>
                <span class="pay-title"><?= e(t('pay_card_title')) ?> <span class="badge"><?= e(t('coming_soon')) ?></span></span>
                <span class="pay-desc"><?= e(t('pay_unavailable')) ?></span>
            </label>
        </div>
    </fieldset>

    <!-- ================= 4. Social-assistance funding (optional) ================= -->
    <fieldset>
        <legend><?= e(t('sec_assistance')) ?></legend>
        <p class="muted"><?= e(t('assistance_info')) ?></p>
        <label class="checkbox">
            <input type="checkbox" name="assistance" id="assistance" value="1" <?= old('assistance') ? 'checked' : '' ?>>
            <span><?= e(t('assistance_checkbox')) ?></span>
        </label>
        <label id="assistance-source-wrap">
            <?= e(t('assistance_source')) ?>
            <select name="assistance_source">
                <?php foreach (funding_sources() as $src): ?>
                    <option value="<?= e($src) ?>" <?= old('assistance_source') === $src ? 'selected' : '' ?>><?= e(t('funding_' . $src)) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
    </fieldset>

    <!-- ================= 5. Legal & compliance ================= -->
    <fieldset>
        <legend><?= e(t('sec_legal')) ?></legend>
        <div class="legal-disclaimer">
            <strong><?= e(t('legal_disclaimer_label')) ?></strong>
            <?= e(t('legal_disclaimer_text')) ?>
        </div>
        <label class="checkbox">
            <input type="checkbox" name="agree_terms" value="1" required>
            <span><?= e(t('agree_pre')) ?>
                <a href="/legal/terms.php" target="_blank" rel="noopener"><?= e(t('agree_terms_link')) ?></a>
                <?= e(t('agree_terms_post')) ?>
            </span>
        </label>
        <label class="checkbox">
            <input type="checkbox" name="agree_cancellation" value="1" required>
            <span><?= e(t('agree_pre')) ?>
                <a href="/legal/cancellation.php" target="_blank" rel="noopener"><?= e(t('agree_cancel_link')) ?></a>
                <?= e(t('agree_cancel_post')) ?>
            </span>
        </label>

        <div class="signature-block">
            <span class="field-label"><?= e(t('signature_label')) ?> * <small><?= e(t('signature_hint')) ?></small></span>
            <canvas id="signature-pad" width="600" height="200"></canvas>
            <div class="signature-actions">
                <button type="button" id="clear-signature" class="btn btn-outline btn-sm"><?= e(t('btn_clear_signature')) ?></button>
            </div>
            <input type="hidden" name="signature_data" id="signature-data">
        </div>
    </fieldset>

    <div class="form-actions">
        <button type="submit" class="btn btn-primary btn-lg"><?= e(t('btn_submit_contract')) ?></button>
        <p class="muted"><?= e(t('have_account')) ?> <a href="/login.php"><?= e(t('login_here')) ?></a></p>
    </div>
</form>

<?php endif; ?>

<script src="/assets/js/signature.js"></script>
<script src="/assets/js/registration.js"></script>

<?php require __DIR__ . '/includes/footer.php'; ?>
