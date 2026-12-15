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
    ],
    [
        'title' => 'Service List',
        'icon'  => 'bi-list-ul',
        'url'   => $ep . '?key=API_KEY&action=services',
        'params' => [['key', 'আপনার API Key'], ['action', 'services']],
        'resp'  => "[\n  {\n    \"service\": 1,\n    \"name\": \"Service Name\",\n    \"type\": \"Default\",\n    \"main_category\": \"Telegram\",\n    \"category\": \"Telegram - Members\",\n    \"rate\": \"0.1327\",\n    \"min\": \"10\",\n    \"max\": \"1000000\",\n    \"refill\": false,\n    \"cancel\": false,\n    \"time\": \"4 minutes Recent orders\"\n  }\n]",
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
        'extra' => "Order ID ভুল হলে:\n{\n  \"error\": \"Incorrect order ID\"\n}",
    ],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>API Documents</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <style>
        body { background:#f3f5fa; font-family:'Poppins',sans-serif; color:#26304f; padding-bottom:100px; -webkit-font-smoothing:antialiased; }
        .page-head { background:#18224d; color:#fff; padding:22px 18px 20px; border-radius:0 0 22px 22px; margin-bottom:18px; }
        .page-head h5 { margin:0; font-weight:600; }
        .page-head small { opacity:.7; }
        .box { background:#fff; border:1px solid #e6eaf3; border-radius:14px; margin:0 15px 16px; padding:16px; box-shadow:0 1px 3px rgba(24,34,77,.05); }
        .box-title { font-size:15px; font-weight:600; margin-bottom:12px; display:flex; align-items:center; gap:8px; color:#18224d; }
        .box-title i { color:#3d6df2; }
        .lbl { font-size:11px; color:#8a94ad; text-transform:uppercase; letter-spacing:.5px; margin-bottom:5px; }
        .copy-row { display:flex; gap:8px; margin-bottom:14px; }
        .copy-row:last-child { margin-bottom:0; }
        .val { flex:1; min-width:0; background:#fafbfe; border:1px solid #dde3ef; border-radius:10px; padding:10px 12px;
               font-family:ui-monospace,Menlo,Consolas,monospace; font-size:12.5px; word-break:break-all; }
        .btn-copy { border:1px solid #dde3ef; background:#fff; border-radius:10px; width:42px; color:#3d6df2; flex-shrink:0; }
        .btn-copy:active { background:#eef3ff; }
        .btn-regen { width:100%; border:1px solid #f0c6c6; background:#fff6f6; color:#c0392b; border-radius:10px; padding:10px; font-size:13px; font-weight:500; margin-top:4px; }
        .alert-ok { margin:0 15px 14px; border-radius:12px; font-size:13px; border:0; background:#e8f7ee; color:#1c7a45; }
        .ep-name { font-weight:600; font-size:14px; display:flex; align-items:center; gap:8px; margin-bottom:10px; }
        .ep-name i { color:#3d6df2; }
        .ep-name .tag { font-size:10px; font-weight:600; background:#e8f7ee; color:#1c7a45; padding:2px 8px; border-radius:20px; }
        table.params { width:100%; font-size:12.5px; margin:10px 0; border-collapse:collapse; }
        table.params th { text-align:left; color:#8a94ad; font-weight:500; font-size:11px; text-transform:uppercase; padding:6px 8px; border-bottom:1px solid #eef1f7; }
        table.params td { padding:7px 8px; border-bottom:1px solid #f3f5fa; vertical-align:top; }
        table.params td:first-child { font-family:ui-monospace,Menlo,Consolas,monospace; color:#3d6df2; white-space:nowrap; }
        pre.code { background:#18224d; color:#dfe6ff; border-radius:10px; padding:12px; font-size:12px; margin:8px 0 0; overflow-x:auto; white-space:pre; }
        .err-title { font-size:13px; font-weight:600; color:#18224d; margin:12px 0 0; }
        .err-note { font-size:12px; color:#8a94ad; margin-top:6px; }
        .ep + .ep { border-top:1px dashed #e6eaf3; margin-top:16px; padding-top:16px; }
    </style>
</head>
<body>

<div class="page-head">
    <h5><i class="bi bi-code-square me-2"></i>API Documents</h5>
    <small>নিজের সাইট বা প্যানেল থেকে অর্ডার দিতে API ব্যবহার করুন</small>
</div>

<?php if ($notice): ?>
    <div class="alert alert-ok"><i class="bi bi-check-circle-fill me-2"></i><?= htmlspecialchars($notice) ?></div>
<?php endif; ?>

<div class="box">
    <div class="box-title"><i class="bi bi-key-fill"></i> API Credentials</div>

    <div class="lbl">API URL</div>
    <div class="copy-row">
        <div class="val" id="v_url"><?= htmlspecialchars($api_url) ?></div>
        <button type="button" class="btn-copy" onclick="copyText('v_url', this)"><i class="bi bi-clipboard"></i></button>
    </div>

    <div class="lbl">API Key</div>
    <div class="copy-row">
        <div class="val" id="v_key"><?= htmlspecialchars($api_key) ?></div>
        <button type="button" class="btn-copy" onclick="copyText('v_key', this)"><i class="bi bi-clipboard"></i></button>
    </div>

    <form method="post" onsubmit="return confirm('নতুন API Key তৈরি করলে আগের Key আর কাজ করবে না। চালিয়ে যাবেন?');">
        <button type="submit" name="regen_key" class="btn-regen"><i class="bi bi-arrow-repeat me-1"></i> Regenerate API Key</button>
    </form>
</div>

<div class="box">
    <div class="box-title"><i class="bi bi-braces"></i> API Endpoint And Parameters</div>

    <?php foreach ($endpoints as $e): ?>
    <div class="ep">
        <div class="ep-name"><i class="bi <?= $e['icon'] ?>"></i> <?= htmlspecialchars($e['title']) ?> <span class="tag">GET / POST</span></div>

        <?php $uid = 'u_' . md5($e['title']); ?>
        <div class="copy-row">
            <div class="val" id="<?= $uid ?>"><?= htmlspecialchars($e['url']) ?></div>
            <button type="button" class="btn-copy" onclick="copyText('<?= $uid ?>', this)"><i class="bi bi-clipboard"></i></button>
        </div>

        <table class="params">
            <tr><th>Parameter</th><th>Description</th></tr>
            <?php foreach ($e['params'] as $p): ?>
                <tr><td><?= htmlspecialchars($p[0]) ?></td><td><?= htmlspecialchars($p[1]) ?></td></tr>
            <?php endforeach; ?>
        </table>

        <div class="lbl"><?= !empty($e['errors']) ? 'Success Response' : 'Json Response' ?></div>
        <pre class="code"><?= htmlspecialchars($e['resp']) ?></pre>
        <?php if (!empty($e['note'])): ?>
            <div class="err-note"><?= htmlspecialchars($e['note']) ?></div>
        <?php endif; ?>
        <?php if (!empty($e['errors'])): ?>
            <div class="lbl" style="margin-top:14px;">Error Responses</div>
            <?php foreach ($e['errors'] as $er): ?>
                <div class="err-title"><?= htmlspecialchars($er[0]) ?></div>
                <pre class="code"><?= htmlspecialchars("{\n  \"error\": \"" . $er[1] . "\"\n}") ?></pre>
                <div class="err-note"><?= htmlspecialchars($er[2]) ?></div>
            <?php endforeach; ?>
        <?php endif; ?>
        <?php if (!empty($e['extra'])): ?>
            <pre class="code"><?= htmlspecialchars($e['extra']) ?></pre>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>
</div>

<script>
function copyText(id, btn) {
    const text = document.getElementById(id).innerText.trim();
    const done = () => {
        const i = btn.querySelector('i');
        i.className = 'bi bi-check2';
        setTimeout(() => i.className = 'bi bi-clipboard', 1200);
    };
    if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(text).then(done);
    } else {
        const t = document.createElement('textarea');
        t.value = text; document.body.appendChild(t); t.select();
        try { document.execCommand('copy'); done(); } catch (e) {}
        document.body.removeChild(t);
    }
}
</script>

<?php include 'bottom.php'; ?>
</body>
</html>
