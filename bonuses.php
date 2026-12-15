<?php
// bonuses.php - Premium Redeem Codes & Milestone Bonuses (COMPLETE FIX)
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
$stmt = $pdo->prepare("SELECT * FROM users WHERE chat_id = ?");
$stmt->execute([$chat_id]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);
$user_id = $user['id'];
$message = "";

// Auto Create Tracking Tables
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS user_redeems (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT, code_id INT)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS user_milestones (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT, milestone_id INT)");
} catch (Exception $e) {}

// ============================================================
// 📊 CALCULATE REAL USER STATS
// ============================================================
// 1. Total Spent (from orders table)
$spent_stmt = $pdo->prepare("SELECT COALESCE(SUM(charge), 0) FROM orders WHERE user_id = ? AND status != 'Canceled' AND status != 'Refunded'");
$spent_stmt->execute([$user_id]);
$total_spent = $spent_stmt->fetchColumn();

// 2. Total Referrals
$ref_stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE refer_by = ?");
$ref_stmt->execute([$chat_id]);
$total_referrals = $ref_stmt->fetchColumn();

// 3. Total Deposits (Completed only)
$dep_stmt = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM deposits WHERE user_id = ? AND status = 'Completed'");
$dep_stmt->execute([$user_id]);
$total_deposits = $dep_stmt->fetchColumn();

// Handle Redeem Code
if (isset($_POST['redeem_btn'])) {
    $code = strtoupper(trim($_POST['code']));
    $c_stmt = $pdo->prepare("SELECT * FROM redeem_codes WHERE code = ? AND status = 1");
    $c_stmt->execute([$code]);
    $code_data = $c_stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($code_data) {
        if ($code_data['used'] < $code_data['max_uses']) {
            $chk = $pdo->prepare("SELECT id FROM user_redeems WHERE user_id = ? AND code_id = ?");
            $chk->execute([$user_id, $code_data['id']]);
            if ($chk->rowCount() == 0) {
                // ১) এই ইউজারের জন্য ক্লেইম লক (ইউনিক কী), ২) কোডের ব্যবহার সীমা অ্যাটমিক চেক, ৩) তারপর টাকা
                $won = false;
                try {
                    $pdo->prepare("INSERT INTO user_redeems (user_id, code_id, uk) VALUES (?, ?, ?)")->execute([$user_id, $code_data['id'], $user_id . ':' . $code_data['id']]);
                    $take = $pdo->prepare("UPDATE redeem_codes SET used = used + 1 WHERE id = ? AND status = 1 AND used < max_uses");
                    $take->execute([$code_data['id']]);
                    if ($take->rowCount() > 0) {
                        $won = true;
                    } else {
                        $pdo->prepare("DELETE FROM user_redeems WHERE user_id = ? AND code_id = ?")->execute([$user_id, $code_data['id']]);
                    }
                } catch (Exception $e) { /* একই সময়ে আরেকটি রিকোয়েস্ট আগেই ক্লেইম করেছে */ }

                if ($won) {
                    $pdo->prepare("UPDATE users SET balance = balance + ? WHERE id = ?")->execute([$code_data['reward'], $user_id]);
                    $message = "<div class='alert alert-success custom-alert'><i class='bi bi-check-circle-fill me-2'></i> Code Redeemed! Added <b>৳ ".number_format((float)$code_data['reward'], 2)."</b> to your balance.</div>";
                } else {
                    $message = "<div class='alert alert-danger custom-alert'><i class='bi bi-exclamation-octagon-fill me-2'></i> Code usage limit reached or already used!</div>";
                }
            } else {
                $message = "<div class='alert alert-danger custom-alert'><i class='bi bi-exclamation-octagon-fill me-2'></i> You have already used this code!</div>";
            }
        } else {
            $message = "<div class='alert alert-danger custom-alert'><i class='bi bi-x-circle-fill me-2'></i> Code usage limit reached!</div>";
        }
    } else {
        $message = "<div class='alert alert-danger custom-alert'><i class='bi bi-shield-x me-2'></i> Invalid or Expired Code!</div>";
    }
}

