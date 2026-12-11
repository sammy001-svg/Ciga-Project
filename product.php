<?php
/**
 * Single product page: gallery, specification, add to cart, seller panel,
 * description / reviews tabs and related products.
 */

require_once __DIR__ . '/includes/cart.php';

$slug    = input('slug') ?: input('id');
$product = $slug !== '' ? get_product($slug) : null;

$shopLive = !$product || $product['shop_id'] === null
    || (($product['shop_status'] ?? '') === 'approved'
        && subscription_ok(['subscription_ends_on' => $product['shop_ends_on'] ?? null]));

if (!$product || !in_array($product['status'], ['approved'], true) || !$shopLive) {
    http_response_code(404);
    $pageTitle = 'Product not found — ' . SITE_SHORT;
    $barTitle  = 'Product not found';
    $crumbs    = ['Marketplace' => 'marketplace.php', 'Not found' => null];
    require __DIR__ . '/includes/header.php';
    ?>
    <section class="section">
      <div class="wrap">
        <div class="empty">
          <i class="fa fa-unlink"></i>
          <h3>We could not find that product</h3>
          <p>It may have been sold, withdrawn by the seller, or the link may be out of date.</p>
          <a class="btn" href="<?= e(url('marketplace.php')) ?>">Browse the marketplace</a>
        </div>
      </div>
    </section>
    <?php
    require __DIR__ . '/includes/footer.php';
    exit;
}

/* ------------------------------------------------------------ post actions */

if (is_post()) {
    csrf_check();

    // Add to cart (used when JavaScript is unavailable).
    if (input('action') === 'add') {
        $err = cart_add((int) $product['id'], (int) input('qty', 1));
        if ($err) {
            flash($err, 'error');
        } else {
            flash('“' . $product['name'] . '” is in your cart.', 'success');
            redirect('cart.php');
        }
        redirect('product.php?slug=' . urlencode($product['slug']));
    }

    // Leave a review.
    if (input('action') === 'review') {
        if (!logged_in()) {
            flash('Please sign in to leave a review.', 'info');
            redirect('login.php');
        }
        $rating  = max(1, min(5, (int) input('rating', 5)));
        $comment = mb_substr(input('comment'), 0, 2000);

        $already = one('SELECT id FROM reviews WHERE product_id=? AND user_id=?',
                       [$product['id'], user_id()]);
        if ($already) {
            flash('You have already reviewed this product.', 'info');
        } elseif (mb_strlen($comment) < 5) {
            flash('Please write a little about the product.', 'error');
        } else {
            insert('reviews', [
                'product_id' => $product['id'],
                'user_id'    => user_id(),
                'author'     => current_user()['name'],
                'rating'     => $rating,
                'comment'    => $comment,
                'status'     => 'pending',
                'created_at' => date('Y-m-d H:i:s'),
            ]);
            flash('Thank you — your review will appear once it has been checked.', 'success');
        }
        redirect('product.php?slug=' . urlencode($product['slug']));
    }
}

/* ------------------------------------------------------------------- views */

q('UPDATE products SET views = views + 1 WHERE id=?', [$product['id']]);

[$related] = find_products([
    'category' => $product['category_slug'] ?: '',
    'per'      => 4,
]);
$related = array_values(array_filter($related, fn($r) => (int) $r['id'] !== (int) $product['id']));
$related = array_slice($related, 0, 4);

$price  = effective_price($product);
$onSale = (float) $product['sale_price'] > 0 && (float) $product['sale_price'] < (float) $product['price'];
$out    = (int) $product['stock'] <= 0;
$images = $product['images'] ?: [];

$pageTitle = $product['name'] . ' — ' . SITE_SHORT . ' Marketplace';
$metaDesc  = $product['short_desc'] ?: excerpt($product['description'], 160);
$barTitle  = $product['name'];
$barImage  = 'mining.jpg';
$crumbs    = ['Marketplace' => 'marketplace.php'];
if ($product['category_name']) {
    $crumbs[$product['category_name']] = 'marketplace.php?category=' . urlencode($product['category_slug']);
}
$crumbs[excerpt($product['name'], 40)] = null;

/* ----------------------------------------------- search and sharing details */

$ogType = 'product';
if (!empty($images[0]['file'])) {
    $ogImage = upload_url($images[0]['file']);
}

