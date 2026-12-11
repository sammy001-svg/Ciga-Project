<?php
/**
 * Seed data for a fresh install: site settings, marketplace categories,
 * the service division pages, the chatbot's answer book, and the ISO lists
 * of countries and their counties.
 *
 * Called by install/index.php. Safe to run more than once — every insert
 * is an "insert if the slug/key is not already there".
 */

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/geo.php';
require_once __DIR__ . '/../includes/subscriptions.php';

function seed_all(): array
{
    $log = [];
    $log[] = seed_settings();
    $log[] = seed_categories();
    $log[] = seed_pages();
    $log[] = seed_faq();
    foreach (ensure_geo() as $line) {        // the ISO country and county lists
        $log[] = $line;
    }
    ensure_subscription_tables();            // before the packages can be seeded
    $log[] = seed_packages();
    foreach (ensure_subscriptions() as $line) {
        $log[] = $line;
    }
    return $log;
}

/* ---------------------------------------------------------------- settings */

function seed_settings(): string
{
    $defaults = [
        'site_tagline'        => 'Comprehensive Environmental Monitoring & EUDR Compliance Platform',
        'site_intro'          => 'Advanced satellite intelligence, real-time GPS tracking and AI-powered '
                               . 'analytics for enterprise clients and government agencies worldwide.',
        'hero_eyebrow'        => 'The CIGA Africa Marketplace',
        'hero_title'          => 'Buy and sell across Africa with confidence',
        'hero_text'           => 'A single marketplace for verified agriculture, mining, logistics, '
                               . 'energy and water-sector suppliers. Register your business, list your '
                               . 'products and reach buyers across the region.',
        'phone'               => '+231886514348',
        'phone_alt'           => '+231777652359',
        'email'               => 'info@cig-africa.com',
        'address'             => "Mamba Point, Old CID Road\nBehind the American Embassy\n"
                               . 'Monrovia, Liberia',
        'company_legal'       => 'Creative Investment Group Africa LLC',

        // The map on the contact page. The address has a landmark line in it,
        // which helps a driver and confuses a geocoder, so map_query holds the
        // part Google can actually find. Fill map_lat/map_lng in from Admin >
        // Settings to pin the doorway exactly.
        'map_enabled'         => '1',
        'map_query'           => 'Old CID Road, Mamba Point, Monrovia, Liberia',
        'map_lat'             => '',
        'map_lng'             => '',
        'map_zoom'            => '16',
        'open_hours'          => 'Mon – Fri: 9 am – 5 pm, Sat: 10 am – 2 pm',
        'years_badge'         => '15',
        'facebook'            => '',
        'twitter'             => '',
        'linkedin'            => '',
        'instagram'           => '',
        'tiktok'              => '',
        'commission_rate'     => (string) DEFAULT_COMMISSION,
        'shipping_flat'       => '0',
        'shipping_free_over'  => '0',
        'payment_cod'         => '1',
        'payment_bank'        => '1',
        'payment_mobile'      => '1',
        'bank_details'        => "Account name: Creative Investment Group Africa LLC\nBank: —\nAccount number: —",
        'mobile_money_details'=> "Mobile money (Orange / Lonestar MTN)\nName: Creative Investment Group Africa LLC\nNumber: —",
        'auto_approve_products' => AUTO_APPROVE_PRODUCTS ? '1' : '0',
        'auto_approve_sellers'  => AUTO_APPROVE_SELLERS ? '1' : '0',
        // Seller subscriptions. Switch the first one off to run the
        // marketplace without charging sellers at all.
        'subscriptions_enabled'   => '1',
        'subscription_grace_days' => '30',
        'subscription_warn_days'  => '7',
        'subscription_intro'      => 'Choose the package that fits the size of your shop. '
                                   . 'Pay monthly, quarterly or yearly — the longer the period, '
                                   . 'the less you pay per month. Every package is free to '
                                   . 'upgrade at any time.',
        'chatbot_enabled'     => '1',
        'chatbot_name'        => 'CIGA Assistant',
        'chatbot_greeting'    => 'Hello! I am the CIGA Africa assistant. Ask me about the marketplace, '
                               . 'selling with us, orders, delivery or our property listings.',
        'chatbot_fallback'    => 'I do not have an answer for that one yet. Leave your email below and '
                               . 'a member of our team will get back to you, or call '
                               . '+231886514348 during office hours.',
        'chatbot_ai_enabled'  => '0',
        'chatbot_ai_key'      => '',
        'chatbot_ai_model'    => 'claude-haiku-5-5',
        // Guard rails: questions per visitor per 10 minutes, and paid AI
        // answers per day. Both are editable under Admin > Chatbot.
        'chatbot_rate_limit'   => '30',
        'chatbot_ai_daily_cap' => '200',
    ];

    $n = 0;
    foreach ($defaults as $k => $v) {
        $exists = val('SELECT COUNT(*) FROM settings WHERE skey=?', [$k], 0);
        if (!$exists) {
            insert('settings', ['skey' => $k, 'svalue' => $v]);
            $n++;
        }
    }
    return "Settings: $n added";
}

