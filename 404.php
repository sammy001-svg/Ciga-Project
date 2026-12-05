<?php
/**
 * Page not found. Wired up in .htaccess, so a mistyped address still lands
 * on the site with a search box rather than on a bare Apache error page.
 */

require_once __DIR__ . '/includes/cart.php';

http_response_code(404);

/* A few live listings, so the page is useful rather than just apologetic. */
[$suggestions] = find_products(['sort' => 'popular', 'per' => 4]);
$cats = active_categories();

$pageTitle = 'Page not found — ' . SITE_SHORT;
$metaDesc  = 'That page does not exist. Search the marketplace instead.';
$noIndex   = true;
$barTitle  = 'Page not found';
$crumbs    = ['Page not found' => null];

require __DIR__ . '/includes/header.php';
?>

<section class="section">
  <div class="wrap">
    <div class="empty" style="padding:60px 24px">
      <i class="fa fa-compass"></i>
      <h3>We cannot find that page</h3>
      <p>
        The address may be mistyped, or the listing may have been sold and taken down.
        Try searching for what you need.
      </p>

      <form class="hero-search" method="get" action="<?= e(url('marketplace.php')) ?>"
            style="max-width:520px;margin:0 auto 1.4rem">
        <label for="q404" class="sr-only">Search the marketplace</label>
        <input id="q404" name="q" type="search" placeholder="Rice, palm oil, cement, timber…">
        <button class="btn" type="submit"><i class="fa fa-search"></i> Search</button>
      </form>

      <p style="margin-bottom:0">
        <a class="btn btn-outline" href="<?= e(url()) ?>">Go to the home page</a>
        <a class="btn btn-outline" href="<?= e(url('marketplace.php')) ?>">Browse the marketplace</a>
      </p>
    </div>

    <?php if ($cats): ?>
      <div class="sec-head" style="margin-top:50px">
        <span class="eyebrow">Shop by sector</span>
        <h2>Where would you like to look?</h2>
      </div>
      <p style="text-align:center;margin-bottom:0">
        <?php foreach ($cats as $c): ?>
          <a class="btn btn-sm btn-outline" style="margin:0 6px 10px 0"
             href="<?= e(url('marketplace.php?category=' . urlencode($c['slug']))) ?>">
            <?= e($c['name']) ?>
          </a>
        <?php endforeach; ?>
      </p>
    <?php endif; ?>
  </div>
</section>

<?php if ($suggestions): ?>
  <section class="section section-soft">
    <div class="wrap">
      <div class="sec-head">
        <span class="eyebrow">Popular right now</span>
        <h2>Our best selling products</h2>
      </div>
      <div class="product-grid">
        <?php foreach ($suggestions as $p) {
            product_card($p);
        } ?>
      </div>
    </div>
  </section>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
