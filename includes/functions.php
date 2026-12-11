<?php
/**
 * Shared helpers: escaping, URLs, settings, uploads, flash messages, formatting.
 */

require_once __DIR__ . '/db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

/* ------------------------------------------- PHP 7.4 compatibility shims */

if (!function_exists('str_contains')) {
    function str_contains(string $haystack, string $needle): bool
    {
        return $needle === '' || strpos($haystack, $needle) !== false;
    }
}
if (!function_exists('str_starts_with')) {
    function str_starts_with(string $haystack, string $needle): bool
    {
        return strncmp($haystack, $needle, strlen($needle)) === 0;
    }
}
if (!function_exists('str_ends_with')) {
    function str_ends_with(string $haystack, string $needle): bool
    {
        return $needle === '' || substr($haystack, -strlen($needle)) === $needle;
    }
}

/* ------------------------------------------------------------------ output */

/** Escape for HTML output. Use on every piece of dynamic text. */
function e($v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Split a search box entry into the words worth matching on: punctuation gone,
 * duplicates gone, single letters gone, and no more than six terms so a pasted
 * paragraph cannot build a huge query.
 */
function search_words(?string $q, int $max = 6): array
{
    $q = trim(preg_replace('/\s+/u', ' ', (string) $q));
    if ($q === '') {
        return [];
    }

    $words = [];
    foreach (preg_split('/[^\p{L}\p{N}]+/u', $q, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $w) {
        $w = mb_strtolower($w);
        if (mb_strlen($w) < 2 && !ctype_digit($w)) {
            continue;                       // drop stray single letters
        }
        $words[$w] = true;
        if (count($words) >= $max) {
            break;
        }
    }
    return array_keys($words);
}

/**
 * Join items the way a person writes them: "a", "a and b", "a, b and c".
 */
function sentence_list(array $items, string $final = 'and'): string
{
    $items = array_values(array_filter(array_map('strval', $items), 'strlen'));
    $n     = count($items);

    if ($n === 0) {
        return '';
    }
    if ($n === 1) {
        return $items[0];
    }
    $last = array_pop($items);
    return implode(', ', $items) . ' ' . $final . ' ' . $last;
}

/** Shorten text to a word boundary. */
function excerpt(?string $text, int $len = 120): string
{
    $text = trim(strip_tags((string) $text));
    if (mb_strlen($text) <= $len) {
        return $text;
    }
    return rtrim(mb_substr($text, 0, $len), " \t\n,.;:-") . '…';
}

/* -------------------------------------------------------------------- urls */

/** Public base URL of the installation, without a trailing slash. */
function base_url(): string
{
    static $base = null;
    if ($base !== null) {
        return $base;
    }

    if (BASE_URL !== '') {
        return $base = rtrim(BASE_URL, '/');
    }

    $https  = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
           || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'
           || (int) ($_SERVER['SERVER_PORT'] ?? 80) === 443;
    $scheme = $https ? 'https' : 'http';
    $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';

    // Directory that holds the public files, derived from this file's location.
    $root = str_replace('\\', '/', realpath(__DIR__ . '/..'));
    $doc  = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? ''));
    $path = ($doc && strpos($root, $doc) === 0) ? substr($root, strlen($doc)) : '';

    return $base = $scheme . '://' . $host . rtrim($path, '/');
}

/** Build an absolute URL to a path inside the project. */
function url(string $path = ''): string
{
    return base_url() . '/' . ltrim($path, '/');
}

/** URL of a file in assets/. */
function asset(string $path): string
{
    return url('assets/' . ltrim($path, '/'));
}

/**
 * Full address of the page being viewed.
 *
 * With $clean, campaign tags are dropped so the same page shared from a
 * newsletter and from a search result reports one canonical address rather
 * than several, which search engines would otherwise treat as duplicates.
 */
