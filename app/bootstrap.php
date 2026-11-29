<?php
declare(strict_types=1);

// Shared setup for the web app, the installer and the cron runner.

const SK_VERSION = '1.0.0';
define('SK_ROOT', dirname(__DIR__));

if (PHP_VERSION_ID < 80100) {
    http_response_code(500);
    exit('SiteKeeper needs PHP 8.1 or newer.');
}

function sk_config(?string $key = null): mixed
{
    static $config = null;
    if ($config === null) {
        $file = SK_ROOT . '/config.php';
        if (is_file($file)) {
            $config = require $file;
        } elseif (getenv('SK_DB_HOST')) {
            // Docker and other container setups configure SiteKeeper through environment variables.
            $config = [
                'db' => [
                    'host' => getenv('SK_DB_HOST'),
                    'port' => (int) (getenv('SK_DB_PORT') ?: 3306),
                    'name' => getenv('SK_DB_NAME') ?: 'sitekeeper',
                    'user' => getenv('SK_DB_USER') ?: 'sitekeeper',
                    'password' => getenv('SK_DB_PASSWORD') ?: '',
                ],
                'app_name' => getenv('SK_APP_NAME') ?: 'SiteKeeper',
                'base_url' => getenv('SK_BASE_URL') ?: 'http://localhost:8080',
                'timezone' => getenv('SK_TIMEZONE') ?: 'UTC',
                'cron_key' => getenv('SK_CRON_KEY') ?: '',
            ];
        } else {
            $config = [];
        }
    }
    return $key === null ? $config : ($config[$key] ?? null);
}

date_default_timezone_set(sk_config('timezone') ?: 'UTC');

require __DIR__ . '/db.php';
require __DIR__ . '/helpers.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/checks.php';
require __DIR__ . '/notify.php';
require __DIR__ . '/monitor.php';
require __DIR__ . '/reports.php';
require __DIR__ . '/views.php';
