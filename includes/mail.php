<?php
/*
 * Sends an email. With a Brevo API key in tsaw-config.php ('mail' => ['brevo_api_key',
 * 'from_email', 'from_name']) it goes through Brevo; otherwise through the server's own
 * mail(). A failure is logged and returns false — it never breaks the page.
 */
declare(strict_types=1);

// The last send, for the dashboard's email check: how it went out and what came back.
function tsaw_mail_last(?array $set = null): array
{
    static $last = ['via' => '', 'ok' => false, 'detail' => ''];
    if ($set !== null) $last = $set;
    return $last;
}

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
            $cerr = curl_error($ch);
            curl_close($ch);
            if ($code === 201 || $code === 200) { tsaw_mail_last(['via' => 'Brevo', 'ok' => true, 'detail' => 'Brevo accepted it (HTTP ' . $code . ').']); return true; }
            $detail = $code === 0 ? 'Could not reach Brevo: ' . $cerr : 'HTTP ' . $code . ' ' . substr((string) $res, 0, 300);
            error_log('tsaw mail via Brevo failed: ' . $detail);
            tsaw_mail_last(['via' => 'Brevo', 'ok' => false, 'detail' => $detail]);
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
        tsaw_mail_last(['via' => 'the server (no Brevo key)', 'ok' => $ok, 'detail' => $ok ? 'Handed to the server\'s own mail system.' : 'The server\'s mail() refused it.']);
        return $ok;
    } catch (\Throwable $e) {
        error_log('tsaw mail: ' . $e->getMessage());
        tsaw_mail_last(['via' => !empty($m['brevo_api_key']) ? 'Brevo' : 'the server', 'ok' => false, 'detail' => $e->getMessage()]);
        return false;
    }
}
