<?php
// addfund.php - Premium Add Fund (FIXED - Separate Auto/Manual)
require 'config.php';
require_once __DIR__ . '/brandpay.php';
app_session_start();

if (!isset($is_installed) || !$is_installed) {
    header("Location: admin_install.php");
    exit;
}

if (!isset($_SESSION['user_chat_id'])) {
    header("Location: index.php");
    exit;
}

if (!isset($_GET['transactionId'])) require_join($pdo, $_SESSION['user_chat_id']);

$chat_id = $_SESSION['user_chat_id'];
$stmt = $pdo->prepare("SELECT * FROM users WHERE chat_id = ?");
$stmt->execute([$chat_id]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

$message = "";
$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' || $_SERVER['SERVER_PORT'] == 443) ? "https://" : "http://";
$base_url = $protocol . $_SERVER['HTTP_HOST'] . dirname($_SERVER['REQUEST_URI']);

// Fetch Urontopay Credentials
$u_stmt = $pdo->query("SELECT * FROM gateways WHERE type = 'auto' AND name = 'Urontopay Auto'");
$urontopay = $u_stmt->fetch(PDO::FETCH_ASSOC);
$urontopay = false; // Urontopay অ্যাডমিন থেকে বাদ দেওয়া হয়েছে
$u_creds = [];

// Brand Pay (আপনার বটের মতো Brand Key + Gateway Link)
$bp = bp_load($pdo);
$brandpay = ($bp['row'] && (int)$bp['row']['status'] === 1 && bp_key($bp['c']) !== '') ? $bp['row'] : null;
if ($brandpay) {
    $__done = bp_recheck_pending($pdo, $user['id']);   // আগের পেন্ডিং পেমেন্ট থাকলে যাচাই
    if ($__done > 0) {
        $stmt->execute([$chat_id]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        $message = "<div class='alert alert-success custom-alert'><i class='bi bi-check-circle-fill me-2'></i> ✅ আপনার পেমেন্ট কনফার্ম হয়েছে, ব্যালেন্স যোগ হয়েছে।</div>";
    }
}
$has_auto = ($urontopay && $urontopay['status'] == 1) || $brandpay;

// Brand Pay: পেমেন্ট শুরু
if (isset($_POST['brand_pay']) && $brandpay) {
    $amount = round((float)($_POST['amount'] ?? 0), 2);
    $min_amount = (float)$brandpay['min_amount'];
    if ($amount <= 0 || $amount > 1000000) {
        $message = "<div class='alert alert-danger custom-alert'>⚠️ Please enter a valid amount.</div>";
    } elseif ($amount < $min_amount) {
        $message = "<div class='alert alert-danger custom-alert'>⚠️ Minimum deposit is ৳ " . number_format($min_amount, 2) . "</div>";
    } else {
        $r = bp_start($pdo, $user, $amount);
        if ($r['ok']) {
            $_SESSION['bp_trx'] = $r['trx'];
            @setcookie('bp_trx', $r['trx'], ['expires' => time() + 86400, 'path' => '/', 'secure' => app_is_https(), 'httponly' => true, 'samesite' => app_is_https() ? 'None' : 'Lax']);
            header('Location: ' . $r['url']);
            exit;
        }
        $message = "<div class='alert alert-danger custom-alert'><i class='bi bi-x-circle-fill me-2'></i> ❌ পেমেন্ট গেটওয়েতে সমস্যা। একটু পরে আবার চেষ্টা করুন বা Manual Transfer ব্যবহার করুন।</div>";
    }
}

// ============================================
// 🔥 VERIFY AUTO PAYMENT RETURN
// ============================================
if (isset($_GET['transactionId'])) {
    $trx_id = (string)$_GET['transactionId'];
    $trx_ok = (bool)preg_match('/^[A-Za-z0-9_\-]{4,100}$/', $trx_id);

    $chk = $pdo->prepare("SELECT id FROM deposits WHERE trx_id = ?");
    $chk->execute([$trx_id]);

    if ($trx_ok && $chk->rowCount() == 0 && $urontopay) {
        $ch = curl_init('https://pay1.urontopay.com/api/payment/verify');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(['transaction_id' => $trx_id]));
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'CLIENT-ID: ' . $u_creds['client_id'],
            'SECRET-KEY: ' . $u_creds['secret_key'],
            'BRAND-KEY: ' . $u_creds['brand_key']
        ]);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 8);
        curl_setopt($ch, CURLOPT_TIMEOUT, 20);

        $res = curl_exec($ch);
        curl_close($ch);
        $verify_data = json_decode($res, true);
        
        if (isset($verify_data['status']) && $verify_data['status'] === 'COMPLETED') {
            $amount = (float)($verify_data['amount'] ?? 0);
            $metadata = $verify_data['metadata'] ?? [];
            $uid = (int)($metadata['user_id'] ?? $user['id']);

            // আগে ডিপোজিট রেকর্ড (trx_id ইউনিক, তাই একই পেমেন্ট দুবার ঢুকবে না), তারপর ব্যালেন্স
            $inserted = false;
            if ($amount > 0 && $uid > 0) {
                try {
                    $pdo->prepare("INSERT INTO deposits (user_id, method, amount, trx_id, status) VALUES (?, 'Urontopay Auto', ?, ?, 'Completed')")->execute([$uid, $amount, $trx_id]);
                    $inserted = true;
                    $new_dep_id = (int)$pdo->lastInsertId();
                } catch (Exception $e) { /* অন্য রিকোয়েস্ট আগেই যোগ করেছে */ }
            }
            if ($inserted) {
                $pdo->prepare("UPDATE users SET balance = balance + ? WHERE id = ?")->execute([$amount, $uid]);
                ref_deposit_bonus($pdo, $new_dep_id, $uid, $amount);   // রেফারারের কমিশন (আগে অটো পেমেন্টে মিস হতো)
                $message = "<div class='alert alert-success custom-alert'><i class='bi bi-check-circle-fill me-2'></i> ✅ Auto Payment Successful! Added <b>৳ " . number_format($amount, 2) . "</b> to your balance.</div>";
                if ($uid === (int)$user['id']) $user['balance'] += $amount;
            }
        } else {
            $message = "<div class='alert alert-danger custom-alert'><i class='bi bi-exclamation-triangle-fill me-2'></i> ❌ Payment Verification Failed.</div>";
        }
    }
}
if (isset($_GET['cancel'])) {
    $message = "<div class='alert alert-warning custom-alert'><i class='bi bi-info-circle-fill me-2'></i> ⏹️ Payment was cancelled.</div>";
}

