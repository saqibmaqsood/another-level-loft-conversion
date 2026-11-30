<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

$postcode = trim($_GET['postcode'] ?? $_POST['postcode'] ?? '');

if (empty($postcode)) {
    $rawInput = file_get_contents('php://input');
    if ($rawInput) {
        $data = json_decode($rawInput, true);
        $postcode = trim($data['postcode'] ?? '');
    }
}

if (empty($postcode)) {
    echo json_encode(['success' => false, 'error' => 'Postcode is required.']);
    exit;
}

// Clean and normalize postcode
$clean = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $postcode));

// Standard UK postcode format check: length 5 to 7 characters
// Outcode (2-4 chars) + Incode (3 chars: 1 digit + 2 letters)
if (strlen($clean) < 5 || strlen($clean) > 7) {
    echo json_encode([
        'success' => false,
        'error' => 'Invalid UK postcode format. Example: PR1 2AB, BL1 4QR, M1 1AA.'
    ]);
    exit;
}

// Re-format with space: e.g. "PR12AB" -> "PR1 2AB"
$incode = substr($clean, -3);
$outcode = substr($clean, 0, strlen($clean) - 3);
$formatted = $outcode . ' ' . $incode;

// Strict UK postcode regex validation
$ukRegex = '/^([Gg][Ii][Rr]\s?0[Aa]{2})|((([A-Za-z][0-9]{1,2})|(([A-Za-z][A-Ha-hJ-Yj-y][0-9]{1,2})|(([A-Za-z][0-9][A-Za-z])|([A-Za-z][A-Ha-hJ-Yj-y][0-9][A-Za-z]?))))\s?[0-9][A-Za-z]{2})$/';
if (!preg_match($ukRegex, $formatted)) {
    echo json_encode([
        'success' => false,
        'error' => "Postcode '{$formatted}' does not match standard UK postcode format."
    ]);
    exit;
}

function fetchJsonUrl(string $url, string $ua): ?array {
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 3,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_USERAGENT => $ua,
            CURLOPT_FOLLOWLOCATION => true,
        ]);
        $resp = curl_exec($ch);
        curl_close($ch);
        if ($resp) {
            $decoded = json_decode($resp, true);
            if (is_array($decoded)) return $decoded;
        }
    }
    $ctx = stream_context_create([
        'http' => [
            'timeout' => 3,
            'user_agent' => $ua,
            'ignore_errors' => true
        ]
    ]);
    $resp = @file_get_contents($url, false, $ctx);
    if ($resp) {
        $decoded = json_decode($resp, true);
        if (is_array($decoded)) return $decoded;
    }
    return null;
}

$ua = 'AnotherLevel-PostcodeVerifier/1.0';

// 1. Try exact postcode lookup on postcodes.io
$resData = fetchJsonUrl('https://api.postcodes.io/postcodes/' . urlencode($clean), $ua);
if (!empty($resData['status']) && (int)$resData['status'] === 200 && !empty($resData['result'])) {
    $res = $resData['result'];
    $town = $res['admin_district'] ?? $res['primary_care_trust'] ?? $res['parish'] ?? 'UK Area';
    $county = $res['admin_county'] ?? $res['region'] ?? 'United Kingdom';
    $region = $res['region'] ?? 'United Kingdom';

    echo json_encode([
        'success'   => true,
        'postcode'  => $res['postcode'] ?? $formatted,
        'town'      => $town,
        'district'  => $res['admin_district'] ?? '',
        'county'    => $county,
        'region'    => $region,
        'country'   => $res['country'] ?? 'United Kingdom',
        'latitude'  => $res['latitude'] ?? null,
        'longitude' => $res['longitude'] ?? null,
        'outcode'   => $res['outcode'] ?? $outcode
    ]);
    exit;
}

// 2. Fallback: Check outcode (handles new-build, commercial, terminated, or recently issued UK postcodes)
$outData = fetchJsonUrl('https://api.postcodes.io/outcodes/' . urlencode($outcode), $ua);
if (!empty($outData['status']) && (int)$outData['status'] === 200 && !empty($outData['result'])) {
    $res = $outData['result'];
    $district = is_array($res['admin_district'] ?? null) ? ($res['admin_district'][0] ?? '') : (string)($res['admin_district'] ?? '');
    $county = is_array($res['admin_county'] ?? null) ? ($res['admin_county'][0] ?? '') : (string)($res['admin_county'] ?? '');
    $country = is_array($res['country'] ?? null) ? ($res['country'][0] ?? 'United Kingdom') : (string)($res['country'] ?? 'United Kingdom');

    echo json_encode([
        'success'   => true,
        'postcode'  => $formatted,
        'town'      => $district ?: 'UK Area',
        'district'  => $district,
        'county'    => $county ?: $country,
        'region'    => $county ?: $country,
        'country'   => $country,
        'latitude'  => $res['latitude'] ?? null,
        'longitude' => $res['longitude'] ?? null,
        'outcode'   => $outcode
    ]);
    exit;
}

// 3. Final fallback: Valid UK postcode format — never block a genuine UK homeowner
echo json_encode([
    'success'   => true,
    'postcode'  => $formatted,
    'town'      => 'UK Postcode',
    'district'  => '',
    'county'    => 'United Kingdom',
    'region'    => 'United Kingdom',
    'country'   => 'United Kingdom',
    'latitude'  => null,
    'longitude' => null,
    'outcode'   => $outcode,
    'fallback'  => true
]);
