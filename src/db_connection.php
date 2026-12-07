
<?php

/**
 * MDRRMO Response Emergency System
 * PostgreSQL Database Connection Helper
 *
 * Required Render environment variable:
 * DATABASE_URL
 */

if (!function_exists('getDatabaseConnection')) {

    function getDatabaseConnection(): PDO
    {
        static $pdo = null;

        // Reuse existing connection.
        if ($pdo instanceof PDO) {
            return $pdo;
        }

        // Read database URL from Render.
        $databaseUrl = getenv('DATABASE_URL');

        if (!$databaseUrl) {
            error_log('MDRRMO: DATABASE_URL is not configured.');

            throw new RuntimeException(
                'Database configuration is unavailable.'
            );
        }

        // Parse PostgreSQL connection URL.
        $db = parse_url($databaseUrl);

        if (
            $db === false ||
            empty($db['host']) ||
            empty($db['user']) ||
            !isset($db['pass']) ||
            empty($db['path']) ||
            $db['path'] === '/'
        ) {
            error_log('MDRRMO: Invalid DATABASE_URL.');

            throw new RuntimeException(
                'Database configuration is invalid.'
            );
        }

        $host = $db['host'];
        $port = (int) ($db['port'] ?? 5432);

        $username = rawurldecode($db['user']);
        $password = rawurldecode($db['pass']);

        $database = rawurldecode(
            ltrim($db['path'], '/')
        );

        // Read PostgreSQL SSL configuration.
        $query = [];

        parse_str($db['query'] ?? '', $query);

        $sslmode = $query['sslmode']
            ?? getenv('PGSSLMODE')
            ?: 'require';

        // Build PostgreSQL PDO connection string.
        $dsn = sprintf(
            'pgsql:host=%s;port=%d;dbname=%s;sslmode=%s',
            $host,
            $port,
            $database,
            $sslmode
        );

        try {

            $pdo = new PDO(
                $dsn,
                $username,
                $password,
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                    PDO::ATTR_TIMEOUT => 10
                ]
            );

            return $pdo;

        } catch (PDOException $e) {

            // Log technical error only on Render.
            error_log(
                'MDRRMO PostgreSQL connection failed: ' .
                $e->getMessage()
            );

            throw new RuntimeException(
                'Database connection failed.',
                0,
                $e
            );
        }
    }
}
