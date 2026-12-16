<?php
// admin_message.php - সব ইউজারকে ব্রডকাস্ট ও নির্দিষ্ট ইউজারকে সরাসরি মেসেজ (বটের মাধ্যমে)
require __DIR__ . '/admin_boot.php';
require __DIR__ . '/config.php';

function json_out($a, $code = 200)
{
    while (ob_get_level()) @ob_end_clean();
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($a, JSON_UNESCAPED_UNICODE);
    exit;
}

$is_ajax = isset($_POST['ajax']);

if (!isset($is_installed) || !$is_installed) {
    if ($is_ajax) json_out(['ok' => false, 'error' => 'সিস্টেম ইনস্টল করা নেই'], 400);
    header("Location: admin_install.php");
    exit;
}
if (!isset($_SESSION['admin_logged_in'])) {
    if ($is_ajax) json_out(['ok' => false, 'error' => 'সেশন শেষ, আবার লগইন করুন'], 401);
    header("Location: admin_index.php");
    exit;
}

$bot_token = trim((string)$pdo->query("SELECT bot_token FROM settings WHERE id = 1")->fetchColumn());

/** {name} {id} {balance} বসিয়ে প্রতিটি ইউজারের জন্য আলাদা টেক্সট */
function build_text($tpl, $u, $mode)
{
    $name = trim((string)($u['first_name'] ?? ''));
    if ($name === '') $name = 'বন্ধু';
    if ($mode === 'HTML') $name = htmlspecialchars($name, ENT_NOQUOTES);
    return strtr($tpl, [
        '{name}'    => $name,
        '{id}'      => (string)($u['chat_id'] ?? ''),
        '{balance}' => '৳ ' . number_format((float)($u['balance'] ?? 0), 2),
    ]);
}

/** ফর্মের মেসেজ ফিল্ড যাচাই: [text, mode, btn_text, btn_url, error] */
function read_msg_input()
{
    $text = trim((string)($_POST['text'] ?? ''));
    $mode = (($_POST['mode'] ?? '') === 'HTML') ? 'HTML' : 'Plain';
    $bt   = trim((string)($_POST['btn_text'] ?? ''));
    $bu   = trim((string)($_POST['btn_url'] ?? ''));
    $err  = '';
    if ($text === '') $err = 'মেসেজ লিখুন';
    elseif (mb_strlen($text) > 4000) $err = 'মেসেজ সর্বোচ্চ ৪০০০ অক্ষর হতে পারবে';
    elseif (($bt !== '') xor ($bu !== '')) $err = 'বাটনের লেখা ও লিংক দুটোই দিন (অথবা দুটোই ফাঁকা রাখুন)';
    elseif ($bu !== '' && !preg_match('#^(https?://|tg://)#i', $bu)) $err = 'বাটনের লিংক https:// দিয়ে শুরু হতে হবে';
    return [$text, $mode, $bt, $bu, $err];
}

/** একজনকে মেসেজ পাঠানো (429 এলে একবার অপেক্ষা করে আবার চেষ্টা) */
function send_one($token, $chat_id, $text, $mode, $bt, $bu)
{
    $d = ['chat_id' => $chat_id, 'text' => $text, 'disable_web_page_preview' => 'true'];
    if ($mode === 'HTML') $d['parse_mode'] = 'HTML';
    if ($bt !== '' && $bu !== '') {
        $d['reply_markup'] = json_encode(['inline_keyboard' => [[['text' => $bt, 'url' => $bu]]]], JSON_UNESCAPED_UNICODE);
    }
    $r = tg_api($token, 'sendMessage', $d);
    if (empty($r['ok']) && (int)($r['error_code'] ?? 0) === 429) {
        sleep(min(5, max(1, (int)($r['parameters']['retry_after'] ?? 2))));
        $r = tg_api($token, 'sendMessage', $d);
    }
    return $r;
}

function fail_kind($r)
{
    $d = strtolower((string)($r['description'] ?? ''));
    foreach (['blocked', 'deactivated', 'chat not found', 'user not found'] as $k) {
        if (strpos($d, $k) !== false) return 'blocked';
    }
    return 'failed';
}


