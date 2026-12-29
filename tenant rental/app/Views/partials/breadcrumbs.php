<?php if (!empty($items)): ?>
    <nav aria-label="Breadcrumb" class="breadcrumbs">
        <ol>
            <?php $last = count($items) - 1; ?>
            <?php foreach ($items as $index => [$label, $href]): ?>
                <li>
                    <?php if ($href !== null && $index < $last): ?>
                        <a href="<?= e(url($href)) ?>"><?= e($label) ?></a>
                    <?php else: ?>
                        <span aria-current="page"><?= e($label) ?></span>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ol>
    </nav>
<?php endif; ?>
