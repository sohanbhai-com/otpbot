<?php
/**
 * config.php - System Configuration (File Database Edition)
 * Developed by Team Sohan
 * Telegram: https://t.me/8801613535039
 *
 * No MySQL needed. All data is stored inside the /data folder.
 */

// Folder where all data is saved (users, orders, deposits, settings, logs ...)
if (!defined('DATA_DIR')) {
    define('DATA_DIR', getenv('DATA_DIR') ?: __DIR__ . '/data');
}

require_once __DIR__ . '/filedb.php';
require_once __DIR__ . '/telegram.php';

$is_installed = false;
$pdo = null;   // kept as $pdo so every existing page works unchanged

try {
    $pdo = new FileDB(DATA_DIR);
    $is_installed = $pdo->isInstalled();
} catch (Exception $e) {
    $pdo = null;
    $is_installed = false;
}

if ($is_installed) {
    try {
        // একবারই চলবে: আগের Gateway, Redeem Code ও Milestone ডেটা ডিলিট
        $flag = DATA_DIR . '/.cleanup_v2_done';
        if (!is_file($flag) && ($fh = @fopen($flag, 'x'))) {
            fclose($fh);
            foreach (['gateways', 'redeem_codes', 'user_redeems', 'milestones', 'user_milestones'] as $t) {
                $pdo->truncate($t);
            }
        }
        // পুরোনো একক Force Join চ্যানেলকে নতুন লিস্টে আনা
        $old = trim((string)$pdo->query("SELECT force_channel FROM settings WHERE id = 1")->fetchColumn());
        if ($old !== '') {
            $cid = tg_normalize_channel($old);
            if ($cid !== '' && strtolower($cid) !== '@telegram') {
                $link = $cid[0] === '@' ? 'https://t.me/' . substr($cid, 1) : '';
                try {
                    $pdo->prepare("INSERT INTO channels (chat_id, title, link, status) VALUES (?, ?, ?, 1)")
                        ->execute([$cid, $cid, $link]);
                } catch (Exception $e) { /* আগে থেকেই আছে */ }
            }
            $pdo->exec("UPDATE settings SET force_channel = '' WHERE id = 1");
        }
    } catch (Exception $e) {
        error_log('Migration: ' . $e->getMessage());
    }
}

/**
 * Make sure a user row exists for this chat_id (auto-register).
 * Used by the Mini App so it opens even if the person never pressed /start.
 */
function ensure_user($pdo, $chat_id, $first_name = '', $username = '', $balance = '0.00')
{
    $chat_id = trim((string)$chat_id);
    if ($chat_id === '') return false;

    $st = $pdo->prepare("SELECT * FROM users WHERE chat_id = ?");
    $st->execute([$chat_id]);
    $u = $st->fetch(PDO::FETCH_ASSOC);
    if ($u) return $u;

    try {
        $ins = $pdo->prepare("INSERT INTO users (chat_id, username, first_name, balance) VALUES (?, ?, ?, ?)");
        $ins->execute([$chat_id, $username !== '' ? $username : null, $first_name !== '' ? $first_name : 'User', $balance]);
    } catch (Exception $e) {
        // created by another request at the same moment - ignore
    }
    $st = $pdo->prepare("SELECT * FROM users WHERE chat_id = ?");
    $st->execute([$chat_id]);
    return $st->fetch(PDO::FETCH_ASSOC);
}

/* ====================================================================
 *  REFERRAL SYSTEM (সব রেফারেল লজিক এক জায়গায়)
 *  - নতুন ইউজার রেফার লিংকে ঢুকলে ref_pending এ রেফারারের আইডি জমা থাকে।
 *  - ইউজার Force Join পার হলে ref_activate() চলে: refer_by সেট + (Fixed হলে) বোনাস।
 *  - Percentage হলে প্রথম সফল ডিপোজিটে ref_deposit_bonus() বোনাস দেয়।
 *  - প্রতিটি পেমেন্ট ref_paid ফ্ল্যাগে অ্যাটমিক ক্লেইম হয়, তাই ডাবল বোনাস হয় না।
 * ==================================================================== */

/** "123456789" বা "ref_123456789" -> "123456789", ভুল হলে null */
function ref_parse($raw)
{
    $raw = trim((string)$raw);
    return preg_match('/^(?:ref_?)?(\d{5,15})$/i', $raw, $m) ? $m[1] : null;
}

function ref_display_name($u)
{
    $n = trim((string)($u['first_name'] ?? ''));
    if ($n === '') $n = trim((string)($u['username'] ?? ''));
    return $n !== '' ? $n : 'User';
}

