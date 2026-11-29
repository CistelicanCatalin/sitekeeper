<?php
declare(strict_types=1);

// Sends one alert to every channel that is configured in Settings.
// Returns a list of [channel => true|error message] so the UI can report test results.

function notify(string $subject, string $text, ?array $site = null): array
{
    $results = [];
    if (setting('email_to')) {
        $results['email'] = send_email(setting('email_to'), $subject, $text);
    }
    if (setting('telegram_token') && setting('telegram_chat_id')) {
        $results['telegram'] = send_telegram("<b>" . e($subject) . "</b>\n" . e($text));
    }
    if (setting('webhook_url')) {
        $results['webhook'] = send_webhook([
            'subject' => $subject,
            'message' => $text,
            'site' => $site ? ['id' => (int) $site['id'], 'name' => $site['name'], 'url' => $site['url']] : null,
            'sent_at' => date(DATE_ATOM),
        ]);
    }
    foreach ($results as $channel => $result) {
        if ($result !== true) {
            q('INSERT INTO events (site_id, type, message, created_at) VALUES (NULL, ?, ?, ?)', [
                'system', mb_substr("Could not send the {$channel} alert: {$result}", 0, 490), now(),
            ]);
        }
    }
    return $results;
}

function send_telegram(string $html): bool|string
{
    $ch = curl_init('https://api.telegram.org/bot' . setting('telegram_token') . '/sendMessage');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query([
            'chat_id' => setting('telegram_chat_id'),
            'text' => $html,
            'parse_mode' => 'HTML',
            'disable_web_page_preview' => 'true',
        ]),
    ]);
    $body = curl_exec($ch);
    $err = curl_error($ch);
    curl_close($ch);
    $data = json_decode((string) $body, true);
    return ($data['ok'] ?? false) ? true : ($data['description'] ?? $err ?: 'Telegram did not accept the message.');
}

function send_webhook(array $payload): bool|string
{
    $ch = curl_init(setting('webhook_url'));
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'User-Agent: ' . SK_USER_AGENT],
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
    ]);
    curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    return ($code >= 200 && $code < 300) ? true : ($err ?: "The webhook answered with HTTP {$code}.");
}

/** Sends through SMTP when it is configured, otherwise through PHP's mail(). */
function send_email(string $to, string $subject, string $text): bool|string
{
    $from = setting('email_from', 'sitekeeper@' . (host_of((string) sk_config('base_url')) ?: 'localhost'));
    $appName = (string) (sk_config('app_name') ?: 'SiteKeeper');
    $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    $headers = [
        'From' => '=?UTF-8?B?' . base64_encode($appName) . "?= <{$from}>",
        'MIME-Version' => '1.0',
        'Content-Type' => 'text/plain; charset=UTF-8',
        'Content-Transfer-Encoding' => 'base64',
    ];
    $body = chunk_split(base64_encode($text));

    if (!setting('smtp_host')) {
        $ok = @mail($to, $encodedSubject, $body, $headers);
        return $ok ? true : 'PHP mail() failed. Configure SMTP in Settings.';
    }
    try {
        smtp_send($from, $to, $encodedSubject, $headers, $body);
        return true;
    } catch (Throwable $e) {
        return $e->getMessage();
    }
}

/** Minimal SMTP client: SSL or STARTTLS, AUTH LOGIN, one recipient. */
function smtp_send(string $from, string $to, string $subject, array $headers, string $body): void
{
    $host = (string) setting('smtp_host');
    $port = (int) setting('smtp_port', '587');
    $secure = setting('smtp_secure', 'tls'); // tls (STARTTLS), ssl, none
    $remote = ($secure === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
    $fp = @stream_socket_client($remote, $errno, $errstr, 15);
    if (!$fp) {
        throw new RuntimeException("Could not connect to {$host}:{$port} ({$errstr}).");
    }
    stream_set_timeout($fp, 15);
    $read = function () use ($fp): string {
        $data = '';
        while (($line = fgets($fp, 515)) !== false) {
            $data .= $line;
            if (isset($line[3]) && $line[3] === ' ') {
                break;
            }
        }
        return $data;
    };
    $cmd = function (string $command, array $expect) use ($fp, $read): string {
        if ($command !== '') {
            fwrite($fp, $command . "\r\n");
        }
        $reply = $read();
        if (!in_array((int) substr($reply, 0, 3), $expect, true)) {
            $shown = str_starts_with($command, 'AUTH') || strlen($command) > 40 ? 'login' : $command;
            throw new RuntimeException("SMTP refused {$shown}: " . trim($reply));
        }
        return $reply;
    };
    $ehloHost = host_of((string) sk_config('base_url')) ?: 'localhost';
    $cmd('', [220]);
    $cmd("EHLO {$ehloHost}", [250]);
    if ($secure === 'tls') {
        $cmd('STARTTLS', [220]);
        if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
            throw new RuntimeException('Could not start TLS with the SMTP server.');
        }
        $cmd("EHLO {$ehloHost}", [250]);
    }
    if (setting('smtp_user')) {
        $cmd('AUTH LOGIN', [334]);
        $cmd(base64_encode((string) setting('smtp_user')), [334]);
        $cmd(base64_encode((string) setting('smtp_password')), [235]);
    }
    $cmd("MAIL FROM:<{$from}>", [250]);
    $cmd("RCPT TO:<{$to}>", [250, 251]);
    $cmd('DATA', [354]);
    $lines = ["To: <{$to}>", "Subject: {$subject}", 'Date: ' . date(DATE_RFC2822)];
    foreach ($headers as $k => $v) {
        $lines[] = "{$k}: {$v}";
    }
    $message = implode("\r\n", $lines) . "\r\n\r\n" . str_replace("\n.", "\n..", $body);
    $cmd($message . "\r\n.", [250]);
    $cmd('QUIT', [221, 250]);
    fclose($fp);
}
