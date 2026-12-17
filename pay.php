<?php
/*
 * Pay for an order with PayFast: /pay.php?o=ID&t=TOKEN (the invoice token), linked from
 * the invoice, its email and the pop-up after ordering. Shows the order and a button that
 * posts it, signed, to PayFast (includes/payfast.php). No scripts: the buyer presses it.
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
// This page's one form goes to PayFast, which forwards it to its own payment pages on
// other addresses (PayFast by network): a browser checks form-action on every hop of that
// forwarding, so any https address is allowed here. Still no scripts at all.
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; script-src 'none'; form-action https:; frame-ancestors 'none'; base-uri 'none'");

$id = (int) ($_GET['o'] ?? 0);
$t = (string) ($_GET['t'] ?? '');
$db = invoice_token_ok($id, $t) ? db() : null;
$o = $db ? order_get($db, $id) : null;
$state = !$o || $o['status'] === 'cancelled' ? 'missing'
    : (invoice_is_paid($o) ? 'paid' : ($o['price'] === null ? 'unpriced' : (payfast_enabled() ? 'pay' : 'off')));
if ($state === 'missing') http_response_code(404);
$fields = $state === 'pay' ? payfast_checkout_fields($o) : [];
$details = trim((string) (tsaw_config()['payment_details'] ?? ''));
?><!DOCTYPE html>
<html lang="en-ZA">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= $o ? 'Pay for order ' . h(order_ref($id)) : 'Order not found' ?> | <?= h(BOOK_TITLE) ?></title>
<link rel="icon" type="image/png" href="/assets/favicon.png">
<style>
  body { margin: 0; background: #f2f0ea; color: #222; font-family: Georgia, serif; line-height: 1.5; }
  .sheet { max-width: 560px; margin: 24px auto; background: #fff; padding: 28px; border-radius: 8px; box-shadow: 0 1px 4px rgba(0,0,0,.12); }
  h1 { margin: 0 0 12px; font-size: 24px; }
  dl { display: grid; grid-template-columns: max-content 1fr; gap: 6px 14px; margin: 16px 0; }
  dt { color: #666; } dd { margin: 0; }
  .total { font-size: 20px; font-weight: bold; }
  .pay { background: #e2b04a; color: #0b1424; border: 0; padding: 14px 22px; border-radius: 6px; font: bold 17px Georgia, serif; cursor: pointer; width: 100%; }
  .pay:hover, .pay:focus-visible { background: #d39d2f; }
  .muted { color: #555; font-size: 14px; }
  .eft { margin-top: 18px; padding: 12px 14px; background: #f6f1e4; border-radius: 6px; font-size: 14px; }
  a { color: #0b1424; }
  @media (max-width: 640px) { .sheet { margin: 12px; padding: 18px; } }
</style>
</head>
<body>
<main class="sheet">
<?php if ($state === 'missing'): ?>
  <h1>Order not found</h1>
  <p>This link is not valid any more. Please reply to your order email or WhatsApp us and we will send it again.</p>
<?php else: $inv = invoice_link($id); ?>
  <h1>Pay for order <?= h(order_ref($id)) ?></h1>
  <dl>
    <dt>Book</dt><dd><?= h(invoice_line($o)) ?></dd>
    <dt>Name</dt><dd><?= h($o['name']) ?></dd>
    <dt>Total</dt><dd class="total"><?= h(invoice_money($o['price'] === null ? null : (int) $o['price'])) ?></dd>
  </dl>
  <?php if ($state === 'paid'): ?>
    <p><strong>This order is paid.</strong> Thank you! <a href="<?= h($inv) ?>">See your invoice</a>.</p>
  <?php elseif ($state === 'unpriced'): ?>
    <p><?= h(BOOK_AUTHOR) ?> will contact you to confirm the price. Your invoice, with a payment link, follows by email.</p>
  <?php elseif ($state === 'off'): ?>
    <p>Paying online is not open yet. <?= $details !== '' ? 'Please pay by bank transfer:' : h(BOOK_AUTHOR) . ' will contact you to arrange payment.' ?></p>
  <?php else: ?>
    <form method="post" action="<?= h(payfast_process_url()) ?>">
      <?php foreach ($fields as $k => $v): ?><input type="hidden" name="<?= h($k) ?>" value="<?= h($v) ?>">
      <?php endforeach; ?>
      <button class="pay" type="submit">Pay <?= h(invoice_money((int) $o['price'])) ?> with PayFast</button>
    </form>
    <p class="muted">You pay on PayFast&rsquo;s secure page: card, Instant EFT and the other ways PayFast offers. Your card details go to PayFast, never to this site. <?= order_is_ebook((string) $o['copies']) ? 'Once it is paid, your download link arrives by email within minutes.' : 'Once it is paid, you get a receipt by email and your book is prepared for The Courier Guy.' ?></p>
  <?php endif; ?>
  <?php if (in_array($state, ['pay', 'off'], true) && $details !== ''): ?>
    <div class="eft"><strong>Or pay by bank transfer</strong><br><?= nl2br(h($details)) ?><br>Use <strong><?= h(order_ref($id)) ?></strong> as the reference.</div>
  <?php endif; ?>
  <?php if ($inv !== ''): ?><p class="muted"><a href="<?= h($inv) ?>">View or print your invoice</a></p><?php endif; ?>
<?php endif; ?>
</main>
</body>
</html>
