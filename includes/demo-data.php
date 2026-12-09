<?php
/**
 * Optional sample data: three shops and ten listings with photographs, so a
 * brand-new installation looks like a working marketplace instead of an empty
 * one. Everything it creates is tagged, and Admin > Settings has a button
 * that removes it again in one click.
 *
 * The photographs in assets/img/samples are public-domain / CC0 images.
 */

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/subscriptions.php';

/** Marks every row this file creates, so it can all be found and removed. */
const DEMO_TAG = 'SAMPLE';

/* ------------------------------------------------------------------ shops */

function demo_shops(): array
{
    return [
        'kakata-agro-supplies' => [
            'shop_name'   => 'Kakata Agro Supplies',
            'description' => 'A farmers\' cooperative in Margibi County supplying rice, cassava, '
                           . 'maize and ginger. Everything is graded and bagged at our depot in '
                           . 'Kakata, with delivery into Monrovia twice a week.',
            'phone'       => '+231 77 765 2359',
            'whatsapp'    => '+231 77 765 2359',
            'city'        => 'Kakata',
            'sector'      => 'Agriculture & Produce',
            'address'     => 'Depot Road, Kakata',
        ],
        'bong-cocoa-union' => [
            'shop_name'   => 'Bong County Cocoa Union',
            'description' => 'A union of 240 smallholder cocoa and palm farmers around Gbarnga. '
                           . 'We ferment and sun-dry our own beans, press red palm oil in season, '
                           . 'and harvest forest honey from hives kept in the cocoa shade.',
            'phone'       => '+231 88 651 4348',
            'whatsapp'    => '+231 88 651 4348',
            'city'        => 'Gbarnga',
            'sector'      => 'Agriculture & Produce',
            'address'     => 'Gbarnga Market Road, Bong County',
        ],
        'monrovia-building-supplies' => [
            'shop_name'   => 'Monrovia Building Supplies',
            'description' => 'Blocks, sawn hardwood and hand tools for builders across '
                           . 'Montserrado. Yard collection any weekday, and tipper delivery '
                           . 'anywhere inside Monrovia.',
            'phone'       => '+231 88 651 4348',
            'whatsapp'    => '',
            'city'        => 'Monrovia',
            'sector'      => 'Construction & Materials',
            'address'     => 'Old CID Road, Mamba Point, Monrovia',
        ],
    ];
}

/* --------------------------------------------------------------- listings */

