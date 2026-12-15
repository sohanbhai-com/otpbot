<?php
// bot.php - Telegram Webhook Handler (COMPLETE FIXED)
require 'config.php';

if (!isset($is_installed) || !$is_installed) {
    die("⚠️ System Not Installed!");
}

// ============================================
// 🔥 ERROR LOGGING & DEBUG
// ============================================
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

function logBot($message) {
    $f = DATA_DIR . '/bot_debug.log.php';
    if (is_file($f) && @filesize($f) > 2097152) @unlink($f);   // লগ ২MB-এর বেশি হলে মুছে নতুন
    $log = date('Y-m-d H:i:s') . " - " . $message . "\n";
    filedb_log_append($f, $log);
}

// PHP error গুলো ওয়েব থেকে পড়া যায় না এমন গার্ডেড ফাইলে যাবে
set_error_handler(function ($no, $str, $file, $line) {
    logBot("PHP[$no] $str @" . basename($file) . ":$line");
    return true;
});

// ============================================
// 📊 FETCH SETTINGS
// ============================================
try {
    $stmt = $pdo->query("SELECT * FROM settings WHERE id = 1");
    $settings = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$settings) {
        http_response_code(500);
        exit("Error");
    }
    $bot_token = $settings['bot_token'];
} catch (Exception $e) {
    logBot("❌ Database Error: " . $e->getMessage());
    http_response_code(500);
    exit("Error");
}

// 🔐 শুধু Telegram-এর পাঠানো আপডেট গ্রহণ (secret token না মিললে সঙ্গে সঙ্গে বাতিল)
$__hdr = (string)($_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? '');
if ($bot_token === '' || !hash_equals(tg_webhook_secret($bot_token), $__hdr)) {
    http_response_code(403);
    exit('Forbidden');
}
logBot("🚀 Verified webhook call");

// ============================================
// 🚀 TELEGRAM API HELPER (WITH ERROR HANDLING)
// ============================================
function sendTelegramApi($method, $data = []) {
    global $bot_token;
    $result = tg_api($bot_token, $method, $data);
    logBot("📤 API: $method | " . ($result['ok'] ? 'OK' : 'FAIL: ' . ($result['description'] ?? '')));
    return $result;
}

// ============================================
// 🎨 MESSAGE TEMPLATES
// ============================================
// অ্যাডমিনের বানানো কমান্ডের রিপ্লাই ("/price@MyBot abc" -> "/price")
function findCommand($text) {
    global $pdo;
    $parts = preg_split('/[\s@]+/', trim($text));
    if ($parts[0] === '' || $parts[0][0] !== '/') return null;
    $st = $pdo->prepare("SELECT response FROM commands WHERE command = ?");
    $st->execute([strtolower($parts[0])]);
    $r = $st->fetchColumn();
    return $r === false ? null : $r;
}

function getWelcomeMessage() {
    $custom = findCommand('/start');
    if ($custom !== null) return $custom;
    return "স্বাগতম আমাদের SMM SOHAN বটে! নিচের বাটন থেকে অ্যাপটি চালু করুন।";
}

function sendForceJoin($chat_id, $missing, $refer_by, $edit_id = null) {
    $rows = [];
    $list = '';
    foreach ($missing as $c) {
        $list .= "\n🔹 <b>" . htmlspecialchars($c['title']) . "</b>";
        if ($c['link'] !== '') $rows[] = [['text' => '📢 Join: ' . $c['title'], 'url' => $c['link']]];
    }
    $rows[] = [['text' => '✅ Verify করুন', 'callback_data' => 'check_join' . ($refer_by ? '_' . $refer_by : '')]];
    $data = [
        'chat_id' => $chat_id,
        'text' => "🔐 <b>চ্যানেলে জয়েন করুন</b>\n\nবট ব্যবহার করতে বাকি চ্যানেল:" . $list . "\n\n👇 জয়েন করে Verify চাপুন।",
        'parse_mode' => 'HTML',
        'reply_markup' => json_encode(['inline_keyboard' => $rows])
    ];
    if ($edit_id) $data['message_id'] = $edit_id;
    sendTelegramApi($edit_id ? 'editMessageText' : 'sendMessage', $data);
}

