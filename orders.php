<?php
// orders.php - Premium Order History with CACHE & FAST LOAD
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

// Get User ID
$stmt = $pdo->prepare("SELECT id FROM users WHERE chat_id = ?");
$stmt->execute([$chat_id]);
$user_id = $stmt->fetchColumn();

// অর্ডার স্ট্যাটাস প্রতি ৬০ সেকেন্ডে একবার API থেকে আপডেট হয়
if (time() - ($_SESSION['orders_sync'] ?? 0) >= 60) {
    $_SESSION['orders_sync'] = time();

    $settings_stmt = $pdo->query("SELECT smm_api_key, smm_api_url FROM settings WHERE id = 1");
    $settings = $settings_stmt->fetch(PDO::FETCH_ASSOC);

    if ($settings && !empty($settings['smm_api_key'])) {
        // Fetch pending orders (নতুন ৫টি)
        $pending_stmt = $pdo->prepare("SELECT id, api_order_id, status FROM orders WHERE user_id = ? AND status IN ('Pending', 'In progress', 'Processing') ORDER BY id DESC LIMIT 5");
        $pending_stmt->execute([$user_id]);
        $pending_orders = $pending_stmt->fetchAll(PDO::FETCH_ASSOC);

        if (count($pending_orders) > 0) {
            foreach ($pending_orders as $p_ord) {
                if (empty($p_ord['api_order_id'])) continue;

                // Check status from API with short timeout
                $ch = curl_init();
                curl_setopt($ch, CURLOPT_URL, $settings['smm_api_url']);
                curl_setopt($ch, CURLOPT_POST, 1);
                curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
                    'key' => $settings['smm_api_key'],
                    'action' => 'status',
                    'order' => $p_ord['api_order_id']
                ]));
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_TIMEOUT, 2); // Reduced to 2 sec
                curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 2);
                $response = curl_exec($ch);
                curl_close($ch);

                $res = json_decode($response, true);

                if (isset($res['status'])) {
                    $new_status = substr(ucfirst(strtolower(preg_replace('/[^A-Za-z ]/', '', (string)$res['status']))), 0, 30);
                    if ($new_status === '') continue;
                    if ($new_status != $p_ord['status']) {
                        $pdo->prepare("UPDATE orders SET status = ? WHERE id = ?")->execute([$new_status, $p_ord['id']]);
                    }
                }
            }
        }
    }
}

