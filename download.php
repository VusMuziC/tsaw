<?php
/*
 * E-book download from the personal link emailed to a buyer (see order_send_ebook).
 * Opening the link only shows a button; the file is sent when the buyer presses it, so an
 * email scanner that follows links does not use up a download.
 */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/mail.php';
require __DIR__ . '/includes/orders.php';
require __DIR__ . '/includes/layout.php';

$id = (int) ($_REQUEST['o'] ?? 0);
$token = (string) ($_REQUEST['t'] ?? '');
$db = db();
$order = null;
try { $order = $db ? ebook_check($db, $id, $token) : null; } catch (\Throwable $e) { error_log('tsaw download: ' . $e->getMessage()); }
$file = ebook_file();

if ($order && $file && $_SERVER['REQUEST_METHOD'] === 'POST') {
    ebook_count($db, $id);
    while (ob_get_level()) ob_end_clean();
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    header('X-Robots-Tag: noindex, nofollow');
    header('Content-Type: application/pdf');
    header('Content-Length: ' . filesize($file));
    header('Content-Disposition: attachment; filename="' . EBOOK_FILENAME . '"');
    readfile($file);
    exit;
}

tsaw_headers();
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
page_head('Your e-book | ' . BOOK_TITLE, 'Download your e-book.', false);
?>
<main id="main" class="section">
  <div class="wrap narrow">
    <h1>Your e-book</h1>
    <?php if ($order && $file): $left = EBOOK_MAX_DOWNLOADS - (int) $order['downloads']; ?>
      <div class="form-card">
        <p>Thank you for buying <em><?= h(BOOK_TITLE) ?></em> (order <?= h(order_ref((int) $order['id'])) ?>).</p>
        <form method="post">
          <input type="hidden" name="o" value="<?= (int) $order['id'] ?>">
          <input type="hidden" name="t" value="<?= h($token) ?>">
          <button class="btn btn-primary" type="submit">Download the e-book (PDF)</button>
        </form>
        <p class="hint">This link is personal: <?= $left ?> download<?= $left === 1 ? '' : 's' ?> left, until <?= h(date('j F Y', strtotime((string) $order['download_expires']))) ?>. Please do not share it or the book file.</p>
      </div>
    <?php else: ?>
      <div class="notice notice-error" role="alert">This download link is not valid any more: it may have expired or been used the maximum number of times. Reply to your order email and the author will send you a new one.</div>
    <?php endif; ?>
  </div>
</main>
<?php page_foot();
