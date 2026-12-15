<?php
/**
 * install.php - Premium SMM Bot & WebApp Automatic Web Installer (File Database Edition)
 * Developer: Team Sohan
 * Telegram: https://t.me/8801613535039
 *
 * No MySQL required - everything is saved inside the /data folder.
 */
require __DIR__ . '/admin_boot.php';
require __DIR__ . '/config.php';   // gives us $pdo (FileDB) and $is_installed

$is_already_installed = (!empty($is_installed) && $pdo);

// Allow re-install if ?force=1 passed by user
if (isset($_GET['force']) && $_GET['force'] == '1' && !empty($_SESSION['admin_logged_in'])) {
    $is_already_installed = false;
}

$error = "";
$success = false;

// System Requirements Checks
$data_dir_ok = false;
if (is_dir(DATA_DIR)) {
    $data_dir_ok = is_writable(DATA_DIR);
} else {
    $data_dir_ok = is_writable(dirname(DATA_DIR));
}
$requirements = [
    'PHP Version (>= 7.4)' => version_compare(PHP_VERSION, '7.4.0', '>='),
    'cURL Extension' => extension_loaded('curl'),
    'JSON Extension' => extension_loaded('json'),
    'Data Folder Writable (/data)' => $data_dir_ok
];
$all_requirements_met = !in_array(false, $requirements, true);

