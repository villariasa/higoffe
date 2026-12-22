<?php
// Same-origin geocoding proxy for /cafes/profile.php using OpenStreetMap Nominatim.
// Keeps Nominatim requests server-side so CSP (`connect-src 'self'`) is respected
// and a valid User-Agent header is sent per Nominatim's usage policy.
require_once __DIR__ . '/../includes/auth_check.php';
require_role('seller');

header('Content-Type: application/json');
header('Cache-Control: no-store');

function nominatimFetch(string $url): ?array {
    $ctx = stream_context_create([
        'http' => [
            'method'  => 'GET',
            'header'  => "User-Agent: Higoffe/1.0 (https://higoffe-bwy1.onrender.com)\r\nAccept: application/json\r\n",
            'timeout' => 8,
        ],
    ]);
    $raw = @file_get_contents($url, false, $ctx);
    if ($raw === false) {
        return null;
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : null;
}

$q = trim((string) ($_GET['q'] ?? ''));
if ($q !== '') {
    if (mb_strlen($q) < 2) {
        echo json_encode(['ok' => true, 'results' => []]);
        exit;
    }
    $url = 'https://nominatim.openstreetmap.org/search?format=jsonv2&addressdetails=1&limit=6&countrycodes=ph&q=' . urlencode($q);
    $rows = nominatimFetch($url);
    if ($rows === null) {
        http_response_code(502);
        echo json_encode(['ok' => false, 'error' => 'Location service unavailable.', 'results' => []]);
        exit;
    }
    $results = array_map(fn($r) => [
        'place_id'     => (string) ($r['place_id'] ?? ''),
        'display_name' => (string) ($r['display_name'] ?? ''),
        'name'         => (string) ($r['name'] ?? ''),
        'lat'          => (float) ($r['lat'] ?? 0),
        'lng'          => (float) ($r['lon'] ?? 0),
    ], $rows);
    echo json_encode(['ok' => true, 'results' => $results]);
    exit;
}

$lat = $_GET['lat'] ?? null;
$lng = $_GET['lng'] ?? null;
if (is_numeric($lat) && is_numeric($lng)) {
    $latF = (float) $lat;
    $lngF = (float) $lng;
    if ($latF < -90 || $latF > 90 || $lngF < -180 || $lngF > 180) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Invalid coordinates.']);
        exit;
    }
    $url = 'https://nominatim.openstreetmap.org/reverse?format=jsonv2&addressdetails=1&lat=' . urlencode((string) $latF) . '&lon=' . urlencode((string) $lngF);
    $data = nominatimFetch($url);
    if ($data === null || empty($data['display_name'])) {
        echo json_encode(['ok' => false, 'error' => 'Could not refresh street address.']);
        exit;
    }
    echo json_encode([
        'ok'           => true,
        'display_name' => (string) $data['display_name'],
        'place_id'     => (string) ($data['place_id'] ?? ''),
    ]);
    exit;
}

http_response_code(400);
echo json_encode(['ok' => false, 'error' => 'Provide q or lat/lng.']);
