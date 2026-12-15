<?php
/**
 * ai_chat.php - ইউজারের AI চ্যাট এন্ডপয়েন্ট (OpenRouter)
 * শুধু লগইন করা (Telegram যাচাইকৃত) ইউজার, শুধু POST। API Key কখনো ব্রাউজারে যায় না।
 */
require 'config.php';
require_once __DIR__ . '/contact_lib.php';
ini_set('display_errors', '0');
@set_time_limit(60);   // নেটওয়ার্ক ধীর হলে PHP-র ৩০ সেকেন্ড লিমিটে যেন মাঝপথে না কাটে
ob_start();   // কোনো PHP warning/notice যেন JSON নষ্ট না করে
register_shutdown_function(function () {
    $e = error_get_last();
    if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        while (ob_get_level()) ob_end_clean();
        if (function_exists('ai_log')) ai_log('FATAL ' . $e['message'] . ' @' . basename($e['file']) . ':' . $e['line']);
        if (!headers_sent()) { http_response_code(500); header('Content-Type: application/json; charset=UTF-8'); }
        echo json_encode(['ok' => false, 'error' => 'সার্ভারে সমস্যা হয়েছে। একটু পরে চেষ্টা করুন।'], JSON_UNESCAPED_UNICODE);
    }
});
// সেশন শুরু: app_session_start()-এর কড়া Origin চেক এখানে প্লেইন-টেক্সট "Forbidden" (HTTP 403) দিচ্ছিল।
// এখানে শুধু ক্রস-সাইট রিকোয়েস্ট ব্লক হয় (সবসময় JSON উত্তর), বাকি সব আপনার index.php-র মতোই সেশন।
if (session_status() !== PHP_SESSION_ACTIVE) {
    app_security_headers(false);
    if (($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') === 'cross-site') {
        header('Content-Type: application/json; charset=UTF-8');
        http_response_code(403);
        exit(json_encode(['ok' => false, 'error' => 'Forbidden'], JSON_UNESCAPED_UNICODE));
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
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

function ai_out($arr, $code = 200)
{
    while (ob_get_level()) ob_end_clean();
    http_response_code($code);
    echo json_encode($arr, JSON_UNESCAPED_UNICODE);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') ai_out(['ok' => false, 'error' => 'Method not allowed'], 405);
if (!isset($is_installed) || !$is_installed) ai_out(['ok' => false, 'error' => 'Not installed'], 503);
if (empty($_SESSION['user_chat_id'])) ai_out(['ok' => false, 'error' => 'অ্যাপটি বন্ধ করে Telegram থেকে আবার খুলুন।'], 401);

$chat_id = (string)$_SESSION['user_chat_id'];
$st = $pdo->prepare("SELECT is_banned FROM users WHERE chat_id = ?");
$st->execute([$chat_id]);
$u = $st->fetch(PDO::FETCH_ASSOC);
if (!$u || (int)$u['is_banned'] === 1) ai_out(['ok' => false, 'error' => 'অ্যাক্সেস নেই।'], 403);

$settings = $pdo->query("SELECT * FROM settings WHERE id = 1")->fetch(PDO::FETCH_ASSOC);
if ((int)$settings['ai_enabled'] !== 1 || trim((string)$settings['ai_api_key']) === '') {
    ai_out(['ok' => false, 'error' => 'AI সহায়তা এখন বন্ধ আছে। কন্টাক্ট অপশন থেকে অ্যাডমিনকে মেসেজ দিন।'], 503);
}

// ---- রেট লিমিট: প্রতি মিনিটে ৮টি, প্রতি দিনে ১২০টি (সেশনভিত্তিক) ----
$now = time();
$hist = array_filter((array)($_SESSION['ai_hits'] ?? []), function ($t) use ($now) { return $t > $now - 86400; });
$recent = count(array_filter($hist, function ($t) use ($now) { return $t > $now - 60; }));
if ($recent >= 8 || count($hist) >= 120) {
    $_SESSION['ai_hits'] = array_values($hist);
    ai_out(['ok' => false, 'error' => 'একটু ধীরে! কিছুক্ষণ পরে আবার জিজ্ঞাসা করুন।'], 429);
}
$hist[] = $now;
$_SESSION['ai_hits'] = array_values($hist);
session_write_close();   // AI-এর অপেক্ষায় অন্য রিকোয়েস্ট যেন আটকে না যায়

// ---- ইনপুট (আপনার বটের মতোই: শুধু ইউজারের সর্বশেষ মেসেজ) ----
$text = '';
if (isset($_POST['msg'])) {                      // ফর্ম পোস্ট (index.php-র লগইনের মতো)
    $text = trim(cw_cut((string)$_POST['msg'], 600));
} else {                                         // JSON (পুরোনো ফরম্যাটও চলবে)
    $body = json_decode((string)file_get_contents('php://input'), true);
    $in = is_array($body['messages'] ?? null) ? $body['messages'] : [];
    foreach (array_reverse($in) as $m) {
        if (($m['role'] ?? '') === 'user') { $text = trim(cw_cut((string)($m['content'] ?? ''), 600)); break; }
    }
}
if ($text === '') ai_out(['ok' => false, 'error' => 'মেসেজ লিখুন।'], 400);

$sys = ai_system_prompt($pdo, $settings);
$first = trim((string)$settings['ai_model']) !== '' ? trim((string)$settings['ai_model']) : 'openai/gpt-4o-mini';
// আপনার বটের মতো একই কল; মডেল ব্যর্থ হলে (OpenRouter এরর দিলে) পরের মডেল চেষ্টা
$models = array_values(array_unique([$first, 'google/gemini-2.0-flash-001', 'meta-llama/llama-3.3-70b-instruct:free']));
$reply = null; $errs = [];
foreach ($models as $model) {
    $reply = ai_openrouter($settings['ai_api_key'], $model, [
        ['role' => 'system', 'content' => $sys],
        ['role' => 'user', 'content' => $text],
    ], $err);
    if ($reply !== null) break;
    $errs[] = "$model → $err";
    if (strpos($err, 'cURL(') === 0 || stripos($err, 'DNS') !== false) break;   // নেটওয়ার্ক সমস্যা হলে মডেল বদলে লাভ নেই
}

if ($reply === null) {
    ai_log("chat_id=$chat_id err=" . implode(' || ', $errs));
    $reply = "bhaiya ektu pore sms den, net ektu prb korche amr ekhne";   // আপনার বটের একই ফলব্যাক
    if ((int)($settings['ai_debug'] ?? 0) === 1) $reply .= "\n\n[DEBUG] " . implode("\n", $errs);
}
ai_out(['ok' => true, 'reply' => $reply]);
