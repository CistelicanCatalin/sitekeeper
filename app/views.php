<?php
declare(strict_types=1);

// Rendering helpers shared by the admin pages, the public status page and reports.

function render(string $view, array $vars = [], string $title = '', string $layout = 'layout'): never
{
    extract($vars, EXTR_SKIP);
    ob_start();
    require __DIR__ . '/views/' . $view . '.php';
    $content = ob_get_clean();
    $user = $vars['user'] ?? null;
    require __DIR__ . '/views/' . $layout . '.php';
    exit;
}

/** [css class, label] for a site's current state. */
function site_state(array $site): array
{
    return match (true) {
        !$site['active'] => ['off', 'Paused'],
        $site['status'] === 'up' => ['up', 'Up'],
        $site['status'] === 'down' => ['down', 'Down'],
        default => ['wait', 'Pending'],
    };
}

/** Status dot + word, used everywhere a site's state is shown. */
function led(array $site, bool $withLabel = true): string
{
    [$cls, $label] = site_state($site);
    return '<span class="led ' . $cls . '"><i></i>' . ($withLabel ? e($label) : '') . '</span>';
}

/** Large round status icon for page headers. */
function orb(array $site): string
{
    [$cls] = site_state($site);
    $path = match ($cls) {
        'up' => 'M5 12.5l4.5 4.5L19 7.5',
        'down' => 'M7 7l10 10M17 7L7 17',
        'off' => 'M9 6v12M15 6v12',
        default => 'M12 7v5l3 2',
    };
    return '<span class="orb ' . $cls . '"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="' . $path . '"/></svg></span>';
}

/** Small line icons for the navigation. */
function icon(string $name): string
{
    $paths = [
        'overview' => '<path d="M3 12h4l2.5-6 4 12 3-9 2 3H22"/>',
        'clients' => '<circle cx="9" cy="8" r="3.2"/><path d="M3 19c.8-3.2 3.2-5 6-5s5.2 1.8 6 5"/><path d="M16 5.2a3 3 0 010 5.6M18 14.4c1.6.7 2.6 2.3 3 4.6"/>',
        'incidents' => '<path d="M12 4l9 16H3z"/><path d="M12 10v4M12 17.2v.3"/>',
        'maintenance' => '<path d="M14.5 6.5a4 4 0 00-5.3 5.3L4 17l3 3 5.2-5.2a4 4 0 005.3-5.3l-2.6 2.6-2.3-.7-.7-2.3z"/>',
        'events' => '<path d="M8 6h12M8 12h12M8 18h12"/><circle cx="4" cy="6" r=".6"/><circle cx="4" cy="12" r=".6"/><circle cx="4" cy="18" r=".6"/>',
        'settings' => '<circle cx="12" cy="12" r="3"/><path d="M12 2.8v2.4M12 18.8v2.4M4.2 7.5l2 1.2M17.8 15.3l2 1.2M4.2 16.5l2-1.2M17.8 8.7l2-1.2"/>',
    ];
    return '<svg viewBox="0 0 24 24" aria-hidden="true">' . ($paths[$name] ?? '') . '</svg>';
}

/** Tone class for an uptime percentage. */
function uptime_tone(?float $pct): string
{
    return match (true) {
        $pct === null => 'nil',
        $pct >= 99.9 => 'ok',
        $pct >= 99 => 'warn',
        default => 'bad',
    };
}

function uptime_num(?float $pct): string
{
    return '<span class="num t-' . uptime_tone($pct) . '">' . e(fmt_pct($pct)) . '</span>';
}

/** Strip of daily bars (oldest left). Each bar shows its date and uptime on hover. */
function day_bars(array $days, string $class = ''): string
{
    $out = '<div class="bars ' . e($class) . '" role="img" aria-label="Daily uptime, last ' . count($days) . ' days">';
    foreach ($days as $d) {
        // A single day is judged more leniently than a month: one short blip should not paint it red.
        $tone = $d['pct'] === null ? 'nil' : ($d['pct'] >= 99 ? 'ok' : ($d['pct'] >= 95 ? 'warn' : 'bad'));
        $tip = date('j M', strtotime($d['day'])) . ' · ' . ($d['pct'] === null ? 'no data' : fmt_pct($d['pct']));
        $out .= '<i class="t-' . $tone . '" title="' . e($tip) . '"></i>';
    }
    return $out . '</div>';
}

/** "412d" coloured by how close the date is. */
function expiry(?string $date, int $warnDays, ?string $error = null, string $prefix = ''): string
{
    $days = days_until($date);
    if ($days === null) {
        return '<span class="num t-nil" title="' . e($error ?? 'unknown') . '">' . e($prefix) . '—</span>';
    }
    $tone = $days <= 7 ? 'bad' : ($days <= $warnDays ? 'warn' : 'ok');
    $label = $days < 0 ? 'EXP' : $days . 'd';
    return '<span class="num t-' . $tone . '" title="' . e(date('j M Y', strtotime($date))) . '">' . e($prefix . $label) . '</span>';
}

