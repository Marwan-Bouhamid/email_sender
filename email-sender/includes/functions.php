<?php

declare(strict_types=1);

use PHPMailer\PHPMailer\Exception as PHPMailerException;
use PHPMailer\PHPMailer\PHPMailer;

/**
 * Shared application helpers: bootstrap, sessions, CSRF, validation,
 * rate limiting, logging and the PHPMailer batch sender.
 */

if (!defined('DESKPOST_BOOTSTRAPPED')) {
    define('DESKPOST_BOOTSTRAPPED', true);

    error_reporting(E_ALL);
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');

    require_once __DIR__ . '/../vendor/autoload.php';

    $GLOBALS['deskpost_config'] = require __DIR__ . '/../config/mail.php';
}

/**
 * Read the application config, optionally with dot notation.
 *
 * @return mixed
 */
function app_config(?string $key = null)
{
    $config = $GLOBALS['deskpost_config'] ?? [];

    if ($key === null) {
        return $config;
    }

    $value = $config;
    foreach (explode('.', $key) as $segment) {
        if (!is_array($value) || !array_key_exists($segment, $value)) {
            return null;
        }
        $value = $value[$segment];
    }

    return $value;
}

function storage_path(array $config, string $file = ''): string
{
    $base = rtrim((string) ($config['app']['storage_path'] ?? dirname(__DIR__) . '/storage'), '/\\');

    return $file === '' ? $base : $base . DIRECTORY_SEPARATOR . $file;
}

function is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        return true;
    }

    return isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443;
}

function start_session(): void
{
    if (PHP_SAPI === 'cli' || session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');

    session_name('deskpost_session');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();
}

function security_headers(): void
{
    if (headers_sent()) {
        return;
    }

    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    header('X-Permitted-Cross-Domain-Policies: none');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');
    header(
        "Content-Security-Policy: default-src 'self'; base-uri 'self'; form-action 'self'; "
        . "frame-ancestors 'none'; img-src 'self' data:; font-src 'self'; style-src 'self'; "
        . "script-src 'self'; connect-src 'self'; object-src 'none'"
    );
}

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function csrf_is_valid(?string $token): bool
{
    return is_string($token)
        && $token !== ''
        && isset($_SESSION['csrf_token'])
        && is_string($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $token);
}

function rotate_csrf_token(): string
{
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    return $_SESSION['csrf_token'];
}

function json_response(array $payload, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, max-age=0');
    header('X-Content-Type-Options: nosniff');

    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Trim a single-line value and remove control characters.
 */
function clean_single_line(string $value): string
{
    $value = trim($value);
    $value = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value) ?? '';
    $value = preg_replace('/\s+/u', ' ', $value) ?? '';

    return trim($value);
}

/**
 * Trim a message while keeping meaningful line breaks and tabs.
 */
function clean_message(string $value): string
{
    $value = str_replace(["\r\n", "\r"], "\n", $value);
    $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value) ?? '';

    return trim($value);
}

function validate_email_address(string $email): ?string
{
    if ($email === '') {
        return 'Enter an email address.';
    }

    if (preg_match('/[\r\n]/', $email)) {
        return 'Email addresses cannot contain line breaks.';
    }

    if (mb_strlen($email) > 254) {
        return 'Email addresses can be at most 254 characters.';
    }

    if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        return 'Enter a valid email address, such as name@example.com.';
    }

    return null;
}

/**
 * Validate and de-duplicate the submitted recipient list.
 *
 * Error keys are the submitted row indexes, so the frontend can place each
 * message beside the field that caused it.
 *
 * @return array{emails: list<string>, errors: array<string, string>, filled: int}
 */
function parse_recipients(mixed $raw, array $config): array
{
    $max = (int) ($config['limits']['max_recipients'] ?? 25);
    $errors = [];
    $emails = [];
    $seen = [];
    $filled = 0;

    if (!is_array($raw)) {
        return [
            'emails' => [],
            'errors' => ['recipients' => 'Add at least one recipient.'],
            'filled' => 0,
        ];
    }

    foreach (array_values($raw) as $index => $value) {
        $email = is_string($value) ? trim($value) : '';

        if ($email === '') {
            continue;
        }

        $filled++;

        if ($filled > $max) {
            $errors['recipients'] = 'This batch allows at most ' . $max . ' recipients.';
            break;
        }

        $error = validate_email_address($email);
        if ($error !== null) {
            $errors[(string) $index] = $error;
            continue;
        }

        $key = strtolower($email);
        if (isset($seen[$key])) {
            $errors[(string) $index] = 'This address is already in the list.';
            continue;
        }

        $seen[$key] = true;
        $emails[] = $email;
    }

    if ($filled === 0) {
        $errors['recipients'] = 'Add at least one recipient.';
    }

    return [
        'emails' => $emails,
        'errors' => $errors,
        'filled' => $filled,
    ];
}

