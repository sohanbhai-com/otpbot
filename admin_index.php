<?php
// index.php - অ্যাডমিন লগইন ও ড্যাশবোর্ড
require __DIR__ . '/admin_boot.php';
require __DIR__ . '/config.php';

if (!isset($is_installed) || !$is_installed) {
    header("Location: admin_install.php");
    exit;
}

// Fetch Settings
$stmt = $pdo->query("SELECT * FROM settings WHERE id = 1");
$settings = $stmt->fetch(PDO::FETCH_ASSOC);

// Handle Login (ব্রুট-ফোর্স লক সহ)
if (isset($_POST['login'])) {
    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    if ($left = admin_login_locked()) {
        $error = "অনেকবার ভুল চেষ্টা হয়েছে। " . ceil($left / 60) . " মিনিট পরে আবার চেষ্টা করুন।";
    } else {
        $okUser = hash_equals((string)$settings['admin_user'], $username);
        $okPass = password_verify($password, (string)$settings['admin_pass']);   // সবসময় চলে, টাইমিং লিক ঠেকাতে
        if ($okUser && $okPass) {
            admin_login_cleared();
            admin_login_success();
            // Webhook secret অটো আপডেট (পুরোনো ইনস্টলেও বট সুরক্ষিত হয়ে যাবে)
            if (trim((string)$settings['bot_token']) !== '') {
                tg_set_webhook($settings['bot_token'], admin_webhook_url());
                tg_bot_username($pdo, true);
            }
            header("Location: admin_index.php");
            exit;
        } else {
            admin_login_failed();
            $error = "Invalid Username or Password!";
        }
    }
}

// Handle Logout
if (isset($_GET['logout'])) {
    admin_logout();
    header("Location: admin_index.php");
    exit;
}

