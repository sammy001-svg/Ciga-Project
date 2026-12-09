<?php
/**
 * A seller's own storefront: who they are, where they trade from, and
 * everything they have listed, with search and sorting inside the shop.
 */

require_once __DIR__ . '/includes/cart.php';

$slug = trim((string) input('slug'));

$shop = $slug !== ''
    ? one('SELECT * FROM sellers s WHERE s.slug=? AND ' . seller_live_sql('s'), [$slug])
    : null;

if (!$shop) {
    http_response_code(404);
    $pageTitle = 'Shop not found — ' . SITE_SHORT;
    $barTitle  = 'Shop not found';
    $noIndex   = true;
    require __DIR__ . '/includes/header.php';
    ?>
    <section class="section">
      <div class="wrap" style="max-width:640px;text-align:center">
        <div class="empty">
          <i class="fa fa-shopping-bag"></i>
          <h3>We could not find that shop</h3>
          <p>It may have closed, or the address may be mistyped.</p>
          <a class="btn" href="<?= e(url('sellers.php')) ?>">See all our sellers</a>
        </div>
      </div>
    </section>
    <?php
    require __DIR__ . '/includes/footer.php';
    exit;
}

$shopId = (int) $shop['id'];

/* ------------------------------------------------------------- their listings */

[$items, $total, $pages, $page] = find_products([
    'seller'   => $shop['slug'],
    'q'        => input('q'),
    'category' => input('category'),
    'sort'     => input('sort'),
    'page'     => (int) input('page', 1),
    'per'      => 12,
]);

/* ------------------------------------------------------------------ the facts */

$stats = one(
    "SELECT
        (SELECT COUNT(*) FROM products p
          WHERE p.seller_id=? AND p.status='approved')                       AS listings,
        (SELECT COALESCE(SUM(oi.qty),0) FROM order_items oi
           JOIN orders o ON o.id=oi.order_id
          WHERE oi.seller_id=? AND oi.status='delivered')                    AS delivered,
        (SELECT ROUND(AVG(r.rating),1) FROM reviews r
           JOIN products p2 ON p2.id=r.product_id
          WHERE p2.seller_id=? AND r.status='approved')                      AS rating,
        (SELECT COUNT(*) FROM reviews r2
           JOIN products p3 ON p3.id=r2.product_id
          WHERE p3.seller_id=? AND r2.status='approved')                     AS reviews",
    [$shopId, $shopId, $shopId, $shopId]
) ?: ['listings' => 0, 'delivered' => 0, 'rating' => null, 'reviews' => 0];

/* Which categories this shop actually sells in, for the filter row. */
$shopCats = all(
    "SELECT c.name, c.slug, COUNT(*) AS n
       FROM products p JOIN categories c ON c.id=p.category_id
      WHERE p.seller_id=? AND p.status='approved'
      GROUP BY c.id ORDER BY n DESC, c.name",
    [$shopId]
);

/* The most recent things buyers have said about their products. */
$feedback = all(
    "SELECT r.rating, r.comment, r.created_at, r.author AS reviewer,
            p.name AS product_name, p.slug AS product_slug
       FROM reviews r
       JOIN products p ON p.id = r.product_id
      WHERE p.seller_id=? AND r.status='approved'
      ORDER BY r.id DESC LIMIT 4",
    [$shopId]
);

$place = place_line($shop) ?: 'Liberia';

/* -------------------------------------------------------------- page details */

$pageTitle = $shop['shop_name'] . ' — ' . SITE_SHORT . ' Marketplace';
$metaDesc  = $shop['description']
    ? excerpt($shop['description'], 160)
    : $shop['shop_name'] . ' sells on the ' . SITE_SHORT . ' marketplace from ' . $place . '.';
$barTitle  = $shop['shop_name'];
$barImage  = 'logistics.jpg';
$crumbs    = ['Marketplace' => 'marketplace.php', 'Sellers' => 'sellers.php'];
$crumbs[excerpt($shop['shop_name'], 36)] = null;

if (!empty($shop['logo'])) {
    $ogImage = upload_url($shop['logo'], 'shops');
}

