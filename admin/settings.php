<?php
/**
 * Site settings: contact details, home-page wording, commission, delivery
 * charges, payment methods and approval behaviour.
 */

require __DIR__ . '/_nav.php';

/** Every setting this page controls, grouped for the form below. */
$fields = [
    'contact' => [
        'phone'         => ['Main phone number', 'text'],
        'phone_alt'     => ['Second phone number', 'text'],
        'email'         => ['Email address', 'email'],
        'address'       => ['Office address', 'textarea'],
        'company_legal' => ['Registered company name', 'text'],
        'open_hours'    => ['Opening hours', 'text'],
    ],
    'map' => [
        'map_enabled' => ['Show the map on the contact page', 'bool'],
        'map_query'   => ['What Google Maps should look up', 'text'],
        'map_lat'     => ['Latitude of the pin (optional)', 'lat'],
        'map_lng'     => ['Longitude of the pin (optional)', 'lng'],
        'map_zoom'    => ['Zoom level (1 the whole world, 21 a doorway)', 'number'],
    ],
    'social' => [
        'facebook'  => ['Facebook page', 'url'],
        'twitter'   => ['X / Twitter', 'url'],
        'linkedin'  => ['LinkedIn', 'url'],
        'instagram' => ['Instagram', 'url'],
        'tiktok'    => ['TikTok', 'url'],
    ],
    'home' => [
        'hero_eyebrow' => ['Small line above the headline', 'text'],
        'hero_title'   => ['Home-page headline', 'text'],
        'hero_text'    => ['Home-page paragraph', 'textarea'],
        'site_tagline' => ['Platform section heading', 'text'],
        'site_intro'   => ['Platform section paragraph', 'textarea'],
        'site_about'   => ['Footer paragraph about the Group', 'textarea'],
        'years_badge'  => ['Years in business (shown as a number)', 'text'],
    ],
    'trade' => [
        'commission_rate'    => ['Commission on each sale (%)', 'number'],
        'shipping_flat'      => ['Flat delivery charge (' . CURRENCY . ', 0 for none)', 'number'],
        'shipping_free_over' => ['Free delivery above this order value (0 to switch off)', 'number'],
    ],
];

