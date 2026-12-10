<?php
// store.php — Vercel-এর জন্য: ডেটা Upstash Redis (REST API) এ থাকে।
// Vercel এর ফাইলসিস্টেম read-only ও অস্থায়ী, তাই ফাইলে ডেটা রাখা যায় না।
// প্রতিটি টেবিল Redis এ একটি JSON ভ্যালু (shop:tbl:<name>), লেখার সময় লক নেওয়া হয়।

function env($k) {
    $v = getenv($k);
    if ($v !== false && $v !== '') return $v;
    return $_SERVER[$k] ?? ($_ENV[$k] ?? '');
}

// env নামের শেষ অংশ দিয়ে খোঁজে — Vercel এ Redis Connect করার সময় প্রিফিক্স দিলেও (যেমন STORAGE_KV_REST_API_URL) কাজ করে
function env_find(array $suffixes) {
    $all = array_merge(is_array($_ENV) ? $_ENV : [], is_array($_SERVER) ? $_SERVER : [], getenv() ?: []);
    foreach ($all as $k => $v) {
        if (!is_string($v) || $v === '' || stripos($k, 'READ_ONLY') !== false) continue;
        foreach ($suffixes as $suf) {
            if (substr($k, -strlen($suf)) === $suf) return $v;
        }
    }
    return '';
}

function kv_cfg() {
    $url = env('KV_REST_API_URL') ?: env('UPSTASH_REDIS_REST_URL') ?: env_find(['REST_API_URL', 'REDIS_REST_URL']);
    $tok = env('KV_REST_API_TOKEN') ?: env('UPSTASH_REDIS_REST_TOKEN') ?: env_find(['REST_API_TOKEN', 'REDIS_REST_TOKEN']);
    if (!$url || !$tok) {
        $names = [];
        $all = array_merge(is_array($_ENV) ? $_ENV : [], is_array($_SERVER) ? $_SERVER : [], getenv() ?: []);
        foreach (array_keys($all) as $k) if (preg_match('/KV|REDIS|UPSTASH|STORAGE/i', $k)) $names[] = $k;
        $found = $names ? implode(', ', array_unique($names)) : 'কিছুই পাওয়া যায়নি';
        throw new RuntimeException("Redis ডেটা স্টোর সংযুক্ত নেই। Vercel → Storage থেকে Upstash Redis Connect করে Deployments → Redeploy দিন। (কোড যে env নামগুলো দেখতে পেয়েছে: $found)");
    }
    return [rtrim($url, '/'), $tok];
}

function kv(array $cmd) {
    list($url, $tok) = kv_cfg();
    $last = '';
    for ($i = 0; $i < 2; $i++) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => 1,
            CURLOPT_POSTFIELDS => json_encode($cmd, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            CURLOPT_HTTPHEADER => ["Authorization: Bearer $tok", 'Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 10,
        ]);
        $raw = curl_exec($ch);
        $err = curl_error($ch);
        curl_close($ch);
        if ($raw !== false) {
            $j = json_decode($raw, true);
            if (is_array($j)) {
                if (isset($j['error'])) throw new RuntimeException('Redis: ' . $j['error']);
                return $j['result'] ?? null;
            }
            $last = 'invalid response';
        } else {
            $last = $err;
        }
    }
    throw new RuntimeException("Redis কানেকশন ব্যর্থ: $last");
}

function db_key($t) { return 'shop:tbl:' . preg_replace('/[^a-z_]/', '', $t); }

function is_installed() {
    static $v = null;
    if ($v !== null) return $v;
    try {
        $v = (kv(['GET', 'shop:installed']) === '1');
    } catch (Throwable $e) {
        http_response_code(500);
        die("Storage error: " . htmlspecialchars($e->getMessage()));
    }
    return $v;
}
function mark_installed() { kv(['SET', 'shop:installed', '1']); }

function db_decode($raw) {
    if ($raw === false || $raw === null || $raw === '') return ['seq' => 0, 'rows' => []];
    $d = json_decode($raw, true);
    if (!is_array($d) || !isset($d['rows']) || !is_array($d['rows'])) return ['seq' => 0, 'rows' => []];
    $d['seq'] = (int)($d['seq'] ?? 0);
    return $d;
}

function db_read($t) { return db_decode(kv(['GET', db_key($t)])); }

// পড়া → বদলানো → লেখা, পুরোটা Redis লকের ভেতরে
function db_mutate($t, callable $fn) {
    $key = db_key($t);
    $lk = $key . ':lock';
    $token = bin2hex(random_bytes(8));
    $got = false;
    $deadline = microtime(true) + 8;
    while (microtime(true) < $deadline) {
        if (kv(['SET', $lk, $token, 'NX', 'PX', 10000]) === 'OK') { $got = true; break; }
        usleep(40000);
    }
    if (!$got) throw new RuntimeException("Table $t ব্যস্ত আছে, একটু পরে আবার চেষ্টা করুন");
    try {
        $d = db_decode(kv(['GET', $key]));
        $ret = $fn($d);
        kv(['SET', $key, json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
        return $ret;
    } finally {
        try {
            kv(['EVAL', "if redis.call('get',KEYS[1])==ARGV[1] then return redis.call('del',KEYS[1]) else return 0 end", '1', $lk, $token]);
        } catch (Throwable $e) { /* লক ১০ সেকেন্ডে নিজেই মুছে যাবে */ }
    }
}

function db_all($t) { return array_values(db_read($t)['rows']); }

function db_where($t, callable $pred) {
    return array_values(array_filter(db_read($t)['rows'], $pred));
}

function db_find($t, $field, $val) {
    foreach (db_read($t)['rows'] as $r) {
        if (isset($r[$field]) && (string)$r[$field] === (string)$val) return $r;
    }
    return null;
}

function db_insert($t, array $row) {
    return db_mutate($t, function (&$d) use ($row) {
        $row['id'] = ++$d['seq'];
        $d['rows'][] = $row;
        return $row['id'];
    });
}

// $field মান আগে থেকে থাকলে নতুন সারি বানায় না. রিটার্ন: [id, created(bool)]
function db_insert_unique($t, $field, $val, array $row) {
    return db_mutate($t, function (&$d) use ($field, $val, $row) {
        foreach ($d['rows'] as $r) {
            if (isset($r[$field]) && (string)$r[$field] === (string)$val) return [$r['id'], false];
        }
        $row['id'] = ++$d['seq'];
        $d['rows'][] = $row;
        return [$row['id'], true];
    });
}

// $changes: array অথবা callable(row) => array
function db_update($t, callable $pred, $changes) {
    return db_mutate($t, function (&$d) use ($pred, $changes) {
        $n = 0;
        foreach ($d['rows'] as &$r) {
            if ($pred($r)) {
                $r = array_merge($r, is_callable($changes) ? $changes($r) : $changes);
                $n++;
            }
        }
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

// ---------- অ্যাডমিন লগইন: সাইন করা কুকি (Vercel এ PHP session কাজ করে না) ----------
function app_secret() {
    static $sec = null;
    if ($sec) return $sec;
    if ($e = env('APP_SECRET')) return $sec = $e;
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