function current_url(bool $clean = false): string
{
    // base_url() may carry a subfolder, and REQUEST_URI carries it too, so
    // take only the scheme and host from it.
    $parts  = parse_url(base_url());
    $origin = ($parts['scheme'] ?? 'http') . '://' . ($parts['host'] ?? 'localhost')
            . (isset($parts['port']) ? ':' . $parts['port'] : '');

    $uri   = $_SERVER['REQUEST_URI'] ?? '/';
    $path  = (string) parse_url($uri, PHP_URL_PATH);
    $query = (string) parse_url($uri, PHP_URL_QUERY);

    if ($clean && $query !== '') {
        parse_str($query, $params);
        foreach (array_keys($params) as $key) {
            if (preg_match('/^(utm_|fbclid|gclid|msclkid|mc_[ce]id)/i', (string) $key)) {
                unset($params[$key]);
            }
        }
        $query = http_build_query($params);
    }

    return $origin . $path . ($query !== '' ? '?' . $query : '');
}

/** Product / shop image URL with a fallback placeholder. */
/**
 * URL of an uploaded picture. Pass $variant='thumb' in listings and grids: the
 * small copy is served when it exists, and the full image when it does not
 * (older uploads, or a server without GD).
 */
function upload_url(?string $file, string $folder = 'products', string $variant = 'full'): string
{
    if ($file) {
        $base = rtrim(UPLOAD_DIR, '/') . '/' . $folder;

        if ($variant === 'thumb' && is_file($base . '/thumb/' . $file)) {
            return asset('uploads/' . $folder . '/thumb/' . rawurlencode($file));
        }
        if (is_file($base . '/' . $file)) {
            return asset('uploads/' . $folder . '/' . rawurlencode($file));
        }
    }
    return asset('img/placeholder.svg');
}

/** Shorthand for the grid-sized copy. */
function thumb_url(?string $file, string $folder = 'products'): string
{
    return upload_url($file, $folder, 'thumb');
}

/** Redirect and stop. */
function redirect(string $path): void
{
    $to = preg_match('~^https?://~i', $path) ? $path : url($path);
    header('Location: ' . $to);
    exit;
}

/** True when the current request is a POST. */
function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

/** Trimmed request input. */
function input(string $key, $default = '')
{
    $v = $_POST[$key] ?? $_GET[$key] ?? $default;
    return is_string($v) ? trim($v) : $v;
}

/** Marks the current nav item. */
function nav_active(string $file): string
{
    return basename($_SERVER['SCRIPT_NAME'] ?? '') === $file ? ' active' : '';
}

/* --------------------------------------------------------------- formatting */

function money($amount): string
{
    return CURRENCY_SYMBOL . number_format((float) $amount, 2);
}

function date_nice($ts): string
{
    return $ts ? date('j M Y', strtotime($ts)) : '—';
}

function datetime_nice($ts): string
{
    return $ts ? date('j M Y, g:ia', strtotime($ts)) : '—';
}

/** "3 hours ago" style relative time. */
function time_ago($ts): string
{
    if (!$ts) {
        return '—';
    }
    $diff = time() - strtotime($ts);
    if ($diff < 60)     return 'just now';
    if ($diff < 3600)   return floor($diff / 60) . 'm ago';
    if ($diff < 86400)  return floor($diff / 3600) . 'h ago';
    if ($diff < 604800) return floor($diff / 86400) . 'd ago';
    return date_nice($ts);
}

/** URL-safe slug. */
function slugify(string $text): string
{
    $text = preg_replace('~[^\pL\d]+~u', '-', $text);
    $text = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text) ?: $text;
    $text = strtolower(trim(preg_replace('~[^-\w]+~', '', $text), '-'));
    return $text !== '' ? $text : 'item';
}

/** Slug that is unique within a table. */
function unique_slug(string $table, string $text, ?int $ignoreId = null): string
{
    $base = slugify($text);
    $slug = $base;
    $i    = 2;
    while (true) {
        $sql    = "SELECT id FROM `$table` WHERE slug=?";
        $params = [$slug];
        if ($ignoreId) {
            $sql .= ' AND id<>?';
            $params[] = $ignoreId;
        }
        if (!one($sql, $params)) {
            return $slug;
        }
        $slug = $base . '-' . $i++;
    }
}

/* -------------------------------------------------------------------- csrf */

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

/** Hidden input to drop inside every POST form. */
function csrf_field(): string
{
    return '<input type="hidden" name="_token" value="' . e(csrf_token()) . '">';
}

/** Verify the token, or stop the request. */
function csrf_check(): void
{
    $sent = $_POST['_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!$sent || !hash_equals($_SESSION['csrf'] ?? '', $sent)) {
        http_response_code(419);
        exit('Your session expired. Please go back, reload the page and try again.');
    }
}

