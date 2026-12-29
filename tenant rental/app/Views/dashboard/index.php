<section class="stat-grid" aria-label="Overview">
    <article class="card stat">
        <p class="stat-label">Organization</p>
        <p class="stat-value stat-text"><?= e($organization['name']) ?></p>
        <p class="muted"><?= e($organization['timezone']) ?> · <?= e($organization['currency']) ?></p>
    </article>
    <article class="card stat">
        <p class="stat-label">Active staff accounts</p>
        <p class="stat-value"><?= (int) $memberCount ?></p>
        <p class="muted">Linked to this organization</p>
    </article>
    <article class="card stat">
        <p class="stat-label">Roles defined</p>
        <p class="stat-value"><?= (int) $roleCount ?></p>
        <p class="muted">Used for access control</p>
    </article>
    <article class="card stat">
        <p class="stat-label">Your permissions</p>
        <p class="stat-value"><?= count($permissions) ?></p>
        <p class="muted">Granted by your roles</p>
    </article>
</section>

<section class="card" aria-labelledby="access-title">
    <h2 id="access-title">Your access</h2>
    <p><span class="muted">Roles:</span> <?= $roles !== [] ? e(implode(', ', $roles)) : '<span class="muted">None assigned</span>' ?></p>
    <?php if ($permissions !== []): ?>
        <ul class="chips" aria-label="Permissions">
            <?php foreach ($permissions as $key): ?>
                <li class="chip"><?= e($key) ?></li>
            <?php endforeach; ?>
        </ul>
    <?php else: ?>
        <p class="muted">Your account has no staff permissions. Ask an administrator to assign a role.</p>
    <?php endif; ?>
</section>

<section class="card card-note" aria-label="About this release">
    <p>Property, tenant, lease, billing and payment figures appear here once their modules are built in the later phases. No sample numbers are shown.</p>
</section>