/** দুই ট্যাবের কমন ফর্ম ফিল্ড ($kind = bc | dm) */
function msg_fields($kind)
{
    ?>
    <div class="msg-fields">
        <div class="mb-3">
            <label class="form-label small fw-bold d-flex justify-content-between">
                <span>মেসেজ</span><span class="text-muted fw-normal"><span class="f-count">0</span> / 4000</span>
            </label>
            <textarea class="form-control f-text" rows="7" maxlength="4000" placeholder="যেমন: হ্যালো {name}, আজ সব সার্ভিসে বিশেষ ছাড়!"></textarea>
        </div>
        <div class="row g-3 mb-3">
            <div class="col-md-4">
                <label class="form-label small fw-bold">ফরম্যাট</label>
                <select class="form-select f-mode">
                    <option value="Plain">সাধারণ লেখা</option>
                    <option value="HTML">HTML</option>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-bold">বাটনের লেখা <span class="text-muted fw-normal">(ঐচ্ছিক)</span></label>
                <input type="text" class="form-control f-bt" maxlength="60" placeholder="যেমন: অর্ডার করুন">
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-bold">বাটনের লিংক</label>
                <input type="text" class="form-control f-bu" placeholder="https://...">
            </div>
        </div>
        <?php if ($kind === 'bc'): ?>
            <button type="button" class="btn-primary-custom w-100" id="bcSend"><i class="bi bi-send-fill me-2"></i> ব্রডকাস্ট শুরু করুন</button>
            <div id="bcProgress" class="mt-3" style="display:none;">
                <div class="progress mb-2"><div class="progress-bar" style="width:0%">0%</div></div>
                <div class="row g-2 text-center">
                    <div class="col-3"><div class="stat-mini"><b class="text-success" id="cSent">0</b><small>সফল</small></div></div>
                    <div class="col-3"><div class="stat-mini"><b class="text-warning" id="cBlocked">0</b><small>ব্লকড</small></div></div>
                    <div class="col-3"><div class="stat-mini"><b class="text-danger" id="cFailed">0</b><small>ব্যর্থ</small></div></div>
                    <div class="col-3"><div class="stat-mini"><b id="cTotal" style="font-size:15px;">0</b><small>মোট</small></div></div>
                </div>
                <button type="button" class="btn btn-light border rounded-3 w-100 mt-2" id="bcStop"><i class="bi bi-stop-circle me-1"></i> থামান</button>
            </div>
        <?php else: ?>
            <button type="button" class="btn-primary-custom w-100" id="dmSend"><i class="bi bi-send-fill me-2"></i> মেসেজ পাঠান</button>
        <?php endif; ?>
        <div class="f-result" style="display:none;"></div>
    </div>
    <?php
}

