<?php
// api_docs.php - API Documents (Credentials + Endpoints)
require 'config.php';
app_session_start();

if (!isset($is_installed) || !$is_installed) {
    header("Location: admin_install.php");
    exit;
}
if (!isset($_SESSION['user_chat_id'])) {
    header("Location: index.php");
    exit;
}
require_join($pdo, $_SESSION['user_chat_id']);

$chat_id = $_SESSION['user_chat_id'];
$st = $pdo->prepare("SELECT id, api_key FROM users WHERE chat_id = ?");
$st->execute([$chat_id]);
$me = $st->fetch(PDO::FETCH_ASSOC);
if (!$me) {
    header("Location: index.php");
    exit;
}

function new_api_key($pdo)
{
    for ($i = 0; $i < 5; $i++) {
        $k = bin2hex(random_bytes(16));
        $c = $pdo->prepare("SELECT id FROM users WHERE api_key = ?");
        $c->execute([$k]);
        if (!$c->fetchColumn()) return $k;
    }
    return bin2hex(random_bytes(16));
}

$notice = '';
if (isset($_POST['regen_key'])) {
    $k = new_api_key($pdo);
    $pdo->prepare("UPDATE users SET api_key = ? WHERE id = ?")->execute([$k, $me['id']]);
    $me['api_key'] = $k;
    $notice = 'নতুন API Key তৈরি হয়েছে। আগের Key আর কাজ করবে না।';
} elseif (empty($me['api_key'])) {
    $k = new_api_key($pdo);
    $pdo->prepare("UPDATE users SET api_key = ? WHERE id = ?")->execute([$k, $me['id']]);
    $me['api_key'] = $k;
}
$api_key = $me['api_key'];

$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host   = preg_replace('/[^A-Za-z0-9.\-:]/', '', (string)($_SERVER['HTTP_HOST'] ?? 'example.com'));
$base   = $scheme . '://' . $host;
$api_url = $base . '/api.php';
$ep = $api_url;

