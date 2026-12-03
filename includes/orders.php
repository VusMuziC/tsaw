<?php
/*
 * Orders placed on the site. The buyer fills in the order form; it is saved, the author is
 * emailed straight away (reply goes to the buyer), and the buyer gets a confirmation if
 * they gave an email address. Payment and delivery are arranged by the author, as on
 * WhatsApp; this just makes sure no order is missed. The admin dashboard lists them.
 */
declare(strict_types=1);

const ORDER_STATUSES = [
    'new'       => 'New',
    'contacted' => 'Contacted',
    'paid'      => 'Paid',
    'sent'      => 'Sent / collected',
    'cancelled' => 'Cancelled',
];
const ORDERS_PER_IP_PER_DAY = 5;
const EBOOK_LINK_DAYS = 7;       // a download link works for this many days
const EBOOK_MAX_DOWNLOADS = 5;   // and this many downloads
const EBOOK_FILENAME = 'The System Always Wins - Francisco Chirindza.pdf';

// The copies a buyer can choose, with the price shown (prices from tsaw-config.php).
function order_options(): array
{
    $c = tsaw_config();
    return [
        '1'    => ['label' => '1 copy', 'price' => (int) $c['price_one']],
        '2'    => ['label' => '2 copies', 'price' => (int) $c['price_two']],
        'more' => ['label' => 'More than 2 copies', 'price' => null], // the author confirms the price
        'ebook' => ['label' => 'E-book (PDF)', 'price' => (int) $c['price_ebook']],
    ];
}

function order_is_ebook(string $copies): bool
{
    return $copies === 'ebook';
}

function order_ref(int $id): string
{
    return 'TSAW-' . str_pad((string) $id, 4, '0', STR_PAD_LEFT);
}

// -> ['data' => [...]] or ['errors' => [...], 'data' => [...]]
function order_validate(array $in): array
{
    $one = fn(string $k) => trim(preg_replace('/\s+/u', ' ', (string) ($in[$k] ?? '')));
    $d = [
        'name'    => $one('name'),
        'phone'   => $one('phone'),
        'email'   => trim((string) ($in['email'] ?? '')),
        'copies'  => (string) ($in['copies'] ?? ''),
        'area'    => $one('area'),
        'address' => trim(str_replace("\r\n", "\n", (string) ($in['address'] ?? ''))),
        'notes'   => trim(str_replace("\r\n", "\n", (string) ($in['notes'] ?? ''))),
        'consent' => ($in['consent'] ?? '') === 'yes',
    ];
    $e = [];
    if ($d['name'] === '' || mb_strlen($d['name']) > 100) $e[] = 'Please enter your name.';
    $digits = preg_replace('/\D/', '', $d['phone']);
    if (strlen($digits) < 9 || strlen($digits) > 15) $e[] = 'Please enter a phone number we can reach you on (WhatsApp is fine).';
    $ebook = order_is_ebook($d['copies']);
    if ($ebook && !filter_var($d['email'], FILTER_VALIDATE_EMAIL)) $e[] = 'Please enter your email address: the e-book download link is sent there.';
    elseif ($d['email'] !== '' && !filter_var($d['email'], FILTER_VALIDATE_EMAIL)) $e[] = 'That email address does not look right. You can also leave it empty.';
    if (!isset(order_options()[$d['copies']])) $e[] = 'Please choose how many copies.';
    if (!$ebook && ($d['area'] === '' || mb_strlen($d['area']) > 120)) $e[] = 'Please tell us your town or area, so delivery can be arranged.';
    if (mb_strlen($d['area']) > 120) $e[] = 'The town or area is too long.';
    if (mb_strlen($d['address']) > 500) $e[] = 'The delivery address is too long.';
    if (mb_strlen($d['notes']) > 1000) $e[] = 'The note is too long.';
    if (!$d['consent']) $e[] = 'Please tick the box so the author may contact you about this order.';
    return $e ? ['errors' => $e, 'data' => $d] : ['data' => $d];
}

function order_too_many(mysqli $db, string $ipHash): bool
{
    $st = $db->prepare('SELECT COUNT(*) FROM orders WHERE ip_hash = ? AND created_at > (NOW() - INTERVAL 1 DAY)');
    $st->bind_param('s', $ipHash);
    $st->execute();
    $n = (int) $st->get_result()->fetch_row()[0];
    $st->close();
    return $n >= ORDERS_PER_IP_PER_DAY;
}

