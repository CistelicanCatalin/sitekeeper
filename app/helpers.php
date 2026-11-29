<?php
declare(strict_types=1);

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $to): never
{
    header('Location: ' . $to);
    exit;
}

function flash(?string $message = null, string $type = 'ok'): ?array
{
    if ($message !== null) {
        $_SESSION['flash'] = ['message' => $message, 'type' => $type];
        return null;
    }
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function csrf_check(): void
{
    if (!hash_equals($_SESSION['csrf'] ?? '', (string) ($_POST['_csrf'] ?? ''))) {
        http_response_code(419);
        exit('Your session expired. Go back, reload the page and try again.');
    }
}

function days_until(?string $datetime): ?int
{
    if (!$datetime) {
        return null;
    }
    $diff = (new DateTime('today'))->diff(new DateTime(substr($datetime, 0, 10)));
    return (int) $diff->format('%r%a');
}

function ago(?string $datetime): string
{
    if (!$datetime) {
        return 'never';
    }
    $s = time() - strtotime($datetime);
    return match (true) {
        $s < 60 => 'just now',
        $s < 3600 => intdiv($s, 60) . ' min ago',
        $s < 86400 => intdiv($s, 3600) . ' h ago',
        default => intdiv($s, 86400) . ' days ago',
    };
}

function duration(?string $since): string
{
    if (!$since) {
        return '';
    }
    $s = max(0, time() - strtotime($since));
    return match (true) {
        $s < 3600 => max(1, intdiv($s, 60)) . ' min',
        $s < 86400 => intdiv($s, 3600) . ' h ' . intdiv($s % 3600, 60) . ' min',
        default => intdiv($s, 86400) . ' days',
    };
}

function host_of(string $url): string
{
    return strtolower((string) parse_url($url, PHP_URL_HOST));
}

/** Normalises user input like "example.com" into "https://example.com". */
function normalize_url(string $url): string
{
    $url = trim($url);
    if ($url !== '' && !preg_match('~^https?://~i', $url)) {
        $url = 'https://' . $url;
    }
    return $url;
}

function base_url(string $path = ''): string
{
    return rtrim((string) sk_config('base_url'), '/') . '/' . ltrim($path, '/');
}
