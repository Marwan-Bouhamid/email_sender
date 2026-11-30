# Deskpost

Deskpost is a small, self-hosted bulk email sender built with PHP 8 and PHPMailer. You write one subject and one plain-text message, add recipients, and Deskpost submits a separate copy to each address through your own SMTP account.

There is no database. A delivery report shows the SMTP submission result for every address, and a failure on one address does not stop the rest of the batch.

> **Submitted is not delivered.** A message marked “Submitted” was accepted by the SMTP server for delivery. The receiving mailbox can still filter, delay or reject it afterward.

## What is included

- One shared subject and message, with a separate email copy per recipient.
- Two recipient fields by default, plus **Add recipient** and remove controls.
- Client-side and server-side email validation, duplicate detection, and a 25-recipient default limit.
- A live dispatch queue that shows each address as ready, in flight, submitted or failed.
- A confirmation dialog before sending, a loading state, and protection against double submission.
- A per-recipient delivery report with totals, status, failure reason and completion time.
- SMTP credentials kept in `.env`, never sent to the browser.
- CSRF protection, server-side sanitization, security headers, and file-based per-IP rate limits.
- Plain-text messages only; HTML is not rendered.
- No database, no framework, and no build step.

## Requirements

- PHP **8.0 or newer**
- Composer
- PHP extensions: `openssl` and `mbstring`
- A Gmail account with 2-Step Verification, or another SMTP provider
- A modern browser

Check PHP and its extensions:

```powershell
php -v
php -m
```

`openssl` and `mbstring` should appear in the extension list.

## Project structure

```text
email-sender/
├─ assets/
│  ├─ css/
│  │  ├─ base.css
│  │  ├─ style.css
│  │  └─ tokens.css
│  ├─ fonts/
│  └─ js/
│     └─ app.js
├─ config/
│  └─ mail.php
├─ includes/
│  └─ functions.php
├─ storage/
│  ├─ .gitignore
│  └─ .htaccess
├─ tests/
│  ├─ fake-smtp.php
│  └─ run-tests.php
├─ vendor/                  # installed by Composer
├─ .env.example
├─ .gitignore
├─ .htaccess
├─ composer.json
├─ composer.lock
├─ index.php
├─ router.php
├─ send.php
└─ README.md
```

`vendor/`, `.env` and runtime files in `storage/` are not meant to be committed.

## Installation

Open a terminal in the project folder:

```powershell
cd C:\Users\hp\Desktop\emails_project\email-sender
composer install
```

If Composer is not installed yet, install it from <https://getcomposer.org/download/> or use the Windows installer.

Copy the environment template:

```powershell
Copy-Item .env.example .env
```

Open `.env` in an editor and fill in your SMTP details. Do not commit `.env`.

## Gmail SMTP setup

Gmail requires an **App Password**. Your normal Google password will not work.

1. Sign in to your Google Account.
2. Open **Security** and turn on **2-Step Verification** if it is not already on.
3. Open **App passwords** (search for “App passwords” in Google Account settings).
4. Create an app password for **Mail**.
5. Copy the 16-character password Google shows.
6. Put your Gmail address in both `MAIL_USERNAME` and `MAIL_FROM_ADDRESS`.
7. Paste the app password into `MAIL_PASSWORD`, wrapped in double quotes.

Gmail displays App Passwords with spaces. Keep the spaces and quote the value, otherwise the `.env` parser will reject it.

Example `.env` for Gmail:

```dotenv
APP_NAME=Deskpost
APP_ENV=local
APP_DEBUG=false
APP_TIMEZONE=UTC
APP_URL=http://localhost:8000

MAIL_HOST=smtp.gmail.com
MAIL_PORT=587
MAIL_ENCRYPTION=tls
MAIL_USERNAME=you@gmail.com
MAIL_PASSWORD="abcd efgh ijkl mnop"
MAIL_FROM_ADDRESS=you@gmail.com
MAIL_FROM_NAME=Deskpost
MAIL_SMTP_AUTH=true
MAIL_TIMEOUT=20
MAIL_KEEP_ALIVE=true

MAX_RECIPIENTS=25
MIN_SECONDS_BETWEEN_BATCHES=20
MAX_BATCHES_PER_HOUR=5
MAX_EMAILS_PER_HOUR=100
MAX_BATCH_SECONDS=90
```

`MAIL_FROM_ADDRESS` must match `MAIL_USERNAME` for Gmail. Deskpost shows a warning on the page if they differ.