/* ------------------------------------------------------------------- flash */

function flash(string $msg, string $type = 'success'): void
{
    $_SESSION['flash'][] = ['msg' => $msg, 'type' => $type];
}

function flash_render(): string
{
    if (empty($_SESSION['flash'])) {
        return '';
    }
    $out = '';
    foreach ($_SESSION['flash'] as $f) {
        $icon = $f['type'] === 'success' ? 'check-circle'
              : ($f['type'] === 'error' ? 'exclamation-circle' : 'info-circle');
        $out .= '<div class="alert alert-' . e($f['type']) . '">'
              . '<i class="fa fa-' . $icon . '"></i><span>' . e($f['msg']) . '</span>'
              . '<button type="button" class="alert-x" aria-label="Dismiss">&times;</button></div>';
    }
    unset($_SESSION['flash']);
    return $out;
}

/* ---------------------------------------------------------------- settings */

/**
 * Read a row from the settings table (cached per request).
 *
 * $reload empties the cache; setting_forget() is the readable way to ask.
 */
function setting(string $key, $default = null, bool $reload = false)
{
    static $cache = null;
    if ($reload) {
        $cache = null;
        if ($key === '') {
            return null;
        }
    }
    if ($cache === null) {
        $cache = [];
        try {
            foreach (all('SELECT `skey`,`svalue` FROM settings') as $r) {
                $cache[$r['skey']] = $r['svalue'];
            }
        } catch (Throwable $e) {
            $cache = [];
        }
    }
    return array_key_exists($key, $cache) && $cache[$key] !== '' ? $cache[$key] : $default;
}

function setting_set(string $key, $value): void
{
    q('INSERT INTO settings (`skey`,`svalue`) VALUES (?,?)
       ON DUPLICATE KEY UPDATE `svalue`=VALUES(`svalue`)', [$key, (string) $value]);
    setting_forget();
}

/**
 * Drop the per-request settings cache.
 *
 * setting() caches on first read, so without this a page that saves a setting
 * and then renders it shows the old value until the next request.
 */
function setting_forget(): void
{
    setting('', null, true);
}

/* --------------------------------------------------------- address and map */

/**
 * The office address, as the separate lines it is meant to be read in.
 *
 * One setting holds the whole thing, one line per line, so there is a single
 * place to correct it. Everything else here is a rendering of these lines:
 * never hard-code the address anywhere, or it goes stale the first time the
 * company moves.
 */
function address_lines(): array
{
    $raw = (string) setting('address', '');
    $out = [];
    foreach (preg_split('/\r\n|\r|\n/', $raw) as $line) {
        $line = trim($line);
        if ($line !== '') {
            $out[] = $line;
        }
    }
    return $out;
}

/** The address on one line, for a top bar, a footer list or an email. */
function address_inline(string $glue = ', '): string
{
    return implode($glue, address_lines());
}

/** The address over several lines, already escaped. For a contact card. */
function address_html(): string
{
    return implode('<br>', array_map('e', address_lines()));
}

/**
 * The short form, for somewhere with no room: the street and the city, without
 * the landmark line in between. With two lines or fewer it is the whole thing.
 */
function address_short(): string
{
    $l = address_lines();
    return count($l) > 2 ? $l[0] . ', ' . end($l) : implode(', ', $l);
}

/**
 * The address broken into the parts schema.org wants.
 *
 * The last line is read as "City, Country" - the way an address is written
 * everywhere - and the lines above it are the street. The country comes back
 * as its ISO 3166-1 alpha-2 code when we recognise the name, because that is
 * what addressCountry is specified to take.
 */
function address_parts(): array
{
    $lines = address_lines();
    $tail  = array_pop($lines);
    $bits  = array_filter(array_map('trim', explode(',', (string) $tail)), 'strlen');
    $bits  = array_values($bits);

    $country = count($bits) > 1 ? array_pop($bits) : '';
    $city    = implode(', ', $bits);

    $code = '';
    if ($country !== '') {
        try {
            $code = (string) val('SELECT code FROM countries WHERE name = ?', [$country], '');
        } catch (Throwable $e) {
            $code = '';                 // the geo tables may not be loaded yet
        }
    }

    return [
        'street'       => implode(', ', $lines),
        'city'         => $city,
        'country'      => $country,
        'country_code' => $code !== '' ? $code : $country,
    ];
}

/** What Google Maps should look up. The address unless a pin is set. */
function map_query(): string
{
    $q = trim((string) setting('map_query', ''));
    return $q !== '' ? $q : address_inline();
}

/**
 * The exact pin, if somebody has set one, as "lat,lng".
 *
 * Geocoding an address lands in the right street; coordinates land on the
 * door. Both fields have to be present and in range to count, so a half-filled
 * form falls back to the address rather than dropping a pin in the sea.
 */
function map_point(): ?string
{
    $lat = trim((string) setting('map_lat', ''));
    $lng = trim((string) setting('map_lng', ''));
    if ($lat === '' || $lng === '' || !is_numeric($lat) || !is_numeric($lng)) {
        return null;
    }
    $lat = (float) $lat;
    $lng = (float) $lng;
    if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
        return null;
    }
    return rtrim(rtrim(number_format($lat, 6, '.', ''), '0'), '.')
         . ',' . rtrim(rtrim(number_format($lng, 6, '.', ''), '0'), '.');
}

