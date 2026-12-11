-- ============================================================================
--  CIGA Africa Marketplace — database schema
--  MySQL 5.7+ / MariaDB 10.2+  (works on standard cPanel hosting)
--  Import through cPanel > phpMyAdmin, or let install/index.php run it for you.
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ------------------------------------------------------------------ settings
CREATE TABLE IF NOT EXISTS `settings` (
  `skey`   VARCHAR(100) NOT NULL,
  `svalue` TEXT,
  PRIMARY KEY (`skey`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------------------- users
CREATE TABLE IF NOT EXISTS `users` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`       VARCHAR(150) NOT NULL,
  `email`      VARCHAR(190) NOT NULL,
  `password`   VARCHAR(255) NOT NULL,
  `phone`      VARCHAR(40)  DEFAULT NULL,
  `role`       ENUM('admin','seller','buyer') NOT NULL DEFAULT 'buyer',
  `status`     ENUM('active','suspended')     NOT NULL DEFAULT 'active',
  `avatar`     VARCHAR(190) DEFAULT NULL,
  `address`    VARCHAR(255) DEFAULT NULL,
  `city`       VARCHAR(100) DEFAULT NULL,
  `country`    VARCHAR(100) DEFAULT 'Liberia',
  `country_code` CHAR(2)    DEFAULT NULL,
  `region`     VARCHAR(160) DEFAULT NULL,
  `region_code` VARCHAR(12) DEFAULT NULL,
  `reset_token`   VARCHAR(100) DEFAULT NULL,
  `reset_expires` DATETIME     DEFAULT NULL,
  `last_login` DATETIME     DEFAULT NULL,
  `created_at` DATETIME     NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`),
  KEY `role` (`role`),
  KEY `reset_token` (`reset_token`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `login_attempts` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `email`      VARCHAR(190) DEFAULT NULL,
  `ip`         VARCHAR(45)  DEFAULT NULL,
  `created_at` DATETIME     NOT NULL,
  PRIMARY KEY (`id`),
  KEY `ip_time` (`ip`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------------- sellers
CREATE TABLE IF NOT EXISTS `sellers` (
  `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`         INT UNSIGNED NOT NULL,
  `shop_name`       VARCHAR(160) NOT NULL,
  `slug`            VARCHAR(180) NOT NULL,
  `description`     TEXT,
  `logo`            VARCHAR(190) DEFAULT NULL,
  `banner`          VARCHAR(190) DEFAULT NULL,
  `phone`           VARCHAR(40)  DEFAULT NULL,
  `whatsapp`        VARCHAR(40)  DEFAULT NULL,
  `address`         VARCHAR(255) DEFAULT NULL,
  `city`            VARCHAR(100) DEFAULT NULL,
  `country`         VARCHAR(100) DEFAULT 'Liberia',
  `country_code`    CHAR(2)      DEFAULT NULL,
  `region`          VARCHAR(160) DEFAULT NULL,
  `region_code`     VARCHAR(12)  DEFAULT NULL,
  `business_reg`    VARCHAR(100) DEFAULT NULL,
  `sector`          VARCHAR(100) DEFAULT NULL,
  `payout_method`   VARCHAR(60)  DEFAULT NULL,
  `payout_details`  VARCHAR(255) DEFAULT NULL,
  `commission_rate` DECIMAL(5,2) NOT NULL DEFAULT 8.00,
  `package_id`      INT UNSIGNED DEFAULT NULL,
  `subscription_ends_on` DATE    DEFAULT NULL,
  `status`          ENUM('pending','approved','suspended') NOT NULL DEFAULT 'pending',
  `reject_reason`   VARCHAR(255) DEFAULT NULL,
  `approved_at`     DATETIME     DEFAULT NULL,
  `created_at`      DATETIME     NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `slug` (`slug`),
  UNIQUE KEY `user_id` (`user_id`),
  KEY `status` (`status`),
  KEY `subscription_ends_on` (`subscription_ends_on`),
  CONSTRAINT `fk_seller_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------- categories
CREATE TABLE IF NOT EXISTS `categories` (
  `id`     INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`   VARCHAR(120) NOT NULL,
  `slug`   VARCHAR(140) NOT NULL,
  `icon`   VARCHAR(60)  DEFAULT 'fa-cube',
  `description` VARCHAR(255) DEFAULT NULL,
  `sort`   INT NOT NULL DEFAULT 0,
  `status` ENUM('active','disabled') NOT NULL DEFAULT 'active',
  PRIMARY KEY (`id`),
  UNIQUE KEY `slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------------ products
CREATE TABLE IF NOT EXISTS `products` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `seller_id`   INT UNSIGNED DEFAULT NULL,
  `category_id` INT UNSIGNED DEFAULT NULL,
  `name`        VARCHAR(200) NOT NULL,
  `slug`        VARCHAR(220) NOT NULL,
  `sku`         VARCHAR(80)  DEFAULT NULL,
  `short_desc`  VARCHAR(400) DEFAULT NULL,
  `description` MEDIUMTEXT,
  `price`       DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `sale_price`  DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `unit`        VARCHAR(40)  DEFAULT 'piece',
  `stock`       INT NOT NULL DEFAULT 0,
  `min_order`   INT NOT NULL DEFAULT 1,
  `location`    VARCHAR(140) DEFAULT NULL,
  `status`      ENUM('pending','approved','rejected','disabled') NOT NULL DEFAULT 'pending',
  `reject_reason` VARCHAR(255) DEFAULT NULL,
  `featured`    TINYINT(1) NOT NULL DEFAULT 0,
  `views`       INT UNSIGNED NOT NULL DEFAULT 0,
  `sold`        INT UNSIGNED NOT NULL DEFAULT 0,
  `created_at`  DATETIME NOT NULL,
  `updated_at`  DATETIME DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `slug` (`slug`),
  KEY `seller_id` (`seller_id`),
  KEY `category_id` (`category_id`),
  KEY `status_featured` (`status`,`featured`),
  KEY `created_at` (`created_at`),
  -- The marketplace always filters on status first, then sorts. These cover
  -- the four orderings the listing page offers.
  KEY `status_created` (`status`,`created_at`),
  KEY `status_price` (`status`,`price`),
  KEY `status_sold` (`status`,`sold`),
  KEY `status_cat` (`status`,`category_id`),
  KEY `status_seller` (`status`,`seller_id`),
  CONSTRAINT `fk_product_seller`   FOREIGN KEY (`seller_id`)   REFERENCES `sellers` (`id`)    ON DELETE CASCADE,
  CONSTRAINT `fk_product_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `product_images` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `product_id` INT UNSIGNED NOT NULL,
  `file`       VARCHAR(190) NOT NULL,
  `sort`       INT NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `product_id` (`product_id`),
  KEY `product_sort` (`product_id`,`sort`),
  CONSTRAINT `fk_image_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------- cart
CREATE TABLE IF NOT EXISTS `cart_items` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`     INT UNSIGNED DEFAULT NULL,
  `session_key` VARCHAR(64)  DEFAULT NULL,
  `product_id`  INT UNSIGNED NOT NULL,
  `qty`         INT NOT NULL DEFAULT 1,
  `created_at`  DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  KEY `session_key` (`session_key`),
  KEY `product_id` (`product_id`),
  KEY `user_product` (`user_id`,`product_id`),
  KEY `session_product` (`session_key`,`product_id`),
  CONSTRAINT `fk_cart_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_cart_user`    FOREIGN KEY (`user_id`)    REFERENCES `users` (`id`)    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -------------------------------------------------------------------- orders
CREATE TABLE IF NOT EXISTS `orders` (
  `id`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_no`       VARCHAR(40)  NOT NULL,
  `user_id`        INT UNSIGNED DEFAULT NULL,
  `buyer_name`     VARCHAR(150) NOT NULL,
  `buyer_email`    VARCHAR(190) NOT NULL,
  `buyer_phone`    VARCHAR(40)  DEFAULT NULL,
  `address`        VARCHAR(255) DEFAULT NULL,
  `city`           VARCHAR(100) DEFAULT NULL,
  `country`        VARCHAR(100) DEFAULT NULL,
  `country_code`   CHAR(2)      DEFAULT NULL,
  `region`         VARCHAR(160) DEFAULT NULL,
  `region_code`    VARCHAR(12)  DEFAULT NULL,
  `notes`          TEXT,
  `subtotal`       DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `shipping`       DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `total`          DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `payment_method` VARCHAR(40)  DEFAULT 'cash_on_delivery',
  `payment_ref`    VARCHAR(120) DEFAULT NULL,
  `payment_status` ENUM('unpaid','paid','refunded','failed') NOT NULL DEFAULT 'unpaid',
  `status`         ENUM('pending','processing','shipped','delivered','cancelled') NOT NULL DEFAULT 'pending',
  `admin_note`     TEXT,
  `created_at`     DATETIME NOT NULL,
  `updated_at`     DATETIME DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `order_no` (`order_no`),
  KEY `user_id` (`user_id`),
  KEY `status` (`status`),
  KEY `created_at` (`created_at`),
  KEY `user_created` (`user_id`,`created_at`),
  KEY `status_created` (`status`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `order_items` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_id`   INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED DEFAULT NULL,
  `seller_id`  INT UNSIGNED DEFAULT NULL,
  `name`       VARCHAR(200) NOT NULL,
  `price`      DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `qty`        INT NOT NULL DEFAULT 1,
  `subtotal`   DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `commission` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `status`     ENUM('pending','accepted','shipped','delivered','cancelled') NOT NULL DEFAULT 'pending',
  `tracking`   VARCHAR(120) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `order_id` (`order_id`),
  KEY `seller_id` (`seller_id`),
  KEY `product_id` (`product_id`),
  KEY `seller_status` (`seller_id`,`status`),
  CONSTRAINT `fk_item_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------------- reviews
CREATE TABLE IF NOT EXISTS `reviews` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `product_id` INT UNSIGNED NOT NULL,
  `user_id`    INT UNSIGNED DEFAULT NULL,
  `author`     VARCHAR(150) DEFAULT NULL,
  `rating`     TINYINT NOT NULL DEFAULT 5,
  `comment`    TEXT,
  `status`     ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `product_id` (`product_id`),
  KEY `status` (`status`),
  KEY `product_status` (`product_id`,`status`),
  CONSTRAINT `fk_review_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------------- payouts
CREATE TABLE IF NOT EXISTS `payouts` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `seller_id`  INT UNSIGNED NOT NULL,
  `amount`     DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `method`     VARCHAR(60)  DEFAULT NULL,
  `reference`  VARCHAR(120) DEFAULT NULL,
  `note`       VARCHAR(255) DEFAULT NULL,
  `status`     ENUM('pending','paid','failed') NOT NULL DEFAULT 'pending',
  `created_at` DATETIME NOT NULL,
  `paid_at`    DATETIME DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `seller_id` (`seller_id`),
  CONSTRAINT `fk_payout_seller` FOREIGN KEY (`seller_id`) REFERENCES `sellers` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------- packages
-- What a seller can subscribe to. Written by the administrator.
CREATE TABLE IF NOT EXISTS `packages` (
  `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`            VARCHAR(80)  NOT NULL,
  `slug`            VARCHAR(100) NOT NULL,
  `tagline`         VARCHAR(160) DEFAULT NULL,
  `price_monthly`   DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `price_quarterly` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `price_yearly`    DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `product_limit`   INT UNSIGNED  NOT NULL DEFAULT 0,
  `commission_rate` DECIMAL(5,2)  DEFAULT NULL,
  `perks`           TEXT,
  `is_popular`      TINYINT(1)   NOT NULL DEFAULT 0,
  `sort`            INT          NOT NULL DEFAULT 0,
  `status`          ENUM('active','hidden') NOT NULL DEFAULT 'active',
  `created_at`      DATETIME     NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `slug` (`slug`),
  KEY `status_sort` (`status`,`sort`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -------------------------------------------------- subscriptions
-- One row per period a shop has bought. Payment is confirmed by hand, so a
-- row sits at 'awaiting_payment' until an administrator verifies it; that is
-- what sets starts_on and ends_on.
CREATE TABLE IF NOT EXISTS `subscriptions` (
  `id`                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `seller_id`         INT UNSIGNED NOT NULL,
  `package_id`        INT UNSIGNED DEFAULT NULL,
  `package_name`      VARCHAR(80)  NOT NULL,
  `period`            ENUM('monthly','quarterly','yearly') NOT NULL DEFAULT 'monthly',
  `amount`            DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `product_limit`     INT UNSIGNED  NOT NULL DEFAULT 0,
  `commission_rate`   DECIMAL(5,2)  DEFAULT NULL,
  `status`            ENUM('awaiting_payment','active','expired','rejected','cancelled')
                        NOT NULL DEFAULT 'awaiting_payment',
  `payment_method`    VARCHAR(60)  DEFAULT NULL,
  `payment_reference` VARCHAR(120) DEFAULT NULL,
  `payment_note`      VARCHAR(255) DEFAULT NULL,
  `reject_reason`     VARCHAR(255) DEFAULT NULL,
  `starts_on`         DATE         DEFAULT NULL,
  `ends_on`           DATE         DEFAULT NULL,
  `verified_by`       INT UNSIGNED DEFAULT NULL,
  `verified_at`       DATETIME     DEFAULT NULL,
  `created_at`        DATETIME     NOT NULL,
  PRIMARY KEY (`id`),
  KEY `seller_status` (`seller_id`,`status`),
  KEY `ends_on` (`ends_on`),
  KEY `status` (`status`),
  CONSTRAINT `fk_sub_seller` FOREIGN KEY (`seller_id`)
    REFERENCES `sellers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_sub_package` FOREIGN KEY (`package_id`)
    REFERENCES `packages` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------- inquiries
-- Contact-form messages and chatbot hand-offs.
CREATE TABLE IF NOT EXISTS `inquiries` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`       VARCHAR(150) DEFAULT NULL,
  `email`      VARCHAR(190) DEFAULT NULL,
  `phone`      VARCHAR(40)  DEFAULT NULL,
  `subject`    VARCHAR(200) DEFAULT NULL,
  `message`    TEXT,
  `source`     VARCHAR(40)  NOT NULL DEFAULT 'contact',
  `status`     ENUM('new','replied','closed') NOT NULL DEFAULT 'new',
  `reply`      TEXT,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------------- chatbot
CREATE TABLE IF NOT EXISTS `chat_sessions` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `token`      VARCHAR(64)  NOT NULL,
  `user_id`    INT UNSIGNED DEFAULT NULL,
  `name`       VARCHAR(150) DEFAULT NULL,
  `email`      VARCHAR(190) DEFAULT NULL,
  `ip`         VARCHAR(45)  DEFAULT NULL,
  `page`       VARCHAR(255) DEFAULT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `token` (`token`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `chat_messages` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `session_id` INT UNSIGNED NOT NULL,
  `sender`     ENUM('user','bot','agent') NOT NULL DEFAULT 'user',
  `message`    TEXT,
  `matched_faq`INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `session_id` (`session_id`),
  CONSTRAINT `fk_msg_session` FOREIGN KEY (`session_id`) REFERENCES `chat_sessions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Answers the bot draws on. Managed from Admin > Chatbot.
CREATE TABLE IF NOT EXISTS `chatbot_faq` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `question`   VARCHAR(255) NOT NULL,
  `keywords`   VARCHAR(500) NOT NULL,
  `answer`     TEXT NOT NULL,
  `quick_reply`TINYINT(1) NOT NULL DEFAULT 0,
  `sort`       INT NOT NULL DEFAULT 0,
  `hits`       INT UNSIGNED NOT NULL DEFAULT 0,
  `status`     ENUM('active','disabled') NOT NULL DEFAULT 'active',
  PRIMARY KEY (`id`),
  KEY `status_sort` (`status`,`sort`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------------- newsletter
CREATE TABLE IF NOT EXISTS `subscribers` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `email`      VARCHAR(190) NOT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------- content pages
-- Editable copy for About Us, the platform modules and the service pages.
CREATE TABLE IF NOT EXISTS `pages` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `slug`       VARCHAR(140) NOT NULL,
  `title`      VARCHAR(200) NOT NULL,
  `subtitle`   VARCHAR(255) DEFAULT NULL,
  `kind`       ENUM('page','service') NOT NULL DEFAULT 'page',
  `intro`      TEXT,
  `body`       MEDIUMTEXT,
  `features`   TEXT,
  `image`      VARCHAR(190) DEFAULT NULL,
  `icon`       VARCHAR(60)  DEFAULT 'fa-globe',
  `sort`       INT NOT NULL DEFAULT 0,
  `status`     ENUM('active','disabled') NOT NULL DEFAULT 'active',
  `updated_at` DATETIME DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `slug` (`slug`),
  KEY `kind_sort` (`kind`,`sort`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------- real estate
CREATE TABLE IF NOT EXISTS `properties` (
  `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `slug`         VARCHAR(140) NOT NULL,
  `title`        VARCHAR(200) NOT NULL,
  `subtitle`     VARCHAR(255) DEFAULT NULL,
  `listing_type` ENUM('sale','rent') NOT NULL DEFAULT 'sale',
  `price`        DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `rent_period`  VARCHAR(20)  DEFAULT 'month',
  `bedrooms`     TINYINT UNSIGNED DEFAULT NULL,
  `bathrooms`    TINYINT UNSIGNED DEFAULT NULL,
  `size_sqm`     INT UNSIGNED DEFAULT NULL,
  `plot_sqm`     INT UNSIGNED DEFAULT NULL,
  `property_kind` VARCHAR(60) DEFAULT 'House',
  `location`     VARCHAR(190) DEFAULT NULL,
  `city`         VARCHAR(120) DEFAULT NULL,
  `country`      VARCHAR(120) DEFAULT 'Liberia',
  `intro`        TEXT,
  `body`         MEDIUMTEXT,
  `features`     TEXT,
  `reference`    VARCHAR(60)  DEFAULT NULL,
  `featured`     TINYINT(1) NOT NULL DEFAULT 0,
  `sort`         INT NOT NULL DEFAULT 0,
  `status`       ENUM('active','disabled','sold') NOT NULL DEFAULT 'active',
  `views`        INT UNSIGNED NOT NULL DEFAULT 0,
  `created_at`   DATETIME NOT NULL,
  `updated_at`   DATETIME DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `slug` (`slug`),
  KEY `status_sort` (`status`,`sort`),
  KEY `status_type` (`status`,`listing_type`),
  KEY `status_price` (`status`,`price`),
  KEY `status_featured` (`status`,`featured`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `property_images` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `property_id` INT UNSIGNED NOT NULL,
  `file`        VARCHAR(190) NOT NULL,
  `caption`     VARCHAR(190) DEFAULT NULL,
  `sort`        INT NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `property_id` (`property_id`),
  KEY `property_sort` (`property_id`,`sort`),
  CONSTRAINT `fk_image_property` FOREIGN KEY (`property_id`) REFERENCES `properties` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------- countries and regions
-- Reference data from ISO 3166-1 and ISO 3166-2, loaded by ensure_geo().
CREATE TABLE IF NOT EXISTS `countries` (
  `code`         CHAR(2) NOT NULL,
  `name`         VARCHAR(120) NOT NULL,
  `region_label` VARCHAR(40)  NOT NULL DEFAULT 'Region',
  PRIMARY KEY (`code`),
  KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `regions` (
  `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `country_code` CHAR(2) NOT NULL,
  `code`         VARCHAR(12)  NOT NULL,
  `name`         VARCHAR(160) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `country_region` (`country_code`,`code`),
  KEY `country_name` (`country_code`,`name`),
  CONSTRAINT `fk_region_country` FOREIGN KEY (`country_code`)
    REFERENCES `countries` (`code`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------- board & staff
CREATE TABLE IF NOT EXISTS `team_members` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`       VARCHAR(160) NOT NULL,
  `role`       VARCHAR(160) DEFAULT NULL,
  `group_type` ENUM('board','staff') NOT NULL DEFAULT 'staff',
  `department` VARCHAR(120) DEFAULT NULL,
  `bio`        TEXT,
  `photo`      VARCHAR(190) DEFAULT NULL,
  `email`      VARCHAR(190) DEFAULT NULL,
  `phone`      VARCHAR(40)  DEFAULT NULL,
  `linkedin`   VARCHAR(255) DEFAULT NULL,
  `sort`       INT NOT NULL DEFAULT 0,
  `status`     ENUM('active','hidden') NOT NULL DEFAULT 'active',
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `status_group_sort` (`status`,`group_type`,`sort`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -------------------------------------------------------------- activity log
CREATE TABLE IF NOT EXISTS `activity_log` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`    INT UNSIGNED DEFAULT NULL,
  `action`     VARCHAR(80)  NOT NULL,
  `detail`     VARCHAR(500) DEFAULT NULL,
  `ip`         VARCHAR(45)  DEFAULT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  KEY `created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
