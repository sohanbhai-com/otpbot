<?php
// settings.php - General Settings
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

// Fetch Settings
$stmt = $pdo->query("SELECT * FROM settings WHERE id = 1");
$settings = $stmt->fetch(PDO::FETCH_ASSOC);

if (isset($_POST['update_settings'])) {
    // টোকেন/API কী ফাঁকা রাখলে আগেরটাই থাকবে (সিক্রেট কখনো পেজে দেখানো হয় না)
    $in_token = trim($_POST['bot_token'] ?? '');
    $bot_token = $in_token !== '' ? $in_token : (string)$settings['bot_token'];
    $in_key = trim($_POST['smm_api_key'] ?? '');
    $smm_api_key = $in_key !== '' ? $in_key : (string)$settings['smm_api_key'];
    $smm_api_url = trim($_POST['smm_api_url'] ?? '');
    $notice = trim($_POST['notice'] ?? '');
    $miniapp_short = trim((string)($_POST['miniapp_short'] ?? ''));
    $leaderboard_by = in_array($_POST['leaderboard_by'] ?? '', ['spent', 'refer', 'deposit'], true) ? $_POST['leaderboard_by'] : 'spent';

    $err = '';
    if ($miniapp_short !== '' && !preg_match('/^[A-Za-z0-9_]{3,64}$/', $miniapp_short)) {
        $err = "Mini App Short Name শুধু ইংরেজি অক্ষর, সংখ্যা ও _ হতে পারবে (৩-৬৪ অক্ষর)।";
    } elseif (!preg_match('~^https://[^\s]+$~i', $smm_api_url) || !filter_var($smm_api_url, FILTER_VALIDATE_URL)) {
        $err = "SMM API URL অবশ্যই https:// দিয়ে শুরু হওয়া সঠিক লিংক হতে হবে।";
    } elseif ($bot_token === '') {
        $err = "Bot Token দিন।";
    } else {
        // টোকেন যাচাই করে Bot Username নিজে থেকেই নেওয়া হয়
        $me = tg_api($bot_token, 'getMe');
        if (!$me['ok']) {
            $err = "Bot Token সঠিক নয়: " . ($me['description'] ?? '');
        } else {
            $bot_username = (string)($me['result']['username'] ?? '');
        }
    }

    if ($err !== '') {
        $message = "<div class='alert alert-danger custom-alert'>" . htmlspecialchars($err) . "</div>";
    } else {
        $update = $pdo->prepare("UPDATE settings SET bot_token = ?, bot_username = ?, smm_api_url = ?, smm_api_key = ?, notice = ?, leaderboard_by = ?, miniapp_short = ? WHERE id = 1");
        if ($update->execute([$bot_token, $bot_username, $smm_api_url, $smm_api_key, $notice, $leaderboard_by, $miniapp_short])) {
            $hook = tg_set_webhook($bot_token, admin_webhook_url());

            $message = $hook['ok']
                ? "<div class='alert alert-success custom-alert'><i class='bi bi-check-circle-fill me-2'></i> Settings updated successfully! Bot: @" . htmlspecialchars($bot_username) . " · Webhook refreshed.</div>"
                : "<div class='alert alert-warning custom-alert'>Settings সেভ হয়েছে, কিন্তু Webhook সেট হয়নি: " . htmlspecialchars($hook['description'] ?? '') . "</div>";

            $settings['bot_token'] = $bot_token;
            $settings['bot_username'] = $bot_username;
            $settings['smm_api_url'] = $smm_api_url;
            $settings['miniapp_short'] = $miniapp_short;
            $settings['smm_api_key'] = $smm_api_key;
            $settings['notice'] = $notice;
            $settings['leaderboard_by'] = $leaderboard_by;
        }
    }
}