/**
 * @return array{0: string, 1: array<string, string>}
 */
function validate_subject(string $raw, array $config): array
{
    $max = (int) ($config['limits']['subject_max'] ?? 200);
    $errors = [];

    if (preg_match('/[\r\n]/', $raw)) {
        $errors['subject'] = 'The subject cannot contain line breaks.';
    }

    $value = clean_single_line($raw);

    if ($value === '') {
        $errors['subject'] = 'Add a subject.';
    } elseif (mb_strlen($value) > $max) {
        $errors['subject'] = 'The subject can be at most ' . $max . ' characters.';
    }

    return [$value, $errors];
}

/**
 * @return array{0: string, 1: array<string, string>}
 */
function validate_message(string $raw, array $config): array
{
    $max = (int) ($config['limits']['message_max'] ?? 10000);
    $value = clean_message($raw);
    $errors = [];

    if ($value === '') {
        $errors['message'] = 'Write a message.';
    } elseif (mb_strlen($value) > $max) {
        $errors['message'] = 'The message can be at most ' . number_format($max) . ' characters.';
    }

    return [$value, $errors];
}

function client_ip(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';

    return is_string($ip) && $ip !== '' ? $ip : 'unknown';
}

/**
 * @return array{allowed: bool, message: string, retry_after: int}
 */
function rate_limit_check(array $config, int $emailCount): array
{
    $path = storage_path($config, 'rate-limits.json');
    $now = time();
    $key = hash('sha256', client_ip());
    $limits = $config['limits'];

    $state = read_rate_state($path);
    if ($state === null) {
        log_event('error', 'Rate limit store is not readable or writable.');
        return [
            'allowed' => false,
            'message' => 'Sending is temporarily unavailable because the server cannot record the send limit.',
            'retry_after' => 60,
        ];
    }

    $entry = $state[$key] ?? ['batches' => [], 'emails' => [], 'last' => 0];
    $entry = prune_rate_entry($entry, $now);

    $cooldown = (int) ($limits['min_seconds_between_batches'] ?? 20);
    $last = (int) ($entry['last'] ?? 0);
    if ($cooldown > 0 && $last > 0 && ($now - $last) < $cooldown) {
        $wait = $cooldown - ($now - $last);

        return [
            'allowed' => false,
            'message' => 'Wait ' . $wait . ' second' . ($wait === 1 ? '' : 's') . ' before sending another batch.',
            'retry_after' => $wait,
        ];
    }

    $maxBatches = (int) ($limits['max_batches_per_hour'] ?? 5);
    if (count($entry['batches']) >= $maxBatches) {
        $oldest = (int) ($entry['batches'][0] ?? $now);
        $wait = max(1, 3600 - ($now - $oldest));

        return [
            'allowed' => false,
            'message' => 'This address has reached the hourly batch limit. Try again in ' . ceil($wait / 60) . ' minute(s).',
            'retry_after' => $wait,
        ];
    }

    $maxEmails = (int) ($limits['max_emails_per_hour'] ?? 100);
    $sentThisHour = 0;
    foreach ($entry['emails'] as $record) {
        $sentThisHour += (int) ($record['n'] ?? 0);
    }

    if ($sentThisHour + $emailCount > $maxEmails) {
        $oldest = (int) ($entry['emails'][0]['t'] ?? $now);
        $wait = max(1, 3600 - ($now - $oldest));

        return [
            'allowed' => false,
            'message' => 'This address has reached the hourly email limit. Try again in ' . ceil($wait / 60) . ' minute(s).',
            'retry_after' => $wait,
        ];
    }

    return ['allowed' => true, 'message' => '', 'retry_after' => 0];
}

