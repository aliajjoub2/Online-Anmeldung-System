<?php
/**
 * pricing.php
 * -----------------------------------------------------------------------------
 * Public price list (Preisübersicht). Renders the active pricing plans grouped
 * by class type, showing the per-session price (with any active offer struck
 * through), the resulting monthly total, the family bonus, the lesson length
 * and an optional social-assistance note. All data is admin-configurable.
 */
require __DIR__ . '/includes/bootstrap.php';

$plans = get_active_plans();

// Group the active plans by class type, preserving order.
$grouped = ['individual' => [], 'group' => []];
foreach ($plans as $plan) {
    $grouped[$plan['class_type']][] = $plan;
}

$discount   = sibling_discount_percent();
$discountStr = rtrim(rtrim(number_format($discount, 2, '.', ''), '0'), '.');
$minutes    = session_minutes();
$intro      = get_setting('price_intro');
$assistNote = get_setting('assistance_note');

$page_title = t('pricing_title');
require __DIR__ . '/includes/header.php';
?>

<section class="hero">
    <h1><?= e(t('pricing_title')) ?></h1>
    <?php if ($intro): ?><p class="lead"><?= e($intro) ?></p><?php endif; ?>
</section>

<?php foreach (['individual', 'group'] as $type): ?>
    <?php if (!$grouped[$type]) { continue; } ?>
    <section class="card">
        <h2><?= e(class_type_label($type)) ?></h2>
        <div class="price-cards">
            <?php foreach ($grouped[$type] as $plan): ?>
                <?php
                    $m   = plan_monthly($plan);
                    $eff = $m['session'];
                    $isMonthly = ((int) $plan['duration_months']) === 1;
                ?>
                <div class="price-card <?= $eff['is_offer'] ? 'has-offer' : '' ?>">
                    <div class="price-card-head">
                        <span class="tier"><?= e(duration_label((int) $plan['duration_months'])) ?></span>
                        <?php if ($eff['is_offer']): ?>
                            <span class="offer-badge"><?= e(t('offer_badge')) ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="price-line">
                        <?php if ($eff['is_offer']): ?>
                            <span class="price-old"><?= e(money((float) $eff['old'])) ?></span>
                        <?php endif; ?>
                        <span class="price-now"><?= e(money($eff['price'])) ?></span>
                        <span class="per">/ <?= e(t('per_session')) ?></span>
                    </div>
                    <div class="monthly-line">
                        <?= e(t('approx_monthly', ['amount' => money($m['monthly'])])) ?>
                        <span class="muted">(<?= (int) $plan['sessions_per_month'] ?> <?= e(t('sessions_per_month_label')) ?>)</span>
                    </div>
                    <div class="cancel-line muted">
                        <?= $isMonthly ? e(t('monthly_cancellable')) : e(duration_label((int) $plan['duration_months'])) ?>
                    </div>
                    <?php if ($eff['is_offer'] && $eff['offer_end']): ?>
                        <div class="offer-until"><?= e(t('offer_until', ['date' => $eff['offer_end']])) ?></div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
<?php endforeach; ?>

<section class="card highlight-card">
    <h2><?= e(t('family_bonus_title')) ?></h2>
    <p><?= e(t('family_bonus_text', ['percent' => $discountStr])) ?></p>
</section>

<section class="card">
    <p><strong><?= e(t('session_length_label')) ?></strong>
       <?= e(t('session_length_text', ['min' => $minutes])) ?></p>
    <?php if ($assistNote): ?>
        <p class="muted"><?= nl2br(e($assistNote)) ?></p>
    <?php else: ?>
        <p class="muted"><?= e(t('assistance_info')) ?></p>
    <?php endif; ?>
</section>

<div class="form-actions">
    <a class="btn btn-primary btn-lg" href="/index.php"><?= e(t('nav_register')) ?></a>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