// Handle Installation POST
if (isset($_POST['install']) && $all_requirements_met && !$is_already_installed) {
    $admin_user = trim($_POST['admin_user'] ?? '');
    $admin_pass = (string)($_POST['admin_pass'] ?? '');

    $bot_token = trim($_POST['bot_token'] ?? '');
    $bot_username = '';   // টোকেন থেকে getMe দিয়ে নেওয়া হবে
    $force_channel = trim($_POST['force_channel'] ?? '');
    $smm_api_url = trim($_POST['smm_api_url'] ?? 'https://smm-provider.com/api/v2');
    $smm_api_key = trim($_POST['smm_api_key'] ?? '');

    $token_error = '';
    if ($bot_token !== '') {
        $me = tg_api($bot_token, 'getMe');
        if ($me['ok']) {
            $bot_username = (string)($me['result']['username'] ?? '');
        } else {
            $token_error = "Bot Token সঠিক নয়: " . ($me['description'] ?? '');
        }
    }

    if ($admin_user === '' || $admin_pass === '') {
        $error = "Admin Username and Password cannot be empty!";
    } elseif (strlen($admin_pass) < 8) {
        $error = "Admin Password কমপক্ষে ৮ অক্ষরের হতে হবে।";
    } elseif (strtolower($admin_pass) === 'admin123' || strtolower($admin_pass) === strtolower($admin_user)) {
        $error = "সহজ পাসওয়ার্ড দেওয়া যাবে না। শক্তিশালী পাসওয়ার্ড দিন।";
    } elseif ($token_error !== '') {
        $error = $token_error;
    } else {
        try {
            $db = new FileDB(DATA_DIR);

            // 1. Insert or Update Settings (id = 1)
            $hashed_admin_pass = password_hash($admin_pass, PASSWORD_BCRYPT);
            $default_notice = "⚡ Welcome to our SMM Bot! Instant delivery & 24/7 automated service.";

            $exists = $db->query("SELECT id FROM settings WHERE id = 1")->fetch(PDO::FETCH_ASSOC);
            if ($exists) {
                $stmt = $db->prepare("UPDATE settings SET bot_token = ?, bot_username = ?, smm_api_url = ?, smm_api_key = ?, force_channel = ?, notice = ?, admin_user = ?, admin_pass = ? WHERE id = 1");
                $stmt->execute([$bot_token, $bot_username, $smm_api_url, $smm_api_key, $force_channel, $default_notice, $admin_user, $hashed_admin_pass]);
            } else {
                $stmt = $db->prepare("INSERT INTO settings (id, bot_token, bot_username, smm_api_url, smm_api_key, force_channel, notice, admin_user, admin_pass, refer_type, refer_reward, leaderboard_by) VALUES (1, ?, ?, ?, ?, ?, ?, ?, ?, 'percentage', 5.00, 'spent')");
                $stmt->execute([$bot_token, $bot_username, $smm_api_url, $smm_api_key, $force_channel, $default_notice, $admin_user, $hashed_admin_pass]);
            }

            // 3. Seed Categories
            $cat_check = $db->query("SELECT COUNT(*) FROM categories")->fetchColumn();
            if ($cat_check == 0) {
                $default_cats = [
                    ['Telegram Services', 'https://cdn-icons-png.flaticon.com/512/2111/2111646.png'],
                    ['Facebook Services', 'https://cdn-icons-png.flaticon.com/512/733/733547.png'],
                    ['Instagram Services', 'https://cdn-icons-png.flaticon.com/512/2111/2111463.png'],
                    ['YouTube Services', 'https://cdn-icons-png.flaticon.com/512/1384/1384060.png'],
                    ['TikTok Services', 'https://cdn-icons-png.flaticon.com/512/3046/3046121.png']
                ];
                $ins_cat = $db->prepare("INSERT INTO categories (name, icon, status) VALUES (?, ?, 1)");
                foreach ($default_cats as $c) {
                    $ins_cat->execute([$c[0], $c[1]]);
                }
            }

            // 6. Make sure the remaining data files exist
            foreach (['users', 'services', 'orders', 'deposits', 'user_milestones', 'user_redeems'] as $tbl) {
                if (!is_file(DATA_DIR . '/' . $tbl . '.json.php')) {
                    file_put_contents(DATA_DIR . '/' . $tbl . '.json.php', FileDB::GUARD . '{"auto":1,"rows":[' . "\n\n" . ']}' . "\n");
                }
            }

            // Auto-set Telegram webhook if bot token is provided
            if (!empty($bot_token)) {
                $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' || $_SERVER['SERVER_PORT'] == 443) ? "https://" : "http://";
                $webhook_url = $protocol . $_SERVER['HTTP_HOST'] . rtrim(dirname($_SERVER['REQUEST_URI']), '/') . "/bot.php";
                tg_set_webhook($bot_token, $webhook_url);
            }

            $success = true;
        } catch (Exception $e) {
            $error = "Installation Error: " . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SMM Bot Installer - Developed by Team Sohan</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <style>
        body {
            background: linear-gradient(135deg, #0f172a 0%, #1e1b4b 100%);
            min-height: 100vh;
            font-family: 'Poppins', sans-serif;
            color: #1e293b;
            padding: 40px 15px;
        }
        .installer-card {
            background: #ffffff;
            border-radius: 24px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.25);
            max-width: 720px;
            margin: 0 auto;
            overflow: hidden;
            border: 1px solid rgba(255, 255, 255, 0.1);
        }
        .installer-header {
            background: linear-gradient(135deg, #4f46e5 0%, #7c3aed 100%);
            padding: 35px 30px;
            text-align: center;
            color: #ffffff;
        }
        .installer-body {
            padding: 35px 30px;
        }
        .form-control, .form-select {
            border-radius: 12px;
            padding: 12px 16px;
            border: 1.5px solid #e2e8f0;
            background: #f8fafc;
            font-size: 14px;
            transition: all 0.2s ease;
        }
        .form-control:focus, .form-select:focus {
            background: #ffffff;
            border-color: #6366f1;
            box-shadow: 0 0 0 4px rgba(99, 102, 241, 0.15);
        }
        .btn-install {
            background: linear-gradient(135deg, #4f46e5 0%, #7c3aed 100%);
            color: #ffffff;
            border: none;
            padding: 14px 28px;
            border-radius: 14px;
            font-weight: 600;
            font-size: 16px;
            transition: all 0.3s ease;
            box-shadow: 0 4px 15px rgba(79, 70, 229, 0.35);
        }
        .btn-install:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(79, 70, 229, 0.5);
            color: #ffffff;
        }
        .dev-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: rgba(255, 255, 255, 0.15);
            color: #ffffff;
            text-decoration: none;
            padding: 6px 16px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.2);
            transition: all 0.2s ease;
        }
        .dev-badge:hover {
            background: rgba(255, 255, 255, 0.25);
            color: #ffffff;
            transform: scale(1.03);
        }
        .section-badge {
            display: inline-block;
            background: #eef2ff;
            color: #4f46e5;
            font-weight: 600;
            font-size: 12px;
            padding: 4px 12px;
            border-radius: 8px;
            margin-bottom: 12px;
        }
    </style>
</head>
<body>

<div class="installer-card">
    <div class="installer-header">
        <h2 class="fw-bold mb-2"><i class="bi bi-robot me-2"></i>SMM Bot & WebApp</h2>
        <p class="mb-3 opacity-90">Automated 1-Click System Installation Wizard</p>
        <a href="https://t.me/8801613535039" target="_blank" rel="noopener noreferrer" class="dev-badge">
            <i class="bi bi-telegram text-primary fs-6"></i>
            <span>Developer by Team Sohan</span>
        </a>
    </div>

    <div class="installer-body">
        <?php if ($success): ?>
            <!-- SUCCESS CARD -->
            <div class="text-center py-4">
                <div style="width: 80px; height: 80px; background: #dcfce7; color: #16a34a; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; font-size: 40px; margin-bottom: 20px;">
                    <i class="bi bi-check-lg"></i>
                </div>
                <h3 class="fw-bold text-dark mb-2">Installation Successful!</h3>
                <p class="text-muted mb-4">Your Telegram SMM Bot and Web App have been installed and configured properly.</p>

                <div class="card border-0 bg-light p-3 rounded-4 mb-4 text-start">
                    <h6 class="fw-bold text-dark mb-2"><i class="bi bi-shield-check text-primary me-2"></i>Admin Credentials</h6>
                    <div class="small text-muted mb-1"><strong>Username:</strong> <?= htmlspecialchars($admin_user) ?></div>
                    <div class="small text-muted"><strong>Password:</strong> <?= htmlspecialchars($admin_pass) ?></div>
                </div>

                <div class="d-grid gap-2 d-sm-flex justify-content-center">
                    <a href="admin_index.php" class="btn btn-primary px-4 py-2 rounded-3 fw-bold">
                        <i class="bi bi-speedometer2 me-2"></i>Go to Admin Panel
                    </a>
                    <a href="index.php" class="btn btn-outline-secondary px-4 py-2 rounded-3 fw-bold">
                        <i class="bi bi-phone me-2"></i>Open Mini App
                    </a>
                </div>
            </div>

        <?php elseif ($is_already_installed): ?>
            <!-- ALREADY INSTALLED NOTICE -->
            <div class="text-center py-4">
                <div style="width: 80px; height: 80px; background: #e0e7ff; color: #4338ca; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; font-size: 40px; margin-bottom: 20px;">
                    <i class="bi bi-shield-check"></i>
                </div>
                <h3 class="fw-bold text-dark mb-2">System Already Installed!</h3>
                <p class="text-muted mb-4">The application is already installed. All data is saved in the <code>data</code> folder.</p>

                <div class="d-grid gap-2 d-sm-flex justify-content-center mb-4">
                    <a href="admin_index.php" class="btn btn-primary px-4 py-2 rounded-3 fw-bold">
                        <i class="bi bi-speedometer2 me-2"></i>Go to Admin Dashboard
                    </a>
                    <a href="index.php" class="btn btn-outline-secondary px-4 py-2 rounded-3 fw-bold">
                        <i class="bi bi-phone me-2"></i>Open Mini App
                    </a>
                </div>

                <div class="alert alert-warning small text-start">
                    <i class="bi bi-exclamation-triangle-fill me-2"></i>
                    To run the installer again, click <a href="?force=1" class="fw-bold text-dark">Force Re-install</a>.
                </div>
            </div>

        <?php else: ?>
            <!-- INSTALLATION FORM -->
            <?php if (!empty($error)): ?>
                <div class="alert alert-danger rounded-3 mb-4">
                    <i class="bi bi-exclamation-circle-fill me-2"></i> <?= htmlspecialchars($error) ?>
                </div>
            <?php endif; ?>

            <!-- System Requirements Check -->
            <div class="mb-4 p-3 bg-light rounded-4">
                <h6 class="fw-bold text-dark mb-3"><i class="bi bi-cpu me-2 text-primary"></i>Server Environment Checks</h6>
                <div class="row g-2">
                    <?php foreach ($requirements as $name => $ok): ?>
                        <div class="col-md-6">
                            <div class="d-flex align-items-center justify-content-between p-2 bg-white rounded-3 border">
                                <span class="small fw-medium"><?= htmlspecialchars($name) ?></span>
                                <?php if ($ok): ?>
                                    <span class="badge bg-success-subtle text-success"><i class="bi bi-check-circle-fill"></i> OK</span>
                                <?php else: ?>
                                    <span class="badge bg-danger-subtle text-danger"><i class="bi bi-x-circle-fill"></i> Missing</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <form method="POST">
                <!-- STEP 1: STORAGE -->
                <div class="section-badge"><i class="bi bi-folder2-open me-1"></i> STEP 1: Data Storage</div>
                <div class="alert alert-info small mb-4">
                    <i class="bi bi-info-circle-fill me-2"></i>
                    No MySQL needed. All users, orders, deposits and settings are saved inside the
                    <code>data</code> folder automatically.
                </div>

                <!-- STEP 2: ADMIN CREDENTIALS -->
                <div class="section-badge"><i class="bi bi-person-lock me-1"></i> STEP 2: Admin Account</div>
                <div class="row g-3 mb-4">
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">Admin Username</label>
                        <input type="text" name="admin_user" class="form-control" placeholder="নিজের পছন্দের ইউজারনেম" autocomplete="off" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">Admin Password</label>
                        <input type="password" name="admin_pass" class="form-control" placeholder="কমপক্ষে ৮ অক্ষর" minlength="8" autocomplete="new-password" required>
                    </div>
                </div>

                <!-- STEP 3: TELEGRAM & SMM (OPTIONAL) -->
                <div class="section-badge"><i class="bi bi-telegram me-1"></i> STEP 3: Telegram & SMM Panel API (Optional)</div>
                <div class="row g-3 mb-4">
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">Telegram Bot Token</label>
                        <input type="text" name="bot_token" class="form-control" placeholder="123456789:AAExample...">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">Force Join Channel</label>
                        <input type="text" name="force_channel" class="form-control" value="" placeholder="@mychannel">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">SMM Provider API URL</label>
                        <input type="text" name="smm_api_url" class="form-control" value="https://smm-provider.com/api/v2">
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-bold">SMM Provider API Key</label>
                        <input type="text" name="smm_api_key" class="form-control" placeholder="API Key from your SMM provider">
                    </div>
                </div>

                <div class="text-center pt-2">
                    <button type="submit" name="install" class="btn btn-install w-100 py-3" <?= !$all_requirements_met ? 'disabled' : '' ?>>
                        <i class="bi bi-box-arrow-in-down me-2"></i>Install & Run SMM System Now
                    </button>
                </div>
            </form>
        <?php endif; ?>

        <!-- Footer Credit -->
        <div class="text-center mt-4 pt-3 border-top">
            <a href="https://t.me/8801613535039" target="_blank" rel="noopener noreferrer" style="text-decoration:none; color:#64748b; font-size:12px; font-weight:600;">
                <i class="bi bi-telegram text-primary me-1"></i> Developer by Team Sohan
            </a>
        </div>
    </div>
</div>

</body>
</html>
