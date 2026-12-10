<?php
// fix.php
error_reporting(E_ALL);
ini_set('display_errors', 1);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>System Diagnostics & Auto-Fix</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        body { background-color: #f4f6f9; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; padding-top: 40px; }
        .card { border-radius: 12px; border: 1px solid #dee2e6; box-shadow: 0 4px 6px rgba(0,0,0,0.05); }
        .log-item { padding: 12px 20px; border-bottom: 1px solid #eef0f2; display: flex; align-items: center; justify-content: space-between; }
        .log-item:last-child { border-bottom: none; }
        .icon-status { width: 32px; height: 32px; display: flex; align-items: center; justify-content: center; border-radius: 50%; font-size: 1.2rem; }
    </style>
</head>
<body>

<div class="container" style="max-width: 800px;">
    <div class="text-center mb-4">
        <i class="bi bi-tools text-primary" style="font-size: 3rem;"></i>
        <h3 class="fw-bold text-dark mt-2">System Diagnostics & Auto-Fix</h3>
        <p class="text-muted">Analyzing environment and resolving silent webhook failures...</p>
    </div>

    <div class="card bg-white mb-4">
        <div class="card-body p-0">
<?php
function logResult($title, $status, $msg, $isSuccess = true) {
    $bg = $isSuccess ? 'bg-success text-white' : 'bg-danger text-white';
    $icon = $isSuccess ? 'bi-check-lg' : 'bi-x-lg';
    $badge = $isSuccess ? 'success' : 'danger';
    echo "<div class='log-item'>
            <div>
                <div class='fw-bold text-dark'>{$title}</div>
                <div class='small text-muted mt-1'>{$msg}</div>
            </div>
            <div class='d-flex align-items-center'>
                <span class='badge bg-{$badge} me-3'>{$status}</span>
                <div class='icon-status {$bg}'><i class='bi {$icon}'></i></div>
            </div>
          </div>";
}


// Telegram API call with real error reporting.
// Tries normal SSL verification first; if the host has no/old CA bundle, retries without verify.
// Also retries over IPv4 (many shared hosts have broken IPv6 routes to Telegram).
function tg_call($token, $method, $payload = null) {
    $info = ['ssl_fallback' => false, 'curl_error' => '', 'curl_errno' => 0, 'http' => 0];
    $attempts = [
        ['verify' => true,  'v4' => false],
        ['verify' => true,  'v4' => true],
        ['verify' => false, 'v4' => true],
    ];
    foreach ($attempts as $a) {
        $ch = curl_init("https://api.telegram.org/bot{$token}/{$method}");
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
        curl_setopt($ch, CURLOPT_TIMEOUT, 20);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, $a['verify']);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, $a['verify'] ? 2 : 0);
        if ($a['v4'] && defined('CURL_IPRESOLVE_V4')) curl_setopt($ch, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);
        if ($payload !== null) {
            curl_setopt($ch, CURLOPT_POST, 1);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        }
        $raw = curl_exec($ch);
        $info['curl_errno'] = curl_errno($ch);
        $info['curl_error'] = curl_error($ch);
        $info['http'] = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($raw !== false && $raw !== '') {
            $info['ssl_fallback'] = !$a['verify'];
            $json = json_decode($raw, true);
            if (is_array($json)) return [$json, $info];
        }
    }
    return [null, $info];
}

function clean_token($t) {
    // remove spaces, quotes, zero-width chars, and an accidental "bot" prefix
    $t = preg_replace('/[\s"\'\x{200B}-\x{200D}\x{FEFF}]+/u', '', (string)$t);
    if (stripos($t, 'bot') === 0 && strpos($t, ':') !== false) $t = substr($t, 3);
    return $t;
}

// 1. CHECK STORAGE (Upstash Redis) + INSTALLATION
require_once __DIR__ . '/store.php';
try {
    kv(['PING']);
    logResult("File Storage", "OK", "অস্থায়ী ফাইল স্টোরেজ (/tmp) চালু আছে, রিস্টার্টে ডেটা মুছে যেতে পারে।");
} catch (Throwable $e) {
    logResult("File Storage", "FAILED", htmlspecialchars($e->getMessage()), false);
    die("</div></div></div></body></html>");
}
if (!is_installed()) {
    logResult("Installation", "MISSING", "সিস্টেম ইনস্টল করা হয়নি। প্রথমে /install চালান।", false);
    die("</div></div></div></body></html>");
}
logResult("Installation", "OK", "System is installed.");

// 3. AUTO-FIX SETTINGS (Spaces & Slashes)
$token = clean_token(setting_get('bot_token'));
$url = rtrim(trim(setting_get('bot_url')), '/'); // CRITICAL: Remove trailing slash
setting_set('bot_token', $token);
setting_set('bot_url', $url);
logResult("Data Sanitization", "FIXED", "Removed accidental spaces from Token and trailing slashes from URL.");

// 4. CHECK cURL
if (!function_exists('curl_init')) {
    logResult("cURL Extension", "MISSING", "cURL is disabled. Contact your hosting provider.", false);
    die("</div></div></div></body></html>");
}
logResult("cURL Extension", "OK", "cURL is enabled and functioning.");

// 5. TEST BOT TOKEN (getMe)
if ($token === '' || $token === 'YOUR_BOT_TOKEN') {
    logResult("Bot Token Check", "EMPTY", "Bot Token সেট করা নেই। Admin Panel → Settings এ BotFather-এর টোকেন দিন।", false);
    die("</div></div></div></body></html>");
}
if (!preg_match('/^\d{6,}:[A-Za-z0-9_-]{30,}$/', $token)) {
    logResult("Token Format", "WARNING", "টোকেনের ফরম্যাট ঠিক মনে হচ্ছে না (হওয়া উচিত <code>123456789:AAxxxxxxxx...</code>)। BotFather থেকে আবার কপি করুন।", false);
}

list($getMe, $meta) = tg_call($token, 'getMe');

if ($getMe === null) {
    $why = htmlspecialchars($meta['curl_error'] ?: 'No response');
    logResult("Bot Token Check", "NETWORK ERROR", "আপনার হোস্টিং api.telegram.org এ কানেক্ট করতে পারছে না। cURL error ({$meta['curl_errno']}): <b>{$why}</b>", false);
    echo "<div class='p-3 bg-danger bg-opacity-10 text-danger border-top'><b>কী করবেন:</b><ul class='mb-0 mt-2'>
            <li>হোস্টিং সাপোর্টকে বলুন <code>api.telegram.org</code> (পোর্ট 443) আউটবাউন্ড আনব্লক করতে।</li>
            <li>বিনামূল্যের হোস্টিং (InfinityFree ইত্যাদি) এ বাইরের API কল ব্লক থাকে, সেক্ষেত্রে VPS/পেইড হোস্টিং লাগবে।</li>
            <li>টোকেন ঠিকই থাকতে পারে, সমস্যা নেটওয়ার্কের।</li></ul></div>";
    die("</div></div></div></body></html>");
}

if (empty($getMe['ok'])) {
    $desc = htmlspecialchars($getMe['description'] ?? 'Unknown error');
    $code = (int)($getMe['error_code'] ?? $meta['http']);
    logResult("Bot Token Check", "INVALID ($code)", "Telegram বলছে: <b>{$desc}</b>। টোকেন ভুল/বাতিল হলে BotFather এ <code>/token</code> দিয়ে নতুন টোকেন নিয়ে Admin Panel এ আপডেট করুন।", false);
    die("</div></div></div></body></html>");
}

if ($meta['ssl_fallback']) {
    logResult("SSL Verification", "BYPASSED", "হোস্টের CA সার্টিফিকেট পুরনো, তাই SSL verify ছাড়া কানেক্ট হয়েছে (index.php-ও একইভাবে কাজ করে)।");
}
logResult("Bot Authentication", "OK", "Token is valid. Logged in as: @" . htmlspecialchars($getMe['result']['username'] ?? '') );

// bot_username সেটিংস আপডেট (ইনস্টলে YOUR_BOT_USERNAME থাকে)
if (!empty($getMe['result']['username'])) setting_set('bot_username', $getMe['result']['username']);

// 6. FORCE WEBHOOK RESET & CLEAR PENDING
// This fixes the issue where the bot is completely silent because it's stuck or pointing to the wrong file
$target_webhook = $url . '/index.php';
list($setWebhook, $m2) = tg_call($token, 'setWebhook', [
    'url' => $target_webhook,
    'drop_pending_updates' => true // Clears stuck messages queue
]);

if ($setWebhook && $setWebhook['ok']) {
    logResult("Webhook Registration", "FORCED OK", "Webhook actively forced to: <code>{$target_webhook}</code>. Cleared stuck queue.");
} else {
    logResult("Webhook Registration", "FAILED", "Failed to set webhook. " . ($setWebhook['description'] ?? 'Unknown Error'), false);
}

// 7. CHECK WEBHOOK HEALTH
list($res, $m3) = tg_call($token, 'getWebhookInfo');

if ($res && $res['ok']) {
    if (isset($res['result']['last_error_message'])) {
        $err = $res['result']['last_error_message'];
        logResult("Telegram Communication", "BLOCKED", "Telegram hit an error trying to reach you: <b>{$err}</b>", false);
        
        echo "<div class='p-3 bg-danger bg-opacity-10 text-danger border-top'>";
        echo "<i class='bi bi-exclamation-triangle-fill me-2'></i><b>How to fix the blocking issue:</b><br>";
        if (strpos($err, '403') !== false || strpos($err, 'Forbidden') !== false) {
            echo "<ul class='mb-0 mt-2'><li>Your Hosting or Cloudflare is blocking Telegram.</li><li>If using Cloudflare: Go to Security -> Settings -> Turn OFF 'Bot Fight Mode'.</li><li>If using cPanel/Host: Ask support to whitelist Telegram Webhook IP addresses.</li></ul>";
        } elseif (strpos($err, 'SSL') !== false || strpos($err, 'TLS') !== false) {
            echo "<ul class='mb-0 mt-2'><li>Your SSL certificate is missing, self-signed, or invalid.</li><li>Install a valid Let's Encrypt SSL certificate via your hosting panel.</li></ul>";
        } elseif (strpos($err, '404') !== false) {
            echo "<ul class='mb-0 mt-2'><li>Telegram cannot find <b>index.php</b> at the specified URL.</li><li>Check your Bot URL in settings to make sure it points to the exact folder where index.php lives.</li></ul>";
        } else {
             echo "<ul class='mb-0 mt-2'><li>Check your PHP error logs for 500 Internal Server errors inside index.php.</li></ul>";
        }
        echo "</div>";

    } else {
        logResult("Telegram Communication", "PERFECT", "Telegram can communicate with your server perfectly with 0 errors.");
        
        echo "<div class='p-4 bg-success bg-opacity-10 border-top text-center'>";
        echo "<h5 class='text-success fw-bold'><i class='bi bi-check-circle-fill me-2'></i>Your bot is fully operational!</h5>";
        echo "<p class='text-dark mb-0'>Go to Telegram and send <b>/start</b> to your bot. If it still doesn't reply, verify that <code>index.php</code> has the correct file permissions (644) and is not empty.</p>";
        echo "</div>";
    }
} else {
    logResult("Webhook Health", "UNKNOWN", "Could not fetch webhook status from Telegram.", false);
}

// 8. CHECK GEMINI AI KEY
$gk = env('GEMINI_API_KEY') ?: setting_get('gemini_key');
$gm = trim((string)setting_get('ai_model')); if ($gm === '' || strpos($gm, '/') !== false) $gm = 'gemini-flash-latest';
if (!$gk) {
    logResult("Gemini AI", "NO KEY", "Gemini API Key সেট করা নেই। Vercel env <code>GEMINI_API_KEY</code> অথবা Admin → Settings এ দিন।", false);
} else {
    $ch = curl_init("https://generativelanguage.googleapis.com/v1beta/models/" . rawurlencode($gm) . ":generateContent");
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(['contents' => [['role' => 'user', 'parts' => [['text' => 'Say OK']]]], 'generationConfig' => ['maxOutputTokens' => 64]]));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ["x-goog-api-key: $gk", "Content-Type: application/json"]);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 9);
    $gr = json_decode((string)curl_exec($ch), true);
    $gerr = curl_error($ch);
    curl_close($ch);
    if (isset($gr['candidates'])) {
        logResult("Gemini AI", "OK", "মডেল <b>" . htmlspecialchars($gm) . "</b> সঠিকভাবে উত্তর দিচ্ছে।");
    } else {
        $why = htmlspecialchars($gr['error']['message'] ?? ($gerr ?: 'No response'));
        logResult("Gemini AI", "ERROR", "Gemini বলছে: <b>{$why}</b> (Key বা মডেলের নাম চেক করুন)", false);
    }
}

?>
        </div>
    </div>
    <div class="text-center pb-5">
        <a href="admin.php" class="btn btn-outline-secondary fw-bold px-4"><i class="bi bi-arrow-left me-2"></i>Return to Admin Panel</a>
    </div>
</div>

</body>
</html>
