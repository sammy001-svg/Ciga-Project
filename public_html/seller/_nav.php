<?php
/**
 * Guard + menu for the seller area. Every page in seller/ requires this first.
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/cart.php';   // effective_price(), stars(), order helpers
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

$dashActions = '<a class="btn btn-sm" href="' . e(url('seller/product-form.php')) . '">'
             . '<i class="fa fa-plus"></i> Post a product</a>';