function rate_limit_record(array $config, int $emailCount): void
{
    $path = storage_path($config, 'rate-limits.json');
    $now = time();
    $key = hash('sha256', client_ip());
    $state = read_rate_state($path);

    if ($state === null) {
        log_event('error', 'Rate limit record could not be written.');
        return;
    }

    $entry = $state[$key] ?? ['batches' => [], 'emails' => [], 'last' => 0];
    $entry = prune_rate_entry($entry, $now);
    $entry['batches'][] = $now;
    $entry['emails'][] = ['t' => $now, 'n' => $emailCount];
    $entry['last'] = $now;
    $state[$key] = $entry;

    $directory = dirname($path);
    if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) {
        log_event('error', 'Rate limit directory could not be created.');
        return;
    }

    $handle = @fopen($path, 'c+');
    if ($handle === false) {
        log_event('error', 'Rate limit file could not be opened for writing.');
        return;
    }

    if (flock($handle, LOCK_EX)) {
        ftruncate($handle, 0);
        rewind($handle);
        fwrite($handle, json_encode($state, JSON_PRETTY_PRINT) ?: '{}');
        fflush($handle);
        flock($handle, LOCK_UN);
    }

    fclose($handle);
}

/**
 * @return array<string, array{batches: list<int>, emails: list<array{t: int, n: int}>, last: int}>|null
 */
function read_rate_state(string $path): ?array
{
    $directory = dirname($path);
    if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) {
        return null;
    }

    $handle = @fopen($path, 'c+');
    if ($handle === false) {
        return null;
    }

    $state = [];
    if (flock($handle, LOCK_EX)) {
        rewind($handle);
        $contents = stream_get_contents($handle);
        if (is_string($contents) && trim($contents) !== '') {
            $decoded = json_decode($contents, true);
            if (is_array($decoded)) {
                $state = $decoded;
            }
        }
        flock($handle, LOCK_UN);
    }

    fclose($handle);

    return $state;
}

/**
 * @param array{batches?: list<int>, emails?: list<array{t: int, n: int}>, last?: int} $entry
 * @return array{batches: list<int>, emails: list<array{t: int, n: int}>, last: int}
 */
function prune_rate_entry(array $entry, int $now): array
{
    $cutoff = $now - 3600;

    $batches = array_values(array_filter(
        array_map('intval', $entry['batches'] ?? []),
        static fn (int $timestamp): bool => $timestamp > $cutoff
    ));

    $emails = array_values(array_filter(
        $entry['emails'] ?? [],
        static fn ($record): bool => is_array($record) && (int) ($record['t'] ?? 0) > $cutoff
    ));

    return [
        'batches' => $batches,
        'emails' => $emails,
        'last' => (int) ($entry['last'] ?? 0),
    ];
}

function smtp_is_configured(array $config): bool
{
    return (bool) ($config['smtp']['configured'] ?? false);
}

function smtp_provider_label(array $config): string
{
    $host = strtolower((string) ($config['smtp']['host'] ?? ''));

    if (str_contains($host, 'gmail')) {
        return 'Gmail SMTP';
    }
    if (str_contains($host, 'outlook') || str_contains($host, 'office365')) {
        return 'Outlook SMTP';
    }

    return 'Custom SMTP';
}

/**
 * Submit one separate email per recipient. A failure never stops the loop.
 *
 * @param list<string> $recipients
 * @return array{
 *   results: list<array{email: string, ok: bool, status: string, reason: string}>,
 *   submitted: int, failed: int, total: int
 * }
 */
