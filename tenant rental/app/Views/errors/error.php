<section class="error-card" aria-labelledby="error-title">
    <p class="error-code"><?= (int) $status ?></p>
    <h1 id="error-title"><?= e(match ((int) $status) {
        403 => 'Access denied',
        404 => 'Page not found',
        405 => 'Not allowed',
        419 => 'Form expired',
        429 => 'Too many requests',
        default => 'Something went wrong',
    }) ?></h1>
    <p class="muted"><?= e($message) ?></p>
    <a class="btn btn-primary" href="<?= e(url(auth_user() !== null ? '/dashboard' : '/login')) ?>">
        <?= auth_user() !== null ? 'Back to dashboard' : 'Go to sign in' ?>
    </a>
</section>