function wp_badge(?string $version, ?string $latest): string
{
    if ($version === null) {
        return '<span class="num t-nil">—</span>';
    }
    if ($version === 'hidden') {
        return '<span class="num t-nil" title="WordPress, version hidden">WP ?</span>';
    }
    $old = $latest && version_compare($version, $latest, '<');
    return '<span class="num t-' . ($old ? 'warn' : 'ok') . '" title="' . e($old ? "{$latest} available" : 'Latest version') . '">WP ' . e($version) . '</span>';
}

function ms(?int $value): string
{
    if ($value === null) {
        return '<span class="num t-nil">—</span>';
    }
    $tone = $value < 800 ? 'ok' : ($value < 2000 ? 'warn' : 'bad');
    return '<span class="num t-' . $tone . '">' . e($value) . '<small>ms</small></span>';
}

/** Response-time chart for a list of checks (oldest first), with failures marked. */
function response_chart(array $checks, int $w = 960, int $h = 180): string
{
    if (count($checks) < 2) {
        return '<div class="empty-chart">Collecting data. The chart fills in as checks run.</div>';
    }
    $pad = ['l' => 44, 'r' => 10, 't' => 12, 'b' => 22];
    $t0 = strtotime($checks[0]['checked_at']);
    $t1 = max($t0 + 1, strtotime(end($checks)['checked_at']));
    $max = max(200, ...array_map(fn ($c) => (int) $c['response_ms'], $checks));
    $max = (int) (ceil($max / 200) * 200);
    $iw = $w - $pad['l'] - $pad['r']; $ih = $h - $pad['t'] - $pad['b'];
    $x = fn ($t) => round($pad['l'] + $iw * (strtotime($t) - $t0) / ($t1 - $t0), 1);
    $y = fn ($v) => round($pad['t'] + $ih - $ih * min($v, $max) / $max, 1);
    $total = []; $ttfb = []; $marks = '';
    foreach ($checks as $c) {
        if ($c['ok']) {
            $total[] = $x($c['checked_at']) . ',' . $y((int) $c['response_ms']);
            if ($c['ttfb_ms'] !== null) {
                $ttfb[] = $x($c['checked_at']) . ',' . $y((int) $c['ttfb_ms']);
            }
        } else {
            $marks .= '<rect x="' . ($x($c['checked_at']) - 1) . '" y="' . $pad['t'] . '" width="2" height="' . $ih . '" class="c-fail"><title>' . e(date('H:i', strtotime($c['checked_at'])) . ' · ' . ($c['error'] ?? 'failed')) . '</title></rect>';
        }
    }
    $grid = '';
    foreach ([0, .25, .5, .75, 1] as $f) {
        $gy = $y($max * $f);
        $grid .= '<line x1="' . $pad['l'] . '" x2="' . ($w - $pad['r']) . '" y1="' . $gy . '" y2="' . $gy . '" class="c-grid"/>'
            . '<text x="' . ($pad['l'] - 8) . '" y="' . ($gy + 3) . '" class="c-axis" text-anchor="end">' . (int) ($max * $f) . '</text>';
    }
    $hours = '';
    for ($t = (int) (ceil($t0 / 10800) * 10800); $t <= $t1; $t += 10800) {
        $hx = round($pad['l'] + $iw * ($t - $t0) / ($t1 - $t0), 1);
        $hours .= '<text x="' . $hx . '" y="' . ($h - 6) . '" class="c-axis" text-anchor="middle">' . date('H:i', $t) . '</text>';
    }
    $area = $total ? 'M' . explode(',', $total[0])[0] . ',' . ($pad['t'] + $ih) . ' L' . implode(' L', $total) . ' L' . explode(',', end($total))[0] . ',' . ($pad['t'] + $ih) . ' Z' : '';
    return '<svg class="chart" viewBox="0 0 ' . $w . ' ' . $h . '" role="img" aria-label="Response time">' . $grid . $hours
        . '<path d="' . $area . '" class="c-area"/>' . $marks
        . '<polyline points="' . implode(' ', $ttfb) . '" class="c-ttfb"/>'
        . '<polyline points="' . implode(' ', $total) . '" class="c-line"/></svg>';
}

function client_options(?int $selected, bool $allowNone = true): string
{
    $out = $allowNone ? '<option value="">— No client —</option>' : '';
    foreach (q_all('SELECT id, name FROM clients ORDER BY name') as $c) {
        $out .= '<option value="' . (int) $c['id'] . '"' . ((int) $selected === (int) $c['id'] ? ' selected' : '') . '>' . e($c['name']) . '</option>';
    }
    return $out;
}

function when(?string $datetime, string $format = 'j M H:i'): string
{
    return $datetime ? '<time datetime="' . e(date(DATE_ATOM, strtotime($datetime))) . '" title="' . e(date('j M Y, H:i', strtotime($datetime))) . '">' . e(date($format, strtotime($datetime))) . '</time>' : '—';
}

function incident_duration(array $inc): string
{
    $end = $inc['resolved_at'] ? strtotime($inc['resolved_at']) : time();
    return fmt_minutes(max(1, intdiv($end - strtotime($inc['started_at']), 60)));
}

function slugify(string $s): string
{
    $s = strtolower(trim((string) preg_replace('~[^A-Za-z0-9]+~', '-', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s) ?: $s), '-'));
    return $s !== '' ? $s : 'status';
}
