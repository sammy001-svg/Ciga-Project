<?php
/**
 * Small pieces of markup shared by several public pages.
 */

require_once __DIR__ . '/cart.php';
require_once __DIR__ . '/realestate.php';
require_once __DIR__ . '/geo.php';

/**
 * One product card for the marketplace grids.
 * Expects the row shape returned by find_products().
 */
function product_card(array $p): void
{
    $price  = effective_price($p);
    $onSale = (float) $p['sale_price'] > 0 && (float) $p['sale_price'] < (float) $p['price'];
    $out    = (int) $p['stock'] <= 0;
    $link   = url('product.php?slug=' . urlencode($p['slug']));
    ?>
    <article class="product-card">
      <a class="product-media" href="<?= e($link) ?>">
        <img src="<?= e(thumb_url($p['image'] ?? null)) ?>" alt="<?= e($p['name']) ?>" loading="lazy">
        <span class="product-tags">
          <?php if ($onSale): ?><span class="tag tag-sale">Sale</span><?php endif; ?>
          <?php if (!empty($p['featured'])): ?><span class="tag tag-feature">Featured</span><?php endif; ?>
          <?php if ($out): ?><span class="tag tag-out">Out of stock</span><?php endif; ?>
        </span>
      </a>

      <div class="product-body">
        <?php if (!empty($p['category_name'])): ?>
          <span class="product-cat"><?= e($p['category_name']) ?></span>
        <?php endif; ?>

        <h3 class="product-title"><a href="<?= e($link) ?>"><?= e($p['name']) ?></a></h3>

        <?php if (!empty($p['shop_name'])): ?>
          <span class="product-shop">
            <i class="fa fa-check-circle"></i>
            <a href="<?= e(url('shop.php?slug=' . urlencode($p['shop_slug']))) ?>">
              <?= e($p['shop_name']) ?></a>
            <?php if (!empty($p['shop_city'])): ?>· <?= e($p['shop_city']) ?><?php endif; ?>
          </span>
        <?php else: ?>
          <span class="product-shop">
            <i class="fa fa-check-circle"></i>
            <a href="<?= e(url('marketplace.php?ciga=1')) ?>"><?= e(SITE_SHORT) ?></a>
            <?php if (!empty($p['location'])): ?>· <?= e($p['location']) ?><?php endif; ?>
          </span>
        <?php endif; ?>

        <?php if (!empty($p['rating'])): ?>
          <div class="mb-1"><?= stars((float) $p['rating'], (int) ($p['review_count'] ?? 0)) ?></div>
        <?php endif; ?>

        <div class="product-meta">
          <div class="product-price">
            <?= e(money($price)) ?>
            <?php if ($onSale): ?><del><?= e(money($p['price'])) ?></del><?php endif; ?>
            <span class="product-unit">/ <?= e($p['unit'] ?: 'piece') ?></span>
          </div>

          <div class="product-foot">
            <?php if ($out): ?>
              <a class="btn btn-sm btn-outline btn-block" href="<?= e($link) ?>">View details</a>
            <?php else: ?>
              <form data-ajax-cart method="post" action="<?= e(url('api/cart.php')) ?>" style="flex:1">
                <?= csrf_field() ?>
                <input type="hidden" name="product_id" value="<?= (int) $p['id'] ?>">
                <input type="hidden" name="qty" value="<?= max(1, (int) $p['min_order']) ?>">
                <button class="btn btn-sm btn-block" type="submit">
                  <i class="fa fa-shopping-cart"></i> Add to cart
                </button>
              </form>
              <a class="icon-btn" href="<?= e($link) ?>" aria-label="View <?= e($p['name']) ?>">
                <i class="fa fa-arrow-right"></i>
              </a>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </article>
    <?php
}