// ============================================
// 🔥 AUTO PAYMENT CREATE
// ============================================
if (isset($_POST['auto_pay']) && $urontopay) {
    $amount = round((float)($_POST['amount'] ?? 0), 2);
    $min_amount = (float)$urontopay['min_amount'];

    if ($amount > 1000000) {
        $message = "<div class='alert alert-danger custom-alert'>⚠️ Invalid amount.</div>";
    } elseif ($amount < $min_amount) {
        $message = "<div class='alert alert-danger custom-alert'><i class='bi bi-exclamation-triangle-fill me-2'></i> ⚠️ Minimum deposit is ৳ " . number_format($min_amount, 2) . "</div>";
    } elseif ($amount <= 0) {
        $message = "<div class='alert alert-danger custom-alert'><i class='bi bi-exclamation-triangle-fill me-2'></i> ⚠️ Please enter a valid amount.</div>";
    } else {
        $payload = [
            'amount' => $amount,
            'success_url' => $base_url . '/addfund.php',
            'cancel_url' => $base_url . '/addfund.php?cancel=true',
            'return_type' => 'GET',
            'metadata' => ['user_id' => $user['id']]
        ];

        $ch = curl_init('https://pay1.urontopay.com/api/payment/create');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'CLIENT-ID: ' . $u_creds['client_id'],
            'SECRET-KEY: ' . $u_creds['secret_key'],
            'BRAND-KEY: ' . $u_creds['brand_key']
        ]);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 8);
        curl_setopt($ch, CURLOPT_TIMEOUT, 20);

        $raw = curl_exec($ch);
        curl_close($ch);
        $response = json_decode($raw, true);
        
        if (isset($response['payment_url']) && preg_match('~^https://~i', (string)$response['payment_url'])) {
            header("Location: " . $response['payment_url']);
            exit;
        } else {
            $message = "<div class='alert alert-danger custom-alert'><i class='bi bi-x-circle-fill me-2'></i> ❌ API Error: Unable to create payment link.</div>";
        }
    }
}