### Using another SMTP provider

Set `MAIL_HOST`, `MAIL_PORT`, `MAIL_ENCRYPTION` and the credentials supplied by your provider. Common combinations:

| Provider | Host | Port | Encryption |
| --- | --- | --- | --- |
| Gmail | `smtp.gmail.com` | `587` | `tls` |
| Gmail (SSL) | `smtp.gmail.com` | `465` | `ssl` |
| Outlook / Microsoft 365 | `smtp.office365.com` | `587` | `tls` |
| Local test server | `127.0.0.1` | `2525` | `none` |

If your provider does not require authentication, set `MAIL_SMTP_AUTH=false` and leave `MAIL_USERNAME` and `MAIL_PASSWORD` empty.

## Configuration reference

| Variable | Default | Purpose |
| --- | --- | --- |
| `APP_NAME` | `Deskpost` | Product name shown in the page and browser title. |
| `APP_ENV` | `local` | Environment label for your own reference. |
| `APP_DEBUG` | `false` | Kept off; raw errors are not shown in the browser. |
| `APP_TIMEZONE` | `UTC` | Timezone used for timestamps. |
| `APP_URL` | `http://localhost:8000` | Public URL of the app. |
| `MAIL_HOST` | `smtp.gmail.com` | SMTP server hostname. |
| `MAIL_PORT` | `587` | SMTP server port. |
| `MAIL_ENCRYPTION` | `tls` | `tls`, `ssl`, or `none`. |
| `MAIL_USERNAME` | empty | SMTP username. For Gmail, the full Gmail address. |
| `MAIL_PASSWORD` | empty | SMTP password or App Password. Quote values containing spaces. |
| `MAIL_FROM_ADDRESS` | `MAIL_USERNAME` | From address. Gmail requires this to match the username. |
| `MAIL_FROM_NAME` | `Deskpost` | Display name on outgoing mail. |
| `MAIL_SMTP_AUTH` | `true` | Enable SMTP authentication. |
| `MAIL_TIMEOUT` | `20` | SMTP timeout in seconds. |
| `MAIL_KEEP_ALIVE` | `true` | Reuse one SMTP connection for the batch. |
| `MAX_RECIPIENTS` | `25` | Maximum addresses in one batch. |
| `MIN_SECONDS_BETWEEN_BATCHES` | `20` | Per-IP cooldown between batches. |
| `MAX_BATCHES_PER_HOUR` | `5` | Per-IP batch limit per hour. |
| `MAX_EMAILS_PER_HOUR` | `100` | Per-IP email limit per hour. |
| `MAX_BATCH_SECONDS` | `90` | Time budget for a batch. Remaining recipients are marked failed if it runs out. |

Values are read from `.env` or from real environment variables. Changes require a server restart.

## Run locally

From the project folder:

```powershell
php -S localhost:8000 router.php
```

Open <http://localhost:8000>.

The `router.php` file is important. It blocks direct requests to `.env`, `config/`, `includes/`, `storage/`, `tests/`, `vendor/`, Composer files and this README. Do not run `php -S` without it in a project that contains credentials.

### Apache

The included `.htaccess` blocks the same private paths when `mod_rewrite` is available. Make sure `AllowOverride` permits the rules. For production, serve the project over HTTPS and keep `.env` outside version control.

### First run without credentials

If SMTP is not configured, the page shows a setup notice and the **Send emails** button stays disabled. This is expected. Add your credentials to `.env` and restart PHP.

## How to send a batch

1. Enter at least one valid recipient. Use **Add recipient** for more fields.
2. Enter a subject and the message. The message is plain text; line breaks are kept.
3. Review the **Dispatch queue** on the right.
4. Select **Send emails**.
5. Confirm the recipient count and subject in the dialog.
6. Keep the tab open while the batch is submitted.
7. Review the **Delivery report** below the composer.

Each recipient receives an individual copy. Recipients do not see each other’s addresses.

### Validation rules

- Recipient addresses must be valid and at most 254 characters.
- Blank recipient rows are ignored.
- Duplicate addresses are rejected, case-insensitively.
- The subject is required, single-line, and limited to 200 characters.
- The message is required and limited to 10,000 characters.
- CR/LF characters in the subject and recipient fields are rejected to prevent header injection.
- The server repeats all validation; client-side checks are only a convenience.

## Tests

The repository includes a fake local SMTP server and integration tests. The fake server accepts normal addresses and rejects any recipient containing `fail`.

