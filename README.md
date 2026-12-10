# CIGA Africa Marketplace

A multi-vendor marketplace for Creative Investment Group Africa, built in plain
PHP and MySQL so it runs on a standard cPanel account with no build step, no
Composer and no command-line access.

Everything in this folder is the site itself: its contents go into
`public_html` on the server. This README is the only thing worth leaving
behind — delete it from the server if you would rather not publish it.

---

## 1. What is in here

The site is the whole project folder: `index.php` sits at the top level, and
everything here goes straight into `public_html` on the server.

| Folder | What it holds |
| --- | --- |
| *(top level)* | the public pages — home, marketplace, product, cart, checkout and the rest |
| `includes/` | configuration, database, helpers, header/footer, chatbot markup, the country lists |
| `install/` | one-time web installer — **delete it after setup** |
| `admin/` | admin back office |
| `seller/` | seller back office |
| `api/` | small JSON endpoints: cart, chatbot, enquiry, counties |
| `assets/` | stylesheets, scripts, brand images, uploaded pictures |
| `assets/uploads/products/thumb/` | small copies made automatically, used in listings |

### The pages a visitor sees

Home (marketplace), Marketplace with filters, single product, **each seller's
own storefront**, cart, checkout, order confirmation, sellers directory, become
a seller, **seller pricing**, sign in / register / password reset, account, my
orders, about, contact, **real estate listings and a page per property**, the six service
division pages, terms, privacy, and a **custom "page not found"** that offers a
search box.

There is also an XML sitemap at `/sitemap.php`, rebuilt on every request from
whatever is published, so new listings are found without anybody submitting
anything.

### Roles

* **Buyer** — registers, browses, adds to cart, checks out, reviews what they bought.
* **Seller** — applies from *Become a seller*, waits for approval, **takes a
  subscription** (§5e), then gets a dashboard: listings, orders, payouts, shop
  profile, reviews.
* **Admin** — full back office: products, orders, categories, reviews, sellers,
  users, payouts, enquiries, chatbot answers, real estate listings, page
  content, settings, reports.

---

## 2. Requirements

* PHP **7.4 or newer** (8.1–8.3 recommended; cPanel → *MultiPHP Manager*)
* MySQL 5.7+ or MariaDB 10.2+
* PHP extensions: `pdo_mysql`, `mbstring`, and `gd` **or** `imagick` for image resizing
* Write permission on `public_html/assets/uploads`

The installer checks all of this on its first screen before it touches anything.

---

## 3. Deploying to cPanel

### Step 1 — create the database

cPanel → **MySQL® Databases**

1. Create a database, e.g. `ciga_market`. cPanel prefixes it with your account
   name, so the real name becomes something like `cigaafr_ciga_market`.
2. Create a user with a long password and note both down.
3. Under *Add User To Database*, add that user to the database and tick
   **ALL PRIVILEGES**.

### Step 2 — upload the files

cPanel → **File Manager** → `public_html`

Upload a zip of everything in this project folder and extract it there. The
site should end up with `index.php` directly in `public_html/`, not inside a
subfolder.

If the site will live in a subfolder or on an add-on domain, that is fine — the
code works out its own URL.

You can leave `assets/uploads/` out of the zip. It is where uploaded pictures
go, the site creates it on its own, and anything in your local copy is only
test material. Do keep `assets/img/`, which holds the site's own artwork and
the sample photographs.

### Step 3 — fill in the database details

Edit `includes/config.php` in File Manager:

```php
define('DB_HOST', 'localhost');                 // correct on nearly every cPanel host
define('DB_NAME', 'cigaafr_ciga_market');       // the prefixed name from step 1
define('DB_USER', 'cigaafr_cigauser');
define('DB_PASS', 'the password you set');
```

While you are in the file, check these too:

