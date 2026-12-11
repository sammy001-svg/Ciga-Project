<?php
/**
 * Public site header: top bar, logo, main navigation, cart and account menu.
 *
 * A page sets $pageTitle, $metaDesc, $bodyClass and (optionally) $crumbs
 * before including this file.
 */

require_once __DIR__ . '/partials.php';

$me      = current_user();
$cartQty = cart_count();

/*
 * The navigation keeps its lists under its own names. A page has usually
 * already loaded the same records in full, and overwriting those with these
 * two-column copies would strip the columns the page is about to print.
 */
$navServices   = all("SELECT slug,title FROM pages WHERE kind='service' AND status='active' ORDER BY sort,id");
$navCats       = $cats ?? active_categories();
$navProperties = nav_properties();

$pageTitle = $pageTitle ?? SITE_NAME;
$metaDesc  = $metaDesc  ?? setting('site_intro', '');
$bodyClass = $bodyClass ?? '';

/*
 * Search-engine and social-sharing details. A page may set:
 *   $canonical  the single correct address for this page
 *   $ogImage    an uploaded picture to show when the page is shared
 *   $noIndex    true on anything private, so it stays out of search results
 *   $jsonLd     an array of structured data describing the page
 */
$canonical = $canonical ?? current_url(true);
$ogImage   = $ogImage   ?? asset('img/logo-main.png');
$noIndex   = $noIndex   ?? false;
$jsonLd    = $jsonLd    ?? null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle) ?></title>
<meta name="description" content="<?= e(excerpt($metaDesc, 165)) ?>">
<link rel="canonical" href="<?= e($canonical) ?>">
<?php if ($noIndex): ?>
<meta name="robots" content="noindex,nofollow">
<?php endif; ?>

<meta property="og:title" content="<?= e($pageTitle) ?>">
<meta property="og:description" content="<?= e(excerpt($metaDesc, 165)) ?>">
<meta property="og:type" content="<?= e($ogType ?? 'website') ?>">
<meta property="og:image" content="<?= e($ogImage) ?>">
<meta property="og:url" content="<?= e($canonical) ?>">
<meta property="og:site_name" content="<?= e(SITE_NAME) ?>">
<meta property="og:locale" content="en_LR">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="<?= e($pageTitle) ?>">
<meta name="twitter:description" content="<?= e(excerpt($metaDesc, 165)) ?>">
<meta name="twitter:image" content="<?= e($ogImage) ?>">
<meta name="theme-color" content="#09a223">

<?php if ($jsonLd): ?>
<script type="application/ld+json">
<?= json_encode($jsonLd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) ?>
</script>
<?php endif; ?>
<link rel="icon" href="<?= e(asset('img/favicon-32.png')) ?>" sizes="32x32">
<link rel="apple-touch-icon" href="<?= e(asset('img/icon-192.png')) ?>">

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&family=Roboto:wght@300;400;500;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css">
<link rel="stylesheet" href="<?= e(asset('css/style.css')) ?>?v=1.4">
</head>
<body class="<?= e($bodyClass) ?>">

<!-- Lets a keyboard or screen-reader user jump past the menus. -->
<a class="skip-link" href="#main">Skip to the main content</a>

