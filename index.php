<?php
// index.php - Premium SMM Mini App (BDT Edition) - Fixed Category Grid
require 'config.php';
app_session_start();

if (!isset($is_installed) || !$is_installed) {
    header("Location: admin_install.php");
    exit;
}

// Fetch Settings
$stmt = $pdo->query("SELECT * FROM settings WHERE id = 1");
$settings = $stmt->fetch(PDO::FETCH_ASSOC);

// পুরোনো demo সেশন বাতিল
if (($_SESSION['user_chat_id'] ?? '') === 'demo_user') unset($_SESSION['user_chat_id']);

// Telegram Mini App যাচাই (initData সার্ভারে ভেরিফাই করা হয়)
if (isset($_POST['init_data'])) {
    $ip = null;
    $u = tg_verify_init_data($_POST['init_data'], $settings['bot_token'], $ip);
    if (!$u) {
        http_response_code(403);
        exit("fail:" . ($GLOBALS['tg_verify_err'] ?? ''));
    }
    session_regenerate_id(true);
    $tg_id = (string)$u['id'];
    $_SESSION['user_chat_id'] = $tg_id;
    $first = (string)($u['first_name'] ?? 'User');
    $uname = (string)($u['username'] ?? '');

    // রেফার আইডি: initData-র সাইন করা start_param (t.me/বট?startapp=ID) সবচেয়ে নির্ভরযোগ্য, না থাকলে ?ref=
    $ref_raw = (string)($ip['start_param'] ?? '');
    if (ref_parse($ref_raw) === null) $ref_raw = (string)($_POST['ref'] ?? '');

    // নতুন ইউজার হলে তৈরি হবে এবং রেফার ref_pending এ জমা থাকবে (বোনাস Force Join পার হওয়ার পর)
    register_user($pdo, $tg_id, $uname, $first, $ref_raw);
    $pdo->prepare("UPDATE users SET first_name = ?, username = ? WHERE chat_id = ?")
        ->execute([$first, $uname !== '' ? $uname : null, $tg_id]);
    exit("success");
}

// If session is not set, load JS to authenticate
if (!isset($_SESSION['user_chat_id'])) {
    echo '<!DOCTYPE html><html><head><meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <script src="https://telegram.org/js/telegram-web-app.js"></script>
    </head><body style="font-family:sans-serif;text-align:center;color:#2b3674;background:#f4f7fe;padding-top:40vh;">
    <h3 id="s">Connecting...</h3>
    <script>
        var tg = window.Telegram && window.Telegram.WebApp;
        var box = document.getElementById("s");
        function fail(m) { box.textContent = m; }
        if (!tg || !tg.initData) {
            fail("অ্যাপটি Telegram বটের Open App বাটন থেকে চালু করুন।");
        } else {
            tg.expand();
            fetch("index.php", {
                method: "POST",
                credentials: "same-origin",
                headers: {"Content-Type": "application/x-www-form-urlencoded"},
                body: "init_data=" + encodeURIComponent(tg.initData) + "&ref=" + encodeURIComponent(new URLSearchParams(location.search).get("ref") || "")
            }).then(function (r) {
                if (!r.ok) return r.text().then(function (t) { t = String(t || "").replace(/<[^>]*>/g, "").trim().slice(0, 40); fail("যাচাই ব্যর্থ। অ্যাপ বন্ধ করে আবার খুলুন। [" + r.status + (t ? " " + t : "") + "]"); });
                if (location.search.indexOf("auth=1") !== -1) return fail("সেশন সেভ হচ্ছে না। মোবাইল Telegram থেকে খুলুন।");
                location.replace("index.php?auth=1" + location.hash);
            }).catch(function () { fail("নেটওয়ার্ক সমস্যা। আবার চেষ্টা করুন।"); });
        }
    </script>
    </body></html>';
    exit;
}

$chat_id = $_SESSION['user_chat_id'];