| Constant | Meaning |
| --- | --- |
| `SITE_NAME`, `SITE_SHORT` | names shown in titles and emails |
| `BASE_URL` | leave `''` to auto-detect; set it only if links come out wrong |
| `CURRENCY`, `CURRENCY_SYMBOL` | `USD` and `$` by default |
| `MAIL_FROM`, `MAIL_ADMIN` | use an address **on your own domain**, or mail gets filtered |
| `MAX_UPLOAD_BYTES` | 4 MB per picture by default |
| `DEFAULT_COMMISSION` | what the platform keeps per sale; 8% by default |
| `AUTO_APPROVE_SELLERS`, `AUTO_APPROVE_PRODUCTS` | `false` means you vet everything |
| `DEBUG_MODE` | **set to `false` before launch** |

### Step 4 — run the installer

Visit `https://your-domain/install/` and work through three screens:

1. **Server check** — fix anything marked red before continuing.
2. **Create the tables** — builds the 25 tables and loads the starter settings,
   10 categories, module and service page copy, and 15 chatbot answers.
3. **Create your admin account** — name, email, password. This screen also has
   a ticked box, **"Add sample shops and products"**, which fills the
   marketplace with three example shops and ten photographed listings so the
   home page does not open empty. Untick it for a live launch, or leave it on
   to look around and remove it later in one click — see §5b.

### Upgrading a site that is already live

**The files and the database are two separate things, and the files always go
first.** Upload the new code, then run the upgrade. Between those two steps the
code is newer than the schema, and that is the one moment a deployment can
look broken.

**It no longer breaks.** Every query that needs a column added by a later
version is behind a check for whether that column exists. Until the upgrade is
run, the feature concerned switches itself off and the site behaves exactly as
the previous version did — the marketplace trades, sellers use their
dashboards, and the back office opens. An old database makes the site *older*,
never broken.

So the upgrade is:

1. **Upload the files.** The site keeps serving throughout.
2. **Sign in to `/admin/`.** The dashboard shows a banner naming whatever is
   outstanding, with the button that finishes it. Admin → Settings →
   Housekeeping has the same buttons: **Check the seller subscriptions** and
   **Refresh the country and county lists**.
3. **Press it.** Each one adds what is missing, leaves alone anything already
   there, and is safe to press twice.

**Why it is a button and not automatic.** Adding the columns is the easy half
of switching subscriptions on. The other half is giving every shop that was
already trading a complimentary period, and MySQL commits as soon as it alters
a table, so the two cannot be made one transaction. A half-finished migration —
columns added, periods not granted — reads as *nobody has paid* and would take
the whole marketplace dark. Nobody notices a quietly empty shop, which makes it
worse than an error. So it happens once, deliberately, in the right order.

**And nothing switches on halfway through.** What the site checks is not whether
the columns exist but a `subscriptions_installed` setting, written as the very
last act of a migration that got all the way to the end. A visitor whose request
arrives while one is still running — columns already added, periods still being
granted — reads that marker as absent and is served the marketplace exactly as
it was. There is no moment, however brief, when a paid-up shop looks unpaid.

### Step 5 — lock it down

1. **Delete the whole `install/` folder.** Admin → Settings keeps warning you
   until you do. Anyone who finds it could re-run it.
2. Set `DEBUG_MODE` to `false` in `includes/config.php`. With it on, database
   errors are printed to the page.
3. Check `assets/uploads` is `0755` (File Manager → right-click → *Change
   Permissions*). Only set `0777` if uploads actually fail.
4. cPanel → **SSL/TLS Status** → *Run AutoSSL*, then uncomment the three
   `RewriteEngine` lines at the bottom of `.htaccess` to force HTTPS.
5. cPanel → **Email Accounts** → create `info@your-domain` so outgoing mail is
   sent from an address that exists.

---

## 4. First things to do in the admin area

Sign in at `/login.php` with the admin account, then use the menu at `/admin/`.

1. **Settings** — phone numbers, email, address, opening hours, social links,
   the wording on the home page, commission rate, delivery fee. The address is a
   box of several lines: write it as you would on an envelope (see §5f).
