<?php
// Each item is shown only when the signed-in user holds its permission.
// Modules are added here as each phase is built.
$navigation = [
    'Overview' => [
        ['label' => 'Dashboard', 'href' => '/dashboard', 'permission' => 'dashboard.view', 'icon' => 'grid'],
    ],
];

$icons = [
    'grid' => '<rect x="3" y="3" width="7" height="9" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="16" width="7" height="5" rx="1"/>',
    'house' => '<path d="M3 10a2 2 0 0 1 .7-1.5l7-6a2 2 0 0 1 2.6 0l7 6A2 2 0 0 1 21 10v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><path d="M9 21v-7h6v7"/>',
];

$currentPath = rawurldecode((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH));
?>
<aside id="sidebar" class="sidebar" aria-label="Main navigation">
    <a class="brand" href="<?= e(url('/dashboard')) ?>">
        <span class="brand-mark" aria-hidden="true">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><?= $icons['house'] ?></svg>
        </span>
        <span class="brand-name"><?= e(app_name()) ?></span>
    </a>

    <nav>
        <?php foreach ($navigation as $section => $items): ?>
            <?php $visible = array_filter($items, static fn (array $item): bool => can($item['permission'])); ?>
            <?php if ($visible === []) { continue; } ?>
            <p class="nav-section"><?= e($section) ?></p>
            <ul class="nav-list">
                <?php foreach ($visible as $item): ?>
                    <?php
                    $href = url($item['href']);
                    $active = $currentPath === rawurldecode($href);
                    ?>
                    <li>
                        <a class="nav-link<?= $active ? ' is-active' : '' ?>" href="<?= e($href) ?>"<?= $active ? ' aria-current="page"' : '' ?> title="<?= e($item['label']) ?>">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><?= $icons[$item['icon']] ?></svg>
                            <span class="nav-label"><?= e($item['label']) ?></span>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endforeach; ?>
    </nav>
</aside>
