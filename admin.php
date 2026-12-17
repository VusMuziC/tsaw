<?php
/*
 * The author's dashboard: reader reviews (approve, hide, delete) and orders (status and a
 * private note). Sign-in is for the people listed under 'admins' in tsaw-config.php; see
 * includes/admin.php. Every change is a POST with the form token.
 */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/mail.php';
require __DIR__ . '/includes/reviews.php';
require __DIR__ . '/includes/orders.php';
require __DIR__ . '/includes/admin.php';
require __DIR__ . '/includes/layout.php';
tsaw_headers();
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
tsaw_session();

$db = db();
$admin = admin_current();
$errors = [];
$flash = $_SESSION['admin_flash'] ?? null;
unset($_SESSION['admin_flash']);
$madeHash = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $do = (string) ($_POST['do'] ?? '');
    if (!csrf_ok($_POST['csrf'] ?? null)) {
        $errors[] = 'The page expired. Please try again.';
    } elseif ($do === 'login') {
        if (admin_locked($db)) {
            $errors[] = 'Too many wrong passwords. Please wait 15 minutes and try again.';
        } elseif (admin_login($db, (string) ($_POST['email'] ?? ''), (string) ($_POST['password'] ?? ''))) {
            header('Location: /admin.php'); exit;
        } else {
            $errors[] = 'That email and password do not match.';
        }
    } elseif ($do === 'make_hash' && !admin_list()) {
        // Set-up only (no admin yet): turn a password into the hash for tsaw-config.php.
        $pw = (string) ($_POST['new_password'] ?? '');
        if (mb_strlen($pw) < 10) $errors[] = 'Use at least 10 characters.';
        else $madeHash = password_hash($pw, PASSWORD_DEFAULT);
    } elseif ($do === 'logout') {
        admin_logout();
        header('Location: /admin.php'); exit;
    } elseif ($admin && $db) {
        $id = (int) ($_POST['id'] ?? 0);
        $view = in_array($_POST['view'] ?? '', ['orders', 'email'], true) ? $_POST['view'] : 'reviews';
        $filter = preg_replace('/[^a-z]/', '', (string) ($_POST['filter'] ?? ''));
        try {
            if ($do === 'review_status' && in_array($_POST['status'] ?? '', ['approved', 'rejected', 'pending'], true)) {
                review_set_status($db, $id, $_POST['status']);
                $_SESSION['admin_flash'] = ['approved' => 'Approved: it shows on the site.', 'rejected' => 'Hidden from the site.', 'pending' => 'Moved back to waiting.'][$_POST['status']];
            } elseif ($do === 'review_delete') {
                review_delete($db, $id);
                $_SESSION['admin_flash'] = 'Review deleted.';
            } elseif ($do === 'order_status') {
                // Marking Paid emails the buyer a receipt; marking a printed copy Sent emails
                // "on its way" (with the tracking number if given). Only when it changes.
                $before = order_get($db, $id);
                $new = (string) ($_POST['status'] ?? '');
                order_set_status($db, $id, $new);
                $msg = order_ref($id) . ': marked ' . (ORDER_STATUSES[$new] ?? '');
                if ($before && $before['status'] !== $new && !empty($before['email']) && in_array($new, ['paid', 'sent'], true)
                    && !($new === 'sent' && order_is_ebook((string) $before['copies']))) {
                    $err = invoice_send(order_get($db, $id) ?? $before, $new, (string) ($_POST['tracking'] ?? ''));
                    $msg .= $err === null ? ($new === 'paid' ? '. Receipt emailed to the buyer.' : '. The buyer was emailed that it is on its way.') : '. ' . $err;
                }
                $_SESSION['admin_flash'] = $msg;
            } elseif ($do === 'invoice_send') {
                $o = order_get($db, $id);
                $err = $o ? invoice_send($o, invoice_is_paid($o) ? 'paid' : 'invoice') : 'Order not found.';
                $_SESSION['admin_flash'] = $err ?? (order_ref($id) . ': invoice emailed to the buyer.');
            } elseif ($do === 'order_price') {
                $price = (int) preg_replace('/\D/', '', (string) ($_POST['price'] ?? ''));
                if ($price <= 0 || $price > 100000) {
                    $_SESSION['admin_flash'] = 'Enter the price in rand, e.g. 840.';
                } else {
                    $st = $db->prepare('UPDATE orders SET price = ?, updated_at = NOW() WHERE id = ?');
                    $st->bind_param('ii', $price, $id);
                    $st->execute();
                    $st->close();
                    $o = order_get($db, $id);
                    $err = ($o && !empty($o['email'])) ? invoice_send($o, 'invoice') : null;
                    $_SESSION['admin_flash'] = order_ref($id) . ': price set to R' . $price . (($o && !empty($o['email'])) ? ($err === null ? '; invoice emailed to the buyer.' : '. ' . $err) : '.');
                }
            } elseif ($do === 'mail_test') {
                $to = trim((string) ($_POST['to'] ?? ''));
                if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
                    $_SESSION['admin_flash'] = 'Enter a valid email address for the test.';
                } else {
                    $ok = tsaw_mail($to, 'Test email from tsaw.co.za', '<p>This is a test email from the ' . h(BOOK_TITLE) . ' website. If you can read it, emails to buyers work.</p>',
                        "This is a test email from the website. If you can read it, emails to buyers work.\n", tsaw_contact_email());
                    $_SESSION['mail_test'] = ['to' => $to] + tsaw_mail_last();
                    if ($ok) $_SESSION['admin_flash'] = 'Test email sent. Check the inbox (and spam) of ' . $to . '.';
                }
            } elseif ($do === 'ebook_send') {
                $err = order_send_ebook($db, $id);
                $_SESSION['admin_flash'] = $err ?? (order_ref($id) . ': download link emailed to the buyer.');
            } elseif ($do === 'order_note') {
                order_set_note($db, $id, (string) ($_POST['note'] ?? ''));
                $_SESSION['admin_flash'] = order_ref($id) . ': note saved.';
            }
        } catch (\Throwable $e) {
            error_log('tsaw admin: ' . $e->getMessage());
            $_SESSION['admin_flash'] = 'That did not save. Please try again.';
        }
        header('Location: /admin.php?view=' . $view . ($filter !== '' ? '&filter=' . $filter : '') . ($id ? '#item-' . $id : '')); exit;
    }
}