// Support Team লিংক (ইউজারের প্রোফাইল পেজে খোলে)
if (isset($_POST['save_support'])) {
    $url = trim((string)($_POST['support_url'] ?? ''));
    if (preg_match('/^@?([A-Za-z][A-Za-z0-9_]{3,31})$/', $url, $m)) $url = 'https://t.me/' . $m[1];
    elseif (preg_match('~^(t\.me|telegram\.me)/~i', $url)) $url = 'https://' . $url;

    if ($url !== '' && !preg_match('~^https?://[^\s"\'<>]+$~i', $url)) {
        $message = "<div class='alert alert-danger custom-alert'>সঠিক লিংক বা @username দিন।</div>";
    } else {
        $pdo->prepare("UPDATE settings SET support_url = ? WHERE id = 1")->execute([$url]);
        $settings['support_url'] = $url;
        $message = "<div class='alert alert-success custom-alert'>Support Team লিংক সেভ হয়েছে।</div>";
    }
}

// Force Join: চ্যানেল যোগ (যত খুশি)
if (isset($_POST['add_channel'])) {
    $link = trim($_POST['channel_link'] ?? '');
    if (preg_match('~^(https?://)?(www\.)?(t\.me|telegram\.me)/~i', $link)) {
        $link = 'https://t.me/' . preg_replace('~^(https?://)?(www\.)?(t\.me|telegram\.me)/~i', '', $link);
    }
    $raw = trim($_POST['channel_id'] ?? '');
    $cid = tg_normalize_channel($raw !== '' ? $raw : $link);
    $error = '';
    $warn = '';
    if ($link !== '' && strpos($link, 'https://t.me/') !== 0) {
        $error = "Channel URL অবশ্যই https://t.me/... হতে হবে।";
    } elseif ($cid === '') {
        $error = "Private লিংক দিয়ে সদস্য যাচাই করা যায় না। Channel ID (-100...) বা @username ঘরটিও দিন।";
    } else {
        $chat = tg_api($settings['bot_token'], 'getChat', ['chat_id' => $cid]);
        $me = tg_api($settings['bot_token'], 'getMe');
        $bot = $me['ok'] ? tg_api($settings['bot_token'], 'getChatMember', ['chat_id' => $cid, 'user_id' => $me['result']['id']]) : $me;
        if (($bot['result']['status'] ?? '') !== 'administrator') {
            $warn = $bot['description'] ?? 'বট এই চ্যানেলের admin নয়';
        }
        if ($link === '' && $cid[0] === '@') $link = 'https://t.me/' . substr($cid, 1);
        $title = trim($_POST['channel_title'] ?? '');
        if ($title === '') $title = $chat['result']['title'] ?? $cid;
        try {
            $pdo->prepare("INSERT INTO channels (chat_id, title, link, status) VALUES (?, ?, ?, 1)")
                ->execute([$cid, $title, $link]);
        } catch (Exception $e) {
            $error = "সেভ হয়নি: " . $e->getMessage();
        }
    }
    if ($error !== '') {
        $message = "<div class='alert alert-danger custom-alert'>" . htmlspecialchars($error) . "</div>";
    } elseif ($warn !== '') {
        $message = "<div class='alert alert-warning custom-alert'>চ্যানেল যোগ হয়েছে, কিন্তু যাচাই হচ্ছে না: " . htmlspecialchars($warn) . "<br>ঠিক না করা পর্যন্ত ইউজাররা আটকে থাকবে।</div>";
    } else {
        $message = "<div class='alert alert-success custom-alert'>Channel added!</div>";
    }
}

if (isset($_POST['save_link'])) {
    $link = trim($_POST['new_link'] ?? '');
    if (strpos($link, 'https://t.me/') === 0) {
        $pdo->prepare("UPDATE channels SET link = ? WHERE id = ?")->execute([$link, $_POST['save_link']]);
        $message = "<div class='alert alert-success custom-alert'>URL updated!</div>";
    } else {
        $message = "<div class='alert alert-danger custom-alert'>URL অবশ্যই https://t.me/... হতে হবে।</div>";
    }
}

