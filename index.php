<?php
// একটাই ফাংশন (index.php) সব রুট চালায়, তাই সবাই একই /tmp ডেটা দেখে
$__r = $_GET['r'] ?? '';
if ($__r === 'admin')   { require __DIR__ . '/admin.php';   exit; }
if ($__r === 'install') { require __DIR__ . '/install.php'; exit; }
if ($__r === 'fix')     { require __DIR__ . '/fix.php';     exit; }

// index.php
error_reporting(0);
require_once __DIR__ . '/store.php';
if (!is_installed()) die("System not installed.");

function get_setting($key) {
    return setting_get($key);
}

function tg($method, $data) {
    $ch = curl_init("https://api.telegram.org/bot" . get_setting('bot_token') . "/$method");
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    return json_decode(curl_exec($ch), true);
}

// ==========================================
// 1. BROWSER REDIRECT HANDLERS (SUCCESS/CANCEL)
// ==========================================
if (isset($_GET['success']) && isset($_GET['transactionId']) && isset($_GET['trx_id'])) {
    $np_trx = $_GET['transactionId'];
    $our_trx = $_GET['trx_id'];
    $bot_usr = get_setting('bot_username') ?: 'OurStore';
    
    // Auto Verify via NagorikPay API
    $base_api = rtrim(get_setting('nagorik_url'), '/');
    $base_api = str_replace(['/payment/create', '/payment/verify'], '', $base_api);
    $verify_url = $base_api . '/payment/verify';

    $req = json_encode(['transaction_id' => $np_trx]);
    $ch = curl_init($verify_url);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $req);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'API-KEY: ' . trim(get_setting('nagorik_key')), 
        'Content-Type: application/json'
    ]);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    $res = json_decode(curl_exec($ch), true);
    curl_close($ch);

    if(isset($res['status']) && strtoupper($res['status']) === 'COMPLETED') {
        db_update('orders', function($o) use ($our_trx) { return $o['trx_id'] === $our_trx; }, ['status' => 'completed']);
        echo "<!DOCTYPE html><html><head><meta charset='UTF-8'><meta name='viewport' content='width=device-width, initial-scale=1.0'><title>Payment Successful</title>
        <style>
            body { margin:0; padding:0; background: #0f172a; color: #fff; font-family: 'Segoe UI', sans-serif; display: flex; align-items: center; justify-content: center; height: 100vh; overflow: hidden; }
            .glass { background: rgba(255, 255, 255, 0.03); backdrop-filter: blur(16px); border: 1px solid rgba(255, 255, 255, 0.05); border-radius: 20px; padding: 40px 30px; text-align: center; box-shadow: 0 10px 40px rgba(0, 255, 128, 0.15); max-width: 400px; width: 90%; }
            .icon { font-size: 65px; text-shadow: 0 0 25px #00e676; margin-bottom: 20px; }
            h1 { color: #00e676; font-size: 24px; margin: 0 0 10px; font-weight: 600; letter-spacing: 0.5px; text-shadow: 0 0 10px rgba(0,230,118,0.3); }
            p { color: #94a3b8; font-size: 15px; line-height: 1.6; margin-bottom: 30px; }
            .btn { display: inline-block; padding: 14px 30px; background: linear-gradient(135deg, #00e676, #00b0ff); color: #000; text-decoration: none; font-weight: 700; border-radius: 50px; box-shadow: 0 0 20px rgba(0, 230, 118, 0.4); transition: all 0.3s ease; font-size: 16px; }
            .btn:hover { box-shadow: 0 0 30px rgba(0, 230, 118, 0.6); transform: translateY(-3px); }
        </style>
        <script>setTimeout(function(){ window.location.href = 'tg://resolve?domain={$bot_usr}'; }, 4000);</script>
        </head><body>
        <div class='glass'>
            <div class='icon'>✅</div>
            <h1>পেমেন্ট সফল হয়েছে!</h1>
            <p>আপনাকে ৪ সেকেন্ডের মধ্যে স্বয়ংক্রিয়ভাবে টেলিগ্রাম বটে ফিরিয়ে নিয়ে যাওয়া হচ্ছে। দয়া করে অপেক্ষা করুন...</p>
            <a href='tg://resolve?domain={$bot_usr}' class='btn'>বটে ফিরে যান</a>
        </div></body></html>";
    } else {
        echo "<!DOCTYPE html><html><head><meta charset='UTF-8'><meta name='viewport' content='width=device-width, initial-scale=1.0'><title>Payment Failed</title>
        <style>
            body { margin:0; padding:0; background: #0f172a; color: #fff; font-family: 'Segoe UI', sans-serif; display: flex; align-items: center; justify-content: center; height: 100vh; overflow: hidden; }
            .glass { background: rgba(255, 255, 255, 0.03); backdrop-filter: blur(16px); border: 1px solid rgba(255, 255, 255, 0.05); border-radius: 20px; padding: 40px 30px; text-align: center; box-shadow: 0 10px 40px rgba(255, 0, 85, 0.15); max-width: 400px; width: 90%; }
            .icon { font-size: 65px; text-shadow: 0 0 25px #ff0055; margin-bottom: 20px; }
            h1 { color: #ff0055; font-size: 24px; margin: 0 0 10px; font-weight: 600; text-shadow: 0 0 10px rgba(255,0,85,0.3); }
            p { color: #94a3b8; font-size: 15px; line-height: 1.6; }
        </style>
        </head><body>
        <div class='glass'>
            <div class='icon'>❌</div>
            <h1>পেমেন্ট সম্পন্ন হয়নি</h1>
            <p>আপনার পেমেন্টটি এখনো পেন্ডিং আছে বা ব্যর্থ হয়েছে। দয়া করে বটে ফিরে যান।</p>
        </div></body></html>";
    }
    exit;
}

if (isset($_GET['cancel'])) {
    $bot_usr = get_setting('bot_username') ?: 'OurStore';
    echo "<!DOCTYPE html><html><head><meta charset='UTF-8'><meta name='viewport' content='width=device-width, initial-scale=1.0'><title>Payment Cancelled</title>
    <style>
        body { margin:0; padding:0; background: #0f172a; color: #fff; font-family: 'Segoe UI', sans-serif; display: flex; align-items: center; justify-content: center; height: 100vh; overflow: hidden; }
        .glass { background: rgba(255, 255, 255, 0.03); backdrop-filter: blur(16px); border: 1px solid rgba(255, 255, 255, 0.05); border-radius: 20px; padding: 40px 30px; text-align: center; box-shadow: 0 10px 40px rgba(255, 85, 0, 0.15); max-width: 400px; width: 90%; }
        .icon { font-size: 65px; text-shadow: 0 0 25px #ff5500; margin-bottom: 20px; }
        h1 { color: #ff5500; font-size: 24px; margin: 0 0 10px; font-weight: 600; text-shadow: 0 0 10px rgba(255,85,0,0.3); }
        p { color: #94a3b8; font-size: 15px; line-height: 1.6; margin-bottom: 30px; }
        .btn { display: inline-block; padding: 14px 30px; background: linear-gradient(135deg, #ff5500, #ffaa00); color: #000; text-decoration: none; font-weight: 700; border-radius: 50px; box-shadow: 0 0 20px rgba(255, 85, 0, 0.4); transition: all 0.3s ease; font-size: 16px; }
    </style>
    </head><body>
    <div class='glass'>
        <div class='icon'>⚠️</div>
        <h1>পেমেন্ট বাতিল করা হয়েছে</h1>
        <p>আপনি পেমেন্ট প্রক্রিয়াটি বাতিল করেছেন।</p>
        <a href='tg://resolve?domain={$bot_usr}' class='btn'>বটে ফিরে যান</a>
    </div></body></html>";
    exit;
}

// ==========================================
// 2. WEBHOOK: BACKGROUND AUTO DELIVERY
// ==========================================
if (isset($_GET['ng_webhook'])) {
    $input = json_decode(file_get_contents("php://input"), true);
    $trx_id = $_GET['trx_id'] ?? ($input['metadata']['trx_id'] ?? null);
    
    if($trx_id && isset($input['status']) && strtoupper($input['status']) == 'COMPLETED') {
        // pending -> completed একটি লকের ভেতরে করা হয়, তাই webhook দুইবার এলেও ফাইল একবারই যাবে
        $order = null;
        db_mutate('orders', function (&$d) use ($trx_id, &$order) {
            foreach ($d['rows'] as &$r) {
                if ($r['trx_id'] === $trx_id && $r['status'] === 'pending') {
                    $r['status'] = 'completed';
                    $order = $r;
                    break;
                }
            }
        });
        
        if($order) {
            $product = db_find('products', 'id', $order['product_id']);
            $file_url = asset_url($product['file_path']);
            
            $msg = "✅ <b>সম্মানিত গ্রাহক, আপনার পেমেন্টটি সফলভাবে গ্রহণ করা হয়েছে!</b>\n\n🛍 <b>প্রোডাক্টের নাম:</b> {$product['name']}\n\n<i>আপনার ফাইলটি নিচে প্রদান করা হলো। আমাদের সেবা গ্রহণ করার জন্য আপনাকে অসংখ্য ধন্যবাদ।</i>";
            tg('sendMessage', ['chat_id' => $order['user_id'], 'text' => $msg, 'parse_mode' => 'HTML']);
            tg('sendDocument', ['chat_id' => $order['user_id'], 'document' => $file_url]);
        }
    }
    die('OK');
}

// ==========================================
// 3. TELEGRAM BOT CORE UPDATES
// ==========================================
$update = json_decode(file_get_contents("php://input"), true);
if (!$update) exit;

$chat_id = $update['message']['chat']['id'] ?? $update['callback_query']['message']['chat']['id'];
$text = $update['message']['text'] ?? '';
$callback = $update['callback_query']['data'] ?? '';
$from = $update['message']['from'] ?? $update['callback_query']['from'];
$message_id = $update['callback_query']['message']['message_id'] ?? null;

$bot_username = get_setting('bot_username') ?: 'OurStore';
$first_name = htmlspecialchars($from['first_name'] ?? 'User');

$user = db_find('users', 'telegram_id', $chat_id);

if (!$user) {
    $ref_db_id = null;
    $referrer_chat_id = null;
    if(strpos($text, '/start ref_') === 0) {
        $referrer_chat_id = str_replace('/start ref_', '', $text);
        $ref_user = db_find('users', 'telegram_id', $referrer_chat_id);
        if($ref_user) $ref_db_id = $ref_user['id'];
    }
    
    list($user_db_id, $is_new_user) = db_insert_unique('users', 'telegram_id', $chat_id, [
        'telegram_id' => (string)$chat_id,
        'username' => $from['username'] ?? '',
        'first_name' => $from['first_name'] ?? '',
        'coins' => 0,
        'referrer_id' => $ref_db_id,
        'created_at' => date('Y-m-d H:i:s')
    ]);
    $user = ['id' => $user_db_id, 'coins' => 0];
    if (!$is_new_user) { $user = db_find('users', 'telegram_id', $chat_id); $ref_db_id = null; }

    if ($ref_db_id && $referrer_chat_id) {
        $reward = (int)get_setting('ref_reward');
        db_update('users', function($u) use ($ref_db_id) { return $u['id'] == $ref_db_id; }, function($u) use ($reward) { return ['coins' => (int)$u['coins'] + $reward]; });
        db_insert('referrals', ['user_id' => $ref_db_id, 'referred_id' => $user_db_id, 'reward' => $reward, 'created_at' => date('Y-m-d H:i:s')]);
        $ref_msg = "🎉 <b>অভিনন্দন!</b>\nআপনার রেফারেল লিংক ব্যবহার করে <b>$first_name</b> জয়েন করেছেন। আপনি <b>$reward কয়েন</b> বোনাস অর্জন করেছেন!";
        tg('sendMessage', ['chat_id' => $referrer_chat_id, 'text' => $ref_msg, 'parse_mode' => 'HTML']);
    }
}

// MAIN MENU KEYBOARD
$reply_keyboard = ['keyboard' => [
    [['text' => '🛍 প্রোডাক্ট ব্রাউজ করুন'], ['text' => '💰 আমার ওয়ালেট']],
    [['text' => '📦 আমার অর্ডারসমূহ'], ['text' => '🎁 রেফারেল ও বোনাস']],
    [['text' => '🎧 সাপোর্ট চ্যাট']]
], 'resize_keyboard' => true, 'persistent' => true];

if ($text == '/myid') {
    tg('sendMessage', ['chat_id' => $chat_id, 'text' => "আপনার Telegram ID: <code>{$from['id']}</code>", 'parse_mode' => 'HTML']);
    exit;
}

if ($text == '/start' || $text == '/menu') {
    $welcome = "আসসালামু আলাইকুম, <b>$first_name</b>।\n<b>@$bot_username</b>-এ আপনাকে স্বাগতম।\n\nআমাদের স্টোর থেকে আপনার প্রয়োজনীয় ডিজিটাল প্রোডাক্টগুলো খুব সহজেই ক্রয় করতে পারবেন। পেমেন্ট সম্পন্ন হওয়ার সাথে সাথেই অটোমেটিক ডেলিভারি সিস্টেমের মাধ্যমে আপনার প্রোডাক্টটি পেয়ে যাবেন।\n\nঅনুগ্রহ করে নিচের মেনু থেকে আপনার প্রয়োজনীয় অপশনটি নির্বাচন করুন অথবা সরাসরি কোনো প্রশ্ন থাকলে মেসেজ করুন:";
    tg('sendMessage', ['chat_id' => $chat_id, 'text' => $welcome, 'parse_mode' => 'HTML', 'reply_markup' => $reply_keyboard]);
    exit;
}

if ($text == '🛍 প্রোডাক্ট ব্রাউজ করুন') {
    $kb = [];
    foreach(db_where('categories', function($c) { return $c['status'] == 1; }) as $c) $kb[] = [['text' => '📁 ' . $c['name'], 'callback_data' => 'cat_'.$c['id']]];
    tg('sendMessage', ['chat_id' => $chat_id, 'text' => "<b>আমাদের ক্যাটাগরিসমূহ:</b>\nঅনুগ্রহ করে আপনার কাঙ্ক্ষিত ক্যাটাগরি নির্বাচন করুন:", 'parse_mode' => 'HTML', 'reply_markup' => ['inline_keyboard' => $kb]]);
    exit;
}

if ($text == '💰 আমার ওয়ালেট') {
    $msg = "💰 <b>আপনার ওয়ালেট প্রোফাইল</b>\n\nআপনার বর্তমান ব্যালেন্স: <b>{$user['coins']} Coins</b>\n\n<i>যেকোনো সহায়তার জন্য আমাদের সাপোর্ট সেন্টারে যোগাযোগ করতে পারেন।</i>";
    tg('sendMessage', ['chat_id' => $chat_id, 'text' => $msg, 'parse_mode' => 'HTML', 'reply_markup' => $reply_keyboard]);
    exit;
}

if ($text == '📦 আমার অর্ডারসমূহ') {
    $orders = array_slice(array_reverse(db_where('orders', function($o) use ($chat_id) { return (string)$o['user_id'] === (string)$chat_id; })), 0, 5);
    
    if(!$orders) {
        $msg = "📦 <b>আপনার কোনো পূর্ববর্তী অর্ডার পাওয়া যায়নি।</b>";
    } else {
        $msg = "📦 <b>আপনার সর্বশেষ ৫টি অর্ডারের তালিকা:</b>\n\n";
        foreach($orders as $o) {
            $o_prod = db_find('products', 'id', $o['product_id']);
            $p_name = $o_prod ? $o_prod['name'] : 'Unknown Product';
            $status_map = ['completed' => '✅ সম্পন্ন হয়েছে', 'review' => '🔎 যাচাই চলছে', 'rejected' => '❌ বাতিল', 'awaiting_trx' => '✍️ TrxID এর অপেক্ষায়'];
            $status = $status_map[$o['status']] ?? '⏳ পেন্ডিং অবস্থায় আছে';
            $msg .= "🔹 <b>{$p_name}</b>\nপেমেন্ট মেথড: " . strtoupper($o['method']) . " | স্ট্যাটাস: $status\n\n";
        }
    }
    tg('sendMessage', ['chat_id' => $chat_id, 'text' => $msg, 'parse_mode' => 'HTML', 'reply_markup' => $reply_keyboard]);
    exit;
}

if ($text == '🎁 রেফারেল ও বোনাস') {
    $ref_link = "https://t.me/" . $bot_username . "?start=ref_" . $chat_id;
    $msg = "🎁 <b>রেফারেল ও রিওয়ার্ড প্রোগ্রাম</b>\n\nআপনার বন্ধুদের আমন্ত্রণ জানান এবং প্রতিটি সফল রেফারেলের জন্য অর্জন করুন <b>" . get_setting('ref_reward') . " কয়েন!</b>\n\n<b>আপনার ইউনিক রেফারেল লিংক:</b>\n<code>$ref_link</code>";
    tg('sendMessage', ['chat_id' => $chat_id, 'text' => $msg, 'parse_mode' => 'HTML', 'reply_markup' => $reply_keyboard]);
    exit;
}

if ($text == '🎧 সাপোর্ট চ্যাট') {
    $msg = "🎧 <b>সাপোর্ট সেন্টার</b>\n\nযেকোনো বিষয়ে সহায়তা পেতে সরাসরি এখানে আপনার মেসেজটি টাইপ করুন। আমি ইয়াসমিন, আপনার সেবায় নিয়োজিত আছি।";
    tg('sendMessage', ['chat_id' => $chat_id, 'text' => $msg, 'parse_mode' => 'HTML', 'reply_markup' => $reply_keyboard]);
    exit;
}

// ==========================================
// 4. INLINE BUTTON HANDLERS
// ==========================================
if ($callback) {
    tg('answerCallbackQuery', ['callback_query_id' => $update['callback_query']['id']]);
    
    if (strpos($callback, 'cat_') === 0) {
        $cid = explode('_', $callback)[1];
        $kb = [];
        foreach(db_where('products', function($p) use ($cid) { return (string)$p['category_id'] === (string)$cid && $p['status'] == 1; }) as $p) $kb[] = [['text' => '📦 ' . $p['name'] . " - ৳" . $p['price'], 'callback_data' => 'prod_'.$p['id']]];
        tg('editMessageText', ['chat_id' => $chat_id, 'message_id' => $message_id, 'text' => "<b>অ্যাভেইলেবল প্রোডাক্টসমূহ:</b>\nবিস্তারিত দেখতে নির্দিষ্ট প্রোডাক্ট নির্বাচন করুন:", 'parse_mode' => 'HTML', 'reply_markup' => ['inline_keyboard' => $kb]]);
    }
    
    elseif (strpos($callback, 'prod_') === 0) {
        $pid = explode('_', $callback)[1];
        $p = db_find('products', 'id', $pid);
        if (!$p) exit;
        
        $msg = "🌟 <b>{$p['name']}</b>\n\n📝 <b>বিস্তারিত বিবরণ:</b>\n<i>" . htmlspecialchars($p['description']) . "</i>\n\n💰 <b>মূল্য:</b> ৳{$p['price']}\n🪙 <b>কয়েন মূল্য:</b> {$p['coin_price']} Coins";
        $kb = ['inline_keyboard' => [
            [['text' => '💳 বিকাশ/নগদ দিয়ে ক্রয় করুন', 'callback_data' => 'buyn_'.$p['id']]],
            [['text' => '🪙 কয়েন দিয়ে ক্রয় করুন', 'callback_data' => 'buyc_'.$p['id']]],
            [['text' => '🔙 ক্যাটাগরিতে ফিরে যান', 'callback_data' => 'cat_'.$p['category_id']]]
        ]];
        
        tg('deleteMessage', ['chat_id' => $chat_id, 'message_id' => $message_id]);
        if ($p['image_path']) {
            tg('sendPhoto', ['chat_id' => $chat_id, 'photo' => asset_url($p['image_path']), 'caption' => $msg, 'parse_mode' => 'HTML', 'reply_markup' => $kb]);
        } else {
            tg('sendMessage', ['chat_id' => $chat_id, 'text' => $msg, 'parse_mode' => 'HTML', 'reply_markup' => $kb]);
        }
    }
    
    // =======================================
    // 💳 NAGORIKPAY API CALL
    // =======================================
    elseif (strpos($callback, 'buyn_') === 0) {
        $pid = explode('_', $callback)[1];
        $p = db_find('products', 'id', $pid);
        if (!$p) exit;

        // ---- Emonpay: দামের সাথে মিলে যাওয়া লিংক (Settings → Emonpay Links) ----
        $emon_url = emon_link_for($p['price']);
        if ($emon_url) {
            $trx_id = uniqid('EMN_');
            db_insert('orders', ['trx_id' => $trx_id, 'user_id' => (string)$chat_id, 'product_id' => (int)$pid, 'amount' => $p['price'], 'method' => 'emonpay', 'status' => 'pending', 'created_at' => date('Y-m-d H:i:s')]);
            $msg = "🧾 <b>পেমেন্ট ইনভয়েস তৈরি হয়েছে</b>\n\n<b>প্রোডাক্ট:</b> " . htmlspecialchars($p['name']) . "\n<b>অ্যামাউন্ট:</b> ৳{$p['price']}\n\n১) নিচের <b>Pay Now</b> বাটনে ক্লিক করে ঠিক <b>৳{$p['price']}</b> পেমেন্ট করুন।\n২) পেমেন্ট শেষে <b>“আমি পেমেন্ট করেছি”</b> বাটনে চাপ দিয়ে আপনার <b>TrxID</b> পাঠান।\n৩) অ্যাডমিন যাচাই করলেই ফাইল পেয়ে যাবেন।";
            $kb = ['inline_keyboard' => [
                [['text' => '🔗 পেমেন্ট করুন (Pay Now)', 'url' => $emon_url]],
                [['text' => '✅ আমি পেমেন্ট করেছি', 'callback_data' => 'paid_' . $trx_id]]
            ]];
            tg('sendMessage', ['chat_id' => $chat_id, 'text' => $msg, 'parse_mode' => 'HTML', 'reply_markup' => $kb]);
            exit;
        }
        
        $wait_msg = tg('sendMessage', ['chat_id' => $chat_id, 'text' => "⏳ <i>আপনার পেমেন্ট ইনভয়েস তৈরি করা হচ্ছে, অনুগ্রহ করে সাময়িক সময় অপেক্ষা করুন...</i>", 'parse_mode' => 'HTML']);
        $wait_id = $wait_msg['result']['message_id'] ?? null;

        $trx_id = uniqid('TRX_');
        db_insert('orders', ['trx_id' => $trx_id, 'user_id' => (string)$chat_id, 'product_id' => (int)$pid, 'amount' => $p['price'], 'method' => 'nagorikpay', 'status' => 'pending', 'created_at' => date('Y-m-d H:i:s')]);
        
        $base_api = rtrim(get_setting('nagorik_url'), '/');
        $base_api = str_replace(['/payment/create', '/payment/verify'], '', $base_api);
        $create_url = $base_api . '/payment/create';
        
        $bot_url = rtrim(get_setting('bot_url'), '/');
        $clean_name = preg_replace('/[^a-zA-Z0-9\s]/', '', $first_name);
        if(empty(trim($clean_name))) $clean_name = 'Customer';

        $req = [
            'cus_name' => $clean_name,
            'cus_email' => 'user@gmail.com',
            'amount' => $p['price'],
            'success_url' => $bot_url . '/index.php?success=1&trx_id=' . $trx_id,
            'cancel_url' => $bot_url . '/index.php?cancel=1',
            'webhook_url' => $bot_url . '/index.php?ng_webhook=1&trx_id=' . $trx_id,
            'metadata' => ['trx_id' => $trx_id]
        ];

        $ch = curl_init($create_url);
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($req)); 
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'API-KEY: ' . trim(get_setting('nagorik_key')),
            'Content-Type: application/json'
        ]);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        $res_raw = curl_exec($ch);
        curl_close($ch);
        
        $res = json_decode($res_raw, true);
        if($wait_id) tg('deleteMessage', ['chat_id' => $chat_id, 'message_id' => $wait_id]);

        if(isset($res['payment_url'])) {
            $msg = "✅ <b>আপনার ইনভয়েস সফলভাবে তৈরি হয়েছে!</b>\n\n<b>প্রোডাক্ট:</b> {$p['name']}\n<b>অ্যামাউন্ট:</b> ৳{$p['price']}\n\n⚠️ <i>পেমেন্ট সম্পন্ন করে ব্রাউজারে সাকসেস পেজ দেখার পর নিচের '✅ পেমেন্ট ভেরিফাই করুন' বাটনে ক্লিক করলে প্রোডাক্ট ফাইলটি স্বয়ংক্রিয়ভাবে প্রদান করা হবে।</i>";
            
            $kb = ['inline_keyboard' => [
                [['text' => '🔗 পেমেন্ট করুন (Pay Now)', 'url' => $res['payment_url']]],
                [['text' => '✅ পেমেন্ট ভেরিফাই করুন', 'callback_data' => 'verify_' . $trx_id]]
            ]];
            tg('sendMessage', ['chat_id' => $chat_id, 'text' => $msg, 'parse_mode' => 'HTML', 'reply_markup' => $kb]);
        } 
        else {
            $api_error_message = $res['message'] ?? 'Unknown Error';
            $err_msg = "❌ <b>দুঃখিত, পেমেন্ট গেটওয়েতে সাময়িক সমস্যা দেখা দিয়েছে।</b>\n\n<b>ত্রুটি:</b> <code>$api_error_message</code>";
            tg('sendMessage', ['chat_id' => $chat_id, 'text' => $err_msg, 'parse_mode' => 'HTML']);
        }
    }

    // =======================================
    // 🔍 MANUAL VERIFY BUTTON SYSTEM
    // =======================================
    elseif (strpos($callback, 'verify_') === 0) {
        $trx_id = str_replace('verify_', '', $callback);
        
        $order = db_find('orders', 'trx_id', $trx_id);

        if ($order && $order['status'] == 'completed') {
            $product = db_find('products', 'id', $order['product_id']);
            $file_url = asset_url($product['file_path']);

            $msg = "✅ <b>সম্মানিত গ্রাহক, আপনার পেমেন্টটি সফলভাবে রিসিভ হয়েছে!</b>\n\n🛍 <b>প্রোডাক্ট:</b> {$product['name']}";
            
            tg('deleteMessage', ['chat_id' => $chat_id, 'message_id' => $message_id]); 
            tg('sendMessage', ['chat_id' => $chat_id, 'text' => $msg, 'parse_mode' => 'HTML']);
            tg('sendDocument', ['chat_id' => $chat_id, 'document' => $file_url]);
        } else {
            tg('answerCallbackQuery', [
                'callback_query_id' => $update['callback_query']['id'], 
                'text' => "❌ আপনার পেমেন্ট এখনো সম্পন্ন হয়নি। পেমেন্ট সম্পূর্ণ করার পর ব্রাউজারে 'Success' মেসেজ দেখে তারপর এই বাটনে ক্লিক করুন।", 
                'show_alert' => true
            ]);
        }
    }
    
    // ---- ইউজার "আমি পেমেন্ট করেছি" চাপল → TrxID চাইব ----
    elseif (strpos($callback, 'paid_') === 0) {
        $trx = substr($callback, 5);
        $o = db_find('orders', 'trx_id', $trx);
        if (!$o || (string)$o['user_id'] !== (string)$chat_id || $o['method'] !== 'emonpay') exit;
        if (in_array($o['status'], ['review', 'completed', 'rejected'])) {
            tg('answerCallbackQuery', ['callback_query_id' => $update['callback_query']['id'], 'text' => "এই অর্ডারের TrxID আগেই জমা দেওয়া হয়েছে।", 'show_alert' => true]);
            exit;
        }
        // একসাথে একটাই অর্ডার TrxID এর অপেক্ষায় থাকবে
        db_update('orders', function($r) use ($chat_id) { return (string)$r['user_id'] === (string)$chat_id && $r['status'] === 'awaiting_trx'; }, ['status' => 'pending']);
        db_update('orders', function($r) use ($trx) { return $r['trx_id'] === $trx; }, ['status' => 'awaiting_trx', 'awaiting_at' => time()]);
        tg('sendMessage', ['chat_id' => $chat_id, 'parse_mode' => 'HTML', 'text' => "✍️ পেমেন্টের পর bKash/Nagad থেকে পাওয়া <b>Transaction ID (TrxID)</b> এখন এই চ্যাটে লিখে পাঠান।\n\nউদাহরণ: <code>BK12AB34CD</code>"]);
    }

    // ---- অ্যাডমিন টেলিগ্রাম থেকেই Approve / Reject ----
    elseif (strpos($callback, 'apv_') === 0 || strpos($callback, 'rej_') === 0) {
        $admin_tg = trim((string)get_setting('admin_tg_id'));
        if ($admin_tg === '' || (string)$from['id'] !== $admin_tg) {
            tg('answerCallbackQuery', ['callback_query_id' => $update['callback_query']['id'], 'text' => "আপনি অ্যাডমিন নন।", 'show_alert' => true]);
            exit;
        }
        $approve = strpos($callback, 'apv_') === 0;
        list($ok, $state) = order_decide(substr($callback, 4), $approve);
        $note = $ok ? ($approve ? "✅ অ্যাপ্রুভ করা হয়েছে — ফাইল পাঠানো হয়েছে।" : "❌ রিজেক্ট করা হয়েছে।") : "⚠️ এই অর্ডার আর review অবস্থায় নেই (বর্তমান: $state)।";
        tg('editMessageReplyMarkup', ['chat_id' => $chat_id, 'message_id' => $message_id, 'reply_markup' => ['inline_keyboard' => []]]);
        tg('sendMessage', ['chat_id' => $chat_id, 'text' => $note]);
    }

    elseif (strpos($callback, 'buyc_') === 0) {
        $pid = explode('_', $callback)[1];
        $p = db_find('products', 'id', $pid);
        if (!$p) exit;
        
        // ব্যালেন্স চেক ও কয়েন কাটা একই লকে — দুইবার ট্যাপ করলেও ব্যালেন্স মাইনাসে যাবে না
        $paid = false;
        $cost = (int)$p['coin_price'];
        db_mutate('users', function (&$d) use ($user, $cost, &$paid) {
            foreach ($d['rows'] as &$r) {
                if ($r['id'] == $user['id'] && (int)$r['coins'] >= $cost) { $r['coins'] = (int)$r['coins'] - $cost; $paid = true; break; }
            }
        });
        if ($paid) {
            db_insert('orders', ['trx_id' => uniqid('C_'), 'user_id' => (string)$chat_id, 'product_id' => (int)$pid, 'amount' => $p['coin_price'], 'method' => 'coins', 'status' => 'completed', 'created_at' => date('Y-m-d H:i:s')]);
                
            $msg = "✅ <b>কয়েন পেমেন্ট সফলভাবে সম্পন্ন হয়েছে!</b>\n\n🛍 <b>প্রোডাক্ট:</b> {$p['name']}";
            tg('sendMessage', ['chat_id' => $chat_id, 'text' => $msg, 'parse_mode' => 'HTML']);
            tg('sendDocument', ['chat_id' => $chat_id, 'document' => asset_url($p['file_path'])]);
        } else {
            tg('answerCallbackQuery', ['callback_query_id' => $update['callback_query']['id'], 'text' => "❌ দুঃখিত, আপনার ওয়ালেটে পর্যাপ্ত কয়েন নেই।", 'show_alert' => true]);
        }
    }
    exit;
}

// ==========================================
// 4.5 USER TrxID SUBMIT (Emonpay)
// ==========================================
if ($text !== '' && preg_match('/^(?=.*\d)[A-Za-z0-9]{6,32}$/', trim($text))) {
    $awaiting = db_where('orders', function($o) use ($chat_id) {
        return (string)$o['user_id'] === (string)$chat_id && $o['status'] === 'awaiting_trx' && (time() - (int)($o['awaiting_at'] ?? 0)) < 10800;
    });
    if ($awaiting) {
        $ord = end($awaiting);
        $user_trx = strtoupper(trim($text));

        $dup = db_where('orders', function($x) use ($user_trx) {
            return isset($x['user_trx']) && strtoupper($x['user_trx']) === $user_trx && in_array($x['status'], ['review', 'completed']);
        });
        if ($dup) {
            tg('sendMessage', ['chat_id' => $chat_id, 'text' => "❌ এই TrxID আগেই ব্যবহার/জমা করা হয়েছে। সঠিক TrxID পাঠান।"]);
            exit;
        }

        $moved = false;
        db_mutate('orders', function (&$d) use ($ord, $user_trx, &$moved) {
            foreach ($d['rows'] as &$r) {
                if ($r['trx_id'] === $ord['trx_id'] && $r['status'] === 'awaiting_trx') {
                    $r['status'] = 'review'; $r['user_trx'] = $user_trx; $r['submitted_at'] = date('Y-m-d H:i:s');
                    $moved = true; break;
                }
            }
        });
        if ($moved) {
            tg('sendMessage', ['chat_id' => $chat_id, 'parse_mode' => 'HTML', 'text' => "✅ আপনার TrxID <code>$user_trx</code> জমা নেওয়া হয়েছে।\nঅ্যাডমিন যাচাই করলেই ফাইল পেয়ে যাবেন।"]);

            $admin_tg = trim((string)get_setting('admin_tg_id'));
            if ($admin_tg !== '') {
                $prod = db_find('products', 'id', $ord['product_id']);
                $uname = $from['username'] ?? '';
                $amsg = "🔔 <b>নতুন পেমেন্ট যাচাইয়ের অনুরোধ</b>\n\n👤 <b>ইউজার:</b> " . htmlspecialchars($from['first_name'] ?? 'User') . ($uname ? " (@$uname)" : '') . "\n🆔 <code>$chat_id</code>\n🛍 <b>প্রোডাক্ট:</b> " . htmlspecialchars($prod['name'] ?? '-') . "\n💰 <b>অ্যামাউন্ট:</b> ৳{$ord['amount']}\n🔖 <b>TrxID:</b> <code>$user_trx</code>\n\n<i>Emonpay/bKash/Nagad এ অ্যামাউন্ট ও TrxID মিলিয়ে নিন।</i>";
                tg('sendMessage', ['chat_id' => $admin_tg, 'text' => $amsg, 'parse_mode' => 'HTML', 'reply_markup' => ['inline_keyboard' => [[
                    ['text' => '✅ Approve', 'callback_data' => 'apv_' . $ord['trx_id']],
                    ['text' => '❌ Reject', 'callback_data' => 'rej_' . $ord['trx_id']]
                ]]]]);
            }
        }
        exit;
    }
}

// ==========================================
// 5. AI CHAT INTEGRATION (OpenRouter)
// ==========================================
$menu_commands = ['🛍 প্রোডাক্ট ব্রাউজ করুন', '💰 আমার ওয়ালেট', '📦 আমার অর্ডারসমূহ', '🎁 রেফারেল ও বোনাস', '🎧 সাপোর্ট চ্যাট'];

if ($text && strpos($text, '/') !== 0 && !in_array($text, $menu_commands) && get_setting('ai_enabled') == '1') {
    // Typing Action for Wobble effect
    tg('sendChatAction', ['chat_id' => $chat_id, 'action' => 'typing']);
    
    $db_products = "";
    foreach(array_slice(db_where('products', function($p) { return $p['status'] == 1; }), 0, 30) as $p) {
        $db_products .= "ID: {$p['id']} | Product: {$p['name']} | Price: ৳{$p['price']}\n";
    }
    
    $api_key = env('GEMINI_API_KEY') ?: get_setting('gemini_key');
    $model = trim((string)get_setting('ai_model'));
    if ($model === '' || strpos($model, '/') !== false) $model = 'gemini-flash-latest'; // পুরনো OpenRouter নাম থাকলে ডিফল্ট
    
    $enhanced_prompt = "You are Yesmin (ইয়াসমিন), a real human girl working as a professional customer support representative for @$bot_username. 
STRICT RULES:
1. YOU ARE NOT AN AI. You are a real human girl. Never mention AI, virtual assistant, bot, or language model.
2. Chat exactly like a polite Bengali customer support girl typing on Telegram. Use natural Bengali or Banglish. Be professional, helpful, and sweet, but NOT flirty. Address the user respectfully using 'bhaiya' or 'apni'.
3. DO NOT use ANY markdown formatting (*, **, #). Do NOT use bullet points or numbered lists.
4. Keep messages short, helpful, and natural. Occasional natural typos or lack of punctuation are encouraged to look 100% human.
5. If someone asks how to host, buy hosting, or setup hosting, reply EXACTLY with this sentence and nothing else: 'bhaiya hosting nite chaile chaihost.com theke nite paren, eta best. kivabe niben ei video ta dekhte paren: https://youtu.be/ZYL-3smG4_Q?t=69&si=3HOYpYc1GRutmvJc'
6. Sell our products to the user. Our products list:
$db_products

7. CRITICAL ACTION: If the user agrees to buy a specific product, or explicitly asks to buy a product from the list, you MUST include this exact tag anywhere in your reply: [BUY_ID_X] (replace X with the exact ID number from the product list). Example: 'ji bhaiya, ami link dicchi, ekhnei order korte parben [BUY_ID_5]'";
    
    $req = [
        'systemInstruction' => ['parts' => [['text' => $enhanced_prompt]]],
        'contents' => [['role' => 'user', 'parts' => [['text' => $text]]]],
        'generationConfig' => ['temperature' => 0.9, 'maxOutputTokens' => 1024]
    ];

    $ch = curl_init("https://generativelanguage.googleapis.com/v1beta/models/" . rawurlencode($model) . ":generateContent");
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($req));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ["x-goog-api-key: $api_key", "Content-Type: application/json"]);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 8);
    curl_setopt($ch, CURLOPT_TIMEOUT, 9);
    $res = json_decode((string)curl_exec($ch), true);
    curl_close($ch);

    $reply = '';
    foreach (($res['candidates'][0]['content']['parts'] ?? []) as $part) {
        if (empty($part['thought'])) $reply .= $part['text'] ?? '';
    }
    $reply = trim($reply) !== '' ? $reply : "bhaiya ektu pore sms den, net ektu prb korche amr ekhne";
    $reply = str_replace(['**', '*'], '', $reply);
    
    // Command parser for auto product buy option
    if (preg_match('/\[BUY_ID_(\d+)\]/', $reply, $matches)) {
        $pid = $matches[1];
        $reply = trim(str_replace($matches[0], '', $reply));
        
        if (!empty($reply)) {
            tg('sendMessage', ['chat_id' => $chat_id, 'text' => $reply]);
        }
        
        $p = db_find('products', 'id', $pid);
        
        if ($p) {
            $msg = "🌟 <b>{$p['name']}</b>\n\n📝 <b>বিস্তারিত বিবরণ:</b>\n<i>" . htmlspecialchars($p['description']) . "</i>\n\n💰 <b>মূল্য:</b> ৳{$p['price']}\n🪙 <b>কয়েন মূল্য:</b> {$p['coin_price']} Coins";
            $kb = ['inline_keyboard' => [
                [['text' => '💳 বিকাশ/নগদ দিয়ে ক্রয় করুন', 'callback_data' => 'buyn_'.$p['id']]],
                [['text' => '🪙 কয়েন দিয়ে ক্রয় করুন', 'callback_data' => 'buyc_'.$p['id']]]
            ]];
            if ($p['image_path']) {
                tg('sendPhoto', ['chat_id' => $chat_id, 'photo' => asset_url($p['image_path']), 'caption' => $msg, 'parse_mode' => 'HTML', 'reply_markup' => $kb]);
            } else {
                tg('sendMessage', ['chat_id' => $chat_id, 'text' => $msg, 'parse_mode' => 'HTML', 'reply_markup' => $kb]);
            }
        }
    } else {
        tg('sendMessage', ['chat_id' => $chat_id, 'text' => $reply]);
    }
}
?>
