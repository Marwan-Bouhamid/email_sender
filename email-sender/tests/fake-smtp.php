<?php

declare(strict_types=1);

/**
 * A tiny SMTP server for local integration tests only.
 *
 * It accepts messages, rejects any recipient containing "fail", and writes a
 * line to received.log for each accepted message. It does not deliver mail.
 *
 * Start it with: php tests/fake-smtp.php
 */

$host = '127.0.0.1';
$port = 2525;

$server = @stream_socket_server('tcp://' . $host . ':' . $port, $errno, $errstr);

if ($server === false) {
    fwrite(STDERR, "Could not start fake SMTP server on {$host}:{$port}: {$errstr}\n");
    exit(1);
}

fwrite(STDOUT, "Fake SMTP listening on {$host}:{$port}\n");
fflush(STDOUT);

while (($connection = @stream_socket_accept($server, 3600)) !== false) {
    stream_set_timeout($connection, 30);
    fwrite($connection, "220 deskpost-test ESMTP ready\r\n");

    $dataMode = false;
    $recipient = '';

    while (($line = fgets($connection)) !== false) {
        $line = rtrim($line, "\r\n");

        if ($dataMode) {
            if ($line === '.') {
                $dataMode = false;
                file_put_contents(
                    __DIR__ . '/received.log',
                    date('c') . "\t" . $recipient . "\n",
                    FILE_APPEND | LOCK_EX
                );
                fwrite($connection, "250 2.0.0 OK queued\r\n");
            }
            continue;
        }

        $upper = strtoupper($line);

        if (str_starts_with($upper, 'EHLO')) {
            fwrite($connection, "250-deskpost-test\r\n250-8BITMIME\r\n250 HELP\r\n");
        } elseif (str_starts_with($upper, 'HELO')) {
            fwrite($connection, "250 deskpost-test\r\n");
        } elseif (str_starts_with($upper, 'MAIL FROM')) {
            fwrite($connection, "250 2.1.0 Sender accepted\r\n");
        } elseif (str_starts_with($upper, 'RCPT TO')) {
            if (str_contains(strtolower($line), 'fail')) {
                $recipient = '';
                fwrite($connection, "550 5.1.1 Recipient rejected by test server\r\n");
            } else {
                $recipient = $line;
                fwrite($connection, "250 2.1.5 Recipient accepted\r\n");
            }
        } elseif (str_starts_with($upper, 'DATA')) {
            $dataMode = true;
            fwrite($connection, "354 End data with a line containing only a period\r\n");
        } elseif (str_starts_with($upper, 'RSET')) {
            $recipient = '';
            fwrite($connection, "250 2.0.0 Reset\r\n");
        } elseif (str_starts_with($upper, 'NOOP')) {
            fwrite($connection, "250 2.0.0 OK\r\n");
        } elseif (str_starts_with($upper, 'QUIT')) {
            fwrite($connection, "221 2.0.0 Bye\r\n");
            break;
        } else {
            fwrite($connection, "250 2.0.0 OK\r\n");
        }
    }

    fclose($connection);
}

fclose($server);
