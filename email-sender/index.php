<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';

start_session();
security_headers();

$config = app_config();
$smtpReady = smtp_is_configured($config);
$provider = smtp_provider_label($config);
$warnings = $config['smtp']['warnings'] ?? [];
$envError = (string) ($config['app']['env_error'] ?? '');
$limits = $config['limits'];
$appName = (string) $config['app']['name'];
$csrfToken = csrf_token();

$maxRecipients = (int) $limits['max_recipients'];
$minCooldown = (int) $limits['min_seconds_between_batches'];
$subjectMax = (int) $limits['subject_max'];
$messageMax = (int) $limits['message_max'];
$fromAddress = (string) $config['smtp']['from_address'];
$fromName = (string) $config['smtp']['from_name'];

$sendDescribedBy = $smtpReady ? '' : ' aria-describedby="smtpNotice"';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($appName) ?>, send one message to many recipients</title>
    <meta name="description" content="Compose one message and send a separate SMTP copy to every recipient, with a per-address submission report.">
    <meta name="color-scheme" content="light">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<a class="skip-link" href="#compose">Skip to the composer</a>

<svg class="icon-sprite" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false">
    <symbol id="icon-envelope" viewBox="0 0 24 24">
        <path d="M3.5 6.5h17v11h-17z"/><path d="m4 7 8 6 8-6"/>
    </symbol>
    <symbol id="icon-check" viewBox="0 0 24 24">
        <path d="m5 12.5 4.5 4.5L19 7.5"/>
    </symbol>
    <symbol id="icon-alert" viewBox="0 0 24 24">
        <path d="M12 4.5 21 20H3z"/><path d="M12 10v4"/><path d="M12 17h.01"/>
    </symbol>
    <symbol id="icon-plus" viewBox="0 0 24 24">
        <path d="M12 5v14M5 12h14"/>
    </symbol>
    <symbol id="icon-trash" viewBox="0 0 24 24">
        <path d="M4 7h16"/><path d="M9 7V4.5h6V7"/><path d="M6.5 7l1 13h9l1-13"/><path d="M10 11v5M14 11v5"/>
    </symbol>
    <symbol id="icon-close" viewBox="0 0 24 24">
        <path d="m6 6 12 12M18 6 6 18"/>
    </symbol>
    <symbol id="icon-help" viewBox="0 0 24 24">
        <circle cx="12" cy="12" r="8.5"/><path d="M9.8 9.5a2.3 2.3 0 1 1 3.4 2c-.8.5-1.2 1-1.2 2"/><path d="M12 17h.01"/>
    </symbol>
    <symbol id="icon-send" viewBox="0 0 24 24">
        <path d="M4 11.5 20 4l-7.5 16-2-6.5z"/><path d="m10.5 13.5 4-4"/>
    </symbol>
    <symbol id="icon-ledger" viewBox="0 0 24 24">
        <path d="M6 3.5h12v17H6z"/><path d="M9 8h6M9 12h6M9 16h4"/>
    </symbol>
</svg>