$endpoints = [
    [
        'title' => 'Check Balance',
        'icon'  => 'bi-wallet2',
        'url'   => $ep . '?key=API_KEY&action=balance',
        'params' => [['key', 'আপনার API Key'], ['action', 'balance']],
        'resp'  => "{\n  \"balance\": \"BALANCE. EXAMPLE:0.0000\",\n  \"currency\": \"BDT\"\n}",
        'errors' => [['Invalid API Key', 'Invalid API key', 'API Key ভুল।']],
    ],
    [
        'title' => 'Service List',
        'icon'  => 'bi-list-ul',
        'url'   => $ep . '?key=API_KEY&action=services',
        'params' => [['key', 'আপনার API Key'], ['action', 'services']],
        'resp'  => "[\n  {\n    \"service\": 1,\n    \"name\": \"Service Name\",\n    \"type\": \"Default\",\n    \"main_category\": \"Telegram\",\n    \"category\": \"Telegram - Members\",\n    \"rate\": \"0.1327\",\n    \"min\": \"10\",\n    \"max\": \"1000000\",\n    \"refill\": false,\n    \"cancel\": false,\n    \"time\": \"4 minutes Recent orders\"\n  }\n]",
        'errors' => [['Invalid API Key', 'Invalid API key', 'API Key ভুল।']],
    ],
    [
        'title' => 'New Order',
        'icon'  => 'bi-cart-plus',
        'url'   => $ep . '?key=API_KEY&action=add&service=(service_id)&link=(link)&quantity=(quantity)',
        'params' => [['key', 'আপনার API Key'], ['action', 'add'], ['service', 'Service ID'], ['link', 'অর্ডারের লিংক'], ['quantity', 'অর্ডারের সংখ্যা']],
        'resp'  => "{\n  \"order\": 12345\n}",
        'note'  => 'অর্ডার সফল হলে এই রেসপন্স আসবে। order = অর্ডারের ইউনিক ID (যেমন: 12345)।',
        'errors' => [
            ['Invalid API Key',        'Invalid API key',             'API Key ভুল।'],
            ['Invalid Service',        'Invalid service',             'Service ID ভুল।'],
            ['Invalid Link',           'Invalid link',                'লিংক ভুল।'],
            ['Invalid Quantity',       'Invalid quantity',            'Quantity ভুল।'],
            ['Insufficient Balance',   'Not enough funds on balance', 'পর্যাপ্ত ব্যালেন্স নেই।'],
            ['Quantity Below Minimum', 'Quantity less than minimal',  'সর্বনিম্ন পরিমাণের চেয়ে কম।'],
            ['Quantity Above Maximum', 'Quantity more than maximal',  'সর্বোচ্চ পরিমাণের চেয়ে বেশি।'],
            ['Invalid Action',         'Invalid action',              'Action সঠিক নয়।'],
        ],
    ],
    [
        'title' => 'Order Status',
        'icon'  => 'bi-activity',
        'url'   => $ep . '?key=API_KEY&action=status&order=ORDER_ID',
        'params' => [['key', 'আপনার API Key'], ['action', 'status'], ['order', 'Order ID']],
        'resp'  => "{\n  \"charge\": \"0.1554\",\n  \"start_count\": \"44\",\n  \"status\": \"Completed\",\n  \"remains\": \"0\",\n  \"currency\": \"BDT\"\n}",
        'errors' => [
            ['Invalid API Key',   'Invalid API key',   'API Key ভুল।'],
            ['Incorrect Order ID', 'Incorrect order ID', 'Order ID ভুল বা এই অর্ডার আপনার নয়।'],
        ],
    ],
];
?>
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover">
    <title>API Documents</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700&family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <script async src="https://telegram.org/js/telegram-web-app.js"></script>
    <style>
        :root {
            --ink: #0d1530; --ink-2: #18224d; --blue: #3d6df2; --blue-soft: #eaf0ff;
            --line: #e3e8f3; --bg: #f4f6fb; --text: #1d2747; --mute: #7a86a3;
            --ok: #14935a; --ok-soft: #e5f6ee; --err: #d6453d; --err-soft: #fdecea;
            --ease: cubic-bezier(.22, .8, .24, 1);
        }
        * { box-sizing: border-box; -webkit-tap-highlight-color: transparent; }
        html { scroll-behavior: smooth; }
        body {
            margin: 0; background: var(--bg); color: var(--text);
            font-family: 'Hind Siliguri', 'Inter', system-ui, sans-serif; font-size: 15px;
            -webkit-font-smoothing: antialiased; padding-bottom: 110px;
        }
        code, .mono { font-family: 'JetBrains Mono', ui-monospace, Menlo, Consolas, monospace; }

        /* ---------- হিরো ---------- */
        .hero { position: relative; overflow: hidden; background: var(--ink); color: #fff; padding: calc(26px + env(safe-area-inset-top, 0px)) 20px 34px; border-radius: 0 0 28px 28px; }
        .hero::before, .hero::after { content: ""; position: absolute; border-radius: 50%; filter: blur(46px); opacity: .5; animation: drift 15s ease-in-out infinite alternate; }
        .hero::before { width: 230px; height: 230px; background: #3d6df2; top: -90px; right: -70px; }
        .hero::after { width: 190px; height: 190px; background: #1fb6a6; bottom: -100px; left: -50px; animation-delay: -7s; }
        @keyframes drift { to { transform: translate(-26px, 22px) scale(1.12); } }
        .hero > * { position: relative; z-index: 1; }
        .hero .eyebrow { font: 600 11px/1 'Inter', sans-serif; letter-spacing: 1.6px; text-transform: uppercase; color: #8fb0ff; display: flex; align-items: center; gap: 8px; margin-bottom: 12px; }
        .hero .eyebrow::before { content: ""; width: 18px; height: 2px; background: #8fb0ff; border-radius: 2px; }
        .hero h1 { margin: 0 0 6px; font-size: 27px; font-weight: 700; letter-spacing: -.2px; }
        .hero p { margin: 0 0 16px; color: #b8c3e6; font-size: 14px; max-width: 460px; line-height: 1.55; }
        .tags { display: flex; flex-wrap: wrap; gap: 8px; }
        .tags span { font: 500 11.5px 'Inter', sans-serif; padding: 5px 11px; border-radius: 20px; background: rgba(255,255,255,.09); border: 1px solid rgba(255,255,255,.12); color: #d9e2ff; }
        .hero .eyebrow, .hero h1, .hero p, .hero .tags { animation: rise .7s var(--ease) both; }
        .hero h1 { animation-delay: .08s; } .hero p { animation-delay: .16s; } .hero .tags { animation-delay: .24s; }
        @keyframes rise { from { opacity: 0; transform: translateY(14px); } to { opacity: 1; transform: none; } }

        /* ---------- স্টিকি নেভ ---------- */
        .dx-nav { position: sticky; top: 0; z-index: 60; display: flex; gap: 8px; overflow-x: auto; padding: 12px 14px 10px; margin-bottom: 4px; background: rgba(244,246,251,.9); backdrop-filter: blur(12px); -webkit-backdrop-filter: blur(12px); scrollbar-width: none; }
        .dx-nav::-webkit-scrollbar { display: none; }
        .dx-nav button { flex: 0 0 auto; border: 1px solid var(--line); background: #fff; color: var(--mute); font: 600 13px 'Hind Siliguri', sans-serif; padding: 7px 15px; border-radius: 20px; transition: all .25s var(--ease); }
        .dx-nav button.active { background: var(--ink-2); border-color: var(--ink-2); color: #fff; box-shadow: 0 6px 14px -6px rgba(24,34,77,.6); }

        /* ---------- কার্ড ---------- */
        .card-x { background: #fff; border: 1px solid var(--line); border-radius: 18px; margin: 0 14px 14px; box-shadow: 0 1px 2px rgba(13,21,48,.04), 0 8px 24px -16px rgba(13,21,48,.18); }
        .card-pad { padding: 18px; }
        .card-t { display: flex; align-items: center; gap: 10px; font-weight: 700; font-size: 16px; color: var(--ink-2); margin-bottom: 14px; }
        .card-t i { width: 30px; height: 30px; border-radius: 9px; background: var(--blue-soft); color: var(--blue); display: grid; place-items: center; font-size: 15px; }
        .rv { opacity: 0; transform: translateY(16px); transition: opacity .6s var(--ease), transform .6s var(--ease); }
        .rv.in { opacity: 1; transform: none; }

        .flash { margin: 0 14px 14px; padding: 12px 14px; border-radius: 14px; background: var(--ok-soft); color: #0f6c42; font-size: 13.5px; display: flex; gap: 9px; align-items: center; animation: rise .5s var(--ease) both; }

        /* ---------- ক্রেডেনশিয়াল ---------- */
        .lbl { font: 600 10.5px 'Inter', sans-serif; letter-spacing: .8px; text-transform: uppercase; color: var(--mute); margin-bottom: 6px; }
        .field { display: flex; gap: 8px; margin-bottom: 14px; }
        .field .val { flex: 1; min-width: 0; background: #f7f9fe; border: 1px solid var(--line); border-radius: 12px; padding: 11px 13px; font-size: 12.5px; word-break: break-all; display: flex; align-items: center; }
        .ibtn { flex: 0 0 42px; height: 42px; border: 1px solid var(--line); background: #fff; color: var(--blue); border-radius: 12px; font-size: 16px; display: grid; place-items: center; transition: transform .15s, background .2s; }
        .ibtn:active { transform: scale(.92); background: var(--blue-soft); }
        .btn-ghost-danger { width: 100%; border: 1px dashed #efb9b5; background: #fff8f7; color: var(--err); border-radius: 12px; padding: 11px; font: 600 13.5px 'Hind Siliguri', sans-serif; transition: background .2s; }
        .btn-ghost-danger:active { background: var(--err-soft); }

        /* ---------- কোড ব্লক ---------- */
        .code { background: #0f1733; border-radius: 13px; overflow: hidden; margin-top: 8px; }
        .code-h { display: flex; justify-content: space-between; align-items: center; padding: 7px 8px 7px 14px; border-bottom: 1px solid rgba(255,255,255,.07); font: 600 10.5px 'Inter', sans-serif; letter-spacing: .8px; text-transform: uppercase; color: #8294c9; }
        .code-h button { border: 0; background: rgba(255,255,255,.07); color: #b7c5f2; width: 30px; height: 26px; border-radius: 8px; font-size: 13px; }
        .code pre { margin: 0; padding: 13px 14px; font: 12.5px/1.65 'JetBrains Mono', ui-monospace, monospace; color: #d7e0ff; overflow-x: auto; white-space: pre; }
        .tk-k { color: #8ab4ff; } .tk-s { color: #9be3b4; } .tk-n { color: #ffcf7d; } .tk-b { color: #f59fb5; }

        .seg { display: inline-flex; background: #eef1f8; border-radius: 11px; padding: 3px; gap: 2px; margin-bottom: 4px; }
        .seg button { border: 0; background: transparent; padding: 6px 14px; border-radius: 9px; font: 600 12.5px 'Inter', sans-serif; color: var(--mute); transition: all .25s var(--ease); }
        .seg button.on { background: #fff; color: var(--ink-2); box-shadow: 0 1px 3px rgba(13,21,48,.12); }
        .pane { display: none; } .pane.on { display: block; animation: fadeIn .35s var(--ease); }
        @keyframes fadeIn { from { opacity: 0; transform: translateY(6px); } to { opacity: 1; transform: none; } }

        /* ---------- এন্ডপয়েন্ট ---------- */
        .ep-h { width: 100%; display: flex; align-items: center; gap: 12px; padding: 16px 18px; border: 0; background: transparent; text-align: left; color: inherit; }
        .ep-ico { width: 38px; height: 38px; border-radius: 11px; background: var(--blue-soft); color: var(--blue); display: grid; place-items: center; font-size: 18px; flex: 0 0 auto; transition: transform .35s var(--ease); }
        .ep.open .ep-ico { transform: rotate(-8deg) scale(1.06); }
        .ep-name { font-weight: 700; font-size: 15.5px; color: var(--ink-2); line-height: 1.25; }
        .ep-desc { font-size: 12.5px; color: var(--mute); margin-top: 2px; }
        .ep-m { margin-left: auto; font: 700 10px 'Inter', sans-serif; letter-spacing: .6px; padding: 4px 8px; border-radius: 7px; background: var(--ok-soft); color: var(--ok); flex: 0 0 auto; }
        .ep-chev { color: var(--mute); transition: transform .35s var(--ease); flex: 0 0 auto; }
        .ep.open .ep-chev { transform: rotate(180deg); }
        .ep-body { display: grid; grid-template-rows: 0fr; transition: grid-template-rows .45s var(--ease); }
        .ep.open .ep-body { grid-template-rows: 1fr; }
        .ep-body > div { overflow: hidden; }
        .ep-in { padding: 0 18px 18px; border-top: 1px dashed var(--line); padding-top: 16px; }

        table.params { width: 100%; border-collapse: collapse; margin: 14px 0 16px; font-size: 13px; }
        table.params th { text-align: left; font: 600 10.5px 'Inter', sans-serif; letter-spacing: .7px; text-transform: uppercase; color: var(--mute); padding: 6px 8px; border-bottom: 1px solid var(--line); }
        table.params td { padding: 9px 8px; border-bottom: 1px solid #f0f3fa; vertical-align: top; }
        table.params td:first-child { font-family: 'JetBrains Mono', monospace; font-size: 12.5px; color: var(--blue); white-space: nowrap; }
        table.params td.ty { font: 500 11.5px 'JetBrains Mono', monospace; color: var(--mute); }
        .fixed { font: 500 12px 'JetBrains Mono', monospace; background: #f1f4fb; padding: 2px 7px; border-radius: 6px; color: var(--ink-2); }

        .note { font-size: 12.5px; color: var(--mute); margin-top: 8px; line-height: 1.5; }
        .er { display: grid; gap: 9px; margin-top: 10px; }
        .er-i { border: 1px solid var(--line); border-radius: 12px; padding: 11px 13px; background: #fff; transition: border-color .25s, transform .25s var(--ease); }
        .er-i:hover { border-color: #f0c4c0; transform: translateX(3px); }
        .er-i b { font-size: 13.5px; color: var(--ink-2); display: block; }
        .er-i code { display: inline-block; margin: 6px 0 4px; font-size: 12px; background: var(--err-soft); color: #b3362f; padding: 3px 8px; border-radius: 7px; }
        .er-i span { display: block; font-size: 12.5px; color: var(--mute); }

        /* ---------- টোস্ট ---------- */
        .toast { position: fixed; left: 50%; bottom: 112px; transform: translate(-50%, 20px); background: var(--ink-2); color: #fff; font-size: 13.5px; padding: 10px 18px; border-radius: 22px; opacity: 0; pointer-events: none; z-index: 2200; transition: all .35s var(--ease); display: flex; align-items: center; gap: 8px; box-shadow: 0 10px 30px -8px rgba(13,21,48,.5); }
        .toast.show { opacity: 1; transform: translate(-50%, 0); }

        /* ---------- মোডাল / পপআপ ---------- */
        .ov { position: fixed; inset: 0; z-index: 2000; background: rgba(8,13,32,.55); backdrop-filter: blur(3px); -webkit-backdrop-filter: blur(3px); display: flex; align-items: flex-end; justify-content: center; opacity: 0; pointer-events: none; transition: opacity .3s; }
        .ov.open { opacity: 1; pointer-events: auto; }
        .sheet { position: relative; width: 100%; max-width: 420px; background: #fff; border-radius: 24px 24px 0 0; padding: 28px 22px calc(18px + env(safe-area-inset-bottom, 0px)); transform: translateY(46px) scale(.98); transition: transform .45s cubic-bezier(.2, .9, .25, 1.08); text-align: center; }
        .ov.open .sheet { transform: none; }
        @media (min-width: 600px) { .ov { align-items: center; } .sheet { border-radius: 24px; margin: 20px; } }
        .x-close { position: absolute; top: 12px; right: 12px; width: 34px; height: 34px; border-radius: 50%; border: 0; background: #f1f4fb; color: var(--mute); font-size: 18px; display: grid; place-items: center; transition: transform .2s, background .2s; }
        .x-close:hover { background: #e6ebf6; transform: rotate(90deg); }
        .pm-ico { position: relative; width: 66px; height: 66px; margin: 0 auto 16px; border-radius: 50%; background: linear-gradient(145deg, #3d6df2, #2a4fc4); color: #fff; display: grid; place-items: center; font-size: 30px; }
        .pm-ico::after { content: ""; position: absolute; inset: -7px; border-radius: 50%; border: 2px solid rgba(61,109,242,.35); animation: ring 2.4s ease-out infinite; }
        @keyframes ring { from { transform: scale(.88); opacity: 1; } to { transform: scale(1.3); opacity: 0; } }
        .sheet h3 { margin: 0 0 8px; font-size: 20px; font-weight: 700; color: var(--ink-2); line-height: 1.35; }
        .sheet p { margin: 0 0 20px; color: #5d6a8a; font-size: 14.5px; line-height: 1.65; }
        .btn-main { display: flex; align-items: center; justify-content: center; gap: 9px; width: 100%; padding: 13px; border: 0; border-radius: 14px; background: linear-gradient(135deg, #3d6df2, #2c55d4); color: #fff !important; font: 700 15.5px 'Hind Siliguri', sans-serif; text-decoration: none !important; box-shadow: 0 12px 24px -10px rgba(61,109,242,.75); transition: transform .2s var(--ease); }
        .btn-main:active { transform: scale(.97); }
        .btn-main.danger { background: linear-gradient(135deg, #e5544b, #c93a32); box-shadow: 0 12px 24px -10px rgba(214,69,61,.7); }
        .btn-quiet { margin-top: 12px; border: 0; background: transparent; color: var(--mute); font: 500 12.5px 'Hind Siliguri', sans-serif; padding: 6px 10px; text-decoration: underline; text-underline-offset: 3px; }
        .btn-quiet:hover { color: var(--ink-2); }
        .two { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
        .btn-alt { padding: 13px; border-radius: 14px; border: 1px solid var(--line); background: #fff; color: var(--text); font: 600 15px 'Hind Siliguri', sans-serif; }

        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after { animation: none !important; transition-duration: .01ms !important; }
            .rv { opacity: 1; transform: none; }
        }
    </style>
</head>
<body>

<header class="hero">
    <div class="eyebrow">Developer</div>
    <h1>API Documents</h1>
    <p>নিজের ওয়েবসাইট বা প্যানেল থেকে অর্ডার, ব্যালেন্স আর স্ট্যাটাস সরাসরি নিয়ন্ত্রণ করুন।</p>
    <div class="tags"><span>REST</span><span>JSON</span><span>GET / POST</span></div>
</header>

<nav class="dx-nav" id="dxNav">
    <button type="button" class="active" data-t="sec-start">শুরু করুন</button>
    <button type="button" data-t="ep-balance">Balance</button>
    <button type="button" data-t="ep-services">Services</button>
    <button type="button" data-t="ep-order">New Order</button>
    <button type="button" data-t="ep-status">Status</button>
</nav>

<?php if ($notice): ?>
    <div class="flash"><i class="bi bi-check-circle-fill"></i><span><?= htmlspecialchars($notice) ?></span></div>
<?php endif; ?>

<section class="card-x rv" id="sec-start" data-spy>
    <div class="card-pad">
        <div class="card-t"><i class="bi bi-key-fill"></i> API Credentials</div>

        <div class="lbl">API URL</div>
        <div class="field">
            <div class="val mono" id="v_url"><?= htmlspecialchars($api_url) ?></div>
            <button type="button" class="ibtn" data-copy="#v_url" aria-label="কপি"><i class="bi bi-clipboard"></i></button>
        </div>

        <div class="lbl">API Key</div>
        <div class="field">
            <div class="val mono" id="v_key" data-real="<?= htmlspecialchars($api_key) ?>">••••••••••••••••••••••••••••••••</div>
            <button type="button" class="ibtn" id="eyeBtn" aria-label="দেখান"><i class="bi bi-eye"></i></button>
            <button type="button" class="ibtn" id="copyKey" aria-label="কপি"><i class="bi bi-clipboard"></i></button>
        </div>

        <button type="button" class="btn-ghost-danger" id="regenOpen"><i class="bi bi-arrow-repeat me-1"></i> নতুন API Key তৈরি করুন</button>
    </div>
</section>

<section class="card-x rv">
    <div class="card-pad">
        <div class="card-t"><i class="bi bi-terminal-fill"></i> দ্রুত শুরু</div>
        <div class="seg" data-seg="qs">
            <button type="button" class="on" data-p="qs-curl">cURL</button>
            <button type="button" data-p="qs-php">PHP</button>
            <button type="button" data-p="qs-py">Python</button>
        </div>
        <div class="pane on" id="qs-curl"><div class="code"><div class="code-h"><span>bash</span><button type="button" data-copy-code aria-label="কপি"><i class="bi bi-clipboard"></i></button></div><pre><?= htmlspecialchars("curl \"" . $api_url . "?key=API_KEY&action=add&service=1&link=https://t.me/example&quantity=100\"") ?></pre></div></div>
        <div class="pane" id="qs-php"><div class="code"><div class="code-h"><span>php</span><button type="button" data-copy-code aria-label="কপি"><i class="bi bi-clipboard"></i></button></div><pre><?= htmlspecialchars("<?php\n\$res = file_get_contents('" . $api_url . "?' . http_build_query([\n    'key'      => 'API_KEY',\n    'action'   => 'add',\n    'service'  => 1,\n    'link'     => 'https://t.me/example',\n    'quantity' => 100,\n]));\nprint_r(json_decode(\$res, true));") ?></pre></div></div>
        <div class="pane" id="qs-py"><div class="code"><div class="code-h"><span>python</span><button type="button" data-copy-code aria-label="কপি"><i class="bi bi-clipboard"></i></button></div><pre><?= htmlspecialchars("import requests\n\nr = requests.get(\"" . $api_url . "\", params={\n    \"key\": \"API_KEY\",\n    \"action\": \"add\",\n    \"service\": 1,\n    \"link\": \"https://t.me/example\",\n    \"quantity\": 100,\n})\nprint(r.json())") ?></pre></div></div>
        <div class="note">উদাহরণে <code>API_KEY</code> লেখার জায়গায় নিজের Key বসান।</div>
    </div>
</section>

<?php
$ids  = ['balance', 'services', 'order', 'status'];
$desc = [
    'Check Balance' => 'অ্যাকাউন্টের বর্তমান ব্যালেন্স জানুন।',
    'Service List'  => 'সব চালু সার্ভিসের রেট ও লিমিটসহ তালিকা।',
    'New Order'     => 'নতুন অর্ডার দিন, ব্যালেন্স থেকে চার্জ কাটা হবে।',
    'Order Status'  => 'অর্ডারের অবস্থা, চার্জ ও বাকি সংখ্যা দেখুন।',
];
foreach ($endpoints as $i => $e):
    $uid = 'u_' . $ids[$i];
?>
<section class="card-x ep open rv" id="ep-<?= $ids[$i] ?>" data-spy>
    <button type="button" class="ep-h" aria-expanded="true">
        <span class="ep-ico"><i class="bi <?= htmlspecialchars($e['icon']) ?>"></i></span>
        <span>
            <div class="ep-name"><?= htmlspecialchars($e['title']) ?></div>
            <div class="ep-desc"><?= htmlspecialchars($desc[$e['title']] ?? '') ?></div>
        </span>
        <span class="ep-m">GET / POST</span>
        <i class="bi bi-chevron-down ep-chev"></i>
    </button>
    <div class="ep-body"><div><div class="ep-in">
        <div class="lbl">Endpoint</div>
        <div class="field" style="margin-bottom:0;">
            <div class="val mono" id="<?= $uid ?>"><?= htmlspecialchars($e['url']) ?></div>
            <button type="button" class="ibtn" data-copy="#<?= $uid ?>" aria-label="কপি"><i class="bi bi-clipboard"></i></button>
        </div>

        <table class="params">
            <tr><th>Parameter</th><th>Type</th><th>বিবরণ</th></tr>
            <?php foreach ($e['params'] as $pr): ?>
                <tr>
                    <td><?= htmlspecialchars($pr[0]) ?></td>
                    <td class="ty"><?= in_array($pr[0], ['service', 'quantity', 'order'], true) ? ($pr[0] === 'order' ? 'string' : 'integer') : 'string' ?></td>
                    <td><?= $pr[0] === 'action' ? '<span class="fixed">' . htmlspecialchars($pr[1]) . '</span>' : htmlspecialchars($pr[1]) ?></td>
                </tr>
            <?php endforeach; ?>
        </table>

        <div class="seg" data-seg="<?= $uid ?>">
            <button type="button" class="on" data-p="<?= $uid ?>-ok">Success</button>
            <?php if (!empty($e['errors'])): ?><button type="button" data-p="<?= $uid ?>-er">Errors</button><?php endif; ?>
        </div>

        <div class="pane on" id="<?= $uid ?>-ok">
            <div class="code"><div class="code-h"><span>json</span><button type="button" data-copy-code aria-label="কপি"><i class="bi bi-clipboard"></i></button></div><pre class="json"><?= htmlspecialchars($e['resp']) ?></pre></div>
            <?php if (!empty($e['note'])): ?><div class="note"><?= htmlspecialchars($e['note']) ?></div><?php endif; ?>
        </div>

        <?php if (!empty($e['errors'])): ?>
        <div class="pane" id="<?= $uid ?>-er">
            <div class="er">
                <?php foreach ($e['errors'] as $er): ?>
                    <div class="er-i">
                        <b><?= htmlspecialchars($er[0]) ?></b>
                        <code>{"error": "<?= htmlspecialchars($er[1]) ?>"}</code>
                        <span><?= htmlspecialchars($er[2]) ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
    </div></div></div>
</section>
<?php endforeach; ?>

<div class="toast" id="toast"><i class="bi bi-check2-circle"></i><span id="toastTxt">কপি হয়েছে</span></div>

<!-- নতুন Key নিশ্চিত করার মোডাল -->
<div class="ov" id="regenOv" role="dialog" aria-modal="true" aria-labelledby="regenT">
    <div class="sheet">
        <button type="button" class="x-close" data-close aria-label="বন্ধ করুন"><i class="bi bi-x-lg"></i></button>
        <h3 id="regenT">নতুন API Key বানাবেন?</h3>
        <p>নতুন Key তৈরি হলে আগের Key আর কাজ করবে না। যেসব সাইটে পুরোনো Key দিয়েছেন, সেখানে নতুনটা বসাতে হবে।</p>
        <form method="post" class="two">
            <button type="button" class="btn-alt" data-close>বাতিল</button>
            <button type="submit" name="regen_key" value="1" class="btn-main danger" style="padding:13px;">হ্যাঁ, বানান</button>
        </form>
    </div>
</div>

<!-- প্রচারণা পপআপ -->
<div class="ov" id="promoOv" role="dialog" aria-modal="true" aria-labelledby="promoT">
    <div class="sheet">
        <button type="button" class="x-close" data-close aria-label="বন্ধ করুন"><i class="bi bi-x-lg"></i></button>
        <div class="pm-ico"><i class="bi bi-send-fill"></i></div>
        <h3 id="promoT">নিজের SMM প্যানেল বট বানাতে চান?</h3>
        <p>আপনার নিজের SMM প্যানেল বট একদম <b>ফ্রিতে</b> বানিয়ে নিতে এখনই আমাদের সাথে যোগাযোগ করুন।</p>
        <a href="https://t.me/8801613535039" class="btn-main" id="promoGo" target="_blank" rel="noopener noreferrer"><i class="bi bi-telegram"></i> যোগাযোগ করুন</a>
        <button type="button" class="btn-quiet" id="promoToday">আজকের জন্য আর দেখাবেন না</button>
    </div>
</div>

<script>
(function () {
    var $ = function (s, r) { return (r || document).querySelector(s); };
    var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };

    /* ---------- টোস্ট ও কপি ---------- */
    var tt;
    function toast(msg) {
        $('#toastTxt').textContent = msg;
        var t = $('#toast'); t.classList.add('show');
        clearTimeout(tt); tt = setTimeout(function () { t.classList.remove('show'); }, 1600);
    }
    function copy(text, btn) {
        var done = function () {
            toast('কপি হয়েছে');
            if (btn) { var i = $('i', btn), old = i.className; i.className = 'bi bi-check2'; setTimeout(function () { i.className = old; }, 1200); }
        };
        if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(text).then(done, fallback); }
        else fallback();
        function fallback() {
            var t = document.createElement('textarea'); t.value = text; t.style.position = 'fixed'; t.style.opacity = '0';
            document.body.appendChild(t); t.select();
            try { document.execCommand('copy'); done(); } catch (e) {}
            document.body.removeChild(t);
        }
    }
    $$('[data-copy]').forEach(function (b) {
        b.addEventListener('click', function () { copy($(b.getAttribute('data-copy')).innerText.trim(), b); });
    });
    $$('[data-copy-code]').forEach(function (b) {
        b.addEventListener('click', function () { copy($('pre', b.closest('.code')).innerText, b); });
    });

    /* ---------- API Key দেখানো/লুকানো ---------- */
    var keyEl = $('#v_key'), real = keyEl.getAttribute('data-real'), masked = keyEl.textContent, shown = false;
    $('#eyeBtn').addEventListener('click', function () {
        shown = !shown;
        keyEl.textContent = shown ? real : masked;
        $('i', this).className = shown ? 'bi bi-eye-slash' : 'bi bi-eye';
    });
    $('#copyKey').addEventListener('click', function () { copy(real, this); });

    /* ---------- JSON রং ---------- */
    $$('pre.json').forEach(function (pre) {
        var t = pre.textContent.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
        pre.innerHTML = t.replace(/("(?:\\.|[^"\\])*")(\s*:)?|\b(true|false|null)\b|(-?\d+(?:\.\d+)?)/g, function (m, str, colon, bool, num) {
            if (str) return '<span class="' + (colon ? 'tk-k' : 'tk-s') + '">' + str + '</span>' + (colon || '');
            if (bool) return '<span class="tk-b">' + m + '</span>';
            return '<span class="tk-n">' + m + '</span>';
        });
    });

    /* ---------- ট্যাব (Success/Errors, cURL/PHP/Python) ---------- */
    $$('.seg').forEach(function (seg) {
        $$('button', seg).forEach(function (b) {
            b.addEventListener('click', function () {
                $$('button', seg).forEach(function (x) { x.classList.toggle('on', x === b); });
                var root = seg.parentNode;
                $$('.pane', root).forEach(function (p) { if (p.parentNode === root) p.classList.toggle('on', p.id === b.getAttribute('data-p')); });
            });
        });
    });

    /* ---------- অ্যাকর্ডিয়ন ---------- */
    $$('.ep-h').forEach(function (h) {
        h.addEventListener('click', function () {
            var ep = h.closest('.ep'); var o = ep.classList.toggle('open');
            h.setAttribute('aria-expanded', o ? 'true' : 'false');
        });
    });

    /* ---------- নেভ + স্ক্রলস্পাই ---------- */
    var nav = $('#dxNav'), chips = $$('button', nav);
    chips.forEach(function (c) {
        c.addEventListener('click', function () {
            var el = document.getElementById(c.getAttribute('data-t')); if (!el) return;
            el.classList.add('in'); if (el.classList.contains('ep')) { el.classList.add('open'); }
            var y = el.getBoundingClientRect().top + window.pageYOffset - nav.offsetHeight - 6;
            window.scrollTo({ top: y, behavior: 'smooth' });
        });
    });
    var spy = $$('[data-spy]');
    function setActive() {
        var line = nav.offsetHeight + 60, cur = spy[0].id;
        spy.forEach(function (s) { if (s.getBoundingClientRect().top <= line) cur = s.id; });
        if ((window.innerHeight + window.pageYOffset) >= document.body.scrollHeight - 4) cur = spy[spy.length - 1].id;
        chips.forEach(function (c) {
            var on = c.getAttribute('data-t') === cur;
            if (on && !c.classList.contains('active')) { nav.scrollTo({ left: c.offsetLeft - 20, behavior: 'smooth' }); }
            c.classList.toggle('active', on);
        });
    }
    var tick = false;
    window.addEventListener('scroll', function () { if (!tick) { tick = true; requestAnimationFrame(function () { setActive(); tick = false; }); } }, { passive: true });

    /* ---------- দেখা দেওয়ার অ্যানিমেশন ---------- */
    var rv = $$('.rv');
    if ('IntersectionObserver' in window) {
        var io = new IntersectionObserver(function (en) {
            en.forEach(function (x) { if (x.isIntersecting) { x.target.classList.add('in'); io.unobserve(x.target); } });
        }, { threshold: .08 });
        rv.forEach(function (el, i) { el.style.transitionDelay = Math.min(i, 4) * 60 + 'ms'; io.observe(el); });
    } else { rv.forEach(function (el) { el.classList.add('in'); }); }

    /* ---------- ওভারলে (মোডাল/পপআপ) ---------- */
    var lastFocus = null;
    function openOv(ov) {
        lastFocus = document.activeElement; ov.classList.add('open'); document.body.style.overflow = 'hidden';
        var f = $('.x-close', ov); if (f) setTimeout(function () { f.focus(); }, 60);
    }
    function closeOv(ov) {
        ov.classList.remove('open'); document.body.style.overflow = '';
        if (lastFocus && lastFocus.focus) lastFocus.focus();
    }
    $$('.ov').forEach(function (ov) {
        ov.addEventListener('click', function (e) { if (e.target === ov) closeOv(ov); });
        $$('[data-close]', ov).forEach(function (b) { b.addEventListener('click', function () { closeOv(ov); }); });
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') $$('.ov.open').forEach(closeOv);
    });
    $('#regenOpen').addEventListener('click', function () { openOv($('#regenOv')); });

    /* ---------- প্রচারণা পপআপ (দিনে একবার বন্ধ করা যায়) ---------- */
    var KEY = 'apidocs_promo_off';
    function today() {
        var d = new Date();
        return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2);
    }
    function hiddenToday() {
        try { if (localStorage.getItem(KEY) === today()) return true; } catch (e) {}
        return document.cookie.indexOf(KEY + '=' + today()) !== -1;
    }
    function hideToday() {
        try { localStorage.setItem(KEY, today()); } catch (e) {}
        var end = new Date(); end.setHours(23, 59, 59, 0);
        document.cookie = KEY + '=' + today() + '; expires=' + end.toUTCString() + '; path=/; SameSite=Lax';
    }
    var promo = $('#promoOv');
    if (!hiddenToday()) setTimeout(function () { openOv(promo); }, 900);
    $('#promoToday').addEventListener('click', function () { hideToday(); closeOv(promo); toast('আজ আর দেখানো হবে না'); });
    $('#promoGo').addEventListener('click', function (e) {
        var tg = window.Telegram && window.Telegram.WebApp;
        if (tg && typeof tg.openTelegramLink === 'function') { e.preventDefault(); tg.openTelegramLink(this.href); }
        setTimeout(function () { closeOv(promo); }, 300);
    });

    setActive();
})();
</script>

<?php include 'bottom.php'; ?>
</body>
</html>
