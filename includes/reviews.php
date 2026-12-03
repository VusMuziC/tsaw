<?php
/*
 * Reader reviews. A review is saved as 'pending' and the author is emailed with
 * Approve / Reject links; only approved reviews are shown. The links carry an HMAC of
 * the review id and the action (moderation_secret in tsaw-config.php), and the
 * moderation page asks for one more click, so a mail scanner opening the link changes
 * nothing.
 */
declare(strict_types=1);

const REVIEW_LIMITS = ['name' => 80, 'location' => 80, 'title' => 120, 'body_min' => 20, 'body_max' => 3000];
const REVIEWS_PER_IP_PER_DAY = 3;

// -> ['data' => [...]] or ['errors' => [...]]
function review_validate(array $in): array
{
    $d = [
        'name'     => trim(preg_replace('/\s+/u', ' ', (string) ($in['name'] ?? ''))),
        'email'    => trim((string) ($in['email'] ?? '')),
        'location' => trim(preg_replace('/\s+/u', ' ', (string) ($in['location'] ?? ''))),
        'rating'   => (int) ($in['rating'] ?? 0),
        'title'    => trim(preg_replace('/\s+/u', ' ', (string) ($in['title'] ?? ''))),
        'body'     => trim(str_replace("\r\n", "\n", (string) ($in['body'] ?? ''))),
        'consent'  => ($in['consent'] ?? '') === 'yes',
    ];
    $e = [];
    if ($d['name'] === '') $e[] = 'Please enter your name as you would like it shown.';
    elseif (mb_strlen($d['name']) > REVIEW_LIMITS['name']) $e[] = 'Your name is too long.';
    if (!filter_var($d['email'], FILTER_VALIDATE_EMAIL)) $e[] = 'Please enter a valid email address. It is never shown on the site.';
    if (mb_strlen($d['location']) > REVIEW_LIMITS['location']) $e[] = 'The town or city is too long.';
    if ($d['rating'] < 1 || $d['rating'] > 5) $e[] = 'Please choose a rating from 1 to 5 stars.';
    if (mb_strlen($d['title']) > REVIEW_LIMITS['title']) $e[] = 'The headline is too long.';
    $len = mb_strlen($d['body']);
    if ($len < REVIEW_LIMITS['body_min']) $e[] = 'Please write a few sentences (at least ' . REVIEW_LIMITS['body_min'] . ' characters).';
    if ($len > REVIEW_LIMITS['body_max']) $e[] = 'Your review is too long (up to ' . REVIEW_LIMITS['body_max'] . ' characters).';
    if (!$d['consent']) $e[] = 'Please tick the box to agree that your review may be shown on this site.';
    return $e ? ['errors' => $e, 'data' => $d] : ['data' => $d];
}

function review_ip_hash(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    return hash('sha256', $ip . '|' . (tsaw_config()['moderation_secret'] ?: 'tsaw'));
}

function review_too_many(mysqli $db, string $ipHash): bool
{
    $st = $db->prepare("SELECT COUNT(*) FROM reviews WHERE ip_hash = ? AND created_at > (NOW() - INTERVAL 1 DAY)");
    $st->bind_param('s', $ipHash);
    $st->execute();
    $n = (int) $st->get_result()->fetch_row()[0];
    $st->close();
    return $n >= REVIEWS_PER_IP_PER_DAY;
}

function review_save(mysqli $db, array $d, string $ipHash): int
{
    $st = $db->prepare('INSERT INTO reviews (name, email, location, rating, title, body, ip_hash) VALUES (?, ?, ?, ?, ?, ?, ?)');
    $loc = $d['location'] !== '' ? $d['location'] : null;
    $title = $d['title'] !== '' ? $d['title'] : null;
    $st->bind_param('sssisss', $d['name'], $d['email'], $loc, $d['rating'], $title, $d['body'], $ipHash);
    $st->execute();
    $id = (int) $db->insert_id;
    $st->close();
    return $id;
}

function review_token(int $id, string $action): string
{
    $secret = tsaw_config()['moderation_secret'];
    return $secret === '' ? '' : hash_hmac('sha256', $id . '|' . $action, $secret);
}

function review_token_ok(int $id, string $action, string $token): bool
{
    $want = review_token($id, $action);
    return $want !== '' && hash_equals($want, $token);
}

function review_moderation_link(int $id, string $action): string
{
    return rtrim(tsaw_config()['site_url'], '/') . '/moderate.php?id=' . $id . '&a=' . $action . '&t=' . review_token($id, $action);
}

