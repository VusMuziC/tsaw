<?php
/*
 * Paying for an order online with PayFast (once-off payments; no subscriptions).
 *
 * The merchant is TSAW itself (Francisco's own PayFast account). Its details live only in
 * tsaw-config.php, never in Git:
 *     'payfast' => ['merchant_id' => '...', 'merchant_key' => '...', 'passphrase' => '...', 'mode' => 'live'],
 * Without a merchant ID and key the site works as before: invoices show the bank details.
 *
 * How it goes:
 *   1. The buyer's invoice (email, page, and the pop-up after ordering) has "Pay now with
 *      PayFast", a link to /pay.php?o=ID&t=TOKEN (the invoice token). That page shows the
 *      order and posts it to PayFast, signed. Bank transfer stays available.
 *   2. PayFast sends a payment notice (ITN) to /payfast-notify.php. It is checked: the
 *      signature, PayFast's own server confirmation, the address it came from, and the
 *      amount against the order. Then the order is marked Paid, the buyer gets the receipt
 *      (an e-book buyer gets the download link straight away), and the author is emailed.
 *   3. Anything turned away emails the author too, with the payment details, so a real
 *      payment is never missed: mark it Paid in the dashboard after checking PayFast.
 *
 * Lessons from Bid Environment's PayFast set-up (Dec 2026), built in from the start:
 *   - blank fields are left out of the form altogether (PayFast counts a posted blank one);
 *   - values are signed with PHP's own urlencode(), passphrase last;
 *   - PayFast now sends notices from new servers (Amazon Cape Town): an address not on
 *     the published list is not refused by itself, as long as PayFast confirms the notice.
 */
declare(strict_types=1);

const PAYFAST_PROCESS = ['live' => 'https://www.payfast.co.za/eng/process', 'sandbox' => 'https://sandbox.payfast.co.za/eng/process'];
const PAYFAST_VALIDATE = ['live' => 'https://www.payfast.co.za/eng/query/validate', 'sandbox' => 'https://sandbox.payfast.co.za/eng/query/validate'];
// PayFast's published notice addresses ("Ports and IP addresses" on developers.payfast.co.za).
const PAYFAST_IP_RANGES = ['197.97.145.144/28', '41.74.179.192/27', '102.216.36.0/28', '102.216.36.128/28', '144.126.193.139/32'];
const PAYFAST_HOSTS = ['www.payfast.co.za', 'sandbox.payfast.co.za', 'w1w.payfast.co.za', 'w2w.payfast.co.za'];

function payfast_settings(): array
{
    $p = (array) (tsaw_config()['payfast'] ?? []);
    return [
        'merchant_id'  => trim((string) ($p['merchant_id'] ?? '')),
        'merchant_key' => trim((string) ($p['merchant_key'] ?? '')),
        'passphrase'   => trim((string) ($p['passphrase'] ?? '')),
        'mode'         => strtolower((string) ($p['mode'] ?? 'live')) === 'sandbox' ? 'sandbox' : 'live',
        // Only for testing the site without PayFast: where notices are confirmed.
        'validate_url' => trim((string) ($p['validate_url'] ?? '')),
    ];
}

function payfast_enabled(): bool
{
    $p = payfast_settings();
    return $p['merchant_id'] !== '' && $p['merchant_key'] !== '' && invoice_secret() !== '';
}

// An order can be paid online when it has a price, is not paid or cancelled, and PayFast is set up.
function payfast_can_pay(array $o): bool
{
    return payfast_enabled() && $o['price'] !== null && (int) $o['price'] > 0
        && !invoice_is_paid($o) && (string) $o['status'] !== 'cancelled';
}

function payfast_pay_link(int $id): string
{
    if (invoice_secret() === '') return '';
    return rtrim(tsaw_config()['site_url'], '/') . '/pay.php?o=' . $id . '&t=' . invoice_token($id);
}

// Plain ASCII for the free-text fields, so nothing depends on how PayFast handles accents
// or curly quotes. $allowed is the set of characters kept; anything else becomes a space.
function payfast_plain(string $v, int $max, string $allowed): string
{
    $v = strtr($v, ["\u{2018}" => "'", "\u{2019}" => "'", "\u{2013}" => '-', "\u{2014}" => '-']);
    if (function_exists('iconv')) {
        $t = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $v);
        if ($t !== false) $v = $t;
    }
    $v = preg_replace('/[^' . $allowed . ']/', ' ', $v);
    return mb_substr(trim(preg_replace('/\s+/', ' ', $v)), 0, $max);
}

