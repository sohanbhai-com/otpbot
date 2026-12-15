<?php
// refer.php - Referral System Settings (Fixed)
require __DIR__ . '/admin_boot.php';
require __DIR__ . '/config.php';

if (!isset($is_installed) || !$is_installed) {
    header("Location: admin_install.php");
    exit;
}

if (!isset($_SESSION['admin_logged_in'])) {
    header("Location: admin_index.php");
    exit;
}

$message = "";

// Fetch current referral settings
$stmt = $pdo->query("SELECT refer_type, refer_reward FROM settings WHERE id = 1");
$settings = $stmt->fetch(PDO::FETCH_ASSOC);

if (isset($_POST['update_refer'])) {
    $refer_type = $_POST['refer_type'];
    $refer_reward = $_POST['refer_reward'];
    
    $update = $pdo->prepare("UPDATE settings SET refer_type = ?, refer_reward = ? WHERE id = 1");
    if ($update->execute([$refer_type, $refer_reward])) {
        $message = "<div class='alert alert-success custom-alert'><i class='bi bi-check-circle-fill me-2'></i> Referral settings updated successfully!</div>";
        $settings['refer_type'] = $refer_type;
        $settings['refer_reward'] = $refer_reward;
    }
}

// =============================================
// FIXED: Top Referrer Query - Correct Logic
// =============================================
$top_referrer = $pdo->query("
    SELECT 
        u.id,
        u.first_name,
        u.username,
        u.chat_id,
        COUNT(r.id) as referral_count
    FROM users u
    LEFT JOIN users r ON r.refer_by = u.chat_id
    WHERE u.chat_id IS NOT NULL
    GROUP BY u.id
    ORDER BY referral_count DESC
    LIMIT 1
")->fetch(PDO::FETCH_ASSOC);

// Total Referred Users (Unique users who have refer_by)
$total_referred = $pdo->query("
    SELECT COUNT(DISTINCT id) 
    FROM users 
    WHERE refer_by IS NOT NULL AND refer_by != ''
")->fetchColumn();

// Referral Statistics
$referral_stats = $pdo->query("
    SELECT 
        COUNT(DISTINCT refer_by) as total_referrers,
        SUM(CASE WHEN refer_by IS NOT NULL AND refer_by != '' THEN 1 ELSE 0 END) as total_referred
    FROM users
")->fetch(PDO::FETCH_ASSOC);

// Get all referrers with count for detailed view
$top_referrers = $pdo->query("
    SELECT 
        u.id,
        u.first_name,
        u.username,
        u.chat_id,
        COUNT(r.id) as referral_count
    FROM users u
    LEFT JOIN users r ON r.refer_by = u.chat_id
    WHERE u.chat_id IS NOT NULL
    GROUP BY u.id
    HAVING referral_count > 0
    ORDER BY referral_count DESC
    LIMIT 10
")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Referral System</title>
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
    </style>
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="admin_panel.css">
</head>
<body>

<?php require __DIR__ . '/admin_nav.php'; ?>

<!-- Main Content -->
<div class="main-content">
    <h3 class="fw-bold mb-4 text-dark"><i class="bi bi-diagram-3-fill text-primary me-2"></i> Referral System</h3>
    <?= $message ?>

    <!-- Statistics -->
    <div class="row mb-4">
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="stat-card" style="border-left-color: #6366f1;">
                <div class="stat-icon"><i class="bi bi-people"></i></div>
                <div class="stat-label">Total Referred Users</div>
                <div class="stat-number"><?= number_format($total_referred) ?></div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="stat-card" style="border-left-color: #8b5cf6;">
                <div class="stat-icon"><i class="bi bi-person-plus"></i></div>
                <div class="stat-label">Total Referrers</div>
                <div class="stat-number"><?= number_format($referral_stats['total_referrers'] ?? 0) ?></div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="stat-card" style="border-left-color: #f59e0b;">
                <div class="stat-icon"><i class="bi bi-trophy"></i></div>
                <div class="stat-label">Reward Type</div>
                <div class="stat-number" style="font-size:20px;">
                    <?= ucfirst($settings['refer_type'] ?? 'Not Set') ?>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="stat-card" style="border-left-color: #10b981;">
                <div class="stat-icon"><i class="bi bi-coin"></i></div>
                <div class="stat-label">Reward Value</div>
                <div class="stat-number">
                    <?php if($settings['refer_type'] == 'percentage'): ?>
                        <?= $settings['refer_reward'] ?>%
                    <?php else: ?>
                        ৳ <?= number_format($settings['refer_reward'], 2) ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        <!-- Settings Form -->
        <div class="col-xl-6 mb-4">
            <div class="custom-card border-top border-4 border-primary">
                <h5 class="fw-bold mb-3"><i class="bi bi-gear-fill text-primary me-2"></i> Referral Settings</h5>
                <form method="POST">
                    <div class="mb-3">
                        <label class="form-label text-muted small fw-bold">Reward Type</label>
                        <select name="refer_type" class="form-select" required>
                            <option value="fixed" <?= ($settings['refer_type'] == 'fixed') ? 'selected' : '' ?>>
                                <i class="bi bi-check-circle"></i> Fixed Amount (Sign Up Bonus)
                            </option>
                            <option value="percentage" <?= ($settings['refer_type'] == 'percentage') ? 'selected' : '' ?>>
                                <i class="bi bi-percent"></i> Percentage on Deposit (Commission)
                            </option>
                        </select>
                        <small class="text-muted d-block mt-1" style="font-size:12px;">
                            <i class="bi bi-info-circle me-1"></i>
                            Fixed: ইউজার জয়েন করার সাথে সাথে পাবে | Percentage: প্রথম ডিপোজিটে কমিশন পাবে
                        </small>
                    </div>
                    <div class="mb-3">
                        <label class="form-label text-muted small fw-bold">
                            <?= ($settings['refer_type'] == 'percentage') ? 'Percentage (%)' : 'Reward Amount (BDT)' ?>
                        </label>
                        <input type="number" step="0.01" name="refer_reward" class="form-control" value="<?= $settings['refer_reward'] ?>" required>
                        <small class="text-muted d-block mt-1" style="font-size:12px;">
                            <i class="bi bi-lightbulb me-1"></i>
                            <?= ($settings['refer_type'] == 'percentage') ? 'যেমন: 5 = 5% কমিশন' : 'যেমন: 50 = ৫০ টাকা বোনাস' ?>
                        </small>
                    </div>
                    <button type="submit" name="update_refer" class="btn-primary-custom w-100 fw-bold">
                        <i class="bi bi-save2-fill me-1"></i> Update Settings
                    </button>
                </form>
            </div>
        </div>

        <!-- Top Referrer & Info -->
        <div class="col-xl-6 mb-4">
            <div class="custom-card border-top border-4 border-warning">
                <h5 class="fw-bold mb-3"><i class="bi bi-trophy-fill text-warning me-2"></i> Referral Leaders</h5>
                
                <!-- Top Referrer Highlight -->
                <?php if($top_referrer && $top_referrer['referral_count'] > 0): ?>
                    <div class="top-referrer-box mb-3">
                        <span class="crown">👑</span>
                        <div class="name">
                            <?= htmlspecialchars($top_referrer['first_name'] ?? 'Unknown User') ?>
                            <?php if($top_referrer['username']): ?>
                                <span class="text-muted" style="font-size:14px; font-weight:400;">(@<?= htmlspecialchars($top_referrer['username']) ?>)</span>
                            <?php endif; ?>
                        </div>
                        <div class="count">
                            <i class="bi bi-people-fill me-1"></i> 
                            <strong><?= $top_referrer['referral_count'] ?></strong> total referrals
                        </div>
                    </div>
                <?php else: ?>
                    <div class="info-box mb-3" style="text-align:center; padding:30px;">
                        <i class="bi bi-inbox" style="font-size:40px; color:#cbd5e1;"></i>
                        <p class="mt-2 text-muted" style="font-size:14px;">No referrals yet. Start promoting your referral link!</p>
                    </div>
                <?php endif; ?>

                <!-- Top Referrers List -->
                <?php if(!empty($top_referrers)): ?>
                    <div class="info-box" style="padding: 10px 0;">
                        <div class="px-3 py-2 border-bottom">
                            <small class="text-muted fw-bold">TOP REFERRERS</small>
                        </div>
                        <?php foreach($top_referrers as $index => $ref): ?>
                            <div class="d-flex align-items-center px-3 py-2 <?= ($index < count($top_referrers) - 1) ? 'border-bottom' : '' ?>" style="transition: background 0.2s;">
                                <div class="me-3" style="width: 28px; font-weight:700; color: <?= $index == 0 ? '#f59e0b' : '#94a3b8' ?>;">
                                    #<?= $index + 1 ?>
                                </div>
                                <div style="flex:1;">
                                    <div class="fw-semibold" style="font-size:14px;">
                                        <?= htmlspecialchars($ref['first_name'] ?? 'Unknown') ?>
                                        <?php if($ref['username']): ?>
                                            <span class="text-muted" style="font-weight:400; font-size:12px;">(@<?= htmlspecialchars($ref['username']) ?>)</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div>
                                    <span class="badge bg-primary bg-opacity-10 text-primary fw-bold px-3 py-2">
                                        <i class="bi bi-people-fill me-1"></i> <?= $ref['referral_count'] ?>
                                    </span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <!-- Current Config -->
                <div class="info-box mt-3">
                    <div class="d-flex align-items-center">
                        <i class="bi bi-shield-check me-3"></i>
                        <div>
                            <div class="text-muted small fw-bold">CURRENT CONFIG</div>
                            <div>
                                <span class="badge-type">
                                    <i class="bi bi-arrow-right-circle"></i>
                                    <?= ucfirst($settings['refer_type'] ?? 'Not Set') ?>
                                </span>
                                <span class="badge-value ms-2">
                                    <?php if($settings['refer_type'] == 'percentage'): ?>
                                        <?= $settings['refer_reward'] ?>%
                                    <?php else: ?>
                                        ৳ <?= number_format($settings['refer_reward'], 2) ?>
                                    <?php endif; ?>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Developer Credit Footer -->
    <div class="text-center py-4 mt-3 border-top">
        <a href="https://t.me/8801613535039" target="_blank" rel="noopener noreferrer" style="text-decoration:none; color:#64748b; font-size:12px; font-weight:600;">
            <i class="bi bi-telegram text-primary me-1"></i> Developer by Team Sohan
        </a>
    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="admin_panel.js"></script>
</body>
</html>