// ============================================================
// 🔥 FIXED: Handle Milestone Claim with REAL DATA
// ============================================================
if (isset($_POST['claim_milestone'])) {
    $m_id = (int)($_POST['milestone_id'] ?? 0);
    
    $m_stmt = $pdo->prepare("SELECT * FROM milestones WHERE id = ? AND status = 1");
    $m_stmt->execute([$m_id]);
    $milestone = $m_stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($milestone) {
        // Check if already claimed
        $chk = $pdo->prepare("SELECT id FROM user_milestones WHERE user_id = ? AND milestone_id = ?");
        $chk->execute([$user_id, $m_id]);
        
        if ($chk->rowCount() == 0) {
            $eligible = false;
            $current_value = 0;
            $requirement = $milestone['requirement'];
            $type_label = '';
            
            // ============================================
            // CHECK BASED ON MILESTONE TYPE (REAL DATA)
            // ============================================
            if ($milestone['type'] == 'spent') {
                $current_value = $total_spent;
                $type_label = 'Total Spent';
                if ($current_value >= $requirement) {
                    $eligible = true;
                }
            }
            elseif ($milestone['type'] == 'refer') {
                $current_value = $total_referrals;
                $type_label = 'Total Referrals';
                if ($current_value >= $requirement) {
                    $eligible = true;
                }
            }
            elseif ($milestone['type'] == 'deposit') {
                $current_value = $total_deposits;
                $type_label = 'Total Deposits';
                if ($current_value >= $requirement) {
                    $eligible = true;
                }
            }

            // আগে ইউনিক ক্লেইম লক, তারপর টাকা (প্যারালাল রিকোয়েস্টে ডাবল বোনাস হবে না)
            $claimed = false;
            if ($eligible) {
                try {
                    $pdo->prepare("INSERT INTO user_milestones (user_id, milestone_id, uk) VALUES (?, ?, ?)")->execute([$user_id, $m_id, $user_id . ':' . $m_id]);
                    $claimed = true;
                } catch (Exception $e) { $claimed = false; }
            }

            if ($eligible && $claimed) {
                // Add reward to user balance
                $pdo->prepare("UPDATE users SET balance = balance + ? WHERE id = ?")->execute([$milestone['reward'], $user_id]);

                $message = "<div class='alert alert-success custom-alert'><i class='bi bi-trophy-fill me-2'></i> 🎉 Milestone Claimed! Bonus <b>৳ ".number_format($milestone['reward'], 2)."</b> added to your balance.</div>";
                
                // Refresh user data
                $stmt = $pdo->prepare("SELECT * FROM users WHERE chat_id = ?");
                $stmt->execute([$chat_id]);
                $user = $stmt->fetch(PDO::FETCH_ASSOC);
                
                // Refresh stats after claim
                $spent_stmt->execute([$user_id]);
                $total_spent = $spent_stmt->fetchColumn();
                $ref_stmt->execute([$chat_id]);
                $total_referrals = $ref_stmt->fetchColumn();
                $dep_stmt->execute([$user_id]);
                $total_deposits = $dep_stmt->fetchColumn();
                
            } else {
                $message = "<div class='alert alert-danger custom-alert'><i class='bi bi-lock-fill me-2'></i> ❌ Requirement not met!<br><small>Need <b>".number_format($requirement)."</b> $type_label, you have <b>".number_format($current_value)."</b></small></div>";
            }
        } else {
            $message = "<div class='alert alert-warning custom-alert'><i class='bi bi-info-circle-fill me-2'></i> ⚠️ You have already claimed this milestone!</div>";
        }
    } else {
        $message = "<div class='alert alert-danger custom-alert'><i class='bi bi-x-circle-fill me-2'></i> Invalid milestone!</div>";
    }
}

