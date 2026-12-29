<section class="auth-card" aria-labelledby="signin-title">
    <div class="auth-brand">
        <span class="brand-mark" aria-hidden="true">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 10a2 2 0 0 1 .7-1.5l7-6a2 2 0 0 1 2.6 0l7 6A2 2 0 0 1 21 10v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><path d="M9 21v-7h6v7"/></svg>
        </span>
        <span><?= e(app_name()) ?></span>
    </div>

    <h1 id="signin-title">Sign in</h1>
    <p class="muted">Use your staff account to continue.</p>

    <?php if (!empty($error)): ?>
        <div class="alert alert-error" role="alert"><span><?= e($error) ?></span></div>
    <?php endif; ?>

    <form method="post" action="<?= e(url('/login')) ?>" class="form-stack">
        <?= csrf_field() ?>

        <div class="field">
            <label for="email">Email</label>
            <input id="email" name="email" type="email" value="<?= e($oldEmail ?? '') ?>" autocomplete="username" required maxlength="190" spellcheck="false">
        </div>

        <div class="field">
            <label for="password">Password</label>
            <div class="password-wrap">
                <input id="password" name="password" type="password" autocomplete="current-password" required maxlength="200">
                <button type="button" class="link-btn" data-toggle-password="password" aria-pressed="false">Show</button>
            </div>
        </div>

        <button class="btn btn-primary btn-block" type="submit">Sign in</button>
    </form>

    <p class="muted small">Forgot your password? Ask an administrator to reset it.</p>
</section>
