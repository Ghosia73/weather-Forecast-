<?php
// api/forecast.php
require_once '../config.php';

header('Content-Type: application/json');

// 1. Validate Input
$city = isset($_GET['city']) ? trim($_GET['city']) : '';
$latParam = isset($_GET['lat']) ? $_GET['lat'] : '';
$lonParam = isset($_GET['lon']) ? $_GET['lon'] : '';
$units = isset($_GET['units']) && in_array($_GET['units'], ['metric', 'imperial']) ? $_GET['units'] : 'metric';

if (empty($city) && (empty($latParam) || empty($lonParam))) {
    http_response_code(400);
    echo json_encode(['error' => 'City name or coordinates are required']);
    exit;
}

// 2. Check Cache
$cacheKey = md5((empty($city) ? "{$latParam}_{$lonParam}" : strtolower($city)) . '_' . $units);
$cacheFile = CACHE_DIR . $cacheKey . '.json';

if (file_exists($cacheFile)) {
    $fileStats = stat($cacheFile);
    $age = time() - $fileStats['mtime'];

    if ($age < CACHE_DURATION) {
        $cachedData = json_decode(file_get_contents($cacheFile), true);
        $cachedData['cached'] = true;
        echo json_encode($cachedData);
        exit;
    }
}

// 3. Fetch from Open-Meteo (No API Key Required)

$lat = $latParam;
$lon = $lonParam;
$cityName = $city;
$country = '';

// Step A: Geocoding (Only if city is provided and lat/lon are missing)
if (!empty($city) && (empty($lat) || empty($lon))) {
    $geoUrl = "https://geocoding-api.open-meteo.com/v1/search?name=" . urlencode($city) . "&count=1&language=en&format=json";

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $geoUrl);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
    curl_setopt($ch, CURLOPT_USERAGENT, 'WeatherDashboard/1.0'); 
    $geoResponse = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode !== 200) {
        http_response_code(502);
        echo json_encode(['error' => 'Failed to reach geocoding service']);
        exit;
    }

    $geoData = json_decode($geoResponse, true);

    if (empty($geoData['results'])) {
        http_response_code(404);
        echo json_encode(['error' => 'City not found']);
        exit;
    }

    $result = $geoData['results'][0];
    $lat = $result['latitude'];
    $lon = $result['longitude'];
    $cityName = $result['name'];
    $country = isset($result['country']) ? $result['country'] : '';
} else {
    // If using lat/lon, maybe reverse geocode to get name? 
    // For now, let's just say "My Location" if city is empty, or try to fetch it.
    // Open-Meteo doesn't have reverse geocoding in the main API, but we can skip it or use client side name.
    if (empty($cityName)) {
        $cityName = "My Location";
    }
}

// Step B: Weather Forecast
// Open-Meteo defaults to metric. For imperial, we need to request specific units, but it's easier to convert or request properly.
// temperature_unit=fahrenheit
$unitParams = $units === 'imperial' ? '&temperature_unit=fahrenheit&wind_speed_unit=mph&precipitation_unit=inch' : '';

$weatherUrl = "https://api.open-meteo.com/v1/forecast?latitude={$lat}&longitude={$lon}&current=temperature_2m,relative_humidity_2m,is_day,weather_code,wind_speed_10m&daily=weather_code,temperature_2m_max,temperature_2m_min,precipitation_probability_max&timezone=auto" . $unitParams;

$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, $weatherUrl);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
curl_setopt($ch, CURLOPT_USERAGENT, 'WeatherDashboard/1.0');
$weatherResponse = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($httpCode !== 200) {
    http_response_code(502);
    echo json_encode(['error' => 'Failed to fetch weather data']);
    exit;
}

$data = json_decode($weatherResponse, true);

// Helper to map WMO codes to OpenWeatherMap icons (for frontend compatibility)
function getWeatherDetails($code, $isDay = 1) {
    // WMO Weather interpretation codes (WW)
    // 0: Clear sky
    // 1, 2, 3: Mainly clear, partly cloudy, and overcast
    // 45, 48: Fog
    // 51, 53, 55: Drizzle
    // 61, 63, 65: Rain
    // 71, 73, 75: Snow
    // 95, 96, 99: Thunderstorm
    
    $suffix = $isDay ? 'd' : 'n';
    
    switch ($code) {
        case 0: return ['main' => 'Clear', 'description' => 'Clear sky', 'icon' => "01{$suffix}"];
        case 1: return ['main' => 'Clear', 'description' => 'Mainly clear', 'icon' => "02{$suffix}"];
        case 2: return ['main' => 'Clouds', 'description' => 'Partly cloudy', 'icon' => "03{$suffix}"];
        case 3: return ['main' => 'Clouds', 'description' => 'Overcast', 'icon' => "04{$suffix}"];
        case 45: 
        case 48: return ['main' => 'Fog', 'description' => 'Fog', 'icon' => "50{$suffix}"];
        case 51:
        case 53:
        case 55: return ['main' => 'Drizzle', 'description' => 'Drizzle', 'icon' => "09{$suffix}"];
        case 61:
        case 63:
        case 65: return ['main' => 'Rain', 'description' => 'Rain', 'icon' => "10{$suffix}"];
        case 71:
        case 73:
        case 75: return ['main' => 'Snow', 'description' => 'Snow', 'icon' => "13{$suffix}"];
        case 95:
        case 96:
        case 99: return ['main' => 'Thunderstorm', 'description' => 'Thunderstorm', 'icon' => "11{$suffix}"];
        default: return ['main' => 'Clouds', 'description' => 'Cloudy', 'icon' => "03{$suffix}"];
    }
}

// Transform Current Weather
$current = $data['current'];
$currentWeather = getWeatherDetails($current['weather_code'], $current['is_day']);

// Transform Daily Forecast
$daily = [];
$dailyData = $data['daily'];
$count = count($dailyData['time']);

for ($i = 0; $i < min($count, 7); $i++) {
    $wDetails = getWeatherDetails($dailyData['weather_code'][$i], 1); // Always use day icon for forecast
    $daily[] = [
        'dt' => strtotime($dailyData['time'][$i]),
        'temp' => [
            'max' => $dailyData['temperature_2m_max'][$i],
            'min' => $dailyData['temperature_2m_min'][$i]
        ],
        'weather' => [[
            'id' => 800, // Dummy ID
            'main' => $wDetails['main'],
            'description' => $wDetails['description'],
            'icon' => $wDetails['icon']
        ]],
        'pop' => isset($dailyData['precipitation_probability_max'][$i]) ? $dailyData['precipitation_probability_max'][$i] / 100 : 0
    ];
}

$finalResponse = [
    'city' => "{$cityName}, {$country}",
    'lat' => $lat,
    'lon' => $lon,
    'units' => $units,
    'current' => [
        'temp' => $current['temperature_2m'],
        'weather' => [[
            'id' => 800,
            'main' => $currentWeather['main'],
            'description' => $currentWeather['description'],
            'icon' => $currentWeather['icon']
        ]],
        'humidity' => $current['relative_humidity_2m'],
        'wind_speed' => $current['wind_speed_10m']
    ],
    'daily' => $daily,
    'cached' => false,
    'source' => 'Open-Meteo'
];

// 4. Save to Cache
file_put_contents($cacheFile, json_encode($finalResponse));

echo json_encode($finalResponse);
?>

