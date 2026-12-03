<?php
/**
 * Real estate listings — the data side of Ciga Realty's property pages.
 *
 * Listings live in their own tables rather than in the `pages` CMS table,
 * because a property is a record with a price, a size and a set of
 * photographs, not a page of prose.
 */

require_once __DIR__ . '/functions.php';

/** How many listings a results page shows. */
const PROPERTIES_PER_PAGE = 9;

/** The kinds of property the admin form offers. */
function property_kinds(): array
{
    return ['House', 'Apartment', 'Villa', 'Townhouse', 'Office',
            'Shop', 'Warehouse', 'Land', 'Hotel', 'Mixed use'];
}

/**
 * Search and filter the listings.
 *
 * Accepts: q, type (sale|rent), kind, city, min, max, beds, sort, page, per.
 * Returns [rows, total, pages, page] — the same shape as find_products().
 */
function find_properties(array $f = []): array
{
    $where  = ["p.status <> 'disabled'"];
    $params = [];

    foreach (search_words($f['q'] ?? '') as $w) {
        $where[] = '(p.title LIKE ? OR p.subtitle LIKE ? OR p.intro LIKE ?'
                 . ' OR p.body LIKE ? OR p.location LIKE ? OR p.city LIKE ?'
                 . ' OR p.property_kind LIKE ? OR p.reference LIKE ?)';
        $like = '%' . $w . '%';
        array_push($params, $like, $like, $like, $like, $like, $like, $like, $like);
    }

    if (in_array($f['type'] ?? '', ['sale', 'rent'], true)) {
        $where[]  = 'p.listing_type = ?';
        $params[] = $f['type'];
    }
    if (!empty($f['kind'])) {
        $where[]  = 'p.property_kind = ?';
        $params[] = $f['kind'];
    }
    if (!empty($f['city'])) {
        $where[]  = 'p.city = ?';
        $params[] = $f['city'];
    }
    if (isset($f['min']) && $f['min'] !== '' && is_numeric($f['min'])) {
        $where[]  = 'p.price >= ?';
        $params[] = (float) $f['min'];
    }
    if (isset($f['max']) && $f['max'] !== '' && is_numeric($f['max'])) {
        $where[]  = 'p.price <= ?';
        $params[] = (float) $f['max'];
    }
    if (!empty($f['beds']) && is_numeric($f['beds'])) {
        $where[]  = 'p.bedrooms >= ?';
        $params[] = (int) $f['beds'];
    }

    $sql   = ' FROM properties p WHERE ' . implode(' AND ', $where);
    $total = (int) val('SELECT COUNT(*)' . $sql, $params, 0);

    $orders = [
        'newest'   => 'p.created_at DESC, p.id DESC',
        'cheapest' => 'p.price ASC',
        'dearest'  => 'p.price DESC',
        'biggest'  => 'p.size_sqm DESC',
        'name'     => 'p.title ASC',
    ];
    $chosen = $f['sort'] ?? '';
    $order  = $orders[$chosen] ?? ('p.featured DESC, p.sort ASC, ' . $orders['newest']);

    $per = (int) ($f['per'] ?? PROPERTIES_PER_PAGE);
    [$limit, $offset, $pages, $page] = paginate($total, $per, (int) ($f['page'] ?? 1));

    $rows = all(
        'SELECT p.*,
                (SELECT file FROM property_images WHERE property_id=p.id
                  ORDER BY sort,id LIMIT 1) AS image,
                (SELECT COUNT(*) FROM property_images WHERE property_id=p.id) AS photo_count'
        . $sql . ' ORDER BY ' . $order . ' LIMIT ' . $limit . ' OFFSET ' . $offset,
        $params
    );

    return [$rows, $total, $pages, $page];
}

/** One listing by slug, or null. Disabled listings stay hidden. */
function find_property(string $slug): ?array
{
    return one("SELECT * FROM properties WHERE slug=? AND status <> 'disabled'", [$slug]);
}

/** Every photograph of a listing, in display order. */
function property_photos(int $id): array
{
    return all('SELECT * FROM property_images WHERE property_id=? ORDER BY sort,id', [$id]);
}

/** The featured listings, for the home page. */
function featured_properties(int $limit = 3): array
{
    $limit = max(1, min(12, $limit));
    return all(
        "SELECT p.*,
                (SELECT file FROM property_images WHERE property_id=p.id
                  ORDER BY sort,id LIMIT 1) AS image,
                (SELECT COUNT(*) FROM property_images WHERE property_id=p.id) AS photo_count
           FROM properties p
          WHERE p.status='active'
          ORDER BY p.featured DESC, p.sort ASC, p.created_at DESC
          LIMIT $limit"
    );
}

/** Listings for the navigation menu: just enough to build a link. */
function nav_properties(int $limit = 8): array
{
    $limit = max(1, min(20, $limit));
    return all("SELECT slug, title, listing_type FROM properties
                 WHERE status <> 'disabled' ORDER BY featured DESC, sort, id LIMIT $limit");
}

/** The towns that actually have listings, for the filter menu. */
function property_cities(): array
{
    return all("SELECT city, COUNT(*) AS n FROM properties
                 WHERE status <> 'disabled' AND city IS NOT NULL AND city <> ''
                 GROUP BY city ORDER BY city");
}

/** "$185,000" for a sale, "$1,200 / month" for a rental. */
function property_price(array $p): string
{
    $price = money($p['price'] ?? 0);
    if (($p['listing_type'] ?? 'sale') === 'rent') {
        $period = trim((string) ($p['rent_period'] ?? 'month'));
        return $price . ' / ' . ($period !== '' ? $period : 'month');
    }
    return $price;
}

/** "For sale" / "To let" / "Sold". */
function property_status_label(array $p): string
{
    if (($p['status'] ?? '') === 'sold') {
        return ($p['listing_type'] ?? 'sale') === 'rent' ? 'Let' : 'Sold';
    }
    return ($p['listing_type'] ?? 'sale') === 'rent' ? 'To let' : 'For sale';
}

/** The address line shown under a title. */
function property_where(array $p): string
{
    $bits = array_filter([
        trim((string) ($p['location'] ?? '')),
        trim((string) ($p['city'] ?? '')),
        trim((string) ($p['country'] ?? '')),
    ], 'strlen');
    return implode(', ', array_unique($bits));
}

/** The URL of a listing photograph, falling back to the placeholder. */
function property_image_url(?string $file): string
{
    if ($file === null || $file === '') {
        return asset('img/placeholder.svg');
    }
    return upload_url($file, 'properties');
}

/** The small copy, for grids. */
function property_thumb_url(?string $file): string
{
    if ($file === null || $file === '') {
        return asset('img/placeholder.svg');
    }
    return upload_url($file, 'properties', 'thumb');
}
