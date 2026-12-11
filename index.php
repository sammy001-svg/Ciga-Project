<?php
/**
 * Home page — the marketplace.
 *
 * Products posted by registered sellers appear here once an administrator has
 * approved them. Ciga Realty's property listings and the group's service
 * divisions keep their place further down the page.
 */

require_once __DIR__ . '/includes/partials.php';
require_once __DIR__ . '/includes/realestate.php';
require_once __DIR__ . '/includes/team.php';

$pageTitle  = 'Marketplace — ' . SITE_NAME;
$metaDesc   = setting('hero_text', '') . ' ' . setting('site_intro', '');
$noTitleBar = true;

$cats = active_categories();

[$featured]  = find_products(['featured' => 1, 'per' => 4]);
[$newest]    = find_products(['sort' => 'newest', 'per' => 8]);
[$popular]   = find_products(['sort' => 'popular', 'per' => 4]);

$homeProperties = featured_properties(3);
$services = all("SELECT * FROM pages WHERE kind='service' AND status='active' ORDER BY sort,id LIMIT 6");

$stats = [
    'products' => (int) val("SELECT COUNT(*) FROM products WHERE status='approved'", [], 0),
    'sellers'  => (int) val('SELECT COUNT(*) FROM sellers s WHERE ' . seller_live_sql('s'), [], 0),
    'cats'     => count($cats),
    'orders'   => (int) val("SELECT COUNT(*) FROM orders WHERE status<>'cancelled'", [], 0),
    'properties' => (int) val("SELECT COUNT(*) FROM properties WHERE status<>'disabled'", [], 0),
];

/* Who we are, in the form search engines read. */
$addr = address_parts();

$jsonLd = [
    '@context' => 'https://schema.org',
    '@graph'   => [
        [
            '@type'       => 'Organization',
            '@id'         => url() . '#organisation',
            'name'        => SITE_NAME,
            'url'         => url(),
            'logo'        => asset('img/logo-main.png'),
            'description' => setting('site_intro', ''),
            // These read `email`, `phone` and `address`: the keys the settings
            // page actually writes. They were contact_* here, which exist
            // nowhere, so the Organization block published an empty telephone
            // and no street address at all.
            'email'       => setting('email', MAIL_FROM),
            'telephone'   => setting('phone', ''),
            'address'     => array_filter([
                '@type'           => 'PostalAddress',
                'streetAddress'   => $addr['street'],
                'addressLocality' => $addr['city'],
                'addressCountry'  => $addr['country_code'],
            ], 'strlen'),
            'hasMap'      => map_link_url(),
            'sameAs'      => array_column(social_links(), 'url'),
        ],
        [
            '@type'           => 'WebSite',
            '@id'             => url() . '#website',
            'url'             => url(),
            'name'            => SITE_NAME,
            'publisher'       => ['@id' => url() . '#organisation'],
            // Lets a search engine offer a search box straight into our marketplace.
            'potentialAction' => [
                '@type'       => 'SearchAction',
                'target'      => [
                    '@type'       => 'EntryPoint',
                    'urlTemplate' => url('marketplace.php?q={search_term_string}'),
                ],
                'query-input' => 'required name=search_term_string',
            ],
        ],
    ],
];

require __DIR__ . '/includes/header.php';
?>

