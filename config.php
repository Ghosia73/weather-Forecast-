<?php
// config.php

// OpenWeatherMap API Key
// REPLACE THIS WITH YOUR ACTUAL API KEY
define('API_KEY', 'YOUR_OPENWEATHERMAP_API_KEY');

// Cache duration in seconds (e.g., 10 minutes)
define('CACHE_DURATION', 600);

// Paths
define('CACHE_DIR', __DIR__ . '/cache/');
define('DATA_DIR', __DIR__ . '/data/');
define('FAVORITES_FILE', DATA_DIR . 'favorites.json');

// Ensure directories exist
if (!is_dir(CACHE_DIR)) {
    mkdir(CACHE_DIR, 0777, true);
}
if (!is_dir(DATA_DIR)) {
    mkdir(DATA_DIR, 0777, true);
}
?>