2. **Settings → Payments** — three manual methods are supported out of the box:
   *cash on delivery*, *bank transfer* and *mobile money*. Turn on the ones you
   use and paste the account details buyers should pay into; the details appear
   at checkout and on the confirmation page. Nothing is charged automatically,
   so each payment is marked received by hand under Admin → Orders.
3. **Pages** — the service division pages and *About us* are stored in the
   database. If you want the original wording from the old website word for
   word, paste it in here; the text shipped with the installer is a rewrite in
   the same voice, not a copy.
4. **Packages** — the seller price list. Three are seeded; set your own prices
   and listing allowances before you invite sellers. See §5e.
5. **Real estate** — add the properties Ciga Realty has on its books. See §5c.
6. **Categories** — rename or add sectors; each one shows in the marketplace
   filter and in the main menu.
7. **Chatbot** — the *Answer book* tab holds the questions it can answer.
   *Questions it could not answer* shows what visitors asked that it missed:
   add answers for those, and it gets better every week.
8. **Users** — add staff and give them the admin role.

---

## 5. How the marketplace works day to day

**A seller joins.** They register, open *Become a seller*, fill in the shop
details and submit. You see them under Admin → Sellers with a pill showing how
many are waiting. Approve, reject, or set a different commission rate for them.

**A seller lists a product.** It arrives as *pending* under Admin → Products.
Approve it and it appears in the marketplace; reject it with a note and the
seller sees why in their dashboard.

**A buyer orders.** Stock is re-checked inside a database transaction at the
moment the order is placed, so two people cannot buy the last item. Buyer,
admin and every seller in the order get an email.

**The order moves.** The seller marks each of their lines accepted → shipped →
delivered. The order's overall status follows automatically.

**The seller gets paid.** Once lines are delivered, their value minus commission
becomes an available balance. Admin → Payouts shows every seller's balance; you
record the payout after sending the money, then mark it paid.

Guest carts work without an account. The cart is kept against a random session
key and merged into the account the moment the person signs in. If the same
product is in both carts the quantities are added together rather than listed
twice, capped at what is actually in stock.

**What a buyer sees in their account.** `account.php` opens on an overview: a
greeting band with their initials, four figures (orders placed, in progress,
delivered, total spent), and their recent orders. Each order shows a four-step
progress track — placed → accepted → on its way → delivered — so the state is
readable at a glance instead of only as a coloured pill. Cancelled orders show
a stopped track. The same track appears on *My orders*. Alongside sit their
delivery address, quick links, and a prompt to start selling if they have no
shop yet. *My details* and *Security* are tabs on the same page, and a short
checklist points out anything missing from their profile, such as a phone
number or an address, since an order cannot be delivered without one.

**What a seller sees on their shop profile.** `seller/profile.php` shows a
preview of how their storefront looks to buyers, a completeness ring scoring
nine things worth filling in (logo, banner, description, phone, address, and so
on) with a chip for each one still outstanding, and a link to open the live
storefront. Logo and banner are uploaded from the same panel, each with a
preview and a *remove* option; the banner appears as a wide strip across the
top of their public storefront.

---

## 5a. Pictures, speed and search

**Pictures are processed on upload.** A seller photographing stock on a phone
produces a 2–5 MB file. Every upload is re-encoded to at most
`IMAGE_MAX_PX` (1600px) on its longest edge, and a second copy of at most
`IMAGE_THUMB_PX` (500px) is written to a `thumb/` folder beside it. Listing
grids, carts, dashboards and order lines all use the small copy; only the
product page's main picture uses the large one. In testing, a 1.6 MB photo
became a 292 KB full copy and a 49 KB thumbnail, so a page of twelve products
costs a buyer on mobile data a fraction of what it otherwise would.

Re-encoding also strips the EXIF block, which means a seller's phone is not
publishing the GPS coordinates of their home or store along with the photo.