$view = in_array($_GET['view'] ?? '', ['orders', 'email'], true) ? $_GET['view'] : 'reviews';
$reviewFilters = ['pending' => 'Waiting', 'approved' => 'On the site', 'rejected' => 'Hidden', 'all' => 'All'];
$orderFilters = ['new' => 'New', 'contacted' => 'Contacted', 'paid' => 'Paid', 'sent' => 'Sent', 'cancelled' => 'Cancelled', 'all' => 'All'];
$filters = $view === 'orders' ? $orderFilters : $reviewFilters;
$filter = isset($filters[$_GET['filter'] ?? '']) ? $_GET['filter'] : ($view === 'orders' ? 'all' : 'pending');

$counts = ['pending' => 0, 'new' => 0];
$items = [];
$dbProblem = false;
if ($admin && $db) {
    try {
        $counts['pending'] = (int) $db->query("SELECT COUNT(*) FROM reviews WHERE status = 'pending'")->fetch_row()[0];
        $counts['new'] = (int) $db->query("SELECT COUNT(*) FROM orders WHERE status = 'new'")->fetch_row()[0];
        $items = $view === 'orders' ? orders_list($db, $filter) : ($view === 'reviews' ? reviews_list($db, $filter) : []);
    } catch (\Throwable $e) {
        error_log('tsaw admin load: ' . $e->getMessage());
        $dbProblem = true;
    }
}
$csrf = csrf_token();
$hidden = fn(string $do, int $id = 0) => '<input type="hidden" name="csrf" value="' . h($csrf) . '"><input type="hidden" name="do" value="' . h($do) . '">'
    . '<input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="view" value="' . h($view) . '"><input type="hidden" name="filter" value="' . h($filter) . '">';
$when = fn($s) => $s ? date('j M Y, H:i', strtotime((string) $s)) : '';

