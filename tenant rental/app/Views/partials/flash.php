<?php foreach (['success', 'info', 'warning', 'error'] as $type): ?>
    <?php $message = \App\Core\Session::pullFlash($type); ?>
    <?php if ($message !== null): ?>
        <div class="alert alert-<?= e($type) ?>" role="<?= $type === 'error' ? 'alert' : 'status' ?>">
            <span><?= e($message) ?></span>
            <button type="button" class="alert-close" data-dismiss aria-label="Dismiss this message">&times;</button>
        </div>
    <?php endif; ?>
<?php endforeach; ?>
