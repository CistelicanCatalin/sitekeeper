<?php
declare(strict_types=1);

// Monthly client reports: the numbers, the incidents, the maintenance and the work done.

/** Everything a report shows, for one client and one month (YYYY-MM). */
function report_data(int $clientId, string $period): array
{
    $client = q_one('SELECT * FROM clients WHERE id = ?', [$clientId]);
    $from = $period . '-01';
    $to = date('Y-m-t', strtotime($from));
    $fromTs = strtotime($from . ' 00:00:00');
    $toTs = min(time(), strtotime($to . ' 23:59:59'));

    $sites = q_all('SELECT * FROM sites WHERE client_id = ? ORDER BY name', [$clientId]);
    $totalChecks = 0; $totalOk = 0; $respSum = 0; $respN = 0; $downMinutes = 0;
    foreach ($sites as &$s) {
        $row = q_one('SELECT SUM(checks) AS n, SUM(ok) AS up, SUM(response_sum) AS rs FROM site_days WHERE site_id = ? AND day BETWEEN ? AND ?', [$s['id'], $from, $to]);
        $s['checks'] = (int) ($row['n'] ?? 0);
        $s['uptime'] = $s['checks'] ? round(100 * $row['up'] / $s['checks'], 3) : null;
        $s['avg_ms'] = ($row['up'] ?? 0) > 0 ? (int) round($row['rs'] / $row['up']) : null;
        $s['days'] = [];
        foreach (q_all('SELECT day, checks, ok FROM site_days WHERE site_id = ? AND day BETWEEN ? AND ?', [$s['id'], $from, $to]) as $d) {
            $s['days'][$d['day']] = $d['checks'] ? 100 * $d['ok'] / $d['checks'] : null;
        }
        $s['incidents'] = q_all(
            'SELECT * FROM incidents WHERE site_id = ? AND started_at <= ? AND (resolved_at IS NULL OR resolved_at >= ?) ORDER BY started_at',
            [$s['id'], $to . ' 23:59:59', $from . ' 00:00:00']);
        $s['down_minutes'] = 0;
        foreach ($s['incidents'] as $inc) {
            $start = max($fromTs, strtotime($inc['started_at']));
            $end = min($toTs, $inc['resolved_at'] ? strtotime($inc['resolved_at']) : time());
            $s['down_minutes'] += max(0, intdiv($end - $start, 60));
        }
        $totalChecks += $s['checks']; $totalOk += (int) ($row['up'] ?? 0);
        $respSum += (int) ($row['rs'] ?? 0); $respN += (int) ($row['up'] ?? 0);
        $downMinutes += $s['down_minutes'];
    }
    unset($s);

    $siteIds = array_column($sites, 'id') ?: [0];
    $in = implode(',', array_map('intval', $siteIds));
    $maintenance = q_all(
        "SELECT m.*, s.name AS site_name FROM maintenance m LEFT JOIN sites s ON s.id = m.site_id
         WHERE m.starts_at <= ? AND m.ends_at >= ? AND (m.client_id = ? OR m.site_id IN ({$in}) OR (m.client_id IS NULL AND m.site_id IS NULL))
         ORDER BY m.starts_at", [$to . ' 23:59:59', $from . ' 00:00:00', $clientId]);
    $work = q_all('SELECT w.*, s.name AS site_name FROM work_log w LEFT JOIN sites s ON s.id = w.site_id WHERE w.client_id = ? AND w.done_on BETWEEN ? AND ? ORDER BY w.done_on', [$clientId, $from, $to]);

    return [
        'client' => $client,
        'period' => $period,
        'from' => $from,
        'to' => $to,
        'sites' => $sites,
        'uptime' => $totalChecks ? round(100 * $totalOk / $totalChecks, 3) : null,
        'avg_ms' => $respN ? (int) round($respSum / $respN) : null,
        'incident_count' => array_sum(array_map(fn ($s) => count($s['incidents']), $sites)),
        'down_minutes' => $downMinutes,
        'checks' => $totalChecks,
        'maintenance' => $maintenance,
        'work' => $work,
        'work_minutes' => array_sum(array_map(fn ($w) => (int) $w['minutes'], $work)),
        'wp_latest' => json_decode((string) setting('wp_latest'), true)['version'] ?? null,
    ];
}

/** Returns the report row for this client and month, creating it (with a secret link) if needed. */
function report_for(int $clientId, string $period): array
{
    $row = q_one('SELECT * FROM reports WHERE client_id = ? AND period = ?', [$clientId, $period]);
    if (!$row) {
        q('INSERT INTO reports (client_id, period, token, created_at) VALUES (?, ?, ?, ?)', [$clientId, $period, bin2hex(random_bytes(20)), now()]);
        $row = q_one('SELECT * FROM reports WHERE client_id = ? AND period = ?', [$clientId, $period]);
    }
    return $row;
}

/** Emails the report link and a short summary to the client's report recipients. */
function send_report(int $clientId, string $period): bool|string
{
    $client = q_one('SELECT * FROM clients WHERE id = ?', [$clientId]);
    $recipients = array_filter(array_map('trim', explode(',', (string) ($client['report_email'] ?? ''))), fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL));
    if (!$recipients) {
        return 'This client has no valid report email.';
    }
    $report = report_for($clientId, $period);
    $d = report_data($clientId, $period);
    $month = date('F Y', strtotime($period . '-01'));
    $lines = [
        "Hello" . ($client['contact_name'] ? ' ' . $client['contact_name'] : '') . ',',
        '',
        "Here is the {$month} report for your websites.",
        '',
        'Uptime: ' . ($d['uptime'] !== null ? fmt_pct($d['uptime']) : 'no data'),
        'Incidents: ' . $d['incident_count'] . ($d['down_minutes'] ? ' (' . fmt_minutes($d['down_minutes']) . ' of downtime)' : ''),
        'Average response time: ' . ($d['avg_ms'] !== null ? $d['avg_ms'] . ' ms' : 'no data'),
    ];
    if ($d['work']) {
        $lines[] = 'Maintenance work: ' . count($d['work']) . ' task(s)' . ($d['work_minutes'] ? ', ' . fmt_minutes($d['work_minutes']) : '');
    }
    $lines[] = '';
    $lines[] = 'Full report: ' . base_url('report.php?t=' . $report['token']);
    $lines[] = '';
    $lines[] = '— ' . (setting('report_signature') ?: (sk_config('app_name') ?: 'SiteKeeper'));
    $text = implode("\n", $lines);

    $errors = [];
    foreach ($recipients as $to) {
        $r = send_email($to, "{$client['name']} · website report for {$month}", $text);
        if ($r !== true) {
            $errors[] = "{$to}: {$r}";
        }
    }
    if ($errors) {
        return implode('; ', $errors);
    }
    q('UPDATE reports SET sent_at = ?, sent_to = ? WHERE id = ?', [now(), implode(', ', $recipients), $report['id']]);
    event(null, 'report', "Sent the {$month} report to {$client['name']} (" . implode(', ', $recipients) . ').');
    return true;
}