$jsonLd = [
    '@context'    => 'https://schema.org',
    '@type'       => 'Store',
    'name'        => $shop['shop_name'],
    'description' => excerpt($shop['description'] ?? '', 300),
    'url'         => url('shop.php?slug=' . urlencode($shop['slug'])),
    'address'     => [
        '@type'          => 'PostalAddress',
        'streetAddress'  => $shop['address'] ?: '',
        'addressLocality' => $shop['city'] ?: '',
        'addressRegion'  => $shop['region'] ?? '',
        'addressCountry' => ($shop['country_code'] ?? '') ?: DEFAULT_COUNTRY,
    ],
];
if (!empty($shop['logo'])) {
    $jsonLd['image'] = upload_url($shop['logo'], 'shops');
}
if ($stats['rating'] && (int) $stats['reviews'] > 0) {
    $jsonLd['aggregateRating'] = [
        '@type'       => 'AggregateRating',
        'ratingValue' => (float) $stats['rating'],
        'reviewCount' => (int) $stats['reviews'],
        'bestRating'  => 5,
    ];
}

require __DIR__ . '/includes/header.php';
?>

<!-- ------------------------------------------------------------ shop header -->
<section class="section section-tight">
  <div class="wrap">
    <?= flash_render() ?>

    <?php if (!empty($shop['banner'])): ?>
      <div class="shop-banner"
           style="background-image:url('<?= e(upload_url($shop['banner'], 'shops')) ?>')"></div>
    <?php endif; ?>

    <div class="shop-head<?= !empty($shop['banner']) ? ' has-banner' : '' ?>">
      <?php if (!empty($shop['logo'])): ?>
        <img class="shop-head-logo" src="<?= e(upload_url($shop['logo'], 'shops')) ?>"
             alt="<?= e($shop['shop_name']) ?>">
      <?php else: ?>
        <div class="shop-head-logo shop-head-initial">
          <?= e(strtoupper(mb_substr($shop['shop_name'], 0, 1))) ?>
        </div>
      <?php endif; ?>

      <div class="shop-head-main">
        <h1><?= e($shop['shop_name']) ?>
          <span class="badge badge-ok" title="Approved by our team">
            <i class="fa fa-check-circle"></i> Verified
          </span>
        </h1>

        <p class="shop-head-meta">
          <span><i class="fa fa-map-marker"></i> <?= e($place) ?></span>
          <?php if (!empty($shop['sector'])): ?>
            <span><i class="fa fa-tag"></i> <?= e($shop['sector']) ?></span>
          <?php endif; ?>
          <span><i class="fa fa-calendar"></i>
            Selling here since <?= e(date('F Y', strtotime($shop['created_at']))) ?></span>
        </p>

        <?php if ($stats['rating'] && (int) $stats['reviews'] > 0): ?>
          <p style="margin-bottom:.6rem">
            <?= stars((float) $stats['rating'], (int) $stats['reviews']) ?>
          </p>
        <?php endif; ?>

        <?php if (!empty($shop['description'])): ?>
          <p class="shop-head-about"><?= nl2br(e($shop['description'])) ?></p>
        <?php endif; ?>
      </div>

      <div class="shop-head-side">
        <div class="shop-stat">
          <strong><?= number_format((int) $stats['listings']) ?></strong>
          <span><?= (int) $stats['listings'] === 1 ? 'product listed' : 'products listed' ?></span>
        </div>
        <?php if ((int) $stats['delivered'] > 0): ?>
          <div class="shop-stat">
            <strong><?= number_format((int) $stats['delivered']) ?></strong>
            <span>units delivered</span>
          </div>
        <?php endif; ?>

        <?php if (!empty($shop['phone']) || !empty($shop['whatsapp'])): ?>
          <div class="shop-contact">
            <?php if (!empty($shop['phone'])): ?>
              <a class="btn btn-sm btn-block" href="tel:<?= e(preg_replace('/\s+/', '', $shop['phone'])) ?>">
                <i class="fa fa-phone"></i> <?= e($shop['phone']) ?>
              </a>
            <?php endif; ?>
            <?php if (!empty($shop['whatsapp'])): ?>
              <a class="btn btn-sm btn-outline btn-block mt-1" rel="noopener" target="_blank"
                 href="https://wa.me/<?= e(preg_replace('/\D/', '', $shop['whatsapp'])) ?>">
                <i class="fa fa-whatsapp"></i> WhatsApp
              </a>
            <?php endif; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</section>