/* ================= AJAX ================= */
if ($is_ajax) {
    $act = (string)($_POST['do'] ?? '');

    if ($act === 'find_user') {
        $q = ltrim(trim((string)($_POST['q'] ?? '')), '@');
        if ($q === '') json_out(['ok' => true, 'users' => []]);
        $like = '%' . $q . '%';
        $st = $pdo->prepare("SELECT chat_id, username, first_name FROM users WHERE first_name LIKE ? OR username LIKE ? OR chat_id LIKE ? ORDER BY id DESC LIMIT 8");
        $st->execute([$like, $like, $like]);
        json_out(['ok' => true, 'users' => $st->fetchAll(PDO::FETCH_ASSOC)]);
    }

    if ($bot_token === '') json_out(['ok' => false, 'error' => 'Bot Token সেট করা নেই। আগে Settings থেকে বট টোকেন দিন।']);

    if ($act === 'dm_send') {
        [$text, $mode, $bt, $bu, $err] = read_msg_input();
        if ($err) json_out(['ok' => false, 'error' => $err]);
        $st = $pdo->prepare("SELECT chat_id, first_name, balance FROM users WHERE chat_id = ?");
        $st->execute([trim((string)($_POST['chat_id'] ?? ''))]);
        $u = $st->fetch(PDO::FETCH_ASSOC);
        if (!$u) json_out(['ok' => false, 'error' => 'এই ইউজার পাওয়া যায়নি']);
        $r = send_one($bot_token, $u['chat_id'], build_text($text, $u, $mode), $mode, $bt, $bu);
        if (!empty($r['ok'])) json_out(['ok' => true]);
        json_out(['ok' => false, 'error' => (string)($r['description'] ?? 'পাঠানো যায়নি')]);
    }

    if ($act === 'bc_start') {
        [$text, $mode, $bt, $bu, $err] = read_msg_input();
        if ($err) json_out(['ok' => false, 'error' => $err]);
        $aud = (($_POST['aud'] ?? '') === 'all') ? 'all' : 'active';
        $total = (int)$pdo->query($aud === 'all' ? "SELECT COUNT(*) FROM users" : "SELECT COUNT(*) FROM users WHERE is_banned = 0")->fetchColumn();
        if ($total < 1) json_out(['ok' => false, 'error' => 'পাঠানোর মতো কোনো ইউজার নেই']);
        $_SESSION['bc_job'] = ['text' => $text, 'mode' => $mode, 'bt' => $bt, 'bu' => $bu, 'aud' => $aud];
        json_out(['ok' => true, 'total' => $total]);
    }

    if ($act === 'bc_step') {
        $job = $_SESSION['bc_job'] ?? null;
        if (!$job) json_out(['ok' => false, 'error' => 'কাজটি পাওয়া যায়নি, আবার শুরু করুন']);
        @set_time_limit(120);
        $last = (int)($_POST['last_id'] ?? 0);
        $where = $job['aud'] === 'all' ? 'id > ?' : 'is_banned = 0 AND id > ?';
        $st = $pdo->prepare("SELECT id, chat_id, first_name, balance FROM users WHERE $where ORDER BY id ASC LIMIT 20");
        $st->execute([$last]);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);

        $sent = $blocked = $failed = 0;
        $sample = '';
        foreach ($rows as $u) {
            $last = (int)$u['id'];
            $r = send_one($bot_token, $u['chat_id'], build_text($job['text'], $u, $job['mode']), $job['mode'], $job['bt'], $job['bu']);
            if (!empty($r['ok'])) { $sent++; }
            elseif (fail_kind($r) === 'blocked') { $blocked++; }
            else { $failed++; if ($sample === '') $sample = (string)($r['description'] ?? ''); }
            usleep(50000);   // টেলিগ্রামের সীমা (প্রতি সেকেন্ডে ~৩০) মেনে চলতে
        }
        $done = count($rows) < 20;
        if ($done) unset($_SESSION['bc_job']);
        json_out(['ok' => true, 'done' => $done, 'last_id' => $last, 'sent' => $sent, 'blocked' => $blocked, 'failed' => $failed, 'sample' => $sample]);
    }

    if ($act === 'bc_cancel') {
        unset($_SESSION['bc_job']);
        json_out(['ok' => true]);
    }

    json_out(['ok' => false, 'error' => 'Invalid action'], 400);
}

