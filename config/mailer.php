<?php

declare(strict_types=1);

require_once __DIR__ . '/database.php';

/*
 * Outgoing e-mail through Brevo's HTTP API (free plan: 300 e-mails a day).
 * Render's free plan blocks SMTP ports, so e-mail goes out over HTTPS instead.
 *
 * Environment:
 *   BREVO_API_KEY   API key from Brevo (SMTP & API > API keys)
 *   MAIL_FROM       sender address, verified in Brevo (Senders & IP)
 *   MAIL_FROM_NAME  sender name, defaults to "MS Barbearia"
 *   APP_URL         public address of the site, used in links
 *
 * On a local machine without BREVO_API_KEY, the message is saved as an HTML
 * file in the system temp folder (ms-barbearia-emails) instead of being sent.
 */

function msIsLocalRequest(): bool
{
    $host = strtolower(preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? '')));
    return in_array($host, ['localhost', '127.0.0.1', '[::1]'], true) || PHP_SAPI === 'cli';
}

/** Public address of the site, without a trailing slash. Never taken from the Host header in production. */
function msSiteUrl(): string
{
    $url = rtrim(env('APP_URL'), '/');
    if ($url !== '') {
        return $url;
    }
    if (msIsLocalRequest() && isset($_SERVER['HTTP_HOST'])) {
        return 'http://' . $_SERVER['HTTP_HOST'];
    }
    return 'https://ms-barbearia.onrender.com';
}

/** Sends an e-mail. Returns true when the provider accepted it. */
function msSendMail(string $toEmail, string $toName, string $subject, string $html, string $text): bool
{
    $apiKey = env('BREVO_API_KEY');
    if ($apiKey === '') {
        if (msIsLocalRequest()) {
            return msSaveMailLocally($toEmail, $subject, $html);
        }
        error_log('E-mail não enviado: BREVO_API_KEY não está configurada.');
        return false;
    }

    $from = env('MAIL_FROM');
    if ($from === '') {
        error_log('E-mail não enviado: MAIL_FROM não está configurado.');
        return false;
    }

    $payload = json_encode([
        'sender' => ['email' => $from, 'name' => env('MAIL_FROM_NAME', 'MS Barbearia')],
        'to' => [['email' => $toEmail, 'name' => $toName !== '' ? $toName : $toEmail]],
        'subject' => $subject,
        'htmlContent' => $html,
        'textContent' => $text,
    ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

    $headers = [
        'accept: application/json',
        'content-type: application/json',
        'api-key: ' . $apiKey,
    ];

    [$code, $body] = msHttpPost('https://api.brevo.com/v3/smtp/email', $headers, $payload);
    if ($code >= 200 && $code < 300) {
        return true;
    }
    error_log('Brevo recusou o e-mail (HTTP ' . $code . '): ' . substr((string) $body, 0, 300));
    return false;
}

/** @return array{0:int,1:string} status code and body */
function msHttpPost(string $url, array $headers, string $body): array
{
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 10,
        ]);
        $response = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        if ($response === false) {
            error_log('Falha ao chamar ' . $url . ': ' . curl_error($ch));
        }
        return [$code, (string) $response];
    }

    $context = stream_context_create(['http' => [
        'method' => 'POST',
        'header' => implode("\r\n", $headers),
        'content' => $body,
        'timeout' => 10,
        'ignore_errors' => true,
    ]]);
    $response = @file_get_contents($url, false, $context);
    $code = 0;
    foreach ($http_response_header ?? [] as $line) {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) {
            $code = (int) $m[1];
        }
    }
    return [$code, (string) $response];
}

function msSaveMailLocally(string $toEmail, string $subject, string $html): bool
{
    $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'ms-barbearia-emails';
    if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
        return false;
    }
    $file = $dir . DIRECTORY_SEPARATOR . date('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.html';
    $head = '<!-- Para: ' . htmlspecialchars($toEmail, ENT_QUOTES, 'UTF-8') . ' | Assunto: ' . htmlspecialchars($subject, ENT_QUOTES, 'UTF-8') . " -->\n";
    return file_put_contents($file, $head . $html) !== false;
}