<!-- =========================================================== hero -->
<section class="hero">
  <div class="hero-bg" style="background-image:url('<?= e(asset('img/maize-farm.jpg')) ?>')"></div>
  <div class="wrap">
    <div class="hero-inner">
      <span class="eyebrow"><?= e(setting('hero_eyebrow', 'The CIGA Africa Marketplace')) ?></span>
      <h1><?= e(setting('hero_title', 'Buy and sell across Africa with confidence')) ?></h1>
      <p><?= e(setting('hero_text', '')) ?></p>

      <form class="hero-search" method="get" action="<?= e(url('marketplace.php')) ?>" role="search">
        <label class="sr-only" for="heroQ">What are you looking for?</label>
        <input id="heroQ" name="q" placeholder="Search for maize, cement, solar, haulage…"
               value="<?= e(input('q')) ?>">
        <label class="sr-only" for="heroCat">Category</label>
        <select id="heroCat" name="category">
          <option value="">All categories</option>
          <?php foreach ($cats as $c): ?>
            <option value="<?= e($c['slug']) ?>"><?= e($c['name']) ?></option>
          <?php endforeach; ?>
        </select>
        <button class="btn" type="submit"><i class="fa fa-search"></i> Search</button>
      </form>

      <div class="hero-actions">
        <a class="btn btn-gold" href="<?= e(url('become-seller.php')) ?>">
          <i class="fa fa-shopping-bag"></i> Start selling
        </a>
        <a class="btn btn-ghost" href="<?= e(url('marketplace.php')) ?>">
          Browse the marketplace <i class="fa fa-arrow-right"></i>
        </a>
      </div>

      <div class="hero-stats">
        <div class="hero-stat">
          <strong><?= number_format($stats['products']) ?></strong>
          <span>Products listed</span>
        </div>
        <div class="hero-stat">
          <strong><?= number_format($stats['sellers']) ?></strong>
          <span>Verified sellers</span>
        </div>
        <div class="hero-stat">
          <strong><?= number_format($stats['cats']) ?></strong>
          <span>Sectors covered</span>
        </div>
        <div class="hero-stat">
          <strong><?= e(setting('years_badge', '15')) ?>+</strong>
          <span>Years in business</span>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- ================================================== how it works strip -->
<section class="section-tight section-soft">
  <div class="wrap">
    <div class="grid grid-4">
      <?php
      $steps = [
          ['fa-user-plus',      'Register free',        'Create an account as a buyer or a seller in under a minute.'],
          ['fa-camera',         'Post your product',    'Sellers add photos, a price and stock. We review it the same day.'],
          ['fa-shopping-cart',  'Buyers order',         'Buyers add to cart and check out with the payment method that suits them.'],
          ['fa-truck',          'Deliver and get paid', 'Arrange delivery, mark it complete and receive your payout.'],
      ];
      foreach ($steps as $i => [$icon, $title, $text]): ?>
        <div class="fc-item" style="color:var(--body)">
          <i class="fa <?= e($icon) ?>" style="background:var(--grad-green);color:#fff;
             width:50px;height:50px;border-radius:14px;display:grid;place-items:center;
             font-size:1.15rem;flex:0 0 auto"></i>
          <div>
            <strong style="color:var(--ink);font-family:var(--head);display:block;font-size:.95rem">
              <?= ($i + 1) . '. ' . e($title) ?>
            </strong>
            <span style="font-size:.85rem"><?= e($text) ?></span>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<!-- ===================================================== categories -->
<?php if ($cats): ?>
<section class="section">
  <div class="wrap">
    <div class="sec-head">
      <span class="eyebrow">Shop by sector</span>
      <h2>What you can buy on the marketplace</h2>
      <p>From farm produce and livestock to construction materials, energy systems and
         professional services — all from suppliers we have verified.</p>
    </div>

    <div class="grid" style="grid-template-columns:repeat(auto-fill,minmax(260px,1fr))">
      <?php foreach ($cats as $c): ?>
        <a class="cat-card" href="<?= e(url('marketplace.php?category=' . urlencode($c['slug']))) ?>">
          <i class="fa <?= e($c['icon'] ?: 'fa-cube') ?>"></i>
          <span>
            <strong><?= e($c['name']) ?></strong>
            <span><?= (int) $c['product_count'] ?>
              <?= (int) $c['product_count'] === 1 ? 'product' : 'products' ?></span>
          </span>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<!-- ================================================ featured products -->
<?php if ($featured): ?>
<section class="section section-soft">
  <div class="wrap">
    <div class="sec-head">
      <span class="eyebrow">Hand-picked</span>
      <h2>Featured on the marketplace</h2>
      <p>Listings our team has highlighted this week.</p>
    </div>
    <div class="product-grid">
      <?php foreach ($featured as $p) product_card($p); ?>
    </div>
  </div>
</section>
<?php endif; ?>