if (isset($_POST['del_channel'])) {
    $pdo->prepare("DELETE FROM channels WHERE id = ?")->execute([$_POST['del_channel']]);
    $message = "<div class='alert alert-success custom-alert'>Channel removed!</div>";
}

// Handle Admin Account Password Change (বর্তমান পাসওয়ার্ড লাগবে)
if (isset($_POST['change_pass'])) {
    $new_user = trim($_POST['new_user'] ?? '');
    $new_pass = (string)($_POST['new_pass'] ?? '');
    $cur_pass = (string)($_POST['current_pass'] ?? '');

    if (!password_verify($cur_pass, (string)$settings['admin_pass'])) {
        $message = "<div class='alert alert-danger custom-alert'>বর্তমান পাসওয়ার্ড ভুল!</div>";
    } elseif ($new_user === '') {
        $message = "<div class='alert alert-danger custom-alert'>Username ফাঁকা রাখা যাবে না।</div>";
    } elseif ($new_pass !== '' && strlen($new_pass) < 8) {
        $message = "<div class='alert alert-danger custom-alert'>নতুন পাসওয়ার্ড কমপক্ষে ৮ অক্ষরের হতে হবে।</div>";
    } else {
        if ($new_pass !== '') {
            $stmt = $pdo->prepare("UPDATE settings SET admin_user = ?, admin_pass = ? WHERE id = 1");
            $stmt->execute([$new_user, password_hash($new_pass, PASSWORD_DEFAULT)]);
            session_regenerate_id(true);
        } else {
            $stmt = $pdo->prepare("UPDATE settings SET admin_user = ? WHERE id = 1");
            $stmt->execute([$new_user]);
        }
        $settings['admin_user'] = $new_user;
        $message = "<div class='alert alert-success custom-alert'><i class='bi bi-check-circle-fill me-2'></i> Admin Account Updated Successfully!</div>";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>System Settings</title>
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
        
        .btn-success-custom { background: linear-gradient(135deg, #10b981 0%, #059669 100%); color: white; border: none; border-radius: 12px; padding: 12px; font-weight: 600; transition: transform 0.2s;}
        .btn-success-custom:active { transform: scale(0.95); }
        .btn-primary-custom { background: linear-gradient(135deg, #6366f1 0%, #4f46e5 100%); color: white; border: none; border-radius: 12px; padding: 12px; font-weight: 600; transition: transform 0.2s;}
        .btn-primary-custom:active { transform: scale(0.95); }

        /* Badge */
        .badge-status { 
            background: rgba(16, 185, 129, 0.1); 
            color: #10b981; 
            padding: 4px 12px; 
            border-radius: 8px; 
            font-weight: 600; 
            font-size: 11px;
        }

        /* Info Box */
        .info-box {
            background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
            border-radius: 16px;
            padding: 16px 20px;
            border: 1px solid #e2e8f0;
        }
        .info-box i { color: #6366f1; font-size: 20px; }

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
    <h3 class="fw-bold mb-4 text-dark"><i class="bi bi-gear-fill text-primary me-2"></i> System Settings</h3>
    <?= $message ?>

    <div class="row">
        <!-- Core Configuration -->
        <div class="col-xl-8 mb-4">
            <div class="custom-card border-top border-4 border-success">
                <h5 class="fw-bold mb-3"><i class="bi bi-headset text-success me-2"></i> Support Team</h5>
                <form method="POST">
                    <label class="form-label text-muted small fw-bold">Support Team URL বা @username</label>
                    <input type="text" name="support_url" class="form-control mb-2" value="<?= htmlspecialchars($settings['support_url'] ?? '') ?>" placeholder="https://t.me/yoursupport">
                    <small class="text-muted d-block mb-3" style="font-size:12px;">ইউজার প্রোফাইলে Support Team চাপলে এই লিংক খুলবে। ফাঁকা রাখলে বটের লিংক খুলবে।</small>
                    <button type="submit" name="save_support" class="btn-success-custom w-100 fw-bold"><i class="bi bi-save2-fill me-1"></i> Save Support Link</button>
                </form>
            </div>

            <div class="custom-card border-top border-4 border-info">
                <h5 class="fw-bold mb-3"><i class="bi bi-megaphone text-info me-2"></i> Force Join Channels</h5>
                <form method="POST" class="mb-3">
                    <input type="text" name="channel_title" class="form-control mb-2" placeholder="Channel নাম (ঐচ্ছিক)">
                    <input type="text" name="channel_link" class="form-control mb-2" placeholder="Channel URL: https://t.me/mychannel">
                    <input type="text" name="channel_id" class="form-control mb-2" placeholder="@username বা -100... ID (private চ্যানেলে লাগবে)">
                    <button type="submit" name="add_channel" class="btn-primary-custom w-100 fw-bold">+ Add Channel</button>
                </form>
                <?php $added = array_column(tg_get_channels($pdo), 'chat_id');
                foreach ($pdo->query("SELECT * FROM seen_channels")->fetchAll(PDO::FETCH_ASSOC) as $s):
                    if (in_array($s['chat_id'], $added, true)) continue; ?>
                    <form method="POST" class="d-flex justify-content-between align-items-center border border-info rounded-3 p-2 mb-2">
                        <span>পাওয়া গেছে: <b><?= htmlspecialchars($s['title']) ?></b></span>
                        <input type="hidden" name="channel_id" value="<?= htmlspecialchars($s['chat_id']) ?>">
                        <button type="submit" name="add_channel" class="btn btn-sm btn-info">Add</button>
                    </form>
                <?php endforeach; ?>
                <?php foreach (tg_get_channels($pdo) as $c):
                    $me = tg_api($settings['bot_token'], 'getMe');
                    $st = $me['ok'] ? tg_api($settings['bot_token'], 'getChatMember', ['chat_id' => $c['chat_id'], 'user_id' => $me['result']['id']]) : $me;
                    $ok = ($st['result']['status'] ?? '') === 'administrator'; ?>
                    <div class="d-flex flex-wrap justify-content-between align-items-center border rounded-3 p-2 mb-2">
                        <div>
                            <div class="fw-bold"><?= htmlspecialchars($c['title']) ?></div>
                            <div class="small text-muted"><?= htmlspecialchars($c['chat_id']) ?></div>
                            <div class="small <?= $ok ? 'text-success' : 'text-danger' ?>"><?= $ok ? 'Bot is admin' : 'সমস্যা: বট admin নয় বা চ্যানেল পাওয়া যাচ্ছে না' ?></div>
                        </div>
                        <form method="POST" class="d-flex gap-1 flex-grow-1 mx-2">
                            <input type="text" name="new_link" class="form-control form-control-sm" value="<?= htmlspecialchars($c['link']) ?>">
                            <button type="submit" name="save_link" value="<?= (int)$c['id'] ?>" class="btn btn-sm btn-outline-primary">Save</button>
                        </form>
                        <form method="POST">
                            <button type="submit" name="del_channel" value="<?= (int)$c['id'] ?>" class="btn btn-sm btn-outline-danger">Delete</button>
                        </form>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="custom-card border-top border-4 border-primary">
                <h5 class="fw-bold mb-3"><i class="bi bi-sliders2 text-primary me-2"></i> Core Configuration</h5>
                <form method="POST">
                    <div class="mb-3">
                        <label class="form-label text-muted small fw-bold">
                            <i class="bi bi-telegram me-1"></i> Telegram Bot Token
                        </label>
                        <input type="password" name="bot_token" class="form-control" value="" autocomplete="new-password" placeholder="<?= htmlspecialchars($settings['bot_token'] !== '' ? 'সেভ করা আছে: ' . mask_secret($settings['bot_token']) . ' (বদলাতে চাইলে নতুন টোকেন দিন)' : '123456789:AAExample...') ?>">
                        <small class="text-muted d-block mt-1" style="font-size:12px;">@BotFather থেকে প্রাপ্ত টোকেন। Bot Username টোকেন থেকেই নিজে থেকে আসবে<?= tg_bot_username($pdo) !== '' ? ' (বর্তমান: @' . htmlspecialchars(tg_bot_username($pdo)) . ')' : '' ?>।</small>
                    </div>
                    <div class="mb-3">
                        <label class="form-label text-muted small fw-bold">
                            <i class="bi bi-box-arrow-up-right me-1"></i> Mini App Short Name (ঐচ্ছিক)
                        </label>
                        <input type="text" name="miniapp_short" class="form-control" maxlength="64" value="<?= htmlspecialchars($settings['miniapp_short'] ?? '') ?>" placeholder="যেমন: app">
                        <small class="text-muted d-block mt-1" style="font-size:12px;">
                            রেফার লিংক সরাসরি Mini App খুলবে। BotFather → /myapps → আপনার বট → <b>Create/Edit App</b>-এ যে Short Name দিয়েছেন সেটা এখানে দিন:
                            <code>t.me/<?= htmlspecialchars(tg_bot_username($pdo) ?: 'বট') ?>/<b>shortname</b>?startapp=ID</code>।
                            ফাঁকা রাখলে <b>Main Mini App</b> লিংক ব্যবহার হবে (<code>t.me/বট?startapp=ID</code>), সেক্ষেত্রে BotFather → Bot Settings → Configure Mini App-এ আপনার সাইটের <code>index.php</code> লিংক সেট থাকতে হবে।
                        </small>
                    </div>
                    <div class="mb-3">
                        <label class="form-label text-muted small fw-bold">
                            <i class="bi bi-globe me-1"></i> SMM Provider API URL
                        </label>
                        <input type="text" name="smm_api_url" class="form-control" value="<?= htmlspecialchars($settings['smm_api_url'] ?? 'https://smm-provider.com/api/v2') ?>" required>
                        <small class="text-muted d-block mt-1" style="font-size:12px;">SMM প্যানেলের API URL (যেমন: https://smm-provider.com/api/v2)</small>
                    </div>
                    <div class="mb-3">
                        <label class="form-label text-muted small fw-bold">
                            <i class="bi bi-key me-1"></i> SMM Provider API Key
                        </label>
                        <input type="password" name="smm_api_key" class="form-control" value="" autocomplete="new-password" placeholder="<?= htmlspecialchars($settings['smm_api_key'] !== '' ? 'সেভ করা আছে: ' . mask_secret($settings['smm_api_key']) . ' (বদলাতে চাইলে নতুন কী দিন)' : 'API Key') ?>">
                        <small class="text-muted d-block mt-1" style="font-size:12px;">SMM প্যানেল থেকে প্রাপ্ত API কী</small>
                    </div>
                    <div class="mb-3">
                        <label class="form-label text-muted small fw-bold">
                            <i class="bi bi-trophy me-1"></i> Leaderboard Criteria
                        </label>
                        <select name="leaderboard_by" class="form-select">
                            <option value="spent" <?= (isset($settings['leaderboard_by']) && $settings['leaderboard_by']=='spent')?'selected':'' ?>>💰 Top Spent (সর্বোচ্চ খরচকারী)</option>
                            <option value="refer" <?= (isset($settings['leaderboard_by']) && $settings['leaderboard_by']=='refer')?'selected':'' ?>>👥 Top Referral (সর্বোচ্চ রেফারকারী)</option>
                            <option value="deposit" <?= (isset($settings['leaderboard_by']) && $settings['leaderboard_by']=='deposit')?'selected':'' ?>>💳 Top Deposit (সর্বোচ্চ ডিপোজিটকারী)</option>
                        </select>
                        <small class="text-muted d-block mt-1" style="font-size:12px;">লিডারবোর্ডে কোন মানদণ্ডে র‍্যাংক দেখাবে</small>
                    </div>
                    <div class="mb-3">
                        <label class="form-label text-muted small fw-bold">
                            <i class="bi bi-chat-text me-1"></i> Notice / Announcement
                        </label>
                        <textarea name="notice" class="form-control" rows="3"><?= htmlspecialchars($settings['notice'] ?? '') ?></textarea>
                        <small class="text-muted d-block mt-1" style="font-size:12px;">এই নোটিশটি অ্যাপের উপরে স্ক্রোল হবে</small>
                    </div>
                    <button type="submit" name="update_settings" class="btn-success-custom w-100 fw-bold">
                        <i class="bi bi-save2-fill me-1"></i> Save Configuration
                    </button>
                </form>
            </div>
        </div>

        <!-- Admin Profile & Info -->
        <div class="col-xl-4 mb-4">
            <!-- Admin Login Change -->
            <div class="custom-card border-top border-4 border-warning">
                <h5 class="fw-bold mb-3"><i class="bi bi-person-gear text-warning me-2"></i> Admin Account</h5>
                <form method="POST">
                    <div class="mb-3">
                        <label class="form-label text-muted small fw-bold">
                            <i class="bi bi-shield-lock-fill me-1"></i> বর্তমান পাসওয়ার্ড (বাধ্যতামূলক)
                        </label>
                        <input type="password" name="current_pass" class="form-control" autocomplete="current-password" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label text-muted small fw-bold">
                            <i class="bi bi-person-fill me-1"></i> Username
                        </label>
                        <input type="text" name="new_user" class="form-control" value="<?= htmlspecialchars($settings['admin_user']) ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label text-muted small fw-bold">
                            <i class="bi bi-lock-fill me-1"></i> New Password
                        </label>
                        <input type="password" name="new_pass" class="form-control" placeholder="Leave empty to keep old (কমপক্ষে ৮ অক্ষর)" minlength="8" autocomplete="new-password">
                        <small class="text-muted d-block mt-1" style="font-size:12px;">পাসওয়ার্ড পরিবর্তন করতে চাইলে লিখুন</small>
                    </div>
                    <button type="submit" name="change_pass" class="btn-primary-custom w-100 fw-bold">
                        <i class="bi bi-person-check-fill me-1"></i> Update Profile
                    </button>
                </form>
            </div>

            <!-- System Info -->
            <div class="custom-card border-top border-4 border-success">
                <h5 class="fw-bold mb-3"><i class="bi bi-info-circle-fill text-success me-2"></i> System Status</h5>
                
                <div class="info-box mb-2">
                    <div class="d-flex align-items-center">
                        <i class="bi bi-check-circle-fill me-3" style="color: #10b981;"></i>
                        <div>
                            <div class="text-muted small fw-bold">Webhook Status</div>
                            <?php $wh = tg_api($settings['bot_token'], 'getWebhookInfo'); ?>
                            <div class="fw-semibold small">
                                <?= htmlspecialchars(!empty($wh['result']['url']) ? $wh['result']['url'] : 'Not set (Save Configuration চাপুন)') ?>
                                <?php if (!empty($wh['result']['last_error_message'])): ?>
                                    <div class="text-danger">শেষ error: <?= htmlspecialchars($wh['result']['last_error_message']) ?></div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="info-box mb-2">
                    <div class="d-flex align-items-center">
                        <i class="bi bi-database-fill me-3" style="color: #6366f1;"></i>
                        <div>
                            <div class="text-muted small fw-bold">Database</div>
                            <div class="fw-semibold">Connected</div>
                        </div>
                    </div>
                </div>

                <div class="info-box">
                    <div class="d-flex align-items-center">
                        <i class="bi bi-robot me-3" style="color: #8b5cf6;"></i>
                        <div>
                            <div class="text-muted small fw-bold">Bot Status</div>
                            <div class="fw-semibold">
                                @<?= htmlspecialchars(tg_bot_username($pdo) ?: 'Not Set') ?>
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