<div class="app-shell">
    <header class="topbar">
        <div class="container topbar__inner">
            <a class="brand" href="./" aria-label="<?= e($appName) ?> home">
                <span class="brand__mark" aria-hidden="true">
                    <svg class="icon"><use href="#icon-envelope"></use></svg>
                </span>
                <span class="brand__name"><?= e($appName) ?></span>
            </a>
            <div class="topbar__actions">
                <?php if ($smtpReady): ?>
                    <span class="smtp-status smtp-status--ready">
                        <svg class="icon" aria-hidden="true"><use href="#icon-check"></use></svg>
                        <span><?= e($provider) ?> ready</span>
                    </span>
                <?php else: ?>
                    <span class="smtp-status smtp-status--off">
                        <svg class="icon" aria-hidden="true"><use href="#icon-alert"></use></svg>
                        <span>SMTP not configured</span>
                    </span>
                <?php endif; ?>
                <button class="btn btn--quiet btn--sm" type="button" data-open-dialog="setupDialog" aria-label="Open the setup guide">
                    <svg class="icon" aria-hidden="true"><use href="#icon-help"></use></svg>
                    <span>Setup guide</span>
                </button>
            </div>
        </div>
    </header>

    <main class="container page" id="main">
        <div class="page-head">
            <div>
                <h1>Compose a batch</h1>
                <p class="page-head__line">One subject, one message, a separate copy for each recipient.</p>
            </div>
            <p class="page-head__meta"><strong class="num"><?= $maxRecipients ?></strong> recipients per batch</p>
        </div>

        <?php if ($envError !== ''): ?>
            <div class="notice notice--error" role="alert">
                <svg class="icon notice__icon" aria-hidden="true"><use href="#icon-alert"></use></svg>
                <p><strong>Configuration file error.</strong> <?= e($envError) ?> <button class="link-btn" type="button" data-open-dialog="setupDialog">Review setup</button></p>
            </div>
        <?php endif; ?>

        <?php if (!$smtpReady): ?>
            <div class="notice notice--setup" id="smtpNotice" role="status">
                <svg class="icon notice__icon" aria-hidden="true"><use href="#icon-alert"></use></svg>
                <p><strong>SMTP is not configured.</strong> Add your mail credentials to <code>.env</code> and restart the server. <button class="link-btn" type="button" data-open-dialog="setupDialog">Open the setup steps</button></p>
            </div>
        <?php elseif ($warnings !== []): ?>
            <div class="notice notice--warning" id="smtpNotice" role="status">
                <svg class="icon notice__icon" aria-hidden="true"><use href="#icon-alert"></use></svg>
                <p><strong>Check the sender address.</strong> <?= e((string) $warnings[0]) ?> <button class="link-btn" type="button" data-open-dialog="setupDialog">Review setup</button></p>
            </div>
        <?php endif; ?>

        <noscript>
            <div class="notice notice--error">
                <svg class="icon notice__icon" aria-hidden="true"><use href="#icon-alert"></use></svg>
                <p>JavaScript is required to add recipients, validate the form and send a batch from this page.</p>
            </div>
        </noscript>

        <div class="workbench">
            <section class="compose sheet" id="compose" aria-labelledby="composeTitle">
                <h2 class="visually-hidden" id="composeTitle">Message composer</h2>

                <form id="composeForm" action="send.php" method="post" novalidate
                      data-max-recipients="<?= $maxRecipients ?>"
                      data-min-interval="<?= $minCooldown ?>"
                      data-subject-max="<?= $subjectMax ?>"
                      data-message-max="<?= $messageMax ?>"
                      data-smtp-ready="<?= $smtpReady ? '1' : '0' ?>">
                    <input type="hidden" name="csrf_token" id="csrfToken" value="<?= e($csrfToken) ?>">

                    <div class="notice notice--error form-alert" id="formAlert" role="alert" hidden>
                        <svg class="icon notice__icon" aria-hidden="true"><use href="#icon-alert"></use></svg>
                        <p id="formAlertText"></p>
                    </div>

                    <div class="compose__section" role="group" aria-labelledby="recipientsHeading">
                        <div class="section-head">
                            <h2 id="recipientsHeading">Recipients</h2>
                            <span class="section-head__count" id="recipientCount">0 addresses</span>
                        </div>
                        <p class="section-hint" id="recipientsHint">Each address receives its own copy. Recipients never see each other.</p>

                        <div class="recipients" id="recipients">
                            <?php for ($i = 1; $i <= 2; $i++): ?>
                                <div class="recipient" data-recipient>
                                    <div class="recipient__head">
                                        <label class="recipient__label" for="recipient-<?= $i ?>" data-recipient-label>Recipient <?= $i ?></label>
                                        <button class="icon-btn recipient__remove" type="button" data-remove-recipient aria-label="Remove recipient <?= $i ?>" hidden>
                                            <svg class="icon" aria-hidden="true"><use href="#icon-trash"></use></svg>
                                        </button>
                                    </div>
                                    <input class="input recipient__input"
                                           id="recipient-<?= $i ?>"
                                           name="recipients[]"
                                           type="email"
                                           inputmode="email"
                                           autocomplete="email"
                                           spellcheck="false"
                                           maxlength="254"
                                           placeholder="name@example.com"
                                           aria-describedby="recipient-<?= $i ?>-help">
                                    <p class="field__help" id="recipient-<?= $i ?>-help" data-recipient-help></p>
                                </div>
                            <?php endfor; ?>
                        </div>

                        <div class="recipients__actions">
                            <button class="btn btn--secondary btn--add" type="button" id="addRecipient">
                                <svg class="icon" aria-hidden="true"><use href="#icon-plus"></use></svg>
                                <span>Add recipient</span>
                            </button>
                            <p class="limit-note" id="recipientLimitNote">Up to <?= $maxRecipients ?> recipients per batch.</p>
                        </div>
                    </div>

                    <div class="compose__section" role="group" aria-labelledby="messageHeading">
                        <div class="section-head">
                            <h2 id="messageHeading">Message</h2>
                        </div>

                        <div class="field">
                            <div class="field__head">
                                <label for="subject">Subject</label>
                                <span class="counter num" id="subjectCounter">0 / <?= $subjectMax ?></span>
                            </div>
                            <input class="input"
                                   id="subject"
                                   name="subject"
                                   type="text"
                                   maxlength="<?= $subjectMax ?>"
                                   autocomplete="off"
                                   placeholder="March invoice reminder"
                                   aria-describedby="subjectHelp">
                            <p class="field__help" id="subjectHelp" aria-live="polite"></p>
                        </div>

                        <div class="field">
                            <div class="field__head">
                                <label for="message">Message</label>
                                <span class="counter num" id="messageCounter">0 / <?= $messageMax ?></span>
                            </div>
                            <textarea class="input textarea"
                                      id="message"
                                      name="message"
                                      rows="8"
                                      maxlength="<?= $messageMax ?>"
                                      aria-describedby="messageHelp"></textarea>
                            <p class="field__help" id="messageHelp">Plain text. Line breaks are kept and HTML is not rendered.</p>
                        </div>
                    </div>

                    <div class="compose__footer">
                        <p class="compose__note" id="sendNote">Nothing is sent until you confirm.</p>
                        <div class="compose__actions">
                            <button class="btn btn--secondary" type="button" id="clearForm">Clear form</button>
                            <button class="btn btn--primary" type="submit" id="sendButton"<?= $smtpReady ? '' : ' disabled' ?><?= $sendDescribedBy ?>>
                                <span class="btn__spinner" aria-hidden="true"></span>
                                <svg class="icon btn__icon" aria-hidden="true"><use href="#icon-send"></use></svg>
                                <span class="btn__label">Send emails</span>
                            </button>
                        </div>
                    </div>

                    <div class="send-progress" id="sendProgress" role="status" aria-live="polite" hidden>
                        <span class="send-progress__track" aria-hidden="true"><span class="send-progress__bar"></span></span>
                        <span class="send-progress__text" id="sendProgressText">Submitting emails through SMTP.</span>
                    </div>
                </form>
            </section>

            <aside class="rail" aria-label="Batch summary">
                <section class="queue sheet" aria-labelledby="queueHeading">
                    <div class="queue__head">
                        <h2 id="queueHeading">Dispatch queue</h2>
                        <span class="queue__count"><span class="num" id="queueCount">0</span> <span id="queueCountLabel">ready</span></span>
                    </div>
                    <p class="queue__hint">The exact list the server will process.</p>

                    <p class="queue__empty" id="queueEmpty">No addresses yet. Start typing and the queue fills here.</p>
                    <ol class="queue__list" id="queueList" tabindex="0" aria-label="Recipients in this batch"></ol>

                    <div class="queue__foot">
                        <div class="queue__fact">
                            <span class="queue__label">Per batch</span>
                            <span class="queue__value num"><?= $maxRecipients ?></span>
                        </div>
                        <div class="queue__fact">
                            <span class="queue__label">Cooldown</span>
                            <span class="queue__value num"><?= $minCooldown ?>s</span>
                        </div>
                    </div>
                </section>

                <section class="rail-note">
                    <h2>Submission, not delivery</h2>
                    <p>A message marked submitted was accepted by the SMTP server. The receiving inbox can still filter it afterward.</p>
                </section>

                <section class="rail-sender" aria-labelledby="senderHeading">
                    <h2 id="senderHeading">Sending as</h2>
                    <dl class="rail-sender__facts">
                        <div>
                            <dt>From</dt>
                            <dd><?= e($smtpReady ? $fromAddress : 'Not configured') ?></dd>
                        </div>
                        <div>
                            <dt>Server</dt>
                            <dd><?= e($provider) ?></dd>
                        </div>
                    </dl>
                </section>
            </aside>
        </div>

        <section class="report" id="report" aria-label="Delivery report">
            <div class="report__empty" id="reportEmpty">
                <div>
                    <h2>Delivery report</h2>
                    <p>Nothing has been sent in this session. After a batch, every address is listed with its SMTP submission status.</p>
                </div>
                <svg class="icon report__mark" aria-hidden="true"><use href="#icon-ledger"></use></svg>
            </div>

            <div id="reportBody" hidden>
                <div class="report__head">
                    <div>
                        <h2 id="reportTitle" tabindex="-1">Delivery report</h2>
                        <p class="report__time" id="reportTime"></p>
                    </div>
                    <button class="btn btn--secondary btn--sm" type="button" id="newBatchButton">New batch</button>
                </div>

                <div class="notice" id="reportNotice" role="status" hidden>
                    <span class="notice__icon" aria-hidden="true">
                        <svg class="icon"><use href="#icon-check" id="reportNoticeIcon"></use></svg>
                    </span>
                    <p id="reportNoticeText"></p>
                </div>

                <dl class="stats">
                    <div class="stats__item">
                        <dt>Recipients</dt>
                        <dd class="num" id="statTotal">0</dd>
                    </div>
                    <div class="stats__item">
                        <dt>Submitted</dt>
                        <dd class="num" id="statSubmitted">0</dd>
                    </div>
                    <div class="stats__item">
                        <dt>Failed</dt>
                        <dd class="num" id="statFailed">0</dd>
                    </div>
                </dl>

                <div class="table-wrap">
                    <table class="report-table">
                        <caption class="visually-hidden">Per-recipient SMTP submission status</caption>
                        <thead>
                            <tr>
                                <th scope="col">Recipient</th>
                                <th scope="col">Status</th>
                                <th scope="col">Detail</th>
                            </tr>
                        </thead>
                        <tbody id="reportRows"></tbody>
                    </table>
                </div>

                <p class="report__note">Submitted means the SMTP server accepted the message for delivery. It does not guarantee that it reached the inbox.</p>
            </div>
        </section>
    </main>

    <footer class="site-footer">
        <div class="container site-footer__inner">
            <p><?= e($appName) ?> sends through your own SMTP account. Credentials stay in <code>.env</code>.</p>
            <p>Built with PHP and PHPMailer.</p>
        </div>
    </footer>
