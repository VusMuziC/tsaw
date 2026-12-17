<?php
/*
 * Invoices and the emails that go to buyers as an order moves along:
 *   - when they order: the invoice, with how to pay;
 *   - when the author marks it Paid: a receipt (the invoice marked PAID);
 *   - when a printed copy is marked Sent: "on its way", with the tracking number if given;
 *   - the e-book download email also carries the paid invoice.
 * The order number is the invoice number (TSAW-0007). Not a tax invoice: TSAW is a sole
 * proprietor; prices are as advertised.
 *
 * Buyers can open and print their invoice at /invoice.php?o=ID&t=TOKEN. The token is an
 * HMAC of the order id with a server secret (invoice_secret, else moderation_secret),
 * so nothing extra is stored and only someone with the email has the link.
 */
declare(strict_types=1);

require_once __DIR__ . '/payfast.php';

const SUPPLIER = [
    'trading'  => 'The System Always Wins (TSAW)',
    'status'   => 'Sole Proprietor',
    'address'  => 'R45, Langebaanweg, 7375, Western Cape, South Africa',
    'website'  => 'www.tsaw.co.za',
    'phone'    => '064 047 1895',
];

// The public email: shown on the site and invoices, and where buyers' replies go.
// Never the author's personal address (author_email), which only gets order alerts.
function tsaw_contact_email(): string
{
    $c = tsaw_config();
    $e = trim((string) ($c['contact_email'] ?? ''));
    if ($e === '') {
        $from = (string) (($c['mail']['from_email'] ?? '') ?: '');
        if ($from !== '' && !str_starts_with(strtolower($from), 'noreply')) $e = $from;
    }
    return filter_var($e, FILTER_VALIDATE_EMAIL) ? $e : '';
}

function invoice_secret(): string
{
    $c = tsaw_config();
    return (string) (($c['invoice_secret'] ?? '') ?: ($c['moderation_secret'] ?? ''));
}
function invoice_token(int $id): string
{
    return substr(hash_hmac('sha256', 'invoice:' . $id, invoice_secret()), 0, 32);
}
function invoice_link(int $id): string
{
    if (invoice_secret() === '') return '';
    return rtrim(tsaw_config()['site_url'], '/') . '/invoice.php?o=' . $id . '&t=' . invoice_token($id);
}
function invoice_token_ok(int $id, string $t): bool
{
    return $id > 0 && invoice_secret() !== '' && preg_match('/^[0-9a-f]{32}$/', $t) && hash_equals(invoice_token($id), $t);
}

function invoice_is_paid(array $o): bool
{
    return in_array((string) $o['status'], ['paid', 'sent'], true);
}
function invoice_line(array $o): string
{
    switch ((string) $o['copies']) {
        case 'ebook': return BOOK_TITLE . ' (e-book, PDF), sent as a personal download link';
        case '1':     return BOOK_TITLE . ' (paperback) x 1, including standard delivery within South Africa';
        case '2':     return BOOK_TITLE . ' (paperback) x 2, including standard delivery within South Africa';
        default:      return BOOK_TITLE . ' (paperback), copies as agreed, including standard delivery within South Africa';
    }
}
function invoice_money($n): string
{
    return $n === null ? 'To be confirmed' : 'R' . number_format((float) $n, 2, '.', ' ');
}
function invoice_date(string $dt): string
{
    $t = strtotime($dt);
    return $t ? date('j F Y', $t) : '';
}