// ============================================
// 🔥 MANUAL PAYMENT - WITH VALIDATION
// ============================================
if (isset($_POST['manual_pay'])) {
    $method = isset($_POST['method']) ? trim($_POST['method']) : '';
    $amount = isset($_POST['amount']) ? round((float)$_POST['amount'], 2) : 0;
    $trx_id = isset($_POST['trx_id']) ? trim($_POST['trx_id']) : '';
    if (!preg_match('/^[A-Za-z0-9_\-]{4,64}$/', $trx_id)) $trx_id = '';
    
    // ✅ VALIDATION 1: Method Selected
    if (empty($method)) {
        $message = "<div class='alert alert-danger custom-alert'><i class='bi bi-exclamation-triangle-fill me-2'></i> ⚠️ Please select a payment method.</div>";
    }
    // ✅ VALIDATION 2: Valid Amount
    elseif ($amount <= 0) {
        $message = "<div class='alert alert-danger custom-alert'><i class='bi bi-exclamation-triangle-fill me-2'></i> ⚠️ Please enter a valid amount.</div>";
    }
    // ✅ VALIDATION 3: Get Gateway Limits
    else {
        $gw_stmt = $pdo->prepare("SELECT * FROM gateways WHERE name = ? AND type = 'manual' AND status = 1");
        $gw_stmt->execute([$method]);
        $gateway = $gw_stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$gateway) {
            $message = "<div class='alert alert-danger custom-alert'><i class='bi bi-exclamation-triangle-fill me-2'></i> ⚠️ Invalid payment method.</div>";
        }
        // ✅ VALIDATION 4: Min/Max Check
        elseif ($amount < (float)$gateway['min_amount']) {
            $message = "<div class='alert alert-danger custom-alert'><i class='bi bi-exclamation-triangle-fill me-2'></i> ⚠️ Minimum amount is ৳ " . number_format($gateway['min_amount'], 2) . "</div>";
        }
        elseif ($amount > (float)$gateway['max_amount']) {
            $message = "<div class='alert alert-danger custom-alert'><i class='bi bi-exclamation-triangle-fill me-2'></i> ⚠️ Maximum amount is ৳ " . number_format($gateway['max_amount'], 2) . "</div>";
        }
        // ✅ VALIDATION 5: Trx ID Check
        elseif (empty($trx_id)) {
            $message = "<div class='alert alert-danger custom-alert'><i class='bi bi-exclamation-triangle-fill me-2'></i> ⚠️ Please enter Transaction ID.</div>";
        }
        // ✅ VALIDATION 6: Duplicate Trx ID
        else {
            $chk = $pdo->prepare("SELECT id FROM deposits WHERE trx_id = ?");
            $chk->execute([$trx_id]);
            $pend = $pdo->prepare("SELECT COUNT(*) FROM deposits WHERE user_id = ? AND status = 'Pending'");
            $pend->execute([$user['id']]);
            if ($chk->rowCount() > 0) {
                $message = "<div class='alert alert-danger custom-alert'><i class='bi bi-shield-x me-2'></i> ⚠️ This Transaction ID is already used!</div>";
            } elseif ((int)$pend->fetchColumn() >= 5) {
                $message = "<div class='alert alert-warning custom-alert'>⚠️ আপনার ৫টি রিকোয়েস্ট পেন্ডিং আছে। অ্যাডমিন অ্যাপ্রুভ করা পর্যন্ত অপেক্ষা করুন।</div>";
            } else {
                // ✅ ALL VALID - Insert (trx_id ইউনিক: প্যারালাল রিকোয়েস্টেও ডুপ্লিকেট ঢুকবে না)
                try {
                    $pdo->prepare("INSERT INTO deposits (user_id, method, amount, trx_id, status) VALUES (?, ?, ?, ?, 'Pending')")
                        ->execute([$user['id'], $method, $amount, $trx_id]);
                    $message = "<div class='alert alert-success custom-alert'><i class='bi bi-check2-all me-2'></i> ✅ Deposit Request Submitted! Wait for admin approval.</div>";
                } catch (Exception $e) {
                    $message = "<div class='alert alert-danger custom-alert'><i class='bi bi-shield-x me-2'></i> ⚠️ This Transaction ID is already used!</div>";
                }
            }
        }
    }
}

