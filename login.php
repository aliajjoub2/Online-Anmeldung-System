<?php
/**
 * login.php
 * -----------------------------------------------------------------------------
 * Shared login page for BOTH admins and parents. On POST it verifies the
 * credentials with password_verify() and routes the user to the dashboard
 * matching their role.
 */
require __DIR__ . '/includes/bootstrap.php';

if (is_logged_in()) {
    redirect(current_role() === 'admin' ? '/admin/dashboard.php' : '/parent/dashboard.php');
}

$error = '';
$emailValue = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $emailValue = $_POST['email'] ?? '';
    $email = valid_email($emailValue);
    $password = (string) ($_POST['password'] ?? '');

    if ($email === null || $password === '') {
        $error = t('login_err_input');
    } else {
        // Look the user up and verify the hashed password.
        $stmt = db()->prepare('SELECT id, role, password_hash FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password_hash'])) {
            login_user((int) $user['id'], $user['role']);
            redirect($user['role'] === 'admin' ? '/admin/dashboard.php' : '/parent/dashboard.php');
        }
        // Generic message: never reveal whether the email or password was wrong.
        $error = t('login_err_bad');
    }
}

$page_title = t('login_title');
require __DIR__ . '/includes/header.php';
?>

<section class="auth-wrap">
    <form class="card form auth-card" method="post" action="/login.php" novalidate>
        <?= csrf_field() ?>
        <h1><?= e(t('login_title')) ?></h1>

        <?php if ($error): ?>
            <div class="alert alert-error"><?= e($error) ?></div>
        <?php endif; ?>

        <label><?= e(t('lbl_email')) ?>
            <input type="email" name="email" value="<?= e($emailValue) ?>" required autofocus>
        </label>
        <label><?= e(t('lbl_password')) ?>
            <input type="password" name="password" required>
        </label>

        <button type="submit" class="btn btn-primary btn-lg"><?= e(t('btn_login')) ?></button>
        <p class="muted"><?= e(t('no_account')) ?> <a href="/index.php"><?= e(t('register_now')) ?></a></p>
    </form>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
