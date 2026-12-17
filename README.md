# tsaw.co.za

The home of *The System Always Wins: How South African Politics Train Its Leaders* by
Francisco Chirindza: the book, ordering it, reader reviews (approved by the author),
the author, and a dashboard for reviews and orders. Plain PHP 8 + MySQL/MariaDB, no build step, no JavaScript.

## Files
| Path | What |
|---|---|
| `index.php` | The one-page site: book, buy, reviews (list + form), author |
| `moderate.php` | Approve / reject page opened from the author's email |
| `admin.php` | The author's dashboard: reviews and orders (sign-in) |
| `download.php` | E-book download from a buyer's personal link |
| `pay.php` | Pay for an order with PayFast (from the invoice link) |
| `payfast-notify.php` | Where PayFast confirms a payment (ITN) |
| `privacy.php` | Privacy notice (POPIA) |
| `includes/` | Settings loader, database, email, review logic, layout (blocked from the web) |
| `sql/schema.sql` | The database tables (blocked from the web) |
| `assets/` | Cover, share image, favicon, styles |

## Set-up on Plesk (once)
1. **Domain:** add tsaw.co.za in Plesk and switch on Let's Encrypt (HTTPS).
2. **Git:** Websites & Domains → tsaw.co.za → Git: this repository, deploy to `/httpdocs`.
3. **Database:** Databases → Add database (e.g. `tsaw`) with its own user. In phpMyAdmin,
   run `sql/schema.sql` (reviews, orders, sign-in attempts; safe to run again after updates).
4. **Settings file:** create `tsaw-config.php` **one level above `httpdocs`** (never in Git):

```php
<?php return [
    'site_url'          => 'https://tsaw.co.za',
    'author_email'      => 'the.author@gmail.com',      // private: new-order and review alerts only, never shown
    'contact_email'     => 'info@tsaw.co.za',           // public: on the site and invoices; buyers' replies go here
    'payment_details'   => "Bank: ...\nAccount name: ...\nAccount number: ...\nBranch code: ...", // printed on invoices
    'moderation_secret' => 'PASTE 64 RANDOM CHARACTERS', // signs the Approve/Reject links
    'amazon_url'        => '',                          // the book's Amazon page, when known
    'db'   => ['host' => 'localhost', 'name' => 'tsaw', 'user' => '...', 'pass' => '...'],
    'mail' => [
        'brevo_api_key' => '',                          // optional; without it the server's mail() is used
        'from_email'    => 'info@tsaw.co.za',            // the sender buyers see; verify tsaw.co.za in Brevo
        'from_name'     => 'The System Always Wins',
    ],
    // Online payments with PayFast (TSAW's own merchant account, my.payfast.io →
    // Settings → Developer settings). Leave out to keep bank transfer only.
    'payfast' => ['merchant_id' => '...', 'merchant_key' => '...', 'passphrase' => '...', 'mode' => 'live'],
    // Who may sign in to /admin.php. Open /admin.php before adding anyone: it turns a
    // password into the hash to paste here (the password itself is never stored).
    'admins' => [
        ['name' => 'Francisco', 'email' => 'the.author@gmail.com', 'password_hash' => '$2y$10$…'],
    ],
];
```

   Make the secret with e.g. `openssl rand -hex 32`, or any long random string. It also
   signs buyers' invoice links (or set a separate `invoice_secret`).

   Emails: buyers get their invoice when they order, a receipt when the order is marked
   Paid, and "on its way" (with the tracking number) when a printed copy is marked Sent;
   they come from `from_email` and replies go to `contact_email`. Only `author_email`
   gets the new-order alerts.

Without the settings file the page still shows the book; the review form says
"Reviews open soon".

## How reviews work
1. A reader sends a review (rating, name, optional town and headline, email, text, consent).
   Spam is held back by a hidden field, a form token and a limit of 3 reviews per day per
   connection.
2. It is saved as *pending* and the author gets an email with **Approve** and **Reject**
   links. Replying to that email writes to the reader.
3. The link opens a page showing the review; pressing the button there makes the change
   (so an email scanner following the link changes nothing).
4. Only approved reviews show, newest first, with the average rating.

## How orders work
1. A buyer fills in the order form in **Buy the book**: copies (1, 2, or more — the author
   confirms that price), name, phone, town or area, and optionally email, address and a note.
2. It is saved with a reference (TSAW-0001 …), the author is emailed at once (with a
   WhatsApp-the-buyer button; replying writes to the buyer) and the buyer gets a
   confirmation if they gave an email. Payment and delivery are arranged by the author.
3. Ordering on WhatsApp stays available next to the form.

## The e-book (R100)
1. **The file is never in Git** (this repository is public). Upload the PDF once with
   File Manager to a folder **next to `httpdocs`**, not inside it:
   `tsaw-private/tsaw-ebook.pdf` (or set `'ebook_file'` in tsaw-config.php to another path).
2. A buyer chooses *E-book (PDF)* on the order form (email required). The author is emailed
   as for any order.
3. Paid with PayFast: the link goes out by itself. Paid by bank transfer: the author
   presses **Paid: send download link** on the order in the dashboard. The buyer is emailed a personal link: 7 days, 5 downloads; only a hash of it is stored.
   **Send a new link** replaces it. Opening the link shows a button; the file is sent only
   when it is pressed, so email scanners don't use up downloads.

## Paying with PayFast
1. **Set up once:** on my.payfast.io (TSAW's own account), Settings → Developer settings:
   generate a **passphrase** and copy the merchant ID, merchant key and passphrase into the
   `payfast` block of tsaw-config.php. Run `sql/schema.sql` again (adds the payment columns
   and the notices table). Dashboard → **Email & PayFast** shows whether it is on.
2. **Buyers** see **Pay now with PayFast** in the pop-up after ordering, on their invoice
   and in the invoice email (card, Instant EFT and the other ways PayFast offers). Bank
   transfer stays on the invoice. An order with "more than 2 copies" gets the button once
   its price is set.
3. **When PayFast confirms the payment** (`payfast-notify.php`: signature, PayFast's own
   server confirmation, the amount), the order is marked **Paid**, the buyer gets the
   receipt, and an **e-book buyer gets the download link at once**. The author is emailed
   either way; a paperback then waits to be posted.
4. **A notice that is turned away** (wrong amount, not confirmed by PayFast…) emails the
   author with the payment details. Check it on my.payfast.io; if the money is there, mark
   the order Paid in the dashboard. Every notice is listed under **Email & PayFast**.

Built with what Bid Environment learned: no blank fields are posted, values are signed
with PHP's own `urlencode()`, and PayFast's new notice servers are accepted when PayFast
confirms the notice.

## The dashboard (`/admin.php`)
- **Reviews:** waiting / on the site / hidden / all; Approve, Reject or Hide, Delete.
- **Orders:** new / contacted / paid / sent / cancelled; change the status and keep a
  private note on each order.
- Sign-in by email and password from `'admins'`. Ten wrong passwords from one connection
  in 15 minutes pause sign-in; a session ends after 8 hours unused. Not indexed by search
  engines.