function payfast_item_name(array $o): string
{
    switch ((string) $o['copies']) {
        case 'ebook': $what = 'e-book PDF'; break;
        case '1':     $what = 'paperback x 1'; break;
        case '2':     $what = 'paperback x 2'; break;
        default:      $what = 'paperback, copies as agreed';
    }
    return payfast_plain(BOOK_TITLE . ' - ' . $what . ' - ' . order_ref((int) $o['id']), 100, 'A-Za-z0-9 ,.\-');
}

// PayFast's form signature: the fields in order, blank ones left out, each value trimmed
// and urlencode()d, the passphrase last; md5.
function payfast_signature(array $fields, string $passphrase): string
{
    $parts = [];
    foreach ($fields as $k => $v) {
        if ($k === 'signature' || $v === null || trim((string) $v) === '') continue;
        $parts[] = $k . '=' . urlencode(trim((string) $v));
    }
    $s = implode('&', $parts);
    if ($passphrase !== '') $s .= '&passphrase=' . urlencode($passphrase);
    return md5($s);
}

// The checkout form for an order, in PayFast's documented order, blank fields removed.
function payfast_checkout_fields(array $o): array
{
    $p = payfast_settings();
    $id = (int) $o['id'];
    $site = rtrim(tsaw_config()['site_url'], '/');
    $invoice = invoice_link($id);
    $fields = [
        'merchant_id'   => $p['merchant_id'],
        'merchant_key'  => $p['merchant_key'],
        'return_url'    => $invoice . '&paid=1',
        'cancel_url'    => $invoice,
        'notify_url'    => $site . '/payfast-notify.php',
        'name_first'    => payfast_plain((string) $o['name'], 100, "A-Za-z0-9 '\-"),
        'email_address' => filter_var((string) ($o['email'] ?? ''), FILTER_VALIDATE_EMAIL) ? (string) $o['email'] : '',
        'm_payment_id'  => order_ref($id),
        'amount'        => number_format((float) $o['price'], 2, '.', ''),
        'item_name'     => payfast_item_name($o),
        'custom_int1'   => (string) $id,
    ];
    $fields = array_filter($fields, fn($v) => trim((string) $v) !== '');
    $fields['signature'] = payfast_signature($fields, $p['passphrase']);
    return $fields;
}

function payfast_process_url(): string
{
    return PAYFAST_PROCESS[payfast_settings()['mode']];
}

// ---- Payment notices (ITN) ----

// What PayFast signs a notice over: every field it sent, in the order sent, EMPTY ONES
// INCLUDED, signature left out. Also what its server confirmation expects back.
function payfast_notice_string(array $post): string
{
    $parts = [];
    foreach ($post as $k => $v) {
        if ($k === 'signature') continue;
        $parts[] = $k . '=' . urlencode((string) $v);
    }
    return implode('&', $parts);
}

function payfast_notice_signature_ok(array $post): bool
{
    $given = strtolower((string) ($post['signature'] ?? ''));
    if ($given === '') return false;
    $s = payfast_notice_string($post);
    $pass = payfast_settings()['passphrase'];
    if ($pass !== '') $s .= '&passphrase=' . urlencode($pass);
    return hash_equals(md5($s), $given);
}

function payfast_ip_in(string $ip, string $cidr): bool
{
    [$range, $bits] = explode('/', $cidr);
    $a = ip2long($ip);
    $b = ip2long($range);
    if ($a === false || $b === false) return false;
    $mask = $bits === '0' ? 0 : (~0 << (32 - (int) $bits)) & 0xFFFFFFFF;
    return ($a & $mask) === ($b & $mask);
}

// PayFast's published ranges, or an address its own host names resolve to.
function payfast_ip_listed(string $ip): bool
{
    $ip = preg_replace('/^::ffff:/', '', $ip);
    foreach (PAYFAST_IP_RANGES as $cidr) if (payfast_ip_in($ip, $cidr)) return true;
    foreach (PAYFAST_HOSTS as $host) {
        $ips = @gethostbynamel($host);
        if ($ips && in_array($ip, $ips, true)) return true;
    }
    return false;
}

// PayFast's own word on a notice: send it back, and only a real payment gets "VALID".
function payfast_server_confirms(string $noticeString): bool
{
    $p = payfast_settings();
    $url = $p['validate_url'] !== '' ? $p['validate_url'] : PAYFAST_VALIDATE[$p['mode']];
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true, CURLOPT_POSTFIELDS => $noticeString, CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20, CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
        ]);
        $res = curl_exec($ch);
        curl_close($ch);
    } else {
        $res = @file_get_contents($url, false, stream_context_create(['http' => [
            'method' => 'POST', 'header' => "Content-Type: application/x-www-form-urlencoded\r\n", 'content' => $noticeString, 'timeout' => 20,
        ]]));
    }
    return is_string($res) && trim($res) === 'VALID';
}

