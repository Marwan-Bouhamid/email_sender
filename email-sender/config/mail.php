<?php

declare(strict_types=1);

/**
 * Application and SMTP configuration.
 *
 * Every value comes from the environment (.env or real environment variables).
 * Nothing here is ever printed to the browser. The file returns plain arrays so
 * the rest of the application can consume it without a framework.
 */

$root = dirname(__DIR__);

if (is_file($root . '/vendor/autoload.php')) {
    require_once $root . '/vendor/autoload.php';
}

$envError = null;

if (class_exists(\Dotenv\Dotenv::class) && is_file($root . '/.env')) {
    try {
        \Dotenv\Dotenv::createImmutable($root)->safeLoad();
    } catch (Throwable $exception) {
        $envError = 'The .env file could not be read. Check its syntax; wrap values that contain spaces in double quotes.';
    }
}

$env = static function (string $key, ?string $default = null): ?string {
    $value = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);

    if ($value === false || $value === null) {
        return $default;
    }

    $value = trim((string) $value);

    return $value === '' ? $default : $value;
};

$envBool = static function (string $key, bool $default = false) use ($env): bool {
    $value = $env($key);

    if ($value === null) {
        return $default;
    }

    return filter_var($value, FILTER_VALIDATE_BOOLEAN);
};

$envInt = static function (string $key, int $default, int $min, int $max) use ($env): int {
    $value = $env($key);

    if ($value === null || !preg_match('/^\d+$/', $value)) {
        return $default;
    }

    return max($min, min($max, (int) $value));
};

$encryption = strtolower((string) $env('MAIL_ENCRYPTION', 'tls'));
if (!in_array($encryption, ['tls', 'ssl', 'none', ''], true)) {
    $encryption = 'tls';
}

$host = (string) $env('MAIL_HOST', 'smtp.gmail.com');
$port = $envInt('MAIL_PORT', 587, 1, 65535);
$username = (string) $env('MAIL_USERNAME', '');
$password = (string) $env('MAIL_PASSWORD', '');
$auth = $envBool('MAIL_SMTP_AUTH', true);
$fromAddress = (string) $env('MAIL_FROM_ADDRESS', $username);
$fromName = (string) $env('MAIL_FROM_NAME', 'Deskpost');

$placeholders = ['you@gmail.com', 'your 16 character app password'];
$hasPlaceholder = in_array(strtolower($username), $placeholders, true)
    || in_array(strtolower($password), $placeholders, true)
    || in_array(strtolower($fromAddress), $placeholders, true);

$smtpConfigured = $host !== ''
    && $port > 0
    && filter_var($fromAddress, FILTER_VALIDATE_EMAIL) !== false
    && (!$auth || ($username !== '' && $password !== ''))
    && !$hasPlaceholder;

$warnings = [];
if ($smtpConfigured && str_contains(strtolower($host), 'gmail') && strtolower($username) !== strtolower($fromAddress)) {
    $warnings[] = 'Gmail requires MAIL_FROM_ADDRESS to match MAIL_USERNAME.';
}

return [
    'app' => [
        'name' => (string) $env('APP_NAME', 'Deskpost'),
        'env' => (string) $env('APP_ENV', 'local'),
        'debug' => $envBool('APP_DEBUG', false),
        'timezone' => (string) $env('APP_TIMEZONE', 'UTC'),
        'url' => (string) $env('APP_URL', 'http://localhost:8000'),
        'root_path' => $root,
        'storage_path' => $root . '/storage',
        'env_error' => $envError,
    ],
    'smtp' => [
        'host' => $host,
        'port' => $port,
        'encryption' => $encryption,
        'username' => $username,
        'password' => $password,
        'auth' => $auth,
        'from_address' => $fromAddress,
        'from_name' => $fromName,
        'timeout' => $envInt('MAIL_TIMEOUT', 20, 5, 120),
        'keep_alive' => $envBool('MAIL_KEEP_ALIVE', true),
        'configured' => $smtpConfigured,
        'warnings' => $warnings,
    ],
    'limits' => [
        'max_recipients' => $envInt('MAX_RECIPIENTS', 25, 1, 100),
        'min_seconds_between_batches' => $envInt('MIN_SECONDS_BETWEEN_BATCHES', 20, 0, 3600),
        'max_batches_per_hour' => $envInt('MAX_BATCHES_PER_HOUR', 5, 1, 100),
        'max_emails_per_hour' => $envInt('MAX_EMAILS_PER_HOUR', 100, 1, 500),
        'max_batch_seconds' => $envInt('MAX_BATCH_SECONDS', 90, 10, 600),
        'subject_max' => 200,
        'message_max' => 10000,
    ],
];