// Email the author: the review, plus Approve / Reject links. Reply goes to the reader.
function review_notify_author(int $id, array $d): bool
{
    $to = tsaw_config()['author_email'];
    if ($to === '') return false;
    $stars = str_repeat('★', $d['rating']) . str_repeat('☆', 5 - $d['rating']);
    $approve = review_moderation_link($id, 'approve');
    $reject = review_moderation_link($id, 'reject');
    $rows = [
        'From'   => $d['name'] . ($d['location'] !== '' ? ', ' . $d['location'] : ''),
        'Email'  => $d['email'] . ' (private, never shown)',
        'Rating' => $stars . ' (' . $d['rating'] . ' of 5)',
    ];
    if ($d['title'] !== '') $rows['Headline'] = $d['title'];
    $table = '';
    foreach ($rows as $k => $v) {
        $table .= '<tr><td style="padding:4px 12px 4px 0;color:#777;vertical-align:top">' . h($k) . '</td><td style="padding:4px 0;color:#222">' . h($v) . '</td></tr>';
    }
    $html = '<div style="font-family:Georgia,serif;max-width:560px;color:#222;line-height:1.5">'
        . '<h2 style="margin:0 0 12px">New reader review</h2><table style="border-collapse:collapse;font-size:15px">' . $table . '</table>'
        . '<blockquote style="margin:16px 0;padding:12px 16px;background:#f6f1e7;border-left:4px solid #c97b2a;white-space:pre-wrap">' . h($d['body']) . '</blockquote>'
        . '<p><a href="' . h($approve) . '" style="background:#2f6b3a;color:#fff;padding:10px 18px;border-radius:6px;text-decoration:none;display:inline-block;margin-right:8px">Approve and show it</a>'
        . '<a href="' . h($reject) . '" style="background:#8a2c22;color:#fff;padding:10px 18px;border-radius:6px;text-decoration:none;display:inline-block">Reject</a></p>'
        . '<p style="color:#777;font-size:13px">Each link opens a page where you confirm. Reply to this email to write to the reader. All reviews: <a href="' . h(rtrim(tsaw_config()['site_url'], '/') . '/admin.php') . '">the dashboard</a>.</p></div>';
    $text = "New reader review\n\n";
    foreach ($rows as $k => $v) $text .= "{$k}: {$v}\n";
    $text .= "\n{$d['body']}\n\nApprove: {$approve}\nReject: {$reject}\n";
    $subject = 'New review (' . $d['rating'] . '/5) from ' . $d['name'];
    return tsaw_mail($to, $subject, $html, $text, $d['email']);
}

function reviews_approved(mysqli $db, int $limit): array
{
    $st = $db->prepare("SELECT name, location, rating, title, body, created_at FROM reviews WHERE status = 'approved' ORDER BY moderated_at DESC, id DESC LIMIT ?");
    $st->bind_param('i', $limit);
    $st->execute();
    $rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);
    $st->close();
    return $rows;
}

// -> ['count' => n, 'average' => float|null, 'by_star' => [5 => n, ..., 1 => n]]
function reviews_stats(mysqli $db): array
{
    $by = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];
    $res = $db->query("SELECT rating, COUNT(*) AS n FROM reviews WHERE status = 'approved' GROUP BY rating");
    $count = 0; $sum = 0;
    foreach ($res->fetch_all(MYSQLI_ASSOC) as $r) {
        $by[(int) $r['rating']] = (int) $r['n'];
        $count += (int) $r['n'];
        $sum += (int) $r['rating'] * (int) $r['n'];
    }
    return ['count' => $count, 'average' => $count ? round($sum / $count, 1) : null, 'by_star' => $by];
}

function review_get(mysqli $db, int $id): ?array
{
    $st = $db->prepare('SELECT id, name, email, location, rating, title, body, status, created_at FROM reviews WHERE id = ?');
    $st->bind_param('i', $id);
    $st->execute();
    $r = $st->get_result()->fetch_assoc();
    $st->close();
    return $r ?: null;
}

function review_set_status(mysqli $db, int $id, string $status): void
{
    $st = $db->prepare('UPDATE reviews SET status = ?, moderated_at = NOW() WHERE id = ?');
    $st->bind_param('si', $status, $id);
    $st->execute();
    $st->close();
}

function stars_html(int $n, string $label = ''): string
{
    $label = $label !== '' ? $label : $n . ' out of 5 stars';
    return '<span class="stars" role="img" aria-label="' . h($label) . '">'
        . str_repeat('<span class="star on" aria-hidden="true">★</span>', $n)
        . str_repeat('<span class="star" aria-hidden="true">★</span>', 5 - $n) . '</span>';
}

// Dashboard: reviews by status ('pending', 'approved', 'rejected' or 'all'), newest first.
function reviews_list(mysqli $db, string $status, int $limit = 200): array
{
    if ($status === 'all') {
        $st = $db->prepare('SELECT * FROM reviews ORDER BY id DESC LIMIT ?');
        $st->bind_param('i', $limit);
    } else {
        $st = $db->prepare('SELECT * FROM reviews WHERE status = ? ORDER BY id DESC LIMIT ?');
        $st->bind_param('si', $status, $limit);
    }
    $st->execute();
    $rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);
    $st->close();
    return $rows;
}

function review_delete(mysqli $db, int $id): void
{
    $st = $db->prepare('DELETE FROM reviews WHERE id = ?');
    $st->bind_param('i', $id);
    $st->execute();
    $st->close();
}