/** পপআপ: নতুন ইউজার রেফারে এসেছে */
function ref_text_welcome($referrer_name)
{
    return "🎉 Congratulations!\n\n"
        . "আপনাকে আমাদের প্ল্যাটফর্মে আমন্ত্রণ জানিয়েছেন {$referrer_name}।\n\n"
        . "🚀 {$referrer_name}-এর আমন্ত্রণে আমাদের প্ল্যাটফর্মে যোগ দিন এবং উপভোগ করুন দারুণ সব সুবিধা।\n\n"
        . "💙 আপনার যাত্রা শুরু হোক এখান থেকেই!\n\n"
        . "Invited By: {$referrer_name}";
}

/** পপআপ: নিজের লিংকে নিজেই ঢুকেছে */
function ref_text_self($user_name)
{
    return "🚫 SELF REFERRAL DETECTED!\n\n"
        . "👤 Dear {$user_name},\n\n"
        . "আপনি নিজের Referral Link ব্যবহার করে নিজেই জয়েন করার চেষ্টা করছেন।\n\n"
        . "⚠️ দুঃখিত! নিজের Referral Link দিয়ে নিজেকে Invite করা অনুমোদিত নয়।\n\n"
        . "❌ এই Referral কার্যকর হবে না।\n\n"
        . "💙 ধন্যবাদ আমাদের প্ল্যাটফর্মের নিয়ম মেনে চলার জন্য।";
}

/** রেফারেল লিংক: সরাসরি Mini App খোলে (t.me/বট?startapp=আইডি) */
function ref_link($pdo, $chat_id)
{
    $bot = tg_bot_username($pdo);
    if ($bot === '') $bot = 'demo_smm_bot';
    $short = trim((string)$pdo->query("SELECT miniapp_short FROM settings WHERE id = 1")->fetchColumn());
    $base = 'https://t.me/' . $bot . ($short !== '' ? '/' . $short : '');
    return $base . '?startapp=' . $chat_id;
}

function ref_notify($pdo, $chat_id, $html)
{
    try {
        $token = $pdo->query("SELECT bot_token FROM settings WHERE id = 1")->fetchColumn();
        tg_api($token, 'sendMessage', ['chat_id' => $chat_id, 'text' => $html, 'parse_mode' => 'HTML']);
    } catch (Exception $e) { /* নোটিফিকেশন ব্যর্থ হলেও বোনাস ঠিক থাকে */ }
}

function ref_notify_text($first_name, $reward)
{
    return "🎉 <b>New Referral Alert!</b> 🎉\n"
         . "━━━━━━━━━━━━━━━━━━━━━\n"
         . "👤 <b>User:</b> " . htmlspecialchars($first_name) . "\n"
         . "💎 <b>Bonus Added:</b> ৳" . number_format((float)$reward, 2) . "\n"
         . "━━━━━━━━━━━━━━━━━━━━━\n"
         . "🌟 Keep sharing your referral link to earn more!";
}

/**
 * ইউজার না থাকলে তৈরি করে। রেফার থাকলে ref_pending এ জমা রাখে (বোনাস তখনই নয়)।
 * রিটার্ন: ['user' => row, 'created' => bool, 'self' => bool]
 */
function register_user($pdo, $chat_id, $username = '', $first_name = '', $ref_raw = null)
{
    $out = ['user' => false, 'created' => false, 'self' => false];
    $chat_id = trim((string)$chat_id);
    if ($chat_id === '') return $out;

    $ref = ref_parse($ref_raw);
    if ($ref !== null && $ref === $chat_id) { $out['self'] = true; $ref = null; }

    $st = $pdo->prepare("SELECT * FROM users WHERE chat_id = ?");
    $st->execute([$chat_id]);
    $u = $st->fetch(PDO::FETCH_ASSOC);
    if ($u) { $out['user'] = $u; return $out; }

    if ($ref !== null) {   // রেফারার অবশ্যই আগে থেকে থাকা ইউজার হতে হবে
        $rs = $pdo->prepare("SELECT id FROM users WHERE chat_id = ?");
        $rs->execute([$ref]);
        if (!$rs->fetchColumn()) $ref = null;
    }

    try {
        $pdo->prepare("INSERT INTO users (chat_id, username, first_name, ref_pending) VALUES (?, ?, ?, ?)")
            ->execute([$chat_id, $username !== '' ? $username : null, $first_name !== '' ? $first_name : 'User', $ref]);
        $out['created'] = true;
    } catch (Exception $e) {
        // একই মুহূর্তে অন্য রিকোয়েস্ট ইউজার বানিয়ে ফেলেছে - সমস্যা নেই
    }
    $st2 = $pdo->prepare("SELECT * FROM users WHERE chat_id = ?");
    $st2->execute([$chat_id]);
    $out['user'] = $st2->fetch(PDO::FETCH_ASSOC);
    return $out;
}

