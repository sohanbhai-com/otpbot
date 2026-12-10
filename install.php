<?php
require_once __DIR__ . '/store.php';
// install.php
error_reporting(E_ALL);

try { kv(['PING']); } catch (Throwable $e) {
    http_response_code(500);
    die("<!DOCTYPE html><html><head><meta charset='UTF-8'><meta name='viewport' content='width=device-width, initial-scale=1.0'><link href='https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css' rel='stylesheet'></head><body class='bg-light d-flex align-items-center justify-content-center vh-100 p-3'><div class='card p-4 border' style='max-width:560px'><h5 class='text-danger fw-bold'>Storage সংযুক্ত নেই</h5><p class='mb-0'>" . htmlspecialchars($e->getMessage()) . "</p></div></body></html>");
}

if (is_installed()) {
    die("<!DOCTYPE html>
    <html lang='en'>
    <head>
        <meta charset='UTF-8'><meta name='viewport' content='width=device-width, initial-scale=1.0'>
        <title>Installation Locked</title>
        <link href='https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css' rel='stylesheet'>
        <link rel='stylesheet' href='https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css'>
        <style>body { background-color: #f8f9fa; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; }</style>
    </head>
    <body class='d-flex align-items-center justify-content-center vh-100 p-3'>
        <div class='card p-5 border text-center' style='max-width: 500px; width: 100%; border-radius: 12px; background: #fff;'>
            <i class='bi bi-shield-lock text-warning mb-3' style='font-size: 4rem;'></i>
            <h4 class='fw-bold text-dark mb-3'>System Already Installed</h4>
            <p class='text-muted mb-4'>The system is currently locked. To reinstall, delete the key <code>shop:installed</code> from your Upstash Redis (Data Browser).</p>
            <a href='admin.php' class='btn btn-primary btn-lg fw-bold w-100 border-0'>Go to Admin Portal</a>
        </div>
    </body>
    </html>");
}

$success = false;
$error = null;

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $admin_user = trim($_POST['admin_user']);
    $admin_pass = password_hash($_POST['admin_pass'], PASSWORD_DEFAULT);
    $bot_token = trim($_POST['bot_token']);
    $bot_url = rtrim(trim($_POST['bot_url']), '/');

    try {
        require_once __DIR__ . '/store.php';
        // Admin
        db_mutate('admins', function (&$d) use ($admin_user, $admin_pass) {
            $d['rows'] = [];
            $d['rows'][] = ['id' => ++$d['seq'], 'username' => $admin_user, 'password' => $admin_pass];
        });

        // Default Settings
        $settings = [
            'bot_token' => $bot_token, 'bot_url' => $bot_url,
            'bot_username' => 'YOUR_BOT_USERNAME',
            'nagorik_url' => 'https://api.nagorikpay.com/v1', 'nagorik_key' => 'YOUR_NAGORIK_KEY',
            'gemini_key' => '', 'ai_model' => 'gemini-flash-latest',
            'ai_prompt' => "You are a professional human support agent for our digital store. Never mention AI. Always respond naturally like a real human. Guide users to products politely.",
            'ai_enabled' => '1', 'ref_reward' => '50'
        ];
        foreach ($settings as $k => $v) setting_set_default($k, $v);
        setting_set('bot_token', $bot_token);
        setting_set('bot_url', $bot_url);

        // বাকি টেবিলগুলো খালি অবস্থায় তৈরি
        foreach (['users', 'categories', 'products', 'orders', 'referrals'] as $t) db_mutate($t, function (&$d) {});

        // Set Webhook via cURL for better reliability
        $webhook = "https://api.telegram.org/bot{$bot_token}/setWebhook?url={$bot_url}/index.php";
        $ch = curl_init($webhook);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_exec($ch);
        curl_close($ch);

        mark_installed();

        $success = true;

    } catch (Exception $e) {
        $error = "System Error: " . htmlspecialchars($e->getMessage());
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>System Installer</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        body { background-color: #f8f9fa; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif; }
        .card { border-radius: 12px; background: #fff; }
        .form-control, .input-group-text, .btn { border-radius: 8px; }
        .section-title { font-size: 0.85rem; font-weight: 700; text-transform: uppercase; color: #6c757d; letter-spacing: 0.5px; margin-bottom: 15px; margin-top: 25px; border-bottom: 1px solid #eef0f2; padding-bottom: 8px; }
        .spin { animation: spin 1s linear infinite; display: inline-block; }
        @keyframes spin { 100% { transform: rotate(360deg); } }
    </style>
</head>
<body class="py-5">

<div class="container" style="max-width: 600px;">
    
    <?php if ($success): ?>
    <div class="card p-5 border text-center">
        <i class="bi bi-check-circle-fill text-success mb-3" style="font-size: 4rem;"></i>
        <h3 class="fw-bold text-dark mb-3">Installation Complete</h3>
        <p class="text-muted mb-4">The system has been successfully installed and configured. Your Telegram webhook is active.</p>
        <div class="alert alert-warning border-0 text-start small mb-4">
            <i class="bi bi-exclamation-triangle-fill me-2"></i><strong>Security Warning:</strong> For your security, please delete the <code>install.php</code> file from your server immediately.
        </div>
        <a href="admin.php" class="btn btn-primary btn-lg fw-bold w-100 border-0"><i class="bi bi-box-arrow-in-right me-2"></i>Proceed to Admin Portal</a>
    </div>
    <?php else: ?>

    <div class="card p-4 border">
        <div class="text-center mb-4">
            <div class="bg-primary bg-opacity-10 text-primary rounded-circle d-inline-flex align-items-center justify-content-center mb-3" style="width: 70px; height: 70px;">
                <i class="bi bi-hdd-network fs-1"></i>
            </div>
            <h4 class="fw-bold text-dark">System Deployment</h4>
            <p class="text-muted small">Set up your admin account and Telegram bot (no database required)</p>
        </div>

        <?php if(isset($error)) echo "<div class='alert alert-danger border-0'><i class='bi bi-exclamation-octagon-fill me-2'></i>$error</div>"; ?>
        
        <form method="POST" id="installForm">
            
            <div class="section-title mt-0"><i class="bi bi-person-badge me-2"></i>Administrator Credentials</div>
            <div class="row g-3">
                <div class="col-12 col-md-6">
                    <label class="form-label text-muted small fw-bold">Admin Username</label>
                    <div class="input-group">
                        <span class="input-group-text bg-light border-end-0"><i class="bi bi-person text-secondary"></i></span>
                        <input type="text" name="admin_user" class="form-control bg-light border-start-0" required>
                    </div>
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label text-muted small fw-bold">Admin Password</label>
                    <div class="input-group">
                        <span class="input-group-text bg-light border-end-0"><i class="bi bi-lock text-secondary"></i></span>
                        <input type="password" name="admin_pass" class="form-control bg-light border-start-0" required>
                    </div>
                </div>
            </div>

            <div class="section-title"><i class="bi bi-telegram me-2"></i>Telegram Bot Setup</div>
            <div class="mb-3">
                <label class="form-label text-muted small fw-bold">Bot Token (From BotFather)</label>
                <div class="input-group">
                    <span class="input-group-text bg-light border-end-0"><i class="bi bi-robot text-secondary"></i></span>
                    <input type="text" name="bot_token" class="form-control bg-light border-start-0" required>
                </div>
            </div>
            <div class="mb-4">
                <label class="form-label text-muted small fw-bold">System Installation URL</label>
                <div class="input-group">
                    <span class="input-group-text bg-light border-end-0"><i class="bi bi-link-45deg text-secondary"></i></span>
                    <input type="url" name="bot_url" class="form-control bg-light border-start-0" placeholder="https://yourdomain.com/botfolder" required>
                </div>
                <div class="form-text small text-muted">The exact public URL where these files are hosted. Required for Webhook.</div>
            </div>
            
            <button type="submit" id="installBtn" class="btn btn-primary btn-lg w-100 fw-bold border-0 mt-2">
                <i class="bi bi-gear-fill me-2" id="btnIcon"></i><span id="btnText">Deploy System</span>
            </button>
        </form>
    </div>
    <?php endif; ?>
</div>

<script>
    const form = document.getElementById('installForm');
    if (form) {
        form.addEventListener('submit', function() {
            const btn = document.getElementById('installBtn');
            const icon = document.getElementById('btnIcon');
            const text = document.getElementById('btnText');
            
            btn.disabled = true;
            btn.classList.replace('btn-primary', 'btn-secondary');
            icon.classList.replace('bi-gear-fill', 'bi-arrow-repeat');
            icon.classList.add('spin');
            text.innerText = 'Installing, please wait...';
        });
    }
</script>
</body>
</html>
