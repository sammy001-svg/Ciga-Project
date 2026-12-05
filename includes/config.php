<?php
/**
 * CIGA Africa Marketplace - Configuration
 * ---------------------------------------
 * Edit the database block below after you create the database in cPanel
 * (cPanel > MySQL Databases). Nothing else in this file normally changes.
 */

// ---------------------------------------------------------------- database
define('DB_HOST', 'localhost');
define('DB_NAME', 'ciga_market');      // cPanel usually prefixes: cpuser_ciga_market
define('DB_USER', 'root');             // cPanel: cpuser_cigauser
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

// ---------------------------------------------------------------- site
define('SITE_NAME', 'Creative Investment Group Africa');
define('SITE_SHORT', 'CIGA Africa');

/**
 * Public web address of the folder that holds this project.
 * Leave '' to auto-detect (works for both localhost sub-folders and cPanel roots).
 */
define('BASE_URL', '');

define('CURRENCY', 'USD');
define('CURRENCY_SYMBOL', '$');

// ---------------------------------------------------------------- mail
define('MAIL_FROM', 'info@cig-africa.com');
define('MAIL_FROM_NAME', 'CIGA Africa Marketplace');
define('MAIL_ADMIN', 'info@cig-africa.com');

// ---------------------------------------------------------------- uploads
define('UPLOAD_DIR', __DIR__ . '/../assets/uploads');
define('MAX_UPLOAD_BYTES', 4 * 1024 * 1024);                    // 4 MB per image
define('ALLOWED_IMAGE_EXT', ['jpg', 'jpeg', 'png', 'webp', 'gif']);

// Every upload is re-encoded at these sizes. Sellers often photograph stock on
// a phone, and a 4 MB original would cost a buyer on mobile data real money.
define('IMAGE_MAX_PX', 1600);        // longest edge of the full-size copy
define('IMAGE_THUMB_PX', 500);       // longest edge of the grid thumbnail
define('IMAGE_QUALITY', 82);         // JPEG/WebP quality, 0-100

// ---------------------------------------------------------------- behaviour
define('DEFAULT_COMMISSION', 8.0);   // % the platform keeps on each sale
define('PRODUCTS_PER_PAGE', 12);
define('AUTO_APPROVE_PRODUCTS', false);
define('AUTO_APPROVE_SELLERS', false);

// ---------------------------------------------------------------- errors
// Set to false once the site is live on your cPanel hosting.
define('DEBUG_MODE', true);

if (DEBUG_MODE) {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
}

date_default_timezone_set('Africa/Monrovia');