If the server has no GD library the originals are kept and shown as-is —
nothing breaks, it is only slower. Admin → Settings shows whether resizing
is active.

**Search matches word by word.** A query like *"palm oil 5 litre"* matches a
listing called *"Red Palm Oil — 5 litre jerrycan"* even though those words
never appear in that order, and word order does not matter. Product name,
summary, description, SKU, shop name and category are all searched, and a
match in the name ranks above a match buried in a description. Searching also
covers SKUs, so staff can look up a code directly.

**Housekeeping.** Admin → Settings has these buttons, all safe to press at any
time:

* **Rebuild picture thumbnails** — makes the small copies for anything uploaded
  before this was in place, and shrinks oversized originals. Works through 400
  files per run; press it again if it says some were left.
* **Check the database indexes** — adds any index the site's queries want but
  the database does not have yet. Needed only if the database was created by an
  older version; fresh installs already have them.
* **Clear leftover upload files** — deletes picture files no listing points at
  any more.
* **Add / remove sample data** — the same three shops and ten listings the
  installer can load, addable and removable at any time. See §5b.

**Found in search engines.** Every page declares its canonical address, social
sharing cards, and structured data: products carry price, stock state and star
rating; storefronts are marked up as shops; the home page identifies the
organisation and offers site search. Private pages (cart, checkout, account,
orders, sign-in) are marked `noindex` as well as being blocked in `robots.txt`.

## 5b. The sample data

A brand-new marketplace has nothing in it, which makes it hard to judge and
hard to demonstrate. So the installer can load, and Admin → Settings can add
or remove at any time:

* **three shops** — Kakata Agro Supplies, Bong County Cocoa Union and
  Monrovia Building Supplies, each with a description, town and sector;
* **ten listings** — rice, palm oil, cassava flour, cocoa beans, maize,
  ginger, honey, concrete blocks, sawn planks and a cutlass, priced in USD
  with stock levels, units and minimum order quantities;
* **twenty photographs**, two per listing, resized and thumbnailed by the
  normal upload pipeline;
* **six property listings** for Ciga Realty — a villa, a serviced apartment,
  an office floor, a family home, a beachfront plot and a warehouse, three for
  sale and three to let — with **thirty photographs** between them, so the
  carousels have something to show.

**Removing it is one click and takes only its own rows.** Every sample shop is
marked internally, and the sample properties carry `CR-` references; the remove
button deletes shops and properties carrying those marks, their listings and
their picture files. It will not touch a real shop even if
a real merchant happens to register the same shop name — in that case the
sample shop quietly takes a different web address instead. Order history is
left alone: if somebody bought a sample product while you were trying things
out, their order keeps its own copy of the item name and price, so the order
still reads correctly after the listing is gone.

The sample shops are owned by accounts at `@sample.invalid`, an address that
can never exist, with random passwords. Nobody can sign in as them and they
can never be e-mailed.

### Where the photographs come from

They are in `assets/img/samples/` (products) and `assets/img/properties/`
(real estate). All fifty are public-domain / CC0 images,
which carry no attribution requirement and no licence to breach — chosen
deliberately so that the sample data cannot create a copyright problem for
you. Stock-agency photographs were **not** used: an agency licence attaches to
a particular use by a particular buyer, so it would not transfer to this
project.

They are sample data, not brand assets. The property photographs in particular
are **stock images of buildings that are not yours** — replace them with
photographs of the actual properties before the site goes live. Once you have,
remove the sample data; you can delete the `assets/img/samples/` and
`assets/img/properties/` folders too if you want the disk space back.

## 5c. Real estate listings

**Real Estate** in the main menu replaces what used to be *Platform Modules*.
It holds the properties Ciga Realty has for sale or to let.

**The listings page** (`/properties.php`) is a filtered grid: search by area,
type or reference, narrow by property type, town, bedrooms and price range,
switch between *For sale* and *To let*, and sort by price, size, date or
featured-first. The menu dropdown links straight to each listing as well as to
the two switches.