</div>

<template id="recipientTemplate">
    <div class="recipient" data-recipient>
        <div class="recipient__head">
            <label class="recipient__label" data-recipient-label>Recipient</label>
            <button class="icon-btn recipient__remove" type="button" data-remove-recipient>
                <svg class="icon" aria-hidden="true"><use href="#icon-trash"></use></svg>
            </button>
        </div>
        <input class="input recipient__input" type="email" name="recipients[]" inputmode="email" autocomplete="email" spellcheck="false" maxlength="254" placeholder="name@example.com">
        <p class="field__help" data-recipient-help></p>
    </div>
</template>

<template id="queueRowTemplate">
    <li class="queue__item" data-queue-item>
        <span class="queue__address" data-queue-address></span>
        <span class="queue__status" data-queue-status></span>
    </li>
</template>

<template id="reportRowTemplate">
    <tr>
        <td class="report-table__email" data-report-email></td>
        <td class="report-table__status">
            <span class="status" data-report-status>
                <svg class="icon status__icon" aria-hidden="true"><use href="#icon-check" data-report-icon></use></svg>
                <span data-report-status-text></span>
            </span>
        </td>
        <td class="report-table__detail" data-report-detail></td>
    </tr>
</template>

<dialog class="dialog" id="sendDialog" aria-labelledby="sendDialogTitle" aria-describedby="sendDialogLine">
    <div class="dialog__body">
        <h2 class="dialog__title" id="sendDialogTitle">Send this batch?</h2>
        <p class="dialog__line" id="sendDialogLine">Each recipient gets a separate copy. No address is shared with the others.</p>
        <dl class="dialog__facts">
            <div>
                <dt>Recipients</dt>
                <dd class="num" id="confirmCount">0</dd>
            </div>
            <div>
                <dt>Subject</dt>
                <dd class="dialog__subject" id="confirmSubject"></dd>
            </div>
        </dl>
        <p class="dialog__note">This submits the messages to your SMTP server and cannot be undone.</p>
    </div>
    <div class="dialog__actions">
        <button class="btn btn--secondary" type="button" data-close-dialog>Cancel</button>
        <button class="btn btn--primary" type="button" id="confirmSend">Send emails</button>
    </div>
