<?php
/**
 * Seller packages and what they cost.
 *
 * The period switch is a set of links, not a script, so the page works with
 * JavaScript off and each period has a URL somebody can send to a colleague.
 */

require_once __DIR__ . '/includes/cart.php';
require_once __DIR__ . '/includes/partials.php';

$periods  = billing_periods();
$period   = input('period');
if (!isset($periods[$period])) {
    $period = 'monthly';
}

$packages = active_packages();
$me       = current_user();
$myShop   = $me ? current_seller() : null;

$pageTitle = 'Seller packages and pricing — ' . SITE_SHORT;
$metaDesc  = 'What it costs to sell on the ' . SITE_SHORT . ' marketplace. Monthly, quarterly '
           . 'and yearly packages, with no charge for buyers.';
$barTitle  = 'Seller packages';
$crumbs    = ['Sell with us' => 'become-seller.php', 'Pricing' => null];
$barImage  = 'agriworld.jpg';

require __DIR__ . '/includes/header.php';
?>

<section class="section">
  <div class="wrap">

    <?= flash_render() ?>

    <div class="text-center" style="max-width:760px;margin:0 auto 2.6rem">
      <span class="eyebrow">For sellers</span>
      <h2>One subscription, your whole shop</h2>
      <p class="lead"><?= e(setting('subscription_intro',
         'Choose the package that fits the size of your shop. Pay monthly, quarterly or yearly '
         . '— the longer the period, the less you pay per month.')) ?></p>
      <p class="small muted"><i class="fa fa-shopping-cart"></i>
         Buying is always free. These packages are only for businesses that want to sell.</p>
    </div>

    <?php if (!$packages): ?>
      <div class="empty">
        <i class="fa fa-tags"></i>
        <h3>Our packages are being updated</h3>
        <p>We are putting the seller packages together. Get in touch and we will talk you
           through what it costs for a shop your size.</p>
        <a class="btn" href="<?= e(url('contact.php')) ?>">
          <i class="fa fa-envelope-o"></i> Talk to our team
        </a>
      </div>

    <?php else: ?>

      <!-- how often you pay -->
      <div class="period-switch" role="group" aria-label="How often you pay">
        <?php foreach ($periods as $key => [$label]): ?>
          <?php $saving = 0;
                foreach ($packages as $p) { $saving = max($saving, package_saving($p, $key)); } ?>
          <a class="<?= $key === $period ? 'active' : '' ?>"
             href="<?= e(url('pricing.php?period=' . $key)) ?>"
             <?= $key === $period ? 'aria-current="true"' : '' ?>>
            <?= e($label) ?>
            <?php if ($saving > 0): ?>
              <span class="period-save">save <?= (int) $saving ?>%</span>
            <?php endif; ?>
          </a>
        <?php endforeach; ?>
      </div>

      <div class="plan-grid">
        <?php foreach ($packages as $pkg): ?>
          <?php
          $price  = package_price($pkg, $period);
          $months = $periods[$period][4];
          $saving = package_saving($pkg, $period);
          $mine   = $myShop && (int) $myShop['package_id'] === (int) $pkg['id'];
          ?>
          <div class="plan<?= $pkg['is_popular'] ? ' plan-featured' : '' ?>">

            <?php if ($pkg['is_popular']): ?>
              <span class="plan-flag">Most chosen</span>
            <?php endif; ?>

            <h3 class="plan-name"><?= e($pkg['name']) ?></h3>
            <?php if ($pkg['tagline']): ?>
              <p class="plan-tagline"><?= e($pkg['tagline']) ?></p>
            <?php endif; ?>

            <div class="plan-price">
              <?php if ($price > 0): ?>
                <span class="plan-amount"><?= e(money($price)) ?></span>
                <span class="plan-per">per <?= e($periods[$period][2]) ?></span>
                <?php if ($months > 1): ?>
                  <span class="plan-equiv">
                    <?= e(money($price / $months)) ?> a month
                    <?php if ($saving > 0): ?>
                      — <strong><?= (int) $saving ?>% off</strong> the monthly rate
                    <?php endif; ?>
                  </span>
                <?php endif; ?>
              <?php else: ?>
                <span class="plan-amount">Talk to us</span>
                <span class="plan-per">this package is not sold <?= e($periods[$period][2]) ?>ly</span>
              <?php endif; ?>
            </div>

            <ul class="plan-perks">
              <li><i class="fa fa-check"></i> <strong><?= e(package_limit_label($pkg)) ?></strong></li>
              <?php if ($pkg['commission_rate'] !== null): ?>
                <li><i class="fa fa-check"></i>
                  <?= e(rtrim(rtrim(number_format((float) $pkg['commission_rate'], 2), '0'), '.')) ?>%
                  commission on each sale</li>
              <?php endif; ?>
              <?php foreach (package_perks($pkg) as $perk): ?>
                <li><i class="fa fa-check"></i> <?= e($perk) ?></li>
              <?php endforeach; ?>
            </ul>

            <?php if ($mine): ?>
              <span class="btn btn-block disabled"><i class="fa fa-check-circle"></i>
                Your current package</span>
            <?php elseif ($price <= 0): ?>
              <a class="btn btn-outline btn-block" href="<?= e(url('contact.php')) ?>">
                <i class="fa fa-envelope-o"></i> Ask about this package
              </a>
            <?php elseif ($myShop): ?>
              <a class="btn btn-block<?= $pkg['is_popular'] ? '' : ' btn-outline' ?>"
                 href="<?= e(url('subscription.php?package=' . urlencode($pkg['slug'])
                                 . '&period=' . $period)) ?>">
                <i class="fa fa-arrow-circle-right"></i> Choose <?= e($pkg['name']) ?>
              </a>
            <?php else: ?>
              <a class="btn btn-block<?= $pkg['is_popular'] ? '' : ' btn-outline' ?>"
                 href="<?= e(url('become-seller.php')) ?>">
                <i class="fa fa-shopping-bag"></i> Start with <?= e($pkg['name']) ?>
              </a>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>

      <!-- how it works -->
      <div class="card card-pad mt-4" style="max-width:980px;margin-left:auto;margin-right:auto">
        <h3 style="font-size:1.15rem">How it works</h3>
        <div class="grid grid-4 mt-3" style="gap:20px">
          <?php foreach ([
              ['fa-user-plus',  '1. Register',  'Create your account and tell us about your business.'],
              ['fa-tags',       '2. Subscribe', 'Pick a package and a billing period that suits you.'],
              ['fa-check-circle','3. We verify', 'Send the payment and we confirm it, usually the same working day.'],
              ['fa-cubes',      '4. Start selling', 'Post your products and take orders from your dashboard.'],
          ] as [$icon, $title, $text]): ?>
            <div>
              <i class="fa <?= e($icon) ?>" style="color:var(--green);font-size:1.5rem"></i>
              <strong style="display:block;font-family:var(--head);color:var(--ink);margin:.5rem 0 .2rem">
                <?= e($title) ?></strong>
              <span class="small muted"><?= e($text) ?></span>
            </div>
          <?php endforeach; ?>
        </div>
      </div>

      <!-- the questions people actually ask -->
      <div class="mt-4" style="max-width:820px;margin-left:auto;margin-right:auto">
        <h3 class="text-center" style="font-size:1.15rem;margin-bottom:1.2rem">Common questions</h3>
        <?php foreach ([
            ['Does it cost anything to buy?',
             'No. Buyers never pay a subscription. These packages are only for businesses '
             . 'selling on the marketplace.'],
            ['How do I pay?',
             'By bank transfer, mobile money or cash at our office — whichever suits you. You '
             . 'tell us the reference when you subscribe and our team confirms it, usually the '
             . 'same working day.'],
            ['What happens when my period ends?',
             'Your listings come off the marketplace and your seller area is on hold until you '
             . 'renew. Nothing is deleted: your products, orders and reviews are all waiting '
             . 'for you, and renewing puts them straight back.'],
            ['Can I change package?',
             'Yes, at any time. Choose the new package in your seller area; a longer period '
             . 'bought while the current one is running starts the day after it ends, so you '
             . 'never lose days you have paid for.'],
            ['Is there still commission on sales?',
             'Yes — the subscription covers your shop, and we take a small commission on '
             . 'completed sales. Some packages reduce that rate.'],
        ] as $i => [$q, $a]): ?>
          <div class="faq-item">
            <button class="faq-q" type="button" aria-expanded="<?= $i === 0 ? 'true' : 'false' ?>">
              <?= e($q) ?><i class="fa fa-angle-down"></i>
            </button>
            <div class="faq-a"<?= $i === 0 ? ' style="display:block"' : '' ?>><p><?= e($a) ?></p></div>
          </div>
        <?php endforeach; ?>
      </div>

    <?php endif; ?>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