// Structured data, so a search result can show the price, the stock state and
// the star rating instead of just a blue link.
$jsonLd = [
    '@context'    => 'https://schema.org',
    '@type'       => 'Product',
    'name'        => $product['name'],
    'description' => excerpt($product['short_desc'] ?: $product['description'], 300),
    'url'         => url('product.php?slug=' . urlencode($product['slug'])),
    'image'       => array_values(array_map(
        fn($i) => upload_url($i['file']),
        array_slice($images, 0, 5)
    )),
    'offers'      => [
        '@type'         => 'Offer',
        'price'         => number_format(effective_price($product), 2, '.', ''),
        'priceCurrency' => CURRENCY,
        'availability'  => (int) $product['stock'] > 0
            ? 'https://schema.org/InStock'
            : 'https://schema.org/OutOfStock',
        'url'           => url('product.php?slug=' . urlencode($product['slug'])),
    ],
];

if ($product['sku']) {
    $jsonLd['sku'] = $product['sku'];
}
if ($product['category_name']) {
    $jsonLd['category'] = $product['category_name'];
}
if ($product['shop_name']) {
    $jsonLd['brand']  = ['@type' => 'Brand', 'name' => $product['shop_name']];
    $jsonLd['offers']['seller'] = ['@type' => 'Organization', 'name' => $product['shop_name']];
} else {
    $jsonLd['brand']  = ['@type' => 'Brand', 'name' => SITE_SHORT];
    $jsonLd['offers']['seller'] = ['@type' => 'Organization', 'name' => SITE_NAME];
}

$reviewCount = count($product['reviews'] ?? []);
if ($reviewCount > 0 && (float) $product['rating'] > 0) {
    $jsonLd['aggregateRating'] = [
        '@type'       => 'AggregateRating',
        'ratingValue' => round((float) $product['rating'], 1),
        'reviewCount' => $reviewCount,
        'bestRating'  => 5,
        'worstRating' => 1,
    ];
}

require __DIR__ . '/includes/header.php';
?>