// ==========================================
// 1. লগইন পেজ
// ==========================================
if (!isset($_SESSION['admin_logged_in'])) {
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Login</title>
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700&family=Inter:wght@400;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <style>
        :root { --accent: #0f9d8a; --ease: cubic-bezier(.22, .8, .24, 1); }
        * { box-sizing: border-box; }
        body {
            margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center;
            background: #08101f; color: #fff; font-family: 'Hind Siliguri', 'Inter', sans-serif; overflow: hidden;
        }
        .orb { position: fixed; border-radius: 50%; filter: blur(70px); opacity: .55; z-index: 0; }
        .orb.a { width: 420px; height: 420px; background: #0f9d8a; top: -140px; left: -120px; animation: drift 14s ease-in-out infinite; }
        .orb.b { width: 360px; height: 360px; background: #2563eb; bottom: -140px; right: -100px; animation: drift 17s ease-in-out infinite reverse; }
        .orb.c { width: 220px; height: 220px; background: #38d3b8; top: 55%; left: 62%; opacity: .25; animation: drift 11s ease-in-out infinite; }
        @keyframes drift { 0%,100% { transform: translate(0,0) scale(1); } 50% { transform: translate(40px,30px) scale(1.12); } }

        .grid-bg { position: fixed; inset: 0; z-index: 0; opacity: .07;
            background-image: linear-gradient(#fff 1px, transparent 1px), linear-gradient(90deg, #fff 1px, transparent 1px);
            background-size: 46px 46px; mask-image: radial-gradient(circle at center, #000 20%, transparent 75%); -webkit-mask-image: radial-gradient(circle at center, #000 20%, transparent 75%); }

        .login-box {
            position: relative; z-index: 2; width: 100%; max-width: 410px; margin: 20px; padding: 44px 36px 34px;
            background: rgba(255,255,255,.045); border: 1px solid rgba(255,255,255,.1); border-radius: 22px;
            backdrop-filter: blur(18px); -webkit-backdrop-filter: blur(18px);
            box-shadow: 0 30px 70px -20px rgba(0,0,0,.65);
            animation: rise .9s var(--ease) both;
        }
        @keyframes rise { from { opacity: 0; transform: translateY(34px) scale(.96); } to { opacity: 1; transform: none; } }
        .login-box.shake { animation: shake .5s; }
        @keyframes shake { 20%,60% { transform: translateX(-9px); } 40%,80% { transform: translateX(9px); } }

        .logo { width: 62px; height: 62px; margin: 0 auto 16px; border-radius: 18px; display: grid; place-items: center; font-size: 28px; color: #04211c;
            background: linear-gradient(135deg, #0f9d8a, #38d3b8); box-shadow: 0 10px 30px -6px rgba(56,211,184,.6); animation: bob 4s ease-in-out infinite; }
        @keyframes bob { 50% { transform: translateY(-6px); } }
        h3 { margin: 0; font-weight: 700; font-size: 26px; letter-spacing: .2px; text-align: center; }
        .sub { text-align: center; color: rgba(255,255,255,.55); font-size: 14px; margin: 4px 0 26px; }

        .field { position: relative; margin-bottom: 14px; opacity: 0; animation: rise .7s var(--ease) forwards; }
        .field:nth-of-type(1) { animation-delay: .25s; } .field:nth-of-type(2) { animation-delay: .35s; }
        .field i.lead { position: absolute; left: 16px; top: 50%; transform: translateY(-50%); color: rgba(255,255,255,.4); transition: color .25s; }
        .field input { width: 100%; padding: 14px 44px; background: rgba(0,0,0,.28); border: 1.5px solid rgba(255,255,255,.1);
            border-radius: 12px; color: #fff; font-size: 15px; outline: none; transition: border-color .25s, box-shadow .25s, background .25s; font-family: inherit; }
        .field input::placeholder { color: rgba(255,255,255,.35); }
        .field input:focus { border-color: var(--accent); background: rgba(0,0,0,.4); box-shadow: 0 0 0 4px rgba(15,157,138,.18); }
        .field input:focus ~ i.lead, .field:focus-within i.lead { color: #38d3b8; }
        .eye { position: absolute; right: 8px; top: 50%; transform: translateY(-50%); background: none; border: 0; color: rgba(255,255,255,.45); padding: 8px 10px; cursor: pointer; }
        .eye:hover { color: #fff; }

        .btn-login { position: relative; overflow: hidden; width: 100%; margin-top: 8px; padding: 14px; border: 0; border-radius: 12px; color: #fff; font-weight: 600; font-size: 15px; cursor: pointer;
            background: linear-gradient(135deg, #0f9d8a, #0b7f70); transition: transform .25s var(--ease), box-shadow .25s; font-family: inherit; opacity: 0; animation: rise .7s .45s var(--ease) forwards; }
        .btn-login:hover { transform: translateY(-2px); box-shadow: 0 14px 26px -10px rgba(15,157,138,.8); }
        .btn-login:active { transform: scale(.97); }
        .btn-login .arrow { display: inline-block; transition: transform .3s var(--ease); }
        .btn-login:hover .arrow { transform: translateX(5px); }
        .ripple { position: absolute; border-radius: 50%; background: rgba(255,255,255,.4); transform: scale(0); animation: rp .6s linear; pointer-events: none; }
        @keyframes rp { to { transform: scale(4); opacity: 0; } }

        .err { display: flex; align-items: center; gap: 8px; padding: 10px 14px; margin-bottom: 16px; border-radius: 12px; font-size: 14px;
            background: rgba(239,68,68,.12); border: 1px solid rgba(239,68,68,.35); color: #fca5a5; animation: rise .5s var(--ease) both; }
        .credit { text-align: center; margin-top: 26px; }
        .credit a { color: rgba(255,255,255,.4); font-size: 12px; font-weight: 600; text-decoration: none; transition: color .25s; }
        .credit a:hover { color: #38d3b8; }
        @media (prefers-reduced-motion: reduce) { *, *::before, *::after { animation-duration: .01ms !important; animation-delay: 0ms !important; } }
    </style>
</head>
<body>
    <div class="orb a"></div><div class="orb b"></div><div class="orb c"></div><div class="grid-bg"></div>

    <div class="login-box<?= isset($error) ? ' shake' : '' ?>">
        <div class="logo"><i class="bi bi-lightning-charge-fill"></i></div>
        <h3>Admin Login</h3>
        <p class="sub">SMM Bot Management</p>

        <?php if (isset($error)): ?>
            <div class="err"><i class="bi bi-exclamation-triangle-fill"></i> <?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form method="POST" autocomplete="on">
            <div class="field">
                <i class="bi bi-person lead"></i>
                <input type="text" name="username" required placeholder="Username" autofocus>
            </div>
            <div class="field">
                <i class="bi bi-lock lead"></i>
                <input type="password" name="password" id="pw" required placeholder="Password">
                <button type="button" class="eye" id="eye" tabindex="-1" aria-label="Show password"><i class="bi bi-eye"></i></button>
            </div>
            <button type="submit" name="login" class="btn-login">Sign in <span class="arrow">&rarr;</span></button>
        </form>

        <div class="credit">
            <a href="https://t.me/8801613535039" target="_blank" rel="noopener noreferrer"><i class="bi bi-telegram me-1"></i> Developer by Team Sohan</a>
        </div>
    </div>

    <script>
        var pw = document.getElementById('pw'), eye = document.getElementById('eye');
        eye.addEventListener('click', function () {
            var show = pw.type === 'password';
            pw.type = show ? 'text' : 'password';
            eye.innerHTML = '<i class="bi bi-eye' + (show ? '-slash' : '') + '"></i>';
        });
        document.querySelector('.btn-login').addEventListener('click', function (e) {
            var r = this.getBoundingClientRect(), d = Math.max(r.width, r.height), dot = document.createElement('span');
            dot.className = 'ripple';
            dot.style.cssText = 'width:' + d + 'px;height:' + d + 'px;left:' + (e.clientX - r.left - d / 2) + 'px;top:' + (e.clientY - r.top - d / 2) + 'px';
            this.appendChild(dot);
            setTimeout(function () { dot.remove(); }, 600);
        });
    </script>
</body>
</html>
<?php
    exit;
}

// ==========================================
// 2. ADMIN DASHBOARD PAGE (Logged In)
// ==========================================

// Fetch Stats for Dashboard
$total_users = $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
$total_orders = $pdo->query("SELECT COUNT(*) FROM orders")->fetchColumn();
$total_deposits = $pdo->query("SELECT SUM(amount) FROM deposits WHERE status='Completed'")->fetchColumn() ?: 0;
$total_spent = $pdo->query("SELECT SUM(charge) FROM orders WHERE status != 'Canceled' AND status != 'Refunded'")->fetchColumn() ?: 0;

// Extra Feature: Fetch Recent Users
$recent_users = $pdo->query("SELECT first_name, username, joined_at FROM users ORDER BY id DESC LIMIT 5")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - SMM Panel</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <style>
        body { background: #f1f5f9; font-family: 'Poppins', sans-serif; color: #1e293b; overflow-x: hidden;}
        
        /* Sidebar */
        .sidebar { 
            height: 100vh; background: #0f172a; padding-top: 20px; 
            position: fixed; width: 260px; z-index: 1040; transition: 0.3s ease; 
            box-shadow: 4px 0 20px rgba(0,0,0,0.05);
            overflow-y: auto;
        }
        .sidebar::-webkit-scrollbar { width: 5px; }
        .sidebar::-webkit-scrollbar-thumb { background: #334155; border-radius: 10px; }
        
        .sidebar-brand { color: #fff; font-weight: 700; font-size: 22px; text-align: center; margin-bottom: 30px; letter-spacing: 1px; display: flex; align-items: center; justify-content: center; gap: 10px;}
        
        .nav-item { padding: 0 15px; margin-bottom: 5px; }
        .sidebar a { 
            color: #94a3b8; text-decoration: none; padding: 12px 20px; 
            display: flex; align-items: center; font-weight: 500; font-size: 15px;
            border-radius: 12px; transition: all 0.3s; 
        }
        .sidebar a i { margin-right: 12px; font-size: 18px; }
        .sidebar a:hover, .sidebar a.active { background: rgba(99, 102, 241, 0.1); color: #6366f1; }
        .sidebar a.active { background: #6366f1; color: #fff; box-shadow: 0 4px 15px rgba(99, 102, 241, 0.3); }

        /* Main Content Area */
        .main-content { margin-left: 260px; padding: 30px; transition: 0.3s ease; }
        
        /* Mobile Header */
        .mobile-header { display: none; background: #fff; padding: 15px 20px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); align-items: center; justify-content: space-between; position: sticky; top: 0; z-index: 1030;}
        .menu-toggle { font-size: 24px; color: #0f172a; cursor: pointer; border: none; background: none; padding: 0;}
        
        /* Stat Cards */
        .stat-card { 
            background: #fff; padding: 25px; border-radius: 20px; 
            box-shadow: 0 10px 30px -10px rgba(0,0,0,0.05); 
            position: relative; overflow: hidden; border: none;
            transition: transform 0.3s;
        }
        .stat-card:hover { transform: translateY(-5px); }
        .stat-card h5 { color: #64748b; font-size: 13px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 8px;}
        .stat-card h3 { color: #0f172a; font-weight: 700; margin: 0; font-size: 28px; }
        .stat-icon { 
            position: absolute; right: 20px; top: 50%; transform: translateY(-50%); 
            width: 60px; height: 60px; border-radius: 16px; 
            display: flex; align-items: center; justify-content: center; font-size: 28px;
        }
        
        /* Gradients for Icons */
        .icon-blue { background: rgba(59, 130, 246, 0.1); color: #3b82f6; }
        .icon-purple { background: rgba(168, 85, 247, 0.1); color: #a855f7; }
        .icon-green { background: rgba(34, 197, 94, 0.1); color: #22c55e; }
        .icon-orange { background: rgba(249, 115, 22, 0.1); color: #f97316; }

        /* Responsive Design */
        @media (max-width: 991px) {
            .sidebar { transform: translateX(-100%); }
            .sidebar.show { transform: translateX(0); }
            .main-content { margin-left: 0; padding: 20px; }
            .mobile-header { display: flex; }
            /* Overlay */
            .sidebar-overlay { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 1035; display: none; }
            .sidebar-overlay.show { display: block; }
        }
    </style>
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="admin_panel.css">
</head>
<body>

<?php require __DIR__ . '/admin_nav.php'; ?>

<!-- Main Dashboard Content -->
<div class="main-content">
    
    <div class="d-flex justify-content-between align-items-center mb-4 d-none d-lg-flex">
        <div><h3 class="fw-bold text-dark m-0">System Overview</h3><div class="text-muted small mt-1" id="todayLine"></div></div>
        <div class="bg-white px-4 py-2 rounded-pill shadow-sm border fw-medium text-muted">
            <i class="bi bi-person-circle text-primary me-2"></i> Admin: <?= htmlspecialchars($settings['admin_user']) ?>
        </div>
    </div>

    <!-- Quick Stats Row -->
    <div class="row">
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="stat-card" style="--bar:#3b82f6">
                <h5>Total Users</h5>
                <h3 data-count="<?= (int)$total_users ?>"><?= number_format($total_users) ?></h3>
                <div class="stat-icon icon-blue"><i class="bi bi-people-fill"></i></div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="stat-card" style="--bar:#a855f7">
                <h5>Total Orders</h5>
                <h3 data-count="<?= (int)$total_orders ?>"><?= number_format($total_orders) ?></h3>
                <div class="stat-icon icon-purple"><i class="bi bi-cart-check-fill"></i></div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="stat-card" style="--bar:#22c55e">
                <h5>Total Deposits</h5>
                <h3 data-count="<?= (float)$total_deposits ?>" data-decimals="2" data-prefix="৳ ">৳ <?= number_format($total_deposits, 2) ?></h3>
                <div class="stat-icon icon-green"><i class="bi bi-wallet2"></i></div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="stat-card" style="--bar:#f97316">
                <h5>Total Spent</h5>
                <h3 data-count="<?= (float)$total_spent ?>" data-decimals="2" data-prefix="৳ ">৳ <?= number_format($total_spent, 2) ?></h3>
                <div class="stat-icon icon-orange"><i class="bi bi-graph-up-arrow"></i></div>
            </div>
        </div>
    </div>
    
    <div class="row">
        <!-- Quick Guide Setup -->
        <div class="col-xl-8 mb-4">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body p-4">
                    <h5 class="fw-bold mb-3" style="color: #0f172a;"><i class="bi bi-list-check text-primary me-2"></i> Quick Setup Guide</h5>
                    <p class="text-muted" style="font-size: 14px;">আপনার প্যানেল সম্পূর্ণ প্রস্তুত। সিস্টেম পুরোপুরি চালু করতে নিচের ধাপগুলো সম্পন্ন করুন:</p>
                    
                    <ul class="list-unstyled mt-4" style="line-height: 2;">
                        <li><i class="bi bi-1-circle-fill text-primary me-2 fs-5"></i> <b>Categories:</b> টেলিগ্রাম বা ইউটিউবের মত ক্যাটাগরি তৈরি করুন।</li>
                        <li><i class="bi bi-2-circle-fill text-primary me-2 fs-5"></i> <b>Services:</b> SMMGen এর ID বসিয়ে অটোমেটিক সার্ভিস ইমপোর্ট করুন।</li>
                        <li><i class="bi bi-3-circle-fill text-primary me-2 fs-5"></i> <b>Gateways:</b> ডিপোজিটের জন্য বিকাশ/নগদ ম্যানুয়াল নাম্বার সেট করুন।</li>
                        <li><i class="bi bi-4-circle-fill text-primary me-2 fs-5"></i> <b>Bot Settings:</b> ওয়েবসাইটের নোটিশ এবং অন্যান্য নিয়মকানুন সেট করুন।</li>
                    </ul>
                </div>
            </div>
        </div>
        
        <!-- Live Bot Status & Recent Users -->
        <div class="col-xl-4 mb-4">
            <!-- Bot Card -->
            <div class="card border-0 shadow-sm rounded-4 mb-4" style="background: linear-gradient(135deg, #0f9d8a 0%, #0a6f63 100%); color: white;">
                <div class="card-body p-4 text-center">
                    <div style="width: 70px; height: 70px; background: rgba(255,255,255,0.2); border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 15px auto; font-size: 30px;">
                        <i class="bi bi-telegram"></i>
                    </div>
                    <h5 class="fw-bold">Bot is Active</h5>
                    <p class="small opacity-75 mb-3"><span class="live-dot"></span> Webhook connected</p>
                    <a href="https://t.me/<?= htmlspecialchars(tg_bot_username($pdo)) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-light fw-bold rounded-pill px-4" style="color:#0b7f70">Open Bot</a>
                </div>
            </div>
            
            <!-- Extra Feature: Recent Users -->
            <div class="card border-0 shadow-sm rounded-4">
                <div class="card-header bg-white border-0 pt-4 pb-0">
                    <h6 class="fw-bold text-dark m-0"><i class="bi bi-person-plus-fill text-success me-2"></i> Recent Signups</h6>
                </div>
                <div class="card-body p-4 pt-3">
                    <?php foreach($recent_users as $ru): ?>
                        <div class="d-flex align-items-center mb-3">
                            <div style="width: 40px; height: 40px; border-radius: 50%; background: #e2e8f0; display:flex; align-items:center; justify-content:center; font-weight:bold; color: #475569; flex-shrink: 0;">
                                <?= strtoupper(substr($ru['first_name'], 0, 1)) ?>
                            </div>
                            <div class="ms-3 overflow-hidden">
                                <div class="fw-semibold text-dark text-truncate" style="font-size: 14px;"><?= htmlspecialchars($ru['first_name']) ?></div>
                                <div class="text-muted small text-truncate">@<?= htmlspecialchars($ru['username'] ?? 'User') ?></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                    <?php if(empty($recent_users)) echo "<div class='text-muted small'>No users yet.</div>"; ?>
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

<script>
    (function () {
        var el = document.getElementById('todayLine');
        if (el) el.textContent = new Date().toLocaleDateString('en-GB', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
    })();
</script>
<script src="admin_panel.js"></script>
</body>
</html>