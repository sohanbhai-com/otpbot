<?php
// ================= SOHAN SMM BOT (single file) =================
error_reporting(0);
date_default_timezone_set('Asia/Dhaka');

define('BOT_TOKEN', '9038951022:AAHrWzPV8tWdyWwBplUPdmYxpulFVe6IZRA');
define('TG_API', 'https://api.telegram.org/bot' . BOT_TOKEN . '/');
define('DB_FILE', __DIR__ . '/sohan_data.sqlite');
define('SECRET', substr(hash('sha256', BOT_TOKEN), 0, 32));

// ---------- Webhook setup: open sohan.php?setup=1 once ----------
if (isset($_GET['setup'])) {
    $scheme = 'https';
    $url = $scheme . '://' . $_SERVER['HTTP_HOST'] . $_SERVER['SCRIPT_NAME'];
    $r = tg('setWebhook', ['url' => $url, 'secret_token' => SECRET, 'drop_pending_updates' => true, 'allowed_updates' => ['message', 'callback_query']]);
    header('Content-Type: text/plain; charset=utf-8');
    echo "Webhook URL: $url\n" . json_encode($r, JSON_UNESCAPED_UNICODE);
    exit;
}

// ---------- Helpers ----------
function tg($method, $p = []) {
    foreach ($p as $k => $v) {
        if (is_array($v)) $p[$k] = json_encode($v, JSON_UNESCAPED_UNICODE);
    }
    $ch = curl_init(TG_API . $method);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => 1, CURLOPT_POST => 1, CURLOPT_POSTFIELDS => $p, CURLOPT_TIMEOUT => 30, CURLOPT_SSL_VERIFYPEER => 0]);
    $res = curl_exec($ch);
    curl_close($ch);
    return json_decode($res, true);
}
function httpGet($url) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => 1, CURLOPT_TIMEOUT => 40, CURLOPT_SSL_VERIFYPEER => 0, CURLOPT_FOLLOWLOCATION => 1, CURLOPT_USERAGENT => 'Mozilla/5.0']);
    $res = curl_exec($ch);
    curl_close($ch);
    return json_decode($res, true);
}
function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function money($v) { return rtrim(rtrim(sprintf('%.4F', (float)$v), '0'), '.'); }
function inl($rows) { return ['inline_keyboard' => $rows]; }
function btn($t, $cb) { return ['text' => $t, 'callback_data' => $cb]; }
function send($chat, $text, $kb = null) {
    $p = ['chat_id' => $chat, 'text' => $text, 'parse_mode' => 'HTML', 'disable_web_page_preview' => true];
    if ($kb) $p['reply_markup'] = $kb;
    return tg('sendMessage', $p);
}
function editT($chat, $mid, $text, $kb = null) {
    $p = ['chat_id' => $chat, 'message_id' => $mid, 'text' => $text, 'parse_mode' => 'HTML', 'disable_web_page_preview' => true];
    if ($kb) $p['reply_markup'] = $kb;
    return tg('editMessageText', $p);
}

// ---------- Database ----------
$db = new PDO('sqlite:' . DB_FILE);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->exec('PRAGMA busy_timeout=8000');
$db->exec("CREATE TABLE IF NOT EXISTS settings(k TEXT PRIMARY KEY, v TEXT)");
$db->exec("CREATE TABLE IF NOT EXISTS users(id INTEGER PRIMARY KEY, name TEXT, balance REAL DEFAULT 0, referrer INTEGER DEFAULT 0, ref_count INTEGER DEFAULT 0, state TEXT DEFAULT '', sdata TEXT DEFAULT '', joined TEXT)");
$db->exec("CREATE TABLE IF NOT EXISTS channels(id INTEGER PRIMARY KEY AUTOINCREMENT, chat_id TEXT, link TEXT)");
$db->exec("CREATE TABLE IF NOT EXISTS services(id INTEGER PRIMARY KEY AUTOINCREMENT, service_id TEXT, name TEXT, min INTEGER, max INTEGER, a REAL, b REAL)");
$db->exec("CREATE TABLE IF NOT EXISTS methods(id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, number TEXT)");
$db->exec("CREATE TABLE IF NOT EXISTS orders(id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, order_id TEXT, service TEXT, link TEXT, qty INTEGER, cost REAL, created TEXT)");
$db->exec("CREATE TABLE IF NOT EXISTS deposits(id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, amount REAL, method TEXT, number TEXT, trx TEXT, status TEXT DEFAULT 'pending', created TEXT)");

if (!file_exists(__DIR__ . '/.htaccess')) {
    @file_put_contents(__DIR__ . '/.htaccess', "<FilesMatch \"\\.sqlite$\">\nRequire all denied\n</FilesMatch>\n");
}

function Q($sql, $a = []) { global $db; $s = $db->prepare($sql); $s->execute($a); return $s; }
function R1($sql, $a = []) { return Q($sql, $a)->fetch(PDO::FETCH_ASSOC); }
function RA($sql, $a = []) { return Q($sql, $a)->fetchAll(PDO::FETCH_ASSOC); }
function S($k, $d = '') { $r = Q('SELECT v FROM settings WHERE k=?', [$k])->fetchColumn(); return $r === false ? $d : $r; }
function SS($k, $v) { Q('INSERT OR REPLACE INTO settings(k,v) VALUES(?,?)', [$k, (string)$v]); }
function isAdmin($uid) { return (string)S('admin_id') !== '' && (string)S('admin_id') === (string)$uid; }
function setState($uid, $st = '', $data = []) { Q('UPDATE users SET state=?, sdata=? WHERE id=?', [$st, json_encode($data, JSON_UNESCAPED_UNICODE), $uid]); }
function getUser($uid) { return R1('SELECT * FROM users WHERE id=?', [$uid]); }

function botUsername() {
    $u = S('bot_username');
    if (!$u) {
        $r = tg('getMe');
        $u = $r['result']['username'] ?? '';
        SS('bot_username', $u);
        SS('bot_id', $r['result']['id'] ?? 0);
    }
    return $u;
}
function botId() { botUsername(); return S('bot_id'); }

