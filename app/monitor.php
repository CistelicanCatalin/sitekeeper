<?php
declare(strict_types=1);

// Decides which sites are due, runs the checks, stores results, opens and closes
// incidents, respects maintenance windows and sends alerts.

const SSL_EVERY = 12 * 3600;      // seconds between certificate checks
const DOMAIN_EVERY = 24 * 3600;   // seconds between domain expiry checks
const WP_EVERY = 12 * 3600;       // seconds between WordPress version checks
const DOWN_AFTER = 2;             // consecutive failures before a site counts as down

function run_due_checks(?int $onlySiteId = null): array
{
    if ($onlySiteId !== null) {
        $sites = q_all('SELECT * FROM sites WHERE id = ?', [$onlySiteId]);
    } else {
        // Due on schedule, or failing once and waiting for the confirming re-check a minute later.
        $sites = q_all(
            'SELECT * FROM sites WHERE active = 1 AND (last_checked_at IS NULL
               OR last_checked_at <= NOW() - INTERVAL check_interval MINUTE
               OR (fail_count > 0 AND status <> \'down\' AND last_checked_at <= NOW() - INTERVAL 1 MINUTE))
             ORDER BY last_checked_at IS NOT NULL, last_checked_at LIMIT 100'
        );
    }
    $results = [];
    foreach (array_chunk($sites, 20) as $batch) {
        $results += http_check_many($batch);
    }
    foreach ($sites as $site) {
        $r = $results[(int) $site['id']] ?? null;
        if ($r) {
            record_http_result($site, $r);
            run_slow_checks($site, $r, $onlySiteId !== null);
        }
    }
    if ($onlySiteId === null) {
        remind_open_incidents();
        maintenance_transitions();
        if (random_int(1, 60) === 1) {
            prune_history();
        }
    }
    return ['checked' => count($sites)];
}

/** Active maintenance window covering this site right now, if any. */
function active_maintenance(array $site): ?array
{
    return q_one(
        'SELECT * FROM maintenance WHERE starts_at <= NOW() AND ends_at > NOW()
           AND ((site_id IS NULL AND client_id IS NULL) OR site_id = ? OR (client_id IS NOT NULL AND client_id = ?))
         ORDER BY ends_at DESC LIMIT 1',
        [$site['id'], $site['client_id'] ?? 0]
    );
}

function record_http_result(array $site, array $r): void
{
    $id = (int) $site['id'];
    $maint = active_maintenance($site);
    q('INSERT INTO checks (site_id, checked_at, ok, in_maintenance, http_code, response_ms, ttfb_ms, error) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
        [$id, now(), $r['ok'] ? 1 : 0, $maint ? 1 : 0, $r['http_code'], $r['response_ms'], $r['ttfb_ms'], $r['error']]);
    if (!$maint) {
        // Daily rollup; checks during planned maintenance do not count against uptime.
        q('INSERT INTO site_days (site_id, day, checks, ok, response_sum) VALUES (?, CURDATE(), 1, ?, ?)
           ON DUPLICATE KEY UPDATE checks = checks + 1, ok = ok + VALUES(ok), response_sum = response_sum + VALUES(response_sum)',
            [$id, $r['ok'] ? 1 : 0, $r['ok'] ? (int) $r['response_ms'] : 0]);
    }

    $fails = $r['ok'] ? 0 : ((int) $site['fail_count'] + 1);
    $status = $site['status'];
    $since = $site['status_since'];

    if ($r['ok'] && $status !== 'up') {
        if ($status === 'down') {
            $downFor = duration($site['status_since']);
            resolve_incident($id, "Back up after {$downFor} (HTTP {$r['http_code']}, {$r['response_ms']} ms).");
            event($id, 'up', "{$site['name']} is back up after {$downFor}.");
            if (!$maint) {
                notify("RECOVERED · {$site['name']}", "{$site['url']} is responding again (HTTP {$r['http_code']}, {$r['response_ms']} ms).\nDown for {$downFor}.", $site);
            }
        }
        $status = 'up';
        $since = now();
    } elseif (!$r['ok'] && $fails >= DOWN_AFTER && $status !== 'down') {
        $status = 'down';
        $since = now();
        if ($maint) {
            event($id, 'maintenance', "{$site['name']} is failing during maintenance \"{$maint['title']}\": {$r['error']}");
        } else {
            $incidentId = open_incident($id, (string) $r['error']);
            event($id, 'down', "{$site['name']} is down: {$r['error']}");
            notify("DOWN · {$site['name']}", "{$site['url']} is not responding properly.\n\n{$r['error']}\n\n" . base_url('?p=incident&id=' . $incidentId), $site);
        }
    }
    q('UPDATE sites SET status = ?, status_since = ?, fail_count = ?, last_checked_at = ?, last_http_code = ?, last_response_ms = ?, last_ttfb_ms = ?, last_error = ? WHERE id = ?',
        [$status, $since, $fails, now(), $r['http_code'], $r['response_ms'], $r['ttfb_ms'], $r['error'], $id]);
}

function open_incident(int $siteId, string $cause): int
{
    $open = q_val('SELECT id FROM incidents WHERE site_id = ? AND resolved_at IS NULL ORDER BY id DESC LIMIT 1', [$siteId]);
    if ($open) {
        return (int) $open;
    }
    q('INSERT INTO incidents (site_id, started_at, cause, title) VALUES (?, ?, ?, ?)', [$siteId, now(), mb_substr($cause, 0, 490), 'Site unreachable']);
    $id = (int) db()->lastInsertId();
    incident_update($id, 'detected', 'Detected: ' . $cause, true);
    return $id;
}

function resolve_incident(int $siteId, string $message): void
{
    $id = q_val('SELECT id FROM incidents WHERE site_id = ? AND resolved_at IS NULL ORDER BY id DESC LIMIT 1', [$siteId]);
    if ($id) {
        q('UPDATE incidents SET resolved_at = ? WHERE id = ?', [now(), $id]);
        incident_update((int) $id, 'resolved', $message, true);
    }
}

function incident_update(int $incidentId, string $kind, string $message, bool $public = false): void
{
    q('INSERT INTO incident_updates (incident_id, kind, message, is_public, created_at) VALUES (?, ?, ?, ?, ?)',
        [$incidentId, $kind, mb_substr($message, 0, 990), $public ? 1 : 0, now()]);
}

/** While an incident stays open and unacknowledged, remind every N minutes. */
function remind_open_incidents(): void
{
    $every = (int) setting('reminder_minutes', '60');
    if ($every <= 0) {
        return;
    }
    $open = q_all(
        'SELECT i.*, s.name, s.url, s.id AS sid FROM incidents i JOIN sites s ON s.id = i.site_id
         WHERE i.resolved_at IS NULL AND i.acknowledged_at IS NULL
           AND COALESCE(i.last_reminder_at, i.started_at) <= NOW() - INTERVAL ? MINUTE', [$every]);
    foreach ($open as $inc) {
        q('UPDATE incidents SET last_reminder_at = ? WHERE id = ?', [now(), $inc['id']]);
        notify("STILL DOWN · {$inc['name']}", "{$inc['url']} has been down for " . duration($inc['started_at']) . ".\nAcknowledge the incident to stop these reminders:\n" . base_url('?p=incident&id=' . $inc['id']),
            ['id' => $inc['sid'], 'name' => $inc['name'], 'url' => $inc['url']]);
    }
}

/** Logs the start and end of maintenance windows once each. */
function maintenance_transitions(): void
{
    foreach (q_all('SELECT * FROM maintenance WHERE starts_at <= NOW() AND starts_at > NOW() - INTERVAL 1 DAY') as $m) {
        if (once(0, 'maint-start', (string) $m['id'])) {
            event($m['site_id'] ? (int) $m['site_id'] : null, 'maintenance', "Maintenance started: {$m['title']} (until " . date('j M H:i', strtotime($m['ends_at'])) . ').');
        }
    }
    foreach (q_all('SELECT * FROM maintenance WHERE ends_at <= NOW() AND ends_at > NOW() - INTERVAL 1 DAY') as $m) {
        if (once(0, 'maint-end', (string) $m['id'])) {
            event($m['site_id'] ? (int) $m['site_id'] : null, 'maintenance', "Maintenance finished: {$m['title']}.");
        }
    }
}

/** Certificate, domain and WordPress checks run far less often than uptime. */
function run_slow_checks(array $site, array $r, bool $force): void
{
    $id = (int) $site['id'];
    $host = host_of($site['url']);
    $due = fn (?string $at, int $every) => $force || !$at || strtotime($at) < time() - $every;

    if (str_starts_with(strtolower($site['url']), 'https://') && $due($site['ssl_checked_at'], SSL_EVERY)) {
        $ssl = ssl_check($host, (int) (parse_url($site['url'], PHP_URL_PORT) ?: 443));
        q('UPDATE sites SET ssl_expires_at = ?, ssl_issuer = ?, ssl_error = ?, ssl_checked_at = ? WHERE id = ?',
            [$ssl['expires_at'], $ssl['issuer'], $ssl['error'], now(), $id]);
        warn_expiry($site, 'ssl', 'SSL certificate', $ssl['expires_at'], (int) setting('ssl_warn_days', '14'));
    }

    $isIp = filter_var($host, FILTER_VALIDATE_IP) !== false || $host === 'localhost';
    if (!$isIp && $site['domain_manual']) {
        warn_expiry($site, 'domain', 'Domain ' . registrable_domain($host), $site['domain_expires_at'], (int) setting('domain_warn_days', '30'));
    } elseif (!$isIp && $due($site['domain_checked_at'], DOMAIN_EVERY)) {
        $dom = domain_check($host);
        q('UPDATE sites SET domain_expires_at = COALESCE(?, domain_expires_at), domain_error = ?, domain_checked_at = ? WHERE id = ?',
            [$dom['expires_at'], $dom['error'], now(), $id]);
        warn_expiry($site, 'domain', 'Domain ' . registrable_domain($host), $dom['expires_at'] ?? $site['domain_expires_at'], (int) setting('domain_warn_days', '30'));
    }

    if ($r['ok'] && $due($site['wp_checked_at'], WP_EVERY)) {
        $wp = wordpress_check($site['url'], $r['body']);
        q('UPDATE sites SET wp_version = ?, wp_checked_at = ? WHERE id = ?', [$wp, now(), $id]);
        $latest = wordpress_latest();
        if ($wp && $wp !== 'hidden' && $latest && version_compare($wp, $latest, '<') && once($id, 'wordpress', $latest)) {
            event($id, 'wordpress', "{$site['name']} runs WordPress {$wp}; {$latest} is available.");
            notify("UPDATE · WordPress on {$site['name']}", "{$site['url']} runs WordPress {$wp}. Version {$latest} is available.", $site);
        }
    }
}

/** Warns once per threshold (30, 14, 7, 3, 1 days…) for each expiry date. */
function warn_expiry(array $site, string $kind, string $label, ?string $expiresAt, int $warnDays): void
{
    $days = days_until($expiresAt);
    if ($days === null || $days > $warnDays) {
        return;
    }
    $steps = array_values(array_filter([$warnDays, 14, 7, 3, 1, 0], fn ($d) => $d <= $warnDays));
    $step = 0;
    foreach ($steps as $s) {
        if ($days <= $s) {
            $step = $s;
        }
    }
    if (!once((int) $site['id'], $kind, substr((string) $expiresAt, 0, 10) . '@' . $step)) {
        return;
    }
    $when = $days < 0 ? 'expired ' . abs($days) . ' days ago' : ($days === 0 ? 'expires today' : "expires in {$days} days");
    $msg = "{$label} for {$site['name']} {$when} (" . date('j M Y', strtotime((string) $expiresAt)) . ').';
    event((int) $site['id'], $kind, $msg);
    notify(($days <= 3 ? 'URGENT · ' : 'EXPIRING · ') . "{$label} {$when}", "{$msg}\n{$site['url']}", $site);
}

/** True the first time it is called for a given key, false afterwards. */
function once(int $siteId, string $kind, string $ref): bool
{
    if ($siteId === 0) {
        // Notices that belong to no site are remembered in settings.
        $key = 'once_' . $kind . '_' . $ref;
        if (setting($key)) {
            return false;
        }
        setting_set($key, now());
        return true;
    }
    return q('INSERT IGNORE INTO notices (site_id, kind, ref, sent_at) VALUES (?, ?, ?, ?)', [$siteId, $kind, $ref, now()])->rowCount() === 1;
}

function event(?int $siteId, string $type, string $message): void
{
    q('INSERT INTO events (site_id, type, message, created_at) VALUES (?, ?, ?, ?)', [$siteId, $type, mb_substr($message, 0, 490), now()]);
}

function prune_history(): void
{
    $days = max(7, (int) setting('history_days', '90'));
    q('DELETE FROM checks WHERE checked_at < NOW() - INTERVAL ? DAY', [$days]);
    q('DELETE FROM events WHERE created_at < NOW() - INTERVAL ? DAY', [max($days, 180)]);
    q("DELETE FROM settings WHERE name LIKE 'once\\_maint%' AND value < NOW() - INTERVAL 30 DAY");
}

/** Uptime percentage from the daily rollups, or null without data. */
function uptime(int $siteId, int $days, ?string $from = null, ?string $to = null): ?float
{
    if ($from !== null) {
        $row = q_one('SELECT SUM(checks) AS n, SUM(ok) AS up FROM site_days WHERE site_id = ? AND day BETWEEN ? AND ?', [$siteId, $from, $to]);
    } else {
        $row = q_one('SELECT SUM(checks) AS n, SUM(ok) AS up FROM site_days WHERE site_id = ? AND day > CURDATE() - INTERVAL ? DAY', [$siteId, $days]);
    }
    return $row && $row['n'] > 0 ? round(100 * $row['up'] / $row['n'], 3) : null;
}

/** Per-day uptime for the last $days days, oldest first: [['day' => 'Y-m-d', 'pct' => ?float], …]. */
function uptime_days(int $siteId, int $days): array
{
    $rows = [];
    foreach (q_all('SELECT day, checks, ok FROM site_days WHERE site_id = ? AND day > CURDATE() - INTERVAL ? DAY', [$siteId, $days]) as $r) {
        $rows[$r['day']] = $r['checks'] > 0 ? 100 * $r['ok'] / $r['checks'] : null;
    }
    $out = [];
    for ($i = $days - 1; $i >= 0; $i--) {
        $d = date('Y-m-d', strtotime("-{$i} days"));
        $out[] = ['day' => $d, 'pct' => $rows[$d] ?? null];
    }
    return $out;
}
