<?php
declare(strict_types=1);

// The individual checks. Each one talks to the outside world and returns plain data;
// deciding what to store and whom to alert happens in monitor.php.

const SK_USER_AGENT = 'SiteKeeper/' . SK_VERSION . ' (+https://github.com/CistelicanCatalin/sitekeeper)';

/**
 * Fetches several sites in parallel.
 * Returns [site_id => ['ok', 'http_code', 'response_ms', 'error', 'body']].
 */
function http_check_many(array $sites): array
{
    $multi = curl_multi_init();
    $handles = [];
    foreach ($sites as $site) {
        $ch = curl_init($site['url']);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 25,
            CURLOPT_USERAGENT => SK_USER_AGENT,
            CURLOPT_ENCODING => '',
            CURLOPT_HTTPHEADER => ['Accept: text/html,application/xhtml+xml,*/*;q=0.8', 'Cache-Control: no-cache'],
        ]);
        curl_setopt_array($ch, curl_tls_options());
        curl_multi_add_handle($multi, $ch);
        $handles[(int) $site['id']] = [$ch, $site];
    }
    // In multi mode curl_error() stays empty; the real result code arrives here.
    $curlCodes = [];
    do {
        $status = curl_multi_exec($multi, $running);
        while ($info = curl_multi_info_read($multi)) {
            $curlCodes[(int) $info['handle']] = $info['result'];
        }
        if ($running) {
            curl_multi_select($multi, 1.0);
        }
    } while ($running && $status === CURLM_OK);
    while ($info = curl_multi_info_read($multi)) {
        $curlCodes[(int) $info['handle']] = $info['result'];
    }

    $results = [];
    foreach ($handles as $id => [$ch, $site]) {
        $body = (string) curl_multi_getcontent($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $ms = (int) round(curl_getinfo($ch, CURLINFO_TOTAL_TIME) * 1000);
        $ttfb = (int) round(curl_getinfo($ch, CURLINFO_STARTTRANSFER_TIME) * 1000);
        $curlCode = $curlCodes[(int) $ch] ?? CURLE_OK;
        $error = $curlCode !== CURLE_OK ? describe_curl_error($curlCode, curl_strerror($curlCode)) : null;
        $ok = $error === null && $code >= 200 && $code < 400;
        if ($ok && !empty($site['keyword']) && mb_stripos($body, $site['keyword']) === false) {
            $ok = false;
            $error = 'The page loaded, but the text "' . $site['keyword'] . '" was not found.';
        } elseif (!$ok && $error === null) {
            $error = 'The server answered with HTTP ' . $code . '.';
        }
        $results[$id] = [
            'ok' => $ok,
            'http_code' => $code ?: null,
            'response_ms' => $code ? $ms : null,
            'ttfb_ms' => $code ? $ttfb : null,
            'error' => $error ? mb_substr($error, 0, 490) : null,
            'body' => substr($body, 0, 600000),
        ];
        curl_multi_remove_handle($multi, $ch);
        curl_close($ch);
    }
    curl_multi_close($multi);
    return $results;
}

/**
 * On Windows, PHP's curl often ships without a CA bundle; use the system's certificate
 * store there unless a bundle is configured. Linux hosts already have one.
 */
function curl_tls_options(): array
{
    if (PHP_OS_FAMILY === 'Windows' && !ini_get('curl.cainfo') && defined('CURLSSLOPT_NATIVE_CA')) {
        return [CURLOPT_SSL_OPTIONS => CURLSSLOPT_NATIVE_CA];
    }
    return [];
}

/** Turns curl's error codes into sentences a site owner understands. */
function describe_curl_error(int $code, string $fallback): string
{
    return match ($code) {
        CURLE_COULDNT_RESOLVE_HOST => 'The domain does not resolve (DNS).',
        CURLE_COULDNT_CONNECT => 'The server refused the connection.',
        CURLE_OPERATION_TIMEDOUT => 'No answer within 25 seconds (timeout).',
        CURLE_SSL_CONNECT_ERROR => 'The secure (HTTPS) connection could not be set up.',
        CURLE_PEER_FAILED_VERIFICATION => 'The SSL certificate is not valid for this address.',
        CURLE_TOO_MANY_REDIRECTS => 'The page redirects in a loop.',
        CURLE_GOT_NOTHING => 'The server closed the connection without answering.',
        default => ucfirst($fallback) . '.',
    };
}