// Fetch Milestones
$milestones = $pdo->query("SELECT * FROM milestones WHERE status = 1 ORDER BY requirement ASC")->fetchAll();
$claimed_milestones = $pdo->prepare("SELECT milestone_id FROM user_milestones WHERE user_id = ?");
$claimed_milestones->execute([$user_id]);
$claimed_arr = $claimed_milestones->fetchAll(PDO::FETCH_COLUMN);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Bonuses & Rewards - Premium Panel</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    
    <style>
        body { 
            background-color: #f8fafc; 
            font-family: 'Poppins', sans-serif; 
            color: #1e293b;
            padding-bottom: 90px;
        }

        /* Premium Header */
        .page-header { 
            background: #ffffff; 
            padding: 18px 20px; 
            text-align: center; 
            font-weight: 600; 
            font-size: 17px; 
            color: #0f172a;
            box-shadow: 0 4px 20px rgba(0,0,0,0.02);
            position: sticky; top: 0; z-index: 100;
            border-radius: 0 0 20px 20px;
            display: flex; align-items: center; justify-content: space-between;
        }
        .page-header a { color: #6366f1; text-decoration: none; font-size: 20px; transition: color 0.3s; }
        .page-header a:hover { color: #4f46e5; }
        .page-header span { font-weight: 700; }

        /* Custom Alert */
        .custom-alert { 
            border-radius: 16px; 
            font-size: 14px; 
            margin-bottom: 20px; 
            font-weight: 500; 
            border: none; 
            box-shadow: 0 4px 15px rgba(0,0,0,0.03);
            padding: 14px 18px;
        }

        /* Redeem Card */
        .redeem-card {
            background: linear-gradient(145deg, #111c44 0%, #2b3674 100%);
            border-radius: 24px;
            padding: 30px 20px;
            color: white;
            text-align: center;
            box-shadow: 0 15px 35px rgba(17, 28, 68, 0.2);
            margin-bottom: 30px;
            position: relative;
            overflow: hidden;
            border: 1px solid rgba(255,255,255,0.05);
        }
        .redeem-card::before {
            content: ""; 
            position: absolute; 
            top: -30px; 
            right: -30px; 
            width: 120px; 
            height: 120px;
            background: radial-gradient(circle, rgba(255,255,255,0.08) 0%, rgba(0,0,0,0) 70%); 
            border-radius: 50%;
        }
        .redeem-card::after {
            content: ""; 
            position: absolute; 
            bottom: -20px; 
            left: -20px; 
            width: 80px; 
            height: 80px;
            background: radial-gradient(circle, rgba(99, 102, 241, 0.1) 0%, rgba(0,0,0,0) 70%); 
            border-radius: 50%;
        }
        .redeem-icon {
            font-size: 40px;
            background: linear-gradient(135deg, #00f2fe, #4facfe);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            margin-bottom: 10px;
            position: relative;
            z-index: 1;
        }
        .redeem-card h5 { 
            font-weight: 700; 
            font-size: 18px; 
            margin-bottom: 5px;
            position: relative;
            z-index: 1;
        }
        .redeem-card p { 
            font-size: 13px; 
            font-weight: 400; 
            opacity: 0.8; 
            margin-bottom: 20px;
            position: relative;
            z-index: 1;
        }
        
        .redeem-input-group {
            display: flex;
            background: rgba(255, 255, 255, 0.08);
            border-radius: 16px;
            padding: 4px;
            border: 1px solid rgba(255, 255, 255, 0.1);
            backdrop-filter: blur(10px);
            position: relative;
            z-index: 1;
        }
        .redeem-input-group input {
            background: transparent;
            border: none;
            color: white;
            padding: 10px 16px;
            font-size: 14px;
            font-weight: 500;
            width: 100%;
            box-shadow: none !important;
            text-transform: uppercase;
            letter-spacing: 1px;
        }
        .redeem-input-group input::placeholder { 
            color: rgba(255, 255, 255, 0.4); 
            text-transform: none;
            letter-spacing: 0;
        }
        .redeem-input-group input:focus { outline: none; }
        .redeem-input-group button {
            background: linear-gradient(135deg, #6366f1 0%, #4f46e5 100%);
            border: none;
            color: white;
            font-weight: 600;
            padding: 0 24px;
            border-radius: 12px;
            transition: all 0.3s ease;
            font-size: 14px;
            white-space: nowrap;
        }
        .redeem-input-group button:active { transform: scale(0.95); }

        /* Stats Bar */
        .stats-bar {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 10px;
            margin-bottom: 20px;
        }
        .stat-item {
            background: #ffffff;
            border-radius: 14px;
            padding: 12px 10px;
            text-align: center;
            border: 1px solid #e2e8f0;
            box-shadow: 0 2px 8px rgba(0,0,0,0.02);
        }
        .stat-item .num {
            font-size: 18px;
            font-weight: 700;
            color: #0f172a;
        }
        .stat-item .label {
            font-size: 10px;
            color: #94a3b8;
            font-weight: 500;
            text-transform: uppercase;
            letter-spacing: 0.3px;
        }
        .stat-item .num.spent { color: #6366f1; }
        .stat-item .num.refer { color: #f59e0b; }
        .stat-item .num.deposit { color: #10b981; }

        /* Milestone Section */
        .section-title { 
            font-size: 14px; 
            font-weight: 700; 
            color: #475569; 
            margin-bottom: 16px; 
            text-transform: uppercase; 
            letter-spacing: 0.8px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .section-title i { color: #6366f1; font-size: 18px; }

        .milestone-card {
            background: #ffffff;
            border-radius: 20px;
            padding: 16px 18px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.04);
            margin-bottom: 12px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            transition: all 0.3s ease;
            border: 1px solid #f1f5f9;
            position: relative;
            overflow: hidden;
        }
        .milestone-card.locked {
            opacity: 0.7;
            border-color: #e2e8f0;
        }
        .milestone-card.locked::after {
            content: "🔒";
            position: absolute;
            right: 10px;
            top: 10px;
            font-size: 14px;
            opacity: 0.3;
        }
        .milestone-card.claimed {
            border-color: #10b981;
            background: #f0fdf4;
        }
        .milestone-card.claimed::after {
            content: "✅";
            position: absolute;
            right: 10px;
            top: 10px;
            font-size: 14px;
        }
        
        .milestone-card:active { transform: scale(0.98); }
        
        .m-left {
            display: flex;
            align-items: center;
            gap: 14px;
            flex: 1;
            min-width: 0;
        }
        
        .m-icon-box {
            width: 48px; 
            height: 48px;
            background: linear-gradient(135deg, rgba(245, 158, 11, 0.1), rgba(245, 158, 11, 0.05));
            color: #f59e0b;
            border-radius: 14px;
            display: flex; 
            align-items: center; 
            justify-content: center;
            font-size: 22px;
            flex-shrink: 0;
        }
        .milestone-card.locked .m-icon-box {
            opacity: 0.5;
        }
        
        .m-details { 
            flex: 1;
            min-width: 0;
        }
        .m-details h6 { 
            font-size: 14px; 
            font-weight: 600; 
            color: #0f172a; 
            margin: 0 0 2px 0; 
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .m-details p { 
            font-size: 12px; 
            font-weight: 500; 
            color: #64748b; 
            margin: 0; 
        }
        .m-details .progress-info {
            font-size: 11px;
            color: #94a3b8;
            margin-top: 4px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .m-details .progress-info .progress-bar-mini {
            flex: 1;
            height: 4px;
            background: #e2e8f0;
            border-radius: 4px;
            overflow: hidden;
        }
        .m-details .progress-info .progress-bar-mini .fill {
            height: 100%;
            border-radius: 4px;
            transition: width 0.5s ease;
        }
        .m-details .progress-info .progress-bar-mini .fill.green { background: #10b981; }
        .m-details .progress-info .progress-bar-mini .fill.yellow { background: #f59e0b; }
        .m-details .progress-info .progress-bar-mini .fill.red { background: #ef4444; }
        .m-details b { color: #10b981; }

        .m-action {
            flex-shrink: 0;
            margin-left: 10px;
        }

        /* Buttons */
        .btn-claim {
            background: linear-gradient(135deg, #10b981 0%, #059669 100%);
            border: none; 
            color: white;
            padding: 8px 20px; 
            border-radius: 12px;
            font-weight: 600; 
            font-size: 13px;
            box-shadow: 0 4px 15px rgba(16, 185, 129, 0.25);
            transition: all 0.3s ease;
        }
        .btn-claim:active { transform: scale(0.95); }
        .btn-claim i { margin-right: 4px; }
        
        .btn-claimed {
            background: #f1f5f9; 
            color: #94a3b8;
            border: none; 
            padding: 8px 20px; 
            border-radius: 12px;
            font-weight: 600; 
            font-size: 13px; 
            cursor: not-allowed;
        }
        .btn-claimed i { margin-right: 4px; }
        
        .btn-locked {
            background: #f1f5f9; 
            color: #94a3b8;
            border: none; 
            padding: 8px 20px; 
            border-radius: 12px;
            font-weight: 600; 
            font-size: 13px; 
            cursor: not-allowed;
            opacity: 0.6;
        }
        .btn-locked i { margin-right: 4px; }

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 40px 20px;
            background: #ffffff;
            border-radius: 20px;
        }
        .empty-state i {
            font-size: 48px;
            color: #cbd5e1;
            display: block;
            margin-bottom: 12px;
        }
        .empty-state p {
            color: #94a3b8;
            font-weight: 500;
            font-size: 14px;
            margin: 0;
        }

        /* Container */
        .container-custom {
            max-width: 480px;
            margin: 0 auto;
            padding: 16px;
        }
    </style>
</head>
<body>

<div class="page-header">
    <a href="account.php"><i class="bi bi-arrow-left-short"></i></a>
    <span>🎯 Rewards & Bonuses</span>
    <div style="width: 24px;"></div>
</div>

<div class="container-custom">
    <?= $message ?>

    <!-- Redeem Code Card -->
    <div class="redeem-card">
        <div class="redeem-icon"><i class="bi bi-ticket-detailed-fill"></i></div>
        <h5>Redeem Promo Code</h5>
        <p>Enter your special code to claim free balance instantly</p>
        
        <form method="POST">
            <div class="redeem-input-group">
                <input type="text" name="code" placeholder="Enter code..." required autocomplete="off">
                <button type="submit" name="redeem_btn"><i class="bi bi-gift-fill me-1"></i> Redeem</button>
            </div>
        </form>
    </div>

    <!-- ============================================
         📊 USER STATS BAR (REAL DATA)
         ============================================ -->
    <div class="stats-bar">
        <div class="stat-item">
            <div class="num spent">৳ <?= number_format($total_spent, 2) ?></div>
            <div class="label">Total Spent</div>
        </div>
        <div class="stat-item">
            <div class="num refer"><?= $total_referrals ?></div>
            <div class="label">Referrals</div>
        </div>
        <div class="stat-item">
            <div class="num deposit">৳ <?= number_format($total_deposits, 2) ?></div>
            <div class="label">Total Deposits</div>
        </div>
    </div>

    <!-- ============================================
         🏆 MILESTONES WITH LOCK/UNLOCK STATUS
         ============================================ -->
    <div class="section-title">
        <i class="bi bi-trophy-fill"></i> Milestone Achievements
    </div>
    
    <?php if(!empty($milestones)): ?>
        <?php foreach($milestones as $m): 
            $is_claimed = in_array($m['id'], $claimed_arr);
            
            // Calculate current value based on type
            $current_val = 0;
            $type_label = '';
            if ($m['type'] == 'spent') {
                $current_val = $total_spent;
                $type_label = 'Spent';
            } elseif ($m['type'] == 'refer') {
                $current_val = $total_referrals;
                $type_label = 'Referrals';
            } elseif ($m['type'] == 'deposit') {
                $current_val = $total_deposits;
                $type_label = 'Deposits';
            }
            
            $is_eligible = $current_val >= $m['requirement'];
            $progress = min(($current_val / $m['requirement']) * 100, 100);
            
            // Card class
            $card_class = '';
            if ($is_claimed) {
                $card_class = 'claimed';
            } elseif (!$is_eligible) {
                $card_class = 'locked';
            }
            
            // Progress bar color
            $bar_color = 'red';
            if ($progress >= 100) $bar_color = 'green';
            elseif ($progress >= 50) $bar_color = 'yellow';
        ?>
        <div class="milestone-card <?= $card_class ?>">
            <div class="m-left">
                <div class="m-icon-box">
                    <i class="bi bi-trophy-fill"></i>
                </div>
                <div class="m-details">
                    <h6><?= htmlspecialchars($m['title']) ?></h6>
                    <p>Reward: <b>৳ <?= number_format($m['reward'], 2) ?></b></p>
                    <div class="progress-info">
                        <span><?= number_format($current_val) ?> / <?= number_format($m['requirement']) ?> <?= $type_label ?></span>
                        <div class="progress-bar-mini">
                            <div class="fill <?= $bar_color ?>" style="width: <?= $progress ?>%;"></div>
                        </div>
                        <span><?= round($progress) ?>%</span>
                    </div>
                </div>
            </div>
            <div class="m-action">
                <form method="POST" style="margin: 0;">
                    <input type="hidden" name="milestone_id" value="<?= $m['id'] ?>">
                    <?php if($is_claimed): ?>
                        <button type="button" class="btn-claimed" disabled><i class="bi bi-check-circle-fill"></i> Claimed</button>
                    <?php elseif($is_eligible): ?>
                        <button type="submit" name="claim_milestone" class="btn-claim"><i class="bi bi-gift-fill"></i> Claim</button>
                    <?php else: ?>
                        <button type="button" class="btn-locked" disabled><i class="bi bi-lock-fill"></i> Locked</button>
                    <?php endif; ?>
                </form>
            </div>
        </div>
        <?php endforeach; ?>
    <?php else: ?>
        <div class="empty-state">
            <i class="bi bi-stars"></i>
            <p>No milestones available right now.</p>
            <p style="font-size: 12px; color: #cbd5e1; margin-top: 4px;">Check back later for new rewards!</p>
        </div>
    <?php endif; ?>
</div>

<?php include 'bottom.php'; ?>
</body>
</html>