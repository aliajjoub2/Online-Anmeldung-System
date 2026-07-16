<?php
/**
 * footer.php
 * -----------------------------------------------------------------------------
 * Shared bottom of every HTML page.
 */
?>
</main>
<footer class="site-footer">
    <div class="container">
        <p>&copy; <?= date('Y') ?> <?= e(site_name()) ?> — <?= e(t('footer_rights')) ?></p>
        <p class="muted"><?= e(t('footer_tagline')) ?></p>
    </div>
</footer>
</body>
</html>