/* -------------------------------------------------------------- categories */

function seed_categories(): string
{
    $cats = [
        ['Agriculture & Produce',  'fa-leaf',        'Grains, cocoa, coffee, palm oil, rubber, fresh produce and seedlings.'],
        ['Livestock & Poultry',    'fa-paw',         'Cattle, goats, poultry, feed, veterinary supplies and equipment.'],
        ['Mining & Minerals',      'fa-diamond',     'Certified minerals, gemstones, mining equipment and safety gear.'],
        ['Construction & Materials','fa-building',   'Cement, timber, roofing, steel, tools and heavy plant hire.'],
        ['Water & Sanitation',     'fa-tint',        'Pumps, tanks, filtration, boreholes and sanitation hardware.'],
        ['Energy, Oil & Gas',      'fa-bolt',        'Solar systems, generators, fuels, lubricants and installation.'],
        ['Logistics & Transport',  'fa-truck',       'Freight, haulage, cold chain, clearing and forwarding services.'],
        ['Real Estate & Land',     'fa-home',        'Land parcels, commercial space, residential units and surveying.'],
        ['Machinery & Equipment',  'fa-cogs',        'Processing plant, farm machinery, spares and workshop tools.'],
        ['Professional Services',  'fa-briefcase',   'Compliance, surveying, consultancy, inspection and certification.'],
    ];

    $n = 0;
    foreach ($cats as $i => [$name, $icon, $desc]) {
        $slug = slugify($name);
        if (!one('SELECT id FROM categories WHERE slug=?', [$slug])) {
            insert('categories', [
                'name'        => $name,
                'slug'        => $slug,
                'icon'        => $icon,
                'description' => $desc,
                'sort'        => $i,
                'status'      => 'active',
            ]);
            $n++;
        }
    }
    return "Categories: $n added";
}

/* ------------------------------------------------------------------- pages */

