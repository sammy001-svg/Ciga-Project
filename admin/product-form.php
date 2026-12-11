<?php
/**
 * Add an official CIGA product or edit an existing listing from the admin portal.
 * Any product created here is saved with seller_id = NULL (automatically a CIGA product).
 */

require __DIR__ . '/_nav.php';

$id      = (int) input('id');
$editing = false;
$product = null;

if ($id) {
    $product = one(
        'SELECT p.*, s.shop_name FROM products p LEFT JOIN sellers s ON s.id=p.seller_id WHERE p.id=?',
        [$id]
    );
    if (!$product) {
        flash('We could not find that product.', 'error');
        redirect('admin/products.php');
    }
    $editing = true;
}

$isCiga = !$editing || empty($product['seller_id']);
$cats   = all("SELECT id,name FROM categories WHERE status='active' ORDER BY sort,name");
$units  = product_units();

$defaultLoc = address_short() ?: 'Monrovia, Liberia';
$v          = product_form_defaults($product, $defaultLoc);
$errors     = [];

/* ------------------------------------------------------- delete one image */

if (is_post() && !empty($_POST['del_image'])) {
    csrf_check();
    $imgId = (int) $_POST['del_image'];
    $img   = $editing ? one('SELECT * FROM product_images WHERE id=? AND product_id=?', [$imgId, $id]) : null;
    if ($img) {
        delete_upload($img['file'], 'products');
        q('DELETE FROM product_images WHERE id=?', [$imgId]);
        flash('That image has been removed.', 'success');
    }
    redirect('admin/product-form.php?id=' . $id);
}

/* ------------------------------------------------------------------- save */

if (is_post() && input('action') === 'save') {
    csrf_check();

    foreach (array_keys($v) as $k) {
        if ($k === 'featured') {
            $v['featured'] = !empty($_POST['featured']) ? '1' : '0';
        } else {
            $v[$k] = input($k);
        }
    }

    [$errors, $newFiles] = product_validate_and_upload($v, false);

    if ($errors) {
        flash('Please check the highlighted fields below.', 'error');
    } else {
        $allowedStatuses = $editing ? ['approved', 'pending', 'rejected', 'disabled'] : ['approved', 'disabled'];
        $status          = in_array($v['status'], $allowedStatuses, true) ? $v['status'] : 'approved';

        $data             = product_build_payload($v);
        $data['status']   = $status;
        $data['featured'] = $v['featured'] === '1' ? 1 : 0;

        if ($editing) {
            if ($status === 'approved') {
                $data['reject_reason'] = null;
            }
            if ($data['name'] !== $product['name']) {
                $data['slug'] = unique_slug('products', $data['name'], $id);
            }
            update('products', $data, 'id=?', [$id]);
            $productId = $id;
            log_activity('product_update', 'Updated listing "' . $data['name'] . '"');
            flash('“' . $data['name'] . '” has been updated.', 'success');
        } else {
            // Products added from the admin portal are always official CIGA products.
            $data['seller_id']  = null;
            $data['slug']       = unique_slug('products', $data['name']);
            $data['created_at'] = date('Y-m-d H:i:s');
            $productId          = insert('products', $data);
            log_activity('product_create', 'Added CIGA product "' . $data['name'] . '"');
            flash('CIGA product “' . $data['name'] . '” has been added.', 'success');
        }

        product_attach_images($productId, $newFiles);
        redirect('admin/products.php');
    }
}

$images = $editing
    ? all('SELECT * FROM product_images WHERE product_id=? ORDER BY sort,id', [$id])
    : [];

$dashCurrent = 'products.php';
$dashTitle   = $editing ? 'Edit product' : 'Add CIGA product';
$dashSub     = $editing
    ? $product['name']
    : 'Automatically published under ' . SITE_SHORT . ' (no seller required)';
$dashActions = '<a class="btn btn-sm btn-outline" href="' . e(url('admin/products.php'))
             . '"><i class="fa fa-arrow-left"></i> All products</a>';

require __DIR__ . '/../includes/dash-header.php';
?>

<form method="post" enctype="multipart/form-data">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="save">

  <div class="dash-grid dash-grid-wide">

    <!-- ------------------------------------------------------ main fields -->
    <div>
      <div class="dash-card">
        <div class="dash-card-head">
          <h3>Product details</h3>
          <div class="right">
            <?php if ($isCiga): ?>
              <span class="badge badge-ok"><i class="fa fa-shield"></i> CIGA Product</span>
            <?php else: ?>
              <span class="badge badge-info"><?= e($product['shop_name']) ?></span>
            <?php endif; ?>
          </div>
        </div>
        <div class="dash-card-body">

          <?php if (!$editing): ?>
            <div class="alert alert-info mb-3">
              <i class="fa fa-shield"></i>
              <span>Any product added from the admin portal is automatically listed as an official
                <strong><?= e(SITE_SHORT) ?></strong> product with no third-party seller or commission.</span>
            </div>
          <?php endif; ?>

          <div class="field">
            <label for="name">Product name <span class="req">*</span></label>
            <input id="name" name="name" required
                   class="<?= isset($errors['name']) ? 'input-error' : '' ?>"
                   placeholder="e.g. Parboiled Rice — 25kg bag"
                   value="<?= e($v['name']) ?>">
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
              <label for="sku">SKU / reference <span class="muted">(optional)</span></label>
              <input id="sku" name="sku" value="<?= e($v['sku']) ?>"
                     placeholder="e.g. CIGA-001">
            </div>
          </div>

          <div class="field">
            <label for="short_desc">One-line summary <span class="req">*</span></label>
            <input id="short_desc" name="short_desc" required maxlength="400"
                   class="<?= isset($errors['short_desc']) ? 'input-error' : '' ?>"
                   placeholder="The single sentence buyers see in the listing."
                   value="<?= e($v['short_desc']) ?>">
            <?php if (isset($errors['short_desc'])): ?>
              <div class="error-text"><?= e($errors['short_desc']) ?></div>
            <?php endif; ?>
          </div>

          <div class="field">
            <label for="description">Full description</label>
            <textarea id="description" name="description" style="min-height:190px"
                      placeholder="Specifications, grade, packaging, delivery terms — anything a buyer should know."><?= e($v['description']) ?></textarea>
            <p class="hint">Leave a blank line between paragraphs.</p>
          </div>
        </div>
      </div>

      <!-- photos -->
      <div class="dash-card">
        <div class="dash-card-head">
          <h3>Photos<small>The first image is shown on product cards</small></h3>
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
              <span class="muted">(optional)</span>
            </label>
            <input id="images" name="images[]" type="file" accept="image/*" multiple
                   data-preview="imgPreview"
                   class="<?= isset($errors['images']) ? 'input-error' : '' ?>">
            <p class="hint">JPG, PNG or WebP, up to
               <?= round(MAX_UPLOAD_BYTES / 1048576, 1) ?> MB each.</p>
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
        <div class="dash-card-head"><h3>Price, stock &amp; publishing</h3></div>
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
            <label for="location">Location</label>
            <input id="location" name="location" value="<?= e($v['location']) ?>"
                   placeholder="Town or district">
          </div>

          <div class="field">
            <label for="status">Visibility</label>
            <select id="status" name="status">
              <option value="approved" <?= $v['status'] === 'approved' ? 'selected' : '' ?>>
                Live on marketplace
              </option>
              <?php if ($editing): ?>
                <option value="pending" <?= $v['status'] === 'pending' ? 'selected' : '' ?>>
                  Awaiting approval
                </option>
                <option value="rejected" <?= $v['status'] === 'rejected' ? 'selected' : '' ?>>
                  Sent back
                </option>
              <?php endif; ?>
              <option value="disabled" <?= $v['status'] === 'disabled' ? 'selected' : '' ?>>
                Hidden
              </option>
            </select>
          </div>

          <label class="check">
            <input type="checkbox" name="featured" value="1"
                   <?= $v['featured'] === '1' ? 'checked' : '' ?>>
            <span><strong>Feature on the home page</strong><br>
              <span class="small muted">Pin to the featured products row.</span></span>
          </label>
        </div>

        <div class="dash-card-foot" style="flex-direction:column;align-items:stretch">
          <button class="btn btn-block" type="submit">
            <i class="fa fa-check"></i>
            <?= $editing ? 'Save changes' : 'Publish CIGA product' ?>
          </button>
          <a class="btn btn-sm btn-outline btn-block" href="<?= e(url('admin/products.php')) ?>">
            Cancel
          </a>
        </div>
      </div>
    </div>
  </div>
</form>

<?php require __DIR__ . '/../includes/dash-footer.php'; ?>

