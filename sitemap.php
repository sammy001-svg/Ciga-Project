<?php
/**
 * XML sitemap, built from what is actually published right now.
 *
 * Submit the address of this file in Google Search Console once, and every
 * new listing, shop and category is picked up without anybody doing anything.
 */

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/subscriptions.php';   // seller_live_sql()

header('Content-Type: application/xml; charset=utf-8');
header('X-Robots-Tag: noindex');          // index what it points at, not the file

$urls = [];

/** Add one entry. $when may be null. */
function sm(string $loc, ?string $when, string $freq, string $priority): void
{
    global $urls;
    $urls[] = [
        'loc'      => $loc,
        'lastmod'  => $when ? date('Y-m-d', strtotime($when)) : null,
        'freq'     => $freq,
        'priority' => $priority,
    ];
}

/* ------------------------------------------------------------- fixed pages */

sm(url(),                    null, 'daily',   '1.0');
sm(url('marketplace.php'),   null, 'daily',   '0.9');
sm(url('sellers.php'),       null, 'weekly',  '0.7');
sm(url('about.php'),         null, 'monthly', '0.6');
sm(url('team.php'),          null, 'weekly',  '0.7');
sm(url('contact.php'),       null, 'monthly', '0.6');
sm(url('become-seller.php'), null, 'monthly', '0.7');
sm(url('terms.php'),         null, 'yearly',  '0.3');
sm(url('privacy.php'),       null, 'yearly',  '0.3');

/* ------------------------------------------------------------- categories */

foreach (all('SELECT slug FROM categories ORDER BY sort, id') as $c) {
    sm(url('marketplace.php?category=' . urlencode($c['slug'])), null, 'daily', '0.8');
}

/* ------------------------------------ the service pages, from the database */

foreach (all("SELECT slug, updated_at FROM pages
               WHERE status='active' AND kind='service'
               ORDER BY sort, id") as $p) {
    sm(url('service.php?slug=' . urlencode($p['slug'])), $p['updated_at'], 'monthly', '0.6');
}

/* --------------------------------------------- real estate listings */

sm(url('properties.php'), null, 'daily', '0.8');

foreach (all("SELECT slug, updated_at FROM properties
               WHERE status <> 'disabled' ORDER BY sort, id") as $p) {
    sm(url('property.php?slug=' . urlencode($p['slug'])), $p['updated_at'], 'weekly', '0.7');
}

/* ------------------------------------------------------------------- shops */

foreach (all('SELECT s.slug, s.created_at FROM sellers s WHERE ' . seller_live_sql('s')
             . ' ORDER BY s.shop_name') as $s) {
    sm(url('shop.php?slug=' . urlencode($s['slug'])), $s['created_at'], 'weekly', '0.7');
}

/* ---------------------------------------------------------------- listings */

foreach (all("SELECT p.slug, p.updated_at, p.created_at
                FROM products p
                LEFT JOIN sellers s ON s.id = p.seller_id
               WHERE p.status='approved' AND (" . seller_live_sql('s') . " OR s.id IS NULL)
               ORDER BY p.id DESC
               LIMIT 5000") as $p) {
    sm(
        url('product.php?slug=' . urlencode($p['slug'])),
        $p['updated_at'] ?: $p['created_at'],
        'weekly',
        '0.8'
    );
}

/* ------------------------------------------------------------------ output */

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
<?php foreach ($urls as $u): ?>
  <url>
    <loc><?= e($u['loc']) ?></loc>
<?php if ($u['lastmod']): ?>
    <lastmod><?= e($u['lastmod']) ?></lastmod>
<?php endif; ?>
    <changefreq><?= e($u['freq']) ?></changefreq>
    <priority><?= e($u['priority']) ?></priority>
  </url>
<?php endforeach; ?>
</urlset>