function order_save(mysqli $db, array $d, string $ipHash): int
{
    $opt = order_options()[$d['copies']];
    $price = $opt['price'];
    $email = $d['email'] !== '' ? $d['email'] : null;
    $address = $d['address'] !== '' ? $d['address'] : null;
    $notes = $d['notes'] !== '' ? $d['notes'] : null;
    $st = $db->prepare('INSERT INTO orders (name, phone, email, copies, price, area, address, notes, ip_hash) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $st->bind_param('ssssissss', $d['name'], $d['phone'], $email, $d['copies'], $price, $d['area'], $address, $notes, $ipHash);
    $st->execute();
    $id = (int) $db->insert_id;
    $st->close();
    return $id;
}

function order_wa_number(string $phone): string
{
    $digits = preg_replace('/\D/', '', $phone);
    return str_starts_with($digits, '0') ? '27' . substr($digits, 1) : $digits;
}

// Email the author the order; reply goes to the buyer when they gave an email address.
function order_notify_author(int $id, array $d): bool
{
    $to = tsaw_config()['author_email'];
    if ($to === '') return false;
    $opt = order_options()[$d['copies']];
    $rows = [
        'Order'    => order_ref($id),
        'Name'     => $d['name'],
        'Phone'    => $d['phone'],
        'Email'    => $d['email'] !== '' ? $d['email'] : '(not given)',
        'Copies'   => $opt['label'] . ($opt['price'] !== null ? ' (R' . $opt['price'] . ')' : ' (confirm the price with the buyer)'),
        'Area'     => $d['area'] !== '' ? $d['area'] : '(not needed for the e-book)',
    ];
    if ($d['address'] !== '') $rows['Address'] = $d['address'];
    if ($d['notes'] !== '') $rows['Note'] = $d['notes'];
    $table = '';
    foreach ($rows as $k => $v) {
        $table .= '<tr><td style="padding:4px 12px 4px 0;color:#777;vertical-align:top">' . h($k) . '</td><td style="padding:4px 0;color:#222;white-space:pre-wrap">' . h($v) . '</td></tr>';
    }
    $wa = 'https://wa.me/' . order_wa_number($d['phone']) . '?text=' . rawurlencode('Hi ' . $d['name'] . ', this is Francisco about your order ' . order_ref($id) . ' of The System Always Wins.');
    $dash = rtrim(tsaw_config()['site_url'], '/') . '/admin.php?view=orders';
    $next = order_is_ebook($d['copies'])
        ? 'E-book: once the buyer has paid, open the dashboard and press <strong>Send download link</strong>. The site emails them a personal link.'
        : 'Arrange payment and delivery with the buyer, then update the order in the dashboard.';
    $html = '<div style="font-family:Georgia,serif;max-width:560px;color:#222;line-height:1.5">'
        . '<h2 style="margin:0 0 12px">New book order ' . h(order_ref($id)) . '</h2>'
        . '<table style="border-collapse:collapse;font-size:15px">' . $table . '</table>'
        . '<p>' . $next . '</p>'
        . '<p style="margin-top:18px"><a href="' . h($wa) . '" style="background:#25d366;color:#062b14;padding:10px 18px;border-radius:6px;text-decoration:none;display:inline-block;margin-right:8px">WhatsApp the buyer</a>'
        . '<a href="' . h($dash) . '" style="background:#0b1424;color:#f3ecdc;padding:10px 18px;border-radius:6px;text-decoration:none;display:inline-block">Open the dashboard</a></p></div>';
    $text = 'New book order ' . order_ref($id) . "\n\n";
    foreach ($rows as $k => $v) $text .= "{$k}: {$v}\n";
    $text .= "\n" . strip_tags($next) . "\nWhatsApp the buyer: {$wa}\nDashboard: {$dash}\n";
    $subject = 'New order ' . order_ref($id) . ': ' . $opt['label'] . ' for ' . $d['name'];
    return tsaw_mail($to, $subject, $html, $text, $d['email']);
}

// A short confirmation to the buyer, when they gave an email address.
function order_confirm_buyer(int $id, array $d): bool
{
    if ($d['email'] === '') return false;
    $opt = order_options()[$d['copies']];
    $what = $opt['label'] . ($opt['price'] !== null ? ' (R' . $opt['price'] . ')' : '');
    $html = '<div style="font-family:Georgia,serif;max-width:560px;color:#222;line-height:1.5">'
        . '<h2 style="margin:0 0 12px">Thank you for your order</h2>'
        . '<p>We received your order <strong>' . h(order_ref($id)) . '</strong> for <em>' . h(BOOK_TITLE) . '</em>: ' . h($what) . '.</p>'
        . '<p>' . h(BOOK_AUTHOR) . ' will contact you on ' . h($d['phone']) . ' to arrange payment' . (order_is_ebook($d['copies']) ? '. Once it is confirmed, your download link arrives by email.' : ' and delivery.') . '</p>'
        . '<p style="color:#777;font-size:13px">You can reply to this email with any question.</p></div>';
    $text = "Thank you for your order\n\nWe received your order " . order_ref($id) . ' for ' . BOOK_TITLE . ": {$what}.\n"
        . BOOK_AUTHOR . " will contact you on {$d['phone']} to arrange payment" . (order_is_ebook($d['copies']) ? '. Once it is confirmed, your download link arrives by email.' : ' and delivery.') . "\n";
    return tsaw_mail($d['email'], 'Your order ' . order_ref($id) . ': ' . BOOK_TITLE, $html, $text, tsaw_config()['author_email']);
}

function orders_list(mysqli $db, string $status, int $limit = 200): array
{
    if ($status === 'all') {
        $st = $db->prepare('SELECT * FROM orders ORDER BY id DESC LIMIT ?');
        $st->bind_param('i', $limit);
    } else {
        $st = $db->prepare('SELECT * FROM orders WHERE status = ? ORDER BY id DESC LIMIT ?');
        $st->bind_param('si', $status, $limit);
    }
    $st->execute();
    $rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);
    $st->close();
    return $rows;
}