<!-- ==================================================== new listings -->
<section class="section<?= $featured ? '' : ' section-soft' ?>">
  <div class="wrap">
    <div class="sec-head">
      <span class="eyebrow">Fresh on the platform</span>
      <h2>Latest products from our sellers</h2>
      <p>Posted by registered businesses and approved by our team before going live.</p>
    </div>

    <?php if ($newest): ?>
      <div class="product-grid">
        <?php foreach ($newest as $p) product_card($p); ?>
      </div>
      <div class="text-center mt-3">
        <a class="btn btn-outline btn-lg" href="<?= e(url('marketplace.php')) ?>">
          See every product <i class="fa fa-arrow-right"></i>
        </a>
      </div>
    <?php else: ?>
      <div class="empty">
        <i class="fa fa-shopping-basket"></i>
        <h3>The marketplace is open for its first listings</h3>
        <p>No products have been approved yet. If you run a business, register as a seller and
           post the first one — listing is free and we review applications the same day.</p>
        <a class="btn" href="<?= e(url('become-seller.php')) ?>">
          <i class="fa fa-shopping-bag"></i> Become a seller
        </a>
      </div>
    <?php endif; ?>
  </div>
</section>

<!-- ======================================================= sell with us -->
<section class="cta-band">
  <div class="wrap">
    <div class="cta-inner">
      <div>
        <h2>Have something to sell? Post it in minutes.</h2>
        <p>Register your business, list your products and reach buyers across Liberia and the
           wider region. Listing is free — we take a small commission only when you make a sale.</p>
      </div>
      <div class="flex gap-2 wrap-flex">
        <a class="btn btn-light btn-lg" href="<?= e(url('become-seller.php')) ?>">
          <i class="fa fa-plus-circle"></i> Open a shop
        </a>
        <a class="btn btn-ghost btn-lg" href="<?= e(url('sellers.php')) ?>">
          Meet our sellers
        </a>
      </div>
    </div>
  </div>
</section>

<!-- =================================================== best selling -->
<?php if ($popular): ?>
<section class="section">
  <div class="wrap">
    <div class="sec-head">
      <span class="eyebrow">Moving fast</span>
      <h2>Popular with buyers</h2>
      <p>The listings that have sold most on the platform.</p>
    </div>
    <div class="product-grid">
      <?php foreach ($popular as $p) product_card($p); ?>
    </div>
  </div>
</section>
<?php endif; ?>

<!-- ======================================================= who we are -->
<section class="section section-soft">
  <div class="wrap">
    <div class="split">
      <div class="split-img">
        <img src="<?= e(asset('img/agriworld.jpg')) ?>"
             alt="<?= e(SITE_NAME) ?> operations" loading="lazy">
      </div>
      <div>
        <span class="eyebrow">About us</span>
        <h2>Who We Are</h2>
        <p class="lead" style="font-size:1.08rem;color:var(--ink)">
          We are a diversified and fully integrated conglomerate. The Group’s interests cut
          across a range of sectors in Liberia and across Africa.
        </p>
        <p>The core business focus of the Group, which started operations in 2016, is to provide
           local, value-added products and services that meet the basic needs of the populace.</p>

        <div class="grid grid-2 mt-3" style="gap:14px">
          <?php foreach ([
              'Six operating divisions',
              'Verified seller network',
              'Satellite-backed traceability',
              'Regional logistics reach',
          ] as $point): ?>
            <div class="cap-item"><i class="fa fa-check-circle"></i> <?= e($point) ?></div>
          <?php endforeach; ?>
        </div>

        <div class="flex gap-2 wrap-flex mt-3">
          <a class="btn" href="<?= e(url('about.php')) ?>">More about the Group</a>
          <a class="btn btn-outline" href="<?= e(url('contact.php')) ?>">Talk to us</a>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- ==================================================== group numbers -->