/** Reads the certificate the server presents. Returns ['expires_at', 'issuer', 'error']. */
function ssl_check(string $host, int $port = 443): array
{
    $read = function (bool $verify) use ($host, $port): ?array {
        $ctx = stream_context_create(['ssl' => [
            'capture_peer_cert' => true,
            'verify_peer' => $verify,
            'verify_peer_name' => $verify,
            'SNI_enabled' => true,
            'peer_name' => $host,
        ]]);
        $fp = @stream_socket_client("ssl://{$host}:{$port}", $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
        if (!$fp) {
            return null;
        }
        $cert = stream_context_get_params($fp)['options']['ssl']['peer_certificate'] ?? null;
        fclose($fp);
        return $cert ? openssl_x509_parse($cert) : null;
    };

    $info = $read(true);
    $error = null;
    if (!$info) {
        $info = $read(false);
        $error = $info ? 'The certificate is not trusted or does not match this domain.' : 'Could not open an HTTPS connection.';
    }
    if (!$info) {
        return ['expires_at' => null, 'issuer' => null, 'error' => $error];
    }
    $issuer = $info['issuer']['O'] ?? $info['issuer']['CN'] ?? null;
    return [
        'expires_at' => date('Y-m-d H:i:s', (int) $info['validTo_time_t']),
        'issuer' => $issuer ? mb_substr((string) $issuer, 0, 180) : null,
        'error' => $error,
    ];
}

/** "www.shop.example.co.uk" -> "example.co.uk". Covers the common two-part suffixes. */
function registrable_domain(string $host): string
{
    $host = rtrim(strtolower($host), '.');
    $parts = explode('.', $host);
    if (count($parts) <= 2) {
        return $host;
    }
    $twoPart = ['co.uk', 'org.uk', 'ac.uk', 'gov.uk', 'me.uk', 'com.ro', 'org.ro', 'info.ro', 'nom.ro', 'firm.ro', 'store.ro',
        'www.ro', 'arts.ro', 'rec.ro', 'nt.ro', 'tm.ro', 'com.au', 'net.au', 'org.au', 'co.nz', 'com.br', 'co.jp', 'co.za',
        'com.tr', 'com.mx', 'co.in', 'com.pl', 'com.es', 'co.il', 'com.cn', 'com.sg', 'com.my'];
    $lastTwo = implode('.', array_slice($parts, -2));
    $take = in_array($lastTwo, $twoPart, true) ? 3 : 2;
    return implode('.', array_slice($parts, -$take));
}

/** Finds when the domain registration expires, via RDAP or, failing that, WHOIS. */
function domain_check(string $host): array
{
    $domain = registrable_domain($host);
    $tld = substr($domain, strrpos($domain, '.') + 1);

    $rdapBase = rdap_base_for($tld);
    if ($rdapBase) {
        $json = http_get_json(rtrim($rdapBase, '/') . '/domain/' . rawurlencode($domain));
        foreach ($json['events'] ?? [] as $ev) {
            if (($ev['eventAction'] ?? '') === 'expiration' && !empty($ev['eventDate'])) {
                return ['expires_at' => date('Y-m-d H:i:s', strtotime($ev['eventDate'])), 'error' => null];
            }
        }
    }

    // Some registries publish no expiry date and forbid automated WHOIS queries
    // (ROTLD for .ro among them), so those dates are entered by hand instead.
    if (in_array($tld, NO_AUTO_WHOIS, true)) {
        return ['expires_at' => null, 'error' => "The .{$tld} registry does not publish expiry dates. Enter the date by hand on the site's settings."];
    }
    $server = whois_server_for($tld);
    if ($server) {
        $text = whois_query($server, $domain);
        if ($text !== null && preg_match('~(?:Registry Expiry Date|Expiration Date|Expiry Date|Expires On|Expires|paid-till|Valid Until)\s*:\s*([0-9]{4}-[0-9]{2}-[0-9]{2}[0-9T:\.Z +-]*)~i', $text, $m)) {
            $ts = strtotime(trim($m[1]));
            if ($ts) {
                return ['expires_at' => date('Y-m-d H:i:s', $ts), 'error' => null];
            }
        }
    }
    return ['expires_at' => null, 'error' => 'The registry did not share an expiry date for ' . $domain . '.'];
}

function rdap_base_for(string $tld): ?string
{
    $cached = json_decode((string) setting('rdap_bootstrap'), true);
    if (!$cached || ($cached['fetched'] ?? 0) < time() - 7 * 86400) {
        $data = http_get_json('https://data.iana.org/rdap/dns.json');
        if ($data) {
            $map = [];
            foreach ($data['services'] ?? [] as [$tlds, $urls]) {
                foreach ($tlds as $t) {
                    $map[strtolower($t)] = $urls[0] ?? null;
                }
            }
            $cached = ['fetched' => time(), 'map' => $map];
            setting_set('rdap_bootstrap', json_encode($cached));
        }
    }
    return $cached['map'][$tld] ?? null;
}

const NO_AUTO_WHOIS = ['ro'];

function whois_server_for(string $tld): ?string
{
    $known = ['eu' => 'whois.eu', 'md' => 'whois.nic.md'];
    if (isset($known[$tld])) {
        return $known[$tld];
    }
    $iana = whois_query('whois.iana.org', $tld);
    return ($iana && preg_match('~^refer:\s*(\S+)~mi', $iana, $m)) ? $m[1] : null;
}

function whois_query(string $server, string $query): ?string
{
    $fp = @fsockopen($server, 43, $errno, $errstr, 10);
    if (!$fp) {
        return null;
    }
    stream_set_timeout($fp, 10);
    fwrite($fp, $query . "\r\n");
    $out = '';
    while (!feof($fp) && strlen($out) < 200000) {
        $chunk = fread($fp, 8192);
        if ($chunk === false || $chunk === '') {
            if (stream_get_meta_data($fp)['timed_out']) {
                break;
            }
            continue;
        }
        $out .= $chunk;
    }
    fclose($fp);
    return $out;
}

function http_get(string $url, int $timeout = 15): ?string
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 5,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_USERAGENT => SK_USER_AGENT,
        CURLOPT_ENCODING => '',
    ]);
    curl_setopt_array($ch, curl_tls_options());
    $body = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    return ($body !== false && $code >= 200 && $code < 300) ? (string) $body : null;
}

