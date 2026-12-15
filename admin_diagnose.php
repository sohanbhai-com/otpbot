<?php
// diagnose.php - সমস্যা খোঁজার পেজ (Team Sohan)
error_reporting(E_ALL);
ini_set('display_errors', 1);
require __DIR__ . '/admin_boot.php';
header('Content-Type: text/plain; charset=UTF-8');
$root = __DIR__;

if (empty($_SESSION['admin_logged_in'])) { http_response_code(403); exit("অ্যাডমিন লগইন করুন।\n"); }
echo "PHP " . PHP_VERSION . " | cURL: " . (function_exists('curl_init') ? 'OK' : 'নেই') . "\n\n== Syntax check ==\n";
$bad = 0;
foreach (glob("$root/*.php") as $f) {
    try {
        token_get_all(file_get_contents($f), TOKEN_PARSE);
    } catch (ParseError $e) {
        $bad++;
        echo basename($f) . " লাইন " . $e->getLine() . ": " . $e->getMessage() . "\n";
    }
}
echo $bad ? "" : "সব ঠিক আছে\n";

if (empty($_SESSION['admin_logged_in'])) exit("\nবাকি তথ্য দেখতে আগে অ্যাডমিনে লগইন করুন।\n");
require "$root/config.php";
$token = $pdo->query("SELECT bot_token FROM settings WHERE id = 1")->fetchColumn();

echo "\n== Bot ==\n";
$me = tg_api($token, 'getMe');
echo $me['ok'] ? "@" . $me['result']['username'] . "\n" : "Token সমস্যা: " . $me['description'] . "\n";

echo "\n== Webhook ==\n";
$w = tg_api($token, 'getWebhookInfo');
$r = $w['result'] ?? [];
echo "URL: " . (($r['url'] ?? '') ?: 'সেট নেই') . "\nPending: " . ($r['pending_update_count'] ?? '?')
    . "\nAllowed: " . implode(', ', $r['allowed_updates'] ?? ['default'])
    . "\nশেষ error: " . ($r['last_error_message'] ?? 'নেই') . "\n";

echo "\n== Force Join Channels ==\n";
$uid = preg_replace('/\D/', '', $_GET['user'] ?? '');
$list = tg_get_channels($pdo);
if (!$list) echo "কোনো চ্যানেল যোগ করা নেই! তাই কাউকে আটকানো হচ্ছে না।\n";
foreach ($list as $c) {
    echo $c['title'] . " (" . $c['chat_id'] . ")\n";
    foreach (['bot' => $me['result']['id'] ?? 0, 'user' => $uid] as $who => $id) {
        if (!$id) continue;
        $m = tg_api($token, 'getChatMember', ['chat_id' => $c['chat_id'], 'user_id' => $id]);
        echo "  $who: " . ($m['ok'] ? $m['result']['status'] : $m['description']) . "\n";
    }
}
if (!$uid) echo "\nএকজন ইউজার পরীক্ষা করতে URL-এর শেষে ?user=CHAT_ID দিন।\n";

echo "\n== DNS / ইন্টারনেট ==\n";
foreach (['api.telegram.org', 'openrouter.ai'] as $h) {
    $ip = gethostbyname($h);
    echo $h . ': ' . ($ip !== $h ? "OK ($ip)" : 'DNS রিজলভ হচ্ছে না ❌') . "\n";
}
$lf = DATA_DIR . '/ai_error.log.php';
if (is_file($lf)) { echo "\n== AI Error Log (শেষ ১০টি) ==\n" . implode('', array_slice(file($lf), -10)); }