function seed_pages(): string
{
    /** Group subsidiaries / service lines. */
    $services = [
        [
            'ciga-realty', 'Ciga Realty', 'Property development and land services',
            'fa-home', 'realty.jpg',
            'Property development, land transactions and facilities management across Liberia.',
            'Ciga Realty handles land acquisition, property development and the management of '
            . 'completed buildings, working with both private owners and institutional clients.'
            . "\n\n"
            . 'Surveying, titling support and site preparation are carried out in-house, which '
            . 'keeps a development moving through the stages where land projects usually stall.',
            "Land acquisition\nResidential development\nCommercial property\n"
            . "Facilities management\nSurveying and titling\nProject supervision",
        ],
        [
            'ciga-agriworld', 'Ciga AgriWorld', 'Agriculture, inputs and produce trading',
            'fa-leaf', 'maize-farm.jpg',
            'A subsidiary of Creative Investment Group working across production, inputs and '
            . 'produce trading.',
            'Ciga AgriWorld produces and trades agricultural commodities and supplies the '
            . 'inputs growers need to raise yields — seed, fertiliser, tools and mechanisation.'
            . "\n\n"
            . 'Working directly with smallholders and co-operatives, it provides a route to market '
            . 'for produce that would otherwise struggle to reach buyers at a fair price.',
            "Crop production\nFarm inputs and seed\nProduce aggregation\n"
            . "Mechanisation services\nSmallholder partnerships\nExport preparation",
        ],
        [
            'ciga-supply-and-logistics', 'Ciga Supply and Logistics',
            'Freight, haulage and clearing', 'fa-truck', 'logistics.jpg',
            'Moving goods reliably is one of the binding constraints on trade in the region. '
            . 'This is the arm that addresses it.',
            'Ciga Supply and Logistics provides haulage, freight forwarding, warehousing and '
            . 'customs clearing, so a consignment has one party accountable for it from origin to '
            . 'delivery.'
            . "\n\n"
            . 'The fleet and warehouse network are built around the routes that matter most to '
            . 'agriculture, mining and construction clients.',
            "Road haulage\nFreight forwarding\nCustoms clearing\n"
            . "Warehousing\nCold chain\nProcurement and supply",
        ],
        [
            'water-and-sanitation-solution-africa', 'Water and Sanitation Solution – Africa',
            'Clean water and sanitation infrastructure', 'fa-tint', 'sanitation.jpg',
            'Water-borne disease remains widespread. This division exists to reduce it, '
            . 'community by community.',
            'The division designs, installs and maintains water supply and sanitation '
            . 'infrastructure: boreholes, pumps, storage, treatment and distribution.'
            . "\n\n"
            . 'Work covers both household-scale supply and institutional systems for schools, '
            . 'clinics and markets, with maintenance arrangements so that a system keeps working '
            . 'after it is handed over.',
            "Borehole drilling\nPumps and storage\nWater treatment\n"
            . "Sanitation facilities\nDistribution networks\nMaintenance contracts",
        ],
        [
            'ciga-oil-energy-and-gas', 'Ciga Oil, Energy and Gas',
            'Fuels, power and energy services', 'fa-bolt', 'oil-energy.jpg',
            'Liberian participation in the management of the oil, energy and gas sector has long '
            . 'been limited. This division is part of changing that.',
            'Ciga Oil, Energy and Gas supplies fuels and lubricants, installs power and solar '
            . 'systems, and provides the services that keep industrial and commercial sites '
            . 'running.'
            . "\n\n"
            . 'The emphasis is on local capability — Liberian staff, Liberian contractors and '
            . 'technical training — so expertise stays in the country.',
            "Fuel and lubricant supply\nSolar and hybrid power\nGenerator installation\n"
            . "Industrial energy services\nLPG distribution\nTechnical training",
        ],
        [
            'ciga-infrastructure-and-mining', 'Ciga Infrastructure and Mining',
            'Civil works and mineral development', 'fa-cogs', 'mining.jpg',
            'Turning natural wealth such as diamond, gold and iron ore into lasting '
            . 'infrastructure and employment.',
            'Ciga Infrastructure and Mining carries out civil engineering works — roads, '
            . 'drainage, site development — and operates in mineral exploration and extraction.'
            . "\n\n"
            . 'Both sides of the business are run to the environmental and traceability standards '
            . 'that regulated markets now expect, supported by the Group\'s own monitoring '
            . 'platforms.',
            "Road and civil works\nSite development\nMineral exploration\n"
            . "Extraction operations\nPlant and equipment hire\nEnvironmental compliance",
        ],
    ];

    $n = 0;

    foreach ($services as $i => $s) {
        $n += seed_page('service', $i, $s);
    }

    // About Us
    if (!one('SELECT id FROM pages WHERE slug=?', ['about-us'])) {
        insert('pages', [
            'slug'     => 'about-us',
            'title'    => 'About us',
            'subtitle' => 'Who We Are',
            'kind'     => 'page',
            'icon'     => 'fa-info-circle',
            'image'    => 'agriworld.jpg',
            'intro'    => 'We are a diversified and fully integrated conglomerate. The Group’s '
                        . 'interests cut across a range of sectors in Liberia and across Africa.',
            'body'     => 'Creative Investment Group Africa began operations in 2016 with a simple '
                        . 'brief: provide local, value-added products and services that meet the '
                        . 'basic needs of the populace.'
                        . "\n\n"
                        . 'That brief has grown into a group working across agriculture, real '
                        . 'estate, logistics, water and sanitation, energy, infrastructure and '
                        . 'mining — each division run as a business in its own right, and each '
                        . 'drawing on the others.'
                        . "\n\n"
                        . 'Alongside the operating divisions we build and run environmental '
                        . 'monitoring and traceability platforms. They came out of our own need to '
                        . 'prove where a commodity came from; today they serve enterprise clients '
                        . 'and government agencies that face the same question.'
                        . "\n\n"
                        . 'The marketplace on this site extends the same idea to trade. Verified '
                        . 'suppliers list what they produce, buyers can see who they are dealing '
                        . 'with, and both sides transact on terms that are written down.',
            'features' => "History & Strategic Engagement\nLocal value addition\n"
                        . "Verified supply chains\nRegional reach\nTechnology-led monitoring\n"
                        . "Partnership with smallholders",
            'sort'     => 0,
            'status'   => 'active',
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
        $n++;
    }

    return "Pages: $n added";
}

function seed_page(string $kind, int $sort, array $d): int
{
    [$slug, $title, $subtitle, $icon, $image, $intro, $body, $features] = $d;
    if (one('SELECT id FROM pages WHERE slug=?', [$slug])) {
        return 0;
    }
    insert('pages', [
        'slug'       => $slug,
        'title'      => $title,
        'subtitle'   => $subtitle,
        'kind'       => $kind,
        'icon'       => $icon,
        'image'      => $image,
        'intro'      => $intro,
        'body'       => $body,
        'features'   => $features,
        'sort'       => $sort,
        'status'     => 'active',
        'updated_at' => date('Y-m-d H:i:s'),
    ]);
    return 1;
}

/* ----------------------------------------------------------------- chatbot */

function seed_faq(): string
{
    $faqs = [
        ['How do I sell on the marketplace?',
         'sell|seller|become a seller|vendor|register shop|list product|post product|sell my product',
         'To sell with us, create an account and then open <strong>Become a Seller</strong>. '
         . 'Give us your shop name, sector and contact details, then choose a subscription '
         . 'package — monthly, quarterly or yearly. Once we have confirmed your payment your '
         . 'shop goes live and you can post products from your seller dashboard.', 1, 1],

        ['What does it cost to sell?',
         'free|cost|fee|commission|charge|how much to sell|pricing for sellers|subscription|package'
         . '|plan|monthly|yearly|quarterly',
         'Buying is always free. To sell, you take a subscription package — see '
         . '<strong>Seller packages</strong> for what each one costs per month, per quarter and '
         . 'per year, and how many listings it covers. The longer the period, the less you pay '
         . 'per month. We also take a small commission on completed sales, shown against each '
         . 'order on your dashboard; some packages reduce that rate.', 1, 2],

        ['What happens if my subscription runs out?',
         'expire|expired|renew|renewal|lapsed|run out|subscription ended|locked out|reactivate',
         'Your listings come off the marketplace and your seller area is on hold until you '
         . 'renew — but nothing is deleted. Your products, orders and reviews are all waiting, '
         . 'and renewing puts them straight back. If you renew before the period ends, the new '
         . 'one starts the day after, so you never lose days you have paid for.', 1, 3],

        ['How do I buy something?',
         'buy|order|purchase|how to order|checkout|add to cart|place order',
         'Browse the marketplace on the home page, open a product and choose '
         . '<strong>Add to cart</strong>. When you are ready, go to your cart and press '
         . '<strong>Checkout</strong>, fill in your delivery details and confirm. You will get an '
         . 'order number by email and can follow progress under <strong>My orders</strong>.', 1, 3],

        ['What payment methods do you accept?',
         'payment|pay|mobile money|bank transfer|cash on delivery|cod|card|orange money|mtn',
         'At checkout you can choose cash on delivery, bank transfer or mobile money, depending on '
         . 'what the seller supports. Bank and mobile money details are shown on the confirmation '
         . 'page and in your email so you can complete the transfer, and your order moves forward '
         . 'once payment is confirmed.', 1, 4],

        ['How long does delivery take?',
         'delivery|shipping|how long|dispatch|arrive|courier|transport',
         'Delivery time depends on the seller and your location. Most sellers in Montserrado '
         . 'deliver within one to three working days; upcountry deliveries take longer. The seller '
         . 'confirms the timeline when they accept your order, and you can see the current status '
         . 'under <strong>My orders</strong>.', 1, 5],

        ['Can I return a product?',
         'return|refund|money back|damaged|wrong item|cancel order',
         'If an item arrives damaged or is not what was listed, report it within 48 hours of '
         . 'delivery through <strong>My orders</strong> or by replying to your order email. We will '
         . 'take it up with the seller and arrange a replacement or refund. Orders that have not '
         . 'yet been dispatched can be cancelled from your orders page.', 0, 6],

        ['Where are you located?',
         'where|location|address|office|visit|find you|montserrado|monrovia|liberia'
         . '|map|directions|embassy|mamba point|cid road|how do i get there',
         'Our office is at <strong>Mamba Point, Old CID Road, behind the American Embassy, '
         . 'Monrovia, Liberia</strong>. We are open Monday to Friday, 9 am to 5 pm, and '
         . 'Saturday 10 am to 2 pm. There is a map on our '
         . '<a href="contact.php">contact page</a>.', 1, 7],

        ['How do I contact a person?',
         'contact|phone|call|talk to someone|human|agent|support|email|speak',
         'Call <strong>+231 886 514 348</strong> or <strong>+231 777 652 359</strong> during office '
         . 'hours, or email <strong>info@cig-africa.com</strong>. You can also leave a message on '
         . 'our contact page and we will come back to you.', 1, 8],

        ['How do I arrange a viewing?',
         'viewing|view the property|see the house|appointment|visit|inspection|book a viewing',
         'Open the listing you are interested in and use the <strong>Arrange a '
         . 'viewing</strong> form on the right of the page. It reaches the Ciga '
         . 'Realty desk directly and we usually reply the same working day. You '
         . 'can also call <strong>+231 886 514 348</strong>.', 0, 9],

        ['Do you have property for sale or to let?',
         'property|house|houses|apartment|rent|renting|to let|real estate|land|plot|office space|warehouse',
         'Yes — <strong>Ciga Realty</strong> lists houses, apartments, offices, '
         . 'warehouses and land, both for sale and to let. Open '
         . '<strong>Real Estate</strong> in the menu to browse everything, filter '
         . 'by town, price or bedrooms, and send us an enquiry to arrange a '
         . 'viewing.', 1, 10],

        ['What does the Group do?',
         'company|group|about|who are you|conglomerate|divisions|subsidiaries|ciga',
         'Creative Investment Group Africa is a diversified group operating across agriculture, '
         . 'real estate, logistics, water and sanitation, energy, infrastructure and mining in '
         . 'Liberia and across Africa. We started in 2016 to provide local, value-added products '
         . 'and services. See <strong>About Us</strong> for more.', 1, 11],

        ['How long does seller approval take?',
         'approval|approve|pending|how long for shop|waiting|verify|verification',
         'Shop applications are normally reviewed within one working day. Product listings are '
         . 'checked before they go live, which usually takes a few hours during office hours. You '
         . 'will get an email as soon as something is approved.', 0, 12],

        ['Do you deliver outside Liberia?',
         'outside liberia|international|export|abroad|other countries|africa wide|ship abroad',
         'Many of our sellers export, and our logistics division handles freight and customs '
         . 'clearing across the region. Ask the seller directly on the product page, or contact us '
         . 'and we will arrange it through Ciga Supply and Logistics.', 0, 13],

        ['How do I reset my password?',
         'password|forgot|reset|cannot log in|login problem|locked out|sign in',
         'Use the <strong>Forgot password</strong> link on the sign-in page. We will email you a '
         . 'reset link that is valid for one hour. If the email does not arrive, check your spam '
         . 'folder or contact info@cig-africa.com.', 0, 14],

        ['Is my payment and data safe?',
         'safe|secure|security|trust|scam|fraud|privacy|data',
         'Every seller on the marketplace is verified by our team before their shop goes live, and '
         . 'product listings are reviewed before publication. We never ask for your password or '
         . 'full card details over chat. If anything on the site looks wrong, report it to '
         . 'info@cig-africa.com.', 0, 15],
    ];

    $n = 0;
    foreach ($faqs as [$q, $kw, $a, $quick, $sort]) {
        if (!one('SELECT id FROM chatbot_faq WHERE question=?', [$q])) {
            insert('chatbot_faq', [
                'question'    => $q,
                'keywords'    => $kw,
                'answer'      => $a,
                'quick_reply' => $quick,
                'sort'        => $sort,
                'status'      => 'active',
            ]);
            $n++;
        }
    }
    return "Chatbot answers: $n added";
}

/* ---------------------------------------------------------------- packages */

/**
 * Three starter subscription packages. Prices are a sensible opening position
 * for the Liberian market and are meant to be edited under Admin > Packages.
 */
function seed_packages(): string
{
    $packages = [
        [
            'Starter', 'For a new shop finding its first buyers',
            15.00, 40.00, 150.00, 10, null, 0,
            "Up to 10 live listings\n"
            . "Your own storefront page\n"
            . "Orders, stock and payouts dashboard\n"
            . "Listed in the sellers directory\n"
            . "Email support",
        ],
        [
            'Business', 'For an established business selling regularly',
            40.00, 108.00, 384.00, 60, null, 1,
            "Up to 60 live listings\n"
            . "Verified seller badge\n"
            . "Priority placement in search results\n"
            . "Shop banner and logo\n"
            . "Sales and stock reports\n"
            . "Email and phone support",
        ],
        [
            'Enterprise', 'For wholesalers and distributors with a full catalogue',
            90.00, 243.00, 864.00, 0, 6.00, 0,
            "Unlimited listings\n"
            . "Reduced commission on every sale\n"
            . "Featured on the marketplace home page\n"
            . "Verified seller badge\n"
            . "Logistics support from our own fleet\n"
            . "A named account manager",
        ],
    ];

    $n     = 0;
    $taken = (int) val('SELECT COUNT(*) FROM packages WHERE is_popular=1', [], 0) > 0;

    foreach ($packages as $i => [$name, $tagline, $m, $q, $y, $limit, $rate, $popular, $perks]) {
        $slug = slugify($name);
        if (one('SELECT id FROM packages WHERE slug=?', [$slug])) {
            continue;
        }
        insert('packages', [
            'name'            => $name,
            'slug'            => $slug,
            'tagline'         => $tagline,
            'price_monthly'   => $m,
            'price_quarterly' => $q,
            'price_yearly'    => $y,
            'product_limit'   => $limit,
            'commission_rate' => $rate,
            'perks'           => $perks,
            'is_popular'      => ($popular && !$taken) ? 1 : 0,
            'sort'            => $i,
            'status'          => 'active',
            'created_at'      => date('Y-m-d H:i:s'),
        ]);
        if ($popular && !$taken) {
            $taken = true;
        }
        $n++;
    }

    return $n ? "Subscription packages added ($n)." : 'Subscription packages already present.';
}