<!-- -------------------------------------------------------------- their goods -->
<section class="section section-tight">
  <div class="wrap">

    <form class="shop-filters" method="get">
      <input type="hidden" name="slug" value="<?= e($shop['slug']) ?>">

      <div class="field">
        <label for="q" class="sr-only">Search this shop</label>
        <input id="q" name="q" type="search" value="<?= e(input('q')) ?>"
               placeholder="Search <?= e(excerpt($shop['shop_name'], 24)) ?>…">
      </div>

      <?php if (count($shopCats) > 1): ?>
        <div class="field">
          <label for="category" class="sr-only">Category</label>
          <select id="category" name="category" data-auto-submit>
            <option value="">All categories</option>
            <?php foreach ($shopCats as $c): ?>
              <option value="<?= e($c['slug']) ?>" <?= input('category') === $c['slug'] ? 'selected' : '' ?>>
                <?= e($c['name']) ?> (<?= (int) $c['n'] ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      <?php endif; ?>

      <div class="field">
        <label for="sort" class="sr-only">Order</label>
        <select id="sort" name="sort" data-auto-submit>
          <?php foreach ([
              'newest'   => 'Newest first',
              'cheapest' => 'Price: low to high',
              'dearest'  => 'Price: high to low',
              'popular'  => 'Best selling',
              'name'     => 'Name A–Z',
          ] as $k => $label): ?>
            <option value="<?= e($k) ?>" <?= input('sort') === $k ? 'selected' : '' ?>>
              <?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <button class="btn btn-sm" type="submit"><i class="fa fa-search"></i> Search</button>

      <?php if (input('q') !== '' || input('category') !== ''): ?>
        <a class="btn btn-sm btn-outline"
           href="<?= e(url('shop.php?slug=' . urlencode($shop['slug']))) ?>">Clear</a>
      <?php endif; ?>
    </form>

    <div class="sec-head left">
      <span class="eyebrow">In this shop</span>
      <h2>
        <?= $total ? number_format($total) . ' ' . ($total === 1 ? 'product' : 'products') : 'Products' ?>
        <?php if (input('q') !== ''): ?>
          <span class="muted" style="font-weight:400">matching “<?= e(input('q')) ?>”</span>
        <?php endif; ?>
      </h2>
    </div>

    <?php if ($items): ?>
      <div class="product-grid">
        <?php foreach ($items as $p) {
            product_card($p);
        } ?>
      </div>
      <?= pagination_links($pages, $page) ?>
    <?php else: ?>
      <div class="empty">
        <i class="fa fa-cube"></i>
        <h3>Nothing to show here yet</h3>
        <p>
          <?php if (input('q') !== '' || input('category') !== ''): ?>
            This shop has no product matching that. Try clearing the filters.
          <?php else: ?>
            <?= e($shop['shop_name']) ?> has not published a listing yet. Do come back.
          <?php endif; ?>
        </p>
        <a class="btn btn-outline" href="<?= e(url('marketplace.php')) ?>">Browse the whole marketplace</a>
      </div>
    <?php endif; ?>
  </div>
</section>

<!-- ------------------------------------------------------------- what buyers say -->
<?php if ($feedback): ?>
  <section class="section section-soft">
    <div class="wrap">
      <div class="sec-head">
        <span class="eyebrow">Feedback</span>
        <h2>What buyers say about this shop</h2>
      </div>
      <div class="grid grid-2">
        <?php foreach ($feedback as $f): ?>
          <article class="card card-pad">
            <?= stars((float) $f['rating']) ?>
            <p style="margin:.6rem 0 .5rem;font-size:.94rem"><?= nl2br(e($f['comment'])) ?></p>
            <p class="small muted" style="margin:0">
              <strong><?= e($f['reviewer'] ?: 'A buyer') ?></strong>
              on <a href="<?= e(url('product.php?slug=' . urlencode($f['product_slug']))) ?>">
                <?= e(excerpt($f['product_name'], 40)) ?></a>
              · <?= e(date_nice($f['created_at'])) ?>
            </p>
          </article>
        <?php endforeach; ?>
      </div>
    </div>
  </section>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