/** Zoom level for the embed, kept inside what Google accepts. */
function map_zoom(): int
{
    return max(1, min(21, (int) setting('map_zoom', '16')));
}

/**
 * Source for the map iframe.
 *
 * This is the keyless embed, so there is no API key to buy, register a domain
 * for or have expire quietly two years from now. It is the one Google has
 * served for this purpose for years and it needs no billing account, which
 * matters on shared hosting.
 */
function map_embed_url(): string
{
    $point = map_point();
    return 'https://maps.google.com/maps?q=' . rawurlencode($point ?: map_query())
         . '&z=' . map_zoom() . '&hl=en&output=embed';
}

/** "Open in Google Maps" - the full site, for someone who wants to look around. */
function map_link_url(): string
{
    return 'https://www.google.com/maps/search/?api=1&query='
         . rawurlencode(map_point() ?: map_query());
}

/** "Get directions" - straight into turn-by-turn from wherever they are. */
function map_directions_url(): string
{
    return 'https://www.google.com/maps/dir/?api=1&destination='
         . rawurlencode(map_point() ?: map_query());
}

/** Is there a map to show at all? */
function map_enabled(): bool
{
    return setting('map_enabled', '1') === '1' && map_query() !== '';
}

/* ----------------------------------------------------------------- uploads */

/**
 * Validate and store one uploaded image.
 * Returns the stored filename, or null with $error filled in.
 */
function save_image(array $file, string $folder = 'products', ?string &$error = null): ?string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        $error = 'No file was selected.';
        return null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $error = 'The upload did not finish. The file may be larger than the server allows.';
        return null;
    }
    if ($file['size'] > MAX_UPLOAD_BYTES) {
        $error = 'That image is larger than ' . round(MAX_UPLOAD_BYTES / 1048576, 1) . ' MB.';
        return null;
    }

    $info = @getimagesize($file['tmp_name']);
    if (!$info) {
        $error = 'That file is not a readable image.';
        return null;
    }

    $map = [
        IMAGETYPE_JPEG => 'jpg',
        IMAGETYPE_PNG  => 'png',
        IMAGETYPE_GIF  => 'gif',
        IMAGETYPE_WEBP => 'webp',
    ];
    if (!isset($map[$info[2]])) {
        $error = 'Please upload a JPG, PNG, WebP or GIF image.';
        return null;
    }

    $dir = rtrim(UPLOAD_DIR, '/') . '/' . $folder;
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        $error = 'The upload folder is not writable.';
        return null;
    }

    $name = date('Ymd') . '-' . bin2hex(random_bytes(6)) . '.' . $map[$info[2]];
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) {
        $error = 'The image could not be saved.';
        return null;
    }

    @chmod($dir . '/' . $name, 0644);

    // Shrink the stored copy and cut a thumbnail for the grids. If the server
    // has no GD the original is kept as-is, which still works.
    resize_in_place($dir . '/' . $name, IMAGE_MAX_PX);
    make_thumbnail($dir . '/' . $name, $folder, $name);

    return $name;
}

