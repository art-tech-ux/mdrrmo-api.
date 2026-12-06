
<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| MDRRMO EMERGENCY REPORT API
|--------------------------------------------------------------------------
| Website:
| https://mdrrmo-constituents-xrak.hatchable.site
|
| API:
| https://mdrrmo-api-j0d4.onrender.com/api/incidents/create.php
|--------------------------------------------------------------------------
*/

header('Content-Type: application/json; charset=utf-8');
header('Vary: Origin');

function respond(int $statusCode, array $data): void
{
    http_response_code($statusCode);

    echo json_encode(
        $data,
        JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
    );

    exit;
}

/*
|--------------------------------------------------------------------------
| CORS CONFIGURATION
|--------------------------------------------------------------------------
*/

$allowedOrigins = [
    'https://mdrrmo-constituents-xrak.hatchable.site'
];

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';

header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Access-Control-Max-Age: 86400');

if (in_array($origin, $allowedOrigins, true)) {
    header('Access-Control-Allow-Origin: ' . $origin);
}

/*
|--------------------------------------------------------------------------
| HANDLE PREFLIGHT REQUEST
|--------------------------------------------------------------------------
*/

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

/*
|--------------------------------------------------------------------------
| ALLOW POST ONLY
|--------------------------------------------------------------------------
*/

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST, OPTIONS');

    respond(405, [
        'success' => false,
        'message' => 'Use POST to submit an emergency report.'
    ]);
}

/*
|--------------------------------------------------------------------------
| DATABASE FILE DIAGNOSTICS
|--------------------------------------------------------------------------
*/