function smm($action, $extra = []) {
    $url = trim(S('api_url'));
    if ($url === '') return null;
    $q = http_build_query(array_merge(['key' => S('api_key'), 'action' => $action], $extra));
    return httpGet($url . (strpos($url, '?') !== false ? '&' : '?') . $q);
}

// ---------- Menus ----------
const M_ACC = '👤 My Account';
const M_SRV = '🛒 Services';
const M_TRK = 'Track Order🔎';
const M_REF = '🔗 Referral';
const M_DEP = '💰 Deposit';
const M_SUP = '☎️ Support';
function menuKb() {
    return ['keyboard' => [[['text' => M_ACC], ['text' => M_SRV]], [['text' => M_TRK], ['text' => M_REF]], [['text' => M_DEP], ['text' => M_SUP]]], 'resize_keyboard' => true];
}
function isMenu($t) { return in_array($t, [M_ACC, M_SRV, M_TRK, M_REF, M_DEP, M_SUP], true); }

function adminPanelKb() {
    return inl([
        [btn('🔑 API Settings', 'a_key'), btn('🌐 API URL', 'a_url')],
        [btn('📢 Add Channel', 'a_addch'), btn('🗑 Delete Channel', 'a_delch')],
        [btn('🛒 Add Service', 'a_addsvc'), btn('❌ Delete Service', 'a_delsvc')],
        [btn('🎁 Ref Bonus', 'a_ref'), btn('🎉 Welcome Bonus', 'a_wel')],
        [btn('☎️ Set Support', 'a_sup'), btn('📢 Order Channel', 'a_ordch')],
        [btn('💳 Deposit Management', 'a_dep'), btn('👥 Manage User', 'a_user')],
        [btn('📊 See All Info', 'a_info')],
    ]);
}

// ---------- Users ----------
function ensureUser($uid, $name, $ref = 0) {
    $u = getUser($uid);
    if ($u) {
        if ($name !== '' && $u['name'] !== $name) Q('UPDATE users SET name=? WHERE id=?', [$name, $uid]);
        return false;
    }
    $welcome = (float)S('welcome_bonus', 0);
    $referrer = 0;
    if ($ref && $ref != $uid && getUser($ref)) $referrer = $ref;
    Q('INSERT INTO users(id,name,balance,referrer,joined) VALUES(?,?,?,?,?)', [$uid, $name, $welcome, $referrer, date('Y-m-d H:i:s')]);
    if ($referrer) {
        $bonus = (float)S('ref_bonus', 5);
        Q('UPDATE users SET balance=balance+?, ref_count=ref_count+1 WHERE id=?', [$bonus, $referrer]);
        send($referrer, "🎉 আপনার রেফারে একজন নতুন ইউজার জয়েন করেছে!\n🎁 আপনি <b>" . money($bonus) . " BDT</b> বোনাস পেয়েছেন।");
    }
    return true;
}

function missingChannels($uid) {
    $out = [];
    foreach (RA('SELECT * FROM channels') as $c) {
        $r = tg('getChatMember', ['chat_id' => $c['chat_id'], 'user_id' => $uid]);
        if (!empty($r['ok']) && in_array($r['result']['status'], ['left', 'kicked'])) $out[] = $c;
    }
    return $out;
}
function gate($uid, $chat) {
    if (isAdmin($uid)) return false;
    $miss = missingChannels($uid);
    if (!$miss) return false;
    $rows = [];
    $i = 1;
    foreach ($miss as $c) $rows[] = [['text' => '📢 Join Channel ' . $i++, 'url' => $c['link']]];
    $rows[] = [btn('✅ Joined', 'chkjoin')];
    send($chat, "⚠️ বটটি ব্যবহার করতে হলে নিচের চ্যানেলগুলোতে জয়েন করতে হবে।\n\nজয়েন করার পর <b>✅ Joined</b> বাটনে ক্লিক করুন।", inl($rows));
    return true;
}

function resolveChannel($t) {
    $t = trim($t);
    if (preg_match('~(?:https?://)?t\.me/([A-Za-z0-9_]{4,})~i', $t, $m)) return '@' . $m[1];
    if (preg_match('/^@?[A-Za-z0-9_]{4,}$/', $t)) return '@' . ltrim($t, '@');
    if (preg_match('/^-100\d+$/', $t)) return $t;
    return null;
}
// returns [ok(bool), chat_id|error, link]
function verifyChannel($t) {
    $cid = resolveChannel($t);
    if (!$cid) return [false, "❌ সঠিক চ্যানেল ইউজারনেম বা লিংক দিন (যেমন @channel)।", ''];
    $c = tg('getChat', ['chat_id' => $cid]);
    if (empty($c['ok'])) return [false, "❌ চ্যানেলটি খুঁজে পাওয়া যায়নি।", ''];
    $m = tg('getChatMember', ['chat_id' => $c['result']['id'], 'user_id' => botId()]);
    if (empty($m['ok']) || !in_array($m['result']['status'], ['administrator', 'creator'])) {
        return [false, "❌ বট ওই চ্যানেলের অ্যাডমিন নয়। আগে বটকে চ্যানেলের অ্যাডমিন বানান, তারপর আবার চেষ্টা করুন।", ''];
    }
    $link = '';
    if (!empty($c['result']['username'])) $link = 'https://t.me/' . $c['result']['username'];
    elseif (!empty($c['result']['invite_link'])) $link = $c['result']['invite_link'];
    else {
        $l = tg('exportChatInviteLink', ['chat_id' => $c['result']['id']]);
        $link = $l['result'] ?? '';
    }
    return [true, (string)$c['result']['id'], $link];
}

