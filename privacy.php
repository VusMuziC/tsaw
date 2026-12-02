<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/layout.php';
tsaw_headers();
$contact = tsaw_config()['author_email'];
page_head('Privacy | ' . BOOK_TITLE, 'How reader reviews and personal information are handled on tsaw.co.za.');
?>
<main id="main" class="section">
  <div class="wrap narrow prose">
    <h1>Privacy</h1>
    <p>This site belongs to <?= h(BOOK_AUTHOR) ?>, author of <em><?= h(BOOK_TITLE) ?></em>. This page explains what personal information the site collects, why, and what you can ask for, in line with the Protection of Personal Information Act (POPIA).</p>

    <h2>When you write a review</h2>
    <ul>
      <li><strong>Shown on the site, once the author approves it:</strong> the name you give, your town or city if you add it, your rating, headline and review, and the date.</li>
      <li><strong>Kept private:</strong> your email address. Only the author sees it, so that he can reply to you if he wishes. It is never shown, sold or shared.</li>
      <li><strong>For spam control:</strong> a scrambled (hashed) form of your internet address, used only to limit how many reviews can be sent in a day. It cannot be turned back into your address.</li>
    </ul>
    <p>You give this information by choice, and you agree to the review being shown by ticking the box on the form. Reviews that are abusive, off-topic or spam are not published.</p>

    <h2>Cookies</h2>
    <p>The site uses one session cookie to protect the review form from misuse. It is deleted when you close your browser. There is no advertising or tracking.</p>

    <h2>Who processes it</h2>
    <p>The site and its database are kept by its web hosting provider. Review notifications are sent to the author by email through an email delivery service.</p>

    <h2>How long it is kept, and your rights</h2>
    <p>Reviews are kept while the site is live. You may ask to see, correct or remove your review and the information linked to it at any time<?php if ($contact !== ''): ?> by emailing <a href="mailto:<?= h($contact) ?>"><?= h($contact) ?></a><?php endif; ?>. You may also complain to the Information Regulator of South Africa.</p>
  </div>
</main>
<?php page_foot();