/** Called from cron: on the 1st (or the first run after it), send last month's reports. */
function send_due_reports(): void
{
    $period = date('Y-m', strtotime('first day of last month'));
    // Only clients that existed during that month, so a client added today does not get an empty report.
    $clients = q_all(
        'SELECT c.id FROM clients c LEFT JOIN reports r ON r.client_id = c.id AND r.period = ?
         WHERE c.report_enabled = 1 AND c.report_email IS NOT NULL AND c.report_email <> \'\' AND r.sent_at IS NULL
           AND c.created_at < ?', [$period, date('Y-m-01', strtotime('first day of this month'))]);
    foreach ($clients as $c) {
        // If sending fails (e.g. SMTP down), try again at most every 6 hours instead of every minute.
        $key = "report_try_{$c['id']}_{$period}";
        if (setting($key) && strtotime((string) setting($key)) > time() - 6 * 3600) {
            continue;
        }
        setting_set($key, now());
        $result = send_report((int) $c['id'], $period);
        if ($result !== true) {
            event(null, 'system', "Could not send the {$period} report for client #{$c['id']}: {$result}");
        }
    }
}

function fmt_pct(?float $pct): string
{
    if ($pct === null) {
        return '–';
    }
    if ($pct >= 100) {
        return '100%';
    }
    return rtrim(rtrim(number_format(floor($pct * 1000) / 1000, 3), '0'), '.') . '%';
}

function fmt_minutes(int $m): string
{
    if ($m < 60) {
        return $m . ' min';
    }
    $h = intdiv($m, 60);
    return $h . ' h' . ($m % 60 ? ' ' . ($m % 60) . ' min' : '');
}
