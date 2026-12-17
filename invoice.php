<?php
/*
 * A buyer's invoice, opened from the link in their email (/invoice.php?o=ID&t=TOKEN).
 * Print it or save it as a PDF with the browser's Print. Never indexed.
 */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/mail.php';
require __DIR__ . '/includes/orders.php';
require __DIR__ . '/includes/layout.php';
tsaw_headers();
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: private, no-store');
header('Referrer-Policy: no-referrer');
// The invoice uses inline styles (the same HTML as the email), so this page alone allows
// them. Still no scripts at all.
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; script-src 'none'; form-action 'none'; frame-ancestors 'none'; base-uri 'none'");

$id = (int) ($_GET['o'] ?? 0);
$t = (string) ($_GET['t'] ?? '');
$db = invoice_token_ok($id, $t) ? db() : null;
$o = $db ? order_get($db, $id) : null;
if (!$o || $o['price'] === null || $o['status'] === 'cancelled') {
    http_response_code(404);
}
?><!DOCTYPE html>
<html lang="en-ZA">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= $o ? 'Invoice ' . h(order_ref($id)) : 'Invoice not found' ?> | <?= h(BOOK_TITLE) ?></title>
<link rel="icon" type="image/png" href="/assets/favicon.png">
<style>
  body { margin: 0; background: #f2f0ea; color: #222; font-family: Georgia, serif; }
  .sheet { max-width: 720px; margin: 24px auto; background: #fff; padding: 32px; border-radius: 8px; box-shadow: 0 1px 4px rgba(0,0,0,.12); }
  .tip { max-width: 720px; margin: 16px auto 0; padding: 0 16px; font-size: 14px; color: #555; }
  @media (max-width: 640px) { .sheet { margin: 12px; padding: 18px; } }
  @media print { body { background: #fff; } .sheet { box-shadow: none; margin: 0; padding: 0; } .tip { display: none; } }
</style>
</head>
<body>
<?php if ($o && $o['price'] !== null && $o['status'] !== 'cancelled'): ?>
  <p class="tip">To keep a copy, use your browser's <strong>Print</strong> and choose <strong>Save as PDF</strong>.</p>
  <?php if (isset($_GET['paid']) && !invoice_is_paid($o)): ?>
    <p class="tip"><strong>Thank you!</strong> Your payment is being confirmed by PayFast. You will get an email<?= order_is_ebook((string) $o['copies']) ? ' with your download link' : ' receipt' ?> in a few minutes, and this invoice will show PAID.</p>
  <?php elseif (isset($_GET['paid'])): ?>
    <p class="tip"><strong>Thank you! Your payment is received.</strong><?= order_is_ebook((string) $o['copies']) ? ' Your download link has been emailed to you.' : '' ?></p>
  <?php endif; ?>
  <main class="sheet"><?= invoice_html($o) ?></main>
<?php else: ?>
  <main class="sheet"><h1 style="margin-top:0">Invoice not found</h1><p>This link is not valid any more. Please reply to your order email or WhatsApp us and we will send it again.</p></main>
<?php endif; ?>
</body>
</html>