// ---------- Main entry ----------
$hdr = $_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? '';
if (!hash_equals(SECRET, $hdr)) { http_response_code(403); echo 'Forbidden. Open sohan.php?setup=1 to set webhook.'; exit; }
$update = json_decode(file_get_contents('php://input'), true);
if (!$update) exit;
http_response_code(200);
try {
    if (isset($update['message'])) onMessage($update['message']);
    elseif (isset($update['callback_query'])) onCallback($update['callback_query']);
} catch (Throwable $ex) { /* ignore */ }
exit;

// ================= MESSAGE HANDLER =================
function onMessage($m) {
    if (($m['chat']['type'] ?? '') !== 'private') return;
    $uid = $m['from']['id'];
    $chat = $m['chat']['id'];
    $name = trim(($m['from']['first_name'] ?? '') . ' ' . ($m['from']['last_name'] ?? ''));
    $text = trim($m['text'] ?? '');
    if ($text === '') return;

    // /start
    if (preg_match('~^/start(?:@\w+)?(?:\s+(.*))?$~u', $text, $mm)) {
        $ref = 0;
        if (!empty($mm[1]) && preg_match('/^ref_(\d+)$/', trim($mm[1]), $r)) $ref = (int)$r[1];
        if (S('admin_id') === '') SS('admin_id', $uid);
        $new = ensureUser($uid, $name, $ref);
        setState($uid);
        $bonus = (float)S('welcome_bonus', 0);
        $msg = "স্বাগতম!";
        if ($new && $bonus > 0) $msg .= "\n🎁 আপনি " . money($bonus) . " পয়েন্ট ওয়েলকাম বোনাস পেয়েছেন!";
        send($chat, $msg, menuKb());
        gate($uid, $chat);
        return;
    }

    ensureUser($uid, $name);
    if (gate($uid, $chat)) return;

    if ($text === '/admin') {
        if (!isAdmin($uid)) return;
        setState($uid);
        send($chat, "🛠 <b>এডমিন প্যানেল</b>", adminPanelKb());
        return;
    }

    if (isMenu($text)) { setState($uid); onMenu($uid, $chat, $name, $text); return; }

    $u = getUser($uid);
    if ($u['state'] !== '') handleState($uid, $chat, $name, $text, $u['state'], json_decode($u['sdata'], true) ?: []);
}

function onMenu($uid, $chat, $name, $text) {
    $u = getUser($uid);
    switch ($text) {
        case M_ACC:
            send($chat, "🆔 User ID: <code>$uid</code>\n💰 Balance: " . money($u['balance']) . " BDT");
            break;
        case M_REF:
            $link = 'https://t.me/' . botUsername() . '?start=ref_' . $uid;
            $bonus = money(S('ref_bonus', 5));
            $t = "🔗 আপনার রেফার লিংক:\n<code>$link</code>\n\n👥 মোট রেফার করেছেন: " . (int)$u['ref_count'] . " জন\n🎁 প্রতিটি সফল রেফারে পাবেন: $bonus BDT\n\n(লিঙ্কটি কপি করতে উপরের লিঙ্কে ক্লিক করুন)";
            $share = 'https://t.me/share/url?url=' . urlencode($link) . '&text=' . urlencode('এই বটে জয়েন করুন!');
            send($chat, $t, inl([[['text' => '📤 Share Link', 'url' => $share]]]));
            break;
        case M_DEP:
            setState($uid, 'dep_amount');
            send($chat, "💰 <b>ডিপোজিট সেকশন</b>\n\n🔹 সর্বনিম্ন ডিপোজিট: " . money(S('min_deposit', 10)) . " BDT\n\nআপনি কত BDT ডিপোজিট করতে চান তা লিখে পাঠান (শুধুমাত্র সংখ্যা):");
            break;
        case M_SUP:
            $s = trim(S('support'));
            if ($s === '') { send($chat, "সাপোর্ট লিংক যুক্ত নাই।"); break; }
            if ($s[0] === '@') $s = 'https://t.me/' . substr($s, 1);
            elseif (!preg_match('~^https?://~i', $s)) $s = 'https://t.me/' . $s;
            send($chat, "আমাদের সাথে সরাসরি যোগাযোগ করুন👉" . e($s));
            break;
        case M_SRV:
            $list = RA('SELECT * FROM services ORDER BY id');
            if (!$list) { send($chat, "কোনো সার্ভিস উপলব্ধ নেই।"); break; }
            $rows = [];
            foreach ($list as $s) $rows[] = [btn($s['name'], 'svc:' . $s['id'])];
            $cap = "🛒 আমাদের সার্ভিসগুলো নিচে দেওয়া হলো। একটি বেছে নিন:";
            $img = __DIR__ . '/services.png';
            if (file_exists($img)) {
                tg('sendPhoto', ['chat_id' => $chat, 'photo' => new CURLFile($img), 'caption' => $cap, 'reply_markup' => inl($rows)]);
            } else send($chat, $cap, inl($rows));
            break;
        case M_TRK:
            $cnt = (int)Q('SELECT COUNT(*) FROM orders WHERE user_id=?', [$uid])->fetchColumn();
            if (!$cnt) { send($chat, "আপনার কোনো অর্ডার হিস্ট্রি নেই।"); break; }
            setState($uid, 'track');
            send($chat, "🔎 আপনার অর্ডার আইডি দিন:");
            break;
    }
}

