<?php
/*
 * Dashboard sign-in. The people who may sign in are listed in tsaw-config.php:
 *
 *   'admins' => [
 *       ['name' => 'Francisco', 'email' => 'the.author@gmail.com', 'password_hash' => '$2y$10$…'],
 *   ],
 *
 * Passwords are stored only as a hash (admin.php shows a form that makes one while no admin
 * is set up). Ten wrong passwords from one connection in 15 minutes pause sign-in.
 * A session ends after 8 hours without use.
 */
declare(strict_types=1);

const ADMIN_IDLE_SECONDS = 8 * 3600;
const ADMIN_MAX_FAILS = 10;

function admin_list(): array
{
    $out = [];
    foreach ((array) (tsaw_config()['admins'] ?? []) as $a) {
        if (!empty($a['email']) && !empty($a['password_hash'])) $out[] = $a;
    }
    return $out;
}

function admin_current(): ?array
{
    tsaw_session();
    $email = $_SESSION['admin_email'] ?? null;
    if (!$email) return null;
    if (time() - (int) ($_SESSION['admin_at'] ?? 0) > ADMIN_IDLE_SECONDS) { admin_logout(); return null; }
    foreach (admin_list() as $a) {
        if (strcasecmp($a['email'], $email) === 0) { $_SESSION['admin_at'] = time(); return $a; }
    }
    admin_logout(); // removed from the settings file
    return null;
}

function admin_ip_hash(): string
{
    return hash('sha256', 'admin|' . ($_SERVER['REMOTE_ADDR'] ?? '') . '|' . (tsaw_config()['moderation_secret'] ?: 'tsaw'));
}

function admin_locked(?mysqli $db): bool
{
    if (!$db) return false;
    try {
        $ip = admin_ip_hash();
        $st = $db->prepare('SELECT COUNT(*) FROM admin_attempts WHERE ip_hash = ? AND ok = 0 AND created_at > (NOW() - INTERVAL 15 MINUTE)');
        $st->bind_param('s', $ip);
        $st->execute();
        $n = (int) $st->get_result()->fetch_row()[0];
        $st->close();
        return $n >= ADMIN_MAX_FAILS;
    } catch (\Throwable $e) { return false; }
}

function admin_record(?mysqli $db, bool $ok): void
{
    if (!$db) return;
    try {
        $ip = admin_ip_hash();
        $v = $ok ? 1 : 0;
        $st = $db->prepare('INSERT INTO admin_attempts (ip_hash, ok) VALUES (?, ?)');
        $st->bind_param('si', $ip, $v);
        $st->execute();
        $st->close();
        $db->query('DELETE FROM admin_attempts WHERE created_at < (NOW() - INTERVAL 30 DAY)');
    } catch (\Throwable $e) { error_log('tsaw admin attempts: ' . $e->getMessage()); }
}

// -> the admin, or null. Takes the same time whether or not the email is known.
function admin_login(?mysqli $db, string $email, string $password): ?array
{
    $found = null;
    foreach (admin_list() as $a) if (strcasecmp($a['email'], trim($email)) === 0) $found = $a;
    $hash = $found['password_hash'] ?? '$2y$10$1L0Jj2PAx7Lmp9L6OSg6lOOk2E9tsSoizRLs6hpM1wjcLEy3kZKG.';
    $ok = password_verify($password, $hash) && $found !== null;
    admin_record($db, $ok);
    if (!$ok) return null;
    tsaw_session();
    session_regenerate_id(true);
    $_SESSION['admin_email'] = $found['email'];
    $_SESSION['admin_at'] = time();
    unset($_SESSION['csrf']);
    return $found;
}

function admin_logout(): void
{
    tsaw_session();
    unset($_SESSION['admin_email'], $_SESSION['admin_at'], $_SESSION['csrf']);
    session_regenerate_id(true);
}