// Fetch User Data
$stmt = $pdo->prepare("SELECT * FROM users WHERE chat_id = ?");
$stmt->execute([$chat_id]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

// Auto-register instead of showing "User not found"
if (!$user) {
    unset($_SESSION['user_chat_id'], $_SESSION['join_key']);
    header('Location: index.php');
    exit;
}
if (!$user) die("<div style='text-align:center; color:#ff4d4f; padding:50px; font-family:sans-serif;'><h3>Something went wrong.</h3><p>Please reload the page.</p></div>");
if ($user['is_banned'] == 1) die("<div style='text-align:center; color:#ff4d4f; padding:50px; font-family:sans-serif;'><h3>Access Denied.</h3><p>Your account is banned.</p></div>");

require_join($pdo, $chat_id);

// ✅ Force Join পার হয়েছে: রেফার থাকলে এখন চালু হবে (একবারই) এবং স্বাগত পপআপ দেখাবে
$ref_popup = null;
$act = ref_activate($pdo, $user);
if ($act) {
    $ref_popup = ['type' => 'welcome', 'text' => ref_text_welcome($act['name'])];
}

$message = "";

// Handle Order Placement
if (isset($_POST['place_order'])) {
    $service_id = (int)($_POST['service_id'] ?? 0);
    $link = trim((string)($_POST['link'] ?? ''));
    $quantity = (int)($_POST['quantity'] ?? 0);
    $link_ok = strlen($link) >= 3 && strlen($link) <= 500 && !preg_match('/[\x00-\x1F\x7F\s]/', $link);
    
    $s_stmt = $pdo->prepare("SELECT * FROM services WHERE id = ? AND status = 1");
    $s_stmt->execute([$service_id]);
    $service = $s_stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$link_ok) {
        $message = "<div class='alert alert-warning custom-alert'><i class='bi bi-info-circle-fill me-2'></i> সঠিক লিংক দিন (ফাঁকা স্পেস ছাড়া, সর্বোচ্চ ৫০০ অক্ষর)।</div>";
    } elseif ($service) {
        if ($quantity > 0 && $quantity >= $service['min_qty'] && $quantity <= $service['max_qty']) {
            $charge = round(($service['sell_price'] / 1000) * $quantity, 2);

            // ব্যালেন্স কাটা একটি অ্যাটমিক আপডেটে (প্যারালাল রিকোয়েস্টে ডাবল-স্পেন্ড হবে না)
            $ded = $pdo->prepare("UPDATE users SET balance = balance - ?, total_spent = total_spent + ? WHERE id = ? AND balance >= ?");
            $ded->execute([$charge, $charge, $user['id'], $charge]);

            if ($charge > 0 && $ded->rowCount() > 0) {
                $new_balance = $user['balance'] - $charge;

                // Place order to SMMGen API
                $ch = curl_init();
                curl_setopt($ch, CURLOPT_URL, $settings['smm_api_url']);
                curl_setopt($ch, CURLOPT_POST, 1);
                curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
                    'key' => $settings['smm_api_key'],
                    'action' => 'add',
                    'service' => $service['api_service_id'],
                    'link' => $link,
                    'quantity' => $quantity
                ]));
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 8);
                curl_setopt($ch, CURLOPT_TIMEOUT, 25);
                $response = curl_exec($ch);
                curl_close($ch);

                $api_res = json_decode((string)$response, true);
                
                if (isset($api_res['order'])) {
                    $api_order_id = preg_replace('/[^A-Za-z0-9_\-]/', '', (string)$api_res['order']);
                    $pdo->prepare("INSERT INTO orders (user_id, api_order_id, service_id, link, quantity, charge, status) VALUES (?, ?, ?, ?, ?, ?, 'Pending')")
                        ->execute([$user['id'], $api_order_id, $service['id'], $link, $quantity, $charge]);
                    
                    $message = "<div class='alert alert-success custom-alert'><i class='bi bi-check-circle-fill me-2'></i> Order Placed! ID: <b>#$api_order_id</b></div>";
                    $user['balance'] = $new_balance; 
                } else {
                    $pdo->prepare("UPDATE users SET balance = balance + ?, total_spent = total_spent - ? WHERE id = ?")->execute([$charge, $charge, $user['id']]);
                    $error_msg = htmlspecialchars(is_string($api_res['error'] ?? null) ? $api_res['error'] : "Unknown API Error");
                    $message = "<div class='alert alert-danger custom-alert'><i class='bi bi-exclamation-triangle-fill me-2'></i> API Error: $error_msg. Refunded.</div>";
                }
            } else {
                $message = "<div class='alert alert-danger custom-alert'><i class='bi bi-wallet2 me-2'></i> Insufficient balance!</div>";
            }
        } else {
            $message = "<div class='alert alert-warning custom-alert'><i class='bi bi-info-circle-fill me-2'></i> Qty: Min {$service['min_qty']} - Max {$service['max_qty']}.</div>";
        }
    } else {
        $message = "<div class='alert alert-danger custom-alert'><i class='bi bi-x-circle-fill me-2'></i> Invalid Service!</div>";
    }
}

