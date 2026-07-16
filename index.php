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

        // data-monthly / data-plan-label feed the live price summary (JS).
        $html .= '<label class="plan-card ' . ($eff['is_offer'] ? 'has-offer' : '') . '">'
            . '<input type="radio" name="plan_id[' . e($index) . ']" value="' . (int) $plan['id'] . '" required'
            . ' data-monthly="' . e(number_format((float) $m['monthly'], 2, '.', '')) . '"'
            . ' data-plan-label="' . e($label) . '">'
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

<ol class="wizard-progress" id="wizard-progress">
    <li data-step="1" class="active"><span class="wp-num">1</span><span class="wp-label"><?= e(t('step_parent')) ?></span></li>
    <li data-step="2"><span class="wp-num">2</span><span class="wp-label"><?= e(t('step_children')) ?></span></li>
    <li data-step="3"><span class="wp-num">3</span><span class="wp-label"><?= e(t('step_payment')) ?></span></li>
    <li data-step="4"><span class="wp-num">4</span><span class="wp-label"><?= e(t('step_legal')) ?></span></li>
</ol>

<form id="registration-form" class="card form wizard" action="/register_process.php" method="post" novalidate
      data-msg-pw="<?= e(t('err_password_match')) ?>" data-msg-sig="<?= e(t('err_signature')) ?>"
      data-msg-required="<?= e(t('msg_required')) ?>" data-msg-invalid="<?= e(t('msg_invalid')) ?>"
      data-msg-plan="<?= e(t('msg_choose_plan')) ?>"
      data-child-label="<?= e(t('child_n', ['n' => '%N%'])) ?>"
      data-discount="<?= e(number_format($discount, 2, '.', '')) ?>"
      data-currency="<?= e(CURRENCY) ?>"
      data-ps-child="<?= e(t('child_n', ['n' => '%N%'])) ?>"
      data-ps-discount="<?= e(t('ps_discount')) ?>"
      data-ps-total="<?= e(t('ps_total')) ?>"
      data-ps-none="<?= e(t('ps_none')) ?>">
    <input type="hidden" id="max-children" value="10">
    <?= csrf_field() ?>

    <div class="wizard-step active" data-step="1">
    <!-- ================= 1. Parent information ================= -->
    <fieldset>
        <legend><?= e(t('sec_parent')) ?></legend>
        <div class="grid-2">
            <label><?= e(t('lbl_first_name')) ?> *
                <input type="text" name="parent_first_name" value="<?= old('parent_first_name') ?>" required>
            </label>
            <label><?= e(t('lbl_last_name')) ?> *
                <input type="text" name="parent_last_name" value="<?= old('parent_last_name') ?>" required>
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
    </div><!-- /step 1 -->

    <div class="wizard-step" data-step="2">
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
                    <label><?= e(t('lbl_first_name')) ?> *
                        <input type="text" name="student_first[0]" required>
                    </label>
                    <label><?= e(t('lbl_last_name')) ?> *
                        <input type="text" name="student_last[0]" required>
                    </label>
                    <label><?= e(t('lbl_student_dob')) ?> *
                        <input type="date" name="student_dob[0]" required>
                    </label>
                    <label><?= e(t('lbl_grade')) ?> *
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
                <label><?= e(t('lbl_first_name')) ?> *
                    <input type="text" name="student_first[__INDEX__]" required>
                </label>
                <label><?= e(t('lbl_last_name')) ?> *
                    <input type="text" name="student_last[__INDEX__]" required>
                </label>
                <label><?= e(t('lbl_student_dob')) ?> *
                    <input type="date" name="student_dob[__INDEX__]" required>
                </label>
                <label><?= e(t('lbl_grade')) ?> *
                    <input type="text" name="grade[__INDEX__]" placeholder="<?= e(t('ph_grade')) ?>" required>
                </label>
            </div>
            <span class="field-label"><?= e(t('lbl_plan')) ?> *</span>
            <div class="plan-grid"><?= render_plan_options($plans, '__INDEX__') ?></div>
        </div>
    </template>

    <!-- Live cost summary (updated by JS as plans are selected) -->
    <div class="price-summary" data-summary>
        <h3 class="ps-title"><?= e(t('ps_title')) ?></h3>
        <ul class="ps-lines"></ul>
        <div class="ps-discount" hidden></div>
        <div class="ps-total"></div>
        <p class="ps-note muted"><?= e(t('ps_note')) ?></p>
    </div>
    </div><!-- /step 2 -->

    <div class="wizard-step" data-step="3">
    <!-- ================= 3. Payment method ================= -->
    <?php $payMethods = get_active_payment_methods(); ?>
    <fieldset>
        <legend><?= e(t('sec_payment')) ?></legend>
        <?php if (count($payMethods) <= 1): ?>
            <?php $only = $payMethods[0] ?? ['method_key' => 'bank_transfer', 'label' => null, 'description' => null]; ?>
            <p class="pay-single">
                <?= e(t('pay_via')) ?> <strong><?= e(pm_label($only)) ?></strong><?php if (pm_desc($only) !== ''): ?> — <span class="muted"><?= e(pm_desc($only)) ?></span><?php endif; ?>
            </p>
            <input type="hidden" name="payment_method" value="<?= e($only['method_key']) ?>">
        <?php else: ?>
            <div class="payment-methods">
                <?php foreach ($payMethods as $i => $pm): ?>
                    <label class="pay-option<?= $i === 0 ? ' active' : '' ?>">
                        <input type="radio" name="payment_method" value="<?= e($pm['method_key']) ?>" <?= $i === 0 ? 'checked' : '' ?> required>
                        <span class="pay-title"><?= e(pm_label($pm)) ?></span>
                        <?php if (pm_desc($pm) !== ''): ?><span class="pay-desc"><?= e(pm_desc($pm)) ?></span><?php endif; ?>
                    </label>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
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
    </div><!-- /step 3 -->

    <div class="wizard-step" data-step="4">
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

    <!-- Cost recap on the final step (same JS-driven summary) -->
    <div class="price-summary" data-summary>
        <h3 class="ps-title"><?= e(t('ps_title')) ?></h3>
        <ul class="ps-lines"></ul>
        <div class="ps-discount" hidden></div>
        <div class="ps-total"></div>
        <p class="ps-note muted"><?= e(t('ps_note')) ?></p>
    </div>
    </div><!-- /step 4 -->

    <div class="wizard-nav">
        <button type="button" class="btn btn-outline" id="wizard-back" hidden><?= e(t('wizard_back')) ?></button>
        <span class="wizard-count" id="wizard-count"></span>
        <button type="button" class="btn btn-primary" id="wizard-next"><?= e(t('wizard_next')) ?></button>
        <button type="submit" class="btn btn-primary btn-lg" id="wizard-submit" hidden><?= e(t('btn_submit_contract')) ?></button>
    </div>
    <p class="muted form-login-hint"><?= e(t('have_account')) ?> <a href="/login.php"><?= e(t('login_here')) ?></a></p>
</form>

<?php endif; ?>

<script src="/assets/js/signature.js"></script>
<script src="/assets/js/registration.js"></script>

<?php require __DIR__ . '/includes/footer.php'; ?>
