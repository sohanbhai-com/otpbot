<?php
// store.php — ডাটাবেস ছাড়া ফ্ল্যাট-ফাইল (JSON) স্টোরেজ
//
// প্রতিটি টেবিল data/<name>.php ফাইলে থাকে। ফাইলের প্রথম লাইনে একটি PHP guard আছে,
// তাই ভুল করে কেউ ব্রাউজারে ফাইলটি খুললেও ডেটা দেখা যাবে না (Apache ও Nginx দুটোতেই নিরাপদ)।
// লেখার সময় ফাইল লক + temp ফাইল থেকে rename করা হয়, ফলে একসাথে অনেক ইউজার মেসেজ দিলেও ডেটা নষ্ট হয় না।

// Render/Docker: ডেটা persistent disk এ রাখতে env DATA_DIR দিন (যেমন /var/data/data)
define('DATA_DIR', rtrim(getenv('DATA_DIR') ?: (__DIR__ . '/data'), '/'));
// install.lock ডেটার সাথেই থাকে, তাই রিডিপ্লয়ে হারায় না
define('LOCK_FILE', DATA_DIR . '/install.lock');
define('DB_GUARD', "<?php http_response_code(403); exit; ?>\n");

function db_init() {
    if (!is_dir(DATA_DIR)) @mkdir(DATA_DIR, 0755, true);
    $ht = DATA_DIR . '/.htaccess';
    if (!file_exists($ht)) {
        @file_put_contents($ht, "Require all denied\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n");
    }
    if (!file_exists(DATA_DIR . '/index.html')) @file_put_contents(DATA_DIR . '/index.html', '');
}

function db_path($t) { return DATA_DIR . '/' . preg_replace('/[^a-z_]/', '', $t) . '.php'; }

function db_decode($raw) {
    if ($raw === false || $raw === '') return ['seq' => 0, 'rows' => []];
    if (strpos($raw, DB_GUARD) === 0) $raw = substr($raw, strlen(DB_GUARD));
    $d = json_decode($raw, true);
    if (!is_array($d) || !isset($d['rows']) || !is_array($d['rows'])) return ['seq' => 0, 'rows' => []];
    $d['seq'] = (int)($d['seq'] ?? 0);
    return $d;
}

// শুধু পড়া — rename atomic, তাই লক ছাড়াই সম্পূর্ণ ফাইল পাওয়া যায়
function db_read($t) {
    $p = db_path($t);
    return db_decode(is_file($p) ? file_get_contents($p) : '');
}

// পড়া → বদলানো → লেখা, পুরোটা একটি exclusive লকের ভেতরে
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
        if (file_put_contents($tmp, DB_GUARD . json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) === false) {
            throw new RuntimeException("Cannot write table $t (data/ ফোল্ডারের পারমিশন চেক করুন)");
        }
        rename($tmp, $p);
        return $ret;
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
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

// $field মান আগে থেকে থাকলে নতুন সারি বানায় না (একই ইউজারের দুটি একসাথে আসা মেসেজ থেকে ডুপ্লিকেট আটকায়)
// রিটার্ন: [id, created(bool)]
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
