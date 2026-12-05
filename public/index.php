<?php
declare(strict_types=1);

/**
 * Tomas Oppus MDRRMO API
 * Main API health-check endpoint
 */

// Allowed website origins
$allowedOrigins = [
    'https://mdrrmo-constituents-xrak.hatchable.site',
    'https://mdrrmo-constituents-kc99.hatchable.site'
];

$requestOrigin = $_SERVER['HTTP_ORIGIN'] ?? '';

// Response headers
header('Content-Type: application/json; charset=utf-8');
header('Vary: Origin');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Access-Control-Max-Age: 86400');

// Allow only approved website origins
if (in_array($requestOrigin, $allowedOrigins, true)) {
    header('Access-Control-Allow-Origin: ' . $requestOrigin);
}

// Handle browser preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// Allow GET requests only for this health-check endpoint
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    header('Allow: GET, OPTIONS');

    echo json_encode([
        'success' => false,
        'message' => 'Method not allowed. Use GET.'
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    exit;
}

// API health-check response
http_response_code(200);

echo json_encode([
    'success' => true,
    'message' => 'Tomas Oppus MDRRMO API is running.',
    'status' => 'online'
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

exit;
