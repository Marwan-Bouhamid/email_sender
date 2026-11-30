<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';

start_session();
security_headers();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    json_response([
        'ok' => false,
        'message' => 'This endpoint accepts POST requests only.',
    ], 405);
}

$config = app_config();

try {
    $submittedToken = isset($_POST['csrf_token']) && is_string($_POST['csrf_token'])
        ? $_POST['csrf_token']
        : '';

    if (!csrf_is_valid($submittedToken)) {
        json_response([
            'ok' => false,
            'message' => 'Your session expired. Reload the page and try again.',
        ], 403);
    }

    if (!smtp_is_configured($config)) {
        json_response([
            'ok' => false,
            'message' => 'SMTP is not configured. Add your mail credentials to .env and restart the server.',
        ], 503);
    }

    $subjectRaw = isset($_POST['subject']) && is_string($_POST['subject']) ? $_POST['subject'] : '';
    $messageRaw = isset($_POST['message']) && is_string($_POST['message']) ? $_POST['message'] : '';
    $recipientsRaw = $_POST['recipients'] ?? [];

    $parsed = parse_recipients($recipientsRaw, $config);
    [$subject, $subjectErrors] = validate_subject($subjectRaw, $config);
    [$message, $messageErrors] = validate_message($messageRaw, $config);

    $errors = $parsed['errors'] + $subjectErrors + $messageErrors;

    if ($errors !== []) {
        json_response([
            'ok' => false,
            'message' => 'Fix the highlighted fields and try again.',
            'errors' => $errors,
        ], 422);
    }

    $recipients = $parsed['emails'];
    $recipientCount = count($recipients);

    if ($recipientCount === 0) {
        json_response([
            'ok' => false,
            'message' => 'Add at least one recipient.',
            'errors' => ['recipients' => 'Add at least one recipient.'],
        ], 422);
    }

    $rate = rate_limit_check($config, $recipientCount);
    if (!$rate['allowed']) {
        json_response([
            'ok' => false,
            'message' => $rate['message'],
            'retry_after' => $rate['retry_after'],
        ], 429);
    }

    $batch = send_batch($recipients, $subject, $message, $config);
    rate_limit_record($config, $recipientCount);

    log_event('info', 'Batch processed.', [
        'total' => $batch['total'],
        'submitted' => $batch['submitted'],
        'failed' => $batch['failed'],
    ]);

    $newToken = rotate_csrf_token();

    $messageText = $batch['failed'] === 0
        ? 'All ' . $batch['total'] . ' message' . ($batch['total'] === 1 ? ' was' : 's were') . ' submitted to the SMTP server.'
        : ($batch['submitted'] > 0
            ? $batch['submitted'] . ' of ' . $batch['total'] . ' messages were submitted. ' . $batch['failed'] . ' failed.'
            : 'No messages were submitted. Review the failure details below.');

    json_response([
        'ok' => true,
        'message' => $messageText,
        'csrf_token' => $newToken,
        'completed_at' => date('c'),
        'summary' => [
            'total' => $batch['total'],
            'submitted' => $batch['submitted'],
            'failed' => $batch['failed'],
        ],
        'results' => $batch['results'],
    ]);
} catch (Throwable $exception) {
    log_event('error', 'Unhandled error while sending a batch.', [
        'detail' => $exception->getMessage(),
        'file' => $exception->getFile(),
        'line' => $exception->getLine(),
    ]);

    json_response([
        'ok' => false,
        'message' => 'The server could not process this batch. Check the server log and try again.',
    ], 500);
}