**Each property has its own page** with a **photo carousel** across the top:
arrows, dots, a counter, a thumbnail strip and keyboard arrow keys. The slides
are a scroll-snapping strip, so **swiping works on a phone and the carousel
still works with JavaScript turned off** — the script only adds the controls.
Under it sit the price, the figures (bedrooms, bathrooms, floor area, plot),
the description, a feature list, and an **enquiry form** that files straight
into Admin → Enquiries tagged as a property enquiry, with the listing's
reference in the subject line so nobody has to ask which house it was about.

**Adding a property**: Admin → Real estate → *New listing*. Fill in the title,
price, type, figures and description, then attach photographs — several at a
time. On the edit screen you can reorder them, caption them and delete them;
**the first photograph is the cover** used in the grids, the menu and when the
page is shared. Mark a listing *Featured* to pin it to the top and show it on
the home page, set it to *Sold / let* to keep the page up with a Sold badge, or
*Hidden* to take it off the site without deleting it.

Photographs go through the same pipeline as product pictures: resized to
1600px, a 500px thumbnail written alongside, EXIF stripped (see §5a).

## 5d. Countries and counties

Everyone who registers — buyer or seller — chooses a **country** and then the
**county** inside it. Both are asked for on the registration form, on the
seller application, on the shop profile, on the buyer's account page and at
checkout, and every order keeps the delivery county on its own record.

**The lists are the published standards, not a hand-typed guess.** Countries
come from **ISO 3166-1** (249 of them, stored by their two-letter alpha-2 code)
and their first-level subdivisions from **ISO 3166-2** (4,427 of them, stored
by subdivision code). Liberia's 15 counties, Kenya's 47, Nigeria's 37 states
and every US state and territory are all there, under the same codes any
shipping company, bank or customs system would use.

**Each country gets the word it actually uses.** The field is labelled
*County* in Liberia, Kenya and Ireland, *State* in Nigeria, the US and India,
*Province* in Canada and South Africa, *Region* in Ghana and Tanzania,
*Governorate* in Egypt, *Prefecture* in Japan, *Emirate* in the UAE, and so on
— 15 terms in all, falling back to the neutral *Region* for anywhere not
listed. The label changes as soon as the country does.

**How it is stored.** Four columns on `users`, `sellers` and `orders`:
`country_code` + `country` and `region_code` + `region`. The codes are what the
system matches on; the names are kept beside them so an address reads properly
without a join, and so a record keeps the name it was written with even if a
country later renames a county.

**The two lists live in the database**, in the `countries` and `regions`
tables, loaded from `includes/geo-data.php` by `ensure_geo()`. The installer
loads them in step 2. If you are upgrading a site that was installed before
this feature existed, open **Admin → Settings → Housekeeping** and press
**Refresh the country and county lists**: it adds the two tables and the four
columns if they are missing, fills in anything absent, and changes nothing that
is already right, so it is safe to press twice.

**The county field works without JavaScript.** The page arrives with the
selected country's counties already in the second select. The script
(`assets/js/site.js`) only steps in when somebody changes the country: it
fetches the new list from `api/regions.php?country=XX`, relabels the field, and
remembers each country it has already fetched. With the script blocked, the
form still submits a valid country and county.

**Nothing invalid gets through.** Every form resolves the submitted pair
against the tables on the server and refuses a county that does not belong to
the country given — so a Kenyan county cannot be saved against a Liberian
shop, whatever the browser sent. Shop pages and property pages also publish
the county as `addressRegion` in their structured data, and the seller
directory search matches on county and country as well as town.

## 5e. Seller subscriptions

**Selling is a paid subscription; buying is free.** A shop can browse, be
approved and set itself up without paying, but it cannot put a listing on the
marketplace until a subscription is running, and its listings come off the
marketplace the day one lapses. Nothing is ever deleted — a lapsed shop's
products sit untouched and reappear the moment payment is confirmed.

