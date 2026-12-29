<!doctype html>
<html lang="en">
<head>
    <?= \App\Core\View::capture('partials/head', ['title' => $title ?? app_name()]) ?>
</head>
<body class="guest">
    <a class="skip-link" href="#main">Skip to main content</a>
    <main id="main" class="guest-main" tabindex="-1">
        <?= \App\Core\View::capture('partials/flash') ?>
        <?= $content ?>
    </main>
    <script src="<?= e(asset('js/app.js')) ?>" defer></script>
</body>
</html>