</dialog>

<dialog class="dialog" id="clearDialog" aria-labelledby="clearDialogTitle" aria-describedby="clearDialogLine">
    <div class="dialog__body">
        <h2 class="dialog__title" id="clearDialogTitle">Clear the form?</h2>
        <p class="dialog__line" id="clearDialogLine">Every address, the subject and the message will be removed. The last delivery report stays.</p>
    </div>
    <div class="dialog__actions">
        <button class="btn btn--secondary" type="button" data-close-dialog>Keep writing</button>
        <button class="btn btn--secondary dialog__danger" type="button" id="confirmClear">Clear form</button>
    </div>
</dialog>

<dialog class="dialog dialog--wide" id="setupDialog" aria-labelledby="setupTitle">
    <div class="dialog__body">
        <h2 class="dialog__title" id="setupTitle">Connect Gmail SMTP</h2>
        <p class="dialog__line">Credentials live in <code>.env</code> on the server. They are never sent to the browser.</p>
        <ol class="setup-steps">
            <li><strong>Turn on 2-Step Verification</strong> in your Google Account security settings.</li>
            <li><strong>Create an App Password</strong> for Mail. Google shows a 16-character password once.</li>
            <li><strong>Copy <code>.env.example</code> to <code>.env</code></strong> and fill in <code>MAIL_USERNAME</code> and <code>MAIL_PASSWORD</code>.</li>
            <li><strong>Restart the PHP server</strong> so the new environment is loaded.</li>
        </ol>
        <pre class="code-block"><code>MAIL_HOST=smtp.gmail.com
MAIL_PORT=587
MAIL_ENCRYPTION=tls
MAIL_USERNAME=you@gmail.com
MAIL_PASSWORD="your app password"</code></pre>
        <p class="dialog__note">Use the app password, not your Google password. README.md has the full walkthrough and troubleshooting.</p>
    </div>
    <div class="dialog__actions">
        <button class="btn btn--secondary" type="button" data-close-dialog>Close</button>
    </div>
</dialog>

<script src="assets/js/app.js" defer></script>
</body>
</html>