**Three billing periods, one price list.** Every package carries a monthly, a
quarterly and a yearly price, so the discount for paying up front is yours to
set rather than calculated. The public price list is at `/pricing.php`, which
shows all three side by side and tells the visitor what they save by paying for
longer.

**What ships in the box.** Three packages — *Starter*, *Business* and
*Enterprise* — with 10, 60 and unlimited listings. Edit them, re-price them or
replace them entirely under **Admin → Packages**: name, tagline, the three
prices, the listing allowance (0 means unlimited), the perks shown on the
pricing page, an optional commission rate that overrides the site default for
that package's sellers, and which one is badged *most chosen*.

### How a seller signs up

1. They apply from *Become a seller* and fill in the shop details.
2. The application is approved — by you, or automatically if
   *Auto-approve sellers* is on.
3. **They land on `/subscription.php`, and this is the last step:** pick a
   package, pick monthly, quarterly or yearly, say how they paid, and give the
   reference. The running total updates as they choose.
4. You confirm the money arrived under **Admin → Subscriptions**. The shop goes
   live the same minute, and the seller is emailed the dates.

Until step 4, every page of the seller dashboard sends them back to
`/subscription.php`. That page is deliberately *outside* the dashboard and
stays open to a lapsed seller — locking somebody out of the page they pay on
would be a trap.

### Payment is confirmed by hand

As everywhere else in this project, **no card is charged and no gateway is
involved.** The seller pays by bank transfer, mobile money or cash, exactly as
buyers do, and an administrator marks it received. Under **Admin →
Subscriptions** you get: a count of what is waiting to be verified, who is paid
up, who falls due inside the next few days, who is off the marketplace, and the
subscription income to date. Each pending request shows the package, the
period, the amount, the method and the reference the seller typed, with
**Verify**, **Reject** (with a reason, which the seller sees) and **Cancel**.

**Renewals add on, they do not reset.** Verifying a payment for a shop that
still has days left starts the new period the day after the old one ends, so
nobody loses time by paying early.

**You can also grant time without a payment** — any number of days, with a
note — straight from the *Off the marketplace* table. Useful for a shop whose
transfer is genuinely in flight, or for a goodwill extension.

### What a seller sees as the date approaches

The dashboard carries a countdown from **seven days out** (`subscription_warn_days`),
and the subscription page shows a meter with the days remaining and a *Renew
now* form. Once it lapses, the dashboard is replaced by the renewal page.
Orders already placed are listed there too, so a lapsed seller can see what is
outstanding — but they cannot work the dashboard until they renew, which is the
point of the lock.

### Over the listing allowance

A shop at its cap cannot add a *new* listing — the form says so and names the
package that would fit. It can still edit and re-photograph the listings it
already has, so being over the cap after a downgrade never traps a seller with
listings they cannot correct.

### How it is stored

* `packages` — the price list.
* `subscriptions` — one row per payment request, with its status
  (`awaiting_payment`, `active`, `expired`, `rejected`, `cancelled`), the dates
  it covers, and a **snapshot** of the package name, amount, listing allowance
  and commission rate, so history still reads correctly after a package is
  re-priced or deleted.
* Two columns on `sellers` — `package_id` and `subscription_ends_on`. That
  second one is the one that matters for speed: "is this shop live?" is a single
  indexed date comparison inside the catalogue query, not a sub-query per
  product, so adding subscriptions did not slow the marketplace down.

### Switching it on, and switching it off

**Upgrading an existing site:** open **Admin → Settings → Seller
subscriptions**, turn it on and save. Every shop already approved is given a
complimentary period (`subscription_grace_days`, 30 by default) so the
marketplace never empties out underneath you, and they are warned in the normal
way as it runs down. Pressing **Check the seller subscriptions** under
Housekeeping does the same work plus expiring anything past its date; it is
safe to press twice.

**If you would rather not charge at all,** turn *Seller subscriptions* off.
Every shop trades on approval alone, the pricing page and the subscription
pages stop being linked, and nothing else changes. The packages and the history
stay where they are, so you can turn it back on later.

