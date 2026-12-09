<?php
/**
 * The subdivisions of one country, for the cascading country/county selects.
 *
 * GET country=LR  ->  { ok, label, regions: [ { code, name }, ... ] }
 *
 * Read-only reference data, so it is a GET with no token and it may be
 * cached by the browser for the day.
 */

require_once __DIR__ . '/../includes/geo.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: public, max-age=86400');

$code = strtoupper(trim((string) input('country')));
$c    = country($code);

if (!$c) {
    http_response_code(404);
    exit(json_encode(['ok' => false, 'label' => 'Region', 'regions' => []]));
}

echo json_encode([
    'ok'      => true,
    'country' => $c['code'],
    'label'   => $c['region_label'],
    'regions' => regions_of($c['code']),
], JSON_UNESCAPED_UNICODE);