// Every notice, as received and what was done with it, for the dashboard and for a
// payment that has to be applied by hand.
function payfast_log(mysqli $db, ?int $orderId, array $post, string $result): void
{
    try {
        $pf = mb_substr((string) ($post['pf_payment_id'] ?? ''), 0, 64);
        $status = mb_substr((string) ($post['payment_status'] ?? ''), 0, 20);
        $amount = mb_substr((string) ($post['amount_gross'] ?? ''), 0, 20);
        $result = mb_substr($result, 0, 255);
        $st = $db->prepare('INSERT INTO payfast_notices (order_id, pf_payment_id, payment_status, amount, result) VALUES (?, ?, ?, ?, ?)');
        $st->bind_param('issss', $orderId, $pf, $status, $amount, $result);
        $st->execute();
        $st->close();
    } catch (\Throwable $e) {
        error_log('tsaw payfast log: ' . $e->getMessage());
    }
}

// Tells the author: a payment came in, or a notice was turned away (with what it said, so
// a real payment can be marked Paid by hand after checking PayFast).
function payfast_alert_author(string $subject, string $intro, array $post, ?array $o): void
{
    $to = tsaw_config()['author_email'];
    if ($to === '') return;
    $rows = [
        'Order'              => $o ? order_ref((int) $o['id']) : (string) ($post['m_payment_id'] ?? '(unknown)'),
        'Buyer'              => $o ? $o['name'] . ', ' . $o['phone'] : trim(($post['name_first'] ?? '') . ' ' . ($post['name_last'] ?? '')),
        'Amount'             => isset($post['amount_gross']) ? 'R' . $post['amount_gross'] : '',
        'PayFast status'     => (string) ($post['payment_status'] ?? ''),
        'PayFast payment ID' => (string) ($post['pf_payment_id'] ?? ''),
    ];
    $table = '';
    $text = strip_tags($intro) . "\n\n";
    foreach ($rows as $k => $v) {
        if ($v === '') continue;
        $table .= '<tr><td style="padding:4px 12px 4px 0;color:#777">' . h($k) . '</td><td style="padding:4px 0"><strong>' . h($v) . '</strong></td></tr>';
        $text .= "{$k}: {$v}\n";
    }
    $dash = rtrim(tsaw_config()['site_url'], '/') . '/admin.php?view=orders';
    $html = '<div style="font-family:Georgia,serif;max-width:560px;color:#222;line-height:1.5"><p>' . $intro . '</p>'
        . '<table style="border-collapse:collapse;font-size:15px">' . $table . '</table>'
        . '<p><a href="' . h($dash) . '" style="background:#0b1424;color:#f3ecdc;padding:10px 18px;border-radius:6px;text-decoration:none;display:inline-block">Open the dashboard</a></p></div>';
    tsaw_mail($to, $subject, $html, $text . "\nDashboard: {$dash}\n");
}

