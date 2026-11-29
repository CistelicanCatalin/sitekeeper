<?php
declare(strict_types=1);

require __DIR__ . '/app/bootstrap.php';

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

if (!sk_config('db') || !db_installed()) {
    redirect('install.php');
}

start_session();
$page = (string) ($_GET['p'] ?? 'overview');
$post = $_SERVER['REQUEST_METHOD'] === 'POST';
if ($post) {
    csrf_check();
}
$in = fn (string $k, string $d = '') => trim((string) ($_POST[$k] ?? $d));
$sslWarn = (int) setting('ssl_warn_days', '14');
$domWarn = (int) setting('domain_warn_days', '30');
$wpLatest = json_decode((string) setting('wp_latest'), true)['version'] ?? null;

// ---------- login ----------
if ($page === 'login') {
    if (current_user()) {
        redirect('?p=overview');
    }
    $error = null;
    if ($post) {
        $result = attempt_login($in('email'), (string) ($_POST['password'] ?? ''));
        if ($result === true) {
            redirect('?p=overview');
        }
        $error = is_string($result) ? $result : 'Wrong email or password.';
    }
    render('login', ['error' => $error, 'email' => $_POST['email'] ?? ''], 'Log in');
}

$user = require_login();
$base = ['user' => $user, 'sslWarn' => $sslWarn, 'domWarn' => $domWarn, 'wpLatest' => $wpLatest];

if ($page === 'logout' && $post) {
    logout();
    redirect('?p=login');
}

