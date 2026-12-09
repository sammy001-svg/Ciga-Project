<?php
/**
 * Post a new product or edit one of your own.
 */

require __DIR__ . '/_nav.php';

$id      = (int) input('id');
$editing = false;
$product = null;

if ($id) {
    $product = one('SELECT * FROM products WHERE id=? AND seller_id=?', [$id, $sellerId]);
    if (!$product) {
        flash('We could not find that product in your shop.', 'error');
        redirect('seller/products.php');
    }
    $editing = true;
}

// A new listing has to fit inside the package. Editing one you already have
// never does, so an over-cap shop can still correct its own listings.
if (!$editing && !can_post_product($seller, $capWhy)) {
    flash($capWhy, 'warn');
    redirect(subscription_ok($seller) ? 'pricing.php' : 'subscription.php');
}

$cats = all("SELECT id,name FROM categories WHERE status='active' ORDER BY sort,name");

$v = [
    'name'        => $product['name']        ?? '',
    'category_id' => $product['category_id'] ?? '',
    'sku'         => $product['sku']         ?? '',
    'short_desc'  => $product['short_desc']  ?? '',
    'description' => $product['description'] ?? '',
    'price'       => $product['price']       ?? '',
    'sale_price'  => (float) ($product['sale_price'] ?? 0) > 0 ? $product['sale_price'] : '',
    'unit'        => $product['unit']        ?? 'piece',
    'stock'       => $product['stock']       ?? '',
    'min_order'   => $product['min_order']   ?? 1,
    'location'    => $product['location']    ?? ($seller['city'] ?? ''),
];
$errors = [];

$units = ['piece', 'kg', 'tonne', 'bag', 'litre', 'metre', 'box', 'carton', 'bundle',
          'head', 'dozen', 'pack', 'set', 'hour', 'day', 'service'];

/* ------------------------------------------------------- delete one image */