if (is_post()) {
    csrf_check();

    switch (input('action')) {

        case 'save':
            // Tick boxes are simply absent from the POST when they are off, so
            // they have to be read before the loop below, which skips any key
            // the form did not send.
            foreach ($fields as $group) {
                foreach ($group as $key => [$label, $type]) {
                    if ($type === 'bool') {
                        setting_set($key, isset($_POST[$key]) ? '1' : '0');
                    }
                }
            }

            foreach ($fields as $group) {
                foreach ($group as $key => [$label, $type]) {
                    if ($type === 'bool' || !isset($_POST[$key])) {
                        continue;
                    }
                    $value = is_string($_POST[$key]) ? trim($_POST[$key]) : '';
                    if ($type === 'number') {
                        $value = (string) max(0, (float) $value);
                    }
                    if ($type === 'email' && $value !== '' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
                        flash('“' . $label . '” is not a valid email address, so it was left alone.', 'warn');
                        continue;
                    }
                    if ($type === 'url' && $value !== '' && !preg_match('~^https?://~i', $value)) {
                        $value = 'https://' . ltrim($value, '/');
                    }
                    // A mistyped coordinate would put the office in the sea, so
                    // say so rather than saving it.
                    if (($type === 'lat' || $type === 'lng') && $value !== '') {
                        $limit = $type === 'lat' ? 90 : 180;
                        if (!is_numeric($value) || abs((float) $value) > $limit) {
                            flash('“' . $label . '” has to be a number between -' . $limit
                                . ' and ' . $limit . ', so it was left alone.', 'warn');
                            continue;
                        }
                        $value = (string) (float) $value;
                    }
                    setting_set($key, mb_substr($value, 0, 4000));
                }
            }
            log_activity('settings_save', 'Updated the site settings');
            flash('Your settings have been saved.', 'success');
            break;

        case 'payments':
            foreach (['payment_cod', 'payment_bank', 'payment_mobile'] as $k) {
                setting_set($k, input($k) === '1' ? '1' : '0');
            }
            setting_set('bank_details',         mb_substr(input('bank_details'), 0, 2000));
            setting_set('mobile_money_details', mb_substr(input('mobile_money_details'), 0, 2000));
            flash('The payment settings have been saved.', 'success');
            break;

        case 'approvals':
            setting_set('auto_approve_sellers',  input('auto_approve_sellers')  === '1' ? '1' : '0');
            setting_set('auto_approve_products', input('auto_approve_products') === '1' ? '1' : '0');
            flash('The approval settings have been saved.', 'success');
            break;

        case 'subscriptions':
            $wasOn = subs_enabled();
            setting_set('subscriptions_enabled', input('subscriptions_enabled') === '1' ? '1' : '0');
            setting_set('subscription_grace_days',
                        (string) max(1, min(365, (int) input('subscription_grace_days', 30))));
            setting_set('subscription_warn_days',
                        (string) max(1, min(60, (int) input('subscription_warn_days', 7))));
            setting_set('subscription_intro', mb_substr(input('subscription_intro'), 0, 600));

            // Switching it on must not empty the marketplace: every shop that
            // was already trading gets the complimentary period first.
            if (!$wasOn && input('subscriptions_enabled') === '1') {
                $_SESSION['maint_log'] = ensure_subscriptions();
            }
            log_activity('settings_save', 'Updated the subscription settings');
            flash('The subscription settings have been saved.', 'success');
            break;

        /* ------------------------------------------------------ housekeeping */

        case 'indexes':
            require_once __DIR__ . '/../includes/maintenance.php';
            $_SESSION['maint_log'] = ensure_indexes();
            log_activity('maintenance', 'Checked the database indexes');
            flash('The database check has finished.', 'success');
            break;

        case 'thumbnails':
            require_once __DIR__ . '/../includes/maintenance.php';
            @set_time_limit(120);
            $_SESSION['maint_log'] = rebuild_thumbnails();
            log_activity('maintenance', 'Rebuilt the picture thumbnails');
            flash('The pictures have been processed.', 'success');
            break;

        case 'geo':
            @set_time_limit(120);
            $_SESSION['maint_log'] = array_merge(ensure_place_columns(), ensure_geo());
            log_activity('maintenance', 'Refreshed the country and county lists');
            flash('The country and county lists are up to date.', 'success');
            break;

        case 'subs':
            @set_time_limit(120);
            $_SESSION['maint_log'] = ensure_subscriptions();
            log_activity('maintenance', 'Checked the seller subscriptions');
            flash('The subscriptions have been checked.', 'success');
            break;

        case 'prune':
            require_once __DIR__ . '/../includes/maintenance.php';
            $_SESSION['maint_log'] = prune_orphan_uploads();
            log_activity('maintenance', 'Removed leftover uploads');
            flash('Leftover files have been cleared.', 'success');
            break;

        case 'demo_remove':
            require_once __DIR__ . '/../includes/demo-data.php';
            $_SESSION['maint_log'] = remove_demo();
            log_activity('maintenance', 'Removed the sample data');
            flash('The sample shops, products and property listings have been removed.', 'success');
            break;

        case 'demo_add':
            require_once __DIR__ . '/../includes/demo-data.php';
            @set_time_limit(120);
            $_SESSION['maint_log'] = seed_demo();
            log_activity('maintenance', 'Added the sample data');
            flash('The sample shops, products and property listings have been added.', 'success');
            break;
    }

    redirect('admin/settings.php');
}

/* The result of the last housekeeping job, shown once then forgotten. */
$maintLog = $_SESSION['maint_log'] ?? [];
unset($_SESSION['maint_log']);

$dashTitle = 'Settings';
$dashSub   = 'Contact details, home-page wording, commission and payments';

require __DIR__ . '/../includes/dash-header.php';
?>

