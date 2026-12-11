<?php
/**
 * Guard + menu for the seller area. Every page in seller/ requires this first.
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/cart.php';   // effective_price(), stars(), order helpers
require_once __DIR__ . '/../includes/products.php';
require_seller();

$seller = current_seller();

// An admin inspecting the area has no seller row of their own.
if (!$seller && is_admin()) {
    $seller = one("SELECT * FROM sellers WHERE status='approved' ORDER BY id LIMIT 1");
    if (!$seller) {
        flash('There are no approved sellers to inspect yet.', 'info');
        redirect('admin/sellers.php');
    }
}

$sellerId = (int) $seller['id'];

/* Counts for the menu pills. */
$newOrders = (int) val(
    "SELECT COUNT(DISTINCT oi.order_id) FROM order_items oi
      WHERE oi.seller_id=? AND oi.status='pending'",
    [$sellerId], 0
);
$pendingProducts = (int) val(
    "SELECT COUNT(*) FROM products WHERE seller_id=? AND status='pending'",
    [$sellerId], 0
);
$lowStock = (int) val(
    "SELECT COUNT(*) FROM products WHERE seller_id=? AND status='approved' AND stock <= 3",
    [$sellerId], 0
);

/* Where the subscription stands, so the menu can say so. */
$subState = subs_enabled() ? subscription_state($seller) : 'off';
$subDays  = subscription_days_left($seller);
$subPill  = null;
if ($subState === 'due') {
    $subPill = max(0, (int) $subDays) . 'd';
} elseif ($subState === 'lapsed' || $subState === 'none') {
    $subPill = '!';
}

$dashArea = 'seller';
$dashNav  = [
    'Overview' => [
        ['Dashboard',    'index.php',        'fa-dashboard',    null],
    ],
    'Selling' => [
        ['My products',  'products.php',     'fa-cubes',        $pendingProducts ?: null],
        ['Post a product', 'product-form.php', 'fa-plus-circle', null],
        ['Orders',       'orders.php',       'fa-shopping-cart', $newOrders ?: null],
        ['Reviews',      'reviews.php',      'fa-star-o',       null],
    ],
    'Money' => [
        ['Earnings & payouts', 'payouts.php', 'fa-money',       null],
    ],
    'Shop' => [
        ['Shop profile', 'profile.php',      'fa-shopping-bag', null],
    ],
];

if (subs_enabled()) {
    // Written from the site root, because the subscription page lives outside
    // seller/ - it is the one page a lapsed seller must still be able to open.
    $dashNav['Shop'][] = ['Subscription', '/subscription.php', 'fa-id-card-o', $subPill];
}

$dashActions = '<a class="btn btn-sm" href="' . e(url('seller/product-form.php')) . '">'
             . '<i class="fa fa-plus"></i> Post a product</a>';