/** A seller / shop card for sellers.php. */
function seller_card(array $s): void
{
    $link = url('shop.php?slug=' . urlencode($s['slug']));
    ?>
    <article class="card card-hover card-pad" style="text-align:center">
      <?php if (!empty($s['logo'])): ?>
        <img src="<?= e(thumb_url($s['logo'], 'shops')) ?>" alt="<?= e($s['shop_name']) ?>"
             style="width:84px;height:84px;border-radius:50%;object-fit:cover;margin:0 auto 1rem;
                    border:4px solid var(--bg-soft)" loading="lazy">
      <?php else: ?>
        <div style="width:84px;height:84px;border-radius:50%;margin:0 auto 1rem;
                    background:var(--grad-green);color:#fff;display:grid;place-items:center;
                    font-family:var(--head);font-weight:700;font-size:1.7rem">
          <?= e(strtoupper(mb_substr($s['shop_name'], 0, 1))) ?>
        </div>
      <?php endif; ?>

      <h4 style="margin-bottom:.25rem;font-size:1.05rem">
        <a href="<?= e($link) ?>" style="color:var(--ink)"><?= e($s['shop_name']) ?></a>
      </h4>

      <p class="small muted" style="margin-bottom:.7rem">
        <i class="fa fa-map-marker"></i>
        <?= e(place_line($s) ?: 'Liberia') ?>
        <?php if (!empty($s['sector'])): ?><br><?= e($s['sector']) ?><?php endif; ?>
      </p>

      <?php if (!empty($s['description'])): ?>
        <p style="font-size:.88rem"><?= e(excerpt($s['description'], 95)) ?></p>
      <?php endif; ?>

      <p class="small muted mb-2">
        <strong style="color:var(--green)"><?= (int) ($s['product_count'] ?? 0) ?></strong>
        <?= (int) ($s['product_count'] ?? 0) === 1 ? 'product' : 'products' ?> listed
      </p>

      <a class="btn btn-sm btn-outline" href="<?= e($link) ?>">Visit shop</a>
    </article>
    <?php
}

/** The checkout / cart progress strip. */
function checkout_steps(string $current): void
{
    $steps = ['cart' => 'Your cart', 'checkout' => 'Delivery &amp; payment', 'done' => 'Confirmation'];
    $keys  = array_keys($steps);
    $atIdx = array_search($current, $keys, true);
    ?>
    <div class="steps">
      <?php foreach ($keys as $i => $key): ?>
        <div class="step <?= $i < $atIdx ? 'done' : ($i === $atIdx ? 'current' : '') ?>">
          <i><?= $i < $atIdx ? '<span class="fa fa-check"></span>' : ($i + 1) ?></i>
          <span><?= $steps[$key] ?></span>
        </div>
      <?php endforeach; ?>
    </div>
    <?php
}

/**
 * A small progress track for an order: placed, accepted, on its way, delivered.
 * A cancelled order shows a single stopped marker instead.
 */
function order_track(string $status): string
{
    if ($status === 'cancelled') {
        return '<div class="track track-stopped">'
             . '<span class="track-step done"><i class="fa fa-times"></i>'
             . '<em>Cancelled</em></span></div>';
    }

    $steps = [
        'pending'    => ['Placed',     'fa-shopping-basket'],
        'processing' => ['Accepted',   'fa-check'],
        'shipped'    => ['On its way', 'fa-truck'],
        'delivered'  => ['Delivered',  'fa-home'],
    ];

    $order = array_keys($steps);
    $at    = array_search($status, $order, true);
    $at    = $at === false ? 0 : $at;

    $html = '<div class="track">';
    foreach ($order as $i => $key) {
        [$label, $icon] = $steps[$key];
        $state = $i < $at ? 'done' : ($i === $at ? 'now' : '');
        $html .= '<span class="track-step ' . $state . '">'
               . '<i class="fa ' . $icon . '"></i>'
               . '<em>' . e($label) . '</em></span>';
    }
    return $html . '</div>';
}

/**
 * One property card for the real estate grids.
 * Expects the row shape returned by find_properties().
 */