/* ------------------------------------------------------------ image resizing */

/** Read an image file into a GD handle, or null if it cannot be handled. */
function image_open(string $path): ?array
{
    if (!function_exists('imagecreatetruecolor')) {
        return null;
    }
    $info = @getimagesize($path);
    if (!$info) {
        return null;
    }

    switch ($info[2]) {
        case IMAGETYPE_JPEG:
            $im = @imagecreatefromjpeg($path);
            break;
        case IMAGETYPE_PNG:
            $im = @imagecreatefrompng($path);
            break;
        case IMAGETYPE_GIF:
            $im = @imagecreatefromgif($path);
            break;
        case IMAGETYPE_WEBP:
            $im = function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : null;
            break;
        default:
            $im = null;
    }

    return $im ? ['im' => $im, 'type' => $info[2], 'w' => $info[0], 'h' => $info[1]] : null;
}

/** Write a GD handle back out in the given type. */
function image_save($im, int $type, string $path): bool
{
    switch ($type) {
        case IMAGETYPE_JPEG:
            return @imagejpeg($im, $path, IMAGE_QUALITY);
        case IMAGETYPE_PNG:
            return @imagepng($im, $path, 6);
        case IMAGETYPE_GIF:
            return @imagegif($im, $path);
        case IMAGETYPE_WEBP:
            return function_exists('imagewebp') ? @imagewebp($im, $path, IMAGE_QUALITY) : false;
    }
    return false;
}

/**
 * Scale an image down to fit `$max` on its longest edge, overwriting the file.
 * Images already small enough are left alone. Re-encoding also drops the EXIF
 * block, so a seller's phone does not publish where the photo was taken.
 */
function resize_in_place(string $path, int $max): bool
{
    $src = image_open($path);
    if (!$src) {
        return false;
    }

    $longest = max($src['w'], $src['h']);
    if ($longest <= $max) {
        // Still re-encode a JPEG so the location data goes away.
        if ($src['type'] === IMAGETYPE_JPEG) {
            $ok = image_save($src['im'], $src['type'], $path);
            imagedestroy($src['im']);
            return $ok;
        }
        imagedestroy($src['im']);
        return true;
    }

    $scale = $max / $longest;
    $w     = max(1, (int) round($src['w'] * $scale));
    $h     = max(1, (int) round($src['h'] * $scale));

    $out = scale_to($src, $w, $h);
    $ok  = $out ? image_save($out, $src['type'], $path) : false;

    imagedestroy($src['im']);
    if ($out) {
        imagedestroy($out);
    }
    if ($ok) {
        @chmod($path, 0644);
    }
    return $ok;
}

/** Resample a source handle into a new handle of the given size. */
function scale_to(array $src, int $w, int $h)
{
    $out = @imagecreatetruecolor($w, $h);
    if (!$out) {
        return null;
    }

    // Keep PNG and GIF transparency instead of turning it black.
    if (in_array($src['type'], [IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP], true)) {
        imagealphablending($out, false);
        imagesavealpha($out, true);
        $clear = imagecolorallocatealpha($out, 0, 0, 0, 127);
        imagefilledrectangle($out, 0, 0, $w, $h, $clear);
    }

    imagecopyresampled($out, $src['im'], 0, 0, 0, 0, $w, $h, $src['w'], $src['h']);
    return $out;
}

/**
 * Write a thumbnail beside the original, under `<folder>/thumb/<same name>`.
 * Returns false when there is no GD; the full image is then used instead.
 */
function make_thumbnail(string $path, string $folder, string $name): bool
{
    $src = image_open($path);
    if (!$src) {
        return false;
    }

    $dir = rtrim(UPLOAD_DIR, '/') . '/' . $folder . '/thumb';
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        imagedestroy($src['im']);
        return false;
    }

    $longest = max($src['w'], $src['h']);
    $scale   = $longest > IMAGE_THUMB_PX ? IMAGE_THUMB_PX / $longest : 1;
    $w       = max(1, (int) round($src['w'] * $scale));
    $h       = max(1, (int) round($src['h'] * $scale));

    $out = scale_to($src, $w, $h);
    $ok  = $out ? image_save($out, $src['type'], $dir . '/' . $name) : false;

    imagedestroy($src['im']);
    if ($out) {
        imagedestroy($out);
    }
    if ($ok) {
        @chmod($dir . '/' . $name, 0644);
    }
    return $ok;
}

