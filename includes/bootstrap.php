<?php
/*
 * tsaw.co.za — shared start-up for every page.
 *
 * Settings live OUTSIDE the web root, one level above httpdocs, in tsaw-config.php
 * (never in Git). See README.md for the template. Without it the site still shows the
 * book; reviews are switched off until the database is configured.
 */
declare(strict_types=1);

const TSAW_VERSION = '10';

function tsaw_config(): array
{
    static $cfg = null;
    if ($cfg === null) {
        $file = dirname(__DIR__, 2) . '/tsaw-config.php';
        $cfg = is_file($file) ? (array) require $file : [];
        $cfg += [
            'site_url'          => 'https://tsaw.co.za',
            'author_email'      => '',   // the author's own inbox: new-order and review alerts only, never shown
            'contact_email'     => '',   // public: shown on the site and invoices, buyers' replies go here (e.g. info@tsaw.co.za)
            'payment_details'   => '',   // how to pay, printed on invoices (e.g. bank, account, branch code); kept off GitHub
            'invoice_secret'    => '',   // signs invoice links; falls back to moderation_secret
            'moderation_secret' => '',
            'amazon_url'        => '',
            // From the book's own advert; tsaw-config.php can change them.
            'whatsapp'          => '27640471895',
            // Paperback prices include standard delivery in South Africa (The Courier Guy).
            'price_one'         => 280,
            'price_two'         => 540,   // two copies at a discount (2 x price_one would be 560)
            'price_ebook'       => 100,
            // The e-book PDF: kept OUTSIDE the website, by default in a 'tsaw-private'
            // folder next to httpdocs. Buyers get a personal download link (download.php).
            'ebook_file'        => dirname(__DIR__, 2) . '/tsaw-private/tsaw-ebook.pdf',
            'db'                => [],
            'mail'              => [],
        ];
    }
    return $cfg;
}

function h($v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

// Security headers on every page. No scripts at all on this site.
function tsaw_headers(): void
{
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self'; script-src 'none'; form-action 'self'; frame-ancestors 'none'; base-uri 'self'");
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('X-Frame-Options: DENY');
}

function tsaw_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) return;
    session_name('tsaw');
    session_set_cookie_params([
        'lifetime' => 0, 'path' => '/', 'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true, 'samesite' => 'Lax',
    ]);
    session_start();
}

function csrf_token(): string
{
    tsaw_session();
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}

function csrf_ok(?string $t): bool
{
    tsaw_session();
    return is_string($t) && !empty($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $t);
}

// mysqli connection, or null when the database isn't configured / reachable.
function db(): ?mysqli
{
    static $conn = false;
    if ($conn !== false) return $conn;
    $c = tsaw_config()['db'];
    if (empty($c['name']) || empty($c['user'])) return $conn = null;
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    try {
        $conn = new mysqli($c['host'] ?? 'localhost', $c['user'], $c['pass'] ?? '', $c['name']);
        $conn->set_charset('utf8mb4');
    } catch (\Throwable $e) {
        error_log('tsaw db: ' . $e->getMessage());
        $conn = null;
    }
    return $conn;
}
