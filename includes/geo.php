<?php
/**
 * Countries and their first-level subdivisions.
 *
 * The list follows ISO 3166-1 (countries) and ISO 3166-2 (subdivisions), so
 * what we store is the same code any other system would use. The names are
 * kept alongside the codes on each record, because an address people read
 * should not need a join to make sense - and because a country can rename a
 * subdivision without the order you placed last year changing underneath you.
 *
 * The data itself lives in geo-data.php and is loaded into the `countries`
 * and `regions` tables by ensure_geo(). Everything here reads the tables.
 */

require_once __DIR__ . '/functions.php';

/** The country selected when nobody has said otherwise. */
const DEFAULT_COUNTRY = 'LR';

/* ----------------------------------------------------------------- lookups */

/**
 * Bring the location tables and columns up to date if they are not.
 *
 * On a site upgraded by copying the files over, they are not there yet. This
 * runs from every entry point below rather than only from the one that draws
 * the form, because a form POST writes before anything is drawn: when only
 * all_countries() repaired things, registering on a half-upgraded database
 * saved nobody and said nothing. At most one attempt per request, whether it
 * worked or not, so a database that refuses to be altered is not asked again
 * on every lookup.
 *
 * Adding nullable columns and loading reference rows is purely additive - it
 * cannot hide anything that was visible before - which is why this one is safe
 * to do on a web request, where the subscription upgrade is not.
 */
function geo_boot(): bool
{
    static $tried = false;
    if (geo_ready()) {
        return true;
    }
    if ($tried) {
        return false;
    }
    $tried = true;
    try {
        ensure_place_columns();
        ensure_geo();
    } catch (Throwable $e) {
        error_log('Geo: cannot load the country lists (' . $e->getMessage() . ')');
    }
    place_columns_present(true);
    return geo_ready(true);
}

/** Every country, alphabetically. Cached for the life of the request. */
function all_countries(): array
{
    static $rows;
    if ($rows === null) {
        $rows = geo_boot()
            ? all('SELECT code, name, region_label FROM countries ORDER BY name')
            : [];
    }
    return $rows;
}

/** One country, or null. */
function country(?string $code): ?array
{
    $code = strtoupper(trim((string) $code));
    if ($code === '' || !geo_boot()) {
        return null;
    }
    foreach (all_countries() as $c) {
        if ($c['code'] === $code) {
            return $c;
        }
    }
    return null;
}

/** The subdivisions of one country, alphabetically. */
function regions_of(?string $countryCode): array
{
    $code = strtoupper(trim((string) $countryCode));
    if ($code === '' || !geo_boot()) {
        return [];
    }

    static $cache = [];
    if (!array_key_exists($code, $cache)) {
        $cache[$code] = all('SELECT code, name FROM regions WHERE country_code=? ORDER BY name',
                            [$code]);
    }
    return $cache[$code];
}

/** One subdivision, or null. */
function region(?string $countryCode, ?string $regionCode): ?array
{
    $rc = trim((string) $regionCode);
    if ($rc === '') {
        return null;
    }
    foreach (regions_of($countryCode) as $r) {
        if ($r['code'] === $rc) {
            return $r;
        }
    }
    return null;
}

/**
 * What a country calls its subdivisions: "County" in Liberia, "State" in
 * Nigeria, "Province" in Canada. Falls back to the neutral "Region".
 */
function region_label(?string $countryCode): string
{
    $c = country($countryCode);
    return $c['region_label'] ?? 'Region';
}

/* -------------------------------------------------------------- validation */

/**
 * Resolve a submitted country and subdivision into the four values a record
 * stores. Returns [country_code, country_name, region_code, region_name];
 * any part that does not check out comes back as null, so a caller can tell
 * the difference between "not given" and "given but wrong".
 */
function resolve_place(?string $countryCode, ?string $regionCode): array
{
    $c = country($countryCode);
    if (!$c) {
        return [null, null, null, null];
    }

    $r = region($c['code'], $regionCode);
    return [$c['code'], $c['name'], $r['code'] ?? null, $r['name'] ?? null];
}

/** True when the pair is a real country and one of its real subdivisions. */
function valid_place(?string $countryCode, ?string $regionCode): bool
{
    [$cc, , $rc] = resolve_place($countryCode, $regionCode);
    return $cc !== null && $rc !== null;
}

/**
 * The address line shown to people: "Sinkor, Montserrado, Liberia".
 * Accepts any row that carries city / region / country columns.
 */
function place_line(?array $row): string
{
    if (!$row) {
        return '';
    }
    $bits = [];
    foreach (['city', 'region', 'country'] as $k) {
        $v = trim((string) ($row[$k] ?? ''));
        if ($v !== '' && !in_array($v, $bits, true)) {
            $bits[] = $v;
        }
    }
    return implode(', ', $bits);
}

/* ------------------------------------------------------------ the data load */

/**
 * Are the reference tables there and filled?
 * Pass true to ask again after loading them.
 */
function geo_ready(bool $recheck = false): bool
{
    static $ready;
    if ($ready !== null && !$recheck) {
        return $ready;
    }
    try {
        // Both halves, or neither. The lists being loaded is not enough: the
        // three tables people are written to need their location columns, and
        // an upgrade that got as far as one and not the other used to leave
        // registration quietly refusing to save anybody - no error on the
        // page, no account created. Asking for both means the repair in
        // all_countries() fires for either.
        // $recheck is passed down: "ask again" has to mean ask all of it again,
        // or the answer is half fresh and half remembered.
        $ready = (int) val('SELECT COUNT(*) FROM countries', [], 0) > 0
              && place_columns_present($recheck);
    } catch (Throwable $e) {
        $ready = false;                 // tables not created yet
    }
    return $ready;
}

