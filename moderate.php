<?php
/*
 * Approve or reject a review from the link in the author's email. Opening the link only
 * shows the review; the change happens when the author presses the button (so an email
 * scanner that follows links changes nothing). The link is signed (lib: review_token).
 */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/mail.php';
require __DIR__ . '/includes/reviews.php';
require __DIR__ . '/includes/layout.php';
tsaw_headers();

$id = (int) ($_REQUEST['id'] ?? 0);
$action = (string) ($_REQUEST['a'] ?? '');
$token = (string) ($_REQUEST['t'] ?? '');
$db = db();
$valid = in_array($action, ['approve', 'reject'], true) && $id > 0 && review_token_ok($id, $action, $token);
$review = ($valid && $db) ? review_get($db, $id) : null;
$done = null;

if ($review && $_SERVER['REQUEST_METHOD'] === 'POST') {
    review_set_status($db, $id, $action === 'approve' ? 'approved' : 'rejected');
    $done = $action;
    $review = review_get($db, $id);
}

page_head('Review moderation | ' . BOOK_TITLE, 'Approve or reject a reader review.', false);
?>
<main id="main" class="section">
  <div class="wrap narrow">
    <h1>Reader review</h1>
    <?php if (!$review): ?>
      <div class="notice notice-error" role="alert">This link is not valid. Use the latest email about this review.</div>
    <?php else: ?>
      <?php if ($done === 'approve'): ?>
        <div class="notice notice-ok" role="status">Approved. It now shows on the site. <a href="/#reviews">See the reviews</a></div>
      <?php elseif ($done === 'reject'): ?>
        <div class="notice notice-ok" role="status">Rejected. It will not be shown.</div>
      <?php endif; ?>
      <div class="review form-card">
        <div class="review-head"><?= stars_html((int) $review['rating']) ?>
          <?php if (!empty($review['title'])): ?><strong class="review-title"><?= h($review['title']) ?></strong><?php endif; ?></div>
        <p class="review-body"><?= nl2br(h($review['body'])) ?></p>
        <p class="review-by"><?= h($review['name']) ?><?= !empty($review['location']) ? ', ' . h($review['location']) : '' ?> &middot; <?= h($review['email']) ?> (private)</p>
        <p class="muted">Status now: <strong><?= h(['pending' => 'waiting for you', 'approved' => 'shown on the site', 'rejected' => 'not shown'][$review['status']] ?? $review['status']) ?></strong></p>
      </div>
      <?php if (!$done): ?>
        <form method="post">
          <input type="hidden" name="id" value="<?= (int) $id ?>">
          <input type="hidden" name="a" value="<?= h($action) ?>">
          <input type="hidden" name="t" value="<?= h($token) ?>">
          <?php if ($action === 'approve'): ?>
            <button class="btn btn-primary" type="submit">Approve and show it on the site</button>
          <?php else: ?>
            <button class="btn btn-danger" type="submit">Reject this review</button>
          <?php endif; ?>
        </form>
        <p class="hint">Changed your mind? Use the other link in the email.</p>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</main>
<?php page_foot();