page_head('Dashboard | ' . BOOK_TITLE, 'The author\'s dashboard.', false);
?>
<main id="main" class="section admin">
  <div class="wrap">
<?php if (!$admin): ?>
    <div class="narrow-box">
      <h1>Dashboard</h1>
      <?php if ($errors): ?><div class="notice notice-error" role="alert"><?= h(implode(' ', $errors)) ?></div><?php endif; ?>
      <?php if (!admin_list()): ?>
        <div class="form-card">
          <h2>Set up the sign-in</h2>
          <p>No one can sign in yet. Choose a password below: this page turns it into a code (a hash) that goes in <code>tsaw-config.php</code>, under <code>'admins'</code>. The password itself is not saved anywhere.</p>
          <?php if ($madeHash): ?>
            <p><strong>Copy this into tsaw-config.php:</strong></p>
            <pre class="code">'admins' => [
    ['name' => 'Francisco', 'email' => 'YOUR EMAIL', 'password_hash' => '<?= h($madeHash) ?>'],
],</pre>
            <p class="hint">Then sign in here with that email and the password you typed.</p>
          <?php else: ?>
            <form method="post">
              <input type="hidden" name="csrf" value="<?= h($csrf) ?>"><input type="hidden" name="do" value="make_hash">
              <div class="field"><label for="new_password">New password <span class="hint">at least 10 characters</span></label><input id="new_password" name="new_password" type="password" minlength="10" autocomplete="new-password" required></div>
              <button class="btn btn-primary" type="submit">Make the code</button>
            </form>
          <?php endif; ?>
        </div>
      <?php else: ?>
        <form method="post" class="form-card">
          <input type="hidden" name="csrf" value="<?= h($csrf) ?>"><input type="hidden" name="do" value="login">
          <div class="field"><label for="email">Email</label><input id="email" name="email" type="email" autocomplete="username" required></div>
          <div class="field"><label for="password">Password</label><input id="password" name="password" type="password" autocomplete="current-password" required></div>
          <button class="btn btn-primary" type="submit">Sign in</button>
        </form>
      <?php endif; ?>
    </div>