/**
 * Do `users`, `sellers` and `orders` all carry the location columns?
 *
 * Cached for the request: it is three SHOW COLUMNS, and the answer cannot
 * change under us except when we change it ourselves.
 */
function place_columns_present(bool $recheck = false): bool
{
    static $present;
    if ($present !== null && !$recheck) {
        return $present;
    }
    $present = true;
    foreach (['users', 'sellers', 'orders'] as $table) {
        try {
            $have = [];
            foreach (all("SHOW COLUMNS FROM `$table`") as $c) {
                $have[$c['Field']] = true;
            }
            if (!isset($have['country_code'], $have['region'], $have['region_code'])) {
                $present = false;
                break;
            }
        } catch (Throwable $e) {
            $present = false;           // no such table yet
            break;
        }
    }
    return $present;
}

/**
 * Create the reference tables if they are missing and load the ISO lists into
 * them. Safe to run at any time: each row is written only if it is absent and
 * corrected only if the published list has changed, so a second run reports
 * that everything is in place and leaves the tables as they were.
 *
 * @return string[] log lines
 */
function ensure_geo(): array
{
    require_once __DIR__ . '/geo-data.php';

    q("CREATE TABLE IF NOT EXISTS `countries` (
        `code`         CHAR(2) NOT NULL,
        `name`         VARCHAR(120) NOT NULL,
        `region_label` VARCHAR(40)  NOT NULL DEFAULT 'Region',
        PRIMARY KEY (`code`),
        KEY `name` (`name`)
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    q("CREATE TABLE IF NOT EXISTS `regions` (
        `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `country_code` CHAR(2) NOT NULL,
        `code`         VARCHAR(12)  NOT NULL,
        `name`         VARCHAR(160) NOT NULL,
        PRIMARY KEY (`id`),
        UNIQUE KEY `country_region` (`country_code`,`code`),
        KEY `country_name` (`country_code`,`name`),
        CONSTRAINT `fk_region_country` FOREIGN KEY (`country_code`)
          REFERENCES `countries` (`code`) ON DELETE CASCADE
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $before = (int) val('SELECT COUNT(*) FROM countries', [], 0)
            + (int) val('SELECT COUNT(*) FROM regions', [], 0);

    // Written as "insert, or correct what is there", so two visitors arriving
    // at the same moment on a site that has only just been upgraded cannot
    // collide on a duplicate key - and so a later edition of the ISO list
    // corrects a renamed county instead of adding a second one.
    $cStmt = db()->prepare('INSERT INTO countries (code, name, region_label) VALUES (?, ?, ?)
                            ON DUPLICATE KEY UPDATE name=VALUES(name),
                                                    region_label=VALUES(region_label)');
    $rStmt = db()->prepare('INSERT INTO regions (country_code, code, name) VALUES (?, ?, ?)
                            ON DUPLICATE KEY UPDATE name=VALUES(name)');

    // One transaction for nearly five thousand rows: seconds rather than a
    // minute, and the tables are never half loaded.
    $own = !db()->inTransaction();
    if ($own) {
        db()->beginTransaction();
    }
    try {
        foreach (geo_dataset() as [$code, $name, $label, $regions]) {
            $cStmt->execute([$code, $name, $label]);
            foreach ($regions as [$rCode, $rName]) {
                $rStmt->execute([$code, $rCode, $rName]);
            }
        }
        if ($own) {
            db()->commit();
        }
    } catch (Throwable $e) {
        if ($own && db()->inTransaction()) {
            db()->rollBack();
        }
        throw $e;
    }

    $countries = (int) val('SELECT COUNT(*) FROM countries', [], 0);
    $regions   = (int) val('SELECT COUNT(*) FROM regions', [], 0);
    $added     = $countries + $regions - $before;

    $log = [];
    $log[] = $added > 0
        ? "Added $added country and subdivision record(s)."
        : 'The country list was already complete.';
    $log[] = "$countries countries and $regions subdivisions are on file.";

    return $log;
}

/**
 * Add the location columns to a database created before this feature existed.
 * Harmless on a new install, where the columns are already in the schema.
 */
function ensure_place_columns(): array
{
    $wanted = [
        'users'   => ['country_code' => "CHAR(2) DEFAULT NULL AFTER `country`",
                      'region'       => "VARCHAR(160) DEFAULT NULL AFTER `country_code`",
                      'region_code'  => "VARCHAR(12) DEFAULT NULL AFTER `region`"],
        'sellers' => ['country_code' => "CHAR(2) DEFAULT NULL AFTER `country`",
                      'region'       => "VARCHAR(160) DEFAULT NULL AFTER `country_code`",
                      'region_code'  => "VARCHAR(12) DEFAULT NULL AFTER `region`"],
        'orders'  => ['country_code' => "CHAR(2) DEFAULT NULL AFTER `country`",
                      'region'       => "VARCHAR(160) DEFAULT NULL AFTER `country_code`",
                      'region_code'  => "VARCHAR(12) DEFAULT NULL AFTER `region`"],
    ];

    $added = 0;
    foreach ($wanted as $table => $cols) {
        $have = [];
        foreach (all("SHOW COLUMNS FROM `$table`") as $c) {
            $have[$c['Field']] = true;
        }
        foreach ($cols as $name => $spec) {
            if (!isset($have[$name])) {
                q("ALTER TABLE `$table` ADD COLUMN `$name` $spec");
                $added++;
            }
        }
    }

    return [$added
        ? "$added location column(s) added."
        : 'The location columns were already in place.'];
}
