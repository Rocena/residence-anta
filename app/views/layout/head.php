<?php
// Thème : celui du compte, sinon celui choisi sur cet appareil, sinon celui de l'appareil.
$theme = theme();
?><!doctype html>
<html lang="<?= locale() ?>"<?= $theme !== 'auto' ? ' data-theme="' . $theme . '"' : '' ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> · ANTA immo</title>
<?php if ($theme === 'auto'): ?><meta name="theme-color" content="#183a86" media="(prefers-color-scheme: light)">
<meta name="theme-color" content="#121827" media="(prefers-color-scheme: dark)">
<?php else: ?><meta name="theme-color" content="<?= $theme === 'dark' ? '#121827' : '#183a86' ?>">
<?php endif ?>
<meta name="color-scheme" content="<?= $theme === 'auto' ? 'light dark' : $theme ?>">
<meta name="robots" content="noindex">
<link rel="icon" href="<?= asset('logo.svg') ?>" type="image/svg+xml">
<link rel="preload" href="/assets/fonts/geist-latin.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="<?= asset('app.css') ?>">
<script src="<?= asset('app.js') ?>" defer blocking="render"></script>
</head>
