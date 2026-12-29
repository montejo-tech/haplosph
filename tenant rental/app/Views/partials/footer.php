<footer class="footer">
    <span>&copy; <?= date('Y') ?> <?= e(app_name()) ?></span>
    <span>Version <?= e(\App\Core\Config::get('app.version', '')) ?></span>
</footer>
