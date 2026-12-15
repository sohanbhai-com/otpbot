<?php
/**
 * bp_return.php - গেটওয়ে থেকে ফেরার পেজ (আপনার বটের success.php/pay.php-র মতো)
 * ডিপোজিট চেনার ক্রম: সেশন → কুকি → গেটওয়ের পাঠানো transaction id আর ডিপোজিটের gw_ref মিলিয়ে।
 * (টেলিগ্রামের ইন-অ্যাপ ব্রাউজারে সেশন হারিয়ে গেলেও যাতে কাজ করে)
 */
require 'config.php';
require_once __DIR__ . '/brandpay.php';
app_session_start();

function bp_page($icon, $color, $title, $body)
{
    global $pdo;
    $bot = function_exists('tg_bot_username') ? trim((string)tg_bot_username($pdo)) : '';
    $back = $bot !== '' ? 'https://t.me/' . rawurlencode($bot) : 'addfund.php';
    header('Content-Type: text/html; charset=UTF-8');
    header('Cache-Control: no-store');
    echo "<!DOCTYPE html><html lang='bn'><head><meta charset='UTF-8'><meta name='viewport' content='width=device-width,initial-scale=1'>
<title>" . htmlspecialchars($title) . "</title><style>
*{box-sizing:border-box}body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:16px;background:#f4f7fe;font-family:'Hind Siliguri','Segoe UI',system-ui,sans-serif;color:#1e293b}
.c{background:#fff;border-radius:24px;padding:34px 26px;max-width:400px;width:100%;text-align:center;box-shadow:0 14px 40px rgba(99,102,241,.14)}
.i{font-size:60px}h1{font-size:22px;margin:8px 0;color:$color}p{color:#64748b;line-height:1.65;font-size:15px;margin:0 0 18px}
.b{display:block;padding:14px;border-radius:40px;background:linear-gradient(135deg,#6366f1,#4f46e5);color:#fff;text-decoration:none;font-weight:700;margin-top:10px}
.b.a{background:#eef2ff;color:#4f46e5}</style></head><body><div class='c'><div class='i'>$icon</div><h1>" . htmlspecialchars($title) . "</h1>$body
<a class='b' href='" . htmlspecialchars($back) . "'>অ্যাপে ফিরে যান</a></div></body></html>";
    exit;
}

$dep = null;
$trx = (string)($_SESSION['bp_trx'] ?? ($_COOKIE['bp_trx'] ?? ''));
$cands = [];
foreach (['transactionId', 'transaction_id', 'trx_id_gw', 'payment_id', 'invoice_id', 'id'] as $k) {
    if (!empty($_GET[$k]) && is_string($_GET[$k])) $cands[] = (string)$_GET[$k];
}
if ($trx !== '') {
    $st = $pdo->prepare("SELECT * FROM deposits WHERE trx_id = ? AND method = ?");
    $st->execute([$trx, BP_NAME]);
    $dep = $st->fetch(PDO::FETCH_ASSOC) ?: null;
}
if (!$dep) {
    foreach ($cands as $cand) {
        $st = $pdo->prepare("SELECT * FROM deposits WHERE gw_ref = ? AND method = ?");
        $st->execute([$cand, BP_NAME]);
        if ($dep = $st->fetch(PDO::FETCH_ASSOC)) break;
    }
}
if (!$dep) bp_page('❓', '#ef4444', 'ডিপোজিট পাওয়া যায়নি', '<p>লিংকটি ঠিক নয়। টাকা কেটে থাকলে অ্যাপে ফিরে "Add Money" পেজ খুলুন, কিছুক্ষণের মধ্যে ব্যালেন্সে যোগ হবে। না হলে অ্যাডমিনকে জানান।</p>');

$state = 'already';
if ($dep['status'] !== 'Completed') {
    if (!empty($dep['gw_ref'])) $cands[] = (string)$dep['gw_ref'];
    $state = 'failed';
    foreach (array_unique($cands) as $cand) {
        $state = bp_confirm($pdo, $dep, $cand, true);
        if ($state !== 'failed') break;
    }
}

if ($state === 'completed' || $state === 'already') {
    $amt = number_format((float)$dep['amount'], 2);
    bp_page('✅', '#16a34a', 'পেমেন্ট সফল হয়েছে!', "<p>আপনার ব্যালেন্সে <b>৳ $amt</b> যোগ হয়েছে।</p>");
}
bp_page('⏳', '#d97706', 'পেমেন্ট এখনো কনফার্ম হয়নি',
    "<p>পেমেন্ট সম্পন্ন করে থাকলে কয়েক সেকেন্ড পর পেজটি রিফ্রেশ করুন। কনফার্ম হলে ব্যালেন্সে অটো যোগ হবে।</p>
     <a class='b a' href='javascript:location.reload()'>🔄 আবার চেক করুন</a>");
