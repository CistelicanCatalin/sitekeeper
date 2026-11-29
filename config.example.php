<?php
// Copy this file to config.php and fill in your database details.
return [
    'db' => [
        'host'     => 'localhost',
        'port'     => 3306,
        'name'     => 'sitekeeper',
        'user'     => 'sitekeeper',
        'password' => 'change-me',
    ],

    // Shown in the browser title and in notifications.
    'app_name' => 'SiteKeeper',

    // Full URL where SiteKeeper is reachable, used for links in notifications.
    'base_url' => 'https://monitor.example.com',

    // Timezone used for dates in the dashboard and in notifications.
    'timezone' => 'Europe/Bucharest',

    // Optional: lets an external cron service trigger checks over HTTP, for hosts
    // without a real cron: https://monitor.example.com/cron.php?key=YOUR_KEY
    // Leave empty to allow cron.php only from the command line.
    'cron_key' => '',
];
