<?php $user = auth_user(); $roles = current_role_names(); ?>
<header class="topbar">
    <button class="icon-btn" type="button" data-sidebar-toggle aria-controls="sidebar" aria-label="Show or hide the navigation">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
    </button>

    <div class="topbar-title">
        <?= \App\Core\View::capture('partials/breadcrumbs', ['items' => $breadcrumbs ?? []]) ?>
        <h1><?= e($title) ?></h1>
    </div>

    <div class="topbar-actions">
        <button class="icon-btn" type="button" data-theme-toggle aria-label="Switch between light and dark mode">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M12 3a7 7 0 0 0 9 9 9 9 0 1 1-9-9z"/></svg>
        </button>

        <?php if ($user !== null): ?>
            <div class="user-chip">
                <span class="avatar" aria-hidden="true"><?= e(initials($user['name'])) ?></span>
                <span class="user-meta">
                    <span class="user-name"><?= e($user['name']) ?></span>
                    <span class="user-role"><?= e(implode(', ', $roles)) ?></span>
                </span>
            </div>
            <form method="post" action="<?= e(url('/logout')) ?>" class="inline-form">
                <?= csrf_field() ?>
                <button class="btn btn-ghost" type="submit">Sign out</button>
            </form>
        <?php endif; ?>
    </div>
</header>