<!-- ------------------------------------------------------------ top bar -->
<div class="topbar">
  <div class="wrap topbar-inner">
    <ul class="topbar-list">
      <li><i class="fa fa-phone"></i>
        <a href="tel:<?= e(preg_replace('/\s+/', '', setting('phone', ''))) ?>">
          Call us: <?= e(setting('phone', '')) ?></a>
        <span class="muted">(Mon&nbsp;-&nbsp;Sat)</span>
      </li>
      <li><i class="fa fa-envelope-o"></i>
        <a href="mailto:<?= e(setting('email', '')) ?>"><?= e(setting('email', '')) ?></a>
      </li>
      <li><i class="fa fa-map-marker"></i><?= e(address_short()) ?></li>
    </ul>
    <div class="topbar-social">
      <?php foreach (social_links() as $s): ?>
        <a href="<?= e($s['url']) ?>" target="_blank" rel="noopener noreferrer"
           aria-label="<?= e($s['label']) ?>"><?= $s['icon'] ?></a>
      <?php endforeach; ?>
      <?php if (!$me): ?>
        <a href="<?= e(url('become-seller.php')) ?>"><i class="fa fa-shopping-bag"></i> Sell with us</a>
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- ------------------------------------------------------------- header -->
<header class="site-header" id="siteHeader">
  <div class="wrap header-inner">

    <a class="brand" href="<?= e(url('index.php')) ?>" aria-label="<?= e(SITE_NAME) ?> home">
      <img src="<?= e(asset('img/logo-main.png')) ?>" alt="<?= e(SITE_NAME) ?>">
    </a>

    <nav class="nav" aria-label="Main menu">
      <ul>
        <li><a class="<?= trim(nav_active('index.php')) ?>" href="<?= e(url('index.php')) ?>">Home</a></li>
        <li>
          <a class="<?= trim(nav_active('about.php') . nav_active('team.php')) ?>" href="<?= e(url('about.php')) ?>">
            About Us <i class="fa fa-angle-down caret"></i>
          </a>
          <ul>
            <li><a href="<?= e(url('about.php')) ?>">Who we are</a></li>
            <li><a href="<?= e(url('team.php')) ?>">Board &amp; Staff</a></li>
          </ul>
        </li>

        <li>
          <a href="<?= e(url('marketplace.php')) ?>" class="<?= trim(nav_active('marketplace.php')) ?>">
            Marketplace <i class="fa fa-angle-down caret"></i>
          </a>
          <ul>
            <li><a href="<?= e(url('marketplace.php')) ?>">All products</a></li>
            <?php foreach (array_slice($navCats, 0, 8) as $c): ?>
              <li><a href="<?= e(url('marketplace.php?category=' . urlencode($c['slug']))) ?>">
                <?= e($c['name']) ?></a></li>
            <?php endforeach; ?>
            <li><a href="<?= e(url('sellers.php')) ?>"><strong>Browse sellers</strong></a></li>
            <?php if (subs_enabled()): ?>
              <li><a href="<?= e(url('pricing.php')) ?>">Seller packages &amp; pricing</a></li>
            <?php endif; ?>
          </ul>
        </li>

        <li>
          <a href="<?= e(url('properties.php')) ?>" class="<?= trim(nav_active('properties.php')) ?>">
            Real Estate <i class="fa fa-angle-down caret"></i>
          </a>
          <ul>
            <li><a href="<?= e(url('properties.php')) ?>">All listings</a></li>
            <li><a href="<?= e(url('properties.php?type=sale')) ?>">For sale</a></li>
            <li><a href="<?= e(url('properties.php?type=rent')) ?>">To let</a></li>
            <?php if ($navProperties): ?>
              <li class="menu-sep"></li>
              <?php foreach ($navProperties as $pr): ?>
                <li><a href="<?= e(url('property.php?slug=' . urlencode($pr['slug']))) ?>">
                  <?= e($pr['title']) ?></a></li>
              <?php endforeach; ?>
            <?php endif; ?>
          </ul>
        </li>

        <li>
          <a href="#" onclick="return false">Services <i class="fa fa-angle-down caret"></i></a>
          <ul>
            <?php foreach ($navServices as $s): ?>
              <li><a href="<?= e(url('service.php?slug=' . urlencode($s['slug']))) ?>">
                <?= e($s['title']) ?></a></li>
            <?php endforeach; ?>
          </ul>
        </li>

        <li><a class="<?= trim(nav_active('contact.php')) ?>" href="<?= e(url('contact.php')) ?>">Contact</a></li>
      </ul>
    </nav>

    <div class="header-actions">

      <a class="icon-btn" href="<?= e(url('marketplace.php')) ?>" aria-label="Search the marketplace">
        <i class="fa fa-search"></i>
      </a>

      <a class="icon-btn" href="<?= e(url('cart.php')) ?>" aria-label="Your cart">
        <i class="fa fa-shopping-cart"></i>
        <?php /* role=status so a screen reader announces the new total after an add. */ ?>
        <span class="cart-count<?= $cartQty > 0 ? '' : ' hide' ?>" id="cartCount"
              role="status" aria-live="polite"><?= (int) $cartQty ?></span>
      </a>

      <?php if ($me): ?>
        <div class="user-menu" id="userMenu">
          <button class="user-menu-toggle" type="button" aria-expanded="false">
            <span class="avatar"><?= e(strtoupper(mb_substr($me['name'], 0, 1))) ?></span>
            <span><?= e(explode(' ', $me['name'])[0]) ?></span>
            <i class="fa fa-angle-down caret"></i>
          </button>
          <ul class="user-menu-drop">
            <li class="user-menu-head">
              <strong><?= e($me['name']) ?></strong>
              <span><?= e(ucfirst($me['role'])) ?> account</span>
            </li>
            <?php if ($me['role'] === 'admin'): ?>
              <li><a href="<?= e(url('admin/index.php')) ?>"><i class="fa fa-tachometer"></i> Admin dashboard</a></li>
            <?php endif; ?>
            <?php if ($me['role'] === 'seller'): ?>
              <li><a href="<?= e(url('seller/index.php')) ?>"><i class="fa fa-dashboard"></i> Seller dashboard</a></li>
              <li><a href="<?= e(url('seller/product-form.php')) ?>"><i class="fa fa-plus-circle"></i> Post a product</a></li>
            <?php endif; ?>
            <li><a href="<?= e(url('account.php')) ?>"><i class="fa fa-user-o"></i> My account</a></li>
            <li><a href="<?= e(url('my-orders.php')) ?>"><i class="fa fa-file-text-o"></i> My orders</a></li>
            <?php if ($me['role'] === 'buyer'): ?>
              <li><a href="<?= e(url('become-seller.php')) ?>"><i class="fa fa-shopping-bag"></i> Start selling</a></li>
            <?php endif; ?>
            <li class="divider"></li>
            <li>
              <form method="post" action="<?= e(url('logout.php')) ?>">
                <?= csrf_field() ?>
                <button type="submit"><i class="fa fa-sign-out"></i> Sign out</button>
              </form>
            </li>
          </ul>
        </div>
      <?php else: ?>
        <a class="btn btn-sm" href="<?= e(url('login.php')) ?>" aria-label="Sign in">
          <i class="fa fa-user-o"></i> <span class="nowrap">Sign in</span>
        </a>
      <?php endif; ?>

      <button class="icon-btn nav-toggle" id="navToggle" type="button" aria-label="Open the menu">
        <i class="fa fa-bars"></i>
      </button>
    </div>
  </div>
