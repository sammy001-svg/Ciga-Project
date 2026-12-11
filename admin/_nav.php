<?php
/**
 * Guard + menu for the administration area.
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/cart.php';   // effective_price(), stars(), order helpers
require_once __DIR__ . '/../includes/products.php';
require_admin();

/* Counts that drive the menu pills. */
$pendingSellers  = (int) val("SELECT COUNT(*) FROM sellers   WHERE status='pending'", [], 0);
$pendingProducts = (int) val("SELECT COUNT(*) FROM products  WHERE status='pending'", [], 0);
$newOrders       = (int) val("SELECT COUNT(*) FROM orders    WHERE status='pending'", [], 0);
$pendingReviews  = (int) val("SELECT COUNT(*) FROM reviews   WHERE status='pending'", [], 0);
$newInquiries    = (int) val("SELECT COUNT(*) FROM inquiries WHERE status='new'",     [], 0);
$duePayouts      = (int) val("SELECT COUNT(*) FROM payouts   WHERE status='pending'", [], 0);
// The menu is drawn on every admin page, so this one must never be the thing
// that stops the admin area opening: before the upgrade has been run there is
// no subscriptions table to count, and the back office is exactly where
// somebody needs to go to fix that.
$dueSubs = 0;
if (subs_ready()) {
    try {
        $dueSubs = (int) val("SELECT COUNT(*) FROM subscriptions
                               WHERE status='awaiting_payment'", [], 0);
    } catch (Throwable $e) {
        $dueSubs = 0;
    }
}

$dashArea = 'admin';
$dashNav  = [
    'Overview' => [
        ['Dashboard',  'index.php',   'fa-tachometer', null],
        ['Reports',    'reports.php', 'fa-bar-chart',  null],
    ],
    'Marketplace' => [
        ['Products',   'products.php',   'fa-cubes',         $pendingProducts ?: null],
        ['Orders',     'orders.php',     'fa-shopping-cart', $newOrders ?: null],
        ['Categories', 'categories.php', 'fa-tags',          null],
        ['Reviews',    'reviews.php',    'fa-star-o',        $pendingReviews ?: null],
    ],
    'People' => [
        ['Sellers',       'sellers.php', 'fa-shopping-bag', $pendingSellers ?: null],
        ['Users',         'users.php',   'fa-users',        null],
        ['Board & Staff', 'team.php',    'fa-id-badge',     null],
        ['Payouts',       'payouts.php', 'fa-money',        $duePayouts ?: null],
    ],
    'Subscriptions' => [
        ['Packages',      'packages.php',      'fa-tags',        null],
        ['Subscriptions', 'subscriptions.php', 'fa-id-card-o',   $dueSubs ?: null],
    ],
    'Communication' => [
        ['Enquiries',  'inquiries.php', 'fa-envelope-o', $newInquiries ?: null],
        ['Chatbot',    'chatbot.php',   'fa-comments-o', null],
    ],
    'Real estate' => [
        ['Listings',   'properties.php', 'fa-building-o', null],
    ],
    'Content' => [
        ['Pages',      'pages.php',    'fa-file-text-o', null],
        ['Settings',   'settings.php', 'fa-cog',         null],
    ],
];