<?php else: ?>
    <div class="admin-top">
      <h1>Dashboard</h1>
      <form method="post"><input type="hidden" name="csrf" value="<?= h($csrf) ?>"><input type="hidden" name="do" value="logout">
        <span class="muted"><?= h($admin['name'] ?? $admin['email']) ?></span> <button class="btn btn-ghost btn-small" type="submit">Sign out</button></form>
    </div>
    <?php if ($flash): ?><div class="notice notice-ok" role="status"><?= h($flash) ?></div><?php endif; ?>
    <?php if (!$db || $dbProblem): ?>
      <div class="notice notice-error" role="alert">The database is not ready. Check the 'db' settings in tsaw-config.php and that sql/schema.sql has been run.</div>
    <?php endif; ?>

    <nav class="tabs" aria-label="Dashboard sections">
      <a href="/admin.php?view=reviews"<?= $view === 'reviews' ? ' aria-current="page"' : '' ?>>Reviews<?php if ($counts['pending']): ?> <span class="badge"><?= $counts['pending'] ?> waiting</span><?php endif; ?></a>
      <a href="/admin.php?view=orders"<?= $view === 'orders' ? ' aria-current="page"' : '' ?>>Orders<?php if ($counts['new']): ?> <span class="badge"><?= $counts['new'] ?> new</span><?php endif; ?></a>
      <a href="/admin.php?view=email"<?= $view === 'email' ? ' aria-current="page"' : '' ?>>Email &amp; PayFast</a>
    </nav>
    <?php if ($view === 'email'):
      $mc = tsaw_config()['mail']; $key = (string) ($mc['brevo_api_key'] ?? ''); $cf = tsaw_config();
      $test = $_SESSION['mail_test'] ?? null; unset($_SESSION['mail_test']);
      $row = fn($label, $value, $ok) => '<dt>' . h($label) . '</dt><dd>' . ($ok ? '&#x2705; ' : '&#x274C; ') . h($value) . '</dd>'; ?>
      <h2>Email check</h2>
      <p class="muted">What the site uses to send email, read from tsaw-config.php. Keys are never shown in full.</p>
      <dl class="order-dl">
        <?= $row('Brevo key', $key === '' ? 'not set: emails go through the server instead (often spam)' : (str_starts_with($key, 'xkeysib-') ? 'set, ends in …' . substr($key, -4) : 'set, but it does not look like a Brevo API key (they start with xkeysib-)'), $key !== '' && str_starts_with($key, 'xkeysib-')) ?>
        <?= $row('Sent from', (string) ($mc['from_email'] ?? 'noreply@tsaw.co.za'), filter_var($mc['from_email'] ?? '', FILTER_VALIDATE_EMAIL) !== false) ?>
        <?= $row('Buyers reply to', tsaw_contact_email() ?: 'not set (contact_email)', tsaw_contact_email() !== '') ?>
        <?= $row('Order alerts go to', (string) ($cf['author_email'] ?: 'not set (author_email)'), (string) $cf['author_email'] !== '') ?>
        <?= $row('Server can reach Brevo', function_exists('curl_init') ? 'yes (curl)' : 'no: the PHP curl extension is off', function_exists('curl_init')) ?>
        <?= $row('Invoice links', invoice_secret() !== '' ? 'signed' : 'off: set moderation_secret', invoice_secret() !== '') ?>
      </dl>
      <?php if ($test): ?>
        <div class="notice <?= $test['ok'] ? 'notice-ok' : 'notice-error' ?>" role="status"><strong>Test to <?= h($test['to']) ?></strong> via <?= h($test['via']) ?>: <?= h($test['detail']) ?></div>
      <?php endif; ?>
      <form method="post" class="inline-form"><?= $hidden('mail_test') ?>
        <label for="mt-to">Send a test email to</label>
        <input id="mt-to" name="to" type="email" required value="<?= h((string) $cf['author_email']) ?>">
        <button class="btn btn-primary btn-small" type="submit">Send test</button></form>

      <?php $pc = payfast_check(); $notices = $db ? payfast_recent_notices($db) : []; ?>
      <h2 id="payfast">PayFast</h2>
      <p class="muted">Online payments, read from <code>payfast</code> in tsaw-config.php. The key and passphrase are never shown.</p>
      <dl class="order-dl">
        <?= $row('Paying online', $pc['enabled'] ? 'on: invoices show Pay now with PayFast' : 'off: invoices show the bank details only', $pc['enabled']) ?>
        <?= $row('Mode', $pc['mode'] === 'live' ? 'live (real payments)' : 'sandbox (test payments)', $pc['mode'] === 'live') ?>
        <?= $row('Merchant ID', $pc['merchant_id'] !== '' ? $pc['merchant_id'] : 'not set', $pc['merchant_id'] !== '') ?>
        <?= $row('Merchant key', $pc['key'], $pc['key'] !== 'not set') ?>
        <?= $row('Passphrase', $pc['passphrase'], $pc['passphrase'] !== 'not set') ?>
        <?= $row('Payment notices go to', rtrim($cf['site_url'], '/') . '/payfast-notify.php', true) ?>
      </dl>
      <?php if ($pc['problems']): ?>
        <div class="notice notice-error" role="status"><ul><?php foreach ($pc['problems'] as $pr): ?><li><?= h($pr) ?></li><?php endforeach; ?></ul></div>
      <?php endif; ?>
      <h3>Latest payment notices</h3>
      <?php if (!$notices): ?>
        <p class="muted">None yet. Each payment PayFast tells the site about is listed here with what was done.</p>
      <?php else: ?>
        <table class="pf-notices"><thead><tr><th>When</th><th>Order</th><th>PayFast ID</th><th>Status</th><th>Amount</th><th>Result</th></tr></thead><tbody>
          <?php foreach ($notices as $n): ?>
            <tr><td><?= h($when($n['created_at'])) ?></td><td><?= $n['order_id'] ? h(order_ref((int) $n['order_id'])) : '&ndash;' ?></td><td><?= h((string) $n['pf_payment_id']) ?></td>
              <td><?= h((string) $n['payment_status']) ?></td><td><?= $n['amount'] !== null && $n['amount'] !== '' ? 'R' . h($n['amount']) : '' ?></td><td><?= h($n['result']) ?></td></tr>
          <?php endforeach; ?>
        </tbody></table>
      <?php endif; ?>
    <?php else: ?>
    <p class="filters">
      <?php foreach ($filters as $k => $label): ?>
        <a href="/admin.php?view=<?= $view ?>&amp;filter=<?= $k ?>"<?= $filter === $k ? ' aria-current="true"' : '' ?>><?= h($label) ?></a>
      <?php endforeach; ?>
    </p>

    <?php if (!$items): ?>
      <p class="muted">Nothing here.</p>
    <?php elseif ($view === 'reviews'): ?>
      <ol class="review-list">
        <?php foreach ($items as $r): $id = (int) $r['id']; ?>
          <li class="review" id="item-<?= $id ?>">
            <div class="review-head"><?= stars_html((int) $r['rating']) ?>
              <?php if (!empty($r['title'])): ?><strong class="review-title"><?= h($r['title']) ?></strong><?php endif; ?>
              <span class="pill pill-<?= h($r['status']) ?>"><?= h($reviewFilters[$r['status']] ?? $r['status']) ?></span></div>
            <p class="review-body"><?= nl2br(h($r['body'])) ?></p>
            <p class="review-by"><?= h($r['name']) ?><?= !empty($r['location']) ? ', ' . h($r['location']) : '' ?> &middot; <a href="mailto:<?= h($r['email']) ?>"><?= h($r['email']) ?></a> &middot; <?= h($when($r['created_at'])) ?></p>
            <div class="row-actions">
              <?php if ($r['status'] !== 'approved'): ?><form method="post"><?= $hidden('review_status', $id) ?><input type="hidden" name="status" value="approved"><button class="btn btn-primary btn-small" type="submit">Approve</button></form><?php endif; ?>
              <?php if ($r['status'] !== 'rejected'): ?><form method="post"><?= $hidden('review_status', $id) ?><input type="hidden" name="status" value="rejected"><button class="btn btn-ghost btn-small" type="submit"><?= $r['status'] === 'approved' ? 'Hide from site' : 'Reject' ?></button></form><?php endif; ?>
              <details class="danger-zone"><summary>Delete</summary>
                <form method="post"><?= $hidden('review_delete', $id) ?><button class="btn btn-danger btn-small" type="submit">Delete for good</button></form></details>
            </div>
          </li>
        <?php endforeach; ?>
      </ol>
    <?php else: ?>
      <ol class="review-list">
        <?php foreach ($items as $o): $id = (int) $o['id']; $opt = order_options()[$o['copies']] ?? ['label' => $o['copies']]; ?>
          <li class="review" id="item-<?= $id ?>">
            <div class="review-head"><strong class="review-title"><?= h(order_ref($id)) ?></strong>
              <span class="pill pill-<?= h($o['status']) ?>"><?= h(ORDER_STATUSES[$o['status']] ?? $o['status']) ?></span>
              <span class="muted"><?= h($when($o['created_at'])) ?></span></div>
            <dl class="order-dl">
              <dt>Name</dt><dd><?= h($o['name']) ?></dd>
              <dt>Phone</dt><dd><a href="tel:<?= h(preg_replace('/[^\d+]/', '', $o['phone'])) ?>"><?= h($o['phone']) ?></a> &middot; <a href="https://wa.me/<?= h(order_wa_number($o['phone'])) ?>" rel="noopener" target="_blank">WhatsApp</a></dd>
              <?php if (!empty($o['email'])): ?><dt>Email</dt><dd><a href="mailto:<?= h($o['email']) ?>"><?= h($o['email']) ?></a></dd><?php endif; ?>
              <dt>Invoice</dt><dd><?= h(order_ref($id)) ?> &middot; <?= invoice_is_paid($o) ? 'paid' . (($o['paid_via'] ?? '') === 'payfast' ? ' with PayFast' . (!empty($o['pf_payment_id']) ? ' (PayFast ID ' . h($o['pf_payment_id']) . ')' : '') : '') : ($o['price'] === null ? 'price to confirm' : 'amount due') ?></dd>
              <dt>Copies</dt><dd><?= h($opt['label']) ?><?= $o['price'] !== null ? ' &middot; R' . (int) $o['price'] : ' &middot; price to confirm' ?></dd>
              <?php if ($o['area'] !== ''): ?><dt>Area</dt><dd><?= h($o['area']) ?></dd><?php endif; ?>
              <?php if (order_is_ebook((string) $o['copies'])): ?><dt>E-book link</dt><dd><?php if (!empty($o['download_hash'])): ?>sent &middot; <?= (int) $o['downloads'] ?> of <?= EBOOK_MAX_DOWNLOADS ?> downloads used &middot; works until <?= h($when($o['download_expires'])) ?><?php else: ?>not sent yet<?php endif; ?></dd><?php endif; ?>
              <?php if (!empty($o['address'])): ?><dt>Address</dt><dd class="pre"><?= h($o['address']) ?></dd><?php endif; ?>
              <?php if (!empty($o['notes'])): ?><dt>Buyer's note</dt><dd class="pre"><?= h($o['notes']) ?></dd><?php endif; ?>
            </dl>
            <div class="row-actions">
              <?php if (order_is_ebook((string) $o['copies']) && !empty($o['email']) && $o['status'] !== 'cancelled'): ?>
                <form method="post"><?= $hidden('ebook_send', $id) ?><button class="btn btn-primary btn-small" type="submit"><?= empty($o['download_hash']) ? 'Paid: send download link' : 'Send a new link' ?></button></form>
              <?php endif; ?>
              <form method="post" class="inline-form"><?= $hidden('order_status', $id) ?>
                <label class="sr" for="st-<?= $id ?>">Status</label>
                <select id="st-<?= $id ?>" name="status"><?php foreach (ORDER_STATUSES as $k => $label): ?><option value="<?= $k ?>"<?= $o['status'] === $k ? ' selected' : '' ?>><?= h($label) ?></option><?php endforeach; ?></select>
                <?php if (!order_is_ebook((string) $o['copies']) && !empty($o['email']) && $o['status'] !== 'sent'): ?><label class="sr" for="tr-<?= $id ?>">Tracking number</label><input id="tr-<?= $id ?>" name="tracking" maxlength="60" placeholder="Tracking no." title="Courier tracking number, emailed to the buyer when you mark it Sent" class="tracking-in"><?php endif; ?>
                <button class="btn btn-ghost btn-small" type="submit">Update</button></form>
              <?php if ($o['price'] === null): ?>
                <form method="post" class="inline-form"><?= $hidden('order_price', $id) ?>
                  <label class="sr" for="pr-<?= $id ?>">Price in rand</label>
                  <input id="pr-<?= $id ?>" name="price" inputmode="numeric" maxlength="7" placeholder="Price R" class="price-in" required>
                  <button class="btn btn-ghost btn-small" type="submit"><?= !empty($o['email']) ? 'Set price &amp; email invoice' : 'Set price' ?></button></form>
              <?php elseif (!empty($o['email'])): ?>
                <form method="post"><?= $hidden('invoice_send', $id) ?><button class="btn btn-ghost btn-small" type="submit"><?= invoice_is_paid($o) ? 'Email paid invoice' : 'Email invoice' ?></button></form>
              <?php endif; ?>
              <?php if ($o['price'] !== null && ($inv = invoice_link($id)) !== ''): ?><a class="btn btn-ghost btn-small" href="<?= h($inv) ?>" target="_blank" rel="noopener">View invoice</a><?php endif; ?>
              <form method="post" class="inline-form grow"><?= $hidden('order_note', $id) ?>
                <label class="sr" for="nt-<?= $id ?>">Private note</label>
                <input id="nt-<?= $id ?>" name="note" maxlength="1000" placeholder="Private note, e.g. paid by EFT on 4 Dec" value="<?= h($o['admin_note'] ?? '') ?>">
                <button class="btn btn-ghost btn-small" type="submit">Save note</button></form>
            </div>
          </li>
        <?php endforeach; ?>
      </ol>
    <?php endif; ?>
    <?php endif; ?>
<?php endif; ?>
  </div>
</main>
<?php page_foot();