Expiry is swept on demand rather than by cron — the admin subscriptions page
expires anything out of date when it loads, and a lapsed shop is hidden by the
date comparison whether or not the sweep has run, so a site with no cron job
still behaves correctly.

## 5f. The office address and the map

**The address is written once.** It lives in one setting — **Admin → Settings →
Contact details** — as a box of several lines:

```
Mamba Point, Old CID Road
Behind the American Embassy
Monrovia, Liberia
```

Everywhere it appears is a rendering of those lines, so correcting it in one
place corrects it everywhere, including in the emails the site sends:

| Where | How it reads |
|---|---|
| the top bar | the first and last lines only — there is no room for the landmark |
| the footer, the contact page, the privacy page | every line, one per line |
| the terms page, the chatbot, order emails | one line, comma-separated |
| the home page's structured data | split into `streetAddress`, `addressLocality` and `addressCountry` |

That last one is worth a word. The final line is read as *City, Country*, the
lines above it are the street, and the country is matched against the ISO list
(§5d) so search engines get `LR` rather than the word "Liberia" — which is what
`addressCountry` is specified to take. Nothing is hard-coded: move office,
change the one setting, and the schema follows.

### The map on the contact page

The contact page carries a Google map with **Get directions** and **Open in
Google Maps** beside it. It is controlled from **Admin → Settings → The map on
the contact page**:

* **Show the map** — off takes the whole band away and leaves the address alone.
* **What Google Maps should look up** — empty means the office address.
  Our address has a landmark line in it, and *"behind the American Embassy"*
  means a great deal to a driver and nothing whatever to a geocoder, so this is
  seeded with the part a map can find: `Old CID Road, Mamba Point, Monrovia,
  Liberia`.
