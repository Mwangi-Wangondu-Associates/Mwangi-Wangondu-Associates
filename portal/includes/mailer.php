<?php
/**
 * Mwangi Wangondu & Associates — Lightweight SMTP / PHP Mailer
 *
 * Compatible with Truehost shared hosting (das127.truehost.cloud:587 TLS or 465 SSL)
 * without requiring Composer or external PHPMailer binaries.
 */

declare(strict_types=1);

function mwa_clean_header_text(string $value): string
{
    return trim(str_replace(["\r", "\n", "\0"], ' ', $value));
}

function mwa_send_mail(string $toEmail, string $toName, string $subject, string $htmlBody, string $textBody = ''): array
{
    $toEmail = mwa_clean_header_text($toEmail);
    $toName  = mwa_clean_header_text($toName);
    $subject = mwa_clean_header_text($subject);
    if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'Invalid recipient email address.'];
    }

    if ($textBody === '') {
        $textBody = trim(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>'], "\n", $htmlBody)));
    }

    $smtpEnabled = mwa_get_setting('smtp_enabled', '0') === '1';
    $fromEmail   = mwa_clean_header_text(mwa_get_setting('smtp_from_email', 'admin@mwangiwangonduandassociates.co.ke'));
    $fromName    = mwa_clean_header_text(mwa_get_setting('smtp_from_name', 'Mwangi Wangondu & Associates Portal'));

    if (!$smtpEnabled) {
        return mwa_send_via_php_mail($toEmail, $toName, $fromEmail, $fromName, $subject, $htmlBody, $textBody);
    }

    $host       = trim(mwa_get_setting('smtp_host', 'das127.truehost.cloud'));
    $port       = (int)mwa_get_setting('smtp_port', '587');
    $encryption = strtolower(trim(mwa_get_setting('smtp_encryption', 'tls')));
    $username   = trim(mwa_get_setting('smtp_username', ''));
    $password   = mwa_get_setting('smtp_password', '');

    if ($host === '' || $username === '' || $password === '') {
        return ['ok' => false, 'error' => 'SMTP is enabled, but SMTP host, username, or password is not configured in System Settings.'];
    }

    return mwa_send_via_smtp($host, $port, $encryption, $username, $password, $fromEmail, $fromName, $toEmail, $toName, $subject, $htmlBody, $textBody);
}

function mwa_build_mime_message(
    string $fromEmail,
    string $fromName,
    string $toEmail,
    string $toName,
    string $subject,
    string $htmlBody,
    string $textBody
): array {
    $boundary = 'mwa_' . bin2hex(random_bytes(12));
    $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    $safeFromName   = '=?UTF-8?B?' . base64_encode($fromName) . '?=';
    $safeToName     = $toName !== '' ? '=?UTF-8?B?' . base64_encode($toName) . '?=' : $toEmail;

    $headers = [
        'Date: ' . gmdate('D, d M Y H:i:s +0000'),
        'From: ' . $safeFromName . ' <' . $fromEmail . '>',
        'To: ' . $safeToName . ' <' . $toEmail . '>',
        'Reply-To: ' . $fromEmail,
        'Subject: ' . $encodedSubject,
        'MIME-Version: 1.0',
        'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
    ];

    $body  = '--' . $boundary . "\r\n";
    $body .= "Content-Type: text/plain; charset=UTF-8\r\n";
    $body .= "Content-Transfer-Encoding: base64\r\n\r\n";
    $body .= chunk_split(base64_encode($textBody)) . "\r\n";

    $body .= '--' . $boundary . "\r\n";
    $body .= "Content-Type: text/html; charset=UTF-8\r\n";
    $body .= "Content-Transfer-Encoding: base64\r\n\r\n";
    $body .= chunk_split(base64_encode($htmlBody)) . "\r\n";
    $body .= '--' . $boundary . "--\r\n";

    return ['headers' => implode("\r\n", $headers), 'body' => $body];
}

function mwa_send_via_php_mail(
    string $toEmail,
    string $toName,
    string $fromEmail,
    string $fromName,
    string $subject,
    string $htmlBody,
    string $textBody
): array {
    $mime = mwa_build_mime_message($fromEmail, $fromName, $toEmail, $toName, $subject, $htmlBody, $textBody);
    $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    $ok = @mail($toEmail, $encodedSubject, $mime['body'], $mime['headers']);
    if (!$ok) {
        return ['ok' => false, 'error' => 'Local PHP mail() could not hand off message. Configure SMTP in System Settings.'];
    }
    return ['ok' => true, 'error' => null];
}

function mwa_smtp_read($socket): string
{
    $response = '';
    while ($line = fgets($socket, 515)) {
        $response .= $line;
        if (isset($line[3]) && $line[3] === ' ') {
            break;
        }
    }
    return $response;
}

