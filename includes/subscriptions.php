<?php
/**
 * Seller subscriptions.
 *
 * A shop sells on the marketplace while it holds a paid-up subscription. The
 * administrator writes the packages; a seller picks one and a billing period,
 * pays by whichever method the site accepts, and the administrator verifies
 * the payment. Verification is what starts the clock.
 *
 * Money is never taken automatically here. Nothing in this file talks to a
 * payment gateway: the seller tells us how they paid and the administrator
 * confirms it, which is how the rest of this marketplace already handles
 * money.
 *
 * The one fact every other page needs is `sellers.subscription_ends_on`. It is
 * a copy of the end date of the subscription that is currently paid for, kept
 * on the seller row so that deciding whether a shop is live is one indexed
 * comparison inside the catalogue query rather than a subquery per product.
 */

require_once __DIR__ . '/functions.php';

/** The billing periods on offer, and how long each one runs. */
function billing_periods(): array
{
    return [
        'monthly'   => ['Monthly',   '+1 month',  'month',   'price_monthly',   1],
        'quarterly' => ['Quarterly', '+3 months', 'quarter', 'price_quarterly', 3],
        'yearly'    => ['Yearly',    '+1 year',   'year',    'price_yearly',    12],
    ];
}

/**
 * Has the database caught up with this code?
 *
 * The files and the database are deployed separately - upload the files, then
 * run the upgrade - and in between, the code is asking for columns that are not
 * there yet. Before this check existed that meant a fatal error on the home
 * page, because the catalogue query is built from seller_live_sql(). So the
 * question is asked once per request, and until the answer is yes the whole
 * feature stands down: the marketplace behaves exactly as it did before
 * subscriptions existed, which is the right way to be wrong.
 *
 * It deliberately does NOT repair itself. Adding the columns is the easy half;
 * the other half is giving every shop that was already trading a complimentary
 * period, and MySQL commits implicitly on ALTER, so the two cannot be made one
 * transaction. A half-finished migration - columns added, periods not granted -
 * reads as "nobody has paid" and takes the entire marketplace dark. That is
 * worse than an error, because nobody notices it. So the upgrade is run once,
 * on purpose, from Admin > Settings > Housekeeping, where it is one button and
 * it does both halves in the right order.
 *
 * Which is also why the columns being there is not the test. The test is the
 * `subscriptions_installed` setting, written as the last act of a migration
 * that got all the way through. While one is running - columns already added,
 * periods still being granted - every other request coming in reads the marker
 * as absent and carries on serving the marketplace as it was. There is no
 * moment, however brief, when a paid-up shop looks unpaid.
 */
function subs_ready(bool $recheck = false): bool
{
    static $ready;
    if ($ready === null || $recheck) {
        $ready = setting('subscriptions_installed', '0') === '1' && subs_columns_present();
    }
    return $ready;
}

/**
 * Stop an admin page that needs the subscription columns when the database has
 * not been upgraded yet, and say what to do about it. Returns true when it has
 * taken over the page, so the caller returns without running its own queries.
 */
function subs_upgrade_needed(string $what = 'This page'): bool
{
    if (subs_ready(true)) {
        return false;
    }
    ?>
    <div class="dash-card">
      <div class="dash-card-head">
        <h3>The database has not been upgraded yet<small>One button, and nothing is
            lost</small></h3>
      </div>
      <div class="dash-card-body">
        <div class="alert alert-warn">
          <?= e($what) ?> needs two columns on the <code>sellers</code> table and the
          <code>packages</code> and <code>subscriptions</code> tables, and they are not
          there yet. This happens when the files have been uploaded but the upgrade has
          not been run. Until it is run the marketplace trades exactly as it did before
          subscriptions existed: every approved shop is live, and nobody is locked out.
        </div>
        <form method="post" action="<?= e(url('admin/settings.php')) ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="subs">
          <button class="btn"><i class="fa fa-wrench"></i> Upgrade the database now</button>
        </form>
        <p class="hint mt-2">It adds what is missing and leaves alone anything already
           there, so it is safe to press twice. Every shop that is already approved is
           given a complimentary period, so switching this on never empties the
           marketplace.</p>
      </div>
    </div>
    <?php
    require __DIR__ . '/dash-footer.php';
    return true;
}

