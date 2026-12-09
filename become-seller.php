<?php
/**
 * Seller application. Creates the `sellers` row; an administrator approves it
 * before the shop and its products appear on the marketplace.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/partials.php';

// Not signed in: show the pitch and send them to register as a seller.
if (!logged_in()) {
    $pageTitle = 'Sell with us — ' . SITE_SHORT . ' Marketplace';
    $barTitle  = 'Sell with us';
    $crumbs    = ['Sell with us' => null];
    require __DIR__ . '/includes/header.php';
    ?>
    <section class="section">
      <div class="wrap">
        <div class="split">
          <div>
            <span class="eyebrow">For businesses</span>
            <h2>Reach buyers across Liberia and the region</h2>
            <p class="lead">Listing on the <?= e(SITE_SHORT) ?> marketplace is free. Register your
               business, post what you sell, and we put it in front of buyers looking for exactly
               that.</p>

            <?php
            $cheapest = null;
            foreach (active_packages() as $p) {
                $m = (float) $p['price_monthly'];
                if ($m > 0 && ($cheapest === null || $m < $cheapest)) { $cheapest = $m; }
            }
            $pitch = [
                ['fa-dashboard',    'Your own dashboard',    'Manage products, stock, orders and payouts in one place.'],
                ['fa-shield',       'Verified seller badge', 'Buyers see that our team has checked your business.'],
                ['fa-truck',        'Logistics support',     'Our own logistics division can move your goods when you need it.'],
            ];
            array_unshift($pitch, subs_enabled() && $cheapest !== null
                ? ['fa-tags', 'Packages from ' . money($cheapest) . ' a month',
                   'Pay monthly, quarterly or yearly — the longer the period, the less per month.']
                : ['fa-money', 'Free to list',
                   'No monthly fee. We take a small commission only on completed sales.']);
            ?>
            <div class="grid mt-3" style="gap:14px">
              <?php foreach ($pitch as [$icon, $title, $text]): ?>
                <div class="fc-item" style="color:var(--body)">
                  <i class="fa <?= e($icon) ?>" style="background:var(--grad-green);color:#fff;
                     width:48px;height:48px;border-radius:13px;display:grid;place-items:center;
                     flex:0 0 auto"></i>
                  <div>
                    <strong style="color:var(--ink);font-family:var(--head);display:block"><?= e($title) ?></strong>
                    <span style="font-size:.88rem"><?= e($text) ?></span>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>

            <div class="flex gap-2 wrap-flex mt-3">
              <a class="btn btn-lg" href="<?= e(url('register.php?as=seller')) ?>">
                <i class="fa fa-user-plus"></i> Register as a seller
              </a>
              <?php if (subs_enabled() && active_packages()): ?>
                <a class="btn btn-outline btn-lg" href="<?= e(url('pricing.php')) ?>">
                  <i class="fa fa-tags"></i> See the packages
                </a>
              <?php endif; ?>
              <a class="btn btn-outline btn-lg" href="<?= e(url('login.php')) ?>">
                I already have an account
              </a>
            </div>
          </div>

          <div class="split-img">
            <img src="<?= e(asset('img/agriworld.jpg')) ?>" alt="Sellers at work" loading="lazy">
          </div>
        </div>
      </div>
    </section>
    <?php
    require __DIR__ . '/includes/footer.php';
    exit;
}

$existing = current_seller();
if ($existing) {
    if (!subscription_ok($existing)) {
        redirect('subscription.php');
    }
    redirect($existing['status'] === 'approved' ? 'seller/index.php' : 'seller-pending.php');
}

$me = current_user();
$v  = [
    'shop_name' => '', 'sector' => '', 'description' => '', 'phone' => $me['phone'] ?? '',
    'whatsapp'  => '', 'address' => '', 'city' => '',
    'country_code' => ($me['country_code'] ?? '') ?: DEFAULT_COUNTRY,
    'region_code'  => $me['region_code'] ?? '',
    'business_reg' => '', 'payout_method' => 'mobile_money', 'payout_details' => '',
];
$errors = [];

$sectors = array_column(all("SELECT name FROM categories WHERE status='active' ORDER BY sort"), 'name');

if (is_post()) {
    csrf_check();

    foreach (array_keys($v) as $k) {
        $v[$k] = mb_substr(input($k), 0, $k === 'description' ? 2000 : 255);
    }

    if (mb_strlen($v['shop_name']) < 2)                             $errors['shop_name'] = 'Please give the name buyers will see.';
    if (one('SELECT id FROM sellers WHERE shop_name=?', [$v['shop_name']])) $errors['shop_name'] = 'Another shop already uses that name.';
    if (mb_strlen(preg_replace('/\D/', '', $v['phone'])) < 7)       $errors['phone']     = 'Please give a phone number buyers can reach you on.';
    if (mb_strlen($v['city']) < 2)                                  $errors['city']      = 'Please give the town or city you trade from.';

    [$cc, $cName, $rc, $rName] = resolve_place($v['country_code'], $v['region_code']);
    if (!$cc) $errors['country_code'] = 'Please choose the country you trade from.';
    elseif (!$rc) $errors['region_code'] = 'Please choose your ' . strtolower(region_label($cc)) . '.';

    if (mb_strlen($v['description']) < 20)                          $errors['description'] = 'Please describe your business in a sentence or two.';
    if (empty($_POST['agree']))                                     $errors['agree']     = 'Please accept the seller terms.';

    $logo = null;
    if (!empty($_FILES['logo']['name'])) {
        $logo = save_image($_FILES['logo'], 'shops', $logoErr);
        if (!$logo) {
            $errors['logo'] = $logoErr;
        }
    }

    if (!$errors) {
        // With subscriptions on, the shop is not approved here: verifying the
        // first payment is what approves it, so the application and the money
        // are one step rather than two that can disagree.
        $subs = subs_enabled() && active_packages();
        $auto = !$subs && setting('auto_approve_sellers', '0') === '1';

        $sellerId = insert('sellers', [
            'user_id'         => $me['id'],
            'shop_name'       => $v['shop_name'],
            'slug'            => unique_slug('sellers', $v['shop_name']),
            'description'     => $v['description'],
            'logo'            => $logo,
            'phone'           => $v['phone'],
            'whatsapp'        => $v['whatsapp'],
            'address'         => $v['address'],
            'city'            => $v['city'],
            'country_code'    => $cc,
            'country'         => $cName,
            'region_code'     => $rc,
            'region'          => $rName,
            'business_reg'    => $v['business_reg'],
            'sector'          => $v['sector'],
            'payout_method'   => $v['payout_method'],
            'payout_details'  => $v['payout_details'],
            'commission_rate' => (float) setting('commission_rate', (string) DEFAULT_COMMISSION),
            'status'          => $auto ? 'approved' : 'pending',
            'approved_at'     => $auto ? date('Y-m-d H:i:s') : null,
            'created_at'      => date('Y-m-d H:i:s'),
        ]);

        update('users', ['role' => 'seller'], 'id=?', [$me['id']]);
        log_activity('seller_apply', 'Applied to sell as "' . $v['shop_name'] . '"');

        send_mail(
            MAIL_ADMIN,
            'New seller application — ' . $v['shop_name'],
            '<p><strong>' . e($v['shop_name']) . '</strong> has applied to sell on the marketplace.</p>'
            . '<p>Contact: ' . e($me['name']) . ' — ' . e($me['email']) . ', ' . e($v['phone']) . '<br>'
            . 'Location: ' . e(place_line(['city' => $v['city'], 'region' => $rName,
                                            'country' => $cName])) . '<br>'
            . 'Sector: ' . e($v['sector'] ?: '—') . '</p>'
            . '<blockquote style="border-left:3px solid #09a223;padding-left:12px">'
            . nl2br(e($v['description'])) . '</blockquote>'
            . '<p>Review it under <strong>Admin &rarr; Sellers</strong>.</p>'
        );

        send_mail(
            $me['email'],
            $auto ? 'Your shop is live — ' . SITE_SHORT : 'We have your seller application',
            '<p>Hello ' . e($me['name']) . ',</p>'
            . ($auto
                ? '<p>Your shop <strong>' . e($v['shop_name']) . '</strong> is live. Sign in to your '
                  . 'seller dashboard and post your first product.</p>'
                : ($subs
                    ? '<p>Thank you for registering <strong>' . e($v['shop_name']) . '</strong> on '
                      . 'the ' . e(SITE_SHORT) . ' marketplace. One step is left: choose a '
                      . 'subscription package and send us the payment. Your shop goes live as soon '
                      . 'as we have confirmed it.</p>'
                    : '<p>Thank you for applying to sell on the ' . e(SITE_SHORT) . ' marketplace. '
                      . 'Our team is reviewing <strong>' . e($v['shop_name']) . '</strong> and will '
                      . 'be in touch, usually within one working day.</p>'))
        );

        if ($subs) {
            flash('Your shop is registered. One step left — choose your subscription package.',
                  'success');
            redirect('subscription.php');
        }

        flash($auto
            ? 'Your shop is live. You can post your first product now.'
            : 'Thank you — your application is with our team. We will email you once it is approved.',
            'success');

        redirect($auto ? 'seller/index.php' : 'seller-pending.php');
    }

    flash('Please check the highlighted fields below.', 'error');
}

$pageTitle = 'Open your shop — ' . SITE_SHORT . ' Marketplace';
$barTitle  = 'Open your shop';
$crumbs    = ['Sell with us' => null];

require __DIR__ . '/includes/header.php';
?>

<section class="section">
  <div class="wrap">
    <div class="auth-wrap wide">
      <div class="auth-card">
        <h2>Tell us about your business</h2>
        <p class="lead">Our team checks every shop before it goes live — usually within one
           working day. Listing your products is free.</p>

        <?= flash_render() ?>

        <form method="post" enctype="multipart/form-data">
          <?= csrf_field() ?>

          <h4 style="margin-top:1.5rem">Your shop</h4>

          <div class="field">
            <label for="shop_name">Shop name <span class="req">*</span></label>
            <input id="shop_name" name="shop_name" required
                   class="<?= isset($errors['shop_name']) ? 'input-error' : '' ?>"
                   placeholder="The name buyers will see" value="<?= e($v['shop_name']) ?>">
            <?php if (isset($errors['shop_name'])): ?>
              <div class="error-text"><?= e($errors['shop_name']) ?></div>
            <?php endif; ?>
          </div>

          <div class="field-row">
            <div class="field">
              <label for="sector">Main sector</label>
              <select id="sector" name="sector">
                <option value="">Choose a sector…</option>
                <?php foreach ($sectors as $s): ?>
                  <option value="<?= e($s) ?>" <?= $v['sector'] === $s ? 'selected' : '' ?>>
                    <?= e($s) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="field">
              <label for="business_reg">Business registration number</label>
              <input id="business_reg" name="business_reg" value="<?= e($v['business_reg']) ?>"
                     placeholder="Optional, but it speeds up approval">
            </div>
          </div>

          <div class="field">
            <label for="description">About your business <span class="req">*</span></label>
            <textarea id="description" name="description" required
                      class="<?= isset($errors['description']) ? 'input-error' : '' ?>"
                      placeholder="What do you produce or supply? How long have you been trading? Who are your customers?"><?= e($v['description']) ?></textarea>
            <p class="hint">This appears on your shop page. Two or three sentences is plenty.</p>
            <?php if (isset($errors['description'])): ?>
              <div class="error-text"><?= e($errors['description']) ?></div>
            <?php endif; ?>
          </div>

          <div class="field">
            <label for="logo">Shop logo or photo</label>
            <input id="logo" name="logo" type="file" accept="image/*" data-preview="logoPreview">
            <p class="hint">Square images look best. JPG, PNG or WebP, up to
               <?= round(MAX_UPLOAD_BYTES / 1048576, 1) ?> MB.</p>
            <div id="logoPreview" class="flex gap-2 mt-1"></div>
            <?php if (isset($errors['logo'])): ?>
              <div class="error-text"><?= e($errors['logo']) ?></div>
            <?php endif; ?>
          </div>

          <h4 style="margin-top:2rem">How buyers reach you</h4>

          <div class="field-row">
            <div class="field">
              <label for="phone">Phone number <span class="req">*</span></label>
              <input id="phone" name="phone" type="tel" required
                     class="<?= isset($errors['phone']) ? 'input-error' : '' ?>"
                     placeholder="+231…" value="<?= e($v['phone']) ?>">
              <?php if (isset($errors['phone'])): ?>
                <div class="error-text"><?= e($errors['phone']) ?></div>
              <?php endif; ?>
            </div>
            <div class="field">
              <label for="whatsapp">WhatsApp number</label>
              <input id="whatsapp" name="whatsapp" type="tel" value="<?= e($v['whatsapp']) ?>">
            </div>
          </div>

          <div class="field">
            <label for="address">Street address</label>
            <input id="address" name="address" value="<?= e($v['address']) ?>">
          </div>

          <?php place_fields($v, $errors); ?>

          <div class="field">
            <label for="city">Town / city <span class="req">*</span></label>
            <input id="city" name="city" required
                   class="<?= isset($errors['city']) ? 'input-error' : '' ?>"
                   value="<?= e($v['city']) ?>">
            <?php if (isset($errors['city'])): ?>
              <div class="error-text"><?= e($errors['city']) ?></div>
            <?php endif; ?>
          </div>

          <h4 style="margin-top:2rem">How we pay you</h4>

          <div class="field-row">
            <div class="field">
              <label for="payout_method">Preferred payout method</label>
              <select id="payout_method" name="payout_method">
                <?php foreach ([
                    'mobile_money' => 'Mobile money',
                    'bank'         => 'Bank transfer',
                    'cash'         => 'Cash at our office',
                ] as $k => $label): ?>
                  <option value="<?= e($k) ?>" <?= $v['payout_method'] === $k ? 'selected' : '' ?>>
                    <?= e($label) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="field">
              <label for="payout_details">Account name and number</label>
              <input id="payout_details" name="payout_details" value="<?= e($v['payout_details']) ?>"
                     placeholder="e.g. Orange Money — 0777…">
            </div>
          </div>

          <div class="alert alert-info">
            <i class="fa fa-info-circle"></i>
            <span>Commission is currently
              <strong><?= e(setting('commission_rate', (string) DEFAULT_COMMISSION)) ?>%</strong>
              of each completed sale. It is deducted from your payout, never charged up front.</span>
          </div>

          <label class="check mb-2">
            <input type="checkbox" name="agree" value="1" required>
            <span>I confirm the details above are accurate and I accept the
              <a href="<?= e(url('terms.php')) ?>" target="_blank">seller terms</a>.</span>
          </label>
          <?php if (isset($errors['agree'])): ?>
            <div class="error-text mb-2"><?= e($errors['agree']) ?></div>
          <?php endif; ?>

          <button class="btn btn-lg btn-block" type="submit">
            <i class="fa fa-paper-plane"></i> Submit my application
          </button>
        </form>
      </div>
    </div>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