/** Remove a stored upload. */
function delete_upload(?string $file, string $folder = 'products'): void
{
    if (!$file) {
        return;
    }
    $base = rtrim(UPLOAD_DIR, '/') . '/' . $folder;
    foreach ([$base . '/' . basename($file), $base . '/thumb/' . basename($file)] as $path) {
        if (is_file($path)) {
            @unlink($path);
        }
    }
}

/** Turn PHP's $_FILES multi-upload array into one array per file. */
function files_list(string $field): array
{
    if (empty($_FILES[$field]['name'])) {
        return [];
    }
    $out = [];
    $f   = $_FILES[$field];
    if (!is_array($f['name'])) {
        return [$f];
    }
    foreach (array_keys($f['name']) as $i) {
        if (($f['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $out[] = [
            'name'     => $f['name'][$i],
            'type'     => $f['type'][$i],
            'tmp_name' => $f['tmp_name'][$i],
            'error'    => $f['error'][$i],
            'size'     => $f['size'][$i],
        ];
    }
    return $out;
}

/* ------------------------------------------------------------------- mail */

/** Best-effort mail. Returns false silently when the host blocks mail(). */
function send_mail(string $to, string $subject, string $htmlBody): bool
{
    $headers = [
        'MIME-Version: 1.0',
        'Content-Type: text/html; charset=UTF-8',
        'From: ' . MAIL_FROM_NAME . ' <' . MAIL_FROM . '>',
        'Reply-To: ' . MAIL_FROM,
    ];

    $html = '<div style="font-family:Roboto,Arial,sans-serif;font-size:15px;color:#333;'
          . 'max-width:600px;margin:auto">'
          . '<div style="background:#09a223;padding:18px 24px;color:#fff;font-weight:700;'
          . 'font-size:18px">' . e(SITE_SHORT) . ' Marketplace</div>'
          . '<div style="padding:24px;border:1px solid #e6e6e6;border-top:0">' . $htmlBody . '</div>'
          . '<div style="padding:14px 24px;color:#888;font-size:12px">'
          . e(SITE_NAME) . ' &middot; ' . e(address_inline()) . '</div></div>';

    try {
        return @mail($to, $subject, $html, implode("\r\n", $headers));
    } catch (Throwable $e) {
        return false;
    }
}

/* ---------------------------------------------------------------- numbers */

function order_number(): string
{
    return 'CIGA-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
}

/** Paginate: returns [limit, offset, pages]. */
function paginate(int $total, int $perPage, int $page): array
{
    $pages = max(1, (int) ceil($total / $perPage));
    $page  = max(1, min($page, $pages));
    return [$perPage, ($page - 1) * $perPage, $pages, $page];
}

/** Render pagination links preserving the current query string. */
function pagination_links(int $pages, int $current, array $extra = []): string
{
    if ($pages < 2) {
        return '';
    }
    $qs = array_merge($_GET, $extra);
    $out = '<nav class="pagination">';
    $mk = function (int $p, string $label, bool $disabled = false, bool $active = false) use ($qs) {
        $qs['page'] = $p;
        if ($disabled) {
            return '<span class="page-link disabled">' . $label . '</span>';
        }
        return '<a class="page-link' . ($active ? ' active' : '') . '" href="?'
             . e(http_build_query($qs)) . '">' . $label . '</a>';
    };
    $out .= $mk(max(1, $current - 1), '&laquo;', $current <= 1);
    $start = max(1, $current - 2);
    $end   = min($pages, $start + 4);
    $start = max(1, $end - 4);
    if ($start > 1) {
        $out .= $mk(1, '1') . '<span class="page-dots">…</span>';
    }
    for ($p = $start; $p <= $end; $p++) {
        $out .= $mk($p, (string) $p, false, $p === $current);
    }
    if ($end < $pages) {
        $out .= '<span class="page-dots">…</span>' . $mk($pages, (string) $pages);
    }
    $out .= $mk(min($pages, $current + 1), '&raquo;', $current >= $pages);
    return $out . '</nav>';
}

/* ------------------------------------------------------------------- misc */

function client_ip(): string
{
    return substr($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0', 0, 45);
}

/** Write an audit line. Used by the admin and seller dashboards. */
function log_activity(string $action, string $detail = '', ?int $userId = null): void
{
    try {
        insert('activity_log', [
            'user_id'    => $userId
                ?? (function_exists('current_user') ? (current_user()['id'] ?? null) : null),
            'action'     => $action,
            'detail'     => mb_substr($detail, 0, 500),
            'ip'         => client_ip(),
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    } catch (Throwable $e) {
        // logging must never break a request
    }
}

/** Status pill markup used across the dashboards. */
function status_badge(string $status): string
{
    $map = [
        'pending'   => 'warn',  'approved'  => 'ok',    'rejected'  => 'bad',
        'disabled'  => 'muted', 'suspended' => 'bad',   'active'    => 'ok',
        'hidden'    => 'muted',
        'paid'      => 'ok',    'unpaid'    => 'warn',  'refunded'  => 'muted',
        'processing'=> 'info',  'shipped'   => 'info',  'delivered' => 'ok',
        'cancelled' => 'bad',   'new'       => 'info',  'replied'   => 'ok',
        'closed'    => 'muted', 'failed'    => 'bad',
    ];
    $cls = $map[$status] ?? 'muted';
    return '<span class="badge badge-' . $cls . '">' . e(ucfirst($status)) . '</span>';
}

/** Render a password input with a show/hide visibility toggle button. */
function password_input(string $id, string $name, array $attrs = []): string
{
    $attrStr = '';
    foreach ($attrs as $k => $val) {
        if ($val === true) {
            $attrStr .= ' ' . e($k);
        } elseif ($val !== false && $val !== null) {
            $attrStr .= ' ' . e($k) . '="' . e((string) $val) . '"';
        }
    }

    $html = '<div class="pw-wrap">'
          . '<input id="' . e($id) . '" name="' . e($name) . '" type="password"' . $attrStr . '>'
          . '<button class="pw-toggle" type="button" aria-label="Show password" aria-pressed="false">'
          . '<i class="fa fa-eye" aria-hidden="true"></i>'
          . '</button>'
          . '</div>';

    if (!empty($attrs['data-match'])) {
        $html .= '<div class="pw-match" data-match-for="' . e($id) . '" aria-live="polite"></div>';
    }
    return $html;
}

/** Configured social profile links ready for header, footer and SEO metadata. */
function social_links(): array
{
    // Font Awesome 4.7 has no TikTok glyph, so render it as a matching 1em SVG.
    $tiktokSvg = '<svg viewBox="0 0 24 24" width="1em" height="1em" fill="currentColor"'
               . ' aria-hidden="true" style="display:inline-block;vertical-align:-0.125em">'
               . '<path d="M19.59 6.69a4.83 4.83 0 0 1-3.77-4.25V2h-3.45v13.67a2.89 2.89 0 0 1-5.2'
               . ' 1.74 2.89 2.89 0 0 1 2.31-4.64 2.93 2.93 0 0 1 .88.13V9.4a6.84 6.84 0 0 0-1-.05A6.33'
               . ' 6.33 0 0 0 5 20.1a6.34 6.34 0 0 0 10.86-4.43v-7a8.16 8.16 0 0 0 4.77 1.52v-3.4a4.85'
               . ' 4.85 0 0 1-1-.1z"/></svg>';

    $platforms = [
        'facebook'  => ['Facebook',    '<i class="fa fa-facebook" aria-hidden="true"></i>'],
        'twitter'   => ['X / Twitter', '<i class="fa fa-twitter" aria-hidden="true"></i>'],
        'linkedin'  => ['LinkedIn',    '<i class="fa fa-linkedin" aria-hidden="true"></i>'],
        'instagram' => ['Instagram',   '<i class="fa fa-instagram" aria-hidden="true"></i>'],
        'tiktok'    => ['TikTok',      $tiktokSvg],
    ];

    $out = [];
    foreach ($platforms as $key => [$label, $icon]) {
        if ($url = setting($key)) {
            $out[] = ['key' => $key, 'label' => $label, 'url' => $url, 'icon' => $icon];
        }
    }
    return $out;
}
