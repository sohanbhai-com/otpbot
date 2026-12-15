<?php
// account.php - Ultra Premium User Profile Dashboard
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

$support_url = trim((string)$pdo->query("SELECT support_url FROM settings WHERE id = 1")->fetchColumn());
if ($support_url === '') $support_url = 'https://t.me/' . (tg_bot_username($pdo) ?: 'support');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>My Account - Premium Panel</title>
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

        /* Ultra Premium Header Card */
        .profile-header { 
            background: linear-gradient(135deg, #0f172a 0%, #312e81 100%);
            padding: 45px 20px 35px 20px; 
            color: white; 
            text-align: center; 
            border-radius: 0 0 40px 40px; 
            margin-bottom: 25px; 
            box-shadow: 0 15px 35px rgba(15, 23, 42, 0.2); 
            position: relative;
            overflow: hidden;
        }
        
        /* Premium Light Glow Effects */
        .profile-header::before {
            content: ""; position: absolute; top: -20%; left: -10%; width: 150px; height: 150px;
            background: radial-gradient(circle, rgba(99, 102, 241, 0.4) 0%, rgba(0,0,0,0) 70%); border-radius: 50%;
        }
        .profile-header::after {
            content: ""; position: absolute; bottom: -20%; right: -10%; width: 200px; height: 200px;
            background: radial-gradient(circle, rgba(56, 189, 248, 0.2) 0%, rgba(0,0,0,0) 70%); border-radius: 50%;
        }

        /* Dynamic Avatar */
        .avatar-wrapper { position: relative; width: 90px; height: 90px; margin: 0 auto 15px auto; z-index: 2; }
        .avatar-box {
            width: 100%; height: 100%; border-radius: 50%;
            background: linear-gradient(135deg, #38bdf8 0%, #6366f1 100%);
            display: flex; align-items: center; justify-content: center;
            font-size: 32px; font-weight: 700; color: white;
            border: 4px solid rgba(255, 255, 255, 0.2);
            background-size: cover; background-position: center;
            box-shadow: 0 10px 25px rgba(0,0,0,0.3);
        }
        .online-dot {
            position: absolute; bottom: 6px; right: 6px; width: 18px; height: 18px;
            background-color: #22c55e; border: 3px solid #0f172a; border-radius: 50%;
            box-shadow: 0 0 10px rgba(34, 197, 94, 0.5);
        }

        /* Badges & Name */
        .user-name { font-size: 24px; font-weight: 700; margin: 0; position: relative; z-index: 2; display: flex; justify-content: center; align-items: center; gap: 6px; letter-spacing: -0.5px;}
        .verified-badge { color: #38bdf8; font-size: 20px; }
        .premium-tag {
            background: rgba(245, 158, 11, 0.15); color: #fbbf24; font-size: 11px;
            padding: 5px 12px; border-radius: 20px; font-weight: 600; display: inline-flex; align-items: center; gap: 5px;
            border: 1px solid rgba(245, 158, 11, 0.3); margin-bottom: 25px; position: relative; z-index: 2;
            letter-spacing: 0.5px; text-transform: uppercase;
        }

        /* Glassmorphism Stat Boxes */
        .stats-container {
            display: flex; justify-content: space-between; gap: 12px; position: relative; z-index: 2;
        }
        .stat-box { 
            background: rgba(255, 255, 255, 0.08); 
            padding: 16px 8px; 
            border-radius: 20px; 
            flex: 1; 
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            border: 1px solid rgba(255, 255, 255, 0.1);
            transition: transform 0.3s ease;
        }
        .stat-box:active { transform: scale(0.95); }
        .stat-icon { font-size: 18px; margin-bottom: 6px; color: rgba(255,255,255,0.9); }
        .stat-box .title { font-size: 11px; font-weight: 500; opacity: 0.8; margin-bottom: 4px; text-transform: uppercase; letter-spacing: 0.5px;}
        .stat-box .value { font-size: 15px; font-weight: 700; color: #fff; word-break: break-all;}

        /* Modern Menu List */
        .menu-list { 
            background: #fff; 
            border-radius: 24px; 
            padding: 10px 20px;
            box-shadow: 0 10px 40px -10px rgba(0,0,0,0.08); 
            margin: 0 15px;
            animation: slideUp 0.5s cubic-bezier(0.16, 1, 0.3, 1);
        }
        
        @keyframes slideUp {
            0% { transform: translateY(20px); opacity: 0; }
            100% { transform: translateY(0); opacity: 1; }
        }

        .menu-item { 
            display: flex; align-items: center; justify-content: space-between; 
            padding: 18px 0; border-bottom: 1px solid #f1f5f9; 
            text-decoration: none; color: #334155; font-weight: 600; 
            transition: all 0.2s; font-size: 15px;
        }
        .menu-item:active { transform: scale(0.98) translateX(5px); opacity: 0.8; }
        .menu-item:last-child { border-bottom: none; }
        
        .menu-left { display: flex; align-items: center; gap: 16px; }
        .icon-box {
            width: 44px; height: 44px; border-radius: 14px;
            display: flex; align-items: center; justify-content: center; font-size: 20px;
            transition: all 0.3s ease;
        }
        
        /* Premium Icon Colors */
        .icon-refer { background: rgba(99, 102, 241, 0.1); color: #6366f1; }
        .icon-bonus { background: rgba(239, 68, 68, 0.1); color: #ef4444; }
        .icon-leader { background: rgba(245, 158, 11, 0.1); color: #f59e0b; }
        .icon-support { background: rgba(16, 185, 129, 0.1); color: #10b981; }
        
        .menu-chevron { color: #cbd5e1; font-size: 18px; transition: transform 0.3s ease; }
        .menu-item:active .menu-chevron { transform: translateX(4px); color: #6366f1; }
    </style>
</head>
<body>

<!-- Ultra Premium Header -->
<div class="profile-header">
    <div class="avatar-wrapper">
        <div class="avatar-box" id="user-avatar">
            <span id="avatar-initial"><?= strtoupper(substr(htmlspecialchars($user['first_name']), 0, 1)) ?></span>
        </div>
        <div class="online-dot" title="Online"></div>
    </div>
    
    <h4 class="user-name">
        <?= htmlspecialchars($user['first_name']) ?>
        <i class="bi bi-patch-check-fill verified-badge" title="Verified User"></i>
    </h4>
    <div class="text-light opacity-75 small mb-2 fw-medium">@<?= htmlspecialchars($user['username'] ?? 'User') ?></div>
    
    <div class="premium-tag">
        <i class="bi bi-star-fill"></i> Premium Member
    </div>
    
    <!-- Stats Row with Icons -->
    <div class="stats-container">
        <div class="stat-box">
            <div class="stat-icon"><i class="bi bi-fingerprint"></i></div>
            <div class="title">Telegram ID</div>
            <div class="value"><?= htmlspecialchars($user['chat_id']) ?></div>
        </div>
        <div class="stat-box">
            <div class="stat-icon" style="color: #38bdf8;"><i class="bi bi-wallet2"></i></div>
            <div class="title">Balance</div>
            <div class="value" style="color: #38bdf8;">৳ <?= number_format($user['balance'], 4) ?></div>
        </div>
        <div class="stat-box">
            <div class="stat-icon"><i class="bi bi-graph-up-arrow"></i></div>
            <div class="title">Total Spent</div>
            <div class="value">৳ <?= number_format($user['total_spent'], 4) ?></div>
        </div>
    </div>
</div>

<!-- Navigation Menu -->
<div class="container p-0">
    <div class="menu-list">
        <a href="refer.php" class="menu-item">
            <div class="menu-left">
                <div class="icon-box icon-refer"><i class="bi bi-people-fill"></i></div>
                <span>Refer & Earn</span>
            </div>
            <i class="bi bi-chevron-right menu-chevron"></i>
        </a>
        
        <a href="bonuses.php" class="menu-item">
            <div class="menu-left">
                <div class="icon-box icon-bonus"><i class="bi bi-gift-fill"></i></div>
                <span>Claim Bonuses</span>
            </div>
            <i class="bi bi-chevron-right menu-chevron"></i>
        </a>
        
        <a href="leaderboard.php" class="menu-item">
            <div class="menu-left">
                <div class="icon-box icon-leader"><i class="bi bi-trophy-fill"></i></div>
                <span>Leaderboard</span>
            </div>
            <i class="bi bi-chevron-right menu-chevron"></i>
        </a>
        
        <a href="<?= htmlspecialchars($support_url) ?>" id="support-link" class="menu-item" target="_blank" rel="noopener">
            <div class="menu-left">
                <div class="icon-box icon-support"><i class="bi bi-headset"></i></div>
                <span>Support Team</span>
            </div>
            <i class="bi bi-box-arrow-up-right menu-chevron" style="font-size: 14px;"></i>
        </a>
    </div>
</div>

<script src="https://telegram.org/js/telegram-web-app.js"></script>
<script>
    // Support Team লিংক Telegram-এর ভেতরেই খোলা
    document.getElementById('support-link').addEventListener('click', function (e) {
        const app = window.Telegram && window.Telegram.WebApp;
        if (!app || !app.initData) return;   // সাধারণ ব্রাউজারে লিংক নিজেই খুলবে
        e.preventDefault();
        const url = this.href;
        if (/^https?:\/\/(t\.me|telegram\.me)\//i.test(url)) app.openTelegramLink(url);
        else app.openLink(url);
    });

    // Dynamically fetch and display Telegram Profile Photo
    let tg = window.Telegram.WebApp;
    if(tg.initDataUnsafe && tg.initDataUnsafe.user && tg.initDataUnsafe.user.photo_url) {
        const avatarBox = document.getElementById('user-avatar');
        const initialText = document.getElementById('avatar-initial');
        avatarBox.style.backgroundImage = `url('${tg.initDataUnsafe.user.photo_url}')`;
        initialText.style.display = 'none';
    }
</script>

<!-- Bottom Navigation Bar -->
<?php include 'bottom.php'; ?>
</body>
</html>