// The invoice itself, with inline styles so it reads the same in an email and on the page.
function invoice_html(array $o): string
{
    $id = (int) $o['id'];
    $paid = invoice_is_paid($o);
    $price = $o['price'] === null ? null : (int) $o['price'];
    $contact = tsaw_contact_email();
    $td = 'padding:8px 10px;border-bottom:1px solid #ddd;vertical-align:top';
    $buyer = h($o['name']) . '<br>' . h($o['phone']) . (!empty($o['email']) ? '<br>' . h($o['email']) : '')
        . (!empty($o['address']) ? '<br>' . nl2br(h($o['address'])) : (!empty($o['area']) ? '<br>' . h($o['area']) : ''));
    $pay = '';
    if (!$paid && $price !== null) {
        $details = trim((string) (tsaw_config()['payment_details'] ?? ''));
        $online = payfast_can_pay($o) ? payfast_pay_link($id) : '';
        $pay = '<div style="margin-top:16px;padding:12px 14px;background:#f6f1e4;border-radius:6px">'
            . '<strong>How to pay</strong><br>'
            . ($online !== '' ? '<a href="' . h($online) . '" style="background:#e2b04a;color:#0b1424;padding:10px 18px;border-radius:6px;text-decoration:none;display:inline-block;font-weight:bold;margin:8px 0">Pay now with PayFast</a><br>'
                . '<span style="font-size:14px;color:#555">Card, Instant EFT and other ways, on PayFast&rsquo;s secure page.</span>'
                . ($details !== '' ? '<br><br><strong>Or by bank transfer</strong><br>' : '') : '')
            . ($details !== '' ? nl2br(h($details)) . '<br>Use <strong>' . h(order_ref($id)) . '</strong> as the payment reference.'
                : ($online !== '' ? '' : h(BOOK_AUTHOR) . ' will contact you on ' . h($o['phone']) . ' to arrange payment. Use <strong>' . h(order_ref($id)) . '</strong> as the payment reference.'))
            . '</div>';
    }
    return '<div style="font-family:Georgia,serif;max-width:640px;color:#222;line-height:1.5">'
        . '<table style="width:100%;border-collapse:collapse"><tr>'
        . '<td style="vertical-align:top"><div style="font-size:22px;font-weight:bold">' . h(BOOK_TITLE) . '</div>'
        . '<div style="color:#555;font-size:14px">' . h(SUPPLIER['trading']) . '<br>' . h(BOOK_AUTHOR) . ', ' . h(SUPPLIER['status']) . '<br>' . h(SUPPLIER['address'])
        . '<br>' . h(SUPPLIER['phone']) . ($contact !== '' ? ' &middot; ' . h($contact) : '') . '<br>' . h(SUPPLIER['website']) . '</div></td>'
        . '<td style="vertical-align:top;text-align:right"><div style="font-size:26px;font-weight:bold;letter-spacing:1px">INVOICE</div>'
        . '<div style="font-size:14px;color:#555">No. <strong style="color:#222">' . h(order_ref($id)) . '</strong><br>Date ' . h(invoice_date((string) $o['created_at'])) . '</div>'
        . '<div style="margin-top:6px;display:inline-block;padding:3px 10px;border-radius:12px;font-size:13px;font-weight:bold;'
        . ($paid ? 'background:#e3f4e1;color:#1d6b1a">PAID' : 'background:#fbeed0;color:#7a4b00">AMOUNT DUE') . '</div></td>'
        . '</tr></table>'
        . '<div style="margin:18px 0 8px"><strong>Bill to</strong><br><span style="font-size:15px">' . $buyer . '</span></div>'
        . '<table style="width:100%;border-collapse:collapse;font-size:15px;margin-top:8px">'
        . '<tr><th style="' . $td . ';text-align:left;background:#f3f3f3">Description</th><th style="' . $td . ';text-align:right;background:#f3f3f3">Amount</th></tr>'
        . '<tr><td style="' . $td . '">' . h(invoice_line($o)) . '</td><td style="' . $td . ';text-align:right;white-space:nowrap">' . h(invoice_money($price)) . '</td></tr>'
        . '<tr><td style="' . $td . ';text-align:right"><strong>' . ($paid ? 'Total paid' : 'Total due') . '</strong></td><td style="' . $td . ';text-align:right;white-space:nowrap"><strong>' . h(invoice_money($price)) . '</strong></td></tr>'
        . '</table>'
        . '<p style="font-size:13px;color:#555;margin-top:8px">Prices in South African Rand. Delivery within South Africa is included for printed copies; the e-book has no delivery charge.</p>'
        . $pay
        . '<p style="font-size:13px;color:#555;margin-top:16px">Delivery, cancellations and refunds: ' . h(rtrim(tsaw_config()['site_url'], '/')) . '/terms.php</p>'
        . '</div>';
}

function invoice_text(array $o): string
{
    $id = (int) $o['id'];
    $paid = invoice_is_paid($o);
    $price = $o['price'] === null ? null : (int) $o['price'];
    $t = 'INVOICE ' . order_ref($id) . ' (' . ($paid ? 'PAID' : 'amount due') . ')' . "\nDate: " . invoice_date((string) $o['created_at']) . "\n\n"
        . SUPPLIER['trading'] . "\n" . BOOK_AUTHOR . ', ' . SUPPLIER['status'] . "\n" . SUPPLIER['address'] . "\n" . SUPPLIER['phone'] . "\n\n"
        . 'Bill to: ' . $o['name'] . ', ' . $o['phone'] . "\n\n"
        . invoice_line($o) . ': ' . invoice_money($price) . "\n"
        . ($paid ? 'Total paid: ' : 'Total due: ') . invoice_money($price) . "\n";
    if (!$paid && $price !== null) {
        $details = trim((string) (tsaw_config()['payment_details'] ?? ''));
        $online = payfast_can_pay($o) ? payfast_pay_link($id) : '';
        if ($online !== '') $t .= "\nPay now with PayFast (card, Instant EFT and other ways): {$online}\n";
        if ($details !== '' || $online === '') {
            $t .= "\n" . ($online !== '' ? 'Or by bank transfer: ' : 'How to pay: ') . ($details !== '' ? $details : BOOK_AUTHOR . ' will contact you to arrange payment.') . "\nPayment reference: " . order_ref($id) . "\n";
        }
    }
    return $t;
}