// Fetch Manual Gateways
$manual_gateways = $pdo->query("SELECT * FROM gateways WHERE type = 'manual' AND status = 1")->fetchAll(PDO::FETCH_ASSOC);
$m_json = json_encode($manual_gateways, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Add Fund - Premium Panel</title>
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
        
        .page-header { 
            background: #ffffff; 
            padding: 18px 20px; 
            text-align: center; 
            font-weight: 600; 
            font-size: 17px; 
            color: #111c44;
            box-shadow: 0 4px 20px rgba(0,0,0,0.02);
            position: sticky; top: 0; z-index: 100;
            border-radius: 0 0 20px 20px;
            display: flex; align-items: center; justify-content: center; gap: 8px;
            margin-bottom: 20px;
        }

        .balance-card {
            background: linear-gradient(135deg, #111c44 0%, #2b3674 100%);
            border-radius: 20px;
            padding: 25px 20px;
            text-align: center;
            color: white;
            box-shadow: 0 10px 30px rgba(17, 28, 68, 0.15);
            margin: 0 15px 20px 15px;
            position: relative; overflow: hidden;
        }
        .balance-card::after {
            content: ""; position: absolute; top: -50%; right: -20%; width: 150px; height: 150px;
            background: radial-gradient(circle, rgba(255,255,255,0.1) 0%, rgba(255,255,255,0) 70%); border-radius: 50%;
        }
        .balance-card p { margin: 0; font-size: 13px; opacity: 0.8; font-weight: 400; }
        .balance-card h2 { margin: 5px 0 0 0; font-size: 32px; font-weight: 700; }

        .segment-control {
            background: #e2e8f0;
            border-radius: 16px;
            padding: 5px;
            display: flex;
            margin: 0 15px 20px 15px;
        }
        .segment-control .nav-link {
            flex: 1; text-align: center; border-radius: 12px; font-weight: 600;
            color: #64748b; padding: 12px 10px; font-size: 14px; transition: all 0.3s ease; border: none; background: transparent;
        }
        .segment-control .nav-link.active {
            background: #ffffff; color: #111c44; box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }

        .form-card { background: #ffffff; border-radius: 24px; padding: 25px 20px; margin: 0 15px; box-shadow: 0 5px 20px rgba(0,0,0,0.03); }
        .form-label { font-size: 13px; font-weight: 500; color: #a3aed1; margin-bottom: 6px; }
        .form-control, .form-select {
            border-radius: 14px; padding: 14px 16px; border: 1.5px solid #e2e8f0;
            background: #f8fafc; font-size: 14px; color: #2b3674; font-weight: 500; box-shadow: none !important;
        }
        .form-control:focus, .form-select:focus { border-color: #4facfe; background: #ffffff; }
        .input-group-text { border-radius: 14px 0 0 14px; border: 1.5px solid #e2e8f0; background: #f8fafc; color: #64748b; font-weight: 600; }
        
        .btn-premium {
            background: linear-gradient(135deg, #00c6ff 0%, #0072ff 100%); border: none; color: white;
            padding: 16px; border-radius: 14px; font-weight: 600; font-size: 15px; width: 100%;
            transition: all 0.3s ease; box-shadow: 0 8px 20px rgba(0, 114, 255, 0.25);
        }
        .btn-premium:active { transform: translateY(2px); }

        .btn-secondary-premium {
            background: #111c44; border: none; color: white;
            padding: 16px; border-radius: 14px; font-weight: 600; font-size: 15px; width: 100%;
            transition: all 0.3s ease; box-shadow: 0 8px 20px rgba(17, 28, 68, 0.2);
        }
        .btn-secondary-premium:active { transform: translateY(2px); }
        
        .instruction-box { 
            background: rgba(79, 172, 254, 0.08); 
            border-left: 4px solid #4facfe; 
            color: #111c44; 
            font-size: 14px; 
            padding: 18px 15px; 
            border-radius: 0 12px 12px 0; 
            margin-bottom: 20px; 
            transition: all 0.3s ease;
        }
        .instruction-box.hidden {
            opacity: 0;
            max-height: 0;
            padding: 0 15px;
            overflow: hidden;
            margin-bottom: 0;
        }
        
        .copy-badge {
            background: #ffffff;
            border: 1.5px solid #cbd5e1;
            color: #0f172a;
            padding: 4px 12px;
            border-radius: 8px;
            font-weight: 700;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            margin: 4px 2px;
            transition: all 0.2s ease;
            box-shadow: 0 2px 6px rgba(0,0,0,0.03);
            white-space: nowrap;
            font-size: 13px;
        }
        .copy-badge:active {
            transform: scale(0.95);
            background: #f1f5f9;
        }
        .copy-badge i {
            color: #4facfe;
            font-size: 13px;
        }

        .custom-alert { border-radius: 14px; font-size: 14px; margin: 0 15px 20px 15px; font-weight: 500; border: none; }
        
        .trx-field {
            transition: all 0.3s ease;
            opacity: 0.5;
            pointer-events: none;
        }
        .trx-field.active {
            opacity: 1;
            pointer-events: auto;
        }
        
        .limit-badge {
            display: inline-block;
            padding: 2px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
        }
        .limit-badge.min {
            background: rgba(16, 185, 129, 0.1);
            color: #10b981;
        }
        .limit-badge.max {
            background: rgba(239, 68, 68, 0.1);
            color: #ef4444;
        }
    </style>
</head>
<body>

<div class="page-header">
    <i class="bi bi-wallet2 text-primary"></i> Top Up Wallet
</div>

<!-- Balance Card -->
<div class="balance-card">
    <div style="position: relative; z-index: 2;">
        <p>Available Balance</p>
        <h2>৳ <?= number_format($user['balance'], 4) ?></h2>
    </div>
</div>

<?= $message ?>

<!-- iOS Style Tabs -->
<ul class="nav segment-control" id="pills-tab" role="tablist">
    <?php if($has_auto): ?>
    <li class="nav-item" role="presentation">
        <button class="nav-link active" id="auto-tab" data-bs-toggle="pill" data-bs-target="#auto" type="button">💳 Auto Pay</button>
    </li>
    <?php endif; ?>
    <li class="nav-item" role="presentation">
        <button class="nav-link <?= !$has_auto ? 'active' : '' ?>" id="manual-tab" data-bs-toggle="pill" data-bs-target="#manual" type="button">🏦 Manual Transfer</button>
    </li>
</ul>

<div class="tab-content">
    
    <!-- ============================================
         AUTO PAYMENT TAB
         ============================================ -->
    <?php if($has_auto): ?>
    <div class="tab-pane fade show active" id="auto" role="tabpanel">
        <div class="form-card">
            <form method="POST">
                <div class="mb-3">
                    <label class="form-label">💰 Amount to Deposit</label>
                    <div class="input-group">
                        <span class="input-group-text border-end-0">৳</span>
                        <input type="number" step="0.01" name="amount" class="form-control border-start-0" style="border-radius: 0 14px 14px 0;" placeholder="Min: ৳<?= number_format((float)(($urontopay && $urontopay['status'] == 1) ? $urontopay['min_amount'] : $brandpay['min_amount']), 2) ?>" required>
                    </div>
                    <small class="text-muted d-block mt-1" style="font-size:12px;">
                        <i class="bi bi-info-circle me-1"></i>
                        Minimum: ৳ <?= number_format((float)(($urontopay && $urontopay['status'] == 1) ? $urontopay['min_amount'] : $brandpay['min_amount']), 2) ?>
                    </small>
                </div>
                
                <?php if ($urontopay && $urontopay['status'] == 1): ?>
                <button type="submit" name="auto_pay" class="btn-premium mb-2">
                    <i class="bi bi-shield-lock-fill me-2"></i> Proceed to Secure Pay
                </button>
                <?php endif; ?>
                <?php if ($brandpay): ?>
                <button type="submit" name="brand_pay" class="btn-premium">
                    <i class="bi bi-lightning-charge-fill me-2"></i> <?= ($urontopay && $urontopay['status'] == 1) ? 'Pay via bKash / Nagad' : 'Proceed to Secure Pay' ?>
                </button>
                <?php endif; ?>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <!-- ============================================
         MANUAL PAYMENT TAB (FIXED)
         ============================================ -->
    <div class="tab-pane fade <?= !$has_auto ? 'show active' : '' ?>" id="manual" role="tabpanel">
        <div class="form-card">
            <?php if (!$manual_gateways): ?><div class="alert alert-info">এখনো কোনো পেমেন্ট মেথড যোগ করা হয়নি।</div><?php endif; ?>
            <form method="POST" id="manualForm">
                <!-- Step 1: Select Method -->
                <div class="mb-3">
                    <label class="form-label">🏦 Select Payment Method</label>
                    <select name="method" id="manual_method" class="form-select" required>
                        <option value="" selected disabled>-- Select Provider --</option>
                        <?php foreach($manual_gateways as $mg): ?>
                            <option value="<?= htmlspecialchars($mg['name']) ?>" 
                                    data-min="<?= $mg['min_amount'] ?>" 
                                    data-max="<?= $mg['max_amount'] ?>"
                                    data-id="<?= $mg['id'] ?>">
                                <?= htmlspecialchars($mg['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Step 2: Amount (এটা দিলেই Instruction ও Trx Field আসবে) -->
                <div class="mb-3">
                    <label class="form-label">💰 Amount to Send</label>
                    <div class="input-group">
                        <span class="input-group-text border-end-0">৳</span>
                        <input type="number" step="0.01" name="amount" id="manual_amount" class="form-control border-start-0" style="border-radius: 0 14px 14px 0;" placeholder="Enter amount" required oninput="showInstructionsAndTrx()">
                    </div>
                    <div id="limit_display" class="mt-1" style="font-size:12px;">
                        <span class="limit-badge min">Min: ৳ 0</span>
                        <span class="limit-badge max">Max: ৳ 0</span>
                    </div>
                </div>

                <!-- Step 3: Instruction Box (আমাউন্ট দিলেই আসবে) -->
                <div id="instruction_box" class="instruction-box hidden"></div>

                <!-- Step 4: Trx ID Field (আমাউন্ট দিলেই আসবে) -->
                <div class="mb-3 trx-field" id="trx_field">
                    <label class="form-label">🔑 Transaction ID (TrxID)</label>
                    <div class="input-group">
                        <span class="input-group-text border-end-0"><i class="bi bi-hash"></i></span>
                        <input type="text" name="trx_id" class="form-control border-start-0" style="border-radius: 0 14px 14px 0;" placeholder="Enter your payment TrxID...">
                    </div>
                    <small class="text-muted d-block mt-1" style="font-size:12px;">
                        <i class="bi bi-info-circle me-1"></i>
                        আপনার লেনদেনের TrxID দিন যাতে প্রশাসন যাচাই করতে পারে
                    </small>
                </div>

                <!-- Submit Button (সব ঠিক থাকলেই সক্রিয়) -->
                <button type="submit" name="manual_pay" id="submit_btn" class="btn-secondary-premium" disabled>
                    <i class="bi bi-send-check-fill me-2"></i> Submit for Verification
                </button>
            </form>
        </div>
    </div>
    
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    const mGateways = <?= $m_json ?>;
    let selectedGateway = null;
    
    // ============================================
    // 🔥 COPY FUNCTION
    // ============================================
    function copyToClipboard(text, btnElement) {
        navigator.clipboard.writeText(text);
        
        let originalHtml = btnElement.innerHTML;
        btnElement.innerHTML = text + ' <i class="bi bi-check2-all text-success"></i>';
        btnElement.style.borderColor = "#10b981";
        
        setTimeout(() => {
            btnElement.innerHTML = originalHtml;
            btnElement.style.borderColor = "#cbd5e1";
        }, 2000);
    }
    
    // ============================================
    // 🔥 SHOW INSTRUCTIONS & TRX FIELD
    // ============================================
    function showInstructionsAndTrx() {
        const methodSelect = document.getElementById('manual_method');
        const amountInput = document.getElementById('manual_amount');
        const box = document.getElementById('instruction_box');
        const trxField = document.getElementById('trx_field');
        const submitBtn = document.getElementById('submit_btn');
        const limitDisplay = document.getElementById('limit_display');
        
        const method = methodSelect.value;
        const amount = parseFloat(amountInput.value) || 0;
        
        // Find selected gateway
        let gateway = null;
        mGateways.forEach(g => {
            if (g.name === method) {
                gateway = g;
            }
        });
        
        if (!gateway) {
            box.classList.add('hidden');
            trxField.classList.remove('active');
            submitBtn.disabled = true;
            limitDisplay.innerHTML = '<span class="limit-badge min">Min: ৳ 0</span> <span class="limit-badge max">Max: ৳ 0</span>';
            return;
        }
        
        // Update limits
        const min = parseFloat(gateway.min_amount);
        const max = parseFloat(gateway.max_amount);
        limitDisplay.innerHTML = `
            <span class="limit-badge min">Min: ৳ ${min.toFixed(2)}</span>
            <span class="limit-badge max">Max: ৳ ${max.toFixed(2)}</span>
        `;
        
        // Check if amount is valid
        const isValid = amount > 0 && amount >= min && amount <= max;
        
        if (amount > 0 && isValid) {
            // ✅ Show Instructions
            const info = JSON.parse(gateway.credentials);
            let parsedInstructions = info.instructions
                .replace(/\[copy\](.*?)\[\/copy\]/g, function(match, text) {
                    return `<span class="copy-badge" onclick="copyToClipboard('${text}', this)">${text} <i class="bi bi-clipboard"></i></span>`;
                })
                .replace(/\n/g, '<br>');
            
            box.innerHTML = `
                <div class="fw-bold mb-2 text-primary"><i class="bi bi-info-circle me-1"></i> 📋 Payment Instructions:</div>
                <div style="line-height: 1.8; font-size: 13px;">${parsedInstructions}</div>
                <div class="mt-2 pt-2 d-flex justify-content-between text-muted" style="border-top: 1px dashed rgba(79, 172, 254, 0.3); font-weight: 600; font-size: 12px;">
                    <span>💰 Amount: ৳ ${amount.toFixed(2)}</span>
                    <span>📊 Rate: 1:1</span>
                </div>
            `;
            box.classList.remove('hidden');
            
            // ✅ Show Trx Field
            trxField.classList.add('active');
            
            // ✅ Enable Submit
            submitBtn.disabled = false;
            submitBtn.innerHTML = '<i class="bi bi-send-check-fill me-2"></i> ✅ Submit for Verification';
            
        } else {
            // ❌ Hide everything
            box.classList.add('hidden');
            trxField.classList.remove('active');
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<i class="bi bi-send-check-fill me-2"></i> Submit for Verification';
            
            if (amount > 0 && !isValid) {
                if (amount < min) {
                    submitBtn.innerHTML = `<i class="bi bi-exclamation-triangle me-2"></i> ⚠️ Minimum ৳ ${min.toFixed(2)}`;
                } else if (amount > max) {
                    submitBtn.innerHTML = `<i class="bi bi-exclamation-triangle me-2"></i> ⚠️ Maximum ৳ ${max.toFixed(2)}`;
                }
            }
        }
    }
    
    // ============================================
    // 🔥 METHOD CHANGE - Reset everything
    // ============================================
    document.getElementById('manual_method').addEventListener('change', function() {
        document.getElementById('manual_amount').value = '';
        document.getElementById('instruction_box').classList.add('hidden');
        document.getElementById('trx_field').classList.remove('active');
        document.getElementById('submit_btn').disabled = true;
        document.getElementById('submit_btn').innerHTML = '<i class="bi bi-send-check-fill me-2"></i> Submit for Verification';
        
        // Show limits
        const gateway = mGateways.find(g => g.name === this.value);
        if (gateway) {
            const min = parseFloat(gateway.min_amount);
            const max = parseFloat(gateway.max_amount);
            document.getElementById('limit_display').innerHTML = `
                <span class="limit-badge min">Min: ৳ ${min.toFixed(2)}</span>
                <span class="limit-badge max">Max: ৳ ${max.toFixed(2)}</span>
            `;
        }
    });
    
    // ============================================
    // 🔥 AUTO-TRIGGER on page load
    // ============================================
    document.addEventListener('DOMContentLoaded', function() {
        // If method is selected and amount is entered, trigger
        const method = document.getElementById('manual_method').value;
        const amount = document.getElementById('manual_amount').value;
        if (method && amount > 0) {
            showInstructionsAndTrx();
        }
    });
</script>

<?php include 'bottom.php'; ?>
</body>
</html>