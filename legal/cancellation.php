<?php
/**
 * legal/cancellation.php
 * -----------------------------------------------------------------------------
 * Cancellation Policy / Right of Withdrawal (Widerrufsrecht).
 * Opened in a new tab from the registration form. Localised via t().
 */
require __DIR__ . '/../includes/bootstrap.php';
$page_title = t('cancel_title');
require __DIR__ . '/../includes/header.php';
?>
<article class="card legal-doc">
    <h1><?= e(t('cancel_title')) ?></h1>

    <h2><?= e(t('cancel_1_h')) ?></h2>
    <p><?= e(t('cancel_1_p')) ?></p>

    <h2><?= e(t('cancel_2_h')) ?></h2>
    <p><?= e(t('cancel_2_p')) ?></p>

    <h2><?= e(t('cancel_3_h')) ?></h2>
    <p><?= e(t('cancel_3_p')) ?></p>

    <h2><?= e(t('cancel_4_h')) ?></h2>
    <p><?= e(t('cancel_4_p')) ?></p>

    <p class="muted"><a href="javascript:window.close()"><?= e(t('close_window')) ?></a></p>
</article>
<?php require __DIR__ . '/../includes/footer.php'; ?>