function property_card(array $p): void
{
    require_once __DIR__ . '/realestate.php';

    $link = url('property.php?slug=' . urlencode($p['slug']));
    $sold = ($p['status'] ?? '') === 'sold';
    $spec = array_filter([
        !empty($p['bedrooms'])  ? (int) $p['bedrooms'] . ' bed'  : '',
        !empty($p['bathrooms']) ? (int) $p['bathrooms'] . ' bath' : '',
        !empty($p['size_sqm'])  ? number_format((int) $p['size_sqm']) . ' m²' : '',
    ], 'strlen');
    ?>
    <article class="property-card<?= $sold ? ' is-sold' : '' ?>">
      <a class="property-media" href="<?= e($link) ?>">
        <img src="<?= e(property_thumb_url($p['image'] ?? null)) ?>"
             alt="<?= e($p['title']) ?>" loading="lazy">
        <span class="property-tags">
          <span class="tag <?= ($p['listing_type'] ?? 'sale') === 'rent' ? 'tag-rent' : 'tag-sale' ?>">
            <?= e(property_status_label($p)) ?>
          </span>
          <?php if (!empty($p['featured']) && !$sold): ?>
            <span class="tag tag-feature">Featured</span>
          <?php endif; ?>
        </span>
        <?php if ((int) ($p['photo_count'] ?? 0) > 1): ?>
          <span class="property-shots">
            <i class="fa fa-camera"></i> <?= (int) $p['photo_count'] ?>
          </span>
        <?php endif; ?>
      </a>

      <div class="property-body">
        <span class="property-kind"><?= e($p['property_kind'] ?: 'Property') ?></span>
        <h3 class="property-title"><a href="<?= e($link) ?>"><?= e($p['title']) ?></a></h3>

        <?php $where = property_where($p); ?>
        <?php if ($where !== ''): ?>
          <p class="property-where"><i class="fa fa-map-marker"></i> <?= e($where) ?></p>
        <?php endif; ?>

        <?php if ($spec): ?>
          <ul class="property-spec">
            <?php foreach ($spec as $bit): ?><li><?= e($bit) ?></li><?php endforeach; ?>
          </ul>
        <?php endif; ?>

        <div class="property-foot">
          <span class="property-price"><?= e(property_price($p)) ?></span>
          <a class="btn btn-sm btn-outline" href="<?= e($link) ?>">View</a>
        </div>
      </div>
    </article>
    <?php
}

/**
 * The photo carousel on a property page. Works without JavaScript: the
 * slides are a scrollable strip, and the buttons only enhance it.
 */
function property_carousel(array $photos, string $title): void
{
    if (!$photos) {
        ?>
        <div class="carousel carousel-empty">
          <img src="<?= e(asset('img/placeholder.svg')) ?>" alt="<?= e($title) ?>">
        </div>
        <?php
        return;
    }

    $n  = count($photos);
    $id = 'car' . substr(md5($title . $n), 0, 6);
    ?>
    <div class="carousel" id="<?= e($id) ?>" data-carousel
         role="group" aria-roledescription="carousel" aria-label="Photographs of <?= e($title) ?>">

      <div class="carousel-track" data-carousel-track>
        <?php foreach ($photos as $i => $ph): ?>
          <figure class="carousel-slide" data-carousel-slide
                  role="group" aria-roledescription="slide"
                  aria-label="Photograph <?= $i + 1 ?> of <?= $n ?>">
            <img src="<?= e(property_image_url($ph['file'])) ?>"
                 alt="<?= e($ph['caption'] ?: ($title . ' — photograph ' . ($i + 1))) ?>"
                 loading="<?= $i === 0 ? 'eager' : 'lazy' ?>">
            <?php if (!empty($ph['caption'])): ?>
              <figcaption><?= e($ph['caption']) ?></figcaption>
            <?php endif; ?>
          </figure>
        <?php endforeach; ?>
      </div>

      <?php if ($n > 1): ?>
        <button class="carousel-arrow prev" type="button" data-carousel-prev
                aria-controls="<?= e($id) ?>" aria-label="Previous photograph">
          <i class="fa fa-angle-left"></i>
        </button>
        <button class="carousel-arrow next" type="button" data-carousel-next
                aria-controls="<?= e($id) ?>" aria-label="Next photograph">
          <i class="fa fa-angle-right"></i>
        </button>

        <span class="carousel-count" data-carousel-count aria-live="polite">1 / <?= $n ?></span>

        <div class="carousel-dots" role="tablist" aria-label="Choose a photograph">
          <?php foreach ($photos as $i => $ph): ?>
            <button class="carousel-dot<?= $i === 0 ? ' active' : '' ?>" type="button"
                    role="tab" data-carousel-dot="<?= $i ?>"
                    aria-selected="<?= $i === 0 ? 'true' : 'false' ?>"
                    aria-label="Photograph <?= $i + 1 ?>"></button>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>

    <?php if ($n > 1): ?>
      <div class="carousel-thumbs" data-carousel-thumbs>
        <?php foreach ($photos as $i => $ph): ?>
          <button class="carousel-thumb<?= $i === 0 ? ' active' : '' ?>" type="button"
                  data-carousel-dot="<?= $i ?>" aria-label="Photograph <?= $i + 1 ?>">
            <img src="<?= e(property_thumb_url($ph['file'])) ?>" alt="" loading="lazy">
          </button>
        <?php endforeach; ?>
      </div>
    <?php endif;
}