// ============================================
// 👤 USER REGISTRATION (রেফারেল সহ)
// ============================================
// সব রেফারেল লজিক config.php-তে (register_user / ref_activate)। বট পাথে Force Join আগেই যাচাই হয়ে গেছে,
// তাই এখানে সঙ্গে সঙ্গেই রেফার চালু করা হয়। নতুন লিংক (t.me/বট?startapp=ID) সরাসরি Mini App খোলে, বট লাগে না।
function processUserRegistration($chat_id, $username, $first_name, $refer_by, $settings, $pdo) {
    logBot("🔍 Processing: $chat_id | Refer: " . ($refer_by ?: 'None'));

    try {
        // Telegram Mini App শুধু https লিংক গ্রহণ করে
        $webapp_url = 'https://' . $_SERVER['HTTP_HOST'] . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\') . '/index.php';

        $reg = register_user($pdo, $chat_id, $username, $first_name, $refer_by);
        $user = $reg['user'];
        if (!$user) throw new Exception('user not found after insert');

        // 🚫 Banned?
        if ((int)$user['is_banned'] === 1) {
            logBot("⛔ Banned User: $chat_id");
            sendTelegramApi('sendMessage', [
                'chat_id' => $chat_id,
                'text' => "⛔ <b>Access Denied</b>\n━━━━━━━━━━━━━━━━━━━━━\nYour account has been banned.\nPlease contact support.",
                'parse_mode' => 'HTML'
            ]);
            return false;
        }

        if ($reg['self']) {
            // 🚫 নিজের লিংকে নিজে
            sendTelegramApi('sendMessage', ['chat_id' => $chat_id, 'text' => ref_text_self(ref_display_name($user))]);
        } elseif ($reg['created']) {
            // 🎁 নতুন ইউজার: রেফার থাকলে চালু + স্বাগত মেসেজ
            $act = ref_activate($pdo, $user);
            if ($act) {
                logBot("✅ Referral activated: {$act['referrer_id']} -> $chat_id | bonus " . $act['bonus']);
                sendTelegramApi('sendMessage', ['chat_id' => $chat_id, 'text' => ref_text_welcome($act['name'])]);
            }
        }

        // 📱 Welcome Message
        sendTelegramApi('sendMessage', [
            'chat_id' => $chat_id,
            'text' => getWelcomeMessage(),
            'reply_markup' => json_encode(['inline_keyboard' => [
                [['text' => 'Open App', 'web_app' => ['url' => $webapp_url]]]
            ]])
        ]);

        logBot("✅ Welcome Sent to: $chat_id");
        return true;

    } catch (Exception $e) {
        logBot("❌ Registration Error: " . $e->getMessage());
        sendTelegramApi('sendMessage', [
            'chat_id' => $chat_id,
            'text' => "⚠️ <b>Registration Error</b>\n━━━━━━━━━━━━━━━━━━━━━\nSomething went wrong. Please try again later.",
            'parse_mode' => 'HTML'
        ]);
        return false;
    }
}

// ============================================
// 📥 HANDLE INCOMING UPDATES
// ============================================
$content = file_get_contents("php://input");
logBot("📥 Input: " . ($content ? 'Received (' . strlen($content) . ' bytes)' : 'EMPTY'));

if (empty($content)) {
    logBot("⚠️ Empty Request");
    http_response_code(200);
    echo "OK";
    exit;
}

$update = json_decode($content, true);
if (!$update) {
    logBot("❌ Invalid JSON: " . json_last_error_msg());
    http_response_code(200);
    echo "OK";
    exit;
}

logBot("📦 Update Type: " . (isset($update['message']) ? 'Message' : (isset($update['callback_query']) ? 'Callback' : 'Unknown')));

// বট যে চ্যানেলে admin, সেগুলো মনে রাখা (private চ্যানেল যোগ করার জন্য)
$seen = $update['channel_post']['chat'] ?? null;
if (isset($update['my_chat_member']) && $update['my_chat_member']['chat']['type'] === 'channel') {
    $m = $update['my_chat_member'];
    if ($m['new_chat_member']['status'] === 'administrator') $seen = $m['chat'];
    else $pdo->prepare("DELETE FROM seen_channels WHERE chat_id = ?")->execute([$m['chat']['id']]);
}
if ($seen) {
    try {
        $pdo->prepare("INSERT INTO seen_channels (chat_id, title) VALUES (?, ?)")->execute([$seen['id'], $seen['title'] ?? $seen['id']]);
    } catch (Exception $e) { /* আগে থেকেই আছে */ }
}

// গ্রুপ/চ্যানেলের মেসেজে রিপ্লাই নয়
if (isset($update['message']) && $update['message']['chat']['type'] !== 'private') unset($update['message']);

