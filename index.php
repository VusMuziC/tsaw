<?php
/*
 * tsaw.co.za — the book's home page: the book, where to buy it, reader reviews
 * (moderated by the author) and the author.
 */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/mail.php';
require __DIR__ . '/includes/reviews.php';
require __DIR__ . '/includes/orders.php';
require __DIR__ . '/includes/layout.php';
tsaw_headers();
tsaw_session();

$cfg = tsaw_config();
$db = db();
$errors = [];
$old = [];

// ---- Review submitted (Post/Redirect/Get) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['review'])) {
    if (!empty($_POST['website'])) {               // honeypot: a person never fills this in
        header('Location: /?thanks=1#reviews');
        exit;
    }
    if (!csrf_ok($_POST['csrf'] ?? null)) {
        $errors[] = 'Your session expired. Please submit your review again.';
    } elseif (!$db) {
        $errors[] = 'Reviews are not open yet. Please try again soon.';
    } else {
        $v = review_validate($_POST);
        $old = $v['data'];
        if (isset($v['errors'])) {
            $errors = $v['errors'];
        } else {
            $ipHash = review_ip_hash();
            if (review_too_many($db, $ipHash)) {
                $errors[] = 'Thank you, we already have your reviews for today. Please try again tomorrow.';
            } else {
                try {
                    $id = review_save($db, $v['data'], $ipHash);
                    review_notify_author($id, $v['data']);
                    unset($_SESSION['csrf']);
                    header('Location: /?thanks=1#reviews');
                    exit;
                } catch (\Throwable $e) {
                    error_log('tsaw review save: ' . $e->getMessage());
                    $errors[] = 'We could not save your review just now. Please try again.';
                }
            }
        }
    }
}

// ---- Order placed (Post/Redirect/Get) ----
$orderErrors = [];
$orderOld = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['order'])) {
    if (!empty($_POST['website'])) { header('Location: /?ordered=1#buy'); exit; }   // honeypot
    if (!csrf_ok($_POST['csrf'] ?? null)) {
        $orderErrors[] = 'Your session expired. Please send your order again.';
    } elseif (!$db) {
        $orderErrors[] = 'Ordering on the site is not open yet. Please use WhatsApp below.';
    } else {
        $v = order_validate($_POST);
        $orderOld = $v['data'];
        if (isset($v['errors'])) {
            $orderErrors = $v['errors'];
        } else {
            $ipHash = review_ip_hash();
            try {
                if (order_too_many($db, $ipHash)) {
                    $orderErrors[] = 'We already have several orders from you today. Please WhatsApp the author instead.';
                } else {
                    $id = order_save($db, $v['data'], $ipHash);
                    order_notify_author($id, $v['data']);
                    order_confirm_buyer($id, $v['data']);
                    unset($_SESSION['csrf']);
                    $_SESSION['last_order'] = $id;
                    $_SESSION['last_order_ebook'] = order_is_ebook($v['data']['copies']);
                    $_SESSION['last_order_email'] = (string) $v['data']['email'];
                    $_SESSION['last_order_more'] = $v['data']['copies'] === 'more';
                    header('Location: /?ordered=1#buy');
                    exit;
                }
            } catch (\Throwable $e) {
                error_log('tsaw order save: ' . $e->getMessage());
                $orderErrors[] = 'We could not save your order just now. Please try again, or use WhatsApp below.';
            }
        }
    }
}
$lastOrder = isset($_GET['ordered']) ? (int) ($_SESSION['last_order'] ?? 0) : 0;
$oo = fn(string $k) => h($orderOld[$k] ?? '');

$stats = null;
$reviews = [];
$showAll = isset($_GET['all']);
if ($db) {
    try {
        $stats = reviews_stats($db);
        $reviews = reviews_approved($db, $showAll ? 500 : 10);
    } catch (\Throwable $e) {
        error_log('tsaw reviews load: ' . $e->getMessage()); // table not created yet
        $db = null;
    }
}
$thanks = isset($_GET['thanks']);
$o = fn(string $k) => h($old[$k] ?? '');

// Structured data for search engines: the book and its author.
$site = rtrim($cfg['site_url'], '/');
$jsonLd = [
    '@context' => 'https://schema.org', '@type' => 'Book',
    'name' => BOOK_TITLE . ': ' . BOOK_SUBTITLE,
    'author' => ['@type' => 'Person', 'name' => BOOK_AUTHOR],
    'image' => $site . '/assets/cover.jpg', 'url' => $site . '/', 'inLanguage' => 'en-ZA',
    'isbn' => '9781048369328', 'datePublished' => '2026-01-18',
];
if ($cfg['amazon_url'] !== '') $jsonLd['sameAs'] = [$cfg['amazon_url']];