function demo_products(): array
{
    return [
        [
            'shop' => 'kakata-agro-supplies', 'cat' => 'agriculture-produce',
            'name' => 'Parboiled Rice — 25kg bag',
            'short' => 'Locally grown parboiled rice, cleaned, graded and bagged at our Kakata depot.',
            'body' => '<p>Parboiled rice grown by our member farms across Margibi County. The paddy '
                    . 'is steamed before milling, which hardens the grain, keeps more of the '
                    . 'goodness in it and stops it breaking up in the pot.</p>'
                    . '<p>Each bag is cleaned, graded and weighed at the depot. We can bag to '
                    . '25kg or 50kg for wholesale orders — ask before you order.</p>'
                    . '<ul><li>Moisture below 14%</li><li>Double-stitched polypropylene bag</li>'
                    . '<li>Collection in Kakata, or delivery into Monrovia</li></ul>',
            'price' => 32.50, 'sale' => 29.00, 'unit' => 'bag', 'stock' => 180,
            'min' => 1, 'sku' => 'KAS-RICE-25', 'featured' => 1,
            'images' => ['rice-parboiled', 'rice-handful', 'rice-white'],
        ],
        [
            'shop' => 'bong-cocoa-union', 'cat' => 'agriculture-produce',
            'name' => 'Red Palm Oil — 5 litre jerrycan',
            'short' => 'Cold-pressed red palm oil from our own groves, filtered and sealed in 5 litre cans.',
            'body' => '<p>Pressed from fresh palm fruit within a day of harvest, then settled and '
                    . 'filtered. The deep red colour is the carotene — nothing is added and '
                    . 'nothing is bleached out of it.</p>'
                    . '<p>Supplied in food-grade jerrycans with a tamper seal. Larger drums are '
                    . 'available in season from October to March.</p>',
            'price' => 18.00, 'sale' => 0, 'unit' => 'jerrycan', 'stock' => 90,
            'min' => 1, 'sku' => 'BCU-OIL-5L', 'featured' => 1,
            'images' => ['palm-oil', 'palm-oil-bottle', 'palm-oil-market'],
        ],
        [
            'shop' => 'kakata-agro-supplies', 'cat' => 'agriculture-produce',
            'name' => 'Cassava Flour (gari) — 10kg',
            'short' => 'Fine white gari, grated and roasted the same week, in sealed 10kg sacks.',
            'body' => '<p>Cassava from our member farms is peeled, grated, pressed and roasted '
                    . 'within days of lifting, which is what keeps gari sweet rather than sour.</p>'
                    . '<p>Sifted fine and packed in sealed 10kg sacks. Keeps for months in a dry '
                    . 'store.</p>',
            'price' => 14.75, 'sale' => 0, 'unit' => 'sack', 'stock' => 0,
            'min' => 1, 'sku' => 'KAS-GARI-10', 'featured' => 0,
            'images' => ['cassava-flour'],
        ],
        [
            'shop' => 'bong-cocoa-union', 'cat' => 'agriculture-produce',
            'name' => 'Fermented Cocoa Beans — 50kg sack',
            'short' => 'Six-day fermented, sun-dried cocoa beans from 240 smallholder farms in Bong County.',
            'body' => '<p>Fermented for six days in wooden boxes, then sun-dried on raised beds '
                    . 'until the moisture is down to 7%. Graded and hand-sorted before bagging.</p>'
                    . '<p>Export documentation can be arranged for container quantities. Samples '
                    . 'go out free to serious buyers.</p>'
                    . '<ul><li>Bean count 95–105 per 100g</li><li>Moisture 7%</li>'
                    . '<li>Jute sacks, 50kg</li></ul>',
            'price' => 145.00, 'sale' => 138.00, 'unit' => 'sack', 'stock' => 36,
            'min' => 1, 'sku' => 'BCU-COCOA-50', 'featured' => 1,
            'images' => ['cocoa-sack', 'cocoa-beans', 'cocoa-barrel', 'cocoa-pods'],
        ],
        [
            'shop' => 'kakata-agro-supplies', 'cat' => 'agriculture-produce',
            'name' => 'Dried Maize — 50kg bag',
            'short' => 'Yellow maize, sun-dried and winnowed, suitable for milling or animal feed.',
            'body' => '<p>Yellow maize dried on raised beds and winnowed clean. Sold by the 50kg '
                    . 'bag for milling, brewing or feed.</p>'
                    . '<p>Price moves with the season — ask us for a quote on ten bags or more.</p>',
            'price' => 26.00, 'sale' => 0, 'unit' => 'bag', 'stock' => 240,
            'min' => 2, 'sku' => 'KAS-MAIZE-50', 'featured' => 0,
            'images' => ['maize-kernels', 'maize-cobs', 'maize-handful'],
        ],
        [
            'shop' => 'kakata-agro-supplies', 'cat' => 'agriculture-produce',
            'name' => 'Fresh Ginger — 20kg crate',
            'short' => 'Freshly lifted ginger, washed and crated, strong aroma and low fibre.',
            'body' => '<p>Lifted to order and washed the same day, so it reaches you firm. Our '
                    . 'variety is low in fibre with a strong, hot aroma, which is what the '
                    . 'processors look for.</p>'
                    . '<p>Crated at 20kg. We can hold a standing weekly order.</p>',
            'price' => 41.00, 'sale' => 37.50, 'unit' => 'crate', 'stock' => 28,
            'min' => 1, 'sku' => 'KAS-GING-20', 'featured' => 0,
            'images' => ['ginger-roots', 'ginger-hand'],
        ],
        [
            'shop' => 'bong-cocoa-union', 'cat' => 'agriculture-produce',
            'name' => 'Natural Forest Honey — 1 litre',
            'short' => 'Raw, unheated honey from hives kept in the shade of our cocoa farms.',
            'body' => '<p>Taken from hives kept under the cocoa canopy, strained cold and never '
                    . 'heated, so the pollen and enzymes stay in it. It sets firm in a cool store '
                    . 'and loosens again in warm weather — that is what raw honey does.</p>',
            'price' => 12.00, 'sale' => 0, 'unit' => 'bottle', 'stock' => 64,
            'min' => 1, 'sku' => 'BCU-HONEY-1L', 'featured' => 1,
            'images' => ['honey-jars'],
        ],
        [
            'shop' => 'monrovia-building-supplies', 'cat' => 'construction-materials',
            'name' => 'Concrete Blocks — 6 inch',
            'short' => 'Vibrated 6 inch sandcrete blocks, cured 14 days before they leave the yard.',
            'body' => '<p>Machine-vibrated blocks made to a 1:6 mix and cured for a full fourteen '
                    . 'days before they leave the yard, which is what stops them crumbling on the '
                    . 'wall.</p>'
                    . '<p>Priced per block. Tipper delivery anywhere inside Monrovia; ask for a '
                    . 'rate to your site.</p>',
            'price' => 1.35, 'sale' => 0, 'unit' => 'block', 'stock' => 4800,
            'min' => 50, 'sku' => 'MBS-BLK-6', 'featured' => 0,
            'images' => ['concrete-blocks'],
        ],
        [
            'shop' => 'monrovia-building-supplies', 'cat' => 'construction-materials',
            'name' => 'Sawn Hardwood Planks — 1 inch',
            'short' => 'Air-dried hardwood planks from licensed concessions, sawn square and stacked.',
            'body' => '<p>Sawn from licensed concessions and air-dried under cover. Straight, '
                    . 'square-edged and stacked by length, ready for roofing, shuttering or '
                    . 'furniture work.</p>'
                    . '<p>Chain-of-custody paperwork comes with every order.</p>',
            'price' => 9.50, 'sale' => 0, 'unit' => 'plank', 'stock' => 620,
            'min' => 10, 'sku' => 'MBS-TMB-1', 'featured' => 0,
            'images' => ['timber-planks'],
        ],
        [
            'shop' => 'monrovia-building-supplies', 'cat' => 'machinery-equipment',
            'name' => 'Farm Cutlass — 22 inch',
            'short' => 'Forged high-carbon cutlass with a moulded grip. Takes an edge and keeps it.',
            'body' => '<p>A forged high-carbon blade with a moulded grip that does not slip when '
                    . 'your hands are wet. Twenty-two inches, the length most farmers here ask '
                    . 'for.</p>'
                    . '<p>Sold singly or by the dozen at a trade price.</p>',
            'price' => 9.99, 'sale' => 0, 'unit' => 'piece', 'stock' => 150,
            'min' => 1, 'sku' => 'MBS-CUT-22', 'featured' => 0,
            'images' => ['machete'],
        ],
    ];
}