</header>

<!-- ------------------------------------------------------- mobile drawer -->
<div class="nav-backdrop" id="navBackdrop"></div>
<nav class="mobile-nav" id="mobileNav" aria-label="Mobile menu">
  <div class="mobile-nav-head">
    <img src="<?= e(asset('img/logo-main.png')) ?>" alt="<?= e(SITE_SHORT) ?>" style="max-height:38px">
    <button class="icon-btn" id="navClose" type="button" aria-label="Close the menu">
      <i class="fa fa-times"></i>
    </button>
  </div>
  <ul>
    <li><a href="<?= e(url('index.php')) ?>">Home</a></li>
    <li>
      <button class="sub-toggle" type="button">About Us <i class="fa fa-angle-down"></i></button>
      <ul>
        <li><a href="<?= e(url('about.php')) ?>">Who we are</a></li>
        <li><a href="<?= e(url('team.php')) ?>">Board &amp; Staff</a></li>
      </ul>
    </li>
    <li>
      <button class="sub-toggle" type="button">Marketplace <i class="fa fa-angle-down"></i></button>
      <ul>
        <li><a href="<?= e(url('marketplace.php')) ?>">All products</a></li>
        <?php foreach ($navCats as $c): ?>
          <li><a href="<?= e(url('marketplace.php?category=' . urlencode($c['slug']))) ?>"><?= e($c['name']) ?></a></li>
        <?php endforeach; ?>
        <li><a href="<?= e(url('sellers.php')) ?>">Browse sellers</a></li>
      </ul>
    </li>
    <li>
      <button class="sub-toggle" type="button">Real Estate <i class="fa fa-angle-down"></i></button>
      <ul>
        <li><a href="<?= e(url('properties.php')) ?>">All listings</a></li>
        <li><a href="<?= e(url('properties.php?type=sale')) ?>">For sale</a></li>
        <li><a href="<?= e(url('properties.php?type=rent')) ?>">To let</a></li>
        <?php foreach ($navProperties as $pr): ?>
          <li><a href="<?= e(url('property.php?slug=' . urlencode($pr['slug']))) ?>"><?= e($pr['title']) ?></a></li>
        <?php endforeach; ?>
      </ul>
    </li>
    <li>
      <button class="sub-toggle" type="button">Services <i class="fa fa-angle-down"></i></button>
      <ul>
        <?php foreach ($navServices as $s): ?>
          <li><a href="<?= e(url('service.php?slug=' . urlencode($s['slug']))) ?>"><?= e($s['title']) ?></a></li>
        <?php endforeach; ?>
      </ul>
    </li>
    <li><a href="<?= e(url('contact.php')) ?>">Contact</a></li>
    <?php if ($me): ?>
      <li><a href="<?= e(url(home_for_role($me))) ?>">My dashboard</a></li>
    <?php else: ?>
      <li><a href="<?= e(url('login.php')) ?>">Sign in</a></li>
      <li><a href="<?= e(url('register.php')) ?>">Create an account</a></li>
      <li><a href="<?= e(url('become-seller.php')) ?>">Sell with us</a></li>
      <?php if (subs_enabled()): ?>
        <li><a href="<?= e(url('pricing.php')) ?>">Seller packages</a></li>
      <?php endif; ?>
    <?php endif; ?>
  </ul>
</nav>

<main id="main">
<?php
/* Page title bar, unless the page opts out with $noTitleBar = true. */
if (empty($noTitleBar) && !empty($barTitle)):
?>
<section class="page-title">
  <div class="page-title-bg" style="background-image:url('<?= e(asset('img/' . ($barImage ?? 'hero.jpg'))) ?>')"></div>
  <div class="wrap">
    <h1><?= e($barTitle) ?></h1>
    <ul class="breadcrumb">
      <li><a href="<?= e(url('index.php')) ?>">Home</a></li>
      <?php foreach (($crumbs ?? []) as $label => $href): ?>
        <li><?= $href ? '<a href="' . e(url($href)) . '">' . e($label) . '</a>' : e($label) ?></li>
      <?php endforeach; ?>
    </ul>
  </div>
</section>
<?php endif; ?>