/** Does `sellers` actually have the two columns the feature needs? */
function subs_columns_present(): bool
{
    try {
        $have = [];
        foreach (all('SHOW COLUMNS FROM `sellers`') as $c) {
            $have[$c['Field']] = true;
        }
        return isset($have['package_id'], $have['subscription_ends_on']);
    } catch (Throwable $e) {
        return false;                   // no `sellers` table at all: fresh install
    }
}

/**
 * Is the whole feature switched on?
 *
 * Both the administrator's switch and the state of the database. Every query
 * that names a subscription column is behind this, so an un-migrated database
 * degrades instead of failing.
 */
function subs_enabled(): bool
{
    return setting('subscriptions_enabled', '1') === '1' && subs_ready();
}

/**
 * Today, as the site reckons it. Everything that decides whether a period is
 * still running goes through this, so there is one answer rather than one per
 * query. Safe to put straight into SQL: it is generated, never submitted.
 */
function today(): string
{
    return date('Y-m-d');
}

/* ------------------------------------------------------------------ packages */

/** The packages a seller may choose from, cheapest first. */
function active_packages(): array
{
    static $rows;
    if ($rows === null) {
        try {
            $rows = all("SELECT * FROM packages WHERE status='active'
                         ORDER BY sort, price_monthly, id");
        } catch (Throwable $e) {
            $rows = [];                 // table not created yet
        }
    }
    return $rows;
}

/** One package by id or slug, whatever its status. */
function get_package($idOrSlug): ?array
{
    if ($idOrSlug === '' || $idOrSlug === null) {
        return null;
    }
    try {
        return one('SELECT * FROM packages WHERE id=? OR slug=? LIMIT 1',
                   [(int) $idOrSlug, (string) $idOrSlug]);
    } catch (Throwable $e) {
        return null;
    }
}

/** What a package costs for one period. */
function package_price(array $pkg, string $period): float
{
    $periods = billing_periods();
    $column  = $periods[$period][3] ?? 'price_monthly';
    return (float) ($pkg[$column] ?? 0);
}

/**
 * What the longer periods save against paying monthly, as a percentage.
 * Returns 0 when there is nothing to shout about.
 */
function package_saving(array $pkg, string $period): int
{
    $months  = billing_periods()[$period][4] ?? 1;
    $monthly = (float) $pkg['price_monthly'];
    $price   = package_price($pkg, $period);

    if ($months <= 1 || $monthly <= 0 || $price <= 0) {
        return 0;
    }
    $full = $monthly * $months;
    return $price >= $full ? 0 : (int) round(($full - $price) / $full * 100);
}

/** The perks list, one per line in the admin form. */
function package_perks(array $pkg): array
{
    $lines = preg_split('/\r\n|\r|\n/', (string) ($pkg['perks'] ?? ''));
    return array_values(array_filter(array_map('trim', $lines), fn($l) => $l !== ''));
}

/** "12 listings" or "Unlimited listings". */
function package_limit_label(array $row): string
{
    $n = (int) ($row['product_limit'] ?? 0);
    return $n > 0 ? $n . ' listing' . ($n === 1 ? '' : 's') : 'Unlimited listings';
}

/* ------------------------------------------------------------- subscriptions */

/** The subscription a shop is trading on right now, if any. */
function active_subscription(int $sellerId): ?array
{
    try {
        return one("SELECT s.*, p.slug AS package_slug
                      FROM subscriptions s
                      LEFT JOIN packages p ON p.id = s.package_id
                     WHERE s.seller_id=? AND s.status='active' AND s.ends_on >= ?
                     ORDER BY s.ends_on DESC LIMIT 1", [$sellerId, today()]);
    } catch (Throwable $e) {
        return null;
    }
}

/** A payment this shop has submitted and nobody has checked yet. */
function pending_subscription(int $sellerId): ?array
{
    try {
        return one("SELECT * FROM subscriptions
                     WHERE seller_id=? AND status='awaiting_payment'
                     ORDER BY id DESC LIMIT 1", [$sellerId]);
    } catch (Throwable $e) {
        return null;
    }
}

/** Every subscription a shop has ever held, newest first. */
function subscription_history(int $sellerId, int $limit = 50): array
{
    try {
        return all('SELECT * FROM subscriptions WHERE seller_id=?
                    ORDER BY id DESC LIMIT ' . max(1, $limit), [$sellerId]);
    } catch (Throwable $e) {
        return [];
    }
}

/**
 * May this shop trade? True when the feature is off, when the shop is paid up,
 * or while it is inside a grace period the administrator granted.
 */
function subscription_ok(?array $seller): bool
{
    if (!$seller) {
        return false;
    }
    if (!subs_enabled()) {
        return true;
    }
    $ends = $seller['subscription_ends_on'] ?? null;
    return $ends !== null && $ends >= today();
}

/** Days left, negative once it has lapsed, null when there is no subscription. */
function subscription_days_left(?array $seller): ?int
{
    $ends = $seller['subscription_ends_on'] ?? null;
    if (!$ends) {
        return null;
    }
    $end = strtotime($ends . ' 23:59:59');
    return (int) floor(($end - time()) / 86400);
}

/** Where a seller stands, in one word: 'ok', 'due', 'awaiting', 'lapsed', 'none'. */
function subscription_state(?array $seller): string
{
    if (!$seller) {
        return 'none';
    }
    if (subscription_ok($seller)) {
        $left = subscription_days_left($seller);
        return $left !== null && $left <= (int) setting('subscription_warn_days', '7')
            ? 'due' : 'ok';
    }
    if (pending_subscription((int) $seller['id'])) {
        return 'awaiting';
    }
    return ($seller['subscription_ends_on'] ?? null) ? 'lapsed' : 'none';
}

/** A pill for a subscription row's status. */
function subscription_badge(string $status): string
{
    $map = [
        'awaiting_payment' => ['warn',  'Awaiting payment'],
        'active'           => ['ok',    'Active'],
        'expired'          => ['muted', 'Expired'],
        'rejected'         => ['bad',   'Rejected'],
        'cancelled'        => ['muted', 'Cancelled'],
    ];
    [$cls, $label] = $map[$status] ?? ['muted', ucfirst($status)];
    return '<span class="badge badge-' . $cls . '">' . e($label) . '</span>';
}

/* ---------------------------------------------------------------- the gate */

/**
 * The SQL condition for "this shop's listings may be shown". Used by every
 * query that puts products in front of a visitor, so there is one definition
 * of a live shop rather than one per page.
 *
 * $alias is the `sellers` alias in the caller's query - our own string, never
 * anything a visitor sent.
 */
function seller_live_sql(string $alias = 's'): string
{
    $a = preg_replace('/[^a-z0-9_]/i', '', $alias) ?: 's';
    if (!subs_enabled()) {
        return "$a.status='approved'";
    }
    // today() rather than CURDATE(), so this and subscription_ok() are reading
    // the same calendar. db() already puts MySQL on PHP's clock; this makes it
    // true of the gate whatever the database is set to.
    return "($a.status='approved'"
         . " AND $a.subscription_ends_on IS NOT NULL"
         . " AND $a.subscription_ends_on >= '" . today() . "')";
}

/* ------------------------------------------------------------ buying a period */

/**
 * Record a seller's choice. The subscription is created unpaid: it starts
 * only when an administrator verifies the payment.
 *
 * @return array [subscription id, error message]
 */
function request_subscription(array $seller, array $pkg, string $period, array $payment): array
{
    if (!isset(billing_periods()[$period])) {
        return [null, 'Please choose how often you would like to pay.'];
    }
    $amount = package_price($pkg, $period);
    if ($amount <= 0) {
        return [null, 'That package is not available for that billing period.'];
    }

    // One open request at a time, so the administrator is never asked to
    // verify the same payment twice.
    if (pending_subscription((int) $seller['id'])) {
        return [null, 'You already have a payment waiting to be checked. '
                    . 'We will email you as soon as it is confirmed.'];
    }

    $id = insert('subscriptions', [
        'seller_id'         => (int) $seller['id'],
        'package_id'        => (int) $pkg['id'],
        'package_name'      => $pkg['name'],
        'period'            => $period,
        'amount'            => $amount,
        'product_limit'     => (int) $pkg['product_limit'],
        'commission_rate'   => $pkg['commission_rate'],
        'status'            => 'awaiting_payment',
        'payment_method'    => mb_substr(trim((string) ($payment['method'] ?? '')), 0, 60),
        'payment_reference' => mb_substr(trim((string) ($payment['reference'] ?? '')), 0, 120),
        'payment_note'      => mb_substr(trim((string) ($payment['note'] ?? '')), 0, 255),
        'created_at'        => date('Y-m-d H:i:s'),
    ]);

    return [$id, null];
}

/**
 * Verify a payment and start the period.
 *
 * A renewal picks up the day after the current period ends, so a seller who
 * pays early is not punished for it; otherwise it starts today.
 *
 * @return array [true/false, message]
 */
function activate_subscription(int $subId, ?int $adminId = null): array
{
    $sub = one('SELECT * FROM subscriptions WHERE id=?', [$subId]);
    if (!$sub) {
        return [false, 'That subscription no longer exists.'];
    }
    if ($sub['status'] === 'active') {
        return [false, 'That subscription is already active.'];
    }

    $seller = one('SELECT * FROM sellers WHERE id=?', [(int) $sub['seller_id']]);
    if (!$seller) {
        return [false, 'That shop no longer exists.'];
    }

    $length  = billing_periods()[$sub['period']][1] ?? '+1 month';
    $current = $seller['subscription_ends_on'] ?? null;
    $start   = ($current && $current >= today())
        ? date('Y-m-d', strtotime($current . ' +1 day'))
        : today();
    $end     = date('Y-m-d', strtotime($start . ' ' . $length . ' -1 day'));

    $pdo = db();
    $own = !$pdo->inTransaction();
    if ($own) {
        $pdo->beginTransaction();
    }
    try {
        update('subscriptions', [
            'status'      => 'active',
            'starts_on'   => $start,
            'ends_on'     => $end,
            'verified_by' => $adminId,
            'verified_at' => date('Y-m-d H:i:s'),
        ], 'id=?', [$subId]);

        $sellerData = [
            'package_id'           => $sub['package_id'],
            'subscription_ends_on' => $end,
        ];
        // The package may set its own commission; otherwise leave what is there.
        if ($sub['commission_rate'] !== null) {
            $sellerData['commission_rate'] = $sub['commission_rate'];
        }
        update('sellers', $sellerData, 'id=?', [(int) $sub['seller_id']]);

        // A shop that was only ever waiting on its first payment goes live now.
        if ($seller['status'] === 'pending') {
            update('sellers', ['status' => 'approved', 'approved_at' => date('Y-m-d H:i:s')],
                   'id=?', [(int) $sub['seller_id']]);
        }

        if ($own) {
            $pdo->commit();
        }
    } catch (Throwable $e) {
        if ($own && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    notify_subscription_active($seller, $sub, $start, $end);

    return [true, 'Payment verified. ' . $seller['shop_name'] . ' is paid up until '
                  . date_nice($end) . '.'];
}

/** Turn a payment down, with a reason the seller will read. */
function reject_subscription(int $subId, string $reason, ?int $adminId = null): array
{
    $sub = one('SELECT * FROM subscriptions WHERE id=?', [$subId]);
    if (!$sub) {
        return [false, 'That subscription no longer exists.'];
    }
    if ($sub['status'] === 'active') {
        return [false, 'That subscription is already active. Cancel it instead.'];
    }

    update('subscriptions', [
        'status'        => 'rejected',
        'reject_reason' => mb_substr(trim($reason), 0, 255),
        'verified_by'   => $adminId,
        'verified_at'   => date('Y-m-d H:i:s'),
    ], 'id=?', [$subId]);

    $seller = one('SELECT * FROM sellers WHERE id=?', [(int) $sub['seller_id']]);
    if ($seller) {
        $user = one('SELECT email, name FROM users WHERE id=?', [(int) $seller['user_id']]);
        if ($user) {
            send_mail(
                $user['email'],
                'We could not confirm your subscription payment — ' . SITE_SHORT,
                '<p>Hello ' . e($user['name']) . ',</p>'
                . '<p>We were not able to confirm the payment for the <strong>'
                . e($sub['package_name']) . '</strong> package on <strong>'
                . e($seller['shop_name']) . '</strong>.</p>'
                . ($reason !== '' ? '<p><strong>Reason:</strong> ' . e($reason) . '</p>' : '')
                . '<p>Please open <strong>Subscription</strong> in your seller area to submit '
                . 'the payment details again, or get in touch and we will help.</p>'
            );
        }
    }

    return [true, 'The payment has been turned down and the seller told why.'];
}

/** Stop a subscription that is running, and take the shop's listings down with it. */
function cancel_subscription(int $subId, ?int $adminId = null): array
{
    $sub = one('SELECT * FROM subscriptions WHERE id=?', [$subId]);
    if (!$sub) {
        return [false, 'That subscription no longer exists.'];
    }

    update('subscriptions', [
        'status'      => 'cancelled',
        'verified_by' => $adminId,
        'verified_at' => date('Y-m-d H:i:s'),
    ], 'id=?', [$subId]);

    // Only pull the shop down if this was the subscription it was trading on.
    $still = active_subscription((int) $sub['seller_id']);
    update('sellers', ['subscription_ends_on' => $still['ends_on'] ?? null],
           'id=?', [(int) $sub['seller_id']]);

    return [true, 'The subscription has been cancelled.'];
}

/**
 * Give a shop a period without a payment: a free trial, a goodwill extension,
 * or the complimentary window every shop got when subscriptions were switched
 * on. Recorded like any other subscription so the history stays honest.
 */
function grant_subscription(int $sellerId, int $days, string $note, ?int $adminId = null): array
{
    $seller = one('SELECT * FROM sellers WHERE id=?', [$sellerId]);
    if (!$seller) {
        return [false, 'That shop no longer exists.'];
    }

    $current = $seller['subscription_ends_on'] ?? null;
    $start   = ($current && $current >= today())
        ? date('Y-m-d', strtotime($current . ' +1 day'))
        : today();
    $end     = date('Y-m-d', strtotime($start . ' +' . max(1, $days) . ' days -1 day'));

    $pkg = $seller['package_id'] ? get_package((int) $seller['package_id']) : null;

    insert('subscriptions', [
        'seller_id'     => $sellerId,
        'package_id'    => $pkg['id'] ?? null,
        'package_name'  => $pkg['name'] ?? 'Complimentary',
        'period'        => 'monthly',
        'amount'        => 0,
        'product_limit' => (int) ($pkg['product_limit'] ?? 0),
        'status'        => 'active',
        'payment_note'  => mb_substr($note, 0, 255),
        'starts_on'     => $start,
        'ends_on'       => $end,
        'verified_by'   => $adminId,
        'verified_at'   => date('Y-m-d H:i:s'),
        'created_at'    => date('Y-m-d H:i:s'),
    ]);

    update('sellers', ['subscription_ends_on' => $end], 'id=?', [$sellerId]);

    return [true, $seller['shop_name'] . ' is now covered until ' . date_nice($end) . '.'];
}

/* -------------------------------------------------------------- the listing cap */

/** How many listings this shop may hold, 0 meaning no limit. */
function seller_product_limit(?array $seller): int
{
    if (!$seller || !subs_enabled()) {
        return 0;
    }
    $sub = active_subscription((int) $seller['id']);
    if ($sub) {
        return (int) $sub['product_limit'];
    }
    $pkg = $seller['package_id'] ? get_package((int) $seller['package_id']) : null;
    return (int) ($pkg['product_limit'] ?? 0);
}

/** Listings that count against the cap: everything but what the shop deleted. */
function seller_product_count(int $sellerId): int
{
    return (int) val("SELECT COUNT(*) FROM products
                      WHERE seller_id=? AND status IN ('approved','pending','draft')",
                     [$sellerId], 0);
}

/** May this shop post one more listing? */
function can_post_product(?array $seller, ?string &$why = null): bool
{
    if (!$seller) {
        $why = 'Your shop is not set up yet.';
        return false;
    }
    if (!subscription_ok($seller)) {
        $why = 'Your subscription has lapsed, so new listings are on hold until it is renewed.';
        return false;
    }
    $limit = seller_product_limit($seller);
    if ($limit > 0 && seller_product_count((int) $seller['id']) >= $limit) {
        $why = 'Your package covers ' . $limit . ' listing' . ($limit === 1 ? '' : 's') . '. '
             . 'Move up a package to post more.';
        return false;
    }
    $why = null;
    return true;
}

/* ------------------------------------------------------------------- upkeep */

/**
 * Mark the subscriptions whose last day has passed. The live gate is the date
 * comparison, so this is only so that reports and lists read correctly.
 */
function expire_subscriptions(): int
{
    try {
        return q("UPDATE subscriptions SET status='expired'
                   WHERE status='active' AND ends_on < ?", [today()])->rowCount();
    } catch (Throwable $e) {
        return 0;
    }
}

/* ------------------------------------------------------------------ e-mails */

/** Tell the administrator that money is waiting to be checked. */
function notify_subscription_requested(array $seller, array $sub, array $user): void
{
    $periods = billing_periods();
    send_mail(
        MAIL_ADMIN,
        'Subscription payment to verify — ' . $seller['shop_name'],
        '<p><strong>' . e($seller['shop_name']) . '</strong> has submitted a subscription '
        . 'payment.</p>'
        . '<table cellpadding="4" style="border-collapse:collapse">'
        . '<tr><td><strong>Package</strong></td><td>' . e($sub['package_name']) . '</td></tr>'
        . '<tr><td><strong>Period</strong></td><td>'
        . e($periods[$sub['period']][0] ?? $sub['period']) . '</td></tr>'
        . '<tr><td><strong>Amount</strong></td><td>' . e(money($sub['amount'])) . '</td></tr>'
        . '<tr><td><strong>Paid by</strong></td><td>'
        . e($sub['payment_method'] ?: '—') . '</td></tr>'
        . '<tr><td><strong>Reference</strong></td><td>'
        . e($sub['payment_reference'] ?: '—') . '</td></tr>'
        . '<tr><td><strong>Seller</strong></td><td>' . e($user['name']) . ' — '
        . e($user['email']) . '</td></tr>'
        . '</table>'
        . ($sub['payment_note'] ? '<p><strong>Their note:</strong> '
                                 . e($sub['payment_note']) . '</p>' : '')
        . '<p>Check it under <strong>Admin &rarr; Subscriptions</strong>.</p>'
    );
}

/** Tell the seller their shop is live. */
function notify_subscription_active(array $seller, array $sub, string $start, string $end): void
{
    $user = one('SELECT email, name FROM users WHERE id=?', [(int) $seller['user_id']]);
    if (!$user) {
        return;
    }
    send_mail(
        $user['email'],
        'Your subscription is active — ' . SITE_SHORT,
        '<p>Hello ' . e($user['name']) . ',</p>'
        . '<p>We have confirmed your payment for the <strong>' . e($sub['package_name'])
        . '</strong> package. <strong>' . e($seller['shop_name']) . '</strong> is live on the '
        . 'marketplace from ' . e(date_nice($start)) . ' until <strong>'
        . e(date_nice($end)) . '</strong>.</p>'
        . '<p>You can post listings, take orders and manage your shop from your seller area now.'
        . '</p>'
        . '<p>We will remind you before the period ends so your listings stay up.</p>'
    );
}

/* --------------------------------------------------------- install / upgrade */

/**
 * The two tables and the two seller columns. Split out from the rest so the
 * installer can create them, seed the packages, and only then hand out the
 * complimentary periods, which reads the right way round in its log.
 *
 * @return int columns added
 */
function ensure_subscription_tables(): int
{
    q("CREATE TABLE IF NOT EXISTS `packages` (
        `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `name`            VARCHAR(80)  NOT NULL,
        `slug`            VARCHAR(100) NOT NULL,
        `tagline`         VARCHAR(160) DEFAULT NULL,
        `price_monthly`   DECIMAL(10,2) NOT NULL DEFAULT 0.00,
        `price_quarterly` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
        `price_yearly`    DECIMAL(10,2) NOT NULL DEFAULT 0.00,
        `product_limit`   INT UNSIGNED  NOT NULL DEFAULT 0,
        `commission_rate` DECIMAL(5,2)  DEFAULT NULL,
        `perks`           TEXT,
        `is_popular`      TINYINT(1)   NOT NULL DEFAULT 0,
        `sort`            INT          NOT NULL DEFAULT 0,
        `status`          ENUM('active','hidden') NOT NULL DEFAULT 'active',
        `created_at`      DATETIME     NOT NULL,
        PRIMARY KEY (`id`),
        UNIQUE KEY `slug` (`slug`),
        KEY `status_sort` (`status`,`sort`)
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    q("CREATE TABLE IF NOT EXISTS `subscriptions` (
        `id`                INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `seller_id`         INT UNSIGNED NOT NULL,
        `package_id`        INT UNSIGNED DEFAULT NULL,
        `package_name`      VARCHAR(80)  NOT NULL,
        `period`            ENUM('monthly','quarterly','yearly') NOT NULL DEFAULT 'monthly',
        `amount`            DECIMAL(10,2) NOT NULL DEFAULT 0.00,
        `product_limit`     INT UNSIGNED  NOT NULL DEFAULT 0,
        `commission_rate`   DECIMAL(5,2)  DEFAULT NULL,
        `status`            ENUM('awaiting_payment','active','expired','rejected','cancelled')
                              NOT NULL DEFAULT 'awaiting_payment',
        `payment_method`    VARCHAR(60)  DEFAULT NULL,
        `payment_reference` VARCHAR(120) DEFAULT NULL,
        `payment_note`      VARCHAR(255) DEFAULT NULL,
        `reject_reason`     VARCHAR(255) DEFAULT NULL,
        `starts_on`         DATE         DEFAULT NULL,
        `ends_on`           DATE         DEFAULT NULL,
        `verified_by`       INT UNSIGNED DEFAULT NULL,
        `verified_at`       DATETIME     DEFAULT NULL,
        `created_at`        DATETIME     NOT NULL,
        PRIMARY KEY (`id`),
        KEY `seller_status` (`seller_id`,`status`),
        KEY `ends_on` (`ends_on`),
        KEY `status` (`status`),
        CONSTRAINT `fk_sub_seller` FOREIGN KEY (`seller_id`)
          REFERENCES `sellers` (`id`) ON DELETE CASCADE,
        CONSTRAINT `fk_sub_package` FOREIGN KEY (`package_id`)
          REFERENCES `packages` (`id`) ON DELETE SET NULL
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $added = 0;
    $have  = [];
    foreach (all('SHOW COLUMNS FROM `sellers`') as $c) {
        $have[$c['Field']] = true;
    }
    if (!isset($have['package_id'])) {
        q('ALTER TABLE `sellers` ADD COLUMN `package_id` INT UNSIGNED DEFAULT NULL
           AFTER `commission_rate`');
        $added++;
    }
    if (!isset($have['subscription_ends_on'])) {
        q('ALTER TABLE `sellers` ADD COLUMN `subscription_ends_on` DATE DEFAULT NULL
           AFTER `package_id`');
        q('ALTER TABLE `sellers` ADD KEY `subscription_ends_on` (`subscription_ends_on`)');
        $added++;
    }

    return $added;
}

/**
 * Make sure the tables are there and that no shop which was already trading is
 * taken down by the change: every approved shop without a subscription is
 * given a complimentary period, so the marketplace looks the same the moment
 * this goes live.
 *
 * Safe to run at any time.
 *
 * @return string[] log lines
 */
function ensure_subscriptions(): array
{
    $added = ensure_subscription_tables();

    // The columns exist now, so let the rest of this request - and the grace
    // grant below - stop pretending the feature is unavailable.
    subs_ready(true);

    $log   = [];
    $log[] = $added
        ? "$added subscription column(s) added to the shops table."
        : 'The subscription columns were already in place.';

    // Nobody loses their shop because we turned billing on. Every approved
    // shop that has never had a subscription gets a complimentary period.
    $grace   = max(1, (int) setting('subscription_grace_days', '30'));
    $orphans = all("SELECT id FROM sellers
                     WHERE status='approved' AND subscription_ends_on IS NULL");
    foreach ($orphans as $o) {
        grant_subscription((int) $o['id'], $grace,
                           'Complimentary period when subscriptions were switched on');
    }
    $log[] = $orphans
        ? count($orphans) . ' shop(s) already trading were given ' . $grace
          . ' complimentary days, so nothing disappeared from the marketplace.'
        : 'Every approved shop already has a subscription.';

    $expired = expire_subscriptions();
    if ($expired) {
        $log[] = "$expired subscription(s) had run out and are now marked expired.";
    }

    $packages = (int) val('SELECT COUNT(*) FROM packages', [], 0);
    $log[]    = $packages
        ? "$packages package(s) are on offer."
        : 'No packages yet — add one under Admin → Packages before sellers can subscribe.';

    // Last, and only now: the tables exist, and every shop that was trading has
    // a period. Until this line runs, every other request has been treating the
    // feature as unavailable and serving the marketplace unchanged.
    setting_set('subscriptions_installed', '1');
    subs_ready(true);

    return $log;
}