/* ------------------------------------------------------------------ helper */

/**
 * Copy one sample photograph into the uploads folder under a fresh name and
 * build its thumbnail, exactly as a seller's own upload would be handled.
 */
function demo_copy_image(string $sample, string $from = 'samples', string $into = 'products'): ?string
{
    $src = dirname(__DIR__) . '/assets/img/' . $from . '/' . $sample . '.jpg';
    if (!is_file($src)) {
        return null;
    }

    $dir = rtrim(UPLOAD_DIR, '/') . '/' . $into;
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        return null;
    }

    $name = 'sample-' . $sample . '-' . bin2hex(random_bytes(3)) . '.jpg';
    if (!@copy($src, $dir . '/' . $name)) {
        return null;
    }
    @chmod($dir . '/' . $name, 0644);

    make_thumbnail($dir . '/' . $name, $into, $name);
    return $name;
}

/* ------------------------------------------------------- real estate */

/**
 * Sample property listings for Ciga Realty. The photographs are the
 * public-domain files in assets/img/properties.
 */
function demo_properties(): array
{
    return [
        [
            'ref'   => 'CR-1001',
            'title' => 'Four-bedroom villa with pool, Sinkor',
            'sub'   => 'Walled compound, standby generator and borehole',
            'type'  => 'sale',
            'kind'  => 'Villa',
            'price' => 485000,
            'beds'  => 4, 'baths' => 3, 'size' => 420, 'plot' => 900,
            'where' => '12th Street, Sinkor', 'city' => 'Monrovia',
            'featured' => 1,
            'intro' => 'A finished four-bedroom villa on a walled plot in Sinkor, with its '
                     . 'own pool, borehole and standby power — ready to move into.',
            'body'  => "The house sits well back from the road inside a walled compound with "
                     . "parking for four vehicles and a gatehouse.\n\n"
                     . "Downstairs is open-plan: a double-height sitting room opening onto the "
                     . "pool terrace, a separate dining room and a fitted kitchen with a pantry "
                     . "and back door to the service yard. Upstairs are four bedrooms, three of "
                     . "them en-suite, and a study.\n\n"
                     . "Water comes from a borehole with a treatment unit and overhead tanks, "
                     . "and a 40kVA standby generator covers the whole house. Title is clean "
                     . "and the survey is current.",
            'feats' => "Swimming pool and terrace\nBorehole with treatment and storage\n"
                     . "40kVA standby generator\nWalled compound with gatehouse\n"
                     . "Three en-suite bedrooms\nFitted kitchen with pantry\n"
                     . "Parking for four vehicles\nClean title and current survey",
            'images' => ['villa-3', 'villa-2', 'pool-0', 'living-room-1',
                         'kitchen-2', 'bedroom-1', 'bathroom-4'],
        ],
        [
            'ref'   => 'CR-1002',
            'title' => 'Two-bedroom serviced apartment, Congo Town',
            'sub'   => 'Furnished, with power, water and security included',
            'type'  => 'rent',
            'kind'  => 'Apartment',
            'price' => 1450, 'period' => 'month',
            'beds'  => 2, 'baths' => 2, 'size' => 110, 'plot' => null,
            'where' => 'Tubman Boulevard, Congo Town', 'city' => 'Monrovia',
            'featured' => 1,
            'intro' => 'A furnished two-bedroom apartment on a serviced block, with the '
                     . 'generator, water and estate security all covered by the rent.',
            'body'  => "The apartment is on the second floor of a small managed block of eight, "
                     . "set back from Tubman Boulevard behind a secured gate.\n\n"
                     . "It comes furnished, with an open sitting and dining room, a fitted "
                     . "kitchen, two double bedrooms — the master en-suite — and a second "
                     . "bathroom off the hall. There is a balcony to the rear.\n\n"
                     . "Rent is inclusive of estate security, water, waste collection and the "
                     . "shared standby generator. A twelve-month term is preferred, payable "
                     . "quarterly.",
            'feats' => "Fully furnished\nShared standby generator included\n"
                     . "Treated water and storage\n24-hour estate security\n"
                     . "Master bedroom en-suite\nBalcony\nSecure parking\n"
                     . "Waste collection included",
            'images' => ['apartment-6', 'living-room-3', 'kitchen-1', 'bedroom-0', 'bathroom-5'],
        ],
        [
            'ref'   => 'CR-1003',
            'title' => 'Executive office suite, Broad Street',
            'sub'   => 'Fitted open-plan floor in central Monrovia',
            'type'  => 'rent',
            'kind'  => 'Office',
            'price' => 3200, 'period' => 'month',
            'beds'  => null, 'baths' => 2, 'size' => 260, 'plot' => null,
            'where' => 'Broad Street, Central Monrovia', 'city' => 'Monrovia',
            'featured' => 0,
            'intro' => 'A fitted open-plan office floor on Broad Street, wired, air '
                     . 'conditioned and on standby power, within walking distance of the banks.',
            'body'  => "A whole floor of 260 square metres in a managed commercial building on "
                     . "Broad Street, in the middle of the business district.\n\n"
                     . "The floor is already fitted: raised data trunking throughout, split "
                     . "air-conditioning in every zone, a boardroom, two private offices and a "
                     . "kitchenette, with separate male and female washrooms.\n\n"
                     . "Building services include a shared standby generator, a lift, and "
                     . "security on the entrance around the clock. Parking is allocated at the "
                     . "rear.",
            'feats' => "260 m² open-plan floor\nBoardroom and two private offices\n"
                     . "Data trunking throughout\nSplit air-conditioning\n"
                     . "Shared standby generator\nLift and 24-hour security\n"
                     . "Kitchenette\nAllocated parking",
            'images' => ['office-0', 'apartment-5', 'office-3', 'office-4'],
        ],
        [
            'ref'   => 'CR-1004',
            'title' => 'Three-bedroom family home, Paynesville',
            'sub'   => 'Established neighbourhood, large garden, title in hand',
            'type'  => 'sale',
            'kind'  => 'House',
            'price' => 165000,
            'beds'  => 3, 'baths' => 2, 'size' => 210, 'plot' => 600,
            'where' => 'Duport Road, Paynesville', 'city' => 'Paynesville',
            'featured' => 1,
            'intro' => 'A solid three-bedroom house on a 600 square metre plot off Duport '
                     . 'Road, in a settled neighbourhood with mains power on the street.',
            'body'  => "A single-storey family house, built in block and finished to a good "
                     . "standard, on a fenced plot with mature fruit trees.\n\n"
                     . "Inside are three bedrooms, the master with its own shower room, a "
                     . "second family bathroom, a sitting room, a separate dining room and a "
                     . "kitchen with a back door to the yard.\n\n"
                     . "There is room on the plot for an extension or a second small unit. "
                     . "Mains power runs along the street and there is a 2,000-litre water "
                     . "tank. The deed is registered and probated.",
            'feats' => "600 m² fenced plot\nMaster bedroom with shower room\n"
                     . "Separate dining room\nMature fruit trees\n"
                     . "2,000-litre water storage\nMains power on the street\n"
                     . "Room to extend\nRegistered and probated deed",
            'images' => ['house-exterior-3', 'living-room-2', 'dining-0',
                         'kitchen-3', 'bedroom-6', 'bathroom-0'],
        ],
        [
            'ref'   => 'CR-1005',
            'title' => 'Beachfront land, 2.4 hectares, Robertsport',
            'sub'   => 'Direct frontage, suitable for a resort or private estate',
            'type'  => 'sale',
            'kind'  => 'Land',
            'price' => 320000,
            'beds'  => null, 'baths' => null, 'size' => null, 'plot' => 24000,
            'where' => 'Robertsport', 'city' => 'Robertsport',
            'featured' => 0,
            'intro' => 'Two and a half hectares of surveyed beachfront land at Robertsport, '
                     . 'with direct frontage and road access from the town.',
            'body'  => "The parcel runs to roughly 2.4 hectares with about 120 metres of direct "
                     . "beach frontage, rising gently from the shore to a level building "
                     . "platform set back from the high-water line.\n\n"
                     . "Access is by an all-weather road from Robertsport town, a little under "
                     . "three kilometres away. The land is cleared of heavy bush and has been "
                     . "surveyed and pegged, with the deed registered.\n\n"
                     . "It suits a small resort, a private estate or a phased residential "
                     . "development. We can introduce surveyors and architects who have worked "
                     . "on the coast before.",
            'feats' => "About 2.4 hectares\n120 m of direct beach frontage\n"
                     . "Surveyed, pegged and registered\nAll-weather road access\n"
                     . "Level building platform\nCleared of heavy bush\n"
                     . "Suits resort or estate use\nUtilities available in town",
            'images' => ['land-4', 'land-1', 'land-5', 'land-7', 'land-2'],
        ],
        [
            'ref'   => 'CR-1006',
            'title' => 'Warehouse and yard, Bushrod Island',
            'sub'   => '1,800 m² under roof with container access',
            'type'  => 'rent',
            'kind'  => 'Warehouse',
            'price' => 4800, 'period' => 'month',
            'beds'  => null, 'baths' => 1, 'size' => 1800, 'plot' => 3500,
            'where' => 'Somalia Drive, Bushrod Island', 'city' => 'Monrovia',
            'featured' => 0,
            'intro' => 'A clear-span warehouse of 1,800 square metres with a hard-standing '
                     . 'yard, close to the Freeport and able to take containers.',
            'body'  => "A steel-framed clear-span shed of 1,800 square metres with an eaves "
                     . "height of seven metres, on a 3,500 square metre fenced plot off Somalia "
                     . "Drive.\n\n"
                     . "There are two roller shutter doors wide enough for a 40-foot container, "
                     . "a concrete hard-standing yard with room to turn an articulated lorry, "
                     . "and a small block of offices with a washroom at the front.\n\n"
                     . "The Freeport is about fifteen minutes away. Power is three-phase from "
                     . "the street with a generator changeover panel already fitted.",
            'feats' => "1,800 m² clear span\n7 m eaves height\n"
                     . "Two 40-foot container doors\n3,500 m² fenced plot\n"
                     . "Concrete hard-standing yard\nThree-phase power with changeover\n"
                     . "Front office block and washroom\nFifteen minutes from the Freeport",
            'images' => ['warehouse-6', 'warehouse-0', 'warehouse-5'],
        ],
    ];
}