function http_get_json(string $url): ?array
{
    $body = http_get($url);
    $data = $body ? json_decode($body, true) : null;
    return is_array($data) ? $data : null;
}

/**
 * Detects WordPress from the outside. Returns the version, "hidden" when the site
 * runs WordPress but does not reveal its version, or null when it is not WordPress.
 */
function wordpress_check(string $url, string $homepageHtml): ?string
{
    if (preg_match('~<meta[^>]+name=["\']generator["\'][^>]+content=["\']WordPress\s*([0-9.]+)~i', $homepageHtml, $m)) {
        return $m[1];
    }
    $looksWp = str_contains($homepageHtml, '/wp-content/') || str_contains($homepageHtml, '/wp-includes/');
    if (!$looksWp) {
        return null;
    }
    $feed = http_get(rtrim($url, '/') . '/feed/');
    if ($feed && preg_match('~wordpress\.org/\?v=([0-9.]+)~i', $feed, $m)) {
        return $m[1];
    }
    return 'hidden';
}

/** Latest WordPress release, cached for 12 hours. */
function wordpress_latest(): ?string
{
    $cached = json_decode((string) setting('wp_latest'), true);
    if ($cached && ($cached['fetched'] ?? 0) > time() - 43200) {
        return $cached['version'];
    }
    $data = http_get_json('https://api.wordpress.org/core/version-check/1.7/');
    $version = $data['offers'][0]['current'] ?? null;
    if ($version) {
        setting_set('wp_latest', json_encode(['fetched' => time(), 'version' => $version]));
    }
    return $version ?? ($cached['version'] ?? null);
}
