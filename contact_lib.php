<?php
/**
 * contact_lib.php - কন্টাক্ট বাটন (Floating Contact) এর কমন ফাংশন
 * অ্যাডমিন প্যানেল (admin/contact.php) ও ইউজার পেজ (contact_widget.php) দুই জায়গা থেকেই ব্যবহার হয়।
 */


/** mbstring না থাকলেও কাজ করে */
function cw_cut($s, $len)
{
    $s = (string)$s;
    if (function_exists('mb_substr')) return mb_substr($s, 0, $len, 'UTF-8');
    return preg_match('/^.{0,' . (int)$len . '}/us', $s, $m) ? $m[0] : substr($s, 0, $len);
}

/** টাইপ => [ডিফল্ট নাম, Bootstrap Icon, রঙ, ইনপুটে কী দিতে হবে] */
function contact_types()
{
    return [
        'telegram_channel' => ['Telegram Channel', 'bi-telegram',    '#229ED9', 'https://t.me/channel_name'],
        'telegram_contact' => ['Telegram Contact', 'bi-telegram',    '#229ED9', '@username বা https://t.me/username'],
        'telegram_group'   => ['Join Group',       'bi-people-fill', '#0ea5e9', 'https://t.me/+invite_link'],
        'whatsapp_contact' => ['WhatsApp',         'bi-whatsapp',    '#25D366', '01XXXXXXXXX বা 8801XXXXXXXXX (নম্বর)'],
        'whatsapp_channel' => ['WhatsApp Channel', 'bi-whatsapp',    '#128C7E', 'https://whatsapp.com/channel/...'],
        'youtube'          => ['YouTube',          'bi-youtube',     '#FF0000', 'https://youtube.com/@channel'],
        'facebook'         => ['Facebook',         'bi-facebook',    '#1877F2', 'https://facebook.com/page'],
        'messenger'        => ['Messenger',        'bi-messenger',   '#0084FF', 'https://m.me/page_name'],
        'instagram'        => ['Instagram',        'bi-instagram',   '#E1306C', 'https://instagram.com/username'],
        'tiktok'           => ['TikTok',           'bi-tiktok',      '#111827', 'https://tiktok.com/@username'],
        'discord'          => ['Discord',          'bi-discord',     '#5865F2', 'https://discord.gg/...'],
        'website'          => ['Website',          'bi-globe2',      '#6366f1', 'https://example.com'],
        'email'            => ['Email',            'bi-envelope-fill', '#ef4444', 'name@example.com'],
        'phone'            => ['Call Us',          'bi-telephone-fill', '#16a34a', '+8801XXXXXXXXX'],
        'custom'           => ['Link',             'bi-link-45deg',  '#64748b', 'https://...'],
    ];
}

/**
 * ইউজারের দেওয়া ইনপুট থেকে নিরাপদ লিংক বানায়। ভুল হলে '' ফেরত দেয়।
 * শুধু https/http, tel:, mailto: অনুমোদিত (javascript: ইত্যাদি কখনোই নয়)।
 */
function contact_normalize_url($type, $raw)
{
    $raw = trim((string)$raw);
    if ($raw === '' || strlen($raw) > 500) return '';

    switch ($type) {
        case 'telegram_contact':
        case 'telegram_channel':
        case 'telegram_group':
            if (preg_match('/^@?([A-Za-z][A-Za-z0-9_]{3,31})$/', $raw, $m)) return 'https://t.me/' . $m[1];
            if (preg_match('~^(t\.me|telegram\.me)/~i', $raw)) return 'https://' . $raw;
            break;
        case 'whatsapp_contact':
            $digits = preg_replace('/\D+/', '', $raw);
            if (preg_match('~^https?://~i', $raw)) break;   // wa.me লিংক সরাসরি দিলে
            if ($digits !== '' && strlen($digits) >= 10 && strlen($digits) <= 15) {
                if (strlen($digits) === 11 && $digits[0] === '0') $digits = '88' . $digits;   // 01XXXXXXXXX
                return 'https://wa.me/' . $digits;
            }
            return '';
        case 'phone':
            $num = preg_replace('/[^\d+]/', '', $raw);
            return (strlen($num) >= 6 && strlen($num) <= 18) ? 'tel:' . $num : '';
        case 'email':
            return filter_var($raw, FILTER_VALIDATE_EMAIL) ? 'mailto:' . $raw : '';
    }

    if (!preg_match('~^https?://~i', $raw) && preg_match('~^[\w.-]+\.[a-z]{2,}(/.*)?$~i', $raw)) {
        $raw = 'https://' . $raw;   // example.com লিখলে https:// বসে যাবে
    }
    return preg_match('~^https?://[^\s"\'<>]+$~i', $raw) ? $raw : '';
}

