<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/layout.php';
require __DIR__ . '/includes/invoice.php';
tsaw_headers();
$cfg = tsaw_config();
$contact = tsaw_contact_email();
$phone = preg_replace('/^27(\d{2})(\d{3})(\d{4})$/', '0$1 $2 $3', (string) $cfg['whatsapp']);
// Prices come from the same settings as the order form, so the two always agree.
$paperback = (int) $cfg['price_one'];
$ebook = (int) $cfg['price_ebook'];
page_head('Terms, delivery and refunds | ' . BOOK_TITLE, 'Terms and conditions for buying The System Always Wins: prices, payment, delivery, cancellations, refunds and returns.');
?>
<main id="main" class="section">
  <div class="wrap narrow prose terms">
    <h1>Terms and conditions</h1>
    <p><strong>The System Always Wins (TSAW)</strong> &middot; <a href="https://www.tsaw.co.za">www.tsaw.co.za</a> &middot; Effective date: 9 December 2026</p>

    <nav class="toc" aria-label="On this page">
      <a href="#products">Products and prices</a>
      <a href="#delivery">Delivery</a>
      <a href="#ebook">E-book delivery</a>
      <a href="#cancellation">Cancellations</a>
      <a href="#refunds">Refunds and returns</a>
      <a href="#contact">Contact</a>
    </nav>

    <h2 id="introduction">1. Introduction</h2>
    <p>Welcome to The System Always Wins (TSAW) online bookstore.</p>
    <p>These Terms and Conditions govern the use of our website and the purchase of physical and digital publications through our online store.</p>
    <p>By accessing our website and placing an order, you agree to these Terms and Conditions, subject to your rights under applicable South African legislation.</p>

    <h2 id="products">2. Products and pricing</h2>
    <p>The System Always Wins offers the following products:</p>
    <table class="price-table">
      <thead><tr><th scope="col">Product</th><th scope="col">Price</th></tr></thead>
      <tbody>
        <tr><td>Physical paperback book, including standard delivery within South Africa</td><td>R<?= $paperback ?>.00</td></tr>
        <tr><td>Two paperback books ordered together, including standard delivery within South Africa</td><td>R<?= (int) $cfg['price_two'] ?>.00</td></tr>
        <tr><td>Digital eBook in PDF format</td><td>R<?= $ebook ?>.00</td></tr>
      </tbody>
    </table>
    <p>All prices are displayed in South African Rand (ZAR) and include applicable taxes where required.</p>
    <p>Standard delivery charges for physical books within South Africa are included in the advertised purchase price.</p>
    <p>Digital products do not attract delivery charges.</p>
    <p>We reserve the right to amend product prices and promotional offers without prior notice. Such changes will not affect previously confirmed orders.</p>

    <h2 id="orders">3. Orders and payment</h2>
    <p>Customers are required to provide accurate personal, contact and delivery information when placing an order.</p>
    <ul>
      <li>Orders are subject to product availability and successful payment confirmation.</li>
      <li>Online payments are processed through PayFast once activated, or through other payment methods displayed on our website.</li>
      <li>Orders will only be processed once payment has been successfully confirmed.</li>
      <li>Customers will receive confirmation of their purchases.</li>
      <li>Customers may request a copy of their transaction record.</li>
      <li>Customers will be given an opportunity to review and correct their order information before completing payment.</li>
    </ul>

    <h2 id="delivery">4. Physical book delivery policy</h2>
    <p>Physical books are delivered through The Courier Guy.</p>
    <p>Standard nationwide delivery within South Africa is included in the purchase price of R<?= $paperback ?>.00.</p>
    <ul>
      <li>Orders will normally be prepared for dispatch within 1&ndash;3 working days following payment confirmation.</li>
      <li>Estimated delivery time is 3&ndash;7 working days after dispatch, depending on the customer&rsquo;s location and courier service availability.</li>
      <li>Tracking information will be provided once available.</li>
      <li>Customers are responsible for providing accurate delivery information.</li>
      <li>Delivery is subject to the availability of courier services in the customer&rsquo;s area.</li>
    </ul>
    <p>Delivery timeframes are estimates and may be affected by public holidays, weather conditions, courier disruptions or other unforeseen circumstances.</p>
    <p>Should a parcel be lost, damaged or incorrectly delivered, TSAW will work with The Courier Guy to investigate the matter and provide an appropriate remedy in accordance with applicable legislation.</p>

    <h2 id="ebook">5. Digital eBook delivery policy</h2>
    <p>The digital edition of The System Always Wins is supplied in PDF format at a purchase price of R<?= $ebook ?>.00.</p>
    <ul>
      <li>The digital book will be made available electronically following successful payment confirmation.</li>
      <li>No physical delivery or additional courier charges apply.</li>
      <li>Customers must provide a valid email address where required for electronic delivery.</li>
      <li>Customers experiencing difficulties accessing their purchased PDF should contact our customer support team for assistance.</li>
    </ul>
    <p>The digital publication is intended for the personal use of the purchaser.</p>

    <h2 id="cancellation">6. Cancellation policy</h2>
    <h3>6.1 Physical products</h3>
    <p>Customers may request cancellation of a physical book order before it has been dispatched.</p>
    <p>Orders successfully cancelled before dispatch qualify for a full refund.</p>
    <p>Once an order has been dispatched, cancellation and return requests will be handled in accordance with our Refund and Return Policy and applicable consumer protection legislation.</p>
    <h3>6.2 Digital products</h3>
    <p>Digital orders may be cancelled before the PDF has been electronically delivered or download access has been provided.</p>
    <p>Once the digital product has been supplied, cancellation requests will be assessed in accordance with applicable South African consumer protection legislation.</p>
    <h3>6.3 Cancellation by TSAW</h3>
    <p>Should we be unable to fulfil an order due to stock shortages, technical difficulties or other circumstances, the customer will be notified and an appropriate refund will be processed.</p>

    <h2 id="refunds">7. Refund and return policy</h2>
    <h3>7.1 Physical books</h3>
    <p>Customers may qualify for a refund, replacement or other appropriate remedy under the following circumstances:</p>
    <ul>
      <li>The book arrives damaged or defective.</li>
      <li>An incorrect product has been delivered.</li>
      <li>The order cannot be fulfilled.</li>
      <li>A duplicate payment has been made.</li>
      <li>A refund or return is otherwise required by applicable legislation.</li>
    </ul>
    <p>Customers are encouraged to report visible damage or incorrect deliveries within seven calendar days of receiving their order. This reporting period does not limit statutory consumer rights.</p>
    <p>Where applicable under the Consumer Protection Act, defective products may be returned within six months of delivery, at our expense, for the customer&rsquo;s choice of repair, replacement or refund.</p>
    <h3>7.2 Change-of-mind returns</h3>
    <p>TSAW voluntarily offers a seven-calendar-day change-of-mind return period for physical books, subject to the following conditions:</p>
    <ul>
      <li>The return request must be submitted within seven calendar days of receiving the book.</li>
      <li>The book must be unused, undamaged and in resaleable condition.</li>
      <li>The customer will be responsible for reasonable return courier costs, unless otherwise required by law.</li>
    </ul>
    <p>Customers must contact TSAW to obtain return instructions before sending a product back.</p>
    <h3>7.3 Digital products</h3>
    <p>Due to the nature of digital publications, change-of-mind refunds are generally not offered once the PDF has been successfully supplied, except where required by law.</p>
    <p>Refunds or appropriate remedies may be provided where:</p>
    <ul>
      <li>A duplicate payment has been made.</li>
      <li>An incorrect digital product has been supplied.</li>
      <li>The PDF is defective or inaccessible and the issue cannot be resolved.</li>
      <li>The customer is otherwise entitled to a refund under applicable legislation.</li>
    </ul>
    <h3>7.4 Refund processing</h3>
    <p>Approved refunds will normally be initiated within 7&ndash;10 working days, subject to applicable statutory deadlines.</p>
    <p>Refunds will generally be processed through the original payment method where possible.</p>
    <p>The time taken for refunded funds to reflect in the customer&rsquo;s account may depend on their financial institution or payment provider.</p>

    <h2 id="copyright">8. Copyright and intellectual property</h2>
    <p>The System Always Wins, including its written content, digital publications, cover designs, branding and original website materials, is protected by applicable intellectual property and copyright legislation.</p>
    <p>Purchasing a physical or digital copy does not transfer ownership of the copyright to the purchaser.</p>
    <p>The digital PDF is licensed for personal use only.</p>
    <p>Without prior written permission from the copyright holder, and except where permitted by law, customers may not:</p>
    <ul>
      <li>Reproduce or distribute the publication.</li>
      <li>Upload the PDF to public websites or file-sharing platforms.</li>
      <li>Share unauthorised digital copies.</li>
      <li>Resell or commercially distribute digital copies.</li>
      <li>Reproduce substantial portions of the publication for commercial purposes.</li>
    </ul>
    <p>All rights reserved.</p>

    <h2 id="privacy">9. Customer privacy and data protection</h2>
    <p>TSAW respects the privacy of its customers and is committed to protecting personal information in accordance with the Protection of Personal Information Act 4 of 2013 (POPIA).</p>
    <p>Customer information may be collected and processed for purposes including:</p>
    <ul>
      <li>Order processing.</li>
      <li>Payment confirmation.</li>
      <li>Physical and digital product delivery.</li>
      <li>Customer support.</li>
      <li>Refunds and cancellations.</li>
      <li>Compliance with legal obligations.</li>
    </ul>
    <p>Relevant information may be shared with authorised service providers, including PayFast and The Courier Guy, where necessary to fulfil customer orders.</p>
    <p>Further information regarding the collection, processing and protection of personal information is available in our <a href="/privacy.php">Privacy Policy</a>.</p>

    <h2 id="liability">10. Website availability and liability</h2>
    <p>TSAW takes reasonable measures to ensure that its website operates accurately and securely.</p>
    <p>However, temporary interruptions may occur due to maintenance, technical difficulties or circumstances beyond our reasonable control.</p>
    <p>Nothing in these Terms and Conditions excludes or limits any liability or consumer rights that cannot lawfully be excluded or limited under South African legislation.</p>

    <h2 id="law">11. Applicable law</h2>
    <p>These Terms and Conditions are governed by the laws of the Republic of South Africa, including, where applicable:</p>
    <ul>
      <li>Consumer Protection Act 68 of 2008 (CPA).</li>
      <li>Electronic Communications and Transactions Act 25 of 2002 (ECTA).</li>
      <li>Protection of Personal Information Act 4 of 2013 (POPIA).</li>
      <li>Copyright Act 98 of 1978.</li>
    </ul>
    <p>Nothing contained in these Terms and Conditions is intended to override or restrict any statutory consumer rights.</p>

    <h2 id="complaints">12. Complaints and dispute resolution</h2>
    <p>Customers experiencing difficulties with their purchases are encouraged to contact TSAW directly.</p>
    <p>We will make reasonable efforts to resolve complaints, payment disputes, delivery concerns and refund requests fairly and promptly.</p>
    <p>Customers retain the right to approach relevant consumer protection authorities or pursue other lawful remedies where necessary.</p>

    <h2 id="amendments">13. Amendments to terms and conditions</h2>
    <p>TSAW reserves the right to update these Terms and Conditions when necessary to reflect changes in business operations, services or applicable legislation.</p>
    <p>Updated Terms and Conditions will be published on our website.</p>
    <p>Changes will not retrospectively remove customers&rsquo; rights relating to previously confirmed purchases.</p>

    <h2 id="contact">14. Supplier information and contact details</h2>
    <dl class="supplier">
      <dt>Trading name</dt><dd>The System Always Wins (TSAW)</dd>
      <dt>Legal supplier</dt><dd><?= h(BOOK_AUTHOR) ?></dd>
      <dt>Business status</dt><dd>Sole Proprietor</dd>
      <dt>Physical address</dt><dd>R45, Langebaanweg, 7375, Western Cape, South Africa</dd>
      <dt>Address for service of legal documents</dt><dd>Same as physical address</dd>
      <dt>Website</dt><dd><a href="https://www.tsaw.co.za">www.tsaw.co.za</a></dd>
      <dt>WhatsApp / Telephone</dt><dd><?= $cfg['whatsapp'] !== '' ? '<a href="https://wa.me/' . h($cfg['whatsapp']) . '" rel="noopener">' . h($phone) . '</a>' : '064 047 1895' ?></dd>
      <?php if ($contact !== ''): ?><dt>Email</dt><dd><a href="mailto:<?= h($contact) ?>"><?= h($contact) ?></a></dd><?php endif; ?>
      <dt>Payment service provider</dt><dd>PayFast</dd>
      <dt>Courier service provider</dt><dd>The Courier Guy</dd>
    </dl>
    <p>Customers may contact us using the above details for order enquiries, delivery assistance, cancellations, refunds and general customer support.</p>
    <p>&copy; 2026 The System Always Wins. All rights reserved.</p>
  </div>
</main>
<?php page_foot();