function mwa_smtp_command($socket, string $command, array $expectedCodes): array
{
    fwrite($socket, $command . "\r\n");
    $resp = mwa_smtp_read($socket);
    $code = (int)substr($resp, 0, 3);
    if (!in_array($code, $expectedCodes, true)) {
        return ['ok' => false, 'error' => 'SMTP error (' . $code . '): ' . trim($resp)];
    }
    return ['ok' => true, 'resp' => $resp];
}

function mwa_send_via_smtp(
    string $host,
    int $port,
    string $encryption,
    string $username,
    string $password,
    string $fromEmail,
    string $fromName,
    string $toEmail,
    string $toName,
    string $subject,
    string $htmlBody,
    string $textBody
): array {
    $transport = ($encryption === 'ssl' || $port === 465) ? 'ssl://' . $host : 'tcp://' . $host;
    $context = stream_context_create([
        'ssl' => [
            'verify_peer'       => true,
            'verify_peer_name'  => true,
            'allow_self_signed' => false,
        ],
    ]);

    $socket = @stream_socket_client($transport . ':' . $port, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $context);
    if (!$socket) {
        return ['ok' => false, 'error' => 'Unable to connect to SMTP server: ' . $errstr . ' (' . $errno . ')'];
    }

    stream_set_timeout($socket, 15);
    $greeting = mwa_smtp_read($socket);
    if ((int)substr($greeting, 0, 3) !== 220) {
        fclose($socket);
        return ['ok' => false, 'error' => 'Unexpected SMTP greeting: ' . trim($greeting)];
    }

    $ehloHost = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $ehloHost = preg_replace('/[^a-zA-Z0-9\.\-]/', '', explode(':', $ehloHost)[0]) ?: 'localhost';

    $res = mwa_smtp_command($socket, 'EHLO ' . $ehloHost, [250]);
    if (!$res['ok']) {
        fclose($socket);
        return $res;
    }

    if ($encryption === 'tls' && $port !== 465) {
        $res = mwa_smtp_command($socket, 'STARTTLS', [220]);
        if (!$res['ok']) {
            fclose($socket);
            return $res;
        }
        $cryptoMethod = STREAM_CRYPTO_METHOD_TLS_CLIENT;
        if (defined('STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT') && defined('STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT')) {
            $cryptoMethod = STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT;
        } elseif (defined('STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT')) {
            $cryptoMethod = STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT;
        }
        $cryptoOk = @stream_socket_enable_crypto($socket, true, $cryptoMethod);
        if (!$cryptoOk) {
            fclose($socket);
            return ['ok' => false, 'error' => 'Failed to negotiate TLS encryption with SMTP server.'];
        }
        $res = mwa_smtp_command($socket, 'EHLO ' . $ehloHost, [250]);
        if (!$res['ok']) {
            fclose($socket);
            return $res;
        }
    }

    $res = mwa_smtp_command($socket, 'AUTH LOGIN', [334]);
    if (!$res['ok']) {
        fclose($socket);
        return $res;
    }
    $res = mwa_smtp_command($socket, base64_encode($username), [334]);
    if (!$res['ok']) {
        fclose($socket);
        return $res;
    }
    $res = mwa_smtp_command($socket, base64_encode($password), [235]);
    if (!$res['ok']) {
        fclose($socket);
        return ['ok' => false, 'error' => 'SMTP authentication rejected. Verify SMTP username and mailbox password.'];
    }

    $envelopeFrom = filter_var($fromEmail, FILTER_VALIDATE_EMAIL) ? $fromEmail : $username;
    $res = mwa_smtp_command($socket, 'MAIL FROM:<' . $envelopeFrom . '>', [250]);
    if (!$res['ok']) {
        fclose($socket);
        return $res;
    }

    $res = mwa_smtp_command($socket, 'RCPT TO:<' . $toEmail . '>', [250, 251]);
    if (!$res['ok']) {
        fclose($socket);
        return $res;
    }

    $res = mwa_smtp_command($socket, 'DATA', [354]);
    if (!$res['ok']) {
        fclose($socket);
        return $res;
    }

    $mime = mwa_build_mime_message($envelopeFrom, $fromName, $toEmail, $toName, $subject, $htmlBody, $textBody);
    $rawData = $mime['headers'] . "\r\n\r\n" . $mime['body'];
    // Dot-stuff lines beginning with a period per RFC 5321
    $rawData = preg_replace('/^\./m', '..', $rawData);

    fwrite($socket, $rawData . "\r\n.\r\n");
    $dataResp = mwa_smtp_read($socket);
    if ((int)substr($dataResp, 0, 3) !== 250) {
        fclose($socket);
        return ['ok' => false, 'error' => 'SMTP server rejected message payload: ' . trim($dataResp)];
    }

    mwa_smtp_command($socket, 'QUIT', [221, 250]);
    fclose($socket);

    return ['ok' => true, 'error' => null];
}
