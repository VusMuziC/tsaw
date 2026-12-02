<?php
/*
 * Sends an email. With a Brevo API key in tsaw-config.php ('mail' => ['brevo_api_key',
 * 'from_email', 'from_name']) it goes through Brevo; otherwise through the server's own
 * mail(). A failure is logged and returns false — it never breaks the page.
 */
declare(strict_types=1);

function tsaw_mail(string $to, string $subject, string $html, string $text, string $replyTo = ''): bool
{
    $m = tsaw_config()['mail'];
    $fromEmail = $m['from_email'] ?? 'noreply@tsaw.co.za';
    $fromName  = $m['from_name'] ?? 'The System Always Wins';
    try {
        if (!empty($m['brevo_api_key'])) {
            $payload = [
                'sender'      => ['email' => $fromEmail, 'name' => $fromName],
                'to'          => [['email' => $to]],
                'subject'     => $subject,
                'htmlContent' => $html,
                'textContent' => $text,
            ];
            if ($replyTo !== '') $payload['replyTo'] = ['email' => $replyTo];
            $ch = curl_init('https://api.brevo.com/v3/smtp/email');
            curl_setopt_array($ch, [
                CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15,
                CURLOPT_HTTPHEADER => ['accept: application/json', 'content-type: application/json', 'api-key: ' . $m['brevo_api_key']],
                CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            ]);
            $res = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($code === 201 || $code === 200) return true;
            error_log("tsaw mail via Brevo failed: HTTP {$code} " . substr((string) $res, 0, 300));
            return false;
        }
        $boundary = bin2hex(random_bytes(12));
        $headers = [
            'MIME-Version: 1.0',
            'From: ' . mb_encode_mimeheader($fromName) . " <{$fromEmail}>",
            'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
        ];
        if ($replyTo !== '' && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) $headers[] = 'Reply-To: ' . $replyTo;
        $body = "--{$boundary}\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\n{$text}\r\n"
              . "--{$boundary}\r\nContent-Type: text/html; charset=UTF-8\r\n\r\n{$html}\r\n--{$boundary}--";
        $ok = mail($to, mb_encode_mimeheader($subject), $body, implode("\r\n", $headers));
        if (!$ok) error_log('tsaw mail(): send failed');
        return $ok;
    } catch (\Throwable $e) {
        error_log('tsaw mail: ' . $e->getMessage());
        return false;
    }
}
