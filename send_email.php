<?php
/**
 * send_email.php - Enhanced Email notification helper
 * Uses PHPMailer if available, falls back to PHP mail()
 * Features: Error logging, HTML templates, queue preparation, standardized formatting
 */

if (!defined('CHED_APP')) define('CHED_APP', true);

const EMAIL_PREFIX = '[CHED Compliance] ';

/**
 * Log email errors to dedicated log file
 */
function logEmailError(string $to, string $subject, string $error): void {
    $logDir = __DIR__ . '/logs';
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0755, true);
    }
    $logFile = $logDir . '/email_errors.log';
    $entry = date('Y-m-d H:i:s') . " | TO: $to | SUBJECT: $subject | ERROR: $error\n";
    @file_put_contents($logFile, $entry, FILE_APPEND);
}

/**
 * Log email success to track sent emails
 */
function logEmailSuccess(string $to, string $subject, string $method): void {
    $logDir = __DIR__ . '/logs';
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0755, true);
    }
    $logFile = $logDir . '/email_success.log';
    $entry = date('Y-m-d H:i:s') . " | TO: $to | SUBJECT: $subject | METHOD: $method\n";
    @file_put_contents($logFile, $entry, FILE_APPEND);
}

/**
 * Format email subject with standard prefix
 */
function formatEmailSubject(string $action): string {
    return EMAIL_PREFIX . $action;
}

/**
 * Build plain text email body with standardized format
 */
function buildEmailBody(string $title, string $message, array $details = []): string {
    $body = $title . "\n\n" . $message . "\n";
    if (!empty($details)) {
        $body .= "\n---\n";
        foreach ($details as $key => $value) {
            $body .= "$key: $value\n";
        }
    }
    $body .= "\n\nThis is an automated notification from CHED Compliance System.";
    return $body;
}

/**
 * Build HTML email template with consistent styling
 */
function buildHtmlEmailTemplate(string $subject, string $plainBody): string {
    return '<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; padding: 20px; }
        .header { background: #2c3e50; color: white; padding: 20px; text-align: center; border-radius: 5px 5px 0 0; }
        .logo { width: 120px; height: auto; margin-bottom: 10px; }
        .content { background: #f9f9f9; padding: 20px; border: 1px solid #ddd; }
        .footer { background: #ecf0f1; padding: 10px; text-align: center; font-size: 12px; color: #7f8c8d; border-radius: 0 0 5px 5px; }
        .highlight { background: #fff3cd; padding: 10px; border-left: 4px solid #ffc107; margin: 10px 0; }
    </style>
</head>
<body>
    <div class="header">
        <img src="picture/love.png" alt="CHED Compliance Logo" class="logo">
        <h2>CHED Compliance System</h2>
    </div>
    <div class="content">
        <h3>' . htmlspecialchars($subject) . '</h3>
        <pre style="white-space: pre-wrap; font-family: Arial, sans-serif;">' . htmlspecialchars($plainBody) . '</pre>
    </div>
    <div class="footer">
        <p>This is an automated notification. Please do not reply to this email.</p>
    </div>
</body>
</html>';
}

/**
 * Prepare email queue entry (for async processing)
 */
function prepareEmailQueueEntry(string $to, string $subject, string $body): array {
    return [
        'to' => $to,
        'subject' => $subject,
        'body' => $body,
        'created_at' => date('Y-m-d H:i:s'),
        'status' => 'pending',
        'attempts' => 0
    ];
}

/**
 * Send email with enhanced features
 * @param string $to Recipient email
 * @param string $subject Email subject
 * @param string $body Email body
 * @param bool $queueOnly If true, prepare queue entry but don't send (for future async processing)
 * @return bool Success status
 */
function sendEmail(string $to, string $subject, string $body, bool $queueOnly = false): bool
{
    // Queue-only mode: prepare entry for later processing
    if ($queueOnly) {
        $entry = prepareEmailQueueEntry($to, $subject, $body);
        $logDir = __DIR__ . '/logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0755, true);
        }
        $queueFile = $logDir . '/email_queue.json';
        $queue = [];
        if (file_exists($queueFile)) {
            $queue = json_decode(file_get_contents($queueFile), true) ?: [];
        }
        $queue[] = $entry;
        @file_put_contents($queueFile, json_encode($queue, JSON_PRETTY_PRINT));
        return true;
    }

    // Try PHPMailer first
    $mailerPaths = [
        __DIR__ . '/vendor/phpmailer/phpmailer/src/PHPMailer.php',
        __DIR__ . '/PHPMailer/src/PHPMailer.php',
        __DIR__ . '/lib/PHPMailer/PHPMailer.php',
    ];
    foreach ($mailerPaths as $path) {
        if (file_exists($path)) {
            require_once $path;
            require_once dirname($path) . '/SMTP.php';
            require_once dirname($path) . '/Exception.php';

            $mail = new PHPMailer\PHPMailer\PHPMailer(true);
            try {
                $mail->isSMTP();
                $mail->Host       = SMTP_HOST;
                $mail->SMTPAuth   = true;
                $mail->Username   = SMTP_USER;
                $mail->Password   = SMTP_PASS;
                $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
                $mail->Port       = SMTP_PORT;
                $mail->setFrom(SMTP_FROM, SMTP_FROM_NAME);
                $mail->addAddress($to);
                $mail->Subject    = $subject;
                
                // Enhanced: HTML email with plain text fallback
                $mail->isHTML(true);
                $mail->Body       = buildHtmlEmailTemplate($subject, $body);
                $mail->AltBody    = $body;
                
                $mail->send();
                logEmailSuccess($to, $subject, 'PHPMailer');
                return true;
            } catch (Exception $e) {
                logEmailError($to, $subject, $e->getMessage());
            }
        }
    }

    // Fallback to PHP mail()
    $headers = 'From: ' . SMTP_FROM_NAME . ' <' . SMTP_FROM . ">\r\n";
    $headers .= "Content-Type: text/plain; charset=UTF-8\r\n";
    $result = @mail($to, $subject, $body, $headers);
    if ($result) {
        logEmailSuccess($to, $subject, 'PHP mail()');
    } else {
        logEmailError($to, $subject, 'PHP mail() failed');
    }
    return $result;
}