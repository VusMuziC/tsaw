<?php
declare(strict_types=1);

const BOOK_TITLE    = 'The System Always Wins';
const BOOK_SUBTITLE = 'How South African Politics Train Its Leaders';
const BOOK_AUTHOR   = 'Francisco Chirindza';

function page_head(string $title, string $description, bool $index = true): void
{
    $site = rtrim(tsaw_config()['site_url'], '/');
    ?><!DOCTYPE html>
<html lang="en-ZA">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($title) ?></title>
<meta name="description" content="<?= h($description) ?>">
<?php if (!$index): ?><meta name="robots" content="noindex, nofollow">
<?php endif; ?>
<meta property="og:type" content="book">
<meta property="og:title" content="<?= h($title) ?>">
<meta property="og:description" content="<?= h($description) ?>">
<meta property="og:image" content="<?= h($site) ?>/assets/og-image.jpg">
<meta property="og:url" content="<?= h($site) ?>/">
<meta name="twitter:card" content="summary_large_image">
<link rel="icon" type="image/png" href="/assets/favicon.png">
<link rel="stylesheet" href="/assets/style.css?v=<?= TSAW_VERSION ?>">
</head>
<body>
<a class="skip" href="#main">Skip to content</a>
<header class="site-header">
  <div class="wrap header-row">
    <a class="brand" href="/"><?= h(BOOK_TITLE) ?></a>
    <nav aria-label="Sections">
      <a href="/#book">The book</a>
      <a href="/#reviews">Reviews</a>
      <a href="/#author">Author</a>
      <a href="/#buy" class="nav-buy">Buy</a>
    </nav>
  </div>
</header>
<?php
}

function page_foot(): void
{
    ?>
<footer class="site-footer">
  <div class="wrap footer-row">
    <p class="motto">Read. Reflect. Be informed. <span>Knowledge is power.</span></p>
    <p>&copy; <?= date('Y') ?> <?= h(BOOK_AUTHOR) ?>. All rights reserved. &middot; <a href="/terms.php">Terms, delivery &amp; refunds</a> &middot; <a href="/privacy.php">Privacy</a></p>
  </div>
</footer>
</body>
</html>
<?php
}