if (is_post() && !empty($_POST['del_image'])) {
    csrf_check();
    $imgId = (int) $_POST['del_image'];
    $img   = one('SELECT pi.* FROM product_images pi JOIN products p ON p.id=pi.product_id
                   WHERE pi.id=? AND p.seller_id=?', [$imgId, $sellerId]);
    if ($img) {
        delete_upload($img['file'], 'products');
        q('DELETE FROM product_images WHERE id=?', [$imgId]);
        flash('That image has been removed.', 'success');
    }
    redirect('seller/product-form.php?id=' . $id);
}

/* ------------------------------------------------------------------- save */

if (is_post() && input('action') === 'save') {
    csrf_check();

    foreach (array_keys($v) as $k) {
        $v[$k] = input($k);
    }

    if (mb_strlen(trim($v['name'])) < 3)              $errors['name']  = 'Give the product a clear name.';
    if (!is_numeric($v['price']) || (float) $v['price'] <= 0)
                                                      $errors['price'] = 'Give a price greater than zero.';
    if ($v['sale_price'] !== '' && (float) $v['sale_price'] >= (float) $v['price'])
                                                      $errors['sale_price'] = 'The sale price must be below the normal price.';
    if ($v['stock'] === '' || (int) $v['stock'] < 0)   $errors['stock'] = 'Give the quantity you have available.';
    if (mb_strlen(trim($v['short_desc'])) < 10)       $errors['short_desc'] = 'Write a one-line summary buyers will see in the listing.';

    // Collect any new uploads before writing, so a bad file stops the save.
    $newFiles = [];
    foreach (files_list('images') as $f) {
        $stored = save_image($f, 'products', $imgErr);
        if (!$stored) {
            $errors['images'] = $imgErr;
            break;
        }
        $newFiles[] = $stored;
    }

    $existingImages = $editing
        ? (int) val('SELECT COUNT(*) FROM product_images WHERE product_id=?', [$id], 0)
        : 0;

    if (!$editing && !$newFiles && !isset($errors['images'])) {
        $errors['images'] = 'Please add at least one photo — listings with a photo sell far better.';
    }

    if ($errors) {
        // Nothing is saved, so discard any file we already moved.
        foreach ($newFiles as $f) {
            delete_upload($f, 'products');
        }
        flash('Please check the highlighted fields below.', 'error');

    } else {
        $auto = setting('auto_approve_products', '0') === '1';

        $data = [
            'category_id' => $v['category_id'] !== '' ? (int) $v['category_id'] : null,
            'name'        => mb_substr(trim($v['name']), 0, 200),
            'sku'         => mb_substr($v['sku'], 0, 80) ?: null,
            'short_desc'  => mb_substr(trim($v['short_desc']), 0, 400),
            'description' => mb_substr($v['description'], 0, 20000),
            'price'       => round((float) $v['price'], 2),
            'sale_price'  => $v['sale_price'] !== '' ? round((float) $v['sale_price'], 2) : 0,
            'unit'        => in_array($v['unit'], $units, true) ? $v['unit'] : 'piece',
            'stock'       => max(0, (int) $v['stock']),
            'min_order'   => max(1, (int) $v['min_order']),
            'location'    => mb_substr($v['location'], 0, 140),
            'updated_at'  => date('Y-m-d H:i:s'),
        ];

        if ($editing) {
            // An edit goes back for approval unless auto-approval is on.
            $data['status'] = $auto ? 'approved' : 'pending';
            $data['reject_reason'] = null;
            if ($data['name'] !== $product['name']) {
                $data['slug'] = unique_slug('products', $data['name'], $id);
            }
            update('products', $data, 'id=? AND seller_id=?', [$id, $sellerId]);
            $productId = $id;
            log_activity('product_update', 'Updated product "' . $data['name'] . '"');

        } else {
            $data['seller_id']  = $sellerId;
            $data['slug']       = unique_slug('products', $data['name']);
            $data['status']     = $auto ? 'approved' : 'pending';
            $data['created_at'] = date('Y-m-d H:i:s');
            $productId = insert('products', $data);
            log_activity('product_create', 'Posted product "' . $data['name'] . '"');

            send_mail(
                MAIL_ADMIN,
                'New listing to review — ' . $data['name'],
                '<p><strong>' . e($seller['shop_name']) . '</strong> posted a new product:</p>'
                . '<p><strong>' . e($data['name']) . '</strong><br>'
                . e(money($data['price'])) . ' per ' . e($data['unit'])
                . ' · ' . (int) $data['stock'] . ' in stock</p>'
                . '<p>' . e($data['short_desc']) . '</p>'
                . '<p>Review it under <strong>Admin &rarr; Products</strong>.</p>'
            );
        }

        $sort = (int) val('SELECT COALESCE(MAX(sort),0) FROM product_images WHERE product_id=?',
                          [$productId], 0);
        foreach ($newFiles as $f) {
            insert('product_images', [
                'product_id' => $productId,
                'file'       => $f,
                'sort'       => ++$sort,
            ]);
        }

        flash($auto
            ? ($editing ? 'Your changes are live.' : 'Your product is live on the marketplace.')
            : ($editing
                ? 'Your changes have been saved and sent for approval.'
                : 'Your product has been posted and is waiting for approval — usually a few hours.'),
            'success');

        redirect('seller/products.php');
    }
}

$images = $editing
    ? all('SELECT * FROM product_images WHERE product_id=? ORDER BY sort,id', [$id])
    : [];

$dashTitle = $editing ? 'Edit product' : 'Post a product';
$dashSub   = $editing ? $product['name'] : 'It goes live once our team has checked it';
$dashActions = '<a class="btn btn-sm btn-outline" href="' . e(url('seller/products.php'))
             . '"><i class="fa fa-arrow-left"></i> Back to my products</a>';

require __DIR__ . '/../includes/dash-header.php';
?>

<form method="post" enctype="multipart/form-data">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="save">

  <div class="dash-grid dash-grid-wide">

    <!-- ------------------------------------------------------ main fields -->
    <div>
      <div class="dash-card">
        <div class="dash-card-head"><h3>What are you selling?</h3></div>
        <div class="dash-card-body">

          <div class="field">
            <label for="name">Product name <span class="req">*</span></label>
            <input id="name" name="name" required
                   class="<?= isset($errors['name']) ? 'input-error' : '' ?>"
                   placeholder="e.g. White maize, grade 1, 50 kg bag"
                   value="<?= e($v['name']) ?>">
            <p class="hint">Say exactly what it is. Buyers search on these words.</p>
            <?php if (isset($errors['name'])): ?>
              <div class="error-text"><?= e($errors['name']) ?></div>
            <?php endif; ?>
          </div>

          <div class="field-row">
            <div class="field">
              <label for="category_id">Category</label>
              <select id="category_id" name="category_id">
                <option value="">Choose a category…</option>
                <?php foreach ($cats as $c): ?>
                  <option value="<?= (int) $c['id'] ?>"
                    <?= (int) $v['category_id'] === (int) $c['id'] ? 'selected' : '' ?>>
                    <?= e($c['name']) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="field">
              <label for="sku">Your reference <span class="muted">(optional)</span></label>
              <input id="sku" name="sku" value="<?= e($v['sku']) ?>"
                     placeholder="Your own stock code">
            </div>
          </div>

          <div class="field">
            <label for="short_desc">One-line summary <span class="req">*</span></label>
            <input id="short_desc" name="short_desc" required maxlength="400"
                   class="<?= isset($errors['short_desc']) ? 'input-error' : '' ?>"
                   placeholder="The single sentence that makes a buyer click."
                   value="<?= e($v['short_desc']) ?>">
            <?php if (isset($errors['short_desc'])): ?>
              <div class="error-text"><?= e($errors['short_desc']) ?></div>
            <?php endif; ?>
          </div>

          <div class="field">
            <label for="description">Full description</label>
            <textarea id="description" name="description" style="min-height:190px"
                      placeholder="Quality, grade, packaging, where it was produced, delivery terms, minimum quantities — anything a buyer would ask you on the phone."><?= e($v['description']) ?></textarea>
            <p class="hint">Leave a blank line between paragraphs.</p>
          </div>
        </div>
      </div>

      <!-- photos -->
      <div class="dash-card">
        <div class="dash-card-head">
          <h3>Photos<small>The first image is the one buyers see in the listing</small></h3>
        </div>
        <div class="dash-card-body">

          <?php if ($images): ?>
            <div class="img-manager mb-3">
              <?php foreach ($images as $i => $img): ?>
                <div class="img-chip">
                  <img src="<?= e(thumb_url($img['file'])) ?>" alt="">
                  <?php if ($i === 0): ?><span class="img-main">Main</span><?php endif; ?>
                  <button class="img-del" type="submit" formnovalidate
                          name="del_image" value="<?= (int) $img['id'] ?>"
                          title="Remove this image"
                          onclick="return confirm('Remove this image?')">
                    <i class="fa fa-times"></i>
                  </button>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>

          <div class="field">
            <label for="images">
              <?= $images ? 'Add more photos' : 'Upload photos' ?>
              <?php if (!$editing): ?><span class="req">*</span><?php endif; ?>
            </label>
            <input id="images" name="images[]" type="file" accept="image/*" multiple
                   data-preview="imgPreview"
                   class="<?= isset($errors['images']) ? 'input-error' : '' ?>">
            <p class="hint">JPG, PNG or WebP, up to
               <?= round(MAX_UPLOAD_BYTES / 1048576, 1) ?> MB each. Daylight and a plain
               background work best.</p>
            <div id="imgPreview" class="flex gap-2 mt-2 wrap-flex"></div>
            <?php if (isset($errors['images'])): ?>
              <div class="error-text"><?= e($errors['images']) ?></div>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </div>

    <!-- ----------------------------------------------------- price & stock -->
    <div>
      <div class="dash-card">
        <div class="dash-card-head"><h3>Price and stock</h3></div>
        <div class="dash-card-body">

          <div class="field">
            <label for="price">Price (<?= e(CURRENCY) ?>) <span class="req">*</span></label>
            <input id="price" name="price" type="number" min="0.01" step="0.01" required
                   class="<?= isset($errors['price']) ? 'input-error' : '' ?>"
                   value="<?= e($v['price']) ?>">
            <?php if (isset($errors['price'])): ?>
              <div class="error-text"><?= e($errors['price']) ?></div>
            <?php endif; ?>
          </div>

          <div class="field">
            <label for="sale_price">Sale price <span class="muted">(optional)</span></label>
            <input id="sale_price" name="sale_price" type="number" min="0" step="0.01"
                   class="<?= isset($errors['sale_price']) ? 'input-error' : '' ?>"
                   value="<?= e($v['sale_price']) ?>">
            <p class="hint">Set this below the normal price and the listing shows a “Sale” tag.</p>
            <?php if (isset($errors['sale_price'])): ?>
              <div class="error-text"><?= e($errors['sale_price']) ?></div>
            <?php endif; ?>
          </div>

          <div class="field">
            <label for="unit">Sold by</label>
            <select id="unit" name="unit">
              <?php foreach ($units as $u): ?>
                <option value="<?= e($u) ?>" <?= $v['unit'] === $u ? 'selected' : '' ?>>
                  per <?= e($u) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="field-row">
            <div class="field">
              <label for="stock">Quantity available <span class="req">*</span></label>
              <input id="stock" name="stock" type="number" min="0" required
                     class="<?= isset($errors['stock']) ? 'input-error' : '' ?>"
                     value="<?= e($v['stock']) ?>">
              <?php if (isset($errors['stock'])): ?>
                <div class="error-text"><?= e($errors['stock']) ?></div>
              <?php endif; ?>
            </div>
            <div class="field">
              <label for="min_order">Minimum order</label>
              <input id="min_order" name="min_order" type="number" min="1"
                     value="<?= e($v['min_order']) ?>">
            </div>
          </div>

          <div class="field">
            <label for="location">Where is it held?</label>
            <input id="location" name="location" value="<?= e($v['location']) ?>"
                   placeholder="Town or district">
            <p class="hint">Buyers use this to judge delivery time.</p>
          </div>
        </div>

        <div class="dash-card-foot" style="flex-direction:column;align-items:stretch">
          <button class="btn btn-block" type="submit">
            <i class="fa fa-check"></i>
            <?= $editing ? 'Save my changes' : 'Post this product' ?>
          </button>
          <a class="btn btn-sm btn-outline btn-block" href="<?= e(url('seller/products.php')) ?>">
            Cancel
          </a>
        </div>
      </div>

      <div class="dash-card">
        <div class="dash-card-head"><h3>Before you post</h3></div>
        <div class="dash-card-body">
          <ul class="timeline">
            <?php foreach ([
                ['fa-camera',   'A clear photo doubles enquiries'],
                ['fa-tag',      'Price per unit, not per lorry load'],
                ['fa-cubes',    'Keep the stock figure honest'],
                ['fa-check',    'Our team checks each listing before it goes live'],
                ['fa-percent',  'Commission: ' . number_format((float) ($seller['commission_rate'] ?: DEFAULT_COMMISSION), 1) . '% of each sale'],
            ] as [$icon, $text]): ?>
              <li>
                <i class="fa <?= e($icon) ?>"></i>
                <span style="flex:1;font-size:.86rem"><?= e($text) ?></span>
              </li>
            <?php endforeach; ?>
          </ul>
        </div>
      </div>
    </div>
  </div>
</form>

<?php require __DIR__ . '/../includes/dash-footer.php'; ?>