// ================= STATE HANDLER =================
function handleState($uid, $chat, $name, $text, $st, $d) {
    // ----- user states -----
    if ($st === 'dep_amount') {
        if (!preg_match('/^\d+(\.\d+)?$/', $text)) { send($chat, "❌ শুধুমাত্র সংখ্যা লিখুন।"); return; }
        $amt = (float)$text;
        $min = (float)S('min_deposit', 10);
        if ($amt < $min) { send($chat, "❌ সর্বনিম্ন " . money($min) . " BDT ডিপোজিট করতে হবে।"); return; }
        $ms = RA('SELECT * FROM methods ORDER BY id');
        if (!$ms) { send($chat, "❌ বর্তমানে কোনো পেমেন্ট মেথড চালু নেই।"); setState($uid); return; }
        $rows = [];
        foreach ($ms as $x) $rows[] = [btn($x['name'], 'dpm:' . $x['id'])];
        setState($uid, 'dep_pick', ['amount' => $amt]);
        send($chat, "💸 মোট খরচ: " . money($amt) . " BDT\n\nনিচের যেকোনো একটি Payment Method নির্বাচন করুন:", inl($rows));
        return;
    }
    if ($st === 'dep_trx') {
        $mt = R1('SELECT * FROM methods WHERE id=?', [$d['mid'] ?? 0]);
        $mname = $mt ? $mt['name'] : ($d['mname'] ?? '');
        $mnum = $mt ? $mt['number'] : ($d['mnum'] ?? '');
        Q('INSERT INTO deposits(user_id,amount,method,number,trx,created) VALUES(?,?,?,?,?,?)', [$uid, $d['amount'], $mname, $mnum, $text, date('Y-m-d H:i:s')]);
        $did = $GLOBALS['db']->lastInsertId();
        setState($uid);
        send($chat, "✅ আপনার অনুরোধটি admin দেখে আপনার Wallet এ টাকা দেওয়া হবে।");
        $adm = S('admin_id');
        send($adm, "🔔 <b>New Deposit Request</b>\n\n👤 User Id: <code>$uid</code>\n📛 Name: " . e($name) . "\n💳 Method: " . e($mname) . " (" . e($mnum) . ")\n💸 Cost: " . money($d['amount']) . " টাকা\n🔢 TRX ID: <code>" . e($text) . "</code>",
            inl([[btn('✅Approval', 'dap:' . $did), btn('❌Reject', 'drj:' . $did)]]));
        return;
    }
    if ($st === 'ord_link') {
        $d['link'] = $text;
        setState($uid, 'ord_qty', $d);
        send($chat, "কত পরিমাণ (Quantity) লাগবে লিখুন:");
        return;
    }
    if ($st === 'ord_qty') {
        $s = R1('SELECT * FROM services WHERE id=?', [$d['sid']]);
        if (!$s) { setState($uid); send($chat, "❌ সার্ভিসটি আর পাওয়া যায় না।"); return; }
        if (!preg_match('/^\d+$/', $text)) { send($chat, "❌ শুধুমাত্র সংখ্যা লিখুন।"); return; }
        $qty = (int)$text;
        if ($qty < $s['min'] || $qty > $s['max']) { send($chat, "❌ পরিমাণ অবশ্যই {$s['min']} থেকে {$s['max']} এর মধ্যে হতে হবে।"); return; }
        $cost = round($qty * $s['a'] / $s['b'], 4);
        if (trim(S('api_url')) === '') { setState($uid); send($chat, "❌ বর্তমানে অর্ডার নেওয়া সম্ভব নয়। পরে চেষ্টা করুন।"); return; }
        $upd = Q('UPDATE users SET balance=balance-? WHERE id=? AND balance>=?', [$cost, $uid, $cost]);
        if ($upd->rowCount() < 1) {
            $u = getUser($uid);
            send($chat, "❌ আপনার ব্যালেন্স যথেষ্ট নয়।\n💸 প্রয়োজন: " . money($cost) . " BDT\n💰 আপনার ব্যালেন্স: " . money($u['balance']) . " BDT");
            setState($uid);
            return;
        }
        $res = smm('add', ['service' => $s['service_id'], 'link' => $d['link'], 'quantity' => $qty]);
        setState($uid);
        if (!is_array($res) || !isset($res['order'])) {
            Q('UPDATE users SET balance=balance+? WHERE id=?', [$cost, $uid]);
            $err = is_array($res) && isset($res['error']) ? $res['error'] : 'API থেকে সঠিক রেসপন্স পাওয়া যায়নি।';
            send($chat, "❌ অর্ডার করা যায়নি: " . e($err) . "\n💰 আপনার টাকা ফেরত দেওয়া হয়েছে।");
            return;
        }
        $oid = $res['order'];
        Q('INSERT INTO orders(user_id,order_id,service,link,qty,cost,created) VALUES(?,?,?,?,?,?,?)', [$uid, $oid, $s['name'], $d['link'], $qty, $cost, date('Y-m-d H:i:s')]);
        send($chat, "✅ <b>অর্ডার সফল হয়েছে!</b>\n\n🆔 Order ID: <code>" . e($oid) . "</code>\n🛒 সার্ভিস: " . e($s['name']) . "\n🔗 লিংক: " . e($d['link']) . "\n📦 পরিমাণ: $qty\n💸 খরচ: " . money($cost) . " BDT");
        $oc = S('order_channel');
        if ($oc !== '') send($oc, "🛒 <b>New Order</b>\n\n🆔 Order ID: <code>" . e($oid) . "</code>\n👤 User: <code>$uid</code> (" . e($name) . ")\n🛍 সার্ভিস: " . e($s['name']) . "\n🔗 লিংক: " . e($d['link']) . "\n📦 পরিমাণ: $qty\n💸 খরচ: " . money($cost) . " BDT");
        return;
    }
    if ($st === 'track') {
        $o = R1('SELECT * FROM orders WHERE order_id=? AND user_id=?', [$text, $uid]);
        if (!$o) { send($chat, "❌ এই অর্ডার আইডি আপনার অর্ডার হিস্ট্রিতে পাওয়া যায়নি। সঠিক অর্ডার আইডি দিন:"); return; }
        $res = smm('status', ['order' => $text]);
        setState($uid);
        if (!is_array($res)) { send($chat, "❌ API থেকে তথ্য পাওয়া যায়নি।"); return; }
        if (isset($res['error'])) { send($chat, "❌ " . e($res['error'])); return; }
        $t = "📦 <b>অর্ডার তথ্য</b>\n\n🆔 Order ID: <code>" . e($text) . "</code>\n🛒 সার্ভিস: " . e($o['service']) . "\n";
        foreach ($res as $k => $v) $t .= "▫️ " . e(ucwords(str_replace('_', ' ', $k))) . ": " . e(is_scalar($v) ? $v : json_encode($v)) . "\n";
        send($chat, $t);
        return;
    }

    // ----- admin states -----
    if (!isAdmin($uid)) { setState($uid); return; }

    switch ($st) {
        case 'a_key': SS('api_key', $text); setState($uid); send($chat, "✅ API Key আপডেট হয়েছে।"); return;
        case 'a_url': SS('api_url', $text); setState($uid); send($chat, "✅ API URL আপডেট হয়েছে।"); return;
        case 'a_addch':
            [$ok, $cid, $link] = verifyChannel($text);
            if (!$ok) { send($chat, $cid); return; }
            if (R1('SELECT id FROM channels WHERE chat_id=?', [$cid])) { setState($uid); send($chat, "⚠️ চ্যানেলটি আগেই যুক্ত আছে।"); return; }
            Q('INSERT INTO channels(chat_id,link) VALUES(?,?)', [$cid, $link]);
            setState($uid);
            send($chat, "✅ চ্যানেল সফলভাবে যুক্ত হয়েছে।");
            return;
        case 'a_ref':
            if (!preg_match('/^\d+(\.\d+)?$/', $text)) { send($chat, "❌ শুধুমাত্র সংখ্যা দিন।"); return; }
            SS('ref_bonus', $text); setState($uid); send($chat, "✅ রেফারাল বোনাস আপডেট হয়েছে।"); return;
        case 'a_wel':
            if (!preg_match('/^\d+(\.\d+)?$/', $text)) { send($chat, "❌ শুধুমাত্র সংখ্যা দিন।"); return; }
            SS('welcome_bonus', $text); setState($uid); send($chat, "✅ ওয়েলকাম বোনাস আপডেট হয়েছে।"); return;
        case 'a_sup': SS('support', $text); setState($uid); send($chat, "✅ সাপোর্ট লিঙ্ক সেভ হয়েছে।"); return;
        case 'a_ordch':
            [$ok, $cid, $link] = verifyChannel($text);
            if (!$ok) { send($chat, $cid); return; }
            SS('order_channel', $cid); setState($uid); send($chat, "✅ অর্ডার চ্যানেল সেট হয়েছে।"); return;
        case 'a_mind':
            if (!preg_match('/^\d+(\.\d+)?$/', $text)) { send($chat, "❌ শুধুমাত্র সংখ্যা দিন।"); return; }
            SS('min_deposit', $text); setState($uid); send($chat, "✅ সর্বনিম্ন ডিপোজিট আপডেট হয়েছে।"); return;
        case 'a_mname':
            setState($uid, 'a_mnum', ['name' => $text]);
            send($chat, "এবার " . e($text) . " এর জন্য পেমেন্ট নম্বরটি দিন:");
            return;
        case 'a_mnum':
            Q('INSERT INTO methods(name,number) VALUES(?,?)', [$d['name'], $text]);
            setState($uid);
            send($chat, "✅ পেমেন্ট মেথড সফলভাবে যুক্ত হয়েছে।");
            return;
        case 'a_user':
            if (!preg_match('/^\d+$/', $text) || !($x = getUser((int)$text))) { send($chat, "❌ ইউজার খুঁজে পাওয়া যায়নি। সঠিক User ID দিন:"); return; }
            setState($uid);
            send($chat, "👤 নাম: " . e($x['name']) . "\n🆔 User ID: <code>{$x['id']}</code>\n💰 Balance: " . money($x['balance']) . " BDT",
                inl([[btn('➕ Add Balance', 'mu_add:' . $x['id']), btn('➖ Remove Balance', 'mu_sub:' . $x['id'])]]));
            return;
        case 'a_uamt':
            if (!preg_match('/^\d+(\.\d+)?$/', $text)) { send($chat, "❌ শুধুমাত্র সংখ্যা দিন।"); return; }
            $amt = (float)$text;
            if ($d['op'] === 'add') {
                Q('UPDATE users SET balance=balance+? WHERE id=?', [$amt, $d['uid']]);
                send($d['uid'], "💰 আপনার ব্যালেন্সে " . money($amt) . " BDT যুক্ত করা হয়েছে।");
            } else {
                Q('UPDATE users SET balance=MAX(0,balance-?) WHERE id=?', [$amt, $d['uid']]);
                send($d['uid'], "💰 আপনার ব্যালেন্স থেকে " . money($amt) . " BDT কেটে নেওয়া হয়েছে।");
            }
            $x = getUser($d['uid']);
            setState($uid);
            send($chat, "✅ ব্যালেন্স আপডেট হয়েছে। বর্তমান ব্যালেন্স: " . money($x['balance']) . " BDT");
            return;

        // manual service
        case 'ms_name': setState($uid, 'ms_id', ['name' => $text]); send($chat, "সার্ভিস আইডি দিন:"); return;
        case 'ms_id': $d['sid'] = $text; setState($uid, 'ms_min', $d); send($chat, "মিনিমাম অর্ডার সংখ্যা দিন:"); return;
        case 'ms_min':
            if (!preg_match('/^\d+$/', $text)) { send($chat, "❌ শুধুমাত্র সংখ্যা দিন।"); return; }
            $d['min'] = (int)$text; setState($uid, 'ms_max', $d); send($chat, "ম্যাক্সিমাম অর্ডার সংখ্যা দিন:"); return;
        case 'ms_max':
            if (!preg_match('/^\d+$/', $text) || (int)$text < $d['min']) { send($chat, "❌ সঠিক সংখ্যা দিন (মিনিমামের চেয়ে কম হবে না)।"); return; }
            $d['max'] = (int)$text; setState($uid, 'ms_ratio', $d); send($chat, "Balance Adjust দিন (যেমন: 5|1):"); return;
        case 'ms_ratio':
            if (!preg_match('/^(\d+(?:\.\d+)?)\s*\|\s*(\d+(?:\.\d+)?)$/', $text, $r) || $r[1] <= 0 || $r[2] <= 0) { send($chat, "❌ সঠিক ফরম্যাটে দিন (যেমন: 5|1):"); return; }
            Q('INSERT INTO services(service_id,name,min,max,a,b) VALUES(?,?,?,?,?,?)', [$d['sid'], $d['name'], $d['min'], $d['max'], $r[1], $r[2]]);
            setState($uid);
            send($chat, "✅ সার্ভিস সফলভাবে যুক্ত হয়েছে।");
            return;

        // automatic service
        case 'as_ratio':
            if (!preg_match('/^(\d+(?:\.\d+)?)\s*\|\s*(\d+(?:\.\d+)?)$/', $text, $r) || $r[1] <= 0 || $r[2] <= 0) { send($chat, "❌ সঠিক ফরম্যাটে দিন (যেমন: 10|1):"); return; }
            $d['a'] = (float)$r[1]; $d['b'] = (float)$r[2];
            setState($uid, 'as_min', $d);
            send($chat, "👉 ইউজারদের জন্য মিনিমাম অর্ডার সংখ্যা দিন (প্রোভাইডার মিনিমাম: " . e($d['pmin']) . "):");
            return;
        case 'as_min':
            if (!preg_match('/^\d+$/', $text)) { send($chat, "❌ শুধুমাত্র সংখ্যা দিন।"); return; }
            $d['min'] = (int)$text;
            setState($uid, 'as_max', $d);
            send($chat, "👉 ইউজারদের জন্য ম্যাক্সিমাম অর্ডার সংখ্যা দিন (প্রোভাইডার ম্যাক্সিমাম: " . e($d['pmax']) . "):");
            return;
        case 'as_max':
            if (!preg_match('/^\d+$/', $text) || (int)$text < $d['min']) { send($chat, "❌ সঠিক সংখ্যা দিন (মিনিমামের চেয়ে কম হবে না)।"); return; }
            Q('INSERT INTO services(service_id,name,min,max,a,b) VALUES(?,?,?,?,?,?)', [$d['sid'], $d['name'], $d['min'], (int)$text, $d['a'], $d['b']]);
            setState($uid);
            send($chat, "✅ <b>অভিনন্দন!</b>\n\nসার্ভিস (" . e($d['sid']) . ") সফলভাবে বটে যুক্ত হয়েছে!\nইউজাররা এখন এটি অর্ডার করতে পারবে।");
            return;
    }
}

