<?php
/**
 * brandpay.php - অটো পেমেন্ট গেটওয়ে (Brand Key + Gateway Link)
 * আপনার বটের gateway.php-র হুবহু রিকোয়েস্ট: POST {গেটওয়ে}/api/payment/create ও /verify,
 * হেডার API-KEY / SECRET-KEY / BRAND-KEY = Brand Key। সফল পেমেন্টে ডিপোজিট Completed + ব্যালেন্স যোগ।
 * সেটিংস gateways টেবিলে: name = 'Brand Pay Auto', type = 'auto'
 */
const BP_NAME = 'Brand Pay Auto';
const BP_DEFAULT_URL = 'https://pay.shohojworldpay.com';

/** গেটওয়ে সারি + credentials: ['row' => row|null, 'c' => array] */
function bp_load($pdo)
{
    $st = $pdo->prepare("SELECT * FROM gateways WHERE type = 'auto' AND name = ?");
    $st->execute([BP_NAME]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    $c = $row ? (json_decode((string)$row['credentials'], true) ?: []) : [];
    return ['row' => $row ?: null, 'c' => $c];
}

function bp_key($c)
{
    $k = trim((string)($c['brand_key'] ?? ''));
    return ($k === '' || stripos($k, 'YOUR_') === 0) ? '' : $k;
}

/** Gateway Link থেকে API বেস: https://x.com | https://x.com/api | .../api/payment/create সবই চলবে */
function bp_base($c)
{
    $u = trim((string)($c['gateway_url'] ?? ''));
    if ($u !== '' && !preg_match('#^https?://#i', $u)) $u = 'https://' . $u;
    if ($u === '') $u = BP_DEFAULT_URL;
    $u = rtrim($u, '/');
    $u = preg_replace('#/payment/(create|verify)$#i', '', $u);
    $u = preg_replace('#/api$#i', '', rtrim($u, '/'));
    return rtrim($u, '/') . '/api';
}

/** অ্যাপের নিজস্ব URL (ফোল্ডারসহ) — রিডাইরেক্টের জন্য */
function bp_site_url()
{
    $https = function_exists('app_is_https') ? app_is_https() : (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    $dir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
    $dir = ($dir === '/' || $dir === '.') ? '' : rtrim($dir, '/');
    if (substr($dir, -6) === '/admin') $dir = substr($dir, 0, -6);   // অ্যাডমিন পেজ থেকে টেস্ট করলেও রুট URL
    return ($https ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $dir;
}

function bp_log($msg)
{
    if (!defined('DATA_DIR')) return;
    $f = DATA_DIR . '/gateway.log.php';
    if (!is_file($f) || @filesize($f) > 200000) @file_put_contents($f, "<?php http_response_code(403); exit; ?>\n");
    @file_put_contents($f, '[' . date('Y-m-d H:i:s') . '] ' . substr(str_replace(["\r", "\n"], ' ', $msg), 0, 400) . "\n", FILE_APPEND | LOCK_EX);
}

/** JSON POST। ব্যর্থ হলে '_error', '_http' থাকে */
function bp_post($c, $url, array $body)
{
    $k = bp_key($c);
    $run = function ($verify) use ($url, $body, $k, &$err, &$http) {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json', 'Accept: application/json',
            'API-KEY: ' . $k, 'SECRET-KEY: ' . $k, 'BRAND-KEY: ' . $k,
        ]);
        curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (compatible; StoreBot/1.0)');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, $verify);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, $verify ? 2 : 0);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
        curl_setopt($ch, CURLOPT_TIMEOUT, 25);
        $raw = curl_exec($ch);
        $err = curl_error($ch);
        $eno = curl_errno($ch);
        $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return [$raw, $eno];
    };
    [$raw, $eno] = $run(true);
    if ($raw === false && in_array($eno, [35, 51, 58, 60, 77, 83], true)) [$raw] = $run(false);   // সার্টিফিকেট সমস্যা হলে আপনার বটের মতো (যাচাইহীন) আবার চেষ্টা

    $res = is_string($raw) ? json_decode($raw, true) : null;
    if (!is_array($res)) {
        $snippet = is_string($raw) ? trim(preg_replace('/\s+/', ' ', strip_tags($raw))) : '';
        $why = $err !== '' ? "সংযোগ ব্যর্থ ($err)" : "গেটওয়ে JSON উত্তর দেয়নি (HTTP $http)";
        bp_log("POST $url -> $why | " . substr($snippet, 0, 200));
        return ['_invalid' => true, '_error' => $why, '_http' => $http];
    }
    $res['_http'] = $http;
    return $res;
}

/** ইনভয়েস তৈরি: ['ok' => true, 'url' => ..., 'gw_ref' => ...] বা ['ok' => false, 'error' => ...] */
function bp_create($c, $amount)
{
    if (bp_key($c) === '') return ['ok' => false, 'error' => 'Brand Key সেট করা নেই (অ্যাডমিন → Gateways)'];
    if (!function_exists('curl_init')) return ['ok' => false, 'error' => 'সার্ভারে PHP cURL চালু নেই'];
    $site = bp_site_url();
    $res = bp_post($c, bp_base($c) . '/payment/create', [
        'amount'         => (float)$amount,
        'redirect_url'   => $site . '/bp_return.php',
        'success_url'    => $site . '/bp_return.php',
        'cancel_url'     => $site . '/bp_cancel.php',
        'customer_email' => 'customer@example.com',
    ]);
    $ok = isset($res['status']) && in_array($res['status'], [true, 'true', 1, '1'], true);
    if ($ok && !empty($res['payment_url']) && preg_match('~^https?://~i', (string)$res['payment_url'])) {
        $ref = $res['transaction_id'] ?? $res['invoice_id'] ?? $res['payment_id'] ?? '';
        return ['ok' => true, 'url' => (string)$res['payment_url'], 'gw_ref' => (string)$ref];
    }
    $msg = (string)($res['message'] ?? $res['_error'] ?? 'API Connection/Response Error');
    if (!empty($res['_http']) && $res['_http'] >= 400) $msg .= ' (HTTP ' . $res['_http'] . ')';
    bp_log('create failed: ' . $msg . ' | ' . bp_base($c) . '/payment/create');
    return ['ok' => false, 'error' => $msg];
}

/** পেমেন্ট যাচাই। 'known' = false মানে verify API চেনা কোনো উত্তর দেয়নি */
function bp_verify($c, $gw_txn)
{
    if ($gw_txn === '' || $gw_txn === null) return ['ok' => false, 'known' => false, 'amount' => null];
    $res = bp_post($c, bp_base($c) . '/payment/verify', ['transaction_id' => $gw_txn]);
    $paid = ['COMPLETED', 'SUCCESS', 'PAID'];
    $s1 = isset($res['status']) && is_string($res['status']) ? strtoupper($res['status']) : '';
    $s2 = isset($res['payment_status']) && is_string($res['payment_status']) ? strtoupper($res['payment_status']) : '';
    $amount = isset($res['amount']) && is_numeric($res['amount']) ? (float)$res['amount'] : null;
    return [
        'ok' => in_array($s1, $paid, true) || in_array($s2, $paid, true),
        'known' => ($s1 !== '' || $s2 !== ''),
        'amount' => $amount,
    ];
}

/**
 * যাচাই + ব্যালেন্স যোগ (একবারই — Pending→Completed অ্যাটমিক ক্লেইম)।
 * $allow_trust = true হলে (শুধু রিটার্ন পেজ) ও গেটওয়ে চেনা উত্তর না দিলে রিডাইরেক্টকে পেমেন্ট ধরা হয় (অ্যাডমিনে বন্ধ করা যায়)।
 * রিটার্ন: 'completed' | 'already' | 'failed'
 */
function bp_confirm($pdo, $dep, $gw_txn, $allow_trust = false)
{
    if (!$dep) return 'failed';
    if ($dep['status'] === 'Completed') return 'already';
    if ($dep['status'] !== 'Pending') return 'failed';
    $g = bp_load($pdo);
    $c = $g['c'];

    $v = bp_verify($c, (string)$gw_txn);
    $credit = (float)$dep['amount'];
    if ($v['ok']) {
        if ($v['amount'] !== null && $v['amount'] > 0) $credit = min($credit, round($v['amount'], 2));   // কখনো চাওয়া টাকার বেশি নয়
    } else {
        $trust = $allow_trust && !$v['known'] && $gw_txn !== '' && ($c['trust_redirect'] ?? '1') !== '0';
        if (!$trust) return 'failed';
    }
    if ($credit <= 0) return 'failed';

    $claim = $pdo->prepare("UPDATE deposits SET status = 'Completed', amount = ? WHERE id = ? AND status = 'Pending'");
    $claim->execute([$credit, (int)$dep['id']]);
    if ($claim->rowCount() < 1) {
        $again = $pdo->prepare("SELECT status FROM deposits WHERE id = ?");
        $again->execute([(int)$dep['id']]);
        return $again->fetchColumn() === 'Completed' ? 'already' : 'failed';
    }
    $pdo->prepare("UPDATE users SET balance = balance + ? WHERE id = ?")->execute([$credit, (int)$dep['user_id']]);
    if (function_exists('ref_deposit_bonus')) ref_deposit_bonus($pdo, (int)$dep['id'], (int)$dep['user_id'], $credit);
    return 'completed';
}

/** নতুন Pending ডিপোজিট + গেটওয়ে ইনভয়েস। ['ok'=>true,'url'=>..] বা ['ok'=>false,'error'=>..] */
function bp_start($pdo, $user, $amount)
{
    $g = bp_load($pdo);
    $trx = 'BP' . strtoupper(bin2hex(random_bytes(6)));
    $r = bp_create($g['c'], $amount);
    if (!$r['ok']) return $r;
    try {
        $pdo->prepare("INSERT INTO deposits (user_id, method, amount, trx_id, status, gw_ref) VALUES (?, ?, ?, ?, 'Pending', ?)")
            ->execute([(int)$user['id'], BP_NAME, $amount, $trx, $r['gw_ref']]);
    } catch (Exception $e) {
        bp_log('deposit insert failed: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'ডিপোজিট রেকর্ড তৈরি হয়নি, আবার চেষ্টা করুন'];
    }
    return ['ok' => true, 'url' => $r['url'], 'trx' => $trx];
}

/** ইউজারের পুরনো Pending Brand Pay ডিপোজিট নীরবে যাচাই (রিটার্ন পেজ মিস হলে ব্যালেন্স যেন আটকে না থাকে) */
function bp_recheck_pending($pdo, $user_id)
{
    $st = $pdo->prepare("SELECT * FROM deposits WHERE user_id = ? AND method = ? AND status = 'Pending' ORDER BY id DESC");
    $st->execute([(int)$user_id, BP_NAME]);
    $n = 0; $done = 0;
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $d) {
        if ($d['gw_ref'] === '' || ++$n > 3) continue;
        if (bp_confirm($pdo, $d, $d['gw_ref'], false) === 'completed') $done++;
    }
    return $done;
}

/** অ্যাডমিন "Test Gateway": [ [লেবেল, মান, ঠিক?], ... ] */
function bp_diagnose($pdo)
{
    $g = bp_load($pdo);
    $c = $g['c'];
    $out = [];
    $out[] = ['Gateway API', bp_base($c) . '/payment/create', true];
    $out[] = ['Brand Key', bp_key($c) === '' ? 'সেট করা নেই' : 'সেট আছে (' . strlen(bp_key($c)) . ' অক্ষর)', bp_key($c) !== ''];
    $out[] = ['রিডাইরেক্ট URL', bp_site_url() . '/bp_return.php', true];
    $out[] = ['cURL', function_exists('curl_init') ? 'চালু' : 'বন্ধ', function_exists('curl_init')];
    $host = parse_url(bp_base($c), PHP_URL_HOST);
    if ($host) { $ip = @gethostbyname($host); $out[] = ["DNS $host", $ip !== $host ? $ip : 'রিজলভ হচ্ছে না', $ip !== $host]; }
    if (bp_key($c) !== '' && function_exists('curl_init')) {
        $r = bp_create($c, 10);
        $out[] = ['Invoice তৈরি (৳10 টেস্ট, টাকা কাটে না)', $r['ok'] ? 'সফল — গেটওয়ে ঠিকমতো কাজ করছে' : $r['error'], $r['ok']];
    }
    return $out;
}