Start the fake SMTP server in one terminal:

```powershell
php tests/fake-smtp.php
```

It listens on `127.0.0.1:2525` and writes accepted messages to `tests/received.log`.

In a second terminal, run the tests:

```powershell
php tests/run-tests.php
```

Expected result:

```text
19 passed, 0 failed
```

The tests cover validation, duplicates, header injection, batch limits, rate limiting, a partial-success batch, failure continuation, and an all-success batch. They use a temporary storage directory and do not modify your real rate-limit file.

To try the UI against the fake server, use a temporary `.env` like this, then restart PHP:

```dotenv
MAIL_HOST=127.0.0.1
MAIL_PORT=2525
MAIL_ENCRYPTION=none
MAIL_SMTP_AUTH=false
MAIL_FROM_ADDRESS=deskpost@example.com
MAIL_FROM_NAME=Deskpost
MAIL_TIMEOUT=5
MAIL_KEEP_ALIVE=true
MIN_SECONDS_BETWEEN_BATCHES=0
```

Add `fail@example.com` to the recipient list to see a partial-success report.

## Troubleshooting

### “SMTP is not configured”

- Confirm `.env` exists in the project root, next to `index.php`.
- Check that `MAIL_FROM_ADDRESS` is a valid address.
- If `MAIL_SMTP_AUTH=true`, both `MAIL_USERNAME` and `MAIL_PASSWORD` must be filled.
- Restart the PHP server after changing `.env`.

### “The .env file could not be read”

A value probably contains unquoted spaces or special characters. Wrap it in double quotes:

```dotenv
MAIL_PASSWORD="abcd efgh ijkl mnop"
```

### Gmail: “Username and Password not accepted” / 535

- Use an App Password, not your normal Google password.
- Confirm 2-Step Verification is on.
- Confirm `MAIL_USERNAME` and `MAIL_FROM_ADDRESS` are the same Gmail address.
- Remove spaces if you pasted the password without quotes, or keep the spaces and quote the value.
- Create a new App Password if you revoked the old one.

### Connection timeout or “Could not reach the SMTP server”

- Check `MAIL_HOST` and `MAIL_PORT`.
- Try port `587` with `tls`, or port `465` with `ssl`.
- Check your firewall, VPN, antivirus mail shield, or network policy.
- Some hosts block outbound SMTP ports. Use your provider’s allowed port.

### Recipient rejected (550 / 551 / 553)

The SMTP server refused that specific address. Check the spelling and whether the mailbox exists. Other recipients in the batch are still processed.

### Rate limit message

Deskpost limits batches per IP address. Wait for the cooldown shown on the page, or adjust `MIN_SECONDS_BETWEEN_BATCHES`, `MAX_BATCHES_PER_HOUR` and `MAX_EMAILS_PER_HOUR` in `.env`.

### Server error or unexpected response

Check `storage/logs/app.log` for the server-side reason. The browser intentionally receives friendly messages instead of raw SMTP output. Confirm that `storage/` is writable by PHP.

### Gmail sending limits

Gmail is not a bulk email service. It has daily sending limits and may restrict new accounts. For newsletters, marketing or large lists, use a dedicated email service provider with unsubscribe handling and bounce processing.

## Security notes

- Credentials live only in `.env` and are never included in HTML, JavaScript or JSON responses.
- `.env`, `config/`, `includes/`, `storage/`, `tests/` and `vendor/` are blocked by `router.php` and `.htaccess`.
- Sessions use HttpOnly, SameSite=Lax cookies. The session cookie is marked Secure when HTTPS is detected.
- Every send requires a valid CSRF token. The token rotates after a successful batch.
- Email addresses, subject and message are validated and sanitized on the server.
- Messages are sent as plain text. Arbitrary HTML is not executed or rendered.
- Raw SMTP errors are logged server-side and replaced with friendly messages in the browser.
- Rate limits are stored per IP in `storage/rate-limits.json`.
- Use HTTPS in production and keep the server, PHP and Composer dependencies updated.

## Limitations

- No database, contact lists, templates, scheduling, attachments, unsubscribe management or bounce processing.
- No delivery guarantee. Deskpost reports SMTP submission, not inbox placement.
- Rate limiting is per IP and file-based; it is suitable for a small single-server deployment, not a distributed cluster.
- The built-in PHP server is for local development. Use Apache, Nginx with PHP-FPM, or another production web server for real use.

## License

MIT. PHPMailer and phpdotenv are installed through Composer and keep their own licenses.