/* ================= পেজ ================= */
$total_users  = (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
$active_users = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE is_banned = 0")->fetchColumn();
$banned_users = $total_users - $active_users;

$pre = null;
$to = trim((string)($_GET['to'] ?? ''));
if ($to !== '') {
    $st = $pdo->prepare("SELECT chat_id, username, first_name FROM users WHERE chat_id = ?");
    $st->execute([$to]);
    $pre = $st->fetch(PDO::FETCH_ASSOC) ?: null;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Broadcast &amp; Message</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <style>
        body { background: #f1f5f9; font-family: 'Poppins', sans-serif; color: #1e293b; overflow-x: hidden;}
        
        /* Sidebar */
        .sidebar { height: 100vh; background: #0f172a; padding-top: 20px; position: fixed; width: 260px; z-index: 1040; transition: 0.3s ease; box-shadow: 4px 0 20px rgba(0,0,0,0.05); overflow-y: auto;}
        .sidebar::-webkit-scrollbar { width: 5px; }
        .sidebar::-webkit-scrollbar-thumb { background: #334155; border-radius: 10px; }
        .sidebar-brand { color: #fff; font-weight: 700; font-size: 22px; text-align: center; margin-bottom: 30px; letter-spacing: 1px; display: flex; align-items: center; justify-content: center; gap: 10px;}
        .nav-item { padding: 0 15px; margin-bottom: 5px; }
        .sidebar a { color: #94a3b8; text-decoration: none; padding: 12px 20px; display: flex; align-items: center; font-weight: 500; font-size: 15px; border-radius: 12px; transition: all 0.3s; }
        .sidebar a i { margin-right: 12px; font-size: 18px; }
        .sidebar a:hover, .sidebar a.active { background: rgba(99, 102, 241, 0.1); color: #6366f1; }
        .sidebar a.active { background: #6366f1; color: #fff; box-shadow: 0 4px 15px rgba(99, 102, 241, 0.3); }

        /* Main Content */
        .main-content { margin-left: 260px; padding: 30px; transition: 0.3s ease; }
        .mobile-header { display: none; background: #fff; padding: 15px 20px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); align-items: center; justify-content: space-between; position: sticky; top: 0; z-index: 1030;}
        .menu-toggle { font-size: 24px; color: #0f172a; cursor: pointer; border: none; background: none; padding: 0;}

        /* Cards */
        .custom-card { background: #fff; border-radius: 24px; padding: 25px; box-shadow: 0 10px 30px -10px rgba(0,0,0,0.05); border: none; margin-bottom: 25px;}
        .custom-alert { border-radius: 16px; font-size: 14px; font-weight: 500; border: none; padding: 14px 18px; }
        
        .form-control { border-radius: 12px; padding: 12px 16px; border: 1.5px solid #e2e8f0; background: #f8fafc; font-size: 14px;}
        .form-control:focus { border-color: #6366f1; background: #fff; box-shadow: none;}
        .form-select { border-radius: 12px; padding: 12px 16px; border: 1.5px solid #e2e8f0; background: #f8fafc; font-size: 14px;}
        .form-select:focus { border-color: #6366f1; box-shadow: none;}
        
        .btn-primary-custom { background: linear-gradient(135deg, #6366f1 0%, #4f46e5 100%); color: white; border: none; border-radius: 12px; padding: 12px; font-weight: 600; transition: transform 0.2s;}
        .btn-primary-custom:active { transform: scale(0.95); }

        /* Stat Cards */
        .stat-card { 
            background: #fff; padding: 20px 25px; border-radius: 20px; 
            box-shadow: 0 10px 30px -10px rgba(0,0,0,0.05); 
            border-left: 4px solid #6366f1;
            transition: transform 0.3s;
            position: relative;
        }
        .stat-card:hover { transform: translateY(-3px); }
        .stat-card .stat-number { font-size: 28px; font-weight: 700; color: #0f172a; }
        .stat-card .stat-label { font-size: 13px; color: #64748b; font-weight: 500; text-transform: uppercase; letter-spacing: 0.5px; }
        .stat-card .stat-icon { font-size: 32px; opacity: 0.15; position: absolute; right: 20px; top: 50%; transform: translateY(-50%); }

        /* Badge */
        .badge-type { 
            background: rgba(99, 102, 241, 0.1); 
            color: #6366f1; 
            padding: 8px 16px; 
            border-radius: 10px; 
            font-weight: 600; 
            font-size: 13px;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }
        .badge-value {
            background: rgba(16, 185, 129, 0.1);
            color: #10b981;
            padding: 8px 16px;
            border-radius: 10px;
            font-weight: 700;
            font-size: 14px;
        }

        /* Info Box */
        .info-box {
            background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
            border-radius: 16px;
            padding: 16px 20px;
            border: 1px solid #e2e8f0;
            margin-bottom: 12px;
        }
        .info-box i { color: #6366f1; font-size: 20px; }

        /* Top Referrer Highlight */
        .top-referrer-box {
            background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%);
            border-radius: 16px;
            padding: 20px;
            border: 2px solid #f59e0b;
            text-align: center;
        }
        .top-referrer-box .crown {
            font-size: 40px;
            display: block;
            margin-bottom: 5px;
        }
        .top-referrer-box .name {
            font-size: 20px;
            font-weight: 700;
            color: #0f172a;
        }
        .top-referrer-box .count {
            font-size: 14px;
            color: #475569;
        }

        /* Responsive */
        @media (max-width: 991px) {
            .sidebar { transform: translateX(-100%); }
            .sidebar.show { transform: translateX(0); }
            .main-content { margin-left: 0; padding: 20px; }
            .mobile-header { display: flex; }
            .sidebar-overlay { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 1035; display: none; }
            .sidebar-overlay.show { display: block; }
        }
    
        .nav-pills .nav-link { border-radius: 12px; font-weight: 600; color: #64748b; padding: 10px 20px; }
        .nav-pills .nav-link.active { background: #6366f1; color: #fff; box-shadow: 0 4px 15px rgba(99,102,241,.25); }
        .tg-preview { background: #dfe7ee; border-radius: 18px; padding: 18px; min-height: 120px; background-image: radial-gradient(rgba(255,255,255,.35) 1px, transparent 1px); background-size: 14px 14px; }
        .tg-bubble { background: #fff; border-radius: 14px 14px 14px 4px; padding: 10px 14px; max-width: 360px; font-size: 14px; line-height: 1.5; box-shadow: 0 1px 2px rgba(0,0,0,.12); word-wrap: break-word; white-space: normal; }
        .tg-bubble .tg-time { font-size: 11px; color: #8a97a5; text-align: right; margin-top: 4px; }
        .tg-btn { display: block; max-width: 360px; margin-top: 4px; text-align: center; background: rgba(255,255,255,.85); border-radius: 10px; padding: 8px; font-size: 13px; font-weight: 600; color: #2481cc; }
        .chip { display: inline-flex; align-items: center; gap: 6px; background: #eef2ff; color: #4f46e5; border-radius: 20px; padding: 4px 12px; font-size: 12px; font-weight: 600; cursor: pointer; border: none; }
        .chip:hover { background: #e0e7ff; }
        .user-pick { border: 1.5px solid #e2e8f0; border-radius: 12px; background: #fff; max-height: 260px; overflow-y: auto; }
        .user-pick .it { padding: 10px 14px; cursor: pointer; border-bottom: 1px solid #f1f5f9; font-size: 14px; }
        .user-pick .it:hover { background: #f8fafc; }
        .user-pick .it:last-child { border-bottom: none; }
        .sel-user { display: flex; align-items: center; gap: 12px; background: #f0fdf4; border: 1.5px solid #bbf7d0; border-radius: 14px; padding: 12px 16px; }
        .progress { height: 14px; border-radius: 10px; background: #e2e8f0; }
        .progress-bar { transition: width .3s ease; background: linear-gradient(90deg, #6366f1, #22c55e); }
        .stat-mini { text-align: center; padding: 10px; border-radius: 14px; background: #f8fafc; }
        .stat-mini b { display: block; font-size: 22px; }
    </style>
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="admin_panel.css">
</head>
<body>

<?php require __DIR__ . '/admin_nav.php'; ?>

<div class="main-content">
    <h3 class="fw-bold mb-4 text-dark"><i class="bi bi-megaphone-fill text-primary me-2"></i> Broadcast &amp; Message</h3>

    <?php if ($bot_token === ''): ?>
        <div class="alert alert-warning custom-alert"><i class="bi bi-exclamation-triangle-fill me-2"></i> Bot Token সেট করা নেই। মেসেজ পাঠাতে আগে <a href="admin_settings.php" class="fw-bold">Settings</a> থেকে টোকেন দিন।</div>
    <?php endif; ?>

    <div class="row mb-4 g-3">
        <div class="col-md-4"><div class="stat-card"><div class="stat-number"><?= $total_users ?></div><div class="stat-label">মোট ইউজার</div><i class="bi bi-people-fill stat-icon"></i></div></div>
        <div class="col-md-4"><div class="stat-card" style="border-left-color:#22c55e;"><div class="stat-number"><?= $active_users ?></div><div class="stat-label">অ্যাক্টিভ (ব্যান ছাড়া)</div><i class="bi bi-person-check-fill stat-icon"></i></div></div>
        <div class="col-md-4"><div class="stat-card" style="border-left-color:#ef4444;"><div class="stat-number"><?= $banned_users ?></div><div class="stat-label">ব্যান করা</div><i class="bi bi-person-x-fill stat-icon"></i></div></div>
    </div>

    <ul class="nav nav-pills mb-3 gap-2" id="msgTabs">
        <li class="nav-item"><button class="nav-link <?= $pre ? '' : 'active' ?>" data-bs-toggle="pill" data-bs-target="#tabBc" type="button"><i class="bi bi-broadcast me-1"></i> Broadcast</button></li>
        <li class="nav-item"><button class="nav-link <?= $pre ? 'active' : '' ?>" data-bs-toggle="pill" data-bs-target="#tabDm" type="button"><i class="bi bi-chat-dots-fill me-1"></i> Direct Message</button></li>
    </ul>

    <div class="row g-4">
        <div class="col-lg-7">
            <div class="tab-content">

                <!-- ব্রডকাস্ট -->
                <div class="tab-pane fade <?= $pre ? '' : 'show active' ?>" id="tabBc">
                    <div class="custom-card">
                        <h5 class="fw-bold mb-3">সবাইকে মেসেজ পাঠান</h5>
                        <div class="mb-3">
                            <label class="form-label small fw-bold">কাদের পাঠাবেন</label>
                            <select id="bcAud" class="form-select">
                                <option value="active">সব অ্যাক্টিভ ইউজার (<?= $active_users ?> জন)</option>
                                <option value="all">ব্যান করা সহ সবাই (<?= $total_users ?> জন)</option>
                            </select>
                        </div>
                        <?php msg_fields('bc'); ?>
                    </div>
                </div>

                <!-- সরাসরি মেসেজ -->
                <div class="tab-pane fade <?= $pre ? 'show active' : '' ?>" id="tabDm">
                    <div class="custom-card">
                        <h5 class="fw-bold mb-3">নির্দিষ্ট ইউজারকে মেসেজ</h5>
                        <div id="dmPicker" class="mb-3" style="<?= $pre ? 'display:none' : '' ?>">
                            <label class="form-label small fw-bold">ইউজার খুঁজুন (নাম, @username বা Chat ID)</label>
                            <input type="text" id="dmSearch" class="form-control" placeholder="যেমন: rahim বা 123456789" autocomplete="off">
                            <div id="dmResults" class="user-pick mt-2" style="display:none;"></div>
                        </div>
                        <div id="dmSelected" class="sel-user mb-3" style="<?= $pre ? '' : 'display:none' ?>">
                            <i class="bi bi-person-check-fill fs-4 text-success"></i>
                            <div class="flex-grow-1">
                                <div class="fw-bold" id="dmName"><?= $pre ? htmlspecialchars($pre['first_name'] ?: 'User') : '' ?></div>
                                <div class="small text-muted" id="dmMeta"><?= $pre ? htmlspecialchars(($pre['username'] ? '@' . $pre['username'] . ' · ' : '') . $pre['chat_id']) : '' ?></div>
                            </div>
                            <button type="button" class="btn btn-sm btn-light border rounded-3" id="dmChange">বদলান</button>
                        </div>
                        <input type="hidden" id="dmChat" value="<?= $pre ? htmlspecialchars($pre['chat_id']) : '' ?>">
                        <?php msg_fields('dm'); ?>
                    </div>
                </div>

            </div>
        </div>

        <div class="col-lg-5">
            <div class="custom-card">
                <h6 class="fw-bold mb-3"><i class="bi bi-eye-fill text-primary me-2"></i> প্রিভিউ</h6>
                <div class="tg-preview">
                    <div class="tg-bubble"><div id="pvText" class="text-muted">মেসেজ লিখলে এখানে দেখা যাবে…</div><div class="tg-time">now</div></div>
                    <div class="tg-btn" id="pvBtn" style="display:none;"></div>
                </div>
                <div class="mt-3 small text-muted">
                    <div class="fw-bold mb-1">ব্যক্তিগত করতে এগুলো বসান:</div>
                    <button type="button" class="chip" data-ph="{name}">{name}</button>
                    <button type="button" class="chip" data-ph="{balance}">{balance}</button>
                    <button type="button" class="chip" data-ph="{id}">{id}</button>
                    <div class="mt-2">HTML মোডে <code>&lt;b&gt;</code> <code>&lt;i&gt;</code> <code>&lt;a href="..."&gt;</code> চলবে।</div>
                </div>
            </div>
        </div>
    </div>

    <div class="text-center mt-4 pb-3">
        <a href="https://t.me/8801613535039" target="_blank" rel="noopener noreferrer" style="text-decoration:none; color:#64748b; font-size:12px; font-weight:600;">
            <i class="bi bi-telegram text-primary me-1"></i> Developer by Team Sohan
        </a>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="admin_panel.js"></script>
<script>
const CSRF = <?= json_encode($_SESSION['csrf']) ?>;
const $ = (s, r) => (r || document).querySelector(s);
const $$ = (s, r) => Array.from((r || document).querySelectorAll(s));

async function api(data) {
    const fd = new FormData();
    fd.append('ajax', '1');
    for (const k in data) fd.append(k, data[k]);
    const r = await fetch('admin_message.php', { method: 'POST', body: fd, headers: { 'X-CSRF-Token': CSRF }, credentials: 'same-origin' });
    let j; try { j = await r.json(); } catch (e) { j = { ok: false, error: 'সার্ভার থেকে ভুল উত্তর এসেছে (' + r.status + ')' }; }
    return j;
}
function esc(s) { return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;'); }
function alertBox(el, ok, html) { el.className = 'alert custom-alert mt-3 ' + (ok ? 'alert-success' : 'alert-danger'); el.innerHTML = html; el.style.display = ''; }

/* ---------- প্রিভিউ ---------- */
let activePane = () => $('.tab-pane.active');
function refreshPreview() {
    const pane = activePane(); if (!pane) return;
    const text = $('.f-text', pane).value, mode = $('.f-mode', pane).value;
    const bt = $('.f-bt', pane).value.trim(), bu = $('.f-bu', pane).value.trim();
    let t = text.split('{name}').join('Rahim').split('{id}').join('123456789').split('{balance}').join('৳ 250.00');
    let h = esc(t);
    if (mode === 'HTML') {
        h = h.replace(/&lt;(\/?)(b|strong|i|em|u|s|code|pre)&gt;/gi, '<$1$2>')
             .replace(/&lt;a href="(https?:\/\/[^"<>]+)"&gt;/gi, '<a href="$1" target="_blank" rel="noopener">')
             .replace(/&lt;\/a&gt;/gi, '</a>');
    }
    const pv = $('#pvText');
    if (t.trim() === '') { pv.className = 'text-muted'; pv.textContent = 'মেসেজ লিখলে এখানে দেখা যাবে…'; }
    else { pv.className = ''; pv.innerHTML = h.replace(/\n/g, '<br>'); }
    const b = $('#pvBtn');
    if (bt && bu) { b.textContent = bt; b.style.display = ''; } else { b.style.display = 'none'; }
    $$('.f-count', pane).forEach(c => c.textContent = text.length);
}
document.addEventListener('input', e => { if (e.target.closest('.msg-fields')) refreshPreview(); });
document.addEventListener('change', e => { if (e.target.closest('.msg-fields')) refreshPreview(); });
$$('[data-bs-toggle="pill"]').forEach(b => b.addEventListener('shown.bs.tab', refreshPreview));
$$('.chip').forEach(c => c.addEventListener('click', () => {
    const ta = $('.f-text', activePane()); const ph = c.dataset.ph;
    const s = ta.selectionStart || 0, e = ta.selectionEnd || 0;
    ta.value = ta.value.slice(0, s) + ph + ta.value.slice(e);
    ta.focus(); ta.selectionStart = ta.selectionEnd = s + ph.length; refreshPreview();
}));

/* ---------- ব্রডকাস্ট ---------- */
let bcRun = false, bcStop = false;
$('#bcSend').addEventListener('click', async () => {
    const pane = $('#tabBc'), res = $('.f-result', pane), btn = $('#bcSend');
    const payload = () => ({ text: $('.f-text', pane).value, mode: $('.f-mode', pane).value, btn_text: $('.f-bt', pane).value, btn_url: $('.f-bu', pane).value, aud: $('#bcAud').value });
    res.style.display = 'none';
    if (bcRun) return;
    const start = await api({ do: 'bc_start', ...payload() });
    if (!start.ok) { alertBox(res, false, esc(start.error)); return; }
    if (!confirm('মোট ' + start.total + ' জনকে এই মেসেজ পাঠানো হবে। শুরু করবেন?')) { api({ do: 'bc_cancel' }); return; }

    bcRun = true; bcStop = false; btn.disabled = true;
    const box = $('#bcProgress'); box.style.display = '';
    const bar = $('.progress-bar', box);
    let sent = 0, blocked = 0, failed = 0, last = 0, sample = '', done = false;
    const paint = () => {
        const n = sent + blocked + failed, pct = Math.min(100, Math.round(n / start.total * 100));
        bar.style.width = pct + '%'; bar.textContent = pct + '%';
        $('#cSent').textContent = sent; $('#cBlocked').textContent = blocked; $('#cFailed').textContent = failed;
        $('#cTotal').textContent = n + ' / ' + start.total;
    };
    paint();
    while (!done && !bcStop) {
        const r = await api({ do: 'bc_step', last_id: last });
        if (!r.ok) { alertBox(res, false, esc(r.error)); break; }
        sent += r.sent; blocked += r.blocked; failed += r.failed; last = r.last_id; done = r.done;
        if (!sample && r.sample) sample = r.sample;
        paint();
    }
    if (bcStop && !done) await api({ do: 'bc_cancel' });
    bcRun = false; btn.disabled = false;
    const msg = (done ? '<b>ব্রডকাস্ট শেষ।</b> ' : '<b>থামানো হয়েছে।</b> ') + 'সফল: ' + sent + ', ব্লক/ডিলিট করা: ' + blocked + ', ব্যর্থ: ' + failed +
        (sample ? '<br><small>ব্যর্থতার কারণ (নমুনা): ' + esc(sample) + '</small>' : '');
    alertBox(res, failed === 0, msg);
});
$('#bcStop').addEventListener('click', () => { bcStop = true; });

/* ---------- সরাসরি মেসেজ ---------- */
let t = null;
$('#dmSearch').addEventListener('input', e => {
    clearTimeout(t); const q = e.target.value.trim(); const box = $('#dmResults');
    if (!q) { box.style.display = 'none'; return; }
    t = setTimeout(async () => {
        const r = await api({ do: 'find_user', q });
        if (!r.ok) return;
        box.innerHTML = r.users.length ? '' : '<div class="it text-muted">কোনো ইউজার পাওয়া যায়নি</div>';
        r.users.forEach(u => {
            const d = document.createElement('div'); d.className = 'it';
            d.innerHTML = '<b>' + esc(u.first_name || 'User') + '</b> <span class="text-muted small">' + (u.username ? '@' + esc(u.username) + ' · ' : '') + esc(u.chat_id) + '</span>';
            d.addEventListener('click', () => pickUser(u));
            box.appendChild(d);
        });
        box.style.display = '';
    }, 250);
});
function pickUser(u) {
    $('#dmChat').value = u.chat_id;
    $('#dmName').textContent = u.first_name || 'User';
    $('#dmMeta').textContent = (u.username ? '@' + u.username + ' · ' : '') + u.chat_id;
    $('#dmSelected').style.display = ''; $('#dmPicker').style.display = 'none'; $('#dmResults').style.display = 'none';
}
$('#dmChange').addEventListener('click', () => { $('#dmChat').value = ''; $('#dmSelected').style.display = 'none'; $('#dmPicker').style.display = ''; $('#dmSearch').focus(); });
$('#dmSend').addEventListener('click', async () => {
    const pane = $('#tabDm'), res = $('.f-result', pane), btn = $('#dmSend');
    if (!$('#dmChat').value) { alertBox(res, false, 'আগে একজন ইউজার বেছে নিন'); return; }
    btn.disabled = true;
    const r = await api({ do: 'dm_send', chat_id: $('#dmChat').value, text: $('.f-text', pane).value, mode: $('.f-mode', pane).value, btn_text: $('.f-bt', pane).value, btn_url: $('.f-bu', pane).value });
    btn.disabled = false;
    alertBox(res, r.ok, r.ok ? '<i class="bi bi-check-circle-fill me-1"></i> মেসেজ পাঠানো হয়েছে।' : esc(r.error));
});
refreshPreview();
</script>
</body>
</html>