// ============================================
// 💬 HANDLE MESSAGES
// ============================================
if (isset($update["message"])) {
    $chat_id = $update["message"]["chat"]["id"];
    $text = $update["message"]["text"] ?? '';
    $username = $update["message"]["from"]["username"] ?? '';
    $first_name = $update["message"]["from"]["first_name"] ?? 'User';
    
    logBot("💬 Message from $chat_id");

    // 🚫 ব্যান করা ইউজারের কোনো কমান্ডেই সাড়া নয়
    $bq = $pdo->prepare("SELECT is_banned FROM users WHERE chat_id = ?");
    $bq->execute([$chat_id]);
    if ((int)$bq->fetchColumn() === 1) {
        http_response_code(200);
        echo "OK";
        exit;
    }

    // 🔐 FORCE CHANNEL CHECK (সব মেসেজে)
    $missing = tg_missing_channels($pdo, $bot_token, $chat_id);
    if ($missing) {
        $p = explode(' ', $text);
        sendForceJoin($chat_id, $missing, strpos($text, '/start') === 0 ? ($p[1] ?? null) : null);
        http_response_code(200);
        echo "OK";
        exit;
    }

    $custom = findCommand($text);
    if ($custom !== null && strpos($text, '/start') !== 0) {
        $msg = ['chat_id' => $chat_id, 'text' => $custom, 'parse_mode' => 'HTML'];
        if (!sendTelegramApi('sendMessage', $msg)['ok']) {
            unset($msg['parse_mode']);
            sendTelegramApi('sendMessage', $msg);
        }
        http_response_code(200);
        echo "OK";
        exit;
    }

    // 🎯 /start COMMAND
    if (strpos($text, '/start') === 0) {
        logBot("🎯 /start Command");
        
        $refer_by = null;
        $parts = explode(' ', $text);
        if (isset($parts[1])) {
            $refer_by = $parts[1];
            logBot("🔗 Referral: $refer_by");
        }

        // ✅ Process registration
        logBot("✅ Processing Registration");
        processUserRegistration($chat_id, $username, $first_name, $refer_by, $settings, $pdo);
    }
    
    // /help COMMAND
    elseif ($text == '/help' || $text == '/start help') {
        sendTelegramApi('sendMessage', [
            'chat_id' => $chat_id,
            'text' => "🆘 <b>Help Center</b>\n━━━━━━━━━━━━━━━━━━━━━\n"
                    . "📌 <b>Available Commands:</b>\n"
                    . "  /start - Open the app\n"
                    . "  /help - Show this help\n"
                    . "  /balance - Check your balance\n\n"
                    . "💡 <b>Need support?</b>\n"
                    . "Bot: @" . tg_bot_username($pdo) . "\n\n"
                    . "👨‍💻 <b>Developer:</b> <a href=\"https://t.me/8801613535039\">Developer by Team Sohan</a>",
            'parse_mode' => 'HTML'
        ]);
    }
    
    // /balance COMMAND
    elseif ($text == '/balance') {
        try {
            $stmt = $pdo->prepare("SELECT balance FROM users WHERE chat_id = ?");
            $stmt->execute([$chat_id]);
            $balance = $stmt->fetchColumn();
            if ($balance === false) $balance = 0;
            
            sendTelegramApi('sendMessage', [
                'chat_id' => $chat_id,
                'text' => "💰 <b>Your Balance</b>\n━━━━━━━━━━━━━━━━━━━━━\n"
                        . "💎 <b>Available:</b> ৳ " . number_format($balance, 4) . "\n"
                        . "━━━━━━━━━━━━━━━━━━━━━\n"
                        . "✨ Use /start to access services!",
                'parse_mode' => 'HTML'
            ]);
        } catch (Exception $e) {
            logBot("❌ Balance Error: " . $e->getMessage());
        }
    }
}

// ============================================
// 🔘 HANDLE CALLBACK QUERIES
// ============================================
if (isset($update["callback_query"])) {
    $chat_id = $update["callback_query"]["message"]["chat"]["id"];
    $callback_data = $update["callback_query"]["data"];
    $callback_id = $update["callback_query"]["id"];
    $message_id = $update["callback_query"]["message"]["message_id"];
    
    $username = $update["callback_query"]["from"]["username"] ?? '';
    $first_name = $update["callback_query"]["from"]["first_name"] ?? 'User';
    
    logBot("🔘 Callback from $chat_id");

    // ✅ FORCE JOIN VERIFICATION
    if (strpos($callback_data, 'check_join') === 0) {
        $refer_by = null;
        $cb_parts = explode('_', $callback_data);
        if (isset($cb_parts[2])) {
            $refer_by = $cb_parts[2];
        }

        $missing = tg_missing_channels($pdo, $bot_token, $chat_id);
        if (!$missing) {
            sendTelegramApi('answerCallbackQuery', ['callback_query_id' => $callback_id, 'text' => "✅ Verified!"]);
            sendTelegramApi('deleteMessage', ['chat_id' => $chat_id, 'message_id' => $message_id]);
            processUserRegistration($chat_id, $username, $first_name, $refer_by, $settings, $pdo);
        } else {
            sendTelegramApi('answerCallbackQuery', [
                'callback_query_id' => $callback_id,
                'text' => "❌ আগে সবগুলো চ্যানেলে জয়েন করুন!",
                'show_alert' => true
            ]);
            sendForceJoin($chat_id, $missing, $refer_by, $message_id);
        }
    }
}

// ============================================
// 🏁 RESPONSE
// ============================================
logBot("✅ Webhook Processed");
http_response_code(200);
echo "OK";
?>