<section class="section">
  <div class="wrap">
    <?= flash_render() ?>

    <div class="product-detail">

      <!-- ------------------------------------------------------ gallery -->
      <div>
        <div class="gallery-main">
          <img id="galleryMain"
               src="<?= e(upload_url($images[0]['file'] ?? null)) ?>"
               alt="<?= e($product['name']) ?>">
        </div>

        <?php if (count($images) > 1): ?>
          <div class="gallery-thumbs">
            <?php foreach ($images as $i => $img): ?>
              <button type="button" class="<?= $i === 0 ? 'active' : '' ?>"
                      data-full="<?= e(upload_url($img['file'])) ?>"
                      data-alt="<?= e($product['name']) ?>"
                      aria-label="View image <?= $i + 1 ?>">
                <img src="<?= e(thumb_url($img['file'])) ?>" alt="" loading="lazy">
              </button>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

      <!-- ------------------------------------------------------ details -->
      <div>
        <div class="detail-head">
          <?php if ($product['category_name']): ?>
            <span class="product-cat">
              <a href="<?= e(url('marketplace.php?category=' . urlencode($product['category_slug']))) ?>">
                <?= e($product['category_name']) ?></a>
            </span>
          <?php endif; ?>

          <h1><?= e($product['name']) ?></h1>

          <div class="detail-rating">
            <?= stars((float) $product['rating'], count($product['reviews'])) ?>
            <span><i class="fa fa-eye"></i> <?= number_format((int) $product['views']) ?> views</span>
            <?php if ((int) $product['sold'] > 0): ?>
              <span><i class="fa fa-check"></i> <?= number_format((int) $product['sold']) ?> sold</span>
            <?php endif; ?>
          </div>
        </div>

        <div class="detail-price">
          <?= e(money($price)) ?>
          <?php if ($onSale): ?><del><?= e(money($product['price'])) ?></del><?php endif; ?>
          <span class="product-unit" style="font-size:.95rem">per <?= e($product['unit'] ?: 'piece') ?></span>
        </div>
        <?php if ($onSale): ?>
          <span class="detail-save">
            Save <?= e(money((float) $product['price'] - $price)) ?>
            (<?= round((1 - $price / (float) $product['price']) * 100) ?>% off)
          </span>
        <?php endif; ?>

        <?php if ($product['short_desc']): ?>
          <p class="mt-2" style="font-size:1.02rem;color:var(--ink)"><?= e($product['short_desc']) ?></p>
        <?php endif; ?>

        <ul class="spec-list">
          <li><span>Availability</span>
            <span>
              <?php if ($out): ?>
                <span class="badge badge-bad">Out of stock</span>
              <?php elseif ((int) $product['stock'] < 10): ?>
                <span class="badge badge-warn">Only <?= (int) $product['stock'] ?> left</span>
              <?php else: ?>
                <span class="badge badge-ok"><?= number_format((int) $product['stock']) ?> in stock</span>
              <?php endif; ?>
            </span>
          </li>
          <?php if ((int) $product['min_order'] > 1): ?>
            <li><span>Minimum order</span>
              <span><?= (int) $product['min_order'] ?> <?= e($product['unit'] ?: 'pieces') ?></span></li>
          <?php endif; ?>
          <?php if ($product['sku']): ?>
            <li><span>Reference</span><span><?= e($product['sku']) ?></span></li>
          <?php endif; ?>
          <?php if ($product['location']): ?>
            <li><span>Located in</span><span><i class="fa fa-map-marker"></i> <?= e($product['location']) ?></span></li>
          <?php endif; ?>
          <li><span>Listed</span><span><?= e(date_nice($product['created_at'])) ?></span></li>
        </ul>

        <!-- add to cart -->
        <?php if ($out): ?>
          <div class="alert alert-warn">
            <i class="fa fa-exclamation-circle"></i>
            <span>This product is out of stock. Contact the seller below to ask when it will
                  be available again.</span>
          </div>
        <?php else: ?>
          <form method="post" data-ajax-cart action="<?= e(url('api/cart.php')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">
            <div class="buy-box">
              <div class="qty">
                <button type="button" data-step="down" aria-label="Fewer">&minus;</button>
                <label class="sr-only" for="qtyField">Quantity</label>
                <input id="qtyField" name="qty" type="number"
                       value="<?= max(1, (int) $product['min_order']) ?>"
                       min="<?= max(1, (int) $product['min_order']) ?>"
                       max="<?= (int) $product['stock'] ?>">
                <button type="button" data-step="up" aria-label="More">+</button>
              </div>
              <button class="btn btn-lg" type="submit">
                <i class="fa fa-shopping-cart"></i> Add to cart
              </button>
            </div>
          </form>

          <form method="post" action="<?= e(url('product.php?slug=' . urlencode($product['slug']))) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="add">
            <input type="hidden" name="qty" value="<?= max(1, (int) $product['min_order']) ?>">
            <button class="btn btn-gold btn-block" type="submit">
              <i class="fa fa-bolt"></i> Buy it now
            </button>
          </form>
        <?php endif; ?>

        <!-- seller -->
        <?php if ($product['shop_name']): ?>
          <div class="seller-box mt-3">
            <?php if ($product['shop_logo']): ?>
              <img class="shop-logo" src="<?= e(thumb_url($product['shop_logo'], 'shops')) ?>"
                   alt="<?= e($product['shop_name']) ?>">
            <?php else: ?>
              <span class="shop-logo"><?= e(strtoupper(mb_substr($product['shop_name'], 0, 1))) ?></span>
            <?php endif; ?>
            <div style="flex:1">
              <h5>
                <?= e($product['shop_name']) ?>
                <span class="badge badge-ok"><i class="fa fa-check"></i> Verified</span>
              </h5>
              <p>
                <i class="fa fa-map-marker"></i>
                <?= e(trim(($product['shop_city'] ?: '') . ', ' . ($product['shop_country'] ?: ''), ', ')) ?>
                &nbsp;·&nbsp; Selling since <?= e(date('M Y', strtotime($product['shop_since']))) ?>
              </p>
              <a class="btn btn-sm btn-outline"
                 href="<?= e(url('shop.php?slug=' . urlencode($product['shop_slug']))) ?>">
                See all their products
              </a>
            </div>
          </div>
        <?php else: ?>
          <div class="seller-box mt-3">
            <img class="shop-logo" src="<?= e(asset('img/logo-icon.png')) ?>" alt="<?= e(SITE_SHORT) ?>">
            <div style="flex:1">
              <h5>
                <?= e(SITE_SHORT) ?>
                <span class="badge badge-ok"><i class="fa fa-shield"></i> CIGA Product</span>
              </h5>
              <p>
                <i class="fa fa-map-marker"></i>
                <?= e($product['location'] ?: address_short() ?: 'Liberia') ?>
                &nbsp;·&nbsp; Official <?= e(SITE_NAME) ?> listing
              </p>
              <a class="btn btn-sm btn-outline" href="<?= e(url('marketplace.php?ciga=1')) ?>">
                See all CIGA products
              </a>
            </div>
          </div>
        <?php endif; ?>

        <div class="grid grid-2 mt-3" style="gap:12px">
          <div class="cap-item"><i class="fa fa-shield"></i> Seller verified by our team</div>
          <div class="cap-item"><i class="fa fa-undo"></i> 48-hour problem reporting</div>
          <div class="cap-item"><i class="fa fa-truck"></i> Delivery arranged with the seller</div>
          <div class="cap-item"><i class="fa fa-lock"></i> Pay on delivery or by transfer</div>
        </div>
      </div>
    </div>

    <!-- --------------------------------------------------------- tabs -->
    <div class="mt-3" style="margin-top:56px">
      <div class="panel-tabs">
        <button class="active" data-panel="panelDesc" type="button">Description</button>
        <button data-panel="panelReviews" type="button">
          Reviews (<?= count($product['reviews']) ?>)
        </button>
        <button data-panel="panelDelivery" type="button">Delivery &amp; payment</button>
      </div>

      <div id="panelDesc" class="panel active prose">
        <?php if (trim((string) $product['description']) !== ''): ?>
          <?php foreach (preg_split('/\n\s*\n/', trim($product['description'])) as $para): ?>
            <p><?= nl2br(e($para)) ?></p>
          <?php endforeach; ?>
        <?php else: ?>
          <p class="muted">The seller has not added a longer description for this product.
             Use the contact details above if you need more information.</p>
        <?php endif; ?>
      </div>

      <div id="panelReviews" class="panel">
        <?php if ($product['reviews']): ?>
          <?php foreach ($product['reviews'] as $r): ?>
            <div class="review">
              <span class="avatar">
                <?= e(strtoupper(mb_substr($r['user_name'] ?: $r['author'] ?: 'A', 0, 1))) ?>
              </span>
              <div style="flex:1">
                <div class="review-head">
                  <strong><?= e($r['user_name'] ?: $r['author'] ?: 'Verified buyer') ?></strong>
                  <?= stars((float) $r['rating']) ?>
                  <time><?= e(date_nice($r['created_at'])) ?></time>
                </div>
                <p style="margin:0;font-size:.94rem"><?= nl2br(e($r['comment'])) ?></p>
              </div>
            </div>
          <?php endforeach; ?>
        <?php else: ?>
          <p class="muted">No reviews yet. If you have bought this product, you can be the first
             to review it.</p>
        <?php endif; ?>

        <div class="card card-pad mt-3" style="max-width:620px">
          <h4>Write a review</h4>
          <?php if (!logged_in()): ?>
            <p class="muted">Please <a href="<?= e(url('login.php')) ?>">sign in</a> to leave a review.</p>
          <?php else: ?>
            <form method="post">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="review">
              <div class="field">
                <label for="rating">Your rating</label>
                <select id="rating" name="rating" style="max-width:220px">
                  <?php for ($i = 5; $i >= 1; $i--): ?>
                    <option value="<?= $i ?>"><?= $i ?> star<?= $i > 1 ? 's' : '' ?></option>
                  <?php endfor; ?>
                </select>
              </div>
              <div class="field">
                <label for="comment">Your review</label>
                <textarea id="comment" name="comment" required
                          placeholder="How was the product and the seller?"></textarea>
              </div>
              <button class="btn" type="submit">Submit review</button>
              <p class="hint">Reviews are checked by our team before they appear.</p>
            </form>
          <?php endif; ?>
        </div>
      </div>

      <div id="panelDelivery" class="panel prose">
        <h3>Delivery</h3>
        <p>Delivery is arranged by the seller once they accept your order. Most sellers inside
           Montserrado deliver within one to three working days; upcountry deliveries take
           longer. You can follow the status of your order under
           <a href="<?= e(url('my-orders.php')) ?>">My orders</a>.</p>

        <h3>Payment</h3>
        <p>At checkout you can choose from the methods the platform supports
           <?php
           $methods = [];
           if (setting('payment_cod', '1') === '1')    $methods[] = 'cash on delivery';
           if (setting('payment_bank', '1') === '1')   $methods[] = 'bank transfer';
           if (setting('payment_mobile', '1') === '1') $methods[] = 'mobile money';
           echo $methods ? '— ' . e(implode(', ', $methods)) . '.' : '.';
           ?>
           Payment details are shown on the confirmation page and sent to you by email.</p>

        <h3>If something is wrong</h3>
        <p>If an item arrives damaged or is not as described, report it within 48 hours through
           <a href="<?= e(url('my-orders.php')) ?>">My orders</a> or by replying to your order
           email, and we will take it up with the seller.</p>
      </div>
    </div>
  </div>
</section>

<!-- ------------------------------------------------------- related -->
<?php if ($related): ?>
<section class="section section-soft">
  <div class="wrap">
    <div class="sec-head">
      <span class="eyebrow">You may also like</span>
      <h2>Related products</h2>
    </div>
    <div class="product-grid">
      <?php foreach ($related as $r) product_card($r); ?>
    </div>
  </div>
</section>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
