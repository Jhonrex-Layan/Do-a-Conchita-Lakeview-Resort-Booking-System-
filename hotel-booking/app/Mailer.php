<?php
declare(strict_types=1);

/** Best-effort confirmation email. Every message is also written to storage/logs/mail.log so it works without an SMTP server. */
class Mailer
{
    public static function send(?string $to, string $subject, string $body): bool
    {
        $line = '[' . nowdt() . "] TO: " . ($to ?: '(none)') . " | SUBJECT: $subject\n$body\n" . str_repeat('-', 60) . "\n";
        @file_put_contents(ROOT_PATH . '/storage/logs/mail.log', $line, FILE_APPEND | LOCK_EX);
        if (!$to || !filter_var($to, FILTER_VALIDATE_EMAIL)) return false;
        $headers = "From: " . APP_NAME . " <no-reply@localhost>\r\nContent-Type: text/plain; charset=UTF-8\r\n";
        try {
            return @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, $headers);
        } catch (Throwable $e) {
            return false;
        }
    }
}