// Fetch Categories & Services
$categories = $pdo->query("SELECT * FROM categories WHERE status = 1")->fetchAll(PDO::FETCH_ASSOC);
$services = $pdo->query("SELECT * FROM services WHERE status = 1")->fetchAll(PDO::FETCH_ASSOC);
// প্রোভাইডারের কস্ট প্রাইস ব্রাউজারে পাঠানো হয় না (সার্ভিস আইডি দেখানো হয়)
foreach ($services as $__i => $__s) { unset($services[$__i]['api_price']); }
$services_json = json_encode(array_values($services), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Home - Premium Panel</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    
    <style>
        body { 
            background-color: #f4f7fe; 
            font-family: 'Poppins', sans-serif; 
            color: #2b3674; 
            padding-bottom: 90px;
        }
        
        /* Premium Wallet & Profile Header */
        .wallet-card {
            background: linear-gradient(135deg, #111c44 0%, #2b3674 100%);
            color: #ffffff;
            border-radius: 0 0 30px 30px;
            padding: 30px 20px 25px 20px;
            box-shadow: 0 10px 30px rgba(17, 28, 68, 0.15);
            position: relative;
            overflow: hidden;
            margin-bottom: 20px;
        }
        .wallet-card::after {
            content: ""; 
            position: absolute; 
            top: -50%; 
            right: -20%; 
            width: 200px; 
            height: 200px;
            background: radial-gradient(circle, rgba(255,255,255,0.1) 0%, rgba(255,255,255,0) 70%); 
            border-radius: 50%;
        }
        
        .profile-row { 
            display: flex; 
            justify-content: space-between; 
            align-items: center; 
            position: relative; 
            z-index: 2; 
            margin-bottom: 25px; 
        }
        .profile-info { 
            display: flex; 
            align-items: center; 
            gap: 12px; 
        }
        
        /* Avatar & Online Dot */
        .avatar-wrapper { 
            position: relative; 
            width: 55px; 
            height: 55px; 
        }
        .avatar-box {
            width: 100%; 
            height: 100%; 
            border-radius: 50%;
            background: linear-gradient(135deg, #00f2fe 0%, #4facfe 100%);
            display: flex; 
            align-items: center; 
            justify-content: center;
            font-size: 24px; 
            font-weight: 600; 
            color: white;
            border: 2px solid rgba(255, 255, 255, 0.3);
            background-size: cover; 
            background-position: center;
        }
        .online-dot {
            position: absolute; 
            bottom: 2px; 
            right: 2px; 
            width: 14px; 
            height: 14px;
            background-color: #00d231; 
            border: 2.5px solid #111c44; 
            border-radius: 50%;
        }
        
        /* Badges & Name */
        .user-name { 
            font-size: 17px; 
            font-weight: 600; 
            margin: 0; 
            display: flex; 
            align-items: center; 
            gap: 5px; 
        }
        .verified-badge { 
            color: #00f2fe; 
            font-size: 16px; 
        }
        .premium-tag {
            background: rgba(255, 193, 7, 0.2); 
            color: #ffc107; 
            font-size: 11px;
            padding: 3px 8px; 
            border-radius: 20px; 
            font-weight: 500; 
            display: inline-flex; 
            align-items: center; 
            gap: 4px;
            border: 1px solid rgba(255, 193, 7, 0.4); 
            margin-top: 3px;
        }

        .balance-title { 
            font-size: 13px; 
            font-weight: 400; 
            opacity: 0.8; 
            margin: 0; 
        }
        .balance-amount { 
            font-size: 34px; 
            font-weight: 700; 
            margin: 0; 
            line-height: 1.2; 
        }

        /* Notice Bar */
        .notice-bar {
            background: #fff; 
            padding: 12px 15px; 
            border-radius: 16px; 
            margin: 0 15px 20px 15px;
            display: flex; 
            align-items: center; 
            box-shadow: 0 4px 15px rgba(0,0,0,0.03); 
            border-left: 4px solid #ffc107;
        }
        .notice-bar i { 
            color: #ffc107; 
            font-size: 18px; 
        }

        /* =============================================
           NEW: Category Grid (3 per row) - Fixed
           ============================================= */
        .section-title { 
            font-size: 16px; 
            font-weight: 600; 
            margin: 0 15px 12px 15px; 
            color: #111c44;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .section-title i { 
            color: #4facfe; 
        }

        .category-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 12px;
            padding: 0 15px 20px 15px;
        }

        .cat-card {
            background: #ffffff;
            border-radius: 16px;
            padding: 16px 10px;
            text-align: center;
            border: 2px solid transparent;
            box-shadow: 0 4px 15px rgba(0,0,0,0.04);
            transition: all 0.3s ease;
            cursor: pointer;
            min-height: 85px;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
        }
        .cat-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(0,0,0,0.08);
        }
        .cat-card:active {
            transform: scale(0.95);
        }
        
        .cat-card img { 
            width: 36px; 
            height: 36px; 
            object-fit: contain; 
            margin-bottom: 6px;
        }
        .cat-card span { 
            display: block; 
            font-size: 12px; 
            font-weight: 500; 
            color: #64748b; 
            line-height: 1.3;
            max-width: 100%;
            overflow: hidden;
            text-overflow: ellipsis;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
        }
        
        .cat-card.active {
            border-color: #4facfe;
            background: rgba(79, 172, 254, 0.06);
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(79, 172, 254, 0.15);
        }
        .cat-card.active span { 
            color: #4facfe; 
            font-weight: 600; 
        }

        /* Responsive: 2 per row on smaller screens */
        @media (max-width: 420px) {
            .category-grid {
                grid-template-columns: repeat(2, 1fr);
                gap: 10px;
            }
            .cat-card {
                padding: 14px 8px;
                min-height: 75px;
            }
            .cat-card img {
                width: 30px;
                height: 30px;
            }
            .cat-card span {
                font-size: 11px;
            }
        }

        /* Main Form */
        .form-card { 
            background: #ffffff; 
            border-radius: 24px; 
            padding: 25px 20px; 
            margin: 0 15px; 
            box-shadow: 0 5px 20px rgba(0,0,0,0.03); 
        }
        .form-label { 
            font-size: 13px; 
            font-weight: 500; 
            color: #a3aed1; 
            margin-bottom: 6px; 
        }
        .form-control, .form-select {
            border-radius: 14px; 
            padding: 14px 16px; 
            border: 1.5px solid #e2e8f0;
            background: #f8fafc; 
            font-size: 14px; 
            color: #2b3674; 
            font-weight: 500; 
            box-shadow: none !important;
        }
        .form-control:focus, .form-select:focus { 
            border-color: #4facfe; 
            background: #ffffff; 
        }
        
        /* Service Info Box */
        .service-details-box {
            background: #f8fafc; 
            border-radius: 12px; 
            padding: 12px 15px; 
            margin-bottom: 15px;
            border: 1px dashed #cbd5e1; 
            font-size: 13px; 
            color: #64748b;
        }
        .service-details-box b { 
            color: #2b3674; 
        }

        .price-display {
            background: rgba(79, 172, 254, 0.08); 
            border-radius: 16px; 
            padding: 15px;
            text-align: center; 
            border: 1px solid rgba(79, 172, 254, 0.15); 
            margin-bottom: 20px;
        }
        .price-display h3 { 
            font-size: 28px; 
            font-weight: 700; 
            color: #111c44; 
            margin: 5px 0 0 0; 
        }
        .price-display small {
            font-size: 12px;
            color: #94a3b8;
        }

        /* Submit Button */
        .btn-premium {
            background: linear-gradient(135deg, #00c6ff 0%, #0072ff 100%); 
            border: none; 
            color: white;
            padding: 16px; 
            border-radius: 14px; 
            font-weight: 600; 
            font-size: 15px; 
            width: 100%;
            transition: all 0.3s ease; 
            box-shadow: 0 8px 20px rgba(0, 114, 255, 0.25);
        }
        .btn-premium:active { 
            transform: translateY(2px); 
        }
        .custom-alert { 
            border-radius: 14px; 
            font-size: 14px; 
            margin: 0 15px 20px 15px; 
            font-weight: 500; 
            border: none; 
        }

        /* Input Group Fix */
        .input-group-text {
            background-color: #f8fafc;
            border-color: #e2e8f0;
            border-radius: 14px 0 0 14px !important;
        }
        .input-group .form-control {
            border-radius: 0 14px 14px 0 !important;
        }

        /* ---------- Order page refinements ---------- */
        body { background:#f3f5fa; color:#26304f; -webkit-font-smoothing:antialiased; }
        .wallet-card { border-radius:0 0 22px 22px; background:#18224d; box-shadow:0 6px 18px rgba(24,34,77,.14); }
        .wallet-card::after { display:none; }
        .balance-amount { font-size:30px; letter-spacing:-.3px; }
        .premium-tag { background:rgba(255,255,255,.1); color:#e7ecff; border:1px solid rgba(255,255,255,.18); }

        .notice-bar { border-radius:12px; box-shadow:none; border:1px solid #e6eaf3; border-left:3px solid #f2b01e; }

        .section-title { font-size:15px; letter-spacing:.1px; }
        .category-grid { gap:10px; }
        .cat-card { border-radius:12px; border:1px solid #e6eaf3; box-shadow:none; min-height:80px; padding:12px 8px; }
        .cat-card:hover { transform:none; box-shadow:0 2px 8px rgba(24,34,77,.07); }
        .cat-card.active { border-color:#3d6df2; background:#eef3ff; transform:none; box-shadow:none; }
        .cat-card.active span { color:#3d6df2; }
        .cat-card span { color:#5a6685; }

        .form-card { border-radius:16px; border:1px solid #e6eaf3; box-shadow:0 1px 3px rgba(24,34,77,.05); padding:20px 18px; }
        .form-label { color:#6b7794; font-size:12.5px; font-weight:500; letter-spacing:.2px; }
        .form-control, .form-select { border-radius:10px; padding:12px 14px; border:1px solid #dde3ef; background:#fafbfe; font-size:14px; }
        .form-control:focus, .form-select:focus { border-color:#3d6df2; background:#fff; box-shadow:0 0 0 3px rgba(61,109,242,.12) !important; }
        .input-group-text { border-radius:10px 0 0 10px; border-color:#dde3ef; background:#f1f4fa; }

        .service-details-box { background:#fff; border:1px solid #e6eaf3; border-radius:12px; padding:0; overflow:hidden; font-size:12px; }
        .sd-grid { display:grid; grid-template-columns:1fr 1fr; }
        .sd-cell { padding:10px 14px; display:flex; flex-direction:column; gap:2px; border-bottom:1px solid #eef1f7; }
        .sd-cell:nth-child(odd) { border-right:1px solid #eef1f7; }
        .sd-cell:nth-last-child(-n+2) { border-bottom:0; }
        .sd-k { font-size:11px; color:#8a94ad; text-transform:uppercase; letter-spacing:.5px; }
        .sd-v { font-size:14px; font-weight:600; color:#26304f; }
        .sd-accent { color:#3d6df2; }

        .price-display { background:#f3f6ff; border:1px solid #dfe7fb; border-radius:12px; padding:12px; }
        .price-display small { color:#6b7794; }
        .price-display h3 { font-size:24px; color:#18224d; }

        .btn-premium { background:#3d6df2; border-radius:10px; padding:14px; font-size:15px; font-weight:600; box-shadow:0 3px 10px rgba(61,109,242,.28); }
        .btn-premium:hover { background:#3261e6; }
    </style>
</head>
<body>

<!-- Premium Wallet Header -->
<div class="wallet-card">
    <div class="profile-row">
        <div class="profile-info">
            <div class="avatar-wrapper">
                <div class="avatar-box" id="user-avatar">
                    <span id="avatar-initial"><?= strtoupper(substr(htmlspecialchars($user['first_name']), 0, 1)) ?></span>
                </div>
                <div class="online-dot"></div>
            </div>
            <div>
                <p class="user-name">
                    <?= htmlspecialchars($user['first_name']) ?>
                    <i class="bi bi-patch-check-fill verified-badge" title="Verified User"></i>
                </p>
                <div class="premium-tag">
                    <i class="bi bi-star-fill"></i> Premium Member
                </div>
            </div>
        </div>
    </div>
    
    <div style="position: relative; z-index: 2;">
        <p class="balance-title">Available Balance</p>
        <p class="balance-amount">৳ <?= number_format($user['balance'], 4) ?></p>
    </div>
</div>

<!-- Notice Section -->
<?php if(!empty($settings['notice'])): ?>
<div class="notice-bar">
    <i class="bi bi-bell-fill me-3"></i>
    <marquee behavior="scroll" direction="left" style="flex: 1; font-size: 13px; font-weight: 500; color: #475569;">
        <?= htmlspecialchars($settings['notice']) ?>
    </marquee>
</div>
<?php endif; ?>

<!-- Notifications -->
<?= $message ?>

<!-- Category Grid Section - 3 Per Row -->
<h5 class="section-title">
    <i class="bi bi-grid-3x3-gap-fill"></i> Select Category
</h5>
<div class="category-grid" id="categoryGrid">
    <?php foreach($categories as $cat): ?>
    <div class="cat-card" onclick="selectCategory(<?= $cat['id'] ?>, this)" data-cat-id="<?= $cat['id'] ?>">
        <img src="<?= htmlspecialchars($cat['icon']) ?>" onerror="this.src='https://cdn-icons-png.flaticon.com/512/8214/8214155.png';">
        <span><?= htmlspecialchars($cat['name']) ?></span>
    </div>
    <?php endforeach; ?>
    <?php if(empty($categories)): ?>
        <div class="text-muted small" style="grid-column: 1 / -1; text-align: center; padding: 20px;">
            <i class="bi bi-folder-x" style="font-size: 30px; display: block; color: #cbd5e1;"></i>
            No categories available.
        </div>
    <?php endif; ?>
</div>

<!-- Order Form -->
<div class="form-card mt-2">
    <form method="POST">
        <!-- Hidden input to store selected category -->
        <input type="hidden" name="category_id" id="category_id" required>

        <div class="mb-3">
            <label class="form-label">Select Service</label>
            <select name="service_id" id="service" class="form-select" required onchange="updateDetails()">
                <option value="" selected disabled>Tap a category above first...</option>
            </select>
        </div>

        <div id="service_desc" class="service-details-box d-none">
            <div class="sd-grid">
                <div class="sd-cell">
                    <span class="sd-k">Service ID</span>
                    <span class="sd-v">#<span id="s_id">0</span></span>
                </div>
                <div class="sd-cell">
                    <span class="sd-k">Rate / 1000</span>
                    <span class="sd-v sd-accent">৳ <span id="s_price">0</span></span>
                </div>
                <div class="sd-cell">
                    <span class="sd-k">Min - Max</span>
                    <span class="sd-v"><span id="s_min">0</span> - <span id="s_max">0</span></span>
                </div>
                <div class="sd-cell" id="s_time_row">
                    <span class="sd-k">Average Time</span>
                    <span class="sd-v" id="s_time">-</span>
                </div>
            </div>
        </div>

        <div class="mb-3">
            <label class="form-label">Target Link</label>
            <div class="input-group">
                <span class="input-group-text bg-light border-end-0">
                    <i class="bi bi-link-45deg text-muted"></i>
                </span>
                <input type="url" name="link" class="form-control border-start-0" placeholder="https://..." required>
            </div>
        </div>

        <div class="mb-3">
            <label class="form-label">Quantity</label>
            <div class="input-group">
                <span class="input-group-text bg-light border-end-0">
                    <i class="bi bi-bar-chart-fill text-muted"></i>
                </span>
                <input type="number" name="quantity" id="quantity" class="form-control border-start-0" placeholder="Enter amount" required onkeyup="calculatePrice()" onchange="calculatePrice()">
            </div>
        </div>

        <div class="price-display">
            <small>Total Charge</small>
            <h3>৳ <span id="total_price">0.0000</span></h3>
        </div>

        <button type="submit" name="place_order" class="btn-premium">
            <i class="bi bi-cart-check-fill me-2"></i> Confirm Order
        </button>
    </form>
</div>

<script src="https://telegram.org/js/telegram-web-app.js"></script>
<script>
    // Load Telegram Avatar dynamically
    let tg = window.Telegram.WebApp;
    if(tg.initDataUnsafe && tg.initDataUnsafe.user && tg.initDataUnsafe.user.photo_url) {
        const avatarBox = document.getElementById('user-avatar');
        const initialText = document.getElementById('avatar-initial');
        avatarBox.style.backgroundImage = `url('${tg.initDataUnsafe.user.photo_url}')`;
        initialText.style.display = 'none';
    }

    const allServices = <?= $services_json ?>;

    // Handle Category Selection visually and functionally
    function selectCategory(catId, element) {
        // Update hidden input
        document.getElementById("category_id").value = catId;
        
        // Remove active class from all cards
        let cards = document.querySelectorAll('.cat-card');
        cards.forEach(card => card.classList.remove('active'));
        
        // Add active class to clicked card
        element.classList.add('active');
        
        // Load services
        loadServices(catId);
    }

    function avgTimeText(s) {
        const v = parseInt(s.avg_time_value) || 0;
        const u = ['minutes','hours','days'].includes(s.avg_time_unit) ? s.avg_time_unit : 'minutes';
        return (v > 0 ? v + ' ' + u + ' ' : '') + 'Recent orders';
    }

    function loadServices(catId) {
        const serviceSelect = document.getElementById("service");
        serviceSelect.innerHTML = '<option value="" selected disabled>Choose a service...</option>';
        document.getElementById("service_desc").classList.add("d-none");
        
        let hasServices = false;
        allServices.forEach(s => {
            if (s.category_id == catId) {
                hasServices = true;
                serviceSelect.innerHTML += `<option value="${s.id}" data-price="${s.sell_price}" data-min="${s.min_qty}" data-max="${s.max_qty}" data-time="${avgTimeText(s)}" data-sid="${s.api_service_id}">#${s.api_service_id} · ${s.name}</option>`;
            }
        });
        
        if (!hasServices) {
            serviceSelect.innerHTML = '<option value="" selected disabled>No services in this category</option>';
        }
        calculatePrice();
    }

    function updateDetails() {
        const select = document.getElementById("service");
        const option = select.options[select.selectedIndex];
        
        if(option.value) {
            document.getElementById("s_price").innerText = parseFloat(option.getAttribute("data-price")).toFixed(4);
            document.getElementById("s_min").innerText = option.getAttribute("data-min");
            document.getElementById("s_max").innerText = option.getAttribute("data-max");
            document.getElementById("s_id").innerText = option.getAttribute("data-sid");
            document.getElementById("s_time").innerText = option.getAttribute("data-time") || "Recent orders";
            document.getElementById("service_desc").classList.remove("d-none");
        } else {
            document.getElementById("service_desc").classList.add("d-none");
        }
        calculatePrice();
    }

    function calculatePrice() {
        const select = document.getElementById("service");
        const qty = document.getElementById("quantity").value;
        
        if (select.selectedIndex > 0 && qty > 0) {
            const price = parseFloat(select.options[select.selectedIndex].getAttribute("data-price"));
            const total = (price / 1000) * qty;
            document.getElementById("total_price").innerText = total.toFixed(4);
        } else {
            document.getElementById("total_price").innerText = "0.0000";
        }
    }

    // Auto-select first category if available
    document.addEventListener('DOMContentLoaded', function() {
        const firstCat = document.querySelector('.cat-card');
        if (firstCat) {
            firstCat.click();
        }
    });
</script>

<?php include 'ref_modal.php'; ?>
<?php include 'bottom.php'; ?>
</body>
</html>