/**
 * The country and county pair, as used by every form that asks where
 * somebody is.
 *
 * The county list is rendered on the server for whichever country is already
 * chosen, so the field is usable with no JavaScript at all; site.js then
 * refetches the list when the country changes and relabels the field to the
 * term that country uses - "County" in Liberia, "State" in Nigeria.
 *
 * $v        the posted or stored values: country_code, region_code
 * $errors   keyed the same way
 * $required ask for a county as well as a country
 */
function place_fields(array $v, array $errors = [], bool $required = true): void
{
    $cc    = strtoupper(trim((string) ($v['country_code'] ?? '')));
    $rc    = trim((string) ($v['region_code'] ?? ''));
    $label = region_label($cc);
    $list  = regions_of($cc);
    $star  = $required ? ' <span class="req">*</span>' : '';
?>
  <div class="field-row">
    <div class="field">
      <label for="country_code">Country<?= $star ?></label>
      <select id="country_code" name="country_code" data-country-select
              <?= $required ? 'required' : '' ?>
              class="<?= isset($errors['country_code']) ? 'input-error' : '' ?>">
        <option value="">Choose your country</option>
        <?php foreach (all_countries() as $c): ?>
          <option value="<?= e($c['code']) ?>" <?= $c['code'] === $cc ? 'selected' : '' ?>>
            <?= e($c['name']) ?></option>
        <?php endforeach; ?>
      </select>
      <?php if (isset($errors['country_code'])): ?>
        <div class="error-text"><?= e($errors['country_code']) ?></div>
      <?php endif; ?>
    </div>

    <div class="field">
      <label for="region_code" data-region-label><?= e($label) ?><?= $star ?></label>
      <select id="region_code" name="region_code" data-region-select
              data-label="<?= e($label) ?>"
              <?= $required ? 'required' : '' ?>
              <?= $cc === '' ? 'disabled' : '' ?>
              class="<?= isset($errors['region_code']) ? 'input-error' : '' ?>">
        <option value="">
          <?= $cc === '' ? 'Choose a country first' : 'Choose your ' . e(strtolower($label)) ?>
        </option>
        <?php foreach ($list as $r): ?>
          <option value="<?= e($r['code']) ?>" <?= $r['code'] === $rc ? 'selected' : '' ?>>
            <?= e($r['name']) ?></option>
        <?php endforeach; ?>
      </select>
      <?php if (isset($errors['region_code'])): ?>
        <div class="error-text"><?= e($errors['region_code']) ?></div>
      <?php endif; ?>
    </div>
  </div>
<?php
}
