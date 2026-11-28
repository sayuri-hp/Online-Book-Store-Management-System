<?php
declare(strict_types=1);

if (!headers_sent()) {
    header('Content-Type: application/json; charset=utf-8');
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET');
}

$action = trim((string)($_GET['action'] ?? 'provinces'));
$provinceCode = trim((string)($_GET['province_code'] ?? $_GET['province'] ?? ''));
$cityCode = trim((string)($_GET['city_code'] ?? $_GET['city'] ?? ''));

// Local cache directory (uses /tmp on serverless environments)
$isServerless = !empty($_ENV['VERCEL']) || !empty($_SERVER['VERCEL']) || getenv('VERCEL') || !empty($_ENV['AWS_LAMBDA_FUNCTION_NAME']);
$cacheDir = $isServerless ? (sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'psgc_cache') : (dirname(__DIR__) . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'psgc_cache');
if (!is_dir($cacheDir)) {
    @mkdir($cacheDir, 0777, true);
}

// Helper to fetch from external API with timeout and cache
function fetch_psgc_url(string $url, string $cacheKey, string $cacheDir): ?array
{
    $cacheFile = $cacheDir . DIRECTORY_SEPARATOR . $cacheKey . '.json';
    if (file_exists($cacheFile) && (time() - filemtime($cacheFile) < 86400 * 7)) {
        $content = @file_get_contents($cacheFile);
        if ($content !== false) {
            $data = json_decode($content, true);
            if (is_array($data) && !empty($data)) {
                return $data;
            }
        }
    }

    $response = null;
    if (extension_loaded('curl')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 4,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_USERAGENT => 'OnlineBookstore-PSGC/1.0',
        ]);
        $response = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($code !== 200) {
            $response = null;
        }
    } else {
        $opts = [
            'http' => [
                'method' => 'GET',
                'timeout' => 4,
                'header' => "User-Agent: OnlineBookstore-PSGC/1.0\r\n",
            ],
        ];
        $response = @file_get_contents($url, false, stream_context_create($opts));
    }

    if (is_string($response)) {
        $parsed = json_decode($response, true);
        if (is_array($parsed) && !empty($parsed)) {
            @file_put_contents($cacheFile, $response);
            return $parsed;
        }
    }

    return null;
}

// -----------------------------------------------------------------------------
// COMPREHENSIVE EMBEDDED PSGC DATASET (All 82 Provinces + NCR + Cities/Municipalities)
// -----------------------------------------------------------------------------
require_once __DIR__ . '/psgc_dataset.php';

// ACTION 1: GET ALL PROVINCES (Including Metro Manila / NCR)
if ($action === 'provinces') {
    // Try external PSA / PSGC API first if online
    $external = fetch_psgc_url('https://psgc.gitlab.io/api/provinces/', 'provinces_all', $cacheDir);
    if ($external && is_array($external)) {
        $list = [];
        // Add Metro Manila (NCR) at top or alphabetically
        $list[] = ['code' => '130000000', 'name' => 'Metro Manila (NCR)', 'region' => 'National Capital Region'];
        foreach ($external as $p) {
            $list[] = [
                'code' => (string)($p['code'] ?? ''),
                'name' => (string)($p['name'] ?? ''),
                'region' => (string)($p['regionCode'] ?? ''),
            ];
        }
        usort($list, fn($a, $b) => strcmp($a['name'], $b['name']));
        echo json_encode(['ok' => true, 'source' => 'api', 'data' => $list]);
        exit;
    }

    // Fallback to comprehensive local PSGC provinces list
    $provinces = get_psgc_provinces();
    echo json_encode(['ok' => true, 'source' => 'local', 'data' => $provinces]);
    exit;
}

// ACTION 2: GET CITIES / MUNICIPALITIES FOR A PROVINCE
if ($action === 'cities') {
    if ($provinceCode === '') {
        echo json_encode(['ok' => false, 'error' => 'province_code is required.']);
        exit;
    }

    // Try external API if online
    $cleanCode = preg_replace('/[^0-9A-Za-z]+/', '', $provinceCode);
    $apiUrl = (str_starts_with($cleanCode, '130') || strtolower($cleanCode) === 'ncr' || str_contains(strtolower($provinceCode), 'manila'))
        ? 'https://psgc.gitlab.io/api/regions/130000000/cities-municipalities/'
        : "https://psgc.gitlab.io/api/provinces/{$cleanCode}/cities-municipalities/";

    $external = fetch_psgc_url($apiUrl, 'cities_' . $cleanCode, $cacheDir);
    if ($external && is_array($external)) {
        $cities = [];
        foreach ($external as $c) {
            $cities[] = [
                'code' => (string)($c['code'] ?? ''),
                'name' => (string)($c['name'] ?? ''),
                'province_code' => $cleanCode,
            ];
        }
        usort($cities, fn($a, $b) => strcmp($a['name'], $b['name']));
        echo json_encode(['ok' => true, 'source' => 'api', 'data' => $cities]);
        exit;
    }

    // Fallback to comprehensive local PSGC cities dataset
    $cities = get_psgc_cities_for_province($provinceCode);
    echo json_encode(['ok' => true, 'source' => 'local', 'data' => $cities]);
    exit;
}

// ACTION 3: GET BARANGAYS FOR A CITY / MUNICIPALITY
if ($action === 'barangays') {
    if ($cityCode === '') {
        echo json_encode(['ok' => false, 'error' => 'city_code is required.']);
        exit;
    }

    $cleanCityCode = preg_replace('/[^0-9A-Za-z]+/', '', $cityCode);
    $apiUrl = "https://psgc.gitlab.io/api/cities-municipalities/{$cleanCityCode}/barangays/";

    $external = fetch_psgc_url($apiUrl, 'brgys_' . $cleanCityCode, $cacheDir);
    if ($external && is_array($external)) {
        $brgys = [];
        foreach ($external as $b) {
            $brgys[] = [
                'code' => (string)($b['code'] ?? ''),
                'name' => (string)($b['name'] ?? ''),
                'city_code' => $cleanCityCode,
            ];
        }
        usort($brgys, fn($a, $b) => strcmp($a['name'], $b['name']));
        echo json_encode(['ok' => true, 'source' => 'api', 'data' => $brgys]);
        exit;
    }

    // Fallback to comprehensive local barangays dataset
    $brgys = get_psgc_barangays_for_city($cityCode);
    echo json_encode(['ok' => true, 'source' => 'local', 'data' => $brgys]);
    exit;
}

echo json_encode(['ok' => false, 'error' => 'Invalid action. Supported: provinces, cities, barangays.']);
