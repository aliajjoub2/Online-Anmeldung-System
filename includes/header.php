<?php
/**
 * header.php
 * -----------------------------------------------------------------------------
 * Shared top of every HTML page: <head>, navigation bar, language switcher and
 * flash messages. The page defines $page_title (optional) before including it.
 *
 * The <html> lang/dir attributes are set from the active language so that RTL
 * languages (Arabic, Persian) and LTR languages (German, English, Russian)
 * both render correctly.
 */
$page_title  = $page_title ?? site_name();
$role        = current_role();
$activeLang  = current_lang();
$langs       = supported_languages();
$activeLabel = $langs[$activeLang]['label'] ?? $activeLang;
$logo        = logo_path();
?>
<!DOCTYPE html>
<html lang="<?= e($activeLang) ?>" dir="<?= e(lang_dir()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($page_title) ?> — <?= e(site_name()) ?></title>
    <link rel="stylesheet" href="/assets/css/style.css">
</head>
<body>
<header class="site-header">
    <div class="container header-inner">
        <a class="brand" href="/index.php">
            <?php if ($logo): ?>
                <img class="brand-logo" src="<?= e($logo) ?>" alt="<?= e(site_name()) ?>">
            <?php else: ?>
                <span class="brand-mark">✦</span>
            <?php endif; ?>
            <span class="brand-name"><?= e(site_name()) ?></span>
        </a>
        <nav class="main-nav">
            <?php if (!is_logged_in()): ?>
                <a href="/index.php"><?= e(t('nav_register')) ?></a>
                <a href="/pricing.php"><?= e(t('nav_pricing')) ?></a>
                <a href="/login.php" class="btn btn-outline"><?= e(t('nav_login')) ?></a>
            <?php elseif ($role === 'admin'): ?>
                <a href="/admin/dashboard.php"><?= e(t('nav_admin_dashboard')) ?></a>
                <a href="/admin/parents.php"><?= e(t('nav_parents')) ?></a>
                <a href="/admin/contracts.php"><?= e(t('nav_contracts')) ?></a>
                <a href="/admin/payments.php"><?= e(t('nav_payments')) ?></a>
                <a href="/admin/settings.php"><?= e(t('nav_settings')) ?></a>
                <a href="/logout.php" class="btn btn-outline"><?= e(t('nav_logout')) ?></a>
            <?php else: /* parent */ ?>
                <a href="/parent/dashboard.php"><?= e(t('nav_parent_home')) ?></a>
                <a href="/parent/contract.php"><?= e(t('nav_contract')) ?></a>
                <a href="/parent/billing.php"><?= e(t('nav_billing')) ?></a>
                <a href="/logout.php" class="btn btn-outline"><?= e(t('nav_logout')) ?></a>
            <?php endif; ?>

            <!-- Language switcher: a compact dropdown (native <details>, no JS). -->
            <details class="lang-dropdown">
                <summary aria-label="<?= e(t('language')) ?>">
                    <span class="globe">🌐</span>
                    <span class="lang-current"><?= e($activeLabel) ?></span>
                    <span class="caret">▾</span>
                </summary>
                <ul class="lang-menu">
                    <?php foreach ($langs as $code => $meta): ?>
                        <li>
                            <a href="?lang=<?= e($code) ?>"
                               class="lang-item <?= $code === $activeLang ? 'active' : '' ?>"
                               hreflang="<?= e($code) ?>"><?= e($meta['label']) ?></a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </details>
        </nav>
    </div>
</header>
<main class="container page">
    <?php foreach (get_flashes() as $flash): ?>
        <div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
    <?php endforeach; ?>