* **Latitude and longitude** — optional, and empty out of the box. Looking up
  the address lands on the right street; coordinates land on the door. To pin it
  exactly: open [Google Maps](https://www.google.com/maps), right-click your
  doorway, click the numbers that appear to copy them, and paste the first as
  the latitude and the second as the longitude. A number out of range, or a word
  where a number belongs, is refused with a message rather than saved — a typo
  there would drop the pin in the ocean. Both fields have to be filled for the
  pin to count, so a half-finished edit falls back to the address.
* **Zoom** — 1 is the whole world, 21 is a doorway. 16 shows the neighbourhood.

**There is no API key, and nothing to renew.** The map uses Google's keyless
embed, so there is no billing account to set up, no key to restrict to a domain
and no key to expire quietly in two years. The frame is loaded lazily, so it
costs a visitor nothing until they scroll down to it, and the two links above it
work whether the frame loads or not.

The chatbot also answers *"where are you"*, *"how do I get there"* and *"can I
see a map"* with the address and a turn-by-turn link.

## 6. The chatbot

It is **rule-based by default** — no API key, no monthly cost. It scores the
visitor's words against the keyword list on each answer in Admin → Chatbot, and
it also handles three things live from the database:

* an order number (`CIGA-123456-ABCDEF`) → the current status of that order
* "do you have…", "price of…" → searches real listings and links to them
* greetings, thanks, goodbyes

If it cannot answer, it offers to take a message, which lands in
Admin → Enquiries.

**Guard rails.** One visitor may ask 30 questions per ten minutes (Admin →
Chatbot → Settings); beyond that they get a polite "give me a breather" reply
and the hand-off form, so nobody can flood the chat or run up a bill.

There is also a ceiling on paid AI answers per day (200 by default, on the same
screen, which also shows how many have been used today). When it is reached the
chatbot returns to the answer book until midnight rather than spending more.

**Optional AI fallback.** Admin → Chatbot → Settings has a field for an
Anthropic API key. Paste one in and anything the rules miss is answered by
Claude, grounded in your own settings, categories, page copy and answer book —
it is told to say it does not know rather than invent. Leave the field empty and
the feature stays off. It is a paid API, billed per message, so it is off until
you choose otherwise.

---

## 7. Keeping it running

* **Backups** — cPanel → *Backup* → download a full backup before any change,
  and export the database from phpMyAdmin monthly. `assets/uploads` holds every
  product picture; nothing recreates those.
* **Mail not arriving** — almost always because `MAIL_FROM` is not an address on
  your own domain. Check cPanel → *Track Delivery*.
* **"Session expired, reload the page"** — the CSRF token on a form went stale,
  usually after the page sat open for hours. Reloading fixes it.
* **Uploads rejected** — raise `upload_max_filesize` and `post_max_size` in
  cPanel → *MultiPHP INI Editor* (8M and 12M are plenty).
* **Product pictures stop loading, or `/assets/uploads/` returns a 500** — the
  host is not allowing the `Options` line in `assets/uploads/.htaccess`. Delete
  that one line (`Options -ExecCGI -Indexes -Includes`); the rest of the file
  still blocks scripts from running there.
* **A blank white page** — switch `DEBUG_MODE` to `true` for a moment, reload,
  read the error, then switch it back off.

---

## 8. Notes on the build

* **The stylesheets are original.** The old website runs a commercial
  WordPress theme (Case-Themes "Alico", ThemeForest licence) from a file that
  identifies itself as a nulled copy. None of that theme's CSS, JavaScript or
  templates were reused. `assets/css/style.css` and `assets/css/dashboard.css`
  were written for this project and match the old site's look through its own
  colour values, typography and section layout:

  ```
  primary   #09a223     secondary #89c709     third  #6C9C07
  dark      #000000     gold gradient #dda406 → #ddb74d
  headings  Poppins     body Roboto
  ```

* **Images.** The photographs of the company's own work, the logos and the team
  portraits were carried over from the existing site. Two were left out because
  they are stock-agency files (one Getty Images, one Adobe Stock) and a stock
  licence is granted to a specific use rather than to whoever holds the page —
  if CIGA holds a licence for them, drop them into `assets/img/` and pick them
  in Admin → Pages. The old theme's demo artwork was also left out; the new
  stylesheet uses CSS gradients and Font Awesome icons in its place, and
  `assets/img/placeholder.svg` stands in for products without a picture. The
  twenty product photographs in `assets/img/samples/` are separate from all of
  this: they are public-domain / CC0 files used only by the sample data (§5b).

* **Search scale.** Searching uses `LIKE` matching, which is predictable and
  needs no special database configuration. It is comfortable into the low
  thousands of listings. If the catalogue ever reaches tens of thousands, the
  one change worth making is a MySQL `FULLTEXT` index on
  `products(name, short_desc, description)` and a `MATCH … AGAINST` branch in
  `find_products()` — everything else stays as it is.

* **Page copy** is held in the `pages` database table rather than hard-coded, so
  all of it is editable from Admin → Pages without touching a file.

* **The group's divisions are named "Ciga"** — Ciga Realty, Ciga AgriWorld,
  Ciga Supply and Logistics, Ciga Oil, Energy and Gas, Ciga Infrastructure and
  Mining. The parent company keeps its full legal name, *Creative Investment
  Group Africa LLC*, in the site name and the footer.

* **The platform-module pages were removed.** AgriTrace360, LiveTrace,
  LandMap360, MineWatch, ForestGuard, AquaTrace, BlueCarbon360 and CarbonTrace
  no longer have pages, and `module.php` is gone; their place in the menu is
  taken by **Real Estate** (§5c). The `pages.kind` column is now
  `ENUM('page','service')`. If you ever want them back, they were CMS pages —
  Admin → Pages → *New page* recreates one in a few minutes.

---

## 9. Local testing (optional)

With PHP installed you can run the site without a web server:

```bash
php -S localhost:8000
```

You still need MySQL running, a database created, and the details filled into
`includes/config.php`. Then open `http://localhost:8000/install/`.