// ইউজারের সব অর্ডার
$orders = $pdo->prepare("
    SELECT o.*, s.name as service_name 
    FROM orders o 
    LEFT JOIN services s ON o.service_id = s.id 
    WHERE o.user_id = ? 
    ORDER BY o.id DESC
");
$orders->execute([$user_id]);
$my_orders = $orders->fetchAll(PDO::FETCH_ASSOC);

// ==============================================================
// 📊 Calculate stats for quick display
// ==============================================================
$total_orders = count($my_orders);
$pending_count = 0;
$completed_count = 0;
$total_spent = 0;
foreach($my_orders as $ord) {
    $total_spent += $ord['charge'];
    $status = strtolower(trim($ord['status'] ?? ''));
    if(in_array($status, ['pending', 'in progress', 'processing'])) {
        $pending_count++;
    } elseif($status == 'completed') {
        $completed_count++;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Order History - Premium Panel</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { 
            background-color: #f8fafc; 
            font-family: 'Poppins', sans-serif; 
            color: #1e293b;
            padding-bottom: 90px;
            margin: 0;
            overflow-x: hidden;
        }
        
        /* ============================================
           FAST LOADING - SKELETON SCREEN
           ============================================ */
        #skeletonScreen {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: #f8fafc;
            z-index: 9999;
            padding: 20px;
            display: flex;
            flex-direction: column;
            transition: opacity 0.3s ease, visibility 0.3s ease;
        }
        #skeletonScreen.hidden {
            opacity: 0;
            visibility: hidden;
            pointer-events: none;
        }
        
        .skeleton-header {
            width: 60%;
            height: 30px;
            background: linear-gradient(90deg, #e2e8f0 25%, #f1f5f9 50%, #e2e8f0 75%);
            background-size: 200% 100%;
            border-radius: 12px;
            animation: skeletonShimmer 1.5s ease-in-out infinite;
            margin: 0 auto 20px auto;
        }
        
        .skeleton-stats {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 12px;
            margin-bottom: 20px;
        }
        .skeleton-stat {
            height: 60px;
            background: linear-gradient(90deg, #e2e8f0 25%, #f1f5f9 50%, #e2e8f0 75%);
            background-size: 200% 100%;
            border-radius: 14px;
            animation: skeletonShimmer 1.5s ease-in-out infinite;
        }
        
        .skeleton-card {
            height: 180px;
            background: linear-gradient(90deg, #e2e8f0 25%, #f1f5f9 50%, #e2e8f0 75%);
            background-size: 200% 100%;
            border-radius: 20px;
            margin-bottom: 14px;
            animation: skeletonShimmer 1.5s ease-in-out infinite;
        }
        
        @keyframes skeletonShimmer {
            0% { background-position: -200% 0; }
            100% { background-position: 200% 0; }
        }

        /* Page Header */
        .page-header { 
            background: #ffffff; 
            padding: 18px 20px; 
            text-align: center; 
            font-weight: 600; 
            font-size: 17px; 
            color: #0f172a;
            box-shadow: 0 4px 20px rgba(0,0,0,0.02);
            position: sticky; 
            top: 0; 
            z-index: 100;
            border-radius: 0 0 20px 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }
        .page-header i { font-size: 20px; }

        /* Order Card */
        .order-card { 
            background: #ffffff; 
            border-radius: 20px; 
            padding: 18px; 
            margin-bottom: 14px; 
            box-shadow: 0 5px 20px rgba(0,0,0,0.03); 
            border: 1px solid rgba(226, 232, 240, 0.8);
            transition: transform 0.2s ease;
            opacity: 0;
            transform: translateY(15px);
            animation: cardFadeIn 0.35s ease forwards;
        }
        .order-card:nth-child(1) { animation-delay: 0.03s; }
        .order-card:nth-child(2) { animation-delay: 0.06s; }
        .order-card:nth-child(3) { animation-delay: 0.09s; }
        .order-card:nth-child(4) { animation-delay: 0.12s; }
        .order-card:nth-child(5) { animation-delay: 0.15s; }
        .order-card:nth-child(6) { animation-delay: 0.18s; }
        .order-card:nth-child(7) { animation-delay: 0.21s; }
        .order-card:nth-child(8) { animation-delay: 0.24s; }
        .order-card:nth-child(9) { animation-delay: 0.27s; }
        .order-card:nth-child(10) { animation-delay: 0.30s; }
        
        @keyframes cardFadeIn {
            0% { opacity: 0; transform: translateY(15px); }
            100% { opacity: 1; transform: translateY(0); }
        }
        
        .order-card:active { transform: scale(0.98); }

        /* Status Pills */
        .status-pill {
            font-size: 11px;
            font-weight: 600;
            padding: 4px 12px;
            border-radius: 12px;
            display: inline-block;
            text-transform: capitalize;
        }
        .status-pending, .status-in-progress, .status-processing {
            background-color: rgba(245, 158, 11, 0.1);
            color: #d97706;
        }
        .status-completed {
            background-color: rgba(16, 185, 129, 0.1);
            color: #059669;
        }
        .status-canceled, .status-refunded {
            background-color: rgba(239, 68, 68, 0.1);
            color: #dc2626;
        }
        .status-partial {
            background-color: rgba(99, 102, 241, 0.1);
            color: #4f46e5;
        }
        .status-default {
            background-color: rgba(100, 116, 139, 0.1);
            color: #475569;
        }

        .service-title {
            font-size: 14px;
            font-weight: 600;
            color: #0f172a;
            line-height: 1.5;
            margin-top: 4px;
        }
        .target-link {
            font-size: 12px;
            background: #f1f5f9;
            padding: 7px 12px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            gap: 6px;
            color: #6366f1;
            font-weight: 500;
            word-break: break-all;
            text-decoration: none;
        }
        .target-link:hover { background: #e2e8f0; }

        .data-divider {
            border-top: 1px dashed #e2e8f0;
            margin: 10px 0;
        }

        .meta-container {
            font-size: 13px;
            font-weight: 500;
            color: #64748b;
        }
        .meta-container b { color: #0f172a; }
        .meta-charge { color: #1e293b !important; font-weight: 700; }

        /* Quick Stats */
        .quick-stats {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 10px;
            margin: 15px 0 18px 0;
        }
        .stat-mini {
            background: #ffffff;
            border-radius: 14px;
            padding: 12px 8px;
            text-align: center;
            border: 1px solid #e2e8f0;
            box-shadow: 0 2px 8px rgba(0,0,0,0.02);
        }
        .stat-mini .num { font-size: 18px; font-weight: 700; color: #0f172a; }
        .stat-mini .label { font-size: 10px; color: #94a3b8; font-weight: 500; text-transform: uppercase; letter-spacing: 0.5px; }

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 60px 20px;
            background: #ffffff;
            border-radius: 24px;
            margin-top: 30px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.02);
        }
        .empty-icon-box {
            width: 80px; height: 80px;
            background: rgba(99, 102, 241, 0.1);
            color: #6366f1;
            border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            font-size: 36px; margin: 0 auto 20px auto;
        }
        .btn-order-now {
            background: linear-gradient(135deg, #6366f1 0%, #4f46e5 100%);
            border: none; color: white;
            padding: 12px 28px; border-radius: 12px;
            font-weight: 600; font-size: 14px;
            box-shadow: 0 5px 15px rgba(99, 102, 241, 0.2);
            text-decoration: none;
            display: inline-block;
            transition: all 0.3s ease;
        }
        .btn-order-now:active { transform: translateY(2px); }

        /* Container */
        .container-custom { padding: 0 16px; }
    </style>
</head>
<body>

<!-- ============================================
     SKELETON SCREEN (Instant Show)
     ============================================ -->
<div id="skeletonScreen">
    <div class="skeleton-header"></div>
    <div class="skeleton-stats">
        <div class="skeleton-stat"></div>
        <div class="skeleton-stat"></div>
        <div class="skeleton-stat"></div>
    </div>
    <div class="skeleton-card"></div>
    <div class="skeleton-card"></div>
    <div class="skeleton-card"></div>
    <div class="skeleton-card"></div>
</div>

<!-- ============================================
     PAGE CONTENT
     ============================================ -->
<div id="pageContent" style="display: none;">

    <div class="page-header">
        <i class="bi bi-receipt-cutoff text-primary"></i> My Order History
    </div>

    <div class="container-custom mt-3">
        
        <?php if ($total_orders > 0): ?>
        
        <!-- Quick Stats -->
        <div class="quick-stats">
            <div class="stat-mini">
                <div class="num"><?= $total_orders ?></div>
                <div class="label">Total</div>
            </div>
            <div class="stat-mini">
                <div class="num" style="color: #d97706;"><?= $pending_count ?></div>
                <div class="label">Processing</div>
            </div>
            <div class="stat-mini">
                <div class="num" style="color: #059669;"><?= $completed_count ?></div>
                <div class="label">Completed</div>
            </div>
        </div>
        
        <!-- Order Cards -->
        <?php foreach ($my_orders as $ord): 
            $clean_status = strtolower(trim($ord['status'] ?? ''));
            if (in_array($clean_status, ['pending', 'in progress', 'processing'])) {
                $status_class = "status-pending";
            } elseif ($clean_status == 'completed') {
                $status_class = "status-completed";
            } elseif (in_array($clean_status, ['canceled', 'refunded'])) {
                $status_class = "status-canceled";
            } elseif ($clean_status == 'partial') {
                $status_class = "status-partial";
            } else {
                $status_class = "status-default";
            }
        ?>
        <div class="order-card">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <span style="font-size: 11px; color: #94a3b8; font-weight: 600;">
                    #<?= htmlspecialchars($ord['api_order_id'] ?? $ord['id']) ?>
                </span>
                <span class="status-pill <?= $status_class ?>">
                    <?php if($status_class == 'status-pending') echo '<i class="bi bi-arrow-repeat me-1"></i>'; ?>
                    <?= htmlspecialchars($ord['status'] ?? 'Pending') ?>
                </span>
            </div>
            
            <div class="service-title mb-2"><?= htmlspecialchars($ord['service_name'] ?? 'Custom Service') ?></div>
            
            <div class="mb-2">
                <a href="<?= preg_match('~^https?://~i', (string)$ord['link']) ? htmlspecialchars($ord['link']) : '#' ?>" target="_blank" rel="noopener noreferrer" class="target-link">
                    <i class="bi bi-link-45deg fs-5"></i> 
                    <span class="text-truncate" style="max-width: 100%;"><?= htmlspecialchars($ord['link']) ?></span>
                </a>
            </div>
            
            <div class="data-divider"></div>
            
            <div class="d-flex justify-content-between align-items-center meta-container">
                <span>Qty: <b><?= number_format($ord['quantity']) ?></b></span>
                <span>Charge: <b class="meta-charge">৳ <?= number_format($ord['charge'], 4) ?></b></span>
            </div>
            
            <div class="d-flex justify-content-between align-items-center mt-2" style="font-size: 10px; color: #94a3b8; font-weight: 500;">
                <span><i class="bi bi-calendar3 me-1"></i> <?= date("d M, Y", strtotime($ord['date'])) ?></span>
                <span><i class="bi bi-clock me-1"></i> <?= date("h:i A", strtotime($ord['date'])) ?></span>
            </div>
        </div>
        <?php endforeach; ?>
        
        <?php else: ?>
        <!-- Empty State -->
        <div class="empty-state">
            <div class="empty-icon-box">
                <i class="bi bi-cart-x"></i>
            </div>
            <h5 class="fw-bold mb-2" style="color: #0f172a;">No Orders Found</h5>
            <p class="text-muted small mb-4" style="max-width: 260px; margin: 0 auto 20px auto;">You haven't placed any campaigns yet.</p>
            <a href="index.php" class="btn-order-now"><i class="bi bi-plus-circle me-2"></i>New Campaign</a>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- Bottom Navigation -->
<?php include 'bottom.php'; ?>

<script>
    // ============================================
    // ⚡ INSTANT SKELETON → CONTENT SWAP
    // ============================================
    document.addEventListener('DOMContentLoaded', function() {
        const skeleton = document.getElementById('skeletonScreen');
        const content = document.getElementById('pageContent');
        
        // Show skeleton immediately (already visible)
        // Hide skeleton and show content after minimal delay
        requestAnimationFrame(function() {
            // Content is ready, swap as fast as possible
            setTimeout(function() {
                skeleton.classList.add('hidden');
                content.style.display = 'block';
            }, 100); // Only 100ms delay for smooth transition
        });
        
        // Fallback: Force hide after 500ms
        setTimeout(function() {
            if (!skeleton.classList.contains('hidden')) {
                skeleton.classList.add('hidden');
                content.style.display = 'block';
            }
        }, 500);
    });

    // ============================================
    // 🚀 PREVENT CACHE ISSUES ON NAVIGATION
    // ============================================
    // When user clicks bottom nav, show skeleton instantly
    document.querySelectorAll('.bottom-nav a').forEach(function(link) {
        link.addEventListener('click', function(e) {
            const skeleton = document.getElementById('skeletonScreen');
            if (skeleton) {
                skeleton.classList.remove('hidden');
            }
        });
    });
</script>
</body>
</html>