function invoice_email_wrap(string $intro, array $o, string $after = ''): string
{
    $link = invoice_link((int) $o['id']);
    return '<div style="font-family:Georgia,serif;max-width:640px;color:#222;line-height:1.5">' . $intro
        . '<div style="margin:18px 0;padding:18px;border:1px solid #ddd;border-radius:8px">' . invoice_html($o) . '</div>'
        . ($link !== '' ? '<p><a href="' . h($link) . '" style="color:#0b1424">View or print this invoice</a></p>' : '')
        . $after
        . '<p style="color:#777;font-size:13px">Questions? Reply to this email' . (SUPPLIER['phone'] !== '' ? ' or WhatsApp ' . h(SUPPLIER['phone']) : '') . '.</p></div>';
}

// Sends one of the buyer emails. $kind: 'invoice' | 'paid' | 'sent'. -> null when sent, else why not.
function invoice_send(array $o, string $kind, string $tracking = ''): ?string
{
    if (empty($o['email'])) return 'This order has no email address.';
    $id = (int) $o['id'];
    $ref = order_ref($id);
    $ebook = order_is_ebook((string) $o['copies']);
    $link = invoice_link($id);
    if ($kind === 'invoice') {
        if ($o['price'] === null) {
            $html = '<div style="font-family:Georgia,serif;max-width:560px;color:#222;line-height:1.5"><h2 style="margin:0 0 12px">Thank you for your order</h2>'
                . '<p>We received your order <strong>' . h($ref) . '</strong> for <em>' . h(BOOK_TITLE) . '</em>. ' . h(BOOK_AUTHOR)
                . ' will contact you on ' . h($o['phone']) . ' to confirm the price, then your invoice follows by email.</p>'
                . '<p style="color:#777;font-size:13px">Questions? Reply to this email.</p></div>';
            $text = "Thank you for your order\n\nWe received your order {$ref} for " . BOOK_TITLE . '. ' . BOOK_AUTHOR . " will contact you to confirm the price, then your invoice follows by email.\n";
            $subject = "Your order {$ref}: " . BOOK_TITLE;
        } else {
            $next = $ebook ? 'Once payment is confirmed, your personal download link arrives by email.'
                : 'Once payment is confirmed, your book is prepared for dispatch within 1 to 3 working days and delivered by The Courier Guy.';
            $html = invoice_email_wrap('<h2 style="margin:0 0 12px">Thank you for your order</h2><p>Here is your invoice for <em>' . h(BOOK_TITLE) . '</em>. ' . h($next) . '</p>', $o);
            $text = "Thank you for your order\n\n" . invoice_text($o) . "\n{$next}\n" . ($link !== '' ? "View or print the invoice: {$link}\n" : '');
            $subject = "Invoice {$ref}: " . BOOK_TITLE;
        }
    } elseif ($kind === 'paid') {
        $o['status'] = 'paid';
        $next = $ebook ? 'Your personal download link follows by email.' : 'Your book is being prepared for dispatch; you will get another email when it is on its way.';
        $html = invoice_email_wrap('<h2 style="margin:0 0 12px">Payment received</h2><p>Thank you. Your payment for order <strong>' . h($ref) . '</strong> is received. ' . h($next) . '</p>', $o);
        $text = "Payment received\n\nThank you. Your payment for order {$ref} is received. {$next}\n\n" . invoice_text($o) . ($link !== '' ? "\nInvoice: {$link}\n" : '');
        $subject = "Payment received: {$ref}";
    } elseif ($kind === 'sent') {
        if ($ebook) return 'E-books are sent with the download link.';
        $track = trim($tracking);
        $html = '<div style="font-family:Georgia,serif;max-width:560px;color:#222;line-height:1.5"><h2 style="margin:0 0 12px">Your book is on its way</h2>'
            . '<p>Your order <strong>' . h($ref) . '</strong> of <em>' . h(BOOK_TITLE) . '</em> has been handed to The Courier Guy. Delivery usually takes 3 to 7 working days, depending on where you are.</p>'
            . ($track !== '' ? '<p>Tracking number: <strong>' . h($track) . '</strong><br>Track it at <a href="https://www.thecourierguy.co.za">thecourierguy.co.za</a>.</p>' : '')
            . ($link !== '' ? '<p><a href="' . h($link) . '" style="color:#0b1424">Your invoice</a></p>' : '')
            . '<p style="color:#777;font-size:13px">If it arrives damaged or something is wrong, reply to this email within 7 days. See ' . h(rtrim(tsaw_config()['site_url'], '/')) . '/terms.php</p></div>';
        $text = "Your book is on its way\n\nYour order {$ref} has been handed to The Courier Guy. Delivery usually takes 3 to 7 working days.\n"
            . ($track !== '' ? "Tracking number: {$track} (thecourierguy.co.za)\n" : '') . ($link !== '' ? "Invoice: {$link}\n" : '');
        $subject = "On its way: order {$ref}";
    } else {
        return 'Unknown email.';
    }
    return tsaw_mail((string) $o['email'], $subject, $html, $text, tsaw_contact_email()) ? null : 'The email did not go out. Try again in a minute.';
}
