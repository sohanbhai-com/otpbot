<?php
/**
 * _boot.php - প্রতিটি অ্যাডমিন পেজের সিকিউর বুটস্ট্র্যাপ
 *  - আলাদা ও হার্ডেন্ড সেশন (HttpOnly, SameSite=Strict, শুধু /admin পাথে)
 *  - ৩০ মিনিট নিষ্ক্রিয় থাকলে অটো লগআউট
 *  - সব POST ও ডেঞ্জারাস GET লিংকে CSRF টোকেন বাধ্যতামূলক
 *  - সিকিউরিটি হেডার (Clickjacking / Sniffing ব্লক)
 *  - লগইন ব্রুট-ফোর্স লক
 */
if (!defined('ADMIN_BOOT')) {
    define('ADMIN_BOOT', 1);

    require_once __DIR__ . '/telegram.php';

    app_security_headers(true);
    ini_set('display_errors', '0');
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    $__path = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/admin/x.php')), '/');
    if ($__path === '') $__path = '/';
    if (PHP_VERSION_ID >= 70300) {
        session_set_cookie_params([
            'lifetime' => 0, 'path' => $__path, 'secure' => app_is_https(),
            'httponly' => true, 'samesite' => 'Strict',
        ]);
    }
    session_name('SMMADMINSID');
    session_start();

    // নিষ্ক্রিয়তা / ব্রাউজার বদল হলে সেশন বাতিল
    if (!empty($_SESSION['admin_logged_in'])) {
        $__ua = hash('sha256', $_SERVER['HTTP_USER_AGENT'] ?? '');
        if (time() - (int)($_SESSION['admin_last'] ?? 0) > 1800 || !hash_equals((string)($_SESSION['admin_ua'] ?? ''), $__ua)) {
            $_SESSION = [];
            session_regenerate_id(true);
        } else {
            $_SESSION['admin_last'] = time();
        }
    }

    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));

    // CSRF যাচাই
    $__need = (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST');
    if (!$__need) {
        foreach (['approve_id', 'reject_id', 'delete_id', 'del_code', 'del_mile', 'toggle_id', 'action'] as $__k) {
            if (isset($_GET[$__k])) { $__need = true; break; }
        }
    }
    if ($__need) {
        $__sent = $_POST['csrf'] ?? ($_GET['csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
        if (!is_string($__sent) || !hash_equals($_SESSION['csrf'], $__sent)) {
            http_response_code(403);
            exit('Security check failed (CSRF). পেজ রিফ্রেশ করে আবার চেষ্টা করুন।');
        }
    }

    // সব ফর্মে ও ডেঞ্জারাস লিংকে অটো টোকেন বসানো
    $__tok = htmlspecialchars($_SESSION['csrf'], ENT_QUOTES);
    ob_start(function ($html) use ($__tok) {
        $html = preg_replace('/(<form\b[^>]*\bmethod\s*=\s*["\']?post["\']?[^>]*>)/i',
            '$1<input type="hidden" name="csrf" value="' . $__tok . '">', $html);
        $html = preg_replace('/href="(\?(?:approve_id|reject_id|delete_id|del_code|del_mile|toggle_id|action)=[^"]*)"/',
            'href="$1&amp;csrf=' . $__tok . '"', $html);
        return $html;
    });
}

/** অ্যাডমিন লগইন করা আছে কিনা */
function admin_is_logged_in()
{
    return !empty($_SESSION['admin_logged_in']);
}

/** লগইন সফল হলে সেশন সেট (সেশন ফিক্সেশন ঠেকাতে ID বদল) */
function admin_login_success()
{
    session_regenerate_id(true);
    $_SESSION['admin_logged_in'] = true;
    $_SESSION['admin_last'] = time();
    $_SESSION['admin_ua'] = hash('sha256', $_SERVER['HTTP_USER_AGENT'] ?? '');
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

function admin_logout()
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 3600, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

/* ---------- লগইন ব্রুট-ফোর্স লক (৮ বার ভুল = ১৫ মিনিট লক) ---------- */
function admin_throttle_read()
{
    $f = DATA_DIR . '/login_throttle.json.php';
    $raw = is_file($f) ? (string)@file_get_contents($f) : '';
    $nl = strpos($raw, "\n");
    $d = $nl === false ? [] : json_decode(substr($raw, $nl + 1), true);
    return is_array($d) ? $d : [];
}

function admin_throttle_write($d)
{
    $now = time();
    foreach ($d as $k => $v) {
        if (($v['t'] ?? 0) < $now - 3600) unset($d[$k]);
    }
    @file_put_contents(DATA_DIR . '/login_throttle.json.php', FileDB::GUARD . json_encode($d), LOCK_EX);
}

function admin_throttle_key()
{
    return hash('sha256', $_SERVER['REMOTE_ADDR'] ?? 'x');
}

/** লক থাকলে বাকি সেকেন্ড, নাহলে 0 */
function admin_login_locked()
{
    $rec = admin_throttle_read()[admin_throttle_key()] ?? null;
    if ($rec && (int)$rec['n'] >= 8) {
        $left = 900 - (time() - (int)$rec['t']);
        if ($left > 0) return $left;
    }
    return 0;
}

function admin_login_failed()
{
    $d = admin_throttle_read();
    $k = admin_throttle_key();
    $rec = $d[$k] ?? ['n' => 0, 't' => 0];
    if (time() - (int)$rec['t'] > 900) $rec['n'] = 0;
    $rec['n'] = (int)$rec['n'] + 1;
    $rec['t'] = time();
    $d[$k] = $rec;
    admin_throttle_write($d);
    usleep(400000);
}

function admin_login_cleared()
{
    $d = admin_throttle_read();
    unset($d[admin_throttle_key()]);
    admin_throttle_write($d);
}

/** Webhook URL (secret token সহ সেট করার জন্য) */
function admin_webhook_url()
{
    return 'https://' . $_SERVER['HTTP_HOST'] . rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/') . '/bot.php';
}

/** টোকেনের মাস্ক (পুরোটা কখনো HTML-এ দেখানো হয় না) */
function mask_secret($s)
{
    $s = (string)$s;
    if ($s === '') return '';
    return str_repeat('•', 10) . substr($s, -4);
}
