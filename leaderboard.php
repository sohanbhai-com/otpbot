<?php
// leaderboard.php - Premium Top 10 Users Leaderboard (WITH AVATAR & PRIVACY)
require 'config.php';
app_session_start();

if (!isset($is_installed) || !$is_installed) {
    header("Location: admin_install.php");
    exit;
}

// 1. Session Auth Check
if (!isset($_SESSION['user_chat_id'])) {
    header("Location: index.php");
    exit;
}

require_join($pdo, $_SESSION['user_chat_id']);

$leaderboard_by = 'spent';
$top_users = [];
$title = "Top Spenders";
$subtitle = "Users with the highest total expenditure.";

// 2. Safe Database Fetch
try {
    $stmt = $pdo->query("SELECT leaderboard_by FROM settings WHERE id = 1");
    if ($stmt) {
        $fetched_setting = $stmt->fetchColumn();
        if (!empty($fetched_setting)) {
            $leaderboard_by = $fetched_setting;
        }
    }
} catch (Exception $e) {}

// 3. Safe Query Execution with Privacy
try {
    if ($leaderboard_by == 'spent') {
        $title = "Top Spenders";
        $subtitle = "Users with the highest total expenditure.";
        $top_users = $pdo->query("
            SELECT 
                first_name, 
                username, 
                chat_id,
                total_spent as score 
            FROM users 
            WHERE total_spent > 0 
            ORDER BY total_spent DESC 
            LIMIT 10
        ")->fetchAll(PDO::FETCH_ASSOC);
        
    } elseif ($leaderboard_by == 'refer') {
        $title = "Top Referrals";
        $subtitle = "Users who invited the most friends.";
        $top_users = $pdo->query("
            SELECT 
                u.first_name, 
                u.username, 
                u.chat_id,
                COUNT(r.id) as score 
            FROM users u 
            JOIN users r ON u.chat_id = r.refer_by 
            GROUP BY u.id 
            ORDER BY score DESC 
            LIMIT 10
        ")->fetchAll(PDO::FETCH_ASSOC);
        
    } elseif ($leaderboard_by == 'deposit') {
        $title = "Top Depositors";
        $subtitle = "Users with the highest wallet top-ups.";
        $top_users = $pdo->query("
            SELECT 
                u.first_name, 
                u.username, 
                u.chat_id,
                SUM(d.amount) as score 
            FROM users u 
            JOIN deposits d ON u.id = d.user_id 
            WHERE d.status = 'Completed' 
            GROUP BY u.id 
            ORDER BY score DESC 
            LIMIT 10
        ")->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (Exception $e) {
    $top_users = [];
}

// ============================================
// 📱 GET TELEGRAM PROFILE PHOTOS
// ============================================
function getTelegramAvatar($chat_id, $bot_token) {
    $cache_dir = __DIR__ . '/cache/avatars/';
    if (!is_dir($cache_dir)) {
        mkdir($cache_dir, 0777, true);
    }
    
    $cache_file = $cache_dir . $chat_id . '.jpg';
    $cache_time = 86400; // 24 hours
    
    // Check cache
    if (file_exists($cache_file) && (time() - filemtime($cache_file)) < $cache_time) {
        return 'cache/avatars/' . $chat_id . '.jpg';
    }
    
    // Fetch from Telegram API
    $url = "https://api.telegram.org/bot{$bot_token}/getUserProfilePhotos?user_id={$chat_id}&limit=1";
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 3);
    $response = curl_exec($ch);
    curl_close($ch);
    
    $data = json_decode($response, true);
    
    if (isset($data['result']['photos']) && count($data['result']['photos']) > 0) {
        $file_id = $data['result']['photos'][0][0]['file_id'];
        
        // Get file path
        $url = "https://api.telegram.org/bot{$bot_token}/getFile?file_id={$file_id}";
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 3);
        $response = curl_exec($ch);
        curl_close($ch);
        
        $file_data = json_decode($response, true);
        
        if (isset($file_data['result']['file_path'])) {
            $file_url = "https://api.telegram.org/file/bot{$bot_token}/" . $file_data['result']['file_path'];
            
            // Download image
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $file_url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 5);
            $image = curl_exec($ch);
            curl_close($ch);
            
            if ($image) {
                file_put_contents($cache_file, $image);
                return 'cache/avatars/' . $chat_id . '.jpg';
            }
        }
    }
    
    return null;
}

// Get bot token for avatar
$stmt = $pdo->query("SELECT bot_token FROM settings WHERE id = 1");
$bot_token = $stmt->fetchColumn();

// ============================================
// 🔒 PRIVACY: Mask User ID
// ============================================
function maskUserId($chat_id) {
    $chat_id = (string)$chat_id;
    $length = strlen($chat_id);
    if ($length <= 6) {
        return str_repeat('*', $length);
    }
    $first = substr($chat_id, 0, 2);
    $last = substr($chat_id, -2);
    $masked = str_repeat('*', $length - 4);
    return $first . $masked . $last;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Leaderboard - Premium Panel</title>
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
        .page-header a { color: #f59e0b; text-decoration: none; font-size: 22px; transition: transform 0.2s; }
        .page-header a:active { transform: scale(0.9); }

        /* Hero Banner */
        .hero-banner {
            background: linear-gradient(135deg, #f59e0b 0%, #ea580c 100%);
            border-radius: 30px;
            padding: 35px 20px;
            color: white;
            text-align: center;
            box-shadow: 0 15px 30px rgba(234, 88, 12, 0.25);
            margin: 20px 15px 25px 15px;
            position: relative;
            overflow: hidden;
        }
        .hero-banner::before {
            content: ""; position: absolute; top: -20px; left: -20px; width: 120px; height: 120px;
            background: radial-gradient(circle, rgba(255,255,255,0.25) 0%, rgba(0,0,0,0) 70%); border-radius: 50%;
        }
        .hero-banner::after {
            content: ""; position: absolute; bottom: -30px; right: -20px; width: 150px; height: 150px;
            background: radial-gradient(circle, rgba(255,255,255,0.15) 0%, rgba(0,0,0,0) 70%); border-radius: 50%;
        }
        .trophy-icon { font-size: 50px; line-height: 1; margin-bottom: 5px; text-shadow: 0 10px 20px rgba(0,0,0,0.2); position: relative; z-index: 2;}
        .hero-banner h3 { font-weight: 700; margin: 0; font-size: 22px; position: relative; z-index: 2; letter-spacing: -0.5px;}
        .hero-banner p { font-size: 13px; opacity: 0.9; margin: 5px 0 0 0; position: relative; z-index: 2; }

        /* Leaderboard List */
        .leaderboard-list { 
            background: #ffffff; 
            border-radius: 24px; 
            padding: 10px 0;
            box-shadow: 0 10px 40px -10px rgba(0,0,0,0.05); 
            margin: 0 15px;
        }
        
        .lb-item { 
            display: flex; align-items: center; padding: 14px 20px; 
            border-bottom: 1px solid #f1f5f9; transition: background 0.2s ease;
        }
        .lb-item:last-child { border-bottom: none; }
        .lb-item:active { background: #f8fafc; }

        /* Ranks & Medals */
        .rank-badge {
            width: 40px; height: 40px; border-radius: 12px;
            display: flex; align-items: center; justify-content: center;
            font-weight: 700; font-size: 16px; flex-shrink: 0;
            box-shadow: 0 4px 10px rgba(0,0,0,0.05);
        }
        .rank-1 { background: linear-gradient(135deg, #fcd34d 0%, #f59e0b 100%); color: white; box-shadow: 0 5px 15px rgba(245, 158, 11, 0.4); }
        .rank-2 { background: linear-gradient(135deg, #e2e8f0 0%, #94a3b8 100%); color: white; box-shadow: 0 5px 15px rgba(148, 163, 184, 0.4); }
        .rank-3 { background: linear-gradient(135deg, #fdba74 0%, #ea580c 100%); color: white; box-shadow: 0 5px 15px rgba(234, 88, 12, 0.4); }
        .rank-other { background: #f1f5f9; color: #64748b; }

        /* User Info */
        .user-info { 
            flex-grow: 1; 
            padding: 0 15px; 
            display: flex; 
            align-items: center; 
            gap: 12px; 
            overflow: hidden; 
        }
        
        /* ============================================
           🔥 AVATAR WITH PROFILE PHOTO
           ============================================ */
        .avatar-wrapper {
            width: 44px;
            height: 44px;
            border-radius: 50%;
            flex-shrink: 0;
            position: relative;
            border: 2px solid #e2e8f0;
            overflow: hidden;
            background: linear-gradient(135deg, #6366f1 0%, #3b82f6 100%);
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .avatar-wrapper img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            border-radius: 50%;
        }
        .avatar-wrapper .avatar-text {
            color: white;
            font-weight: 600;
            font-size: 16px;
            text-transform: uppercase;
        }
        /* Online Status Dot */
        .avatar-wrapper .online-dot {
            position: absolute;
            bottom: -1px;
            right: -1px;
            width: 12px;
            height: 12px;
            background: #10b981;
            border: 2px solid #ffffff;
            border-radius: 50%;
        }
        
        .name-details { 
            overflow: hidden;
            flex: 1;
            min-width: 0;
        }
        .name-details h6 { 
            font-size: 14px; 
            font-weight: 600; 
            color: #1e293b; 
            margin: 0; 
            white-space: nowrap; 
            overflow: hidden; 
            text-overflow: ellipsis; 
        }
        .name-details .user-id {
            font-size: 11px;
            color: #94a3b8;
            font-weight: 500;
            font-family: 'Courier New', monospace;
            letter-spacing: 0.5px;
        }
        .name-details .user-id i {
            font-size: 10px;
            margin-right: 3px;
        }

        /* Score Display */
        .score { 
            font-weight: 700; 
            color: #6366f1; 
            font-size: 15px; 
            text-align: right; 
            white-space: nowrap;
            background: rgba(99, 102, 241, 0.08); 
            padding: 5px 12px; 
            border-radius: 10px;
            flex-shrink: 0;
        }
        
        /* Empty State */
        .empty-state { 
            padding: 50px 20px; 
            text-align: center; 
            color: #94a3b8; 
        }
        .empty-state i { 
            font-size: 48px; 
            color: #cbd5e1; 
            margin-bottom: 12px; 
            display: block; 
        }
        .empty-state h6 { 
            color: #0f172a; 
            font-weight: 600; 
        }
    </style>
</head>
<body>

<div class="page-header">
    <a href="account.php"><i class="bi bi-arrow-left-short"></i></a>
    <span style="display: flex; align-items: center; gap: 6px;">
        <i class="bi bi-bar-chart-fill text-warning"></i> Leaderboard
    </span>
    <div style="width: 24px;"></div>
</div>

<!-- Premium Hero Banner -->
<div class="hero-banner">
    <div class="trophy-icon">🏆</div>
    <h3><?= $title ?></h3>
    <p><?= $subtitle ?></p>
</div>

<!-- Leaderboard Wrapper -->
<div class="container p-0">
    <div class="leaderboard-list">
        <?php if(count($top_users) > 0): ?>
            <?php $rank = 1; foreach($top_users as $tu): 
                $first_name = isset($tu['first_name']) ? trim($tu['first_name']) : 'User';
                $initial = strtoupper(substr($first_name, 0, 1));
                if(empty($initial)) $initial = 'U';
                $chat_id = $tu['chat_id'] ?? 0;
                
                // ============================================
                // 🖼️ GET AVATAR IMAGE
                // ============================================
                $avatar_path = null;
                if ($bot_token && $chat_id) {
                    $avatar_path = getTelegramAvatar($chat_id, $bot_token);
                }
                
                // ============================================
                // 🔒 MASK USER ID
                // ============================================
                $masked_id = maskUserId($chat_id);
            ?>
            <div class="lb-item">
                
                <!-- Rank Badge -->
                <div class="rank-badge <?php 
                    if($rank == 1) echo 'rank-1';
                    elseif($rank == 2) echo 'rank-2';
                    elseif($rank == 3) echo 'rank-3';
                    else echo 'rank-other';
                ?>">
                    <?php 
                        if($rank <= 3) echo '<i class="bi bi-award-fill"></i>';
                        else echo "#".$rank;
                    ?>
                </div>
                
                <!-- User Details with Avatar -->
                <div class="user-info">
                    <div class="avatar-wrapper">
                        <?php if($avatar_path && file_exists($avatar_path)): ?>
                            <img src="<?= htmlspecialchars($avatar_path) ?>" alt="Avatar" loading="lazy">
                        <?php else: ?>
                            <span class="avatar-text"><?= $initial ?></span>
                        <?php endif; ?>
                        <div class="online-dot"></div>
                    </div>
                    
                    <div class="name-details">
                        <h6><?= htmlspecialchars($first_name) ?></h6>
                        <div class="user-id">
                            <i class="bi bi-shield-lock-fill"></i> 
                            <?= htmlspecialchars($masked_id) ?>
                        </div>
                    </div>
                </div>
                
                <!-- Score -->
                <div class="score">
                    <?php if($leaderboard_by == 'refer'): ?>
                        <?= number_format($tu['score']) ?> <span style="font-size:10px; color:#94a3b8;">Ref</span>
                    <?php else: ?>
                        ৳ <?= number_format((float)$tu['score'], 2) ?>
                    <?php endif; ?>
                </div>
                
            </div>
            <?php $rank++; endforeach; ?>
        <?php else: ?>
            <div class="empty-state">
                <i class="bi bi-inbox"></i>
                <h6 class="fw-bold text-dark m-0">No Data Found</h6>
                <small>The leaderboard is currently empty.</small>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php include 'bottom.php'; ?>
</body>
</html>