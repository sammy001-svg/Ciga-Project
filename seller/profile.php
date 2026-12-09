<?php
/**
 * Seller shop profile: the details buyers see, plus payout preferences.
 */

require __DIR__ . '/_nav.php';
require_once __DIR__ . '/../includes/partials.php';

$errors = [];

if (is_post()) {
    csrf_check();

    $d = [
        'shop_name'      => mb_substr(input('shop_name'), 0, 160),
        'description'    => mb_substr(input('description'), 0, 2000),
        'sector'         => mb_substr(input('sector'), 0, 100),
        'phone'          => mb_substr(input('phone'), 0, 40),
        'whatsapp'       => mb_substr(input('whatsapp'), 0, 40),
        'address'        => mb_substr(input('address'), 0, 255),
        'city'           => mb_substr(input('city'), 0, 100),
        'business_reg'   => mb_substr(input('business_reg'), 0, 100),
        'payout_method'  => mb_substr(input('payout_method'), 0, 60),
        'payout_details' => mb_substr(input('payout_details'), 0, 255),
    ];

    [$cc, $cName, $rc, $rName] = resolve_place(input('country_code'), input('region_code'));
    $d['country_code'] = $cc;
    $d['country']      = $cName;
    $d['region_code']  = $rc;
    $d['region']       = $rName;

    if (mb_strlen($d['shop_name']) < 2) {
        $errors['shop_name'] = 'Your shop needs a name.';
    } elseif (one('SELECT id FROM sellers WHERE shop_name=? AND id<>?', [$d['shop_name'], $sellerId])) {
        $errors['shop_name'] = 'Another shop already uses that name.';
    }
    if (mb_strlen(preg_replace('/\D/', '', $d['phone'])) < 7) {
        $errors['phone'] = 'Buyers need a phone number that works.';
    }
    if (mb_strlen($d['description']) < 20) {
        $errors['description'] = 'Please describe your business in a sentence or two.';
    }
    if (!$cc) {
        $errors['country_code'] = 'Please choose the country you trade from.';
    } elseif (!$rc) {
        $errors['region_code'] = 'Please choose your ' . strtolower(region_label($cc)) . '.';
    }

    // Optional new logo.
    if (!empty($_FILES['logo']['name'])) {
        $newLogo = save_image($_FILES['logo'], 'shops', $logoErr);
        if (!$newLogo) {
            $errors['logo'] = $logoErr;
        } else {
            delete_upload($seller['logo'], 'shops');
            $d['logo'] = $newLogo;
        }
    }

    // Optional new banner, the wide picture across the top of the storefront.
    if (!empty($_FILES['banner']['name'])) {
        $newBanner = save_image($_FILES['banner'], 'shops', $bannerErr);
        if (!$newBanner) {
            $errors['banner'] = $bannerErr;
        } else {
            delete_upload($seller['banner'], 'shops');
            $d['banner'] = $newBanner;
        }
    }

    // Removing either picture.
    if (input('drop_logo') === '1' && empty($d['logo'])) {
        delete_upload($seller['logo'], 'shops');
        $d['logo'] = null;
    }
    if (input('drop_banner') === '1' && empty($d['banner'])) {
        delete_upload($seller['banner'], 'shops');
        $d['banner'] = null;
    }

    if (!$errors) {
        if ($d['shop_name'] !== $seller['shop_name']) {
            $d['slug'] = unique_slug('sellers', $d['shop_name'], $sellerId);
        }
        update('sellers', $d, 'id=?', [$sellerId]);
        log_activity('shop_update', 'Updated the shop profile');
        flash('Your shop profile has been saved.', 'success');
        redirect('seller/profile.php');
    }

    flash('Please check the highlighted fields below.', 'error');
    $seller = array_merge($seller, $d);
}

$sectors = array_column(all("SELECT name FROM categories WHERE status='active' ORDER BY sort"), 'name');

/*
 * How finished the shop looks to a buyer. Each item is something that makes a
 * real difference to whether somebody trusts the shop enough to order.
 */
$checklist = [
    'A shop name'            => mb_strlen(trim((string) $seller['shop_name'])) > 2,
    'A description buyers can read' => mb_strlen(trim((string) $seller['description'])) >= 60,
    'A shop logo'            => !empty($seller['logo']),
    'A banner picture'       => !empty($seller['banner']),
    'A phone number'         => mb_strlen(preg_replace('/\D/', '', (string) $seller['phone'])) >= 7,
    'A WhatsApp number'      => mb_strlen(preg_replace('/\D/', '', (string) $seller['whatsapp'])) >= 7,
    'Where you trade from'   => trim((string) $seller['city']) !== ''
                                && trim((string) $seller['address']) !== ''
                                && trim((string) ($seller['region'] ?? '')) !== '',
    'Where to send your money' => trim((string) $seller['payout_details']) !== '',
    'At least one listing'   => (int) val("SELECT COUNT(*) FROM products
                                            WHERE seller_id=? AND status='approved'",
                                          [$sellerId], 0) > 0,
];
$doneCount = count(array_filter($checklist));
$percent   = (int) round($doneCount / max(1, count($checklist)) * 100);

$place = place_line($seller) ?: 'Liberia';

$dashTitle = 'Shop profile';
$dashSub   = 'What buyers see about your business';
$dashActions = $seller['status'] === 'approved'
    ? '<a class="btn btn-sm btn-outline" target="_blank" rel="noopener" href="'
      . e(url('shop.php?slug=' . urlencode($seller['slug'])))
      . '"><i class="fa fa-external-link"></i> View my storefront</a>'
    : '';

require __DIR__ . '/../includes/dash-header.php';
?>

<!-- ------------------------------------- what a buyer sees, as they see it -->
<div class="shop-preview">
  <div class="shop-preview-banner"
       <?php if (!empty($seller['banner'])): ?>
         style="background-image:url('<?= e(upload_url($seller['banner'], 'shops')) ?>')"
       <?php endif; ?>>
    <span class="shop-preview-tag"><i class="fa fa-eye"></i> How buyers see your shop</span>
  </div>

  <div class="shop-preview-body">
    <?php if (!empty($seller['logo'])): ?>
      <img class="shop-preview-logo" src="<?= e(thumb_url($seller['logo'], 'shops')) ?>" alt="">
    <?php else: ?>
      <span class="shop-preview-logo shop-preview-initial">
        <?= e(strtoupper(mb_substr($seller['shop_name'] ?: '?', 0, 1))) ?>
      </span>
    <?php endif; ?>

    <div class="shop-preview-text">
      <h3>
        <?= e($seller['shop_name'] ?: 'Your shop name') ?>
        <?php if ($seller['status'] === 'approved'): ?>
          <span class="badge badge-ok"><i class="fa fa-check-circle"></i> Verified</span>
        <?php else: ?>
          <?= status_badge($seller['status']) ?>
        <?php endif; ?>
      </h3>
      <p class="shop-preview-meta">
        <span><i class="fa fa-map-marker"></i> <?= e($place) ?></span>
        <?php if (!empty($seller['sector'])): ?>
          <span><i class="fa fa-tag"></i> <?= e($seller['sector']) ?></span>
        <?php endif; ?>
        <span><i class="fa fa-calendar"></i>
          Since <?= e(date('F Y', strtotime($seller['created_at']))) ?></span>
      </p>
      <p class="shop-preview-about">
        <?= e(excerpt($seller['description'] ?: 'Tell buyers what your business does — '
             . 'this is the first thing they read about you.', 190)) ?>
      </p>
    </div>

    <div class="shop-preview-score">
      <div class="score-ring" style="--pct:<?= (int) $percent ?>">
        <span><?= (int) $percent ?>%</span>
      </div>
      <p class="small muted" style="margin:.5rem 0 0;text-align:center">
        <?= $doneCount ?> of <?= count($checklist) ?> done
      </p>
    </div>
  </div>

  <?php $todo = array_keys(array_filter($checklist, fn($v) => !$v)); ?>
  <?php if ($todo): ?>
    <div class="shop-preview-todo">
      <strong><i class="fa fa-list-ul"></i> Still to add:</strong>
      <?php foreach ($todo as $item): ?>
        <span class="todo-chip"><i class="fa fa-circle-o"></i> <?= e($item) ?></span>
      <?php endforeach; ?>
    </div>
  <?php else: ?>
    <div class="shop-preview-todo complete">
      <strong><i class="fa fa-check-circle"></i> Your shop profile is complete.</strong>
      <span class="small">Buyers can see everything they need to trust you with an order.</span>
    </div>
  <?php endif; ?>
</div>

<form method="post" enctype="multipart/form-data">
  <?= csrf_field() ?>

  <div class="dash-grid dash-grid-wide">
    <div>
      <!-- ----------------------------------------------------- public info -->
      <div class="dash-card">
        <div class="dash-card-head">
          <h3>Your shop on the marketplace</h3>
          <div class="right"><?= status_badge($seller['status']) ?></div>
        </div>
        <div class="dash-card-body">

          <div class="field">
            <label for="shop_name">Shop name <span class="req">*</span></label>
            <input id="shop_name" name="shop_name" required
                   class="<?= isset($errors['shop_name']) ? 'input-error' : '' ?>"
                   value="<?= e($seller['shop_name']) ?>">
            <p class="hint">Changing this changes your shop's web address.</p>
            <?php if (isset($errors['shop_name'])): ?>
              <div class="error-text"><?= e($errors['shop_name']) ?></div>
            <?php endif; ?>
          </div>

          <div class="field-row">
            <div class="field">
              <label for="sector">Main sector</label>
              <select id="sector" name="sector">
                <option value="">Not specified</option>
                <?php foreach ($sectors as $s): ?>
                  <option value="<?= e($s) ?>" <?= $seller['sector'] === $s ? 'selected' : '' ?>>
                    <?= e($s) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="field">
              <label for="business_reg">Business registration number</label>
              <input id="business_reg" name="business_reg" value="<?= e($seller['business_reg']) ?>">
            </div>
          </div>

          <div class="field">
            <label for="description">About your business <span class="req">*</span></label>
            <textarea id="description" name="description" required
                      class="<?= isset($errors['description']) ? 'input-error' : '' ?>"><?= e($seller['description']) ?></textarea>
            <p class="hint">This appears at the top of your shop page.</p>
            <?php if (isset($errors['description'])): ?>
              <div class="error-text"><?= e($errors['description']) ?></div>
            <?php endif; ?>
          </div>

          <div class="pic-fields">

            <!-- logo -->
            <div class="field pic-field">
              <label for="logo">Shop logo</label>
              <div class="pic-drop">
                <?php if ($seller['logo']): ?>
                  <img class="pic-logo" src="<?= e(thumb_url($seller['logo'], 'shops')) ?>" alt="">
                <?php else: ?>
                  <span class="pic-logo pic-initial">
                    <?= e(strtoupper(mb_substr($seller['shop_name'] ?: '?', 0, 1))) ?>
                  </span>
                <?php endif; ?>
                <div class="pic-drop-text">
                  <input id="logo" name="logo" type="file" accept="image/*" data-preview="logoPrev">
                  <p class="hint">A square picture works best — your sign, your produce or your
                     logo. Up to <?= round(MAX_UPLOAD_BYTES / 1048576, 1) ?> MB.</p>
                  <?php if ($seller['logo']): ?>
                    <label class="check small">
                      <input type="checkbox" name="drop_logo" value="1">
                      <span>Remove the current logo</span>
                    </label>
                  <?php endif; ?>
                </div>
              </div>
              <div id="logoPrev" class="flex gap-2"></div>
              <?php if (isset($errors['logo'])): ?>
                <div class="error-text"><?= e($errors['logo']) ?></div>
              <?php endif; ?>
            </div>

            <!-- banner -->
            <div class="field pic-field">
              <label for="banner">Banner picture</label>
              <div class="pic-drop">
                <?php if (!empty($seller['banner'])): ?>
                  <img class="pic-banner" src="<?= e(thumb_url($seller['banner'], 'shops')) ?>" alt="">
                <?php else: ?>
                  <span class="pic-banner pic-empty"><i class="fa fa-picture-o"></i></span>
                <?php endif; ?>
                <div class="pic-drop-text">
                  <input id="banner" name="banner" type="file" accept="image/*"
                         data-preview="bannerPrev">
                  <p class="hint">A wide photograph across the top of your shop page.
                     About 1600 by 500 looks best.</p>
                  <?php if (!empty($seller['banner'])): ?>
                    <label class="check small">
                      <input type="checkbox" name="drop_banner" value="1">
                      <span>Remove the current banner</span>
                    </label>
                  <?php endif; ?>
                </div>
              </div>
              <div id="bannerPrev" class="flex gap-2"></div>
              <?php if (isset($errors['banner'])): ?>
                <div class="error-text"><?= e($errors['banner']) ?></div>
              <?php endif; ?>
            </div>
          </div>
        </div>
      </div>

      <!-- ------------------------------------------------------- contact -->
      <div class="dash-card">
        <div class="dash-card-head"><h3>How buyers reach you</h3></div>
        <div class="dash-card-body">

          <div class="field-row">
            <div class="field">
              <label for="phone">Phone number <span class="req">*</span></label>
              <input id="phone" name="phone" type="tel" required
                     class="<?= isset($errors['phone']) ? 'input-error' : '' ?>"
                     value="<?= e($seller['phone']) ?>">
              <?php if (isset($errors['phone'])): ?>
                <div class="error-text"><?= e($errors['phone']) ?></div>
              <?php endif; ?>
            </div>
            <div class="field">
              <label for="whatsapp">WhatsApp number</label>
              <input id="whatsapp" name="whatsapp" type="tel" value="<?= e($seller['whatsapp']) ?>">
            </div>
          </div>

          <div class="field">
            <label for="address">Street address</label>
            <input id="address" name="address" value="<?= e($seller['address']) ?>">
          </div>

          <?php place_fields($seller, $errors); ?>

          <div class="field">
            <label for="city">Town / city</label>
            <input id="city" name="city" value="<?= e($seller['city']) ?>">
          </div>
        </div>
      </div>

      <!-- -------------------------------------------------------- payouts -->
      <div class="dash-card">
        <div class="dash-card-head">
          <h3>Payout details<small>Only our finance team sees these</small></h3>
        </div>
        <div class="dash-card-body">
          <div class="field-row">
            <div class="field">
              <label for="payout_method">Preferred method</label>
              <select id="payout_method" name="payout_method">
                <?php foreach ([
                    'mobile_money' => 'Mobile money',
                    'bank'         => 'Bank transfer',
                    'cash'         => 'Cash at our office',
                ] as $k => $label): ?>
                  <option value="<?= e($k) ?>"
                    <?= $seller['payout_method'] === $k ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="field">
              <label for="payout_details">Account name and number</label>
              <input id="payout_details" name="payout_details"
                     value="<?= e($seller['payout_details']) ?>"
                     placeholder="e.g. Orange Money — 0777…">
            </div>
          </div>
        </div>
        <div class="dash-card-foot">
          <button class="btn" type="submit"><i class="fa fa-save"></i> Save my shop profile</button>
          <?php if ($seller['status'] === 'approved'): ?>
            <a class="btn btn-sm btn-outline" target="_blank" rel="noopener"
               href="<?= e(url('shop.php?slug=' . urlencode($seller['slug']))) ?>">
              <i class="fa fa-external-link"></i> See my shop as a buyer does
            </a>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <!-- ------------------------------------------------------- side panel -->
    <div>
      <div class="dash-card">
        <div class="dash-card-head"><h3>Your account</h3></div>
        <div class="dash-card-body">
          <div class="summary-row"><span>Shop status</span><span><?= status_badge($seller['status']) ?></span></div>
          <div class="summary-row"><span>Commission</span>
            <span><?= e(number_format((float) ($seller['commission_rate'] ?: DEFAULT_COMMISSION), 1)) ?>%</span></div>
          <div class="summary-row"><span>Joined</span><span><?= e(date_nice($seller['created_at'])) ?></span></div>
          <?php if ($seller['approved_at']): ?>
            <div class="summary-row"><span>Approved</span><span><?= e(date_nice($seller['approved_at'])) ?></span></div>
          <?php endif; ?>
          <div class="summary-row"><span>Products</span>
            <span><?= number_format((int) val('SELECT COUNT(*) FROM products WHERE seller_id=?', [$sellerId], 0)) ?></span></div>

          <hr style="margin:1.3rem 0">

          <p class="small muted">Your sign-in email and password are managed on your account
             page, not here.</p>
          <a class="btn btn-sm btn-outline btn-block" href="<?= e(url('account.php')) ?>">
            <i class="fa fa-user-o"></i> Account settings
          </a>
        </div>
      </div>

      <div class="dash-card">
        <div class="dash-card-head"><h3>Selling well</h3></div>
        <div class="dash-card-body">
          <ul class="timeline">
            <?php foreach ([
                ['fa-camera',  'Put a real photo on every listing.'],
                ['fa-clock-o', 'Accept orders the same day you get them.'],
                ['fa-cubes',   'Keep stock numbers current so buyers are not disappointed.'],
                ['fa-comments-o', 'Answer the phone — most buyers call before they order again.'],
            ] as [$icon, $tip]): ?>
              <li><i class="fa <?= e($icon) ?>"></i>
                <span style="flex:1;font-size:.86rem"><?= e($tip) ?></span></li>
            <?php endforeach; ?>
          </ul>
        </div>
      </div>
    </div>
  </div>
</form>

<?php require __DIR__ . '/../includes/dash-footer.php'; ?>
