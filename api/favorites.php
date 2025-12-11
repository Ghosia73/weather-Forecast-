<?php
// api/favorites.php
require_once '../config.php';

header('Content-Type: application/json');

// Helper to read favorites
function getFavorites() {
    if (!file_exists(FAVORITES_FILE)) {
        return [];
    }
    return json_decode(file_get_contents(FAVORITES_FILE), true) ?: [];
}

// Helper to save favorites
function saveFavorites($favorites) {
    file_put_contents(FAVORITES_FILE, json_encode($favorites));
}

$method = $_SERVER['REQUEST_METHOD'];

switch ($method) {
    case 'GET':
        echo json_encode(getFavorites());
        break;

    case 'POST':
        $input = json_decode(file_get_contents('php://input'), true);
        if (!isset($input['city'])) {
            http_response_code(400);
            echo json_encode(['error' => 'City is required']);
            exit;
        }
        
        $favorites = getFavorites();
        $newCity = trim($input['city']);
        
        // Avoid duplicates
        foreach ($favorites as $fav) {
            if (strcasecmp($fav['city'], $newCity) === 0) {
                echo json_encode(['message' => 'City already in favorites', 'favorites' => $favorites]);
                exit;
            }
        }

        $favorites[] = [
            'id' => uniqid(),
            'city' => $newCity,
            'added_at' => time()
        ];
        
        saveFavorites($favorites);
        echo json_encode(['message' => 'Added to favorites', 'favorites' => $favorites]);
        break;

    case 'DELETE':
        $input = json_decode(file_get_contents('php://input'), true);
        if (!isset($input['city'])) {
             http_response_code(400);
             echo json_encode(['error' => 'City is required']);
             exit;
        }

        $favorites = getFavorites();
        $cityToRemove = trim($input['city']);
        
        $favorites = array_filter($favorites, function($fav) use ($cityToRemove) {
            return strcasecmp($fav['city'], $cityToRemove) !== 0;
        });
        
        // Re-index array
        $favorites = array_values($favorites);
        
        saveFavorites($favorites);
        echo json_encode(['message' => 'Removed from favorites', 'favorites' => $favorites]);
        break;

    default:
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
        break;
}
?>