page_head(BOOK_TITLE . ': ' . BOOK_SUBTITLE . ' | ' . BOOK_AUTHOR,
    'A book by ' . BOOK_AUTHOR . ' on how South Africa\'s political system shapes its leaders. Read reader reviews, share your own and buy the book.');
?>
<script type="application/ld+json"><?= json_encode($jsonLd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script>
<main id="main">

<section class="hero">
  <div class="wrap hero-grid">
    <img class="cover" src="/assets/cover.jpg" width="720" height="1075"
         alt="Cover of The System Always Wins by Francisco Chirindza: a rural homestead on one side and a city skyline with people in suits walking towards it on the other">
    <div class="hero-text">
      <p class="kicker">A book by <?= h(BOOK_AUTHOR) ?></p>
      <h1><?= h(BOOK_TITLE) ?></h1>
      <p class="subtitle"><?= h(BOOK_SUBTITLE) ?></p>
      <p class="tagline">Uncover the truth<span aria-hidden="true">&hellip;</span> Understand the power<span aria-hidden="true">&hellip;</span> See the bigger picture.</p>
      <p class="lead">A thought-provoking book that explores South African politics, leadership and the forces that shape our country.</p>
      <?php if ($stats && $stats['count']): ?>
        <p class="rating-line"><?= stars_html((int) round($stats['average']), $stats['average'] . ' out of 5 stars') ?>
          <span><?= h(number_format($stats['average'], 1)) ?> from <?= (int) $stats['count'] ?> reader review<?= $stats['count'] === 1 ? '' : 's' ?></span></p>
      <?php endif; ?>
      <p class="actions">
        <a class="btn btn-primary" href="#buy">Order now &middot; R<?= (int) $cfg['price_one'] ?></a>
        <a class="btn btn-ghost" href="#write-review">Review the book</a>
      </p>
    </div>
  </div>
  <div class="wrap">
    <ul class="themes" aria-label="What the book offers">
      <li><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 5.5C5.5 4 8.5 4 12 6c3.5-2 6.5-2 9-.5V19c-2.5-1.5-5.5-1.5-9 .5-3.5-2-6.5-2-9-.5z M12 6v13.5" /></svg><span>Insightful analysis</span></li>
      <li><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v18 M7 21h10 M4 7h16 M6 7l-3 7h6z M18 7l-3 7h6z" /></svg><span>Powerful perspectives</span></li>
      <li><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9" /><path d="M3 12h18 M12 3c3 3 3 15 0 18 M12 3c-3 3-3 15 0 18" /></svg><span>A deeper understanding</span></li>
      <li><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="8" cy="8" r="3" /><circle cx="16" cy="8" r="3" /><path d="M2 20c0-3.5 2.7-6 6-6s6 2.5 6 6 M10 20c0-3.5 2.7-6 6-6s6 2.5 6 6" /></svg><span>A call for change</span></li>
    </ul>
  </div>
</section>

<section id="book" class="section">
  <div class="wrap narrow">
    <h2>About the book</h2>
    <p><strong><?= h(BOOK_TITLE) ?>: <?= h(BOOK_SUBTITLE) ?></strong>, by <?= h(BOOK_AUTHOR) ?>, explores the relationship between political leadership and the systems within which leaders operate in South Africa. It challenges readers to look beyond political personalities, campaign promises and public speeches to examine the institutions, structures and incentives that shape political behaviour. The book encourages readers to question whether political leaders genuinely control the systems they govern or whether, over time, those systems influence, condition and ultimately determine how they lead.</p>
    <p>At its heart, the book invites South Africans to think critically about power, accountability, political loyalty and the nature of leadership. It raises an important question: what happens when a political system becomes more powerful than the individuals elected to serve the people? Rather than encouraging blind political allegiance, <?= h(BOOK_AUTHOR) ?> challenges readers to develop independent thinking, recognise recurring patterns and understand that meaningful change requires more than replacing one political leader with another.</p>
    <blockquote class="pull">Sometimes, the real challenge is confronting the system itself.</blockquote>
  </div>
</section>

<section id="buy" class="section section-alt">
  <div class="wrap">
    <h2>Buy the book</h2>
    <div class="buy-grid">
      <div class="buy-card buy-main">
        <h3>Order from the author</h3>
        <div class="prices">
          <p><span class="price">R<?= (int) $cfg['price_one'] ?></span> 1 copy</p>
          <?php $save2 = 2 * (int) $cfg['price_one'] - (int) $cfg['price_two']; ?>
          <p><span class="price">R<?= (int) $cfg['price_two'] ?></span> 2 copies<?= $save2 > 0 ? ' <span class="save">save R' . $save2 . '</span>' : '' ?></p>
          <p><span class="price">R<?= (int) $cfg['price_ebook'] ?></span> E-book (PDF)</p>
        </div>
        <p class="hint">Paperback prices include standard delivery anywhere in South Africa by The Courier Guy. The e-book has no delivery charge.</p>
        <?php if ($lastOrder):
          $lastEbook = !empty($_SESSION['last_order_ebook']); $lastEmail = (string) ($_SESSION['last_order_email'] ?? ''); ?>
          <!-- Order placed: a pop-up (no script needed: method="dialog" closes it). -->
          <dialog open class="popup" aria-labelledby="popup-title">
            <div class="popup-card" role="document">
              <h3 id="popup-title">Thank you for your order</h3>
              <p>Your order number is <strong><?= h(order_ref($lastOrder)) ?></strong>.</p>
              <?php if ($lastEmail !== ''): ?><p><?= !empty($_SESSION['last_order_more']) ? 'A confirmation has been emailed to' : 'Your invoice has been emailed to' ?> <strong><?= h($lastEmail) ?></strong>. If it is not in your inbox, check your spam folder.</p><?php endif; ?>
              <?php $lastO = $db ? order_get($db, $lastOrder) : null; if ($lastO && payfast_can_pay($lastO)): ?>
                <p><a class="btn btn-primary" href="<?= h(payfast_pay_link($lastOrder)) ?>">Pay now with PayFast &middot; R<?= (int) $lastO['price'] ?></a></p>
                <p class="hint">Card, Instant EFT and other ways, on PayFast&rsquo;s secure page.<?= $lastEbook ? ' Your download link arrives by email within minutes of paying.' : ' Once it is paid, your book is sent by The Courier Guy.' ?> You can also pay later from your invoice<?= $lastEmail !== '' ? ' email' : '' ?>, or by bank transfer.</p>
              <?php else: ?>
              <p><?= h(BOOK_AUTHOR) ?> will contact you to arrange payment<?= $lastEbook ? '. Once it is paid, your e-book download link arrives by email.' : '. Once it is paid, your book is sent by The Courier Guy.' ?></p>
              <?php endif; ?>
              <form method="dialog"><button class="btn btn-primary" type="submit" autofocus>OK</button></form>
            </div>
          </dialog>
        <?php endif; ?>
        <?php if ($db): ?>
          <?php if ($orderErrors): ?>
            <div class="notice notice-error" role="alert"><ul><?php foreach ($orderErrors as $e): ?><li><?= h($e) ?></li><?php endforeach; ?></ul></div>
          <?php endif; ?>
          <form method="post" action="/#buy" class="order-form" novalidate>
            <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
            <input type="hidden" name="order" value="1">
            <div class="hp" aria-hidden="true"><label for="o-website">Leave this empty</label><input id="o-website" name="website" tabindex="-1" autocomplete="off"></div>
            <fieldset class="copies">
              <legend>How many copies?</legend>
              <?php foreach (order_options() as $k => $opt): ?>
                <label class="choice"><input type="radio" name="copies" value="<?= h($k) ?>"<?= ($orderOld['copies'] ?? '1') === $k ? ' checked' : '' ?>>
                  <span><?= h($opt['label']) ?><?= $opt['price'] !== null ? ' &middot; R' . (int) $opt['price'] : ' &middot; price confirmed by the author' ?><?= !empty($opt['save']) ? ' (save R' . (int) $opt['save'] . ')' : '' ?><?= $k === 'ebook' ? '<small>Download link by email once paid. Needs your email address.</small>' : '' ?></span></label>
              <?php endforeach; ?>
            </fieldset>
            <div class="field-row">
              <div class="field"><label for="o-name">Your name</label><input id="o-name" name="name" maxlength="100" value="<?= $oo('name') ?>" required autocomplete="name"></div>
              <div class="field"><label for="o-phone">Phone <span class="hint">WhatsApp is fine</span></label><input id="o-phone" name="phone" type="tel" maxlength="30" value="<?= $oo('phone') ?>" required autocomplete="tel"></div>
            </div>
            <div class="field-row">
            <div class="field"><label for="o-email">Email <span class="hint">needed for the e-book</span></label><input id="o-email" name="email" type="email" maxlength="190" value="<?= $oo('email') ?>" autocomplete="email"></div>
            <div class="field delivery-only"><label for="o-area">Town or area <span class="hint">for printed copies</span></label><input id="o-area" name="area" maxlength="120" value="<?= $oo('area') ?>" autocomplete="address-level2"></div>
            </div>
            <div class="field-row">
            <div class="field delivery-only"><label for="o-address">Delivery address <span class="hint">optional</span></label><textarea id="o-address" name="address" rows="2" maxlength="500" autocomplete="street-address"><?= $oo('address') ?></textarea></div>
            <div class="field"><label for="o-notes">Note <span class="hint">optional</span></label><textarea id="o-notes" name="notes" rows="2" maxlength="1000"><?= $oo('notes') ?></textarea></div>
            </div>
            <label class="check"><input type="checkbox" name="consent" value="yes"<?= !empty($orderOld['consent']) ? ' checked' : '' ?> required>
              <span>The author may contact me about this order. My details are used only for it. <a href="/privacy.php">Privacy</a></span></label>
            <button type="submit" class="btn btn-primary">Send my order</button>
            <p class="hint">No payment now: <?= h(BOOK_AUTHOR) ?> contacts you to arrange payment and delivery. The e-book is sent as a personal download link once paid.</p>
            <p class="hint">Delivery by The Courier Guy, cancellations and refunds: <a href="/terms.php">Terms, delivery &amp; refunds</a>.</p>
          </form>
          <p class="or">or</p>
        <?php endif; ?>
        <?php if ($cfg['whatsapp'] !== ''): ?>
          <a class="btn btn-whatsapp" href="https://wa.me/<?= h($cfg['whatsapp']) ?>?text=<?= rawurlencode('Hi Francisco, I would like to order The System Always Wins. Number of copies: ___. My name: ___. Delivery area: ___.') ?>" rel="noopener" target="_blank">Order on WhatsApp</a>
          <p class="hint">WhatsApp <?= h(preg_replace('/^27(\d{2})(\d{3})(\d{4})$/', '0$1 $2 $3', $cfg['whatsapp'])) ?>. Delivery and payment are arranged with you there.</p>
        <?php endif; ?>
        <p class="soon">Card payment on this site: coming soon</p>
      </div>
      <div class="buy-card">
        <h3>Amazon</h3>
        <p>Available worldwide from Amazon.</p>
        <?php if ($cfg['amazon_url'] !== ''): ?>
          <a class="btn btn-primary" href="<?= h($cfg['amazon_url']) ?>" rel="noopener" target="_blank">Buy on Amazon</a>
        <?php else: ?>
          <p class="soon">Link coming soon</p>
        <?php endif; ?>
      </div>
    </div>
  </div>
</section>

<section id="reviews" class="section">
  <div class="wrap narrow">
    <h2>What readers say</h2>

    <?php if ($thanks): ?>
      <div class="notice notice-ok" role="status">Thank you for your review. It will appear here once the author has read it.</div>
    <?php endif; ?>

    <?php if ($stats && $stats['count']): ?>
      <div class="summary">
        <div class="summary-score">
          <span class="big"><?= h(number_format($stats['average'], 1)) ?></span>
          <?= stars_html((int) round($stats['average']), $stats['average'] . ' out of 5 stars') ?>
          <span class="muted"><?= (int) $stats['count'] ?> review<?= $stats['count'] === 1 ? '' : 's' ?></span>
        </div>
        <ul class="bars" aria-label="How readers rated the book">
          <?php foreach ($stats['by_star'] as $star => $n): ?>
            <li><span class="bar-label"><?= (int) $star ?> star</span><progress class="bar" value="<?= (int) $n ?>" max="<?= (int) $stats['count'] ?>" aria-label="<?= (int) $star ?> star: <?= (int) $n ?> of <?= (int) $stats['count'] ?>"></progress><span class="bar-n"><?= (int) $n ?></span></li>
          <?php endforeach; ?>
        </ul>
      </div>
      <ol class="review-list">
        <?php foreach ($reviews as $r): ?>
          <li class="review">
            <div class="review-head">
              <?= stars_html((int) $r['rating']) ?>
              <?php if (!empty($r['title'])): ?><strong class="review-title"><?= h($r['title']) ?></strong><?php endif; ?>
            </div>
            <p class="review-body"><?= nl2br(h($r['body'])) ?></p>
            <p class="review-by"><?= h($r['name']) ?><?= !empty($r['location']) ? ', ' . h($r['location']) : '' ?> &middot; <?= h(date('j F Y', strtotime($r['created_at']))) ?></p>
          </li>
        <?php endforeach; ?>
      </ol>
      <?php if (!$showAll && $stats['count'] > count($reviews)): ?>
        <p><a href="/?all=1#reviews">Show all <?= (int) $stats['count'] ?> reviews</a></p>
      <?php endif; ?>
    <?php else: ?>
      <p class="muted">No reviews yet. Have you read the book? Be the first to share what you thought.</p>
    <?php endif; ?>

    <div id="write-review" class="form-card">
      <h3>Review the book</h3>
      <?php if (!$db): ?>
        <p class="muted">Reviews open soon.</p>
      <?php else: ?>
        <?php if ($errors): ?>
          <div class="notice notice-error" role="alert"><ul><?php foreach ($errors as $e): ?><li><?= h($e) ?></li><?php endforeach; ?></ul></div>
        <?php endif; ?>
        <form method="post" action="/#write-review" novalidate>
          <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
          <input type="hidden" name="review" value="1">
          <div class="hp" aria-hidden="true"><label for="website">Leave this empty</label><input id="website" name="website" tabindex="-1" autocomplete="off"></div>

          <fieldset class="rate">
            <legend>Your rating</legend>
            <div class="rate-stars">
              <?php for ($i = 5; $i >= 1; $i--): ?>
                <input type="radio" id="r<?= $i ?>" name="rating" value="<?= $i ?>"<?= (int) ($old['rating'] ?? 0) === $i ? ' checked' : '' ?> required>
                <label for="r<?= $i ?>" title="<?= $i ?> star<?= $i === 1 ? '' : 's' ?>"><span class="sr"><?= $i ?> star<?= $i === 1 ? '' : 's' ?></span>★</label>
              <?php endfor; ?>
            </div>
          </fieldset>

          <div class="field-row">
            <div class="field"><label for="name">Your name <span class="hint">as it should appear</span></label><input id="name" name="name" maxlength="80" value="<?= $o('name') ?>" required autocomplete="name"></div>
            <div class="field"><label for="location">Town or city <span class="hint">optional</span></label><input id="location" name="location" maxlength="80" value="<?= $o('location') ?>" autocomplete="address-level2"></div>
          </div>
          <div class="field"><label for="email">Email <span class="hint">never shown; only the author may reply</span></label><input id="email" name="email" type="email" maxlength="190" value="<?= $o('email') ?>" required autocomplete="email"></div>
          <div class="field"><label for="title">Headline <span class="hint">optional</span></label><input id="title" name="title" maxlength="120" value="<?= $o('title') ?>"></div>
          <div class="field"><label for="body">Your review</label><textarea id="body" name="body" rows="6" maxlength="3000" required><?= $o('body') ?></textarea></div>
          <label class="check"><input type="checkbox" name="consent" value="yes"<?= !empty($old['consent']) ? ' checked' : '' ?> required>
            <span>I agree that my name, town and review may be shown on this site once approved. My email address stays private. <a href="/privacy.php">Privacy</a></span></label>
          <button type="submit" class="btn btn-primary">Send my review</button>
          <p class="hint">Reviews appear after the author has read them.</p>
        </form>
      <?php endif; ?>
    </div>
  </div>
</section>

<section id="author" class="section section-alt">
  <div class="wrap narrow">
    <h2>About the author</h2>
    <p class="kicker"><?= h(BOOK_AUTHOR) ?> &middot; Author &middot; Independent Thinker &middot; Seeker of Truth</p>
    <p><?= h(BOOK_AUTHOR) ?> is a South African author, independent thinker and seeker of truth with a deep interest in spirituality, conscious living, personal growth and understanding the systems that shape society. His passion lies in questioning conventional thinking, exploring deeper perspectives and encouraging people to look beyond what is presented on the surface.</p>
    <p>He is the author of <em><?= h(BOOK_TITLE) ?>: <?= h(BOOK_SUBTITLE) ?></em>, his debut book, which examines the relationship between political leadership, institutional power and the systems that influence South African society. Through his writing, Francisco hopes to encourage critical thinking, awareness and meaningful conversations about the country's political landscape.</p>
    <blockquote class="pull">Understanding begins when we dare to question.</blockquote>
  </div>
</section>

</main>
<?php page_foot();
