<?php
// store.php — Vercel-এর জন্য: ডেটা Upstash Redis (REST API) এ থাকে।
// Vercel এর ফাইলসিস্টেম read-only ও অস্থায়ী, তাই ফাইলে ডেটা রাখা যায় না।
// প্রতিটি টেবিল Redis এ একটি JSON ভ্যালু (shop:tbl:<name>), লেখার সময় লক নেওয়া হয়।

function env($k) {
    $v = getenv($k);
    if ($v !== false && $v !== '') return $v;
    return $_SERVER[$k] ?? ($_ENV[$k] ?? '');
}

// ---------- ফাইল স্টোরেজ (Redis ছাড়া) ----------
// সতর্কতা: Vercel এ শুধু /tmp এ লেখা যায়, আর ফাংশন রিস্টার্ট হলে (কিছুক্ষণ নিষ্ক্রিয় থাকলে/নতুন ডিপ্লয়ে) /tmp খালি হয়ে যায়।
// তাই এই ভার্সনে প্রোডাক্ট/অর্ডার/ইউজার ডেটা স্থায়ী থাকে না। সেটিংস env থেকে আবার তৈরি হয়।
define('DATA_DIR', rtrim(sys_get_temp_dir(), '/') . '/shopdata');
define('LOCK_FILE', DATA_DIR . '/install.lock');

function kv(array $cmd) { return 'PONG'; } // install/fix এর পুরনো কলের জন্য

function db_init() { if (!is_dir(DATA_DIR)) @mkdir(DATA_DIR, 0777, true); }
function db_path($t) { return DATA_DIR . '/' . preg_replace('/[^a-z_]/', '', $t) . '.json'; }

function db_decode($raw) {
    if ($raw === false || $raw === null || $raw === '') return ['seq' => 0, 'rows' => []];
    $d = json_decode($raw, true);
    if (!is_array($d) || !isset($d['rows']) || !is_array($d['rows'])) return ['seq' => 0, 'rows' => []];
    $d['seq'] = (int)($d['seq'] ?? 0);
    return $d;
}

function db_read($t) {
    $p = db_path($t);
    return db_decode(is_file($p) ? file_get_contents($p) : '');
}

