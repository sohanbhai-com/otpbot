<?php
/**
 * telegram.php - Telegram API, Force Join ও Mini App যাচাইয়ের কমন ফাংশন
 * Developed by Team Sohan
 */

/** Telegram Bot API কল। সবসময় ['ok' => bool, ...] রিটার্ন করে। */
function tg_api($token, $method, $data = [])
{
    $token = trim((string)$token);
    if ($token === '') return ['ok' => false, 'description' => 'Bot token সেট করা নেই'];

    if (!function_exists('curl_init')) return ['ok' => false, 'description' => 'সার্ভারে PHP cURL চালু নেই'];

    $ca = '';
    foreach ([ini_get('curl.cainfo'), '/etc/ssl/certs/ca-certificates.crt', '/etc/pki/tls/certs/ca-bundle.crt',
              '/etc/ssl/cert.pem', '/etc/pki/ca-trust/extracted/pem/tls-ca-bundle.pem'] as $cand) {
        if ($cand && @is_readable($cand)) { $ca = $cand; break; }
    }
    $ch = curl_init("https://api.telegram.org/bot{$token}/{$method}");
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 8);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);   // টোকেন কখনো যাচাইহীন TLS-এ যাবে না
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
    if ($ca !== '') curl_setopt($ch, CURLOPT_CAINFO, $ca);
    // হোস্টিং-এ IPv6 DNS ভাঙা থাকলে "Could not resolve host" আসে, তাই IPv4 জোর করা + DNS ব্যর্থ হলে ২ বার আবার চেষ্টা
    if (defined('CURL_IPRESOLVE_V4')) curl_setopt($ch, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);
    $res = false; $errno = 0; $err = '';
    for ($try = 0; $try < 3; $try++) {
        $res = curl_exec($ch);
        $errno = curl_errno($ch);
        $err = curl_error($ch);
        if ($errno !== 6 && $errno !== 7) break;   // 6 = DNS resolve, 7 = connect
        usleep(400000);
    }
    curl_close($ch);
    if ($errno) return ['ok' => false, 'description' => 'cURL: ' . $err . ($errno === 60 ? ' (সার্ভারে CA সার্টিফিকেট নেই, হোস্টিং সাপোর্টকে জানান)' : '')];

    $json = json_decode((string)$res, true);
    return is_array($json) && isset($json['ok']) ? $json : ['ok' => false, 'description' => 'Telegram থেকে ভুল রেসপন্স'];
}

function app_is_https()
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ($_SERVER['SERVER_PORT'] ?? '') == 443
        || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
}

/** সিকিউরিটি হেডার */
function app_security_headers($admin = false)
{
    if (headers_sent()) return;
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header('X-Permitted-Cross-Domain-Policies: none');
    if ($admin) {
        header('X-Frame-Options: DENY');
        header("Content-Security-Policy: frame-ancestors 'none'");
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('Pragma: no-cache');
    }
    if (app_is_https()) header('Strict-Transport-Security: max-age=31536000');
}

/** Telegram Web-এর iframe-এও যাতে সেশন কাজ করে (CSRF-সুরক্ষিত) */
function app_session_start()
{
    if (session_status() === PHP_SESSION_ACTIVE) return;
    app_security_headers(false);
    // অন্য সাইট থেকে পাঠানো POST ব্লক (Fetch-Metadata + Origin/Referer)
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        $bad = false;
        $sfs = $_SERVER['HTTP_SEC_FETCH_SITE'] ?? '';
        if ($sfs !== '' && !in_array($sfs, ['same-origin', 'none'], true)) $bad = true;
        $src = $_SERVER['HTTP_ORIGIN'] ?? '';
        if ($src === '') $src = $_SERVER['HTTP_REFERER'] ?? '';
        if ($src !== '') {
            $from = parse_url($src, PHP_URL_HOST);
            $here = preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? '');
            if (strcasecmp((string)$from, $here) !== 0) $bad = true;
        }
        if ($bad) {
            http_response_code(403);
            exit('Forbidden');
        }
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    $secure = app_is_https();
    if (PHP_VERSION_ID >= 70300) {
        session_set_cookie_params(['path' => '/', 'secure' => $secure, 'httponly' => true, 'samesite' => $secure ? 'None' : 'Lax']);
    }
    session_name('SMMAPPSID');
    session_start();
}

/** Mini App-এর initData আসল কিনা যাচাই। সফল হলে ইউজার array, নাহলে null */
function tg_verify_init_data($init_data, $token, &$params = null)
{
    $GLOBALS['tg_verify_err'] = '';
    parse_str((string)$init_data, $f);
    if (trim((string)$token) === '') { $GLOBALS['tg_verify_err'] = 'bot_token_empty'; return null; }
    if (empty($f['hash']) || empty($f['user']) || empty($f['auth_date'])) { $GLOBALS['tg_verify_err'] = 'initdata_missing'; return null; }
    $hash = (string)$f['hash'];
    unset($f['hash']);
    ksort($f);
    $pairs = [];
    foreach ($f as $k => $v) $pairs[] = $k . '=' . $v;
    $secret = hash_hmac('sha256', trim($token), 'WebAppData', true);
    if (!hash_equals(hash_hmac('sha256', implode("\n", $pairs), $secret), $hash)) { $GLOBALS['tg_verify_err'] = 'token_mismatch'; return null; }
    if (time() - (int)$f['auth_date'] > 86400) { $GLOBALS['tg_verify_err'] = 'expired'; return null; }
    $user = json_decode($f['user'], true);
    $params = $f;   // যাচাইকৃত বাকি ফিল্ড (যেমন start_param)
    return (is_array($user) && !empty($user['id'])) ? $user : null;
}