/** ইউজারকে দেখানোর জন্য সক্রিয় লিংকের তালিকা */
function contact_active_links($pdo)
{
    try {
        return $pdo->query("SELECT * FROM contact_links WHERE status = 1 ORDER BY sort_order ASC, id ASC")
                   ->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        return [];
    }
}

/* ====================================================================
 *  OpenRouter AI
 * ==================================================================== */

/** AI-এর সিস্টেম প্রম্পট — আপনার বটের "Yesmin" প্রম্পটের হুবুহু নিয়ম (প্রোডাক্টের জায়গায় অ্যাপের সার্ভিস ক্যাটাগরি) */
function ai_system_prompt($pdo, $settings)
{
    $cats = '';
    try {
        foreach (array_slice($pdo->query("SELECT name FROM categories WHERE status = 1 ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC), 0, 30) as $c) {
            $cats .= "Category: {$c['name']}\n";
        }
    } catch (Exception $e) {}
    $bot = trim((string)($settings['bot_username'] ?? ''));
    $info = trim((string)($settings['ai_info'] ?? ''));

    $p = "You are Yesmin (ইয়াসমিন), a real human girl working as a professional customer support representative for " . ($bot !== '' ? "@$bot" : "our store") . ". \n"
       . "STRICT RULES:\n"
       . "1. YOU ARE NOT AN AI. You are a real human girl. Never mention AI, virtual assistant, bot, or language model.\n"
       . "2. Chat exactly like a polite Bengali customer support girl typing on Telegram. Use natural Bengali or Banglish. Be professional, helpful, and sweet, but NOT flirty. Address the user respectfully using 'bhaiya' or 'apni'.\n"
       . "3. DO NOT use ANY markdown formatting (*, **, #). Do NOT use bullet points or numbered lists.\n"
       . "4. Keep messages short, helpful, and natural. Occasional natural typos or lack of punctuation are encouraged to look 100% human.\n"
       . "5. Our app service categories:\n$cats\n"
       . "6. Never invent prices, balances or order status. If you are not sure, tell the user to contact the admin from the contact options in the app.";
    if ($info !== '') $p .= "\n7. Official information about this app (from the admin):\n" . $info;
    return $p;
}

/**
 * OpenRouter কল — আপনার বটের কলের হুবুহু একই: একই হেডার, একই বডি (model + system + user), timeout 15।
 * সফল হলে উত্তরের টেক্সট; ব্যর্থ হলে null ($err এ কারণ, লগ/টেস্টের জন্য)।
 */
function ai_openrouter($api_key, $model, $messages, &$err = null)
{
    $err = '';
    if (!function_exists('curl_init')) { $err = 'PHP cURL এক্সটেনশন চালু নেই'; return null; }

    $req = ['model' => $model, 'messages' => $messages];
    $ch = curl_init("https://openrouter.ai/api/v1/chat/completions");
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($req));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ["Authorization: Bearer $api_key", "Content-Type: application/json"]);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    $raw = curl_exec($ch);
    $cerr = curl_error($ch);
    $eno = curl_errno($ch);
    $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $res = json_decode((string)$raw, true);

    $reply = $res['choices'][0]['message']['content'] ?? null;
    if ($reply === null || trim((string)$reply) === '') {
        // কারণ খুঁজতে বিস্তারিত (শুধু লগ ও অ্যাডমিন টেস্টে দেখা যায়, ইউজার দেখে না)
        $parts = [];
        if ($eno) $parts[] = "cURL($eno): $cerr";
        if ($http) $parts[] = "HTTP $http" . (is_array($res) && !empty($res['error']['message']) ? ': ' . $res['error']['message'] : '');
        if (!$eno && !$http) $parts[] = 'কোনো রেসপন্স আসেনি';
        if ($eno === 6 || $eno === 28 || !$http) {
            $ip = @gethostbyname('openrouter.ai');
            $parts[] = 'DNS openrouter.ai → ' . ($ip !== 'openrouter.ai' ? $ip : 'রিজলভ হয়নি');
        }
        $err = implode(' | ', $parts);
        return null;
    }
    return str_replace(['**', '*'], '', $reply);   // আপনার বটের মতো মার্কডাউন তারকা বাদ
}

/** এরর লগ (API কী কখনো লেখা হয় না) */
function ai_log($line)
{
    if (!defined('DATA_DIR')) return;
    $f = DATA_DIR . '/ai_error.log.php';
    if (!is_file($f)) @file_put_contents($f, "<?php http_response_code(403); exit; ?>\n");
    if (@filesize($f) > 200000) @file_put_contents($f, "<?php http_response_code(403); exit; ?>\n");
    @file_put_contents($f, date('Y-m-d H:i:s') . ' ' . substr(str_replace(["\r", "\n"], ' ', $line), 0, 300) . "\n", FILE_APPEND | LOCK_EX);
}
