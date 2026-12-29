<?php $brand = brand(); ?>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<meta name="robots" content="noindex, nofollow">
<title><?= e($title) ?> · <?= e(app_name()) ?></title>
<link rel="icon" href="data:,">
<link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
<style>html:not([data-theme="dark"]) { --brand: <?= e($brand['primary']) ?>; --accent: <?= e($brand['accent']) ?>; }</style>
<script src="<?= e(asset('js/theme.js')) ?>"></script>
