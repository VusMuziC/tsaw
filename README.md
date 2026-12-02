# tsaw.co.za

The home of *The System Always Wins: How South African Politics Train Its Leaders* by
Francisco Chirindza: the book, where to buy it, reader reviews (approved by the author)
and the author. Plain PHP 8 + MySQL/MariaDB, no build step, no JavaScript.

## Files
| Path | What |
|---|---|
| `index.php` | The one-page site: book, buy, reviews (list + form), author |
| `moderate.php` | Approve / reject page opened from the author's email |
| `privacy.php` | Privacy notice (POPIA) |
| `includes/` | Settings loader, database, email, review logic, layout (blocked from the web) |
| `sql/schema.sql` | The `reviews` table (blocked from the web) |
| `assets/` | Cover, share image, favicon, styles |

## Set-up on Plesk (once)
1. **Domain:** add tsaw.co.za in Plesk and switch on Let's Encrypt (HTTPS).
2. **Git:** Websites & Domains → tsaw.co.za → Git: this repository, deploy to `/httpdocs`.
3. **Database:** Databases → Add database (e.g. `tsaw`) with its own user. In phpMyAdmin,
   run `sql/schema.sql`.
4. **Settings file:** create `tsaw-config.php` **one level above `httpdocs`** (never in Git):

```php
<?php return [
    'site_url'          => 'https://tsaw.co.za',
    'author_email'      => 'Mabicisco@yahoo.com',       // gets each new review to approve
    'moderation_secret' => 'PASTE 64 RANDOM CHARACTERS', // signs the Approve/Reject links
    'amazon_url'        => '',                          // the book's Amazon page, when known
    'db'   => ['host' => 'localhost', 'name' => 'tsaw', 'user' => '...', 'pass' => '...'],
    'mail' => [
        'brevo_api_key' => '',                          // optional; without it the server's mail() is used
        'from_email'    => 'noreply@tsaw.co.za',
        'from_name'     => 'The System Always Wins',
    ],
];
```

   Make the secret with e.g. `openssl rand -hex 32`, or any long random string.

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

## Coming next
Buying direct from the site: e-book (download link by email) and hardcopy (delivery
address), paid through the author's own PayFast account.