// ================= CALLBACK HANDLER =================
function pagedKb($items, $page, $navPrefix) {
    $per = 20;
    $pages = max(1, (int)ceil(count($items) / $per));
    $page = max(0, min($page, $pages - 1));
    $kb = [];
    foreach (array_slice($items, $page * $per, $per) as $it) $kb[] = [btn(mb_substr($it[0], 0, 60), $it[1])];
    $nav = [];
    if ($page > 0) $nav[] = btn('⬅️ Prev', $navPrefix . ':' . ($page - 1));
    if ($page < $pages - 1) $nav[] = btn('Next ➡️', $navPrefix . ':' . ($page + 1));
    if ($nav) $kb[] = $nav;
    return $kb;
}
function mainOf($cat) {
    $p = preg_split('/\s+/u', trim($cat));
    return ($p && $p[0] !== '') ? $p[0] : 'Other';
}
function svcCache() { return json_decode(S('svc_cache', '[]'), true) ?: []; }
function catLists($svcs) {
    $cats = array_values(array_unique(array_map(fn($s) => (string)($s['category'] ?? 'Other'), $svcs)));
    $mains = array_values(array_unique(array_map('mainOf', $cats)));
    return [$mains, $cats];
}

function onCallback($cb) {
    $uid = $cb['from']['id'];
    $chat = $cb['message']['chat']['id'];
    $mid = $cb['message']['message_id'];
    $name = trim(($cb['from']['first_name'] ?? '') . ' ' . ($cb['from']['last_name'] ?? ''));
    $data = $cb['data'] ?? '';
    $p = explode(':', $data);
    $k = $p[0];
    $ack = fn($t = '', $alert = false) => tg('answerCallbackQuery', ['callback_query_id' => $cb['id'], 'text' => $t, 'show_alert' => $alert]);

    ensureUser($uid, $name);

    $adminKeys = ['a_key', 'a_url', 'a_addch', 'a_delch', 'a_addsvc', 'a_delsvc', 'a_ref', 'a_wel', 'a_sup', 'a_ordch', 'a_dep', 'a_user', 'a_info', 'a_auto', 'a_manual',
        'amp', 'am', 'ac', 'asel', 'delch', 'dsv', 'dm_add', 'dm_del', 'dm_min', 'dmdel', 'mu_add', 'mu_sub', 'dap', 'drj'];
    if (in_array($k, $adminKeys, true) && !isAdmin($uid)) { $ack(); return; }

    if ($k === 'chkjoin') {
        if (missingChannels($uid)) { $ack("❌ আপনি এখনো সব চ্যানেলে জয়েন করেননি।", true); return; }
        $ack();
        tg('deleteMessage', ['chat_id' => $chat, 'message_id' => $mid]);
        send($chat, "✅ ধন্যবাদ! এখন বটটি ব্যবহার করতে পারবেন।", menuKb());
        return;
    }
    if (!isAdmin($uid) && missingChannels($uid)) { $ack(); gate($uid, $chat); return; }
    $ack();

    switch ($k) {
        // ---------- user ----------
        case 'dpm':
            $u = getUser($uid);
            $d = json_decode($u['sdata'], true) ?: [];
            if ($u['state'] !== 'dep_pick' || !isset($d['amount'])) return;
            $mt = R1('SELECT * FROM methods WHERE id=?', [(int)$p[1]]);
            if (!$mt) { send($chat, "❌ মেথডটি পাওয়া যায়নি।"); return; }
            setState($uid, 'dep_trx', ['amount' => $d['amount'], 'mid' => $mt['id'], 'mname' => $mt['name'], 'mnum' => $mt['number']]);
            send($chat, "১. প্রথমে " . e($mt['name']) . " Open করুন\n২. তারপর Send Money অপশন এ ক্লিক করুন\n৩. <code>" . e($mt['number']) . "</code> নম্বর কপি করুন এবং এই নম্বরে " . money($d['amount']) . " টাকা পাঠান।\n৪. পাঠানো শেষে আপনার Transaction Id নিচে দেন:");
            return;
        case 'svc':
            $s = R1('SELECT * FROM services WHERE id=?', [(int)$p[1]]);
            if (!$s) { send($chat, "❌ সার্ভিসটি পাওয়া যায়নি।"); return; }
            setState($uid, 'ord_link', ['sid' => $s['id']]);
            send($chat, "🛒 সার্ভিস: " . e($s['name']) . "\n📦 মিনিমাম: {$s['min']}\n📥ম্যাক্সিমাম: {$s['max']}\n\nলিংকটি দিন:");
            return;

        // ---------- deposit approve / reject ----------
        case 'dap':
        case 'drj':
            $id = (int)$p[1];
            $dep = R1('SELECT * FROM deposits WHERE id=?', [$id]);
            if (!$dep) return;
            $newSt = $k === 'dap' ? 'approved' : 'rejected';
            $upd = Q("UPDATE deposits SET status=? WHERE id=? AND status='pending'", [$newSt, $id]);
            tg('editMessageReplyMarkup', ['chat_id' => $chat, 'message_id' => $mid, 'reply_markup' => ['inline_keyboard' => []]]);
            if ($upd->rowCount() < 1) { send($chat, "⚠️ এই রিকোয়েস্টটি আগেই প্রসেস করা হয়েছে।"); return; }
            if ($k === 'dap') {
                Q('UPDATE users SET balance=balance+? WHERE id=?', [$dep['amount'], $dep['user_id']]);
                send($chat, "✅ ডিপোজিট Approve করা হয়েছে।");
                send($dep['user_id'], "✅ আপনার " . money($dep['amount']) . " BDT ডিপোজিট সফল হয়েছে!");
            } else {
                send($chat, "❌ ডিপোজিট Reject করা হয়েছে।");
                send($dep['user_id'], "❌ আপনার " . money($dep['amount']) . " BDT ডিপোজিটটি বাতিল করা হয়েছে।");
            }
            return;

        // ---------- admin panel ----------
        case 'a_key':
            setState($uid, 'a_key');
            send($chat, "🔑 বর্তমান API Key: <code>" . e(S('api_key') ?: 'সেট করা নেই') . "</code>\n\nনতুন API Key দিন:");
            return;
        case 'a_url':
            setState($uid, 'a_url');
            send($chat, "🌐 বর্তমান API URL: <code>" . e(S('api_url') ?: 'সেট করা নেই') . "</code>\n\nনতুন API URL দিন:");
            return;
        case 'a_addch':
            setState($uid, 'a_addch');
            send($chat, "📢 ফোর্স জয়েন চ্যানেলের ইউজারনেম বা লিংক দিন (বটকে আগে চ্যানেলের অ্যাডমিন বানাতে হবে):");
            return;
        case 'a_delch':
            $chs = RA('SELECT * FROM channels');
            if (!$chs) { send($chat, "কোনো চ্যানেল যুক্ত নেই।"); return; }
            $rows = [];
            foreach ($chs as $c) $rows[] = [btn('🗑 ' . $c['link'], 'delch:' . $c['id'])];
            send($chat, "নিচের কোনটি ডিলিট করতে চান?", inl($rows));
            return;
        case 'delch':
            Q('DELETE FROM channels WHERE id=?', [(int)$p[1]]);
            editT($chat, $mid, "✅ চ্যানেল ডিলিট করা হয়েছে।");
            return;
        case 'a_addsvc':
            send($chat, "🛒 সার্ভিস যুক্ত করার মাধ্যম নির্বাচন করুন:", inl([[btn('⚡Add Automatic', 'a_auto'), btn('✍️Add Manually', 'a_manual')]]));
            return;
        case 'a_manual':
            setState($uid, 'ms_name');
            send($chat, "সার্ভিস নাম দিন:");
            return;
        case 'a_auto':
            $res = smm('services');
            if (!is_array($res) || !isset($res[0]['service'])) { send($chat, "❌ API থেকে সার্ভিস লিস্ট পাওয়া যায়নি। API URL ও API Key ঠিক আছে কিনা দেখুন।"); return; }
            SS('svc_cache', json_encode($res, JSON_UNESCAPED_UNICODE));
            // fallthrough to main category listing
        case 'amp':
            $svcs = svcCache();
            [$mains] = catLists($svcs);
            $items = [];
            foreach ($mains as $i => $mn) $items[] = [$mn, 'am:' . $i . ':0'];
            $kb = pagedKb($items, (int)($p[1] ?? 0), 'amp');
            editT($chat, $mid, "🌐 মেইন ক্যাটাগরি বেছে নিন:\n\nনিচের যেকোনো একটি প্ল্যাটফর্ম নির্বাচন করুন:", inl($kb));
            return;
        case 'am':
            $svcs = svcCache();
            [$mains, $cats] = catLists($svcs);
            $mi = (int)$p[1];
            if (!isset($mains[$mi])) return;
            $items = [];
            foreach ($cats as $ci => $c) if (mainOf($c) === $mains[$mi]) $items[] = [$c, 'ac:' . $ci . ':0'];
            $kb = pagedKb(array_map(fn($x) => $x, $items), (int)($p[2] ?? 0), 'am:' . $mi);
            $kb[] = [btn('🔙 Back', 'amp:0')];
            editT($chat, $mid, "📂 [" . e($mains[$mi]) . "] এর সাব-ক্যাটাগরি তালিকা:\n\nএকটি ক্যাটাগরি বেছে নিন:", inl($kb));
            return;
        case 'ac':
            $svcs = svcCache();
            [$mains, $cats] = catLists($svcs);
            $ci = (int)$p[1];
            if (!isset($cats[$ci])) return;
            $items = [];
            foreach ($svcs as $s) if ((string)($s['category'] ?? 'Other') === $cats[$ci]) $items[] = [$s['service'] . ' - ' . $s['name'], 'asel:' . $s['service']];
            $kb = pagedKb($items, (int)($p[2] ?? 0), 'ac:' . $ci);
            $kb[] = [btn('🔙 Back', 'am:' . array_search(mainOf($cats[$ci]), $mains) . ':0')];
            editT($chat, $mid, "🛍 " . e($cats[$ci]) . "\n\nনিচ থেকে কাঙ্ক্ষিত সার্ভিসটি সিলেক্ট করুন:", inl($kb));
            return;
        case 'asel':
            $found = null;
            foreach (svcCache() as $s) if ((string)$s['service'] === $p[1]) { $found = $s; break; }
            if (!$found) { send($chat, "❌ সার্ভিস পাওয়া যায়নি।"); return; }
            setState($uid, 'as_ratio', ['sid' => (string)$found['service'], 'name' => $found['name'], 'pmin' => $found['min'], 'pmax' => $found['max']]);
            send($chat, "🛒 সার্ভিস সিলেক্ট করা হয়েছে:\n\n🆔 Service ID: <code>" . e($found['service']) . "</code>\n🏷 নাম: " . e($found['name']) . "\n💰 প্রোভাইডার রেট: " . e($found['rate']) . "\n📦 প্রোভাইডার মিনিমাম: " . e($found['min']) . "\n📥 প্রোভাইডার ম্যাক্সিমাম: " . e($found['max']) . "\n\n👉 এবার Balance Adjust / Ratio সেট করুন:\n(যেমন: 10|1 অর্থাৎ প্রতি 10 BDT তে ইউজার ১টি পাবে।):");
            return;
        case 'a_delsvc':
            $list = RA('SELECT * FROM services ORDER BY id');
            if (!$list) { send($chat, "কোনো সার্ভিস যুক্ত নেই।"); return; }
            $rows = [];
            foreach ($list as $s) $rows[] = [btn('🗑 ' . $s['name'], 'dsv:' . $s['id'])];
            send($chat, "নিচের কোনটি ডিলিট করতে চান?", inl($rows));
            return;
        case 'dsv':
            $s = R1('SELECT * FROM services WHERE id=?', [(int)$p[1]]);
            if (!$s) return;
            Q('DELETE FROM services WHERE id=?', [$s['id']]);
            editT($chat, $mid, "✅ সার্ভিস '" . e($s['name']) . "' ডিলিট করা হয়েছে।");
            return;
        case 'a_ref':
            setState($uid, 'a_ref');
            send($chat, "রেফার বোনাস কত হবে (সংখ্যায়)?");
            return;
        case 'a_wel':
            setState($uid, 'a_wel');
            send($chat, "ওয়েলকাম বোনাস কত হবে (সংখ্যায়)?");
            return;
        case 'a_sup':
            setState($uid, 'a_sup');
            send($chat, "সাপোর্ট ইউজারনেম বা লিংক দিন:");
            return;
        case 'a_ordch':
            setState($uid, 'a_ordch');
            send($chat, "চ্যানেলের লিংক দিন ⬇️⬇️");
            return;
        case 'a_dep':
            send($chat, "💳 <b>Deposit Management</b>", inl([[btn('➕ Add Method', 'dm_add'), btn('🗑 Delete Method', 'dm_del')], [btn('💰 Min Deposit', 'dm_min')]]));
            return;
        case 'dm_add':
            setState($uid, 'a_mname');
            send($chat, "পেমেন্ট মেথডের নাম দিন (Personal):");
            return;
        case 'dm_del':
            $ms = RA('SELECT * FROM methods');
            if (!$ms) { send($chat, "কোনো পেমেন্ট মেথড যুক্ত নেই।"); return; }
            $rows = [];
            foreach ($ms as $x) $rows[] = [btn('🗑 ' . $x['name'] . ' (' . $x['number'] . ')', 'dmdel:' . $x['id'])];
            send($chat, "কোন মেথড ডিলিট করতে চান?", inl($rows));
            return;
        case 'dmdel':
            Q('DELETE FROM methods WHERE id=?', [(int)$p[1]]);
            editT($chat, $mid, "✅ মেথড ডিলিট হয়েছে।");
            return;
        case 'dm_min':
            setState($uid, 'a_mind');
            send($chat, "বর্তমান সর্বনিম্ন ডিপোজিট: " . money(S('min_deposit', 10)) . " BDT\n\nনতুন সর্বনিম্ন ডিপোজিট কত হবে (সংখ্যায়)?");
            return;
        case 'a_user':
            setState($uid, 'a_user');
            send($chat, "👥 ইউজারের User ID দিন:");
            return;
        case 'mu_add':
        case 'mu_sub':
            setState($uid, 'a_uamt', ['uid' => (int)$p[1], 'op' => $k === 'mu_add' ? 'add' : 'sub']);
            send($chat, ($k === 'mu_add' ? "কত BDT যুক্ত করবেন" : "কত BDT কাটবেন") . " (সংখ্যায়)?");
            return;
        case 'a_info':
            $users = Q('SELECT COUNT(*) FROM users')->fetchColumn();
            $ords = Q('SELECT COUNT(*) FROM orders')->fetchColumn();
            $chs = Q('SELECT COUNT(*) FROM channels')->fetchColumn();
            $svs = Q('SELECT COUNT(*) FROM services')->fetchColumn();
            $b = smm('balance');
            $apib = (is_array($b) && isset($b['balance'])) ? e($b['balance'] . ' ' . ($b['currency'] ?? '')) : 'N/A';
            send($chat, "📊 <b>বট রিপোর্ট</b>\n\n👥 Total Users: $users\n🛒 Total Orders: $ords\n📢 Channels: $chs\n🛍 Services: $svs\n💰 API Bal: $apib");
            return;
    }
}