function send_batch(array $recipients, string $subject, string $body, array $config): array
{
    $smtp = $config['smtp'];
    $limits = $config['limits'] ?? [];
    $maxSeconds = (int) ($limits['max_batch_seconds'] ?? 90);
    $startedAt = microtime(true);
    $results = [];

    $mail = new PHPMailer(true);
    $mail->isSMTP();
    $mail->Host = (string) $smtp['host'];
    $mail->Port = (int) $smtp['port'];
    $mail->SMTPAuth = (bool) $smtp['auth'];
    $mail->Username = (string) $smtp['username'];
    $mail->Password = (string) $smtp['password'];
    $mail->SMTPKeepAlive = (bool) ($smtp['keep_alive'] ?? true);
    $mail->Timeout = (int) ($smtp['timeout'] ?? 20);
    $mail->CharSet = PHPMailer::CHARSET_UTF8;
    $mail->SMTPDebug = 0;
    $mail->XMailer = 'Deskpost';
    $mail->WordWrap = 0;
    $mail->isHTML(false);

    if ($smtp['encryption'] === 'tls') {
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    } elseif ($smtp['encryption'] === 'ssl') {
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
    } else {
        $mail->SMTPSecure = '';
        $mail->SMTPAutoTLS = false;
    }

    $mail->setFrom((string) $smtp['from_address'], (string) $smtp['from_name']);
    $mail->Subject = $subject;
    $mail->Body = $body;

    try {
        foreach ($recipients as $email) {
            if ((microtime(true) - $startedAt) > $maxSeconds) {
                $results[] = [
                    'email' => $email,
                    'ok' => false,
                    'status' => 'failed',
                    'reason' => 'Sending stopped after the batch time limit. Try a smaller batch.',
                ];
                continue;
            }

            $mail->clearAllRecipients();
            $mail->addAddress($email);

            try {
                $mail->send();
                $results[] = [
                    'email' => $email,
                    'ok' => true,
                    'status' => 'submitted',
                    'reason' => 'Accepted by the SMTP server for delivery.',
                ];
            } catch (PHPMailerException $exception) {
                $detail = trim((string) $mail->ErrorInfo . ' ' . $exception->getMessage());
                $category = smtp_error_category($detail);
                $reason = friendly_smtp_error($category);

                log_event('warning', 'SMTP submission failed.', [
                    'recipient' => mask_email($email),
                    'category' => $category,
                    'detail' => $detail,
                ]);

                $results[] = [
                    'email' => $email,
                    'ok' => false,
                    'status' => 'failed',
                    'reason' => $reason,
                ];
            } catch (Throwable $exception) {
                log_event('error', 'Unexpected sender error.', [
                    'recipient' => mask_email($email),
                    'detail' => $exception->getMessage(),
                ]);

                $results[] = [
                    'email' => $email,
                    'ok' => false,
                    'status' => 'failed',
                    'reason' => 'The message could not be submitted because of a server error.',
                ];
            }
        }
    } finally {
        try {
            $mail->smtpClose();
        } catch (Throwable $exception) {
            log_event('warning', 'SMTP connection did not close cleanly.', [
                'detail' => $exception->getMessage(),
            ]);
        }
    }

    $submitted = count(array_filter($results, static fn (array $row): bool => $row['ok'] === true));

    return [
        'results' => $results,
        'submitted' => $submitted,
        'failed' => count($results) - $submitted,
        'total' => count($results),
    ];
}

function smtp_error_category(string $detail): string
{
    $text = strtolower($detail);

    if (preg_match('/authenticat|535|534|5\.7\.8|username and password|invalid login|credentials/', $text)) {
        return 'auth';
    }
    if (preg_match('/timed? ?out|timeout/', $text)) {
        return 'timeout';
    }
    if (preg_match('/connect|connection|network|getaddrinfo|stream_socket|certificate|ssl|tls/', $text)) {
        return 'connection';
    }
    if (preg_match('/recipient|550|551|552|553|554|mailbox|address rejected|not accepted/', $text)) {
        return 'recipient';
    }
    if (preg_match('/data|message|content|body|size/', $text)) {
        return 'message';
    }

    return 'unknown';
}

function friendly_smtp_error(string $category): string
{
    return match ($category) {
        'auth' => 'The SMTP server rejected the login. Check the SMTP username and app password.',
        'connection' => 'Could not reach the SMTP server. Check the host, port and network connection.',
        'timeout' => 'The SMTP server did not respond in time.',
        'recipient' => 'The mail server rejected this recipient address.',
        'message' => 'The mail server rejected the message content.',
        default => 'The mail server did not accept this message.',
    };
}

function mask_email(string $email): string
{
    $parts = explode('@', $email, 2);
    if (count($parts) !== 2) {
        return '***';
    }

    $local = $parts[0];
    $masked = mb_substr($local, 0, 1) . str_repeat('*', max(1, min(6, mb_strlen($local) - 1)));

    return $masked . '@' . $parts[1];
}

/**
 * Write a server-side event. Secrets are redacted before they reach the file.
 *
 * @param array<string, mixed> $context
 */
function log_event(string $level, string $message, array $context = []): void
{
    $config = app_config();
    $directory = storage_path($config, 'logs');

    if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) {
        error_log('[Deskpost] ' . $level . ': ' . $message);
        return;
    }

    $redacted = [];
    foreach ($context as $key => $value) {
        if (preg_match('/pass|secret|token|credential|auth/i', (string) $key)) {
            $redacted[$key] = '[redacted]';
            continue;
        }
        $redacted[$key] = $value;
    }

    $line = sprintf(
        "[%s] %s: %s %s\n",
        date('c'),
        strtoupper($level),
        $message,
        $redacted === [] ? '' : json_encode($redacted, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
    );

    @file_put_contents($directory . DIRECTORY_SEPARATOR . 'app.log', $line, FILE_APPEND | LOCK_EX);
}