// ---------- overview ----------
if ($page === 'overview' || $page === 'dashboard') {
    $sites = q_all('SELECT s.*, c.name AS client_name FROM sites s LEFT JOIN clients c ON c.id = s.client_id ORDER BY c.name IS NULL, c.name, s.name');
    foreach ($sites as &$s) {
        $s['days'] = uptime_days((int) $s['id'], 30);
        $s['uptime30'] = uptime((int) $s['id'], 30);
    }
    unset($s);
    render('overview', $base + [
        'sites' => $sites,
        'openIncidents' => q_all('SELECT i.*, s.name AS site_name, s.url FROM incidents i JOIN sites s ON s.id = i.site_id WHERE i.resolved_at IS NULL ORDER BY i.started_at DESC'),
        'maintenance' => q_all('SELECT m.*, c.name AS client_name, s.name AS site_name FROM maintenance m LEFT JOIN clients c ON c.id = m.client_id LEFT JOIN sites s ON s.id = m.site_id WHERE m.ends_at > NOW() ORDER BY m.starts_at LIMIT 5'),
        'expiring' => q_all(
            "SELECT id, name, 'SSL' AS what, ssl_expires_at AS at FROM sites WHERE ssl_expires_at IS NOT NULL AND ssl_expires_at <= NOW() + INTERVAL ? DAY
             UNION ALL SELECT id, name, 'Domain', domain_expires_at FROM sites WHERE domain_expires_at IS NOT NULL AND domain_expires_at <= NOW() + INTERVAL ? DAY
             ORDER BY at LIMIT 8", [$sslWarn, $domWarn]),
        'fleetUptime' => (function () {
            $r = q_one('SELECT SUM(checks) n, SUM(ok) up, SUM(response_sum) rs FROM site_days WHERE day > CURDATE() - INTERVAL 30 DAY');
            return ['pct' => $r && $r['n'] ? 100 * $r['up'] / $r['n'] : null, 'ms' => $r && $r['up'] ? (int) round($r['rs'] / $r['up']) : null];
        })(),
        'incidents30' => (int) q_val('SELECT COUNT(*) FROM incidents WHERE started_at > NOW() - INTERVAL 30 DAY'),
    ], 'Overview');
}

// ---------- sites ----------
if ($page === 'site-form') {
    $id = (int) ($_GET['id'] ?? 0);
    $site = $id ? q_one('SELECT * FROM sites WHERE id = ?', [$id]) : null;
    if ($id && !$site) {
        redirect('?p=overview');
    }
    $errors = [];
    $data = $site ?? ['name' => '', 'url' => '', 'check_interval' => 5, 'keyword' => '', 'active' => 1,
        'client_id' => (int) ($_GET['client'] ?? 0) ?: null, 'domain_manual' => 0, 'domain_expires_at' => null];
    if ($post) {
        $data = [
            'name' => $in('name'),
            'url' => normalize_url($in('url')),
            'client_id' => (int) $in('client_id') ?: null,
            'check_interval' => max(1, min(1440, (int) $in('check_interval', '5'))),
            'keyword' => $in('keyword') ?: null,
            'active' => isset($_POST['active']) ? 1 : 0,
            'domain_manual' => $in('domain_expires') !== '' ? 1 : 0,
            'domain_expires_at' => $in('domain_expires') !== '' ? date('Y-m-d 00:00:00', strtotime($in('domain_expires'))) : null,
        ];
        if (!filter_var($data['url'], FILTER_VALIDATE_URL) || !host_of($data['url'])) {
            $errors['url'] = 'Enter a full address, for example https://example.com';
        }
        if ($data['name'] === '') {
            $data['name'] = host_of($data['url']);
        }
        if (!$errors) {
            $cols = [$data['name'], $data['url'], $data['client_id'], $data['check_interval'], $data['keyword'], $data['active']];
            if ($site) {
                q('UPDATE sites SET name = ?, url = ?, client_id = ?, check_interval = ?, keyword = ?, active = ? WHERE id = ?', [...$cols, $id]);
                if ($site['url'] !== $data['url']) {
                    q("UPDATE sites SET ssl_checked_at = NULL, domain_checked_at = NULL, wp_checked_at = NULL, status = 'unknown', fail_count = 0 WHERE id = ?", [$id]);
                }
                flash('Saved.');
            } else {
                q('INSERT INTO sites (name, url, client_id, check_interval, keyword, active, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)', [...$cols, now()]);
                $id = (int) db()->lastInsertId();
            }
            if ($data['domain_manual']) {
                q('UPDATE sites SET domain_manual = 1, domain_expires_at = ?, domain_error = NULL WHERE id = ?', [$data['domain_expires_at'], $id]);
            } elseif ($site && $site['domain_manual']) {
                q('UPDATE sites SET domain_manual = 0, domain_expires_at = NULL, domain_checked_at = NULL WHERE id = ?', [$id]);
            }
            if (!$site) {
                run_due_checks($id);
                flash('Added and checked. Certificate, domain and WordPress details are filled in too.');
            }
            redirect('?p=site&id=' . $id);
        }
    }
    render('site_form', $base + ['site' => $site, 'data' => $data, 'errors' => $errors], $site ? 'Edit site' : 'Add a site');
}

if ($page === 'site') {
    $id = (int) ($_GET['id'] ?? 0);
    $site = q_one('SELECT s.*, c.name AS client_name FROM sites s LEFT JOIN clients c ON c.id = s.client_id WHERE s.id = ?', [$id]);
    if (!$site) {
        redirect('?p=overview');
    }
    $action = $_POST['action'] ?? '';
    if ($post && $action === 'check') {
        run_due_checks($id);
        flash('Checked just now.');
        redirect('?p=site&id=' . $id);
    }
    if ($post && $action === 'pause') {
        q('UPDATE sites SET active = 1 - active WHERE id = ?', [$id]);
        flash($site['active'] ? 'Monitoring paused.' : 'Monitoring resumed.');
        redirect('?p=site&id=' . $id);
    }
    if ($post && $action === 'delete') {
        q('DELETE FROM sites WHERE id = ?', [$id]);
        flash("Deleted {$site['name']} and its history.");
        redirect('?p=overview');
    }
    render('site', $base + [
        'site' => $site,
        'checks' => q_all('SELECT checked_at, ok, http_code, response_ms, ttfb_ms, error FROM checks WHERE site_id = ? AND checked_at >= NOW() - INTERVAL 24 HOUR ORDER BY checked_at', [$id]),
        'days' => uptime_days($id, 90),
        'uptimes' => ['today' => uptime($id, 1), '7 days' => uptime($id, 7), '30 days' => uptime($id, 30), '90 days' => uptime($id, 90)],
        'incidents' => q_all('SELECT * FROM incidents WHERE site_id = ? ORDER BY started_at DESC LIMIT 10', [$id]),
        'events' => q_all('SELECT * FROM events WHERE site_id = ? ORDER BY id DESC LIMIT 12', [$id]),
        'maint' => active_maintenance($site),
    ], $site['name']);
}

// ---------- clients ----------
if ($page === 'clients') {
    $clients = q_all(
        "SELECT c.*, COUNT(s.id) AS sites, SUM(s.active = 1 AND s.status = 'down') AS down
         FROM clients c LEFT JOIN sites s ON s.client_id = c.id GROUP BY c.id ORDER BY c.name");
    foreach ($clients as &$c) {
        $r = q_one('SELECT SUM(d.checks) n, SUM(d.ok) up FROM site_days d JOIN sites s ON s.id = d.site_id WHERE s.client_id = ? AND d.day > CURDATE() - INTERVAL 30 DAY', [$c['id']]);
        $c['uptime30'] = $r && $r['n'] ? 100 * $r['up'] / $r['n'] : null;
        $c['last_report'] = q_one('SELECT * FROM reports WHERE client_id = ? ORDER BY period DESC LIMIT 1', [$c['id']]);
    }
    unset($c);
    render('clients', $base + ['clients' => $clients, 'unassigned' => (int) q_val('SELECT COUNT(*) FROM sites WHERE client_id IS NULL')], 'Clients');
}

if ($page === 'client-form') {
    $id = (int) ($_GET['id'] ?? 0);
    $client = $id ? q_one('SELECT * FROM clients WHERE id = ?', [$id]) : null;
    $errors = [];
    $data = $client ?? ['name' => '', 'contact_name' => '', 'report_email' => '', 'report_enabled' => 1, 'status_enabled' => 0, 'status_slug' => '', 'status_title' => '', 'notes' => ''];
    if ($post && ($_POST['action'] ?? '') === 'delete' && $client) {
        q('DELETE FROM clients WHERE id = ?', [$id]);
        flash("Deleted {$client['name']}. Its sites stay, without a client.");
        redirect('?p=clients');
    }
    if ($post) {
        $data = [
            'name' => $in('name'), 'contact_name' => $in('contact_name') ?: null, 'report_email' => $in('report_email') ?: null,
            'report_enabled' => isset($_POST['report_enabled']) ? 1 : 0, 'status_enabled' => isset($_POST['status_enabled']) ? 1 : 0,
            'status_slug' => slugify($in('status_slug') ?: $in('name')), 'status_title' => $in('status_title') ?: null, 'notes' => $in('notes') ?: null,
        ];
        if ($data['name'] === '') {
            $errors['name'] = 'Give the client a name.';
        }
        foreach (array_filter(array_map('trim', explode(',', (string) $data['report_email']))) as $em) {
            if (!filter_var($em, FILTER_VALIDATE_EMAIL)) {
                $errors['report_email'] = "\"{$em}\" is not a valid email address.";
            }
        }
        if (q_val('SELECT id FROM clients WHERE status_slug = ? AND id <> ?', [$data['status_slug'], $id])) {
            $errors['status_slug'] = 'Another client already uses this address.';
        }
        if (!$errors) {
            $vals = [$data['name'], $data['contact_name'], $data['report_email'], $data['report_enabled'], $data['status_enabled'], $data['status_slug'], $data['status_title'], $data['notes']];
            if ($client) {
                q('UPDATE clients SET name = ?, contact_name = ?, report_email = ?, report_enabled = ?, status_enabled = ?, status_slug = ?, status_title = ?, notes = ? WHERE id = ?', [...$vals, $id]);
            } else {
                q('INSERT INTO clients (name, contact_name, report_email, report_enabled, status_enabled, status_slug, status_title, notes, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)', [...$vals, now()]);
                $id = (int) db()->lastInsertId();
            }
            flash('Saved.');
            redirect('?p=client&id=' . $id);
        }
    }
    render('client_form', $base + ['client' => $client, 'data' => $data, 'errors' => $errors], $client ? 'Edit client' : 'New client');
}

if ($page === 'client') {
    $id = (int) ($_GET['id'] ?? 0);
    $client = q_one('SELECT * FROM clients WHERE id = ?', [$id]);
    if (!$client) {
        redirect('?p=clients');
    }
    $action = $_POST['action'] ?? '';
    if ($post && $action === 'work') {
        if ($in('description') !== '') {
            q('INSERT INTO work_log (client_id, site_id, done_on, description, minutes, created_at) VALUES (?, ?, ?, ?, ?, ?)', [
                $id, (int) $in('site_id') ?: null, $in('done_on') ?: date('Y-m-d'), mb_substr($in('description'), 0, 490), (int) $in('minutes') ?: null, now()]);
            flash('Logged. It will appear in this month\'s report.');
        }
        redirect('?p=client&id=' . $id . '#work');
    }
    if ($post && $action === 'work-delete') {
        q('DELETE FROM work_log WHERE id = ? AND client_id = ?', [(int) $in('work_id'), $id]);
        redirect('?p=client&id=' . $id . '#work');
    }
    if ($post && $action === 'send-report') {
        $period = preg_match('~^\d{4}-\d{2}$~', $in('period')) ? $in('period') : date('Y-m', strtotime('first day of last month'));
        $r = send_report($id, $period);
        flash($r === true ? 'Report sent.' : 'Not sent: ' . $r, $r === true ? 'ok' : 'bad');
        redirect('?p=client&id=' . $id . '#reports');
    }
    $sites = q_all('SELECT * FROM sites WHERE client_id = ? ORDER BY name', [$id]);
    foreach ($sites as &$s) {
        $s['days'] = uptime_days((int) $s['id'], 30);
        $s['uptime30'] = uptime((int) $s['id'], 30);
    }
    unset($s);
    $months = [];
    for ($i = 0; $i < 6; $i++) {
        $p = date('Y-m', strtotime("first day of -{$i} month"));
        $months[$p] = q_one('SELECT * FROM reports WHERE client_id = ? AND period = ?', [$id, $p]);
    }
    render('client', $base + [
        'client' => $client,
        'sites' => $sites,
        'work' => q_all('SELECT w.*, s.name AS site_name FROM work_log w LEFT JOIN sites s ON s.id = w.site_id WHERE w.client_id = ? ORDER BY w.done_on DESC, w.id DESC LIMIT 30', [$id]),
        'months' => $months,
        'incidents' => q_all('SELECT i.*, s.name AS site_name FROM incidents i JOIN sites s ON s.id = i.site_id WHERE s.client_id = ? ORDER BY i.started_at DESC LIMIT 8', [$id]),
    ], $client['name']);
}

// ---------- incidents ----------
if ($page === 'incidents') {
    render('incidents', $base + [
        'open' => q_all('SELECT i.*, s.name AS site_name, s.url FROM incidents i JOIN sites s ON s.id = i.site_id WHERE i.resolved_at IS NULL ORDER BY i.started_at DESC'),
        'past' => q_all('SELECT i.*, s.name AS site_name, s.url FROM incidents i JOIN sites s ON s.id = i.site_id WHERE i.resolved_at IS NOT NULL ORDER BY i.started_at DESC LIMIT 100'),
    ], 'Incidents');
}

if ($page === 'incident') {
    $id = (int) ($_GET['id'] ?? 0);
    $inc = q_one('SELECT i.*, s.name AS site_name, s.url, s.status AS site_status, s.client_id FROM incidents i JOIN sites s ON s.id = i.site_id WHERE i.id = ?', [$id]);
    if (!$inc) {
        redirect('?p=incidents');
    }
    $action = $_POST['action'] ?? '';
    if ($post && $action === 'ack' && !$inc['acknowledged_at']) {
        q('UPDATE incidents SET acknowledged_at = ? WHERE id = ?', [now(), $id]);
        incident_update($id, 'acknowledged', 'Acknowledged by ' . $user['email'] . '. Reminders stopped.');
        flash('Acknowledged. No more reminders for this incident.');
    }
    if ($post && $action === 'update' && $in('message') !== '') {
        incident_update($id, 'update', $in('message'), isset($_POST['is_public']));
        flash(isset($_POST['is_public']) ? 'Update posted, also on the status page.' : 'Note added.');
    }
    if ($post && $action === 'details') {
        q('UPDATE incidents SET title = ?, root_cause = ?, is_public = ? WHERE id = ?', [$in('title') ?: 'Site unreachable', $in('root_cause') ?: null, isset($_POST['is_public']) ? 1 : 0, $id]);
        flash('Saved.');
    }
    if ($post && $action === 'resolve' && !$inc['resolved_at']) {
        q('UPDATE incidents SET resolved_at = ? WHERE id = ?', [now(), $id]);
        incident_update($id, 'resolved', 'Marked as resolved by hand.', true);
        flash('Resolved.');
    }
    if ($post) {
        redirect('?p=incident&id=' . $id);
    }
    render('incident', $base + [
        'inc' => $inc,
        'updates' => q_all('SELECT * FROM incident_updates WHERE incident_id = ? ORDER BY created_at, id', [$id]),
        'checks' => q_all('SELECT checked_at, ok, http_code, response_ms, ttfb_ms, error FROM checks WHERE site_id = ? AND checked_at BETWEEN ? - INTERVAL 2 HOUR AND COALESCE(?, NOW()) + INTERVAL 2 HOUR ORDER BY checked_at',
            [$inc['site_id'], $inc['started_at'], $inc['resolved_at']]),
    ], 'Incident #' . $id);
}

// ---------- maintenance ----------
if ($page === 'maintenance') {
    render('maintenance', $base + [
        'upcoming' => q_all('SELECT m.*, c.name AS client_name, s.name AS site_name FROM maintenance m LEFT JOIN clients c ON c.id = m.client_id LEFT JOIN sites s ON s.id = m.site_id WHERE m.ends_at > NOW() ORDER BY m.starts_at'),
        'past' => q_all('SELECT m.*, c.name AS client_name, s.name AS site_name FROM maintenance m LEFT JOIN clients c ON c.id = m.client_id LEFT JOIN sites s ON s.id = m.site_id WHERE m.ends_at <= NOW() ORDER BY m.starts_at DESC LIMIT 30'),
    ], 'Maintenance');
}

if ($page === 'maintenance-form') {
    $id = (int) ($_GET['id'] ?? 0);
    $m = $id ? q_one('SELECT * FROM maintenance WHERE id = ?', [$id]) : null;
    $errors = [];
    $start = date('Y-m-d\TH:00', strtotime('+1 hour'));
    $data = $m ?? ['title' => '', 'notes' => '', 'scope' => 'site', 'site_id' => (int) ($_GET['site'] ?? 0) ?: null, 'client_id' => null,
        'starts_at' => $start, 'ends_at' => date('Y-m-d\TH:00', strtotime($start . ' +1 hour')), 'is_public' => 1];
    if ($m) {
        $data['scope'] = $m['site_id'] ? 'site' : ($m['client_id'] ? 'client' : 'all');
    }
    if ($post && ($_POST['action'] ?? '') === 'delete' && $m) {
        q('DELETE FROM maintenance WHERE id = ?', [$id]);
        flash('Maintenance window removed.');
        redirect('?p=maintenance');
    }
    if ($post) {
        $scope = $in('scope', 'site');
        $data = ['title' => $in('title'), 'notes' => $in('notes') ?: null, 'scope' => $scope,
            'site_id' => $scope === 'site' ? ((int) $in('site_id') ?: null) : null, 'client_id' => $scope === 'client' ? ((int) $in('client_id') ?: null) : null,
            'starts_at' => $in('starts_at'), 'ends_at' => $in('ends_at'), 'is_public' => isset($_POST['is_public']) ? 1 : 0];
        if ($data['title'] === '') {
            $errors['title'] = 'Say what the maintenance is about, e.g. "WordPress and plugin updates".';
        }
        if (!strtotime($data['starts_at']) || !strtotime($data['ends_at']) || strtotime($data['ends_at']) <= strtotime($data['starts_at'])) {
            $errors['ends_at'] = 'The end has to come after the start.';
        }
        if ($scope === 'site' && !$data['site_id']) {
            $errors['site_id'] = 'Pick a site.';
        }
        if ($scope === 'client' && !$data['client_id']) {
            $errors['client_id'] = 'Pick a client.';
        }
        if (!$errors) {
            $vals = [$data['client_id'], $data['site_id'], $data['title'], $data['notes'], date('Y-m-d H:i:s', strtotime($data['starts_at'])), date('Y-m-d H:i:s', strtotime($data['ends_at'])), $data['is_public']];
            if ($m) {
                q('UPDATE maintenance SET client_id = ?, site_id = ?, title = ?, notes = ?, starts_at = ?, ends_at = ?, is_public = ? WHERE id = ?', [...$vals, $id]);
            } else {
                q('INSERT INTO maintenance (client_id, site_id, title, notes, starts_at, ends_at, is_public, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [...$vals, now()]);
            }
            flash('Scheduled. Alerts stay quiet for the affected sites during the window.');
            redirect('?p=maintenance');
        }
    }
    render('maintenance_form', $base + ['m' => $m, 'data' => $data, 'errors' => $errors, 'sites' => q_all('SELECT id, name FROM sites ORDER BY name')], $m ? 'Edit maintenance' : 'Schedule maintenance');
}

// ---------- event log ----------
if ($page === 'events') {
    render('events', $base + [
        'events' => q_all('SELECT e.*, s.name AS site_name FROM events e LEFT JOIN sites s ON s.id = e.site_id ORDER BY e.id DESC LIMIT 300'),
    ], 'Event log');
}

// ---------- settings ----------
if ($page === 'settings') {
    $fields = ['email_to', 'email_from', 'smtp_host', 'smtp_port', 'smtp_secure', 'smtp_user', 'telegram_token', 'telegram_chat_id',
        'webhook_url', 'ssl_warn_days', 'domain_warn_days', 'history_days', 'reminder_minutes', 'report_signature'];
    if ($post) {
        foreach ($fields as $f) {
            setting_set($f, $in($f));
        }
        if (($_POST['smtp_password'] ?? '') !== '') {
            setting_set('smtp_password', (string) $_POST['smtp_password']);
        }
        if (isset($_POST['smtp_password_clear'])) {
            setting_set('smtp_password', '');
        }
        if (!empty($_POST['new_password'])) {
            if (strlen((string) $_POST['new_password']) < 10) {
                flash('The new password needs at least 10 characters. Everything else was saved.', 'bad');
                redirect('?p=settings');
            }
            q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash((string) $_POST['new_password'], PASSWORD_DEFAULT), $user['id']]);
        }
        if (($_POST['action'] ?? '') === 'test') {
            $results = notify('TEST · ' . (sk_config('app_name') ?: 'SiteKeeper'), 'If you can read this, alerts reach you on this channel.');
            if (!$results) {
                flash('Saved. No alert channel is set up yet, so nothing was sent.', 'warn');
            } else {
                $_SESSION['test_results'] = $results;
            }
        } else {
            flash('Settings saved.');
        }
        redirect('?p=settings');
    }
    $values = [];
    foreach ($fields as $f) {
        $values[$f] = setting($f, '');
    }
    $tests = $_SESSION['test_results'] ?? null;
    unset($_SESSION['test_results']);
    render('preferences', $base + ['v' => $values, 'hasSmtpPassword' => setting('smtp_password') !== null, 'tests' => $tests, 'cronLast' => setting('cron_last_run')], 'Settings');
}

http_response_code(404);
render('notfound', $base, 'Not found');
