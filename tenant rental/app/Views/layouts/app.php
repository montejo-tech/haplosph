<!doctype html>
<html lang="en">
<head>
    <?= \App\Core\View::capture('partials/head', ['title' => $title ?? app_name()]) ?>
</head>
<body class="app">
    <a class="skip-link" href="#main">Skip to main content</a>
    <div class="shell">
        <?= \App\Core\View::capture('partials/sidebar') ?>
        <div class="workspace">
            <?= \App\Core\View::capture('partials/header', ['title' => $title ?? '', 'breadcrumbs' => $breadcrumbs ?? []]) ?>
            <main id="main" class="content" tabindex="-1">
                <?= \App\Core\View::capture('partials/flash') ?>
                <?= $content ?>
            </main>
            <?= \App\Core\View::capture('partials/footer') ?>
        </div>
    </div>
    <script src="<?= e(asset('js/app.js')) ?>" defer></script>
</body>
</html>