try {

    $currentDirectory = __DIR__;

    $databaseFile = __DIR__ . '/../../src/db_connection.php';

    error_log(
        '[MDRRMO DEBUG] Current directory: ' .
        $currentDirectory
    );

    error_log(
        '[MDRRMO DEBUG] Expected database file: ' .
        $databaseFile
    );

    error_log(
        '[MDRRMO DEBUG] Database file exists: ' .
        (file_exists($databaseFile) ? 'YES' : 'NO')
    );

    error_log(
        '[MDRRMO DEBUG] Database file readable: ' .
        (is_readable($databaseFile) ? 'YES' : 'NO')
    );

    error_log(
        '[MDRRMO DEBUG] Resolved database path: ' .
        (realpath($databaseFile) ?: 'NOT FOUND')
    );

    /*
    |--------------------------------------------------------------------------
    | LOAD DATABASE CONNECTION
    |--------------------------------------------------------------------------
    */

    if (!file_exists($databaseFile)) {
        throw new RuntimeException(
            'Database connection file is missing from the deployed application.'
        );
    }

    if (!is_readable($databaseFile)) {
        throw new RuntimeException(
            'Database connection file exists but is not readable.'
        );
    }

    require_once $databaseFile;

    if (!function_exists('getDatabaseConnection')) {
        throw new RuntimeException(
            'getDatabaseConnection() was not found in db_connection.php.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | CONNECT TO POSTGRESQL
    |--------------------------------------------------------------------------
    */

    $pdo = getDatabaseConnection();

    if (!$pdo instanceof PDO) {
        throw new RuntimeException(
            'Database connection did not return a PDO instance.'
        );
    }

    $pdo->setAttribute(
        PDO::ATTR_ERRMODE,
        PDO::ERRMODE_EXCEPTION
    );

    /*
    |--------------------------------------------------------------------------
    | RECEIVE FORM DATA
    |--------------------------------------------------------------------------
    */

    $emergencyType = trim(
        (string) ($_POST['emergency_type'] ?? '')
    );

    $description = trim(
        (string) ($_POST['description'] ?? '')
    );

    $personsRaw = $_POST['persons_affected'] ?? null;
    $latitudeRaw = $_POST['latitude'] ?? null;
    $longitudeRaw = $_POST['longitude'] ?? null;
    $accuracyRaw = $_POST['gps_accuracy'] ?? null;

    /*
    |--------------------------------------------------------------------------
    | VALIDATE EMERGENCY TYPE
    |--------------------------------------------------------------------------
    */

    $allowedTypes = [
        'Flood',
        'Fire',
        'Landslide',
        'Road Accident',
        'Medical Emergency',
        'Storm/Typhoon',
        'Earthquake',
        'Other'
    ];

    if (!in_array($emergencyType, $allowedTypes, true)) {
        respond(422, [
            'success' => false,
            'message' => 'Please select a valid emergency type.'
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | VALIDATE DESCRIPTION
    |--------------------------------------------------------------------------
    */

    if ($description === '') {
        respond(422, [
            'success' => false,
            'message' => 'Please describe the emergency.'
        ]);
    }

    if (strlen($description) > 5000) {
        respond(422, [
            'success' => false,
            'message' => 'The description must not exceed 5000 characters.'
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | VALIDATE PERSONS AFFECTED
    |--------------------------------------------------------------------------
    */

    if (
        $personsRaw === null ||
        filter_var($personsRaw, FILTER_VALIDATE_INT) === false ||
        (int) $personsRaw < 0
    ) {
        respond(422, [
            'success' => false,
            'message' => 'Enter a valid number of persons affected.'
        ]);
    }

    $personsAffected = (int) $personsRaw;

    /*
    |--------------------------------------------------------------------------
    | VALIDATE GPS COORDINATES
    |--------------------------------------------------------------------------
    */

    if (
        $latitudeRaw === null ||
        $longitudeRaw === null ||
        !is_numeric($latitudeRaw) ||
        !is_numeric($longitudeRaw)
    ) {
        respond(422, [
            'success' => false,
            'message' => 'Valid GPS latitude and longitude are required.'
        ]);
    }

    $latitude = (float) $latitudeRaw;
    $longitude = (float) $longitudeRaw;

    if (
        !is_finite($latitude) ||
        !is_finite($longitude) ||
        $latitude < -90 ||
        $latitude > 90 ||
        $longitude < -180 ||
        $longitude > 180
    ) {
        respond(422, [
            'success' => false,
            'message' => 'GPS coordinates are outside the valid range.'
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | VALIDATE GPS ACCURACY
    |--------------------------------------------------------------------------
    */

    $accuracy = null;

    if ($accuracyRaw !== null && $accuracyRaw !== '') {

        if (
            !is_numeric($accuracyRaw) ||
            !is_finite((float) $accuracyRaw) ||
            (float) $accuracyRaw < 0
        ) {
            respond(422, [
                'success' => false,
                'message' => 'GPS accuracy must be a non-negative number.'
            ]);
        }

        $accuracy = (float) $accuracyRaw;
    }

    /*
    |--------------------------------------------------------------------------
    | VALIDATE OPTIONAL PHOTO
    |--------------------------------------------------------------------------
    | Photo is validated but is not permanently stored.
    |--------------------------------------------------------------------------
    */

    if (
        isset($_FILES['photo']) &&
        $_FILES['photo']['error'] !== UPLOAD_ERR_NO_FILE
    ) {

        if ($_FILES['photo']['error'] !== UPLOAD_ERR_OK) {
            respond(422, [
                'success' => false,
                'message' => 'The photo upload failed.'
            ]);
        }

        if ((int) $_FILES['photo']['size'] > 5 * 1024 * 1024) {
            respond(422, [
                'success' => false,
                'message' => 'The photo must not exceed 5 MB.'
            ]);
        }

        if (
            empty($_FILES['photo']['tmp_name']) ||
            !is_uploaded_file($_FILES['photo']['tmp_name'])
        ) {
            respond(422, [
                'success' => false,
                'message' => 'Invalid uploaded photo.'
            ]);
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);

        $mime = $finfo->file(
            $_FILES['photo']['tmp_name']
        );

        $allowedMimes = [
            'image/jpeg',
            'image/png',
            'image/webp',
            'image/gif'
        ];

        if (!in_array($mime, $allowedMimes, true)) {
            respond(422, [
                'success' => false,
                'message' => 'Upload a JPEG, PNG, WEBP, or GIF image.'
            ]);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | INSERT EMERGENCY REPORT
    |--------------------------------------------------------------------------
    */

    $sql = "
        INSERT INTO public.emergency_incidents (
            incident_id,
            emergency_type,
            description,
            persons_affected,
            latitude,
            longitude,
            gps_accuracy,
            photo_path,
            status,
            reported_at,
            updated_at,
            geom
        )
        VALUES (
            nextval('public.emergency_incidents_incident_id_seq'::regclass),
            :emergency_type,
            :description,
            :persons_affected,
            :latitude,
            :longitude,
            :gps_accuracy,
            NULL,
            'reported',
            CURRENT_TIMESTAMP,
            CURRENT_TIMESTAMP,
            ST_SetSRID(
                ST_MakePoint(
                    :longitude,
                    :latitude
                ),
                4326
            )
        )
        RETURNING incident_id
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        ':emergency_type' => $emergencyType,
        ':description' => $description,
        ':persons_affected' => $personsAffected,
        ':latitude' => $latitude,
        ':longitude' => $longitude,
        ':gps_accuracy' => $accuracy
    ]);

    $incidentId = $stmt->fetchColumn();

    if ($incidentId === false) {
        throw new RuntimeException(
            'Emergency report was not inserted.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | SUCCESS RESPONSE
    |--------------------------------------------------------------------------
    */

    respond(201, [
        'success' => true,
        'message' => 'Emergency report submitted successfully.',
        'incident_id' => $incidentId,
        'reference_number' => 'MDRRMO-' . $incidentId
    ]);

} catch (Throwable $e) {

    /*
    |--------------------------------------------------------------------------
    | LOG ACTUAL ERROR IN RENDER
    |--------------------------------------------------------------------------
    */

    error_log(
        '[MDRRMO Emergency API] ' .
        get_class($e) .
        ': ' .
        $e->getMessage()
    );

    /*
    |--------------------------------------------------------------------------
    | RETURN SAFE ERROR TO WEBSITE
    |--------------------------------------------------------------------------
    */

    respond(500, [
        'success' => false,
        'message' => 'Unable to save the emergency report. Please try again later.'
    ]);
}
