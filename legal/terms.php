<?php
/**
 * legal/terms.php
 * -----------------------------------------------------------------------------
 * Terms & Conditions (AGB). Opened in a new tab from the registration form.
 * All text is localised via the translation layer.
 */
require __DIR__ . '/../includes/bootstrap.php';
$page_title = t('terms_title');
require __DIR__ . '/../includes/header.php';
?>
<article class="card legal-doc">
    <h1><?= e(t('terms_title')) ?></h1>

    <h2><?= e(t('terms_1_h')) ?></h2>
    <p><?= e(t('terms_1_p', ['app' => t('app_name')])) ?></p>

    <h2><?= e(t('terms_2_h')) ?></h2>
    <p><?= e(t('terms_2_p')) ?></p>

    <h2><?= e(t('terms_3_h')) ?></h2>
    <p><?= e(t('terms_3_p')) ?></p>

    <h2><?= e(t('terms_4_h')) ?></h2>
    <p><?= e(t('terms_4_p')) ?></p>

    <h2><?= e(t('terms_5_h')) ?></h2>
    <p><?= e(t('terms_5_p')) ?></p>

    <h2><?= e(t('terms_6_h')) ?></h2>
    <p><?= e(t('terms_6_p')) ?></p>

    <p class="muted"><a href="javascript:window.close()"><?= e(t('close_window')) ?></a></p>
</article>
<?php require __DIR__ . '/../includes/footer.php'; ?>