<div class="dash-grid dash-grid-wide">
  <div>
    <!-- ------------------------------------------------- general settings -->
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save">

      <div class="dash-card">
        <div class="dash-card-head">
          <h3>Site details<small>These appear in the header, the footer and your emails</small></h3>
        </div>

        <div class="set-group">
          <h4>Contact details</h4>
          <p>Shown in the top bar, the footer, the contact page and the chatbot's answers.</p>
          <div class="dash-grid dash-grid-2" style="gap:0 24px">
            <?php foreach ($fields['contact'] as $key => [$label, $type]): ?>
              <div class="field"<?= $type === 'textarea' ? ' style="grid-column:1/-1"' : '' ?>>
                <label for="<?= e($key) ?>"><?= e($label) ?></label>
                <?php if ($type === 'textarea'): ?>
                  <textarea id="<?= e($key) ?>" name="<?= e($key) ?>" rows="3"><?= e(setting($key, '')) ?></textarea>
                  <p class="hint">One line per line, as you would write it on an envelope.
                     The top bar shows the first and last lines; the footer and the contact
                     page show all of them.</p>
                <?php else: ?>
                  <input id="<?= e($key) ?>" name="<?= e($key) ?>"
                         type="<?= $type === 'email' ? 'email' : 'text' ?>"
                         value="<?= e(setting($key, '')) ?>">
                <?php endif; ?>
              </div>
            <?php endforeach; ?>
          </div>
        </div>

        <div class="set-group">
          <h4>The map on the contact page</h4>
          <p>Leave the coordinates empty and Google looks up the address below, which lands
             on the right street. Fill them in and the pin sits exactly where you put it:
             open
             <a href="https://www.google.com/maps" target="_blank" rel="noopener noreferrer">Google
             Maps</a>, right-click your doorway, click the numbers that appear to copy them,
             then paste the first here as the latitude and the second as the longitude.</p>

          <div class="field">
            <label class="check">
              <input type="checkbox" name="map_enabled" value="1"
                     <?= setting('map_enabled', '1') === '1' ? 'checked' : '' ?>>
              <span><?= e($fields['map']['map_enabled'][0]) ?></span>
            </label>
          </div>

          <div class="field">
            <label for="map_query"><?= e($fields['map']['map_query'][0]) ?></label>
            <input id="map_query" name="map_query" type="text"
                   value="<?= e(setting('map_query', '')) ?>"
                   placeholder="<?= e(address_inline()) ?>">
            <p class="hint">Empty means the office address. Set it to something a map can
               find if the address has a landmark line in it — “behind the embassy”
               means a lot to a driver and nothing to Google.</p>
          </div>

          <div class="dash-grid dash-grid-2" style="gap:0 24px">
            <?php foreach (['map_lat', 'map_lng', 'map_zoom'] as $key): ?>
              <div class="field">
                <label for="<?= e($key) ?>"><?= e($fields['map'][$key][0]) ?></label>
                <input id="<?= e($key) ?>" name="<?= e($key) ?>" type="text" inputmode="decimal"
                       value="<?= e(setting($key, $key === 'map_zoom' ? '16' : '')) ?>"
                       placeholder="<?= $key === 'map_lat' ? '6.31' : ($key === 'map_lng' ? '-10.81' : '16') ?>">
              </div>
            <?php endforeach; ?>
          </div>

          <?php if (map_enabled()): ?>
            <p class="hint" style="margin-top:.5rem">
              <i class="fa fa-map-marker"></i>
              Showing: <strong><?= e(map_point() ?: map_query()) ?></strong> at zoom
              <?= map_zoom() ?>.
              <a href="<?= e(map_link_url()) ?>" target="_blank" rel="noopener noreferrer">Check
              it on Google Maps</a> before you save it for good.
            </p>
          <?php endif; ?>
        </div>

        <div class="set-group">
          <h4>Home-page wording</h4>
          <p>The headline and paragraphs on the marketplace home page.</p>
          <?php foreach ($fields['home'] as $key => [$label, $type]): ?>
            <div class="field">
              <label for="<?= e($key) ?>"><?= e($label) ?></label>
              <?php if ($type === 'textarea'): ?>
                <textarea id="<?= e($key) ?>" name="<?= e($key) ?>"
                          style="min-height:90px"><?= e(setting($key, '')) ?></textarea>
              <?php else: ?>
                <input id="<?= e($key) ?>" name="<?= e($key) ?>" value="<?= e(setting($key, '')) ?>">
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
        </div>

        <div class="set-group">
          <h4>Social links</h4>
          <p>Leave one blank to hide its icon. The footer falls back to your phone and email
             when all are empty.</p>
          <div class="dash-grid dash-grid-2" style="gap:0 24px">
            <?php foreach ($fields['social'] as $key => [$label, $type]): ?>
              <div class="field">
                <label for="<?= e($key) ?>"><?= e($label) ?></label>
                <input id="<?= e($key) ?>" name="<?= e($key) ?>" value="<?= e(setting($key, '')) ?>"
                       placeholder="https://">
              </div>
            <?php endforeach; ?>
          </div>
        </div>

        <div class="set-group">
          <h4>Commission and delivery</h4>
          <p>Commission applies to new sales. A seller can be given their own rate on their
             profile.</p>
          <div class="dash-grid dash-grid-3" style="gap:0 24px">
            <?php foreach ($fields['trade'] as $key => [$label, $type]): ?>
              <div class="field">
                <label for="<?= e($key) ?>"><?= e($label) ?></label>
                <input id="<?= e($key) ?>" name="<?= e($key) ?>" type="number" min="0" step="0.01"
                       value="<?= e(setting($key, '0')) ?>">
              </div>
            <?php endforeach; ?>
          </div>
        </div>

        <div class="dash-card-foot">
          <button class="btn" type="submit"><i class="fa fa-save"></i> Save these settings</button>
        </div>
      </div>
    </form>

    <!-- ---------------------------------------------------------- payments -->
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="payments">

      <div class="dash-card">
        <div class="dash-card-head">
          <h3>Payment methods<small>What a buyer can choose at checkout</small></h3>
        </div>
        <div class="dash-card-body">

          <label class="check mb-2">
            <input type="checkbox" name="payment_cod" value="1"
                   <?= setting('payment_cod', '1') === '1' ? 'checked' : '' ?>>
            <span><strong>Cash on delivery</strong><br>
              <span class="small muted">The buyer pays the seller when the goods arrive.</span></span>
          </label>

          <label class="check mb-2">
            <input type="checkbox" name="payment_bank" value="1"
                   <?= setting('payment_bank', '1') === '1' ? 'checked' : '' ?>>
            <span><strong>Bank transfer</strong><br>
              <span class="small muted">Your account details are shown on the confirmation page
                and emailed to the buyer.</span></span>
          </label>

          <div class="field">
            <label for="bank_details">Bank account details</label>
            <textarea id="bank_details" name="bank_details"
                      style="min-height:110px"><?= e(setting('bank_details', '')) ?></textarea>
            <p class="hint">Shown to buyers who choose bank transfer.</p>
          </div>

          <label class="check mb-2">
            <input type="checkbox" name="payment_mobile" value="1"
                   <?= setting('payment_mobile', '1') === '1' ? 'checked' : '' ?>>
            <span><strong>Mobile money</strong><br>
              <span class="small muted">For Orange Money, Lonestar MTN and similar.</span></span>
          </label>

          <div class="field">
            <label for="mobile_money_details">Mobile money details</label>
            <textarea id="mobile_money_details" name="mobile_money_details"
                      style="min-height:110px"><?= e(setting('mobile_money_details', '')) ?></textarea>
          </div>

          <div class="alert alert-info" style="margin-bottom:0">
            <i class="fa fa-info-circle"></i>
            <span>These are manual methods: you confirm each payment under
              <strong>Orders</strong>, which emails the buyer. If you later want cards or an
              automatic gateway, that is added as a separate step.</span>
          </div>
        </div>
        <div class="dash-card-foot">
          <button class="btn" type="submit"><i class="fa fa-save"></i> Save the payment settings</button>
        </div>
      </div>
    </form>
  </div>

  <!-- ----------------------------------------------------------- sidebar -->
  <div>
    <!-- approvals -->
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="approvals">

      <div class="dash-card">
        <div class="dash-card-head">
          <h3>Approvals<small>How much you check before things go live</small></h3>
        </div>
        <div class="dash-card-body">

          <label class="check mb-3">
            <input type="checkbox" name="auto_approve_sellers" value="1"
                   <?= setting('auto_approve_sellers', '0') === '1' ? 'checked' : '' ?>>
            <span><strong>Let shops go live without review</strong><br>
              <span class="small muted">Off is safer: you see each business before buyers do.</span></span>
          </label>

          <label class="check">
            <input type="checkbox" name="auto_approve_products" value="1"
                   <?= setting('auto_approve_products', '0') === '1' ? 'checked' : '' ?>>
            <span><strong>Publish listings without review</strong><br>
              <span class="small muted">Off means every new or edited listing waits for you.</span></span>
          </label>

          <div class="alert alert-warn mt-3" style="margin-bottom:0">
            <i class="fa fa-exclamation-circle"></i>
            <span>Reviewing listings is what makes the verified-seller badge mean something.
                  Only switch these on once you trust the sellers you have.</span>
          </div>
        </div>
        <div class="dash-card-foot">
          <button class="btn btn-sm btn-block" type="submit">
            <i class="fa fa-save"></i> Save
          </button>
        </div>
      </div>
    </form>

    <!-- seller subscriptions -->
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="subscriptions">

      <div class="dash-card">
        <div class="dash-card-head">
          <h3>Seller subscriptions<small>Whether a shop has to pay to trade</small></h3>
        </div>
        <div class="dash-card-body">

          <?php
          // Before the upgrade has been run there are no such columns to count.
          $subsReady = subs_ready();
          $paidUp = $offAir = 0;
          if ($subsReady) {
              $paidUp  = (int) val("SELECT COUNT(*) FROM sellers
                                     WHERE status='approved' AND subscription_ends_on >= '" . today() . "'",
                                   [], 0);
              $offAir  = (int) val("SELECT COUNT(*) FROM sellers
                                     WHERE status='approved'
                                       AND (subscription_ends_on IS NULL
                                            OR subscription_ends_on < '" . today() . "')", [], 0);
          }
          $onOffer = count(active_packages());
          ?>

          <?php if (!$subsReady): ?>
            <div class="alert alert-warn">
              <strong>The database has not been upgraded yet.</strong>
              The subscription tables and the two columns on <code>sellers</code> are
              missing, so nobody is being charged and nobody is locked out — the
              marketplace is trading exactly as it did before. Press
              <em>Check the seller subscriptions</em> under Housekeeping below to add
              them.
            </div>
          <?php endif; ?>

          <label class="check mb-3">
            <input type="checkbox" name="subscriptions_enabled" value="1"
                   <?= subs_enabled() ? 'checked' : '' ?>>
            <span><strong>Charge sellers a subscription</strong><br>
              <span class="small muted">On: a shop trades only while it is paid up, and its
                listings come off the marketplace when the period ends. Off: every approved shop
                trades freely and nobody is asked to pay.</span></span>
          </label>

          <div class="field-row">
            <div class="field">
              <label for="subscription_grace_days">Complimentary days</label>
              <input id="subscription_grace_days" name="subscription_grace_days"
                     type="number" min="1" max="365"
                     value="<?= (int) setting('subscription_grace_days', '30') ?>">
              <p class="hint">Given to a shop that was already trading when you switch this on,
                 so nothing vanishes from the marketplace overnight.</p>
            </div>
            <div class="field">
              <label for="subscription_warn_days">Warn this many days ahead</label>
              <input id="subscription_warn_days" name="subscription_warn_days"
                     type="number" min="1" max="60"
                     value="<?= (int) setting('subscription_warn_days', '7') ?>">
              <p class="hint">When a seller starts seeing “renew soon” in their dashboard.</p>
            </div>
          </div>

          <div class="field">
            <label for="subscription_intro">What the pricing page says at the top</label>
            <textarea id="subscription_intro" name="subscription_intro"
                      style="min-height:90px"><?= e(setting('subscription_intro', '')) ?></textarea>
          </div>

          <div class="alert alert-<?= $onOffer ? 'info' : 'warn' ?>" style="margin-bottom:0">
            <i class="fa fa-<?= $onOffer ? 'info-circle' : 'exclamation-circle' ?>"></i>
            <span>
              <?php if (!$onOffer): ?>
                <strong>No package is on offer</strong>, so no seller can subscribe and no new
                shop can go live. <a href="<?= e(url('admin/packages.php')) ?>">Add a package</a>.
              <?php else: ?>
                <?= $onOffer ?> package<?= $onOffer === 1 ? '' : 's' ?> on offer ·
                <?= $paidUp ?> shop<?= $paidUp === 1 ? '' : 's' ?> paid up<?php
                if ($offAir): ?> · <strong><?= $offAir ?></strong> off the marketplace<?php
                endif; ?>.
                <a href="<?= e(url('admin/subscriptions.php')) ?>">Open subscriptions</a>.
              <?php endif; ?>
            </span>
          </div>
        </div>
        <div class="dash-card-foot">
          <button class="btn btn-sm btn-block" type="submit">
            <i class="fa fa-save"></i> Save
          </button>
        </div>
      </div>
    </form>

    <!-- system -->
    <div class="dash-card">
      <div class="dash-card-head"><h3>This installation</h3></div>
      <div class="dash-card-body">
        <div class="summary-row"><span>PHP</span><span><?= e(PHP_VERSION) ?></span></div>
        <div class="summary-row"><span>Database</span>
          <span><?= e(db()->getAttribute(PDO::ATTR_SERVER_VERSION)) ?></span></div>
        <div class="summary-row"><span>Site address</span>
          <span><?= e(excerpt(base_url(), 24)) ?></span></div>
        <div class="summary-row"><span>Currency</span>
          <span><?= e(CURRENCY) ?> (<?= e(CURRENCY_SYMBOL) ?>)</span></div>
        <div class="summary-row"><span>Upload limit</span>
          <span><?= round(MAX_UPLOAD_BYTES / 1048576, 1) ?> MB · server
            <?= e(ini_get('upload_max_filesize')) ?></span></div>
        <div class="summary-row"><span>Mail function</span>
          <span><?= function_exists('mail') ? 'Available' : 'Not available' ?></span></div>
        <div class="summary-row"><span>Image resizing</span>
          <span><?= function_exists('imagecreatetruecolor')
                ? '<span class="badge badge-ok">On</span>'
                : '<span class="badge badge-warn">No GD</span>' ?></span></div>
        <div class="summary-row"><span>Error display</span>
          <span><?= DEBUG_MODE
                ? '<span class="badge badge-warn">On</span>'
                : '<span class="badge badge-ok">Off</span>' ?></span></div>

        <?php if (DEBUG_MODE): ?>
          <div class="alert alert-warn mt-3" style="margin-bottom:0">
            <i class="fa fa-exclamation-triangle"></i>
            <span>Error display is on. Before you tell people about the site, set
              <code>DEBUG_MODE</code> to <code>false</code> in
              <code>includes/config.php</code>.</span>
          </div>
        <?php endif; ?>

        <?php if (is_dir(__DIR__ . '/../install')): ?>
          <div class="alert alert-error mt-2" style="margin-bottom:0">
            <i class="fa fa-exclamation-triangle"></i>
            <span>The <code>install/</code> folder is still on the server. Delete it now.</span>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <!-- housekeeping -->
    <div class="dash-card">
      <div class="dash-card-head">
        <h3>Housekeeping<small>Safe to run at any time</small></h3>
      </div>
      <div class="dash-card-body">

        <?php if ($maintLog): ?>
          <div class="alert alert-info">
            <i class="fa fa-info-circle"></i>
            <span>
              <?php foreach ($maintLog as $line): ?>
                <?= e($line) ?><br>
              <?php endforeach; ?>
            </span>
          </div>
        <?php endif; ?>

        <p class="small muted">
          Picture sizes: full copies are capped at <?= (int) IMAGE_MAX_PX ?>px and each one
          gets a <?= (int) IMAGE_THUMB_PX ?>px thumbnail for the listing grids, which is what
          keeps the site quick on mobile data.
        </p>

        <form method="post" class="mb-2">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="thumbnails">
          <button class="btn btn-sm btn-outline btn-block" type="submit">
            <i class="fa fa-picture-o"></i> Rebuild picture thumbnails
          </button>
        </form>

        <form method="post" class="mb-2">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="indexes">
          <button class="btn btn-sm btn-outline btn-block" type="submit">
            <i class="fa fa-database"></i> Check the database indexes
          </button>
        </form>

        <form method="post" class="mb-2">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="subs">
          <button class="btn btn-sm btn-outline btn-block" type="submit">
            <i class="fa fa-id-card-o"></i> Check the seller subscriptions
          </button>
        </form>

        <form method="post" class="mb-2">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="geo">
          <button class="btn btn-sm btn-outline btn-block" type="submit">
            <i class="fa fa-globe"></i> Refresh the country and county lists
          </button>
        </form>

        <form method="post"
              data-confirm="Delete uploaded pictures that no listing uses any more?">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="prune">
          <button class="btn btn-sm btn-outline btn-block" type="submit">
            <i class="fa fa-trash-o"></i> Clear leftover upload files
          </button>
        </form>

        <?php
        $demoShops  = (int) val("SELECT COUNT(*) FROM sellers WHERE business_reg='SAMPLE'", [], 0);
        $demoHomes  = (int) val("SELECT COUNT(*) FROM properties WHERE reference LIKE 'CR-%'", [], 0);
        $hasDemo    = $demoShops || $demoHomes;
        ?>
        <hr style="margin:1.2rem 0">

        <?php if ($hasDemo): ?>
          <p class="small muted">
            <strong><?= $demoShops ?></strong> sample shop(s) and
            <strong><?= $demoHomes ?></strong> sample property listing(s) are on the site.
            Clear them before you tell customers about it.
          </p>
          <form method="post"
                data-confirm="Remove every sample shop, product, property and picture? Real listings are untouched.">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="demo_remove">
            <button class="btn btn-sm btn-outline btn-block" type="submit">
              <i class="fa fa-eraser"></i> Remove the sample data
            </button>
          </form>
        <?php else: ?>
          <p class="small muted">
            Want something to look at while you set the site up? This adds three example shops
            with ten listings, and six property listings with photo carousels. It can be
            removed again in one click.
          </p>
          <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="demo_add">
            <button class="btn btn-sm btn-outline btn-block" type="submit">
              <i class="fa fa-magic"></i> Add the sample data
            </button>
          </form>
        <?php endif; ?>
      </div>
    </div>

    <!-- quick links -->
    <div class="dash-card">
      <div class="dash-card-head"><h3>Also worth checking</h3></div>
      <div class="dash-card-body">
        <ul class="timeline">
          <li><i class="fa fa-file-text-o"></i>
            <div style="flex:1"><strong>Page wording</strong>
              <time><a href="<?= e(url('admin/pages.php')) ?>">Edit About Us and the service pages</a></time>
            </div></li>
          <li><i class="fa fa-tags"></i>
            <div style="flex:1"><strong>Categories</strong>
              <time><a href="<?= e(url('admin/categories.php')) ?>">What sellers can list under</a></time>
            </div></li>
          <li><i class="fa fa-comments-o"></i>
            <div style="flex:1"><strong>Chatbot answers</strong>
              <time><a href="<?= e(url('admin/chatbot.php')) ?>">What it tells your customers</a></time>
            </div></li>
          <li><i class="fa fa-balance-scale"></i>
            <div style="flex:1"><strong>Terms and privacy</strong>
              <time>Have a legal adviser read the starting wording before launch</time>
            </div></li>
        </ul>
      </div>
    </div>
  </div>
</div>

<?php require __DIR__ . '/../includes/dash-footer.php'; ?>