function db_mutate($t, callable $fn) {
    db_init();
    $lock = fopen(DATA_DIR . '/' . preg_replace('/[^a-z_]/', '', $t) . '.lock', 'c');
    if (!$lock) throw new RuntimeException("Cannot lock table $t");
    flock($lock, LOCK_EX);
    try {
        $p = db_path($t);
        $d = db_decode(is_file($p) ? file_get_contents($p) : '');
        $ret = $fn($d);
        $tmp = $p . '.tmp' . getmypid();
        if (file_put_contents($tmp, json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) === false) {
            throw new RuntimeException("Cannot write table $t");
        }
        rename($tmp, $p);
        return $ret;
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

function db_all($t) { return array_values(db_read($t)['rows']); }
function db_where($t, callable $pred) { return array_values(array_filter(db_read($t)['rows'], $pred)); }
function db_find($t, $field, $val) {
    foreach (db_read($t)['rows'] as $r) if (isset($r[$field]) && (string)$r[$field] === (string)$val) return $r;
    return null;
}
function db_insert($t, array $row) {
    return db_mutate($t, function (&$d) use ($row) { $row['id'] = ++$d['seq']; $d['rows'][] = $row; return $row['id']; });
}
function db_insert_unique($t, $field, $val, array $row) {
    return db_mutate($t, function (&$d) use ($field, $val, $row) {
        foreach ($d['rows'] as $r) if (isset($r[$field]) && (string)$r[$field] === (string)$val) return [$r['id'], false];
        $row['id'] = ++$d['seq']; $d['rows'][] = $row; return [$row['id'], true];
    });
}
function db_update($t, callable $pred, $changes) {
    return db_mutate($t, function (&$d) use ($pred, $changes) {
        $n = 0;
        foreach ($d['rows'] as &$r) if ($pred($r)) { $r = array_merge($r, is_callable($changes) ? $changes($r) : $changes); $n++; }
        return $n;
    });
}
function db_delete($t, callable $pred) {
    return db_mutate($t, function (&$d) use ($pred) {
        $before = count($d['rows']);
        $d['rows'] = array_values(array_filter($d['rows'], function ($r) use ($pred) { return !$pred($r); }));
        return $before - count($d['rows']);
    });
}

// ---------- ইনস্টল: env থেকে নিজে নিজে (রিস্টার্টের পর আবার /install করতে হবে না) ----------
// Vercel Environment Variables: ADMIN_USER, ADMIN_PASS, BOT_TOKEN, BOT_URL
function mark_installed() { db_init(); file_put_contents(LOCK_FILE, 'locked'); }

function is_installed() {
    if (file_exists(LOCK_FILE)) return true;
    $u = env('ADMIN_USER'); $p = env('ADMIN_PASS'); $tk = env('BOT_TOKEN'); $url = rtrim(env('BOT_URL'), '/');
    if ($u && $p && $tk && $url) {
        db_init();
        db_mutate('admins', function (&$d) use ($u, $p) {
            $d['rows'] = [['id' => ++$d['seq'], 'username' => $u, 'password' => password_hash($p, PASSWORD_DEFAULT)]];
        });
        foreach ([
            'bot_token' => $tk, 'bot_url' => $url, 'bot_username' => 'YOUR_BOT_USERNAME',
            'nagorik_url' => 'https://api.nagorikpay.com/v1', 'nagorik_key' => 'YOUR_NAGORIK_KEY',
            'gemini_key' => '', 'ai_model' => 'gemini-flash-latest',
            'ai_prompt' => "You are a professional human support agent for our digital store. Never mention AI. Always respond naturally like a real human. Guide users to products politely.",
            'ai_enabled' => '1', 'ref_reward' => '50'
        ] as $k => $v) setting_set_default($k, $v);
        foreach (['users', 'categories', 'products', 'orders', 'referrals'] as $t) db_mutate($t, function (&$d) {});
        mark_installed();
        return true;
    }
    return false;
}

// ---------- অ্যাডমিন লগইন: সাইন করা কুকি (Vercel এ PHP session কাজ করে না) ----------
function app_secret() {
    static $sec = null;
    if ($sec) return $sec;
    if ($e = env('APP_SECRET')) return $sec = $e;
    if (env('ADMIN_PASS') && env('BOT_TOKEN')) return $sec = hash('sha256', env('ADMIN_PASS') . '|' . env('BOT_TOKEN') . '|shop');
    $v = setting_get('app_secret');
    if (!$v) { setting_set_default('app_secret', bin2hex(random_bytes(32))); $v = setting_get('app_secret'); }
    return $sec = $v;
}
function cookie_secure() { return (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') || !empty($_SERVER['HTTPS']); }
function admin_login($id) {
    $exp = time() + 7 * 86400;
    $payload = $id . '.' . $exp;
    $sig = hash_hmac('sha256', $payload, app_secret());
    setcookie('adm', $payload . '.' . $sig, ['expires' => $exp, 'path' => '/', 'httponly' => true, 'secure' => cookie_secure(), 'samesite' => 'Lax']);
    $_COOKIE['adm'] = $payload . '.' . $sig;
}
function admin_id() {
    $c = $_COOKIE['adm'] ?? '';
    $p = explode('.', $c);
    if (count($p) !== 3) return null;
    list($id, $exp, $sig) = $p;
    if ((int)$exp < time()) return null;
    if (!hash_equals(hash_hmac('sha256', $id . '.' . $exp, app_secret()), $sig)) return null;
    return $id;
}
function admin_logout() {
    setcookie('adm', '', ['expires' => time() - 3600, 'path' => '/']);
    unset($_COOKIE['adm']);
}

// প্রোডাক্টের ছবি/ফাইল পুরোটাই সরাসরি URL (https://...) হিসেবে রাখা হয়
function asset_url($path) {
    $path = trim((string)$path);
    if (preg_match('#^https?://#i', $path)) return $path;
    return rtrim(setting_get('bot_url'), '/') . '/' . ltrim($path, '/');
}

// ---------- Settings (key => value) ----------
function setting_get($k) {
    $e = env('SET_' . strtoupper($k));
    if ($e !== '') return $e;
    $d = db_read('settings');
    return isset($d['rows'][$k]) ? $d['rows'][$k] : '';
}

function setting_set($k, $v) {
    db_mutate('settings', function (&$d) use ($k, $v) { $d['rows'][$k] = $v; });
}

function setting_set_default($k, $v) {
    db_mutate('settings', function (&$d) use ($k, $v) { if (!isset($d['rows'][$k])) $d['rows'][$k] = $v; });
}

// ---------- Telegram + Emonpay + অর্ডার অ্যাপ্রুভ (index.php ও admin.php দুটোতেই লাগে) ----------
function tg_api($method, $data) {
    $ch = curl_init("https://api.telegram.org/bot" . setting_get('bot_token') . "/$method");
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
    curl_setopt($ch, CURLOPT_TIMEOUT, 25);
    $raw = curl_exec($ch);
    if ($raw === false) { // হোস্টের CA পুরনো হলে SSL verify ছাড়া আবার চেষ্টা
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
        $raw = curl_exec($ch);
    }
    curl_close($ch);
    return json_decode((string)$raw, true);
}

// Settings → "Emonpay Links": প্রতি লাইনে  amount|https://link
function emon_links() {
    $out = [];
    foreach (preg_split('/\r\n|\r|\n/', (string)setting_get('emonpay_links')) as $line) {
        if (preg_match('/^\s*(\d+(?:\.\d+)?)\s*[|=,\s]\s*(https:\/\/\S+)\s*$/', $line, $m)) {
            $out[] = ['amount' => (float)$m[1], 'url' => $m[2]];
        }
    }
    return $out;
}
function emon_link_for($amount) {
    foreach (emon_links() as $l) if (abs($l['amount'] - (float)$amount) < 0.001) return $l['url'];
    return null;
}

// অর্ডার review → completed/rejected (লকের ভেতরে, তাই দুইবার অ্যাপ্রুভ হলেও ফাইল একবারই যাবে)
function order_decide($trx_id, $approve) {
    $order = null; $state = 'missing';
    db_mutate('orders', function (&$d) use ($trx_id, $approve, &$order, &$state) {
        foreach ($d['rows'] as &$r) {
            if ($r['trx_id'] === $trx_id) {
                if ($r['status'] === 'review') {
                    $r['status'] = $approve ? 'completed' : 'rejected';
                    $r['decided_at'] = date('Y-m-d H:i:s');
                    $order = $r; $state = 'done';
                } else { $state = $r['status']; }
                break;
            }
        }
    });
    if ($state !== 'done') return [false, $state];

    $product = db_find('products', 'id', $order['product_id']);
    $pname = $product ? $product['name'] : 'Product';
    if ($approve) {
        $msg = "✅ <b>সম্মানিত গ্রাহক, আপনার পেমেন্টটি যাচাই করে গ্রহণ করা হয়েছে!</b>\n\n🛍 <b>প্রোডাক্ট:</b> " . htmlspecialchars($pname) . "\n\n<i>আপনার ফাইলটি নিচে দেওয়া হলো। ধন্যবাদ।</i>";
        tg_api('sendMessage', ['chat_id' => $order['user_id'], 'text' => $msg, 'parse_mode' => 'HTML']);
        if ($product && $product['file_path']) {
            tg_api('sendDocument', ['chat_id' => $order['user_id'], 'document' => asset_url($product['file_path'])]);
        }
    } else {
        $msg = "❌ <b>দুঃখিত, আপনার পেমেন্টটি যাচাই করা যায়নি।</b>\n\n🛍 <b>প্রোডাক্ট:</b> " . htmlspecialchars($pname) . "\n🔖 <b>TrxID:</b> <code>" . htmlspecialchars($order['user_trx'] ?? '') . "</code>\n\nসঠিক TrxID ও পরিমাণ দিয়ে আবার চেষ্টা করুন অথবা সাপোর্টে যোগাযোগ করুন।";
        tg_api('sendMessage', ['chat_id' => $order['user_id'], 'text' => $msg, 'parse_mode' => 'HTML']);
    }
    return [true, 'done'];
}
