# CIGA Africa Marketplace

A multi-vendor marketplace for Creative Investment Group Africa, built in plain
PHP and MySQL so it runs on a standard cPanel account with no build step, no
Composer and no command-line access.

Everything that gets uploaded to the server lives in `public_html/`. This
README stays outside it, so it is never published.

---

## 1. What is in here

| Folder | What it holds |
| --- | --- |
| `public_html/` | the whole site — upload the **contents** of this folder |
| `public_html/includes/` | configuration, database, helpers, header/footer, chatbot markup |
| `public_html/install/` | one-time web installer — **delete it after setup** |
| `public_html/admin/` | admin back office |
| `public_html/seller/` | seller back office |
| `public_html/api/` | small JSON endpoints: cart, chatbot, enquiry |
| `public_html/assets/` | stylesheets, scripts, brand images, uploaded pictures |
| `public_html/assets/uploads/products/thumb/` | small copies made automatically, used in listings |

### The pages a visitor sees

Home (marketplace), Marketplace with filters, single product, **each seller's
own storefront**, cart, checkout, order confirmation, sellers directory, become
a seller, sign in / register / password reset, account, my orders, about,
contact, **real estate listings and a page per property**, the six service
division pages, terms, privacy, and a **custom "page not found"** that offers a
search box.

There is also an XML sitemap at `/sitemap.php`, rebuilt on every request from
whatever is published, so new listings are found without anybody submitting
anything.

### Roles

* **Buyer** — registers, browses, adds to cart, checks out, reviews what they bought.
* **Seller** — applies from *Become a seller*, waits for approval, then gets a
  dashboard: listings, orders, payouts, shop profile, reviews.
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

Upload a zip of everything **inside** this project's `public_html/` folder and
extract it there. The site should end up with `index.php` directly in
`public_html/`, not in `public_html/public_html/`.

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
2. **Create the tables** — builds the 19 tables and loads the starter settings,
   10 categories, module and service page copy, and 15 chatbot answers.
3. **Create your admin account** — name, email, password. This screen also has
   a ticked box, **"Add sample shops and products"**, which fills the
   marketplace with three example shops and ten photographed listings so the
   home page does not open empty. Untick it for a live launch, or leave it on
   to look around and remove it later in one click — see §5b.

### Step 5 — lock it down

1. **Delete the whole `install/` folder.** Admin → Settings keeps warning you
   until you do. Anyone who finds it could re-run it.
2. Set `DEBUG_MODE` to `false` in `includes/config.php`. With it on, database
   errors are printed to the page.
3. Check `assets/uploads` is `0755` (File Manager → right-click → *Change
   Permissions*). Only set `0777` if uploads actually fail.
4. cPanel → **SSL/TLS Status** → *Run AutoSSL*, then uncomment the three
   `RewriteEngine` lines at the bottom of `public_html/.htaccess` to force HTTPS.
5. cPanel → **Email Accounts** → create `info@your-domain` so outgoing mail is
   sent from an address that exists.

---

## 4. First things to do in the admin area

Sign in at `/login.php` with the admin account, then use the menu at `/admin/`.

1. **Settings** — phone numbers, email, address, opening hours, social links,
   the wording on the home page, commission rate, delivery fee.
2. **Settings → Payments** — three manual methods are supported out of the box:
   *cash on delivery*, *bank transfer* and *mobile money*. Turn on the ones you
   use and paste the account details buyers should pay into; the details appear
   at checkout and on the confirmation page. Nothing is charged automatically,
   so each payment is marked received by hand under Admin → Orders.
3. **Pages** — the service division pages and *About us* are stored in the
   database. If you want the original wording from the old website word for
   word, paste it in here; the text shipped with the installer is a rewrite in
   the same voice, not a copy.
4. **Real estate** — add the properties Ciga Realty has on its books. See §5c.
5. **Categories** — rename or add sectors; each one shows in the marketplace
   filter and in the main menu.
6. **Chatbot** — the *Answer book* tab holds the questions it can answer.
   *Questions it could not answer* shows what visitors asked that it missed:
   add answers for those, and it gets better every week.
7. **Users** — add staff and give them the admin role.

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
cd public_html
php -S localhost:8000
```

You still need MySQL running, a database created, and the details filled into
`includes/config.php`. Then open `http://localhost:8000/install/`.
