<?php
/**
 * Hub Central Mailer Utility.
 * Supports SMTP (Socket-based TLS/SSL) and PHP mail() with proper Return-Path headers.
 */

require_once __DIR__ . '/../config/config.php';

function sendEmail($to, $subject, $htmlMessage, $fromAddress = null, $fromName = null) {
    $defaultDomain = defined('AGENCY_DASHBOARD_DOMAIN') ? AGENCY_DASHBOARD_DOMAIN : 'visioncodeb.com';
    $host = preg_replace('/^www\./i', '', strtolower($_SERVER['HTTP_HOST'] ?? $defaultDomain));
    if (strpos($host, ':') !== false) {
        $host = explode(':', $host)[0];
    }
    $defaultMailFrom = (empty($host) || $host === 'localhost' || $host === '127.0.0.1') ? 'noreply@' . $defaultDomain : 'noreply@' . $host;
    $mailFrom = $fromAddress ?: (defined('MAIL_FROM_ADDRESS') ? MAIL_FROM_ADDRESS : (getenv('MAIL_FROM_ADDRESS') ?: $defaultMailFrom));
    $mailFromName = $fromName ?: (defined('MAIL_FROM_NAME') ? MAIL_FROM_NAME : (getenv('MAIL_FROM_NAME') ?: 'Agency Command Center'));

    $smtpHost = getenv('SMTP_HOST') ?: (defined('SMTP_HOST') ? SMTP_HOST : '');
    $smtpPort = (int)(getenv('SMTP_PORT') ?: (defined('SMTP_PORT') ? SMTP_PORT : 587));
    $smtpUser = getenv('SMTP_USER') ?: (defined('SMTP_USER') ? SMTP_USER : '');
    $smtpPass = getenv('SMTP_PASS') ?: (defined('SMTP_PASS') ? SMTP_PASS : '');
    $smtpSecure = getenv('SMTP_SECURE') ?: (defined('SMTP_SECURE') ? SMTP_SECURE : 'tls');

    // 1. Try Socket SMTP if credentials exist
    if (!empty($smtpHost) && !empty($smtpUser) && !empty($smtpPass)) {
        try {
            $sent = sendSmtpEmail($smtpHost, $smtpPort, $smtpUser, $smtpPass, $smtpSecure, $to, $subject, $htmlMessage, $mailFrom, $mailFromName);
            if ($sent) {
                log_message('info', "Email sent via SMTP to {$to}", ['subject' => $subject]);
                return true;
            }
        } catch (Exception $smtpEx) {
            log_message('error', "SMTP email send failed: " . $smtpEx->getMessage(), ['to' => $to]);
        }
    }

    // 2. Fallback to PHP native mail() with proper Return-Path envelope header
    $headers  = "MIME-Version: 1.0\r\n";
    $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
    $headers .= "From: {$mailFromName} <{$mailFrom}>\r\n";
    $headers .= "Reply-To: {$mailFrom}\r\n";
    $headers .= "X-Mailer: PHP/" . phpversion();

    $additionalParams = "-f" . escapeshellarg($mailFrom);

    $mailSent = @mail($to, $subject, $htmlMessage, $headers, $additionalParams);
    if (!$mailSent) {
        $mailSent = @mail($to, $subject, $htmlMessage, $headers);
    }

    // Always log full email output to hub mail log for debugging/audit
    $logDir = __DIR__ . '/../logs';
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0755, true);
    }
    $logFile = $logDir . '/mail.log';
    $logEntry = "[" . date('Y-m-d H:i:s') . "] TO: {$to} | SUBJECT: {$subject}\n{$htmlMessage}\n" . str_repeat('-', 80) . "\n";
    @file_put_contents($logFile, $logEntry, FILE_APPEND);

    log_message('info', "Email dispatch via native mail()", ['to' => $to, 'subject' => $subject, 'sent' => $mailSent]);
    return $mailSent;
}

/**
 * Socket-based SMTP Client implementation (Zero external dependencies).
 */
function sendSmtpEmail($host, $port, $user, $pass, $secure, $to, $subject, $body, $fromEmail, $fromName) {
    $context = stream_context_create([
        'ssl' => [
            'verify_peer'       => false,
            'verify_peer_name'  => false,
            'allow_self_signed' => true
        ]
    ]);

    $transport = ($secure === 'ssl' || $port === 465) ? 'ssl://' : '';
    $socket = @stream_socket_client($transport . $host . ':' . $port, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $context);

    if (!$socket) {
        throw new Exception("Could not connect to SMTP host {$host}:{$port} ({$errstr})");
    }

    $read = function() use ($socket) {
        $response = '';
        while ($line = fgets($socket, 512)) {
            $response .= $line;
            if (substr($line, 3, 1) === ' ') break;
        }
        return $response;
    };

    $write = function($cmd) use ($socket) {
        fputs($socket, $cmd . "\r\n");
    };

    $read();
    $write("EHLO " . gethostname());
    $read();

    if ($secure === 'tls' && $port !== 465) {
        $write("STARTTLS");
        $startTlsResp = $read();
        if (strpos($startTlsResp, '220') !== 0) {
            throw new Exception("STARTTLS failed: " . trim($startTlsResp));
        }
        if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
            throw new Exception("Failed to enable TLS encryption");
        }
        $write("EHLO " . gethostname());
        $read();
    }

    $write("AUTH LOGIN");
    $read();
    $write(base64_encode($user));
    $read();
    $write(base64_encode($pass));
    $authResp = $read();

    if (strpos($authResp, '235') !== 0) {
        throw new Exception("SMTP Authentication failed: " . trim($authResp));
    }

    $write("MAIL FROM: <{$fromEmail}>");
    $read();
    $write("RCPT TO: <{$to}>");
    $read();
    $write("DATA");
    $read();

    $headers  = "MIME-Version: 1.0\r\n";
    $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
    $headers .= "From: {$fromName} <{$fromEmail}>\r\n";
    $headers .= "To: <{$to}>\r\n";
    $headers .= "Subject: {$subject}\r\n";
    $headers .= "Date: " . date('r') . "\r\n";

    $message = $headers . "\r\n" . $body . "\r\n.";
    $write($message);
    $dataResp = $read();

    $write("QUIT");
    fclose($socket);

    return strpos($dataResp, '250') === 0;
}
