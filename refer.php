<?php
// refer.php - Ultra Premium Refer & Earn System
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

// Fetch Settings
$stmt = $pdo->query("SELECT * FROM settings WHERE id = 1");
$settings = $stmt->fetch(PDO::FETCH_ASSOC);

// Count Total Refers
$ref_stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE refer_by = ?");
$ref_stmt->execute([$chat_id]);
$total_refers = $ref_stmt->fetchColumn();

// Generate Bot Link
$bot_link = ref_link($pdo, $chat_id);   // সরাসরি Mini App খোলে
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Refer & Earn - Premium Panel</title>
    <!-- Fonts & Icons -->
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
        .page-header a { color: #6366f1; text-decoration: none; font-size: 20px; }

        /* Hero Gradient Card */
        .hero-card {
            background: linear-gradient(135deg, #6366f1 0%, #a855f7 100%);
            border-radius: 30px;
            padding: 40px 20px;
            color: white;
            text-align: center;
            box-shadow: 0 15px 30px rgba(99, 102, 241, 0.25);
            margin-bottom: 25px;
            position: relative;
            overflow: hidden;
        }
        .hero-card::before {
            content: ""; position: absolute; top: -20px; left: -20px; width: 120px; height: 120px;
            background: radial-gradient(circle, rgba(255,255,255,0.2) 0%, rgba(0,0,0,0) 70%); border-radius: 50%;
        }
        
        .gift-icon {
            font-size: 60px;
            line-height: 1;
            margin-bottom: 10px;
            text-shadow: 0 10px 20px rgba(0,0,0,0.2);
        }

        /* Modern Reward Badge */
        .reward-badge {
            background: rgba(255, 255, 255, 0.2);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.3);
            color: #ffffff;
            padding: 8px 20px;
            border-radius: 30px;
            font-weight: 600;
            font-size: 14px;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            margin-top: 15px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }

        /* Action Card (Link & Stats) */
        .action-card {
            background: #ffffff;
            border-radius: 24px;
            padding: 25px 20px;
            box-shadow: 0 10px 40px -10px rgba(0,0,0,0.05);
        }
        
        .form-label { font-size: 13px; font-weight: 600; color: #64748b; margin-bottom: 8px; text-transform: uppercase; letter-spacing: 0.5px;}
        
        .custom-input-group {
            background: #f1f5f9;
            border-radius: 16px;
            padding: 6px;
            display: flex;
            align-items: center;
            border: 1.5px solid transparent;
            transition: all 0.3s ease;
        }
        .custom-input-group:focus-within {
            border-color: #6366f1;
            background: #ffffff;
            box-shadow: 0 4px 15px rgba(99, 102, 241, 0.1);
        }
        .custom-input-group input {
            background: transparent; border: none; box-shadow: none !important;
            color: #334155; font-weight: 500; font-size: 14px;
        }
        
        /* Premium Copy Button */
        .btn-copy {
            background: #0f172a;
            color: #ffffff;
            border: none;
            border-radius: 12px;
            padding: 10px 20px;
            font-weight: 600;
            font-size: 14px;
            transition: all 0.3s ease;
            white-space: nowrap;
        }
        .btn-copy:active { transform: scale(0.95); }
        .btn-copy.success-state { background: #10b981; color: white; }

        /* Stats Box */
        .stat-box {
            background: rgba(99, 102, 241, 0.05);
            border: 1px dashed rgba(99, 102, 241, 0.3);
            border-radius: 20px;
            padding: 20px;
            text-align: center;
            margin-top: 25px;
        }
        .stat-box h2 { color: #6366f1; font-weight: 700; font-size: 32px; margin: 0; line-height: 1.2; }
        .stat-box p { color: #64748b; font-size: 13px; font-weight: 500; margin: 0; text-transform: uppercase; letter-spacing: 0.5px;}
    </style>
</head>
<body>

<div class="page-header">
    <a href="account.php"><i class="bi bi-arrow-left-short"></i></a>
    <span>Refer & Earn</span>
    <div style="width: 24px;"></div> <!-- Placeholder for center alignment -->
</div>

<div class="container mt-4">
    <!-- Beautiful Hero Card -->
    <div class="hero-card">
        <div class="gift-icon">🎁</div>
        <h3 class="fw-bold m-0">Invite & Earn Rewards</h3>
        
        <div class="reward-badge">
            <i class="bi bi-stars text-warning"></i>
            <?php if($settings['refer_type'] == 'fixed'): ?>
                Get ৳ <?= $settings['refer_reward'] ?> per invite!
            <?php else: ?>
                Get <?= $settings['refer_reward'] ?>% on their first deposit!
            <?php endif; ?>
        </div>
    </div>

    <!-- Action Section -->
    <div class="action-card">
        <p class="text-center text-muted small mb-4" style="font-weight: 500;">
            Share your unique link below. When a friend joins using your link, you will receive your reward instantly.
        </p>

        <label class="form-label">Your Referral Link</label>
        <div class="custom-input-group mb-2">
            <input type="text" class="form-control" id="refLink" value="<?= htmlspecialchars($bot_link) ?>" readonly>
            <button class="btn-copy" id="copyBtn" onclick="copyLink()">
                <i class="bi bi-clipboard"></i> Copy
            </button>
        </div>

        <!-- Stylish Stats Box -->
        <div class="stat-box">
            <h2><?= $total_refers ?></h2>
            <p>Total Friends Invited</p>
        </div>
    </div>
</div>

<script>
    function copyLink() {
        // Select and copy text
        var copyText = document.getElementById("refLink");
        copyText.select();
        copyText.setSelectionRange(0, 99999);
        navigator.clipboard.writeText(copyText.value);
        
        // Smart Button Animation (No annoying alerts)
        var btn = document.getElementById("copyBtn");
        var originalHTML = btn.innerHTML;
        
        btn.innerHTML = '<i class="bi bi-check2-all"></i> Copied';
        btn.classList.add('success-state');
        
        // Reset after 2 seconds
        setTimeout(function() {
            btn.innerHTML = '<i class="bi bi-clipboard"></i> Copy';
            btn.classList.remove('success-state');
        }, 2000);
    }
</script>

<?php include 'bottom.php'; ?>
</body>
</html>