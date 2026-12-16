<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="theme-color" content="#07070b">
<meta name="csrf" content="<?= csrf_token() ?>">
<title><?= e(($pageTitle ?? '') ? $pageTitle . ' · ' : '') ?>BABAYAGA E-GAMES</title>
<link rel="icon" href="<?= asset('img/emblem.png') ?>">
<link rel="stylesheet" href="<?= asset('vendor/bootstrap-icons/bootstrap-icons.min.css') ?>">
<link rel="stylesheet" href="<?= asset('css/app.css') ?>?v=1">
<script>window.BB_BASE = <?= json_encode(BASE_URL) ?>;</script>
</head>