function order_set_status(mysqli $db, int $id, string $status): void
{
    if (!isset(ORDER_STATUSES[$status])) return;
    $st = $db->prepare('UPDATE orders SET status = ?, updated_at = NOW() WHERE id = ?');
    $st->bind_param('si', $status, $id);
    $st->execute();
    $st->close();
}

function order_set_note(mysqli $db, int $id, string $note): void
{
    $note = mb_substr(trim($note), 0, 1000);
    $v = $note !== '' ? $note : null;
    $st = $db->prepare('UPDATE orders SET admin_note = ?, updated_at = NOW() WHERE id = ?');
    $st->bind_param('si', $v, $id);
    $st->execute();
    $st->close();
}

// ---- E-book delivery ----
// The author presses "Send download link" once the buyer has paid. The buyer gets a
// personal link (only its hash is stored) that works for EBOOK_LINK_DAYS days and
// EBOOK_MAX_DOWNLOADS downloads; sending again replaces the old link.

function ebook_file(): ?string
{
    $f = (string) (tsaw_config()['ebook_file'] ?? '');
    return ($f !== '' && is_file($f) && is_readable($f)) ? $f : null;
}

function order_get(mysqli $db, int $id): ?array
{
    $st = $db->prepare('SELECT * FROM orders WHERE id = ?');
    $st->bind_param('i', $id);
    $st->execute();
    $r = $st->get_result()->fetch_assoc();
    $st->close();
    return $r ?: null;
}

// -> null when sent, or the reason it was not.
function order_send_ebook(mysqli $db, int $id): ?string
{
    $o = order_get($db, $id);
    if (!$o || !order_is_ebook((string) $o['copies'])) return 'That is not an e-book order.';
    if (empty($o['email'])) return 'This order has no email address to send the link to.';
    if (!ebook_file()) return 'The e-book file is not on the server yet (see tsaw-private in the README).';
    $token = bin2hex(random_bytes(24));
    $hash = hash('sha256', $token);
    $days = EBOOK_LINK_DAYS;
    $st = $db->prepare("UPDATE orders SET download_hash = ?, download_expires = (NOW() + INTERVAL ? DAY), downloads = 0, status = 'sent', updated_at = NOW() WHERE id = ?");
    $st->bind_param('sii', $hash, $days, $id);
    $st->execute();
    $st->close();
    $link = rtrim(tsaw_config()['site_url'], '/') . '/download.php?o=' . $id . '&t=' . $token;
    $html = '<div style="font-family:Georgia,serif;max-width:560px;color:#222;line-height:1.5">'
        . '<h2 style="margin:0 0 12px">Your e-book is ready</h2>'
        . '<p>Thank you for buying <em>' . h(BOOK_TITLE) . '</em> (order ' . h(order_ref($id)) . ').</p>'
        . '<p><a href="' . h($link) . '" style="background:#e2b04a;color:#0b1424;padding:12px 20px;border-radius:6px;text-decoration:none;display:inline-block;font-weight:bold">Download the e-book (PDF)</a></p>'
        . '<p style="color:#555;font-size:14px">This link is for you: it works for ' . EBOOK_LINK_DAYS . ' days and up to ' . EBOOK_MAX_DOWNLOADS . ' downloads. Please do not share it or the book file. If it stops working, reply to this email.</p></div>';
    $text = "Your e-book is ready\n\nThank you for buying " . BOOK_TITLE . ' (order ' . order_ref($id) . ").\n\nDownload it here: {$link}\n\n"
        . 'The link works for ' . EBOOK_LINK_DAYS . ' days and up to ' . EBOOK_MAX_DOWNLOADS . " downloads. Please do not share it or the book file.\n";
    if (!tsaw_mail((string) $o['email'], 'Your e-book: ' . BOOK_TITLE, $html, $text, tsaw_config()['author_email'])) {
        return 'The link was made but the email did not go out. Try again in a minute.';
    }
    return null;
}

// -> the order when the link is valid and has downloads left, else null.
function ebook_check(mysqli $db, int $id, string $token): ?array
{
    if ($id <= 0 || !preg_match('/^[0-9a-f]{48}$/', $token)) return null;
    $o = order_get($db, $id);
    if (!$o || empty($o['download_hash']) || $o['status'] === 'cancelled') return null;
    if (!hash_equals((string) $o['download_hash'], hash('sha256', $token))) return null;
    if (strtotime((string) $o['download_expires']) < time()) return null;
    if ((int) $o['downloads'] >= EBOOK_MAX_DOWNLOADS) return null;
    return $o;
}

function ebook_count(mysqli $db, int $id): void
{
    $st = $db->prepare('UPDATE orders SET downloads = downloads + 1 WHERE id = ?');
    $st->bind_param('i', $id);
    $st->execute();
    $st->close();
}
