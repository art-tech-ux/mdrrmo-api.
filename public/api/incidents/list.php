<?php

/**
 * MDRRMO Response Emergency System
 * Command Center - Incident List API
 *
 * Endpoint:
 * GET /api/incidents/list.php
 *
 * Optional query parameters:
 * ?status=reported
 * ?type=Flood
 * ?limit=100
 * ?offset=0
 *
 * Required Render environment variables:
 * INCIDENT_READ_TOKEN
 * DATABASE_URL
 */

// Buffer output to protect JSON responses.
ob_start();

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');


/**
 * Send JSON response.
 */
function mdrrmoIncidentListResponse(
    int $statusCode,
    array $payload
): void {

    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    http_response_code($statusCode);

    echo json_encode(
        $payload,
        JSON_UNESCAPED_SLASHES |
        JSON_INVALID_UTF8_SUBSTITUTE
    );

    exit;
}


/**
 * Handle CORS preflight.
 */
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {

    mdrrmoIncidentListResponse(204, []);
}


/**
 * Allow GET requests only.
 */
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {

    header('Allow: GET, OPTIONS');

    mdrrmoIncidentListResponse(405, [
        'success' => false,
        'message' => 'Method not allowed. Use GET.'
    ]);
}


/**
 * Read Authorization header.
 */
$authorization = $_SERVER['HTTP_AUTHORIZATION']
    ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
    ?? '';

if (
    $authorization === '' &&
    function_exists('getallheaders')
) {

    $headers = getallheaders();

    foreach ($headers as $name => $value) {

        if (strtolower($name) === 'authorization') {

            $authorization = $value;
            break;
        }
    }
}


/**
 * Validate API token.
 */
$expectedToken = getenv('INCIDENT_READ_TOKEN');

$tokenConfigured = (
    $expectedToken !== false &&
    trim($expectedToken) !== ''
);

$headerReceived = trim($authorization) !== '';

$bearerValid = preg_match(
    '/^Bearer\s+(.+)$/i',
    trim($authorization),
    $matches
) === 1;

$tokenMatches = false;

if (
    $tokenConfigured &&
    $headerReceived &&
    $bearerValid
) {

    $tokenMatches = hash_equals(
        trim($expectedToken),
        trim($matches[1])
    );
}


/**
 * Safe authentication diagnostics.
 * Never log actual tokens.
 */
error_log(
    'MDRRMO AUTH CHECK: ' .
    'token_configured=' . ($tokenConfigured ? 'YES' : 'NO') .
    ', header_received=' . ($headerReceived ? 'YES' : 'NO') .
    ', bearer_valid=' . ($bearerValid ? 'YES' : 'NO') .
    ', token_matches=' . ($tokenMatches ? 'YES' : 'NO')
);


/**
 * Reject unauthorized requests.
 */
if (!$tokenMatches) {

    mdrrmoIncidentListResponse(401, [
        'success' => false,
        'message' => 'Unauthorized. A valid Bearer token is required.'
    ]);
}


try {

    /**
     * Load database connection helper.
     *
     * Actual project structure:
     *
     * project/
     * ├── public/
     * │   └── api/
     * │       └── incidents/
     * │           └── list.php
     * └── src/
     *     ├── database.php
     *     └── db_connection.php
     *
     * This resolves to:
     * /var/www/html/src/db_connection.php
     */
    $databaseFile = dirname(__DIR__, 3)
        . '/src/db_connection.php';

    if (
        !is_file($databaseFile) ||
        !is_readable($databaseFile)
    ) {

        throw new RuntimeException(
            'Database connection helper not found or unreadable: '
            . $databaseFile
        );
    }

    require_once $databaseFile;


    /**
     * Verify database helper.
     */
    if (!function_exists('getDatabaseConnection')) {

        throw new RuntimeException(
            'getDatabaseConnection() is not defined in db_connection.php.'
        );
    }


    /**
     * Connect to PostgreSQL.
     */
    $pdo = getDatabaseConnection();

    if (!$pdo instanceof PDO) {

        throw new RuntimeException(
            'Database helper did not return a valid PDO connection.'
        );
    }


    /**
     * Build incident query.
     */
    $sql = '
        SELECT
            incident_id,
            emergency_type,
            description,
            persons_affected,
            latitude,
            longitude,
            gps_accuracy,
            status,
            reported_at
        FROM public.emergency_incidents
        WHERE 1 = 1
    ';

    $params = [];


    /**
     * Optional status filter.
     */
    if (
        isset($_GET['status']) &&
        trim((string) $_GET['status']) !== ''
    ) {

        $sql .= '
            AND LOWER(status) = LOWER(:status)
        ';

        $params['status'] = trim(
            (string) $_GET['status']
        );
    }


    /**
     * Optional emergency type filter.
     */
    if (
        isset($_GET['type']) &&
        trim((string) $_GET['type']) !== ''
    ) {

        $sql .= '
            AND LOWER(emergency_type) = LOWER(:type)
        ';

        $params['type'] = trim(
            (string) $_GET['type']
        );
    }


    /**
     * Validate limit.
     *
     * Default: 100
     * Minimum: 1
     * Maximum: 500
     */
    $requestedLimit = filter_input(
        INPUT_GET,
        'limit',
        FILTER_VALIDATE_INT
    );

    if (
        $requestedLimit === false ||
        $requestedLimit === null
    ) {

        $requestedLimit = 100;
    }

    $limit = max(
        1,
        min(500, $requestedLimit)
    );


    /**
     * Validate offset.
     */
    $requestedOffset = filter_input(
        INPUT_GET,
        'offset',
        FILTER_VALIDATE_INT
    );

    if (
        $requestedOffset === false ||
        $requestedOffset === null
    ) {

        $requestedOffset = 0;
    }

    $offset = max(0, $requestedOffset);


    /**
     * Order and paginate results.
     */
    $sql .= '
        ORDER BY reported_at DESC NULLS LAST, incident_id DESC
        LIMIT ' . $limit . '
        OFFSET ' . $offset;


    /**
     * Execute database query.
     */
    $stmt = $pdo->prepare($sql);

    $stmt->execute($params);

    $incidents = $stmt->fetchAll(PDO::FETCH_ASSOC);


    /**
     * Convert numeric database values.
     */
    foreach ($incidents as &$incident) {

        if (isset($incident['incident_id'])) {

            $incident['incident_id'] =
                (int) $incident['incident_id'];
        }

        if (
            isset($incident['persons_affected']) &&
            $incident['persons_affected'] !== null &&
            is_numeric($incident['persons_affected'])
        ) {

            $incident['persons_affected'] =
                (int) $incident['persons_affected'];
        }

        foreach (
            ['latitude', 'longitude', 'gps_accuracy'] as $field
        ) {

            if (
                isset($incident[$field]) &&
                is_numeric($incident[$field])
            ) {

                $incident[$field] =
                    (float) $incident[$field];
            }
        }
    }

    unset($incident);


    /**
     * Return successful response.
     */
    mdrrmoIncidentListResponse(200, [

        'success' => true,

        'message' => 'Emergency reports retrieved successfully.',

        'count' => count($incidents),

        'data' => $incidents,

        'incidents' => $incidents

    ]);


} catch (Throwable $e) {

    /**
     * Log technical details on Render only.
     */
    error_log(
        'MDRRMO incident list API error: ' .
        $e->getMessage()
    );

    mdrrmoIncidentListResponse(500, [

        'success' => false,

        'message' => 'Unable to retrieve incident reports. Check the Render server logs.'

    ]);
}
