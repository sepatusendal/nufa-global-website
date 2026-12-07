<?php
declare(strict_types=1);

/**
 * Contact-form relay.
 *
 * The page posts the lead here as JSON. This script forwards it to the Google Form (so responses keep
 * landing in the Google Sheet) and checks Google's answer, which a browser cannot do across origins.
 * If Google refuses the entry, or cannot be reached, the lead is emailed to info@ instead, so a changed
 * form field or a closed form no longer loses leads silently.
 *
 * Replies are JSON: {"ok":true} when the lead was delivered, {"ok":false,"error":"..."} otherwise.
 * error "delivery" means neither route worked; the page then tries the old browser-to-Google post.
 */

require_once __DIR__ . '/lib/ratelimit.php';

const GFORM_ACTION = 'https://docs.google.com/forms/d/e/1FAIpQLSeMpeguYKku3eV5gwkPiqJTHhLPUtqBGFvv7dIiLC0PnTb4hA/formResponse';
const GFORM_ENTRIES = [
    'name' => 'entry.191453223',
    'school' => 'entry.1674040051',
    'email' => 'entry.838742538',
    'phone' => 'entry.1059957012',
    'interest' => 'entry.563354993',
    'message' => 'entry.1179613016',
];
const NOTIFY_TO = 'info@nufaglobaledu.com';
const RATE_BUCKET = 'contact-form';
const RATE_MAX = 5;        // submissions ...
const RATE_WINDOW = 600;   // ... per 10 minutes per IP

function respond(int $status, array $body): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($body);
    exit;
}

function clean(string $value, int $max, bool $keepNewlines = false): string
{
    $value = trim($value);
    $pattern = $keepNewlines ? '/[\x00-\x09\x0B\x0C\x0E-\x1F\x7F]/' : '/[\x00-\x1F\x7F]/';
    $value = (string) preg_replace($pattern, ' ', $value);
    if (function_exists('mb_substr')) {
        return mb_substr($value, 0, $max, 'UTF-8');
    }
    return substr($value, 0, $max);
}

function post_to_google(array $fields): bool
{
    $data = [];
    foreach (GFORM_ENTRIES as $key => $entry) {
        $data[$entry] = $fields[$key];
    }
    $body = http_build_query($data, '', '&', PHP_QUERY_RFC3986);

    if (function_exists('curl_init')) {
        $ch = curl_init(GFORM_ACTION);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
        ]);
        curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return $status >= 200 && $status < 400;
    }

    $context = stream_context_create(['http' => [
        'method' => 'POST',
        'header' => "Content-Type: application/x-www-form-urlencoded\r\n",
        'content' => $body,
        'timeout' => 10,
        'ignore_errors' => true,
        'follow_location' => 0,
    ]]);
    $result = @file_get_contents(GFORM_ACTION, false, $context);
    if ($result === false || empty($http_response_header[0])) {
        return false;
    }
    return (bool) preg_match('#^HTTP/\S+\s+[23]\d\d#', $http_response_header[0]);
}

function send_fallback_mail(array $f): bool
{
    $subject = 'Konsultasi Program (website) — ' . ($f['school'] !== '' ? $f['school'] : $f['name']);
    $lines = [
        'Lead ini masuk lewat formulir website, tetapi tidak bisa disimpan ke Google Form. Mohon dicatat manual.',
        '',
        'Nama: ' . $f['name'],
        'Sekolah/Institusi: ' . $f['school'],
        'Email: ' . $f['email'],
        'No. HP/WA: ' . $f['phone'],
        'Program yang diminati: ' . $f['interest'],
        'Bahasa halaman: ' . $f['lang'],
        '',
        'Pesan:',
        $f['message'],
    ];
    $headers = [
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'From: NUFA Website <' . NOTIFY_TO . '>',
        'Reply-To: ' . $f['email'], // already validated as a single plain address
    ];
    return @mail(NOTIFY_TO, '=?UTF-8?B?' . base64_encode($subject) . '?=', implode("\r\n", $lines), implode("\r\n", $headers));
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    respond(405, ['ok' => false, 'error' => 'method']);
}

// Same-origin only: a form on someone else's site must not be able to push leads through here.
$origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
if ($origin !== '') {
    $originHost = (string) parse_url($origin, PHP_URL_HOST);
    $ownHost = (string) preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? ''));
    if (strcasecmp($originHost, $ownHost) !== 0) {
        respond(403, ['ok' => false, 'error' => 'origin']);
    }
}

$raw = (string) file_get_contents('php://input', false, null, 0, 20001);
if ($raw === '' || strlen($raw) > 20000) {
    respond(400, ['ok' => false, 'error' => 'invalid']);
}
$in = json_decode($raw, true);
if (!is_array($in)) {
    respond(400, ['ok' => false, 'error' => 'invalid']);
}

// Hidden "Website" field: only bots fill it in. Say "ok" and drop it.
if (trim((string) ($in['website'] ?? '')) !== '') {
    respond(200, ['ok' => true]);
}

$fields = [
    'name' => clean((string) ($in['name'] ?? ''), 120),
    'school' => clean((string) ($in['school'] ?? ''), 160),
    'email' => clean((string) ($in['email'] ?? ''), 160),
    'phone' => clean((string) ($in['phone'] ?? ''), 25),
    'interest' => clean((string) ($in['interest'] ?? ''), 80),
    'message' => clean((string) ($in['message'] ?? ''), 3000, true),
    'lang' => (($in['lang'] ?? '') === 'en') ? 'en' : 'id',
];

if (
    $fields['name'] === ''
    || !filter_var($fields['email'], FILTER_VALIDATE_EMAIL)
    || !preg_match('/^[0-9+\-\s().]{6,25}$/', $fields['phone'])
) {
    respond(400, ['ok' => false, 'error' => 'invalid']);
}
if (($in['consent'] ?? false) !== true) {
    respond(400, ['ok' => false, 'error' => 'consent']);
}

if (rl_blocked(RATE_BUCKET, RATE_MAX, RATE_WINDOW)) {
    respond(429, ['ok' => false, 'error' => 'rate']);
}
rl_hit(RATE_BUCKET, RATE_WINDOW);

if (post_to_google($fields)) {
    respond(200, ['ok' => true, 'via' => 'google']);
}
if (send_fallback_mail($fields)) {
    respond(200, ['ok' => true, 'via' => 'email']);
}
respond(502, ['ok' => false, 'error' => 'delivery']);
