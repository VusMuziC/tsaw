<?php
/*
 * PayFast's payment notice (ITN) arrives here, server to server: the notify_url of every
 * PayFast payment. It is checked and applied in includes/payfast.php. PayFast is answered
 * "OK" first (it retries on anything else), then the notice is handled.
 */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/mail.php';
require __DIR__ . '/includes/orders.php';
require __DIR__ . '/includes/layout.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit; }
header('Content-Type: text/plain');
http_response_code(200);
echo 'OK';
if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
ignore_user_abort(true);

$db = db();
if (!$db) { error_log('tsaw payfast notice: no database'); exit; }
try {
    $result = payfast_handle_notice($db, $_POST, (string) ($_SERVER['REMOTE_ADDR'] ?? ''));
    if (!str_starts_with($result, 'paid') && !str_starts_with($result, 'noted') && $result !== 'already paid') {
        error_log('tsaw payfast notice: ' . $result);
    }
} catch (\Throwable $e) {
    error_log('tsaw payfast notice error: ' . $e->getMessage());
    try {
        payfast_log($db, null, $_POST, 'error: ' . $e->getMessage());
        payfast_alert_author('PayFast notice failed', 'A PayFast payment notice could not be applied (' . h($e->getMessage()) . '). Check the payment on my.payfast.io; if PayFast has the money, mark the order <strong>Paid</strong> in the dashboard.', $_POST, null);
    } catch (\Throwable $e2) { /* logged above */ }
}