/* -------------------------------------------------------------- the seeder */

/**
 * Create the sample shops and listings. Safe to call twice: anything already
 * present is left alone.
 *
 * @return string[] log lines
 */
function seed_demo(): array
{
    $log = [];
    $now = date('Y-m-d H:i:s');

    /* The shops need an owner each. */
    $shopIds = [];
    foreach (demo_shops() as $slug => $shop) {
        // Reuse only a shop this seeder made itself. A real merchant whose shop
        // happens to share the slug must never have sample listings posted into
        // their storefront - and the marker is what lets us take them away again.
        // Matched on the name, not the slug: a real shop may already hold the
        // slug, in which case ours was stored with a suffix.
        $existing = one('SELECT id FROM sellers WHERE shop_name=? AND business_reg=?',
                        [$shop['shop_name'], DEMO_TAG]);
        if ($existing) {
            $shopIds[$slug] = (int) $existing['id'];
            continue;
        }

        $email = $slug . '@sample.invalid';           // .invalid can never be a real address
        $user  = one('SELECT id FROM users WHERE email=?', [$email]);
        $userId = $user
            ? (int) $user['id']
            : insert('users', [
                'name'       => $shop['shop_name'],
                'email'      => $email,
                'password'   => password_hash(bin2hex(random_bytes(12)), PASSWORD_DEFAULT),
                'phone'      => $shop['phone'],
                'city'       => $shop['city'],
                'country'    => 'Liberia',
                'role'       => 'seller',
                'status'     => 'active',
                'created_at' => $now,
            ]);

        $shopIds[$slug] = insert('sellers', [
            'user_id'         => $userId,
            'shop_name'       => $shop['shop_name'],
            'slug'            => unique_slug('sellers', $shop['shop_name']),
            'description'     => $shop['description'],
            'phone'           => $shop['phone'],
            'whatsapp'        => $shop['whatsapp'],
            'address'         => $shop['address'],
            'city'            => $shop['city'],
            'country'         => 'Liberia',
            'sector'          => $shop['sector'],
            'business_reg'    => DEMO_TAG,            // the marker
            'commission_rate' => DEFAULT_COMMISSION,
            'status'          => 'approved',
            'approved_at'     => $now,
            'created_at'      => date('Y-m-d H:i:s', strtotime('-' . random_int(90, 400) . ' days')),
        ]);
    }
    $log[] = count($shopIds) . ' sample shop(s) ready.';

    /* A sample shop needs a subscription like any other, or its listings would
       be hidden the moment subscriptions are switched on. */
    if (subs_enabled()) {
        $covered = 0;
        foreach ($shopIds as $sid) {
            $shopRow = one('SELECT subscription_ends_on FROM sellers WHERE id=?', [$sid]);
            if (!$shopRow || ($shopRow['subscription_ends_on'] ?? null) >= date('Y-m-d')) {
                continue;
            }
            grant_subscription((int) $sid, 365, 'Sample data');
            $covered++;
        }
        if ($covered) {
            $log[] = $covered . ' sample shop(s) given a year of sample subscription.';
        }
    }

    /* Categories, by slug. */
    $cats = [];
    foreach (all('SELECT id, slug FROM categories') as $c) {
        $cats[$c['slug']] = (int) $c['id'];
    }

    $made = $pictures = 0;
    foreach (demo_products() as $p) {
        if (val('SELECT id FROM products WHERE sku=?', [$p['sku']], 0)) {
            continue;                                  // already there
        }

        $productId = insert('products', [
            'seller_id'   => $shopIds[$p['shop']] ?? null,
            'category_id' => $cats[$p['cat']] ?? null,
            'name'        => $p['name'],
            'slug'        => unique_slug('products', $p['name']),
            'sku'         => $p['sku'],
            'short_desc'  => $p['short'],
            'description' => $p['body'],
            'price'       => $p['price'],
            'sale_price'  => $p['sale'],
            'unit'        => $p['unit'],
            'stock'       => $p['stock'],
            'min_order'   => $p['min'],
            'location'    => (demo_shops()[$p['shop']]['city'] ?? 'Monrovia') . ', Liberia',
            'status'      => 'approved',
            'featured'    => $p['featured'],
            'views'       => random_int(12, 400),
            'sold'        => random_int(0, 40),
            'created_at'  => date('Y-m-d H:i:s', strtotime('-' . random_int(1, 120) . ' days')),
            'updated_at'  => $now,
        ]);

        foreach ($p['images'] as $i => $sample) {
            $file = demo_copy_image($sample);
            if ($file) {
                insert('product_images', [
                    'product_id' => $productId,
                    'file'       => $file,
                    'sort'       => $i,
                ]);
                $pictures++;
            }
        }
        $made++;
    }

    $log[] = $made ? "$made sample listing(s) added with $pictures photograph(s)."
                   : 'The sample listings were already there.';

    /* Real estate listings, marked by their CR- reference. */
    $homes = $shots = 0;
    foreach (demo_properties() as $p) {
        if (val('SELECT id FROM properties WHERE reference=?', [$p['ref']], 0)) {
            continue;                                  // already there
        }

        $propertyId = insert('properties', [
            'slug'          => unique_slug('properties', $p['title']),
            'title'         => $p['title'],
            'subtitle'      => $p['sub'],
            'listing_type'  => $p['type'],
            'price'         => $p['price'],
            'rent_period'   => $p['period'] ?? 'month',
            'bedrooms'      => $p['beds'],
            'bathrooms'     => $p['baths'],
            'size_sqm'      => $p['size'],
            'plot_sqm'      => $p['plot'],
            'property_kind' => $p['kind'],
            'location'      => $p['where'],
            'city'          => $p['city'],
            'country'       => 'Liberia',
            'intro'         => $p['intro'],
            'body'          => $p['body'],
            'features'      => $p['feats'],
            'reference'     => $p['ref'],
            'featured'      => $p['featured'],
            'sort'          => $homes,
            'status'        => 'active',
            'views'         => random_int(20, 600),
            'created_at'    => date('Y-m-d H:i:s', strtotime('-' . random_int(2, 90) . ' days')),
            'updated_at'    => $now,
        ]);

        foreach ($p['images'] as $i => $sample) {
            $file = demo_copy_image($sample, 'properties', 'properties');
            if ($file) {
                insert('property_images', [
                    'property_id' => $propertyId,
                    'file'        => $file,
                    'sort'        => $i,
                ]);
                $shots++;
            }
        }
        $homes++;
    }

    $log[] = $homes ? "$homes sample property listing(s) added with $shots photograph(s)."
                    : 'The sample property listings were already there.';
    $log[] = 'Remove all of it later from Admin > Settings > Housekeeping.';

    return $log;
}

