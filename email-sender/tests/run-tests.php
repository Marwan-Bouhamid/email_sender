<?php

declare(strict_types=1);

/**
 * Integration tests for validation, rate limiting and the SMTP batch sender.
 *
 * Start the test SMTP server first: php tests/fake-smtp.php
 * Then run: php tests/run-tests.php
 */

require_once __DIR__ . '/../includes/functions.php';

$config = require __DIR__ . '/../config/mail.php';

$testStorage = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'deskpost-tests-' . getmypid();
$config['app']['storage_path'] = $testStorage;
$config['smtp'] = [
    'host' => '127.0.0.1',
    'port' => 2525,
    'encryption' => 'none',
    'username' => '',
    'password' => '',
    'auth' => false,
    'from_address' => 'deskpost@example.com',
    'from_name' => 'Deskpost tests',
    'timeout' => 5,
    'keep_alive' => true,
    'configured' => true,
    'warnings' => [],
];
$config['limits']['max_recipients'] = 5;
$config['limits']['max_batch_seconds'] = 20;
$config['limits']['min_seconds_between_batches'] = 60;
$config['limits']['max_batches_per_hour'] = 5;
$config['limits']['max_emails_per_hour'] = 100;

$GLOBALS['deskpost_config'] = $config;

$passed = 0;
$failed = 0;

function check(string $label, bool $condition, string $detail = ''): void
{
    global $passed, $failed;

    if ($condition) {
        $passed++;
        fwrite(STDOUT, "PASS  {$label}\n");
        return;
    }

    $failed++;
    fwrite(STDOUT, "FAIL  {$label}" . ($detail !== '' ? "  ({$detail})" : '') . "\n");
}

// Validation.
check('valid address accepted', validate_email_address('ada@example.com') === null);
check('invalid address rejected', validate_email_address('not-an-email') !== null);
check('line break rejected', validate_email_address("ada@example.com\r\nBcc: x@example.com") !== null);

$parsed = parse_recipients(
    ['ada@example.com', 'grace@example.com', 'ADA@example.com', 'broken', '', 'linus@example.com'],
    $config
);
check('duplicate detected', isset($parsed['errors']['2']));
check('invalid row detected', isset($parsed['errors']['3']));
check('blank row ignored', !isset($parsed['errors']['4']));
check('unique addresses collected', count($parsed['emails']) === 3, 'got ' . count($parsed['emails']));

$tooMany = parse_recipients([
    'a@example.com', 'b@example.com', 'c@example.com', 'd@example.com',
    'e@example.com', 'f@example.com',
], $config);
check('batch limit enforced', isset($tooMany['errors']['recipients']));

[$subject, $subjectErrors] = validate_subject("Hello\r\nBcc: x@example.com", $config);
check('subject header injection rejected', isset($subjectErrors['subject']));

[$subject, $subjectErrors] = validate_subject('   ', $config);
check('empty subject rejected', isset($subjectErrors['subject']));

[$message, $messageErrors] = validate_message("  \n ", $config);
check('empty message rejected', isset($messageErrors['message']));

// Rate limiting.
$rate = rate_limit_check($config, 1);
check('first batch allowed', $rate['allowed'] === true);
rate_limit_record($config, 1);
$rate = rate_limit_check($config, 1);
check('cooldown enforced', $rate['allowed'] === false && $rate['retry_after'] > 0);

// Sending, including a recipient the server rejects.
$batch = send_batch(
    ['ada@example.com', 'fail@example.com', 'grace@example.com'],
    'Test batch',
    "Hello from the integration test.\n\nThis is plain text.",
    $config
);

check('three recipients processed', $batch['total'] === 3, 'got ' . $batch['total']);
check('two submitted', $batch['submitted'] === 2, 'got ' . $batch['submitted']);
check('one failed', $batch['failed'] === 1, 'got ' . $batch['failed']);
check('failure did not stop later recipients', $batch['results'][2]['ok'] === true);
check('failure reason is friendly', str_contains($batch['results'][1]['reason'], 'rejected'));

$allGood = send_batch(
    ['ada@example.com', 'grace@example.com'],
    'Second test batch',
    'A second plain text message.',
    $config
);
check('all-success batch submitted', $allGood['submitted'] === 2 && $allGood['failed'] === 0);

// Cleanup the temporary rate limit store.
$rateFile = $testStorage . DIRECTORY_SEPARATOR . 'rate-limits.json';
if (is_file($rateFile)) {
    @unlink($rateFile);
}

fwrite(STDOUT, "\n{$passed} passed, {$failed} failed\n");
exit($failed === 0 ? 0 : 1);