/**
 * Force Join পার হওয়ার পর রেফারেল চালু করে (একবারই কাজ করে)।
 * সফল হলে ['name' => রেফারারের নাম, 'referrer_id' => ..., 'bonus' => ...], নাহলে null
 */
function ref_activate($pdo, $user)
{
    $pending = trim((string)($user['ref_pending'] ?? ''));
    if ($pending === '' || empty($user['id'])) return null;

    // অ্যাটমিক ক্লেইম: প্যারালাল রিকোয়েস্টে একবারই চলবে
    $claim = $pdo->prepare("UPDATE users SET ref_pending = '' WHERE id = ? AND ref_pending = ?");
    $claim->execute([$user['id'], $pending]);
    if ($claim->rowCount() < 1) return null;

    if ($pending === (string)$user['chat_id']) return null;
    $rs = $pdo->prepare("SELECT * FROM users WHERE chat_id = ?");
    $rs->execute([$pending]);
    $referrer = $rs->fetch(PDO::FETCH_ASSOC);
    if (!$referrer || (int)$referrer['is_banned'] === 1) return null;

    $pdo->prepare("UPDATE users SET refer_by = ? WHERE id = ?")->execute([$pending, $user['id']]);

    $bonus = 0;
    $set = $pdo->query("SELECT refer_type, refer_reward FROM settings WHERE id = 1")->fetch(PDO::FETCH_ASSOC);
    if ($set && $set['refer_type'] === 'fixed' && (float)$set['refer_reward'] > 0) {
        $paid = $pdo->prepare("UPDATE users SET ref_paid = 1 WHERE id = ? AND ref_paid = 0");
        $paid->execute([$user['id']]);
        if ($paid->rowCount() > 0) {
            $bonus = (float)$set['refer_reward'];
            $pdo->prepare("UPDATE users SET balance = balance + ? WHERE chat_id = ?")->execute([$bonus, $pending]);
            ref_notify($pdo, $pending, ref_notify_text(ref_display_name($user), $bonus));
        }
    }
    return ['name' => ref_display_name($referrer), 'referrer_id' => $pending, 'bonus' => $bonus];
}

/**
 * Percentage মোডে রেফার করা ইউজারের প্রথম সফল ডিপোজিটে রেফারারকে কমিশন।
 * ম্যানুয়াল অ্যাপ্রুভ ও অটো গেটওয়ে - দুই জায়গা থেকেই এটি কল হয়।
 */
function ref_deposit_bonus($pdo, $deposit_id, $user_id, $amount)
{
    $amount = (float)$amount;
    if ($amount <= 0) return 0;

    $set = $pdo->query("SELECT refer_type, refer_reward FROM settings WHERE id = 1")->fetch(PDO::FETCH_ASSOC);
    if (!$set || $set['refer_type'] !== 'percentage' || (float)$set['refer_reward'] <= 0) return 0;

    $us = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $us->execute([$user_id]);
    $u = $us->fetch(PDO::FETCH_ASSOC);
    if (!$u || trim((string)$u['refer_by']) === '' || (string)$u['refer_by'] === (string)$u['chat_id']) return 0;

    // শুধু প্রথম সফল ডিপোজিটে (এর আগে কোনো Completed ডিপোজিট থাকলে নয়)
    $prev = $pdo->prepare("SELECT COUNT(*) FROM deposits WHERE user_id = ? AND status = 'Completed' AND id < ?");
    $prev->execute([$user_id, $deposit_id]);
    if ((int)$prev->fetchColumn() > 0) return 0;

    $paid = $pdo->prepare("UPDATE users SET ref_paid = 1 WHERE id = ? AND ref_paid = 0");
    $paid->execute([$user_id]);
    if ($paid->rowCount() < 1) return 0;

    $bonus = round(($amount * (float)$set['refer_reward']) / 100, 2);
    if ($bonus <= 0) return 0;
    $pdo->prepare("UPDATE users SET balance = balance + ? WHERE chat_id = ?")->execute([$bonus, $u['refer_by']]);
    ref_notify($pdo, $u['refer_by'], ref_notify_text(ref_display_name($u), $bonus));
    return $bonus;
}