/**
 * Delete everything seed_demo() created, including the copied picture files.
 *
 * @return string[] log lines
 */
function remove_demo(): array
{
    $log = [];

    /* Marketplace: the shops carrying our marker, and everything under them. */
    $shops = all("SELECT id FROM sellers WHERE business_reg=?", [DEMO_TAG]);
    if ($shops) {
        $ids = array_map(fn($s) => (int) $s['id'], $shops);
        $in  = implode(',', $ids);

        // Delete the picture files before the rows that name them.
        $files = all("SELECT pi.file FROM product_images pi
                        JOIN products p ON p.id = pi.product_id
                       WHERE p.seller_id IN ($in)");
        foreach ($files as $f) {
            delete_upload($f['file'], 'products');
        }

        $products = (int) val("SELECT COUNT(*) FROM products WHERE seller_id IN ($in)", [], 0);

        // Order history, if anyone bought a sample, keeps its own copy of the
        // details, so clearing the listings does not disturb it.
        q("DELETE FROM products WHERE seller_id IN ($in)");
        q("DELETE FROM sellers  WHERE id IN ($in)");
        q("DELETE FROM users    WHERE email LIKE '%@sample.invalid'");

        $log[] = count($ids) . ' sample shop(s) removed.';
        $log[] = "$products sample listing(s) and " . count($files) . ' picture(s) deleted.';
    }

    /* Real estate: the sample listings are the ones carrying our references. */
    $refs  = array_map(fn($p) => $p['ref'], demo_properties());
    $marks = implode(',', array_fill(0, count($refs), '?'));

    $homeShots = all("SELECT pi.file FROM property_images pi
                        JOIN properties p ON p.id = pi.property_id
                       WHERE p.reference IN ($marks)", $refs);
    foreach ($homeShots as $f) {
        delete_upload($f['file'], 'properties');
    }

    $homes = (int) val("SELECT COUNT(*) FROM properties WHERE reference IN ($marks)", $refs, 0);
    if ($homes) {
        q("DELETE FROM properties WHERE reference IN ($marks)", $refs);
        $log[] = "$homes sample property listing(s) and "
               . count($homeShots) . ' photograph(s) deleted.';
    }

    return $log ?: ['There is no sample data to remove.'];
}
