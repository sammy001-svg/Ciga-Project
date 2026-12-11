<?php
/**
 * Shared dashboard chrome for the seller and admin areas.
 *
 * Before including this file a page sets:
 *   $dashTitle    heading shown in the top bar
 *   $dashSub      optional small line under the heading
 *   $dashArea     'seller' or 'admin'
 *   $dashNav      [ 'Group name' => [ [label, file, icon, badge|null], ... ], ... ]
 *                 A file is read inside the area's own folder; one written
 *                 with a leading slash is read from the site root, for a page
 *                 that lives outside the dashboard.
 *   $dashActions  optional HTML for the top-right corner
 */

require_once __DIR__ . '/auth.php';

$me       = current_user();
$dashArea = $dashArea ?? 'seller';
$current  = $dashCurrent ?? basename($_SERVER['SCRIPT_NAME'] ?? '');
$prefix   = $dashArea . '/';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title><?= e(($dashTitle ?? 'Dashboard') . ' — ' . SITE_SHORT) ?></title>
<link rel="icon" href="<?= e(asset('img/favicon-32.png')) ?>" sizes="32x32">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&family=Roboto:wght@300;400;500;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css">
<link rel="stylesheet" href="<?= e(asset('css/style.css')) ?>?v=1.1">
<link rel="stylesheet" href="<?= e(asset('css/dashboard.css')) ?>?v=1.0">
</head>
<body class="dash">

<div class="dash-layout">

  <!-- ----------------------------------------------------------- sidebar -->
  <aside class="dash-aside" id="dashAside">
    <div class="dash-brand">
      <img src="<?= e(asset('img/logo-main.png')) ?>" alt="<?= e(SITE_SHORT) ?>">
      <span>
        <small><?= $dashArea === 'admin' ? 'Administration' : 'Seller centre' ?></small>
      </span>
    </div>

    <nav class="dash-nav" aria-label="Dashboard menu">
      <?php foreach (($dashNav ?? []) as $group => $links): ?>
        <?php if (!is_numeric($group)): ?><h6><?= e($group) ?></h6><?php endif; ?>
        <?php foreach ($links as [$label, $file, $icon, $badge]): ?>
          <?php $href = $file[0] === '/' ? ltrim($file, '/') : $prefix . $file; ?>
          <a href="<?= e(url($href)) ?>"
             class="<?= $current === basename($file) ? 'active' : '' ?>">
            <i class="fa <?= e($icon) ?>"></i>
            <span><?= e($label) ?></span>
            <?php if ($badge): ?>
              <span class="pill"><?= e($badge) ?></span>
            <?php endif; ?>
          </a>
        <?php endforeach; ?>
      <?php endforeach; ?>

      <h6>Site</h6>
      <a href="<?= e(url('index.php')) ?>"><i class="fa fa-external-link"></i>
        <span>View the marketplace</span></a>
      <a href="<?= e(url('account.php')) ?>"><i class="fa fa-user-o"></i>
        <span>My account</span></a>
    </nav>

    <div class="dash-aside-foot">
      <strong style="color:#fff;display:block;font-size:.88rem"><?= e($me['name']) ?></strong>
      <span style="font-size:.76rem;opacity:.7"><?= e($me['email']) ?></span>
      <form method="post" action="<?= e(url('logout.php')) ?>" class="mt-1">
        <?= csrf_field() ?>
        <button type="submit" style="background:none;border:0;padding:0;cursor:pointer;
                color:var(--lime);font-size:.8rem;font-family:var(--text)">
          <i class="fa fa-sign-out"></i> Sign out
        </button>
      </form>
    </div>
  </aside>

  <div class="dash-aside-backdrop" id="dashBackdrop"></div>

  <!-- -------------------------------------------------------------- main -->
  <div class="dash-main">

    <header class="dash-top">
      <button class="icon-btn dash-burger" id="dashBurger" type="button" aria-label="Open the menu">
        <i class="fa fa-bars"></i>
      </button>

      <h1>
        <?= e($dashTitle ?? 'Dashboard') ?>
        <?php if (!empty($dashSub)): ?><span><?= e($dashSub) ?></span><?php endif; ?>
      </h1>

      <div class="dash-top-right">
        <?= $dashActions ?? '' ?>
        <span class="avatar" title="<?= e($me['name']) ?>">
          <?= e(strtoupper(mb_substr($me['name'], 0, 1))) ?>
        </span>
      </div>
    </header>

    <div class="dash-body">
      <?= flash_render() ?>
