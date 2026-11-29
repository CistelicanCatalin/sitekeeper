<?php
declare(strict_types=1);

// Runs the checks that are due. Call it every minute:
//   * * * * * php /path/to/sitekeeper/cron.php
// Hosts without a real cron can call https://your-domain/cron.php?key=CRON_KEY
// from an external cron service instead (set cron_key in config.php).

require __DIR__ . '/app/bootstrap.php';

$cli = PHP_SAPI === 'cli';
if (!$cli) {
    $key = (string) sk_config('cron_key');
    if ($key === '' || !hash_equals($key, (string) ($_GET['key'] ?? ''))) {
        http_response_code(403);
        exit('Forbidden');
    }
    header('Content-Type: text/plain; charset=utf-8');
}

if (!db_installed()) {
    exit("SiteKeeper is not installed yet. Open install.php in your browser first.\n");
}

// Never let two runs overlap, even when a slow check takes longer than a minute.
$lock = fopen(sys_get_temp_dir() . '/sitekeeper-' . md5(SK_ROOT) . '.lock', 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
    exit("Another run is still in progress.\n");
}

set_time_limit(240);
setting_set('cron_last_run', now());
$result = run_due_checks();
send_due_reports();
echo date('Y-m-d H:i:s') . " checked {$result['checked']} site(s)\n";

flock($lock, LOCK_UN);
