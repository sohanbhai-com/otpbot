<?php
// bp_cancel.php - পেমেন্ট বাতিল করলে এখানে ফেরে
require 'config.php';
require_once __DIR__ . '/brandpay.php';
app_session_start();
$bot = function_exists('tg_bot_username') ? trim((string)tg_bot_username($pdo)) : '';
$back = $bot !== '' ? 'https://t.me/' . rawurlencode($bot) : 'addfund.php';
header('Content-Type: text/html; charset=UTF-8');
echo "<!DOCTYPE html><html lang='bn'><head><meta charset='UTF-8'><meta name='viewport' content='width=device-width,initial-scale=1'><title>Payment Cancelled</title>
<style>body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:16px;background:#f4f7fe;font-family:'Hind Siliguri','Segoe UI',sans-serif;color:#1e293b}
.c{background:#fff;border-radius:24px;padding:34px 26px;max-width:400px;width:100%;text-align:center;box-shadow:0 14px 40px rgba(99,102,241,.14)}
h1{font-size:22px;color:#ea580c;margin:8px 0}p{color:#64748b;line-height:1.65}
a{display:block;padding:14px;border-radius:40px;background:linear-gradient(135deg,#6366f1,#4f46e5);color:#fff;text-decoration:none;font-weight:700;margin-top:14px}</style></head>
<body><div class='c'><div style='font-size:60px'>⚠️</div><h1>পেমেন্ট বাতিল করা হয়েছে</h1><p>কোনো টাকা কাটা হয়নি।</p><a href='" . htmlspecialchars($back) . "'>অ্যাপে ফিরে যান</a></div></body></html>";
