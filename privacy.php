<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/layout.php';
require __DIR__ . '/includes/invoice.php';
tsaw_headers();
$contact = tsaw_contact_email();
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

    <h2>When you order the book</h2>
    <ul>
      <li><strong>What you give:</strong> your name, phone number, town or area, and if you choose to add them, your email address, delivery address and a note.</li>
      <li><strong>Why:</strong> only so the author can contact you, arrange payment and deliver your order. If you give an email address you also get a confirmation.</li>
      <li><strong>Who sees it:</strong> the author, by email and in his private dashboard. It is never shown on the site, sold or shared, except with a courier when one is needed to deliver your order.</li>
      <li><strong>For spam control:</strong> the same scrambled form of your internet address, used only to limit how many orders can be sent in a day.</li>
      <li><strong>E-book:</strong> your email address is needed to send you a personal download link. Only a scrambled form of the link is stored, with how many times it has been used.</li>
    </ul>

    <h2>Cookies</h2>
    <p>The site uses one session cookie to protect the review and order forms from misuse. It is deleted when you close your browser. There is no advertising or tracking.</p>

    <h2>Who processes it</h2>
    <p>The site and its database are kept by its web hosting provider. Review and order notifications are sent by email through an email delivery service. When you pay online, your payment is handled by PayFast; when a printed copy is sent, your name, phone number and delivery address go to The Courier Guy so it can be delivered. See also the <a href="/terms.php">Terms, delivery and refunds</a>.</p>

    <h2>How long it is kept, and your rights</h2>
    <p>Reviews are kept while the site is live; order details are kept for as long as they are needed for the order and the author's records. You may ask to see, correct or remove your review, your order details and the information linked to them at any time<?php if ($contact !== ''): ?> by emailing <a href="mailto:<?= h($contact) ?>"><?= h($contact) ?></a><?php endif; ?>. You may also complain to the Information Regulator of South Africa.</p>
  </div>
</main>
<?php page_foot();
