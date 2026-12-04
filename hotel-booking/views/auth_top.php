<?php
/**
 * Shared split-card layout for guest sign in / create account.
 * Expects: $authTitle (page title), $authHeading, $authSub (optional).
 * Optional: $authPanelTitle, $authPanelText (left photo panel copy), $authFooter (small line at the bottom of the form side).
 */
$authPanelTitle = $authPanelTitle ?? 'Your lakeside stays, all in one place.';
$authPanelText = $authPanelText ?? 'Pre-fill your guest details, check verification status, or adjust dates online before check-in.';
?><!doctype html>
<html lang="en" data-theme="light" data-bs-theme="light"><head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#fbf9f5">
  <title><?= e($authTitle) ?> | <?= e(APP_NAME) ?></title>
  <link rel="icon" type="image/png" href="<?= asset('img/favicon.png') ?>">
  <link href="https://fonts.googleapis.com/css2?family=Geologica:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=block" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="<?= asset('css/app.css') ?>" rel="stylesheet">
</head>
<body class="guest-auth">
<main class="ga-card" id="content">

  <aside class="ga-side">
    <img class="ga-photo" src="<?= asset('img/hero-sunset.jpg') ?>" alt="Sunset over the lake at Doña Conchita Hotel">
    <div class="ga-shade"></div>
    <a class="ga-brand" href="<?= url('index.php') ?>" aria-label="Back to the home page">
      <img src="<?= asset('img/logo-160.png') ?>" width="44" height="44" alt="Doña Conchita Hotel crest">
      <span><strong>Doña Conchita</strong><small>Hotel &amp; Restaurant</small></span>
    </a>
    <div class="ga-pitch">
      <h2><?= e($authPanelTitle) ?></h2>
      <p><?= e($authPanelText) ?></p>
    </div>
  </aside>

  <section class="ga-main">
    <div class="ga-top">
      <a class="ga-link-muted" href="<?= url('index.php') ?>"><span class="material-symbols-outlined" aria-hidden="true">arrow_back</span><span>Back to home</span></a>
      <a class="ga-link" href="<?= url('admin/login.php') ?>">Staff portal</a>
    </div>

    <div class="ga-body">
      <div class="ga-head">
        <h1><?= e($authHeading) ?></h1>
        <?php if (!empty($authSub)): ?><p><?= e($authSub) ?></p><?php endif; ?>
      </div>
      <?= flash_render() ?>