<section class="stat-strip">
  <div class="wrap">
    <div class="grid grid-4">
      <div><strong><?= e(setting('years_badge', '15')) ?>+</strong><span>Golden years we’ve passed</span></div>
      <div><strong><?= number_format(max($stats['sellers'], 1)) ?>+</strong><span>Verified businesses</span></div>
      <div><strong><?= number_format(max($stats['properties'], 1)) ?>+</strong><span>Properties listed</span></div>
      <div><strong>6</strong><span>Operating divisions</span></div>
    </div>
  </div>
</section>

<!-- ================================================== real estate -->
<?php if ($homeProperties): ?>
<section class="section">
  <div class="wrap">
    <div class="sec-head">
      <span class="eyebrow">Ciga Realty</span>
      <h2>Property for sale and to let</h2>
      <p>Homes, offices, warehouses and land across Liberia — surveyed, titled
         and managed by our own property team.</p>
    </div>

    <div class="property-grid">
      <?php foreach ($homeProperties as $pr) property_card($pr); ?>
    </div>

    <div class="text-center mt-3">
      <a class="btn btn-outline" href="<?= e(url('properties.php')) ?>">
        See all listings <i class="fa fa-long-arrow-right"></i>
      </a>
    </div>
  </div>
</section>
<?php endif; ?>

<!-- ========================================================= services -->
<?php if ($services): ?>
<section class="section section-soft">
  <div class="wrap">
    <div class="sec-head">
      <span class="eyebrow">Our divisions</span>
      <h2>The fields in which we give services</h2>
      <p>Six operating businesses, each run in its own right and each supporting the others.</p>
    </div>

    <div class="grid grid-3">
      <?php foreach ($services as $s): ?>
        <article class="card card-hover">
          <a href="<?= e(url('service.php?slug=' . urlencode($s['slug']))) ?>"
             style="display:block;aspect-ratio:16/10;overflow:hidden;background:var(--bg-soft)">
            <img src="<?= e(asset('img/' . ($s['image'] ?: 'hero.jpg'))) ?>" alt="<?= e($s['title']) ?>"
                 style="width:100%;height:100%;object-fit:cover" loading="lazy">
          </a>
          <div class="card-pad">
            <h4 style="margin-bottom:.4rem">
              <a href="<?= e(url('service.php?slug=' . urlencode($s['slug']))) ?>"
                 style="color:var(--ink)"><?= e($s['title']) ?></a>
            </h4>
            <p style="font-size:.92rem"><?= e(excerpt($s['intro'], 110)) ?></p>
            <a class="feature-link" href="<?= e(url('service.php?slug=' . urlencode($s['slug']))) ?>">
              Read more <i class="fa fa-long-arrow-right"></i>
            </a>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<!-- ============================================================ team -->
<?php $homeTeam = active_team_members(null, 4); ?>
<section class="section">
  <div class="wrap">
    <div class="sec-head">
      <span class="eyebrow">Here to help</span>
      <h2>Our expert team will assist you</h2>
      <p>Questions about a listing, an order or compliance? Speak to the people who run it.</p>
    </div>

    <?php if ($homeTeam): ?>
      <div class="grid team-grid">
        <?php foreach ($homeTeam as $m) render_team_card($m, false); ?>
      </div>
    <?php else: ?>
      <div class="grid grid-2" style="max-width:720px;margin:0 auto">
        <div class="team-card">
          <img src="<?= e(asset('img/team-1.jpg')) ?>" alt="Maliki B. Konneh" loading="lazy">
          <h4>Maliki B. Konneh</h4>
          <span class="role">Creative Investment Group Africa</span>
        </div>
        <div class="team-card">
          <img src="<?= e(asset('img/team-2.jpg')) ?>" alt="Dedeh Freeman" loading="lazy">
          <h4>Dedeh Freeman</h4>
          <span class="role">Creative Investment Group Africa</span>
        </div>
      </div>
    <?php endif; ?>

    <div class="text-center mt-3 flex gap-2 wrap-flex" style="justify-content:center">
      <a class="btn" href="<?= e(url('contact.php')) ?>"><i class="fa fa-envelope-o"></i> Contact the team</a>
      <a class="btn btn-outline" href="<?= e(url('team.php')) ?>">Meet our Board &amp; Staff</a>
    </div>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