/** "@name", "name", "t.me/name" বা "-100..." -> Telegram chat id */
function tg_normalize_channel($input)
{
    $s = trim((string)$input);
    if (preg_match('/^-\d{5,}$/', $s)) return $s;
    $s = preg_replace('~^(https?://)?(www\.)?(t\.me|telegram\.me)/~i', '', $s);
    $s = rtrim(ltrim($s, '@'), '/');
    return preg_match('/^[A-Za-z][A-Za-z0-9_]{3,}$/', $s) ? '@' . $s : '';
}

function tg_get_channels($pdo)
{
    $list = $pdo->query("SELECT * FROM channels WHERE status = 1 ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
    $token = null;
    foreach ($list as $i => $c) {
        if (preg_match('~^https://t\.me/~i', $c['link'])) continue;
        // লিংক ফাঁকা থাকলে বাটন ভেঙে যায়, তাই নতুন লিংক তৈরি করা হয়
        if ($token === null) $token = $pdo->query("SELECT bot_token FROM settings WHERE id = 1")->fetchColumn();
        $link = $c['chat_id'][0] === '@' ? 'https://t.me/' . substr($c['chat_id'], 1) : '';
        if ($link === '') {
            $r = tg_api($token, 'createChatInviteLink', ['chat_id' => $c['chat_id']]);
            $link = $r['result']['invite_link'] ?? '';
        }
        if ($link !== '') {
            $pdo->prepare("UPDATE channels SET link = ? WHERE id = ?")->execute([$link, $c['id']]);
            $list[$i]['link'] = $link;
        }
    }
    return $list;
}

/** Webhook-এর গোপন কী (টোকেন থেকে তৈরি, আলাদা করে সেভ করতে হয় না) */
function tg_webhook_secret($token)
{
    return hash_hmac('sha256', 'smm-webhook-secret-v1', trim((string)$token));
}

function tg_set_webhook($token, $url)
{
    // secret_token দিলে শুধু Telegram-ই bot.php-তে আপডেট পাঠাতে পারে, অন্য কেউ নকল রিকোয়েস্ট পাঠাতে পারে না
    return tg_api($token, 'setWebhook', ['url' => $url,
        'secret_token' => tg_webhook_secret($token),
        'allowed_updates' => json_encode(['message', 'callback_query', 'channel_post', 'my_chat_member'])]);
}

/** Bot Username সবসময় Bot Token থেকে (getMe) নেওয়া হয়, হাতে লিখতে হয় না */
function tg_bot_username($pdo, $force = false)
{
    $row = $pdo->query("SELECT bot_token, bot_username FROM settings WHERE id = 1")->fetch(PDO::FETCH_ASSOC);
    if (!$row) return '';
    $name = trim((string)$row['bot_username']);
    if ($name !== '' && !$force) return $name;
    $me = tg_api($row['bot_token'], 'getMe');
    $name = $me['ok'] ? (string)($me['result']['username'] ?? '') : '';
    if ($name !== '') {
        $pdo->prepare("UPDATE settings SET bot_username = ? WHERE id = 1")->execute([$name]);
    }
    return $name;
}

/** ইউজার যে চ্যানেলগুলোতে এখনো জয়েন করেনি */
function tg_missing_channels($pdo, $token, $user_id)
{
    $missing = [];
    foreach (tg_get_channels($pdo) as $c) {
        $r = tg_api($token, 'getChatMember', ['chat_id' => $c['chat_id'], 'user_id' => $user_id]);
        $status = $r['result']['status'] ?? '';
        if (!$r['ok']) error_log('ForceJoin ' . $c['chat_id'] . ': ' . ($r['description'] ?? ''));
        $joined = in_array($status, ['creator', 'administrator', 'member'], true)
            || ($status === 'restricted' && !empty($r['result']['is_member']));
        if (!$joined) $missing[] = $c;
    }
    return $missing;
}

/** Mini App-এর প্রতিটি পেজে Force Join চেক */
function require_join($pdo, $user_id)
{
    $st = $pdo->prepare("SELECT id FROM users WHERE chat_id = ?");
    $st->execute([$user_id]);
    if (!$st->fetchColumn()) {
        unset($_SESSION['user_chat_id'], $_SESSION['join_key']);
        header('Location: index.php');
        exit;
    }
    $ajax = isset($_POST['join_check']);
    $channels = tg_get_channels($pdo);
    $missing = [];
    if ($channels) {
        // সফল চেক মাত্র ২০ সেকেন্ড মনে রাখা হয়
        $key = md5($user_id . json_encode(array_column($channels, 'chat_id')));
        $fresh = ($_SESSION['join_key'] ?? '') === $key && time() - ($_SESSION['join_time'] ?? 0) < 20;
        if (!$fresh || $ajax) {
            $token = $pdo->query("SELECT bot_token FROM settings WHERE id = 1")->fetchColumn();
            $missing = tg_missing_channels($pdo, $token, $user_id);
            $_SESSION['join_key'] = $missing ? '' : $key;
            $_SESSION['join_time'] = time();
        }
    }
    $ids = array_column($missing, 'chat_id');
    if ($ajax) {
        header('Content-Type: application/json');
        exit(json_encode(['missing' => $ids]));
    }
    if ($missing) {
        require_once __DIR__ . '/join_ui.php';
        render_join_page($channels, $ids);
        exit;
    }
}