// Handles one notice. $post is $_POST as received, $ip the sender's address.
// -> a short result, also logged.
function payfast_handle_notice(mysqli $db, array $post, string $ip): string
{
    $id = (int) ($post['custom_int1'] ?? 0);
    if ($id <= 0 && preg_match('/^TSAW-(\d+)$/', (string) ($post['m_payment_id'] ?? ''), $m)) $id = (int) $m[1];
    $o = $id > 0 ? order_get($db, $id) : null;
    $reject = function (string $why) use ($db, $id, $post, $o) {
        payfast_log($db, $o ? $id : null, $post, 'turned away: ' . $why);
        payfast_alert_author('PayFast notice turned away' . ($o ? ': ' . order_ref($id) : ''),
            'A PayFast payment notice was turned away (' . h($why) . '). Check the payment on my.payfast.io (Transactions) or in PayFast&rsquo;s &ldquo;You received&rdquo; email. If PayFast has the money, mark the order <strong>Paid</strong> in the dashboard.',
            $post, $o);
        return 'turned away: ' . $why;
    };

    if (!payfast_notice_signature_ok($post)) return $reject('signature does not match');
    if (!$o) return $reject('no such order');
    if ((string) ($post['merchant_id'] ?? '') !== payfast_settings()['merchant_id']) return $reject('a different merchant ID');
    $status = (string) ($post['payment_status'] ?? '');
    if ($status === 'COMPLETE') {
        $want = $o['price'] === null ? null : (float) $o['price'];
        $got = (float) ($post['amount_gross'] ?? -1);
        if ($want === null || abs($want - $got) > 0.01) return $reject('amount R' . ($post['amount_gross'] ?? '?') . ', but the order is ' . ($want === null ? 'not priced' : 'R' . $o['price']));
    }
    $listed = payfast_ip_listed($ip);
    if (!payfast_server_confirms(payfast_notice_string($post))) {
        return $reject('PayFast did not confirm it' . ($listed ? '' : ' (sent from ' . $ip . ', not a PayFast address)'));
    }

    if ($status !== 'COMPLETE') {
        payfast_log($db, $id, $post, 'noted: ' . $status);
        return 'noted: ' . $status;
    }
    if (invoice_is_paid($o)) {
        payfast_log($db, $id, $post, 'already paid');
        return 'already paid';
    }
    $pf = mb_substr((string) ($post['pf_payment_id'] ?? ''), 0, 64);
    $st = $db->prepare("UPDATE orders SET status = 'paid', paid_via = 'payfast', pf_payment_id = ?, paid_at = NOW(), updated_at = NOW() WHERE id = ? AND status NOT IN ('paid', 'sent')");
    $st->bind_param('si', $pf, $id);
    $st->execute();
    $changed = $st->affected_rows > 0;
    $st->close();
    if (!$changed) {
        payfast_log($db, $id, $post, 'already paid');
        return 'already paid';
    }
    $o = order_get($db, $id) ?? $o;

    // The buyer: an e-book goes out at once with the paid invoice; otherwise the receipt.
    $sent = '';
    if (order_is_ebook((string) $o['copies'])) {
        $err = order_send_ebook($db, $id);
        if ($err === null) {
            $sent = 'Download link emailed to the buyer.';
        } else {
            $sent = 'The download link was NOT sent: ' . $err . ' Send it from the dashboard.';
            invoice_send($o, 'paid');
        }
    } elseif (!empty($o['email'])) {
        $sent = invoice_send($o, 'paid') === null ? 'Receipt emailed to the buyer.' : 'The receipt email did not go out; send it from the dashboard.';
    }
    $note = order_is_ebook((string) $o['copies']) ? $sent : 'Please prepare it for The Courier Guy. ' . $sent;
    payfast_alert_author('Paid with PayFast: ' . order_ref($id),
        'Order <strong>' . h(order_ref($id)) . '</strong> has been paid with PayFast and is marked Paid. ' . h($note), $post, $o);
    payfast_log($db, $id, $post, 'paid');
    return 'paid';
}

// For the dashboard's PayFast check: what the site pays into, without giving secrets away.
function payfast_check(): array
{
    $p = payfast_settings();
    $problems = [];
    if ($p['merchant_id'] === '') $problems[] = 'No merchant ID (payfast → merchant_id in tsaw-config.php).';
    if ($p['merchant_key'] === '') $problems[] = 'No merchant key (payfast → merchant_key).';
    if ($p['passphrase'] === '') $problems[] = 'No passphrase. Set one on my.payfast.io (Settings → Developer settings) and add it here: it protects the payment signature.';
    if (invoice_secret() === '') $problems[] = 'No moderation_secret (or invoice_secret): payment links need it.';
    if ($p['mode'] === 'live' && $p['merchant_id'] === '10000100') $problems[] = 'Mode is live but the merchant ID is PayFast\'s sandbox one.';
    if (!function_exists('curl_init') && !ini_get('allow_url_fopen')) $problems[] = 'This server can\'t call PayFast to confirm payments (no cURL and allow_url_fopen is off).';
    return [
        'enabled'     => payfast_enabled(),
        'mode'        => $p['mode'],
        'merchant_id' => $p['merchant_id'],
        'key'         => $p['merchant_key'] === '' ? 'not set' : strlen($p['merchant_key']) . ' characters, ends in …' . substr($p['merchant_key'], -4),
        'passphrase'  => $p['passphrase'] === '' ? 'not set' : strlen($p['passphrase']) . ' characters',
        'problems'    => $problems,
    ];
}

function payfast_recent_notices(mysqli $db, int $limit = 20): array
{
    try {
        $st = $db->prepare('SELECT * FROM payfast_notices ORDER BY id DESC LIMIT ?');
        $st->bind_param('i', $limit);
        $st->execute();
        $rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);
        $st->close();
        return $rows;
    } catch (\Throwable $e) {
        return [];   // the table isn't there until sql/schema.sql is run again
    }
}
