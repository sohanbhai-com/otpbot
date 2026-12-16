<?php
// admin_backup.php - ডাটা ব্যাকআপ ডাউনলোড ও রিস্টোর (আপডেট বা সার্ভার বদলালে ডাটা বাঁচাতে)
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

/** শুধু টেবিল ফাইল ও একটি মাইগ্রেশন ফ্ল্যাগ ব্যাকআপে যাবে (লগ ও লগইন-লক বাদ) */
function bk_allowed($rel)
{
    if ($rel === '.cleanup_v2_done') return true;
    if ($rel === 'login_throttle.json.php') return false;
    return (bool)preg_match('/^[A-Za-z0-9_\-]+\.json\.php$/', $rel);
}

function bk_files()
{
    $out = [];
    foreach ((array)@scandir(DATA_DIR) as $f) {
        if ($f === '.' || $f === '..') continue;
        if (is_file(DATA_DIR . '/' . $f) && bk_allowed($f)) $out[] = $f;
    }
    sort($out);
    return $out;
}

function bk_read($path)
{
    $fh = @fopen($path, 'rb');
    if (!$fh) return '';
    @flock($fh, LOCK_SH);
    $c = stream_get_contents($fh);
    @flock($fh, LOCK_UN);
    fclose($fh);
    return (string)$c;
}

/* ---------- ডাউনলোড ---------- */
if (($_GET['action'] ?? '') === 'download') {
    $pack = ['magic' => 'smmbot-backup', 'v' => 1, 'created' => date('c'), 'files' => []];
    foreach (bk_files() as $f) {
        $pack['files'][$f] = base64_encode(bk_read(DATA_DIR . '/' . $f));
    }
    $json = json_encode($pack);
    $gz = function_exists('gzencode');
    $out = $gz ? gzencode($json, 6) : $json;
    $name = 'smm-backup-' . date('Ymd-His') . ($gz ? '.json.gz' : '.json');
    while (ob_get_level()) @ob_end_clean();
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . $name . '"');
    header('Content-Length: ' . strlen($out));
    header('Cache-Control: no-store');
    echo $out;
    exit;
}

/* ---------- রিস্টোর ---------- */
$message = '';
if (isset($_POST['restore'])) {
    $err = '';
    $f = $_FILES['bk'] ?? null;
    if (empty($_POST['confirm'])) {
        $err = 'নিশ্চিত করার বক্সে টিক দিন।';
    } elseif (!$f || ($f['error'] ?? 4) !== UPLOAD_ERR_OK) {
        $err = ($f['error'] ?? 4) === UPLOAD_ERR_INI_SIZE || ($f['error'] ?? 4) === UPLOAD_ERR_FORM_SIZE
            ? 'ফাইল সার্ভারের আপলোড সীমার চেয়ে বড়।' : 'ব্যাকআপ ফাইল আপলোড হয়নি।';
    } else {
        $raw = (string)file_get_contents($f['tmp_name']);
        if (substr($raw, 0, 2) === "\x1f\x8b") {
            $raw = function_exists('gzdecode') ? (string)@gzdecode($raw) : '';
        }
        $pack = json_decode($raw, true);
        if (!is_array($pack) || ($pack['magic'] ?? '') !== 'smmbot-backup' || empty($pack['files']) || !is_array($pack['files'])) {
            $err = 'এটা সঠিক ব্যাকআপ ফাইল নয়।';
        }
    }

    $ready = [];
    if (!$err) {
        foreach ($pack['files'] as $name => $b64) {
            if (!is_string($name) || !bk_allowed($name)) { $err = 'ব্যাকআপে অনুমোদিত নয় এমন ফাইল আছে: ' . htmlspecialchars((string)$name); break; }
            $c = base64_decode((string)$b64, true);
            if ($c === false) { $err = 'ব্যাকআপ নষ্ট (' . htmlspecialchars($name) . ')।'; break; }
            if ($name !== '.cleanup_v2_done') {
                if (strpos($c, FileDB::GUARD) !== 0) { $err = 'ব্যাকআপ নষ্ট (' . htmlspecialchars($name) . ')।'; break; }
                $j = json_decode(substr($c, strlen(FileDB::GUARD)), true);
                if (!is_array($j) || !array_key_exists('rows', $j)) { $err = 'ব্যাকআপ নষ্ট (' . htmlspecialchars($name) . ')।'; break; }
            }
            $ready[$name] = $c;
        }
        if (!$err && (!isset($ready['settings.json.php']) || !isset($ready['users.json.php']))) {
            $err = 'এটা সম্পূর্ণ ব্যাকআপ নয় (settings বা users নেই)।';
        }
    }

    if ($err) {
        $message = "<div class='alert alert-danger custom-alert'><i class='bi bi-x-octagon-fill me-2'></i> $err</div>";
    } else {
        // সব যাচাই পাস: এবার একে একে লেখা (টেম্প ফাইলে লিখে rename)
        $n = 0; $bad = [];
        foreach ($ready as $name => $c) {
            $tmp = DATA_DIR . '/' . $name . '.tmp' . getmypid();
            if (@file_put_contents($tmp, $c, LOCK_EX) !== false && @rename($tmp, DATA_DIR . '/' . $name)) $n++;
            else { @unlink($tmp); $bad[] = $name; }
        }
        if ($bad) {
            $message = "<div class='alert alert-warning custom-alert'>" . $n . "টি ফাইল রিস্টোর হয়েছে, কিন্তু এগুলো লেখা যায়নি: " . htmlspecialchars(implode(', ', $bad)) . "</div>";
        } else {
            $message = "<div class='alert alert-success custom-alert'><i class='bi bi-check-circle-fill me-2'></i> রিস্টোর সফল। $n টি ডাটা ফাইল ফিরে এসেছে। (সেশন বাতিল হতে পারে, দরকার হলে আবার লগইন করুন)</div>";
        }
    }
}

$files = bk_files();
$total_size = 0;
foreach ($files as $fn) $total_size += (int)@filesize(DATA_DIR . '/' . $fn);

$on_render = (bool)getenv('RENDER');
$sa = @stat(DATA_DIR); $sb = @stat(__DIR__);
$separate_disk = $sa && $sb && $sa['dev'] !== $sb['dev'];
$warn_no_disk = $on_render && !$separate_disk;

function fmt_size($b) { return $b >= 1048576 ? round($b / 1048576, 2) . ' MB' : max(1, round($b / 1024)) . ' KB'; }
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Backup &amp; Restore</title>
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
    
        .step-no { width: 28px; height: 28px; border-radius: 50%; background: #eef2ff; color: #4f46e5; font-weight: 700; font-size: 13px; display: inline-grid; place-items: center; flex-shrink: 0; }
        .file-row { display: flex; justify-content: space-between; padding: 8px 0; border-bottom: 1px dashed #e2e8f0; font-size: 13px; }
        .file-row:last-child { border-bottom: none; }
    </style>
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="admin_panel.css">
</head>
<body>

<?php require __DIR__ . '/admin_nav.php'; ?>

<div class="main-content">
    <h3 class="fw-bold mb-4 text-dark"><i class="bi bi-cloud-arrow-down-fill text-primary me-2"></i> Backup &amp; Restore</h3>
    <?= $message ?>

    <?php if ($warn_no_disk): ?>
        <div class="alert alert-danger custom-alert">
            <i class="bi bi-exclamation-octagon-fill me-2"></i>
            <b>সতর্কতা:</b> Render-এ ডাটার জন্য আলাদা Disk লাগানো নেই। এই অবস্থায় প্রতিবার নতুন ডিপ্লয় বা রিস্টার্টে সব ডাটা মুছে যাবে।
            Disk লাগান (Mount Path: <code>/var/www/html/data</code>), অথবা প্রতিটি আপডেটের আগে নিচ থেকে ব্যাকআপ নামিয়ে রাখুন।
        </div>
    <?php elseif ($on_render): ?>
        <div class="alert alert-success custom-alert"><i class="bi bi-hdd-fill me-2"></i> ডাটা আলাদা Disk-এ আছে, নতুন কোড ডিপ্লয় করলেও ডাটা থাকবে।</div>
    <?php endif; ?>

    <div class="row g-4">
        <div class="col-lg-6">
            <div class="custom-card">
                <h5 class="fw-bold mb-1"><span class="step-no me-2">১</span> ব্যাকআপ নামান</h5>
                <p class="text-muted small mb-3">ইউজার, ব্যালেন্স, অর্ডার, ডিপোজিট, সেটিংস, সার্ভিস, গেটওয়ে সব একটি ফাইলে নামবে।</p>
                <div class="info-box mb-3">
                    <div class="file-row"><span>ডাটা ফাইল</span><b><?= count($files) ?> টি</b></div>
                    <div class="file-row"><span>মোট সাইজ</span><b><?= fmt_size($total_size) ?></b></div>
                </div>
                <a href="?action=download" class="btn-primary-custom d-block text-center text-decoration-none"><i class="bi bi-download me-2"></i> Backup ডাউনলোড</a>
                <div class="small text-danger mt-3"><i class="bi bi-shield-exclamation me-1"></i> ফাইলে বট টোকেন ও অ্যাডমিন পাসওয়ার্ড হ্যাশ থাকে। কারও সাথে শেয়ার করবেন না, GitHub-এও দেবেন না।</div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="custom-card">
                <h5 class="fw-bold mb-1"><span class="step-no me-2">২</span> ব্যাকআপ থেকে ফিরিয়ে আনুন</h5>
                <p class="text-muted small mb-3">নতুন ডিপ্লয় বা নতুন সার্ভারের পর ডাটা মুছে গেলে এখান থেকে ফেরত আনুন।</p>
                <form method="POST" enctype="multipart/form-data" onsubmit="return confirm('ব্যাকআপে থাকা সব ডাটা এখনকার ডাটার জায়গায় বসবে। চালিয়ে যাবেন?');">
                    <input type="file" name="bk" class="form-control mb-3" accept=".gz,.json" required>
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" name="confirm" value="1" id="cf">
                        <label class="form-check-label small" for="cf">আমি জানি, এতে এখনকার ডাটা বদলে যাবে।</label>
                    </div>
                    <button type="submit" name="restore" class="btn-primary-custom w-100" style="background:linear-gradient(135deg,#f59e0b,#d97706);"><i class="bi bi-upload me-2"></i> Restore করুন</button>
                </form>
            </div>
        </div>
    </div>

    <div class="custom-card">
        <h5 class="fw-bold mb-3"><i class="bi bi-arrow-repeat text-primary me-2"></i> ডাটা না হারিয়ে আপডেট করার নিয়ম</h5>
        <ol class="small mb-0" style="line-height:2;">
            <li>আপডেটের আগে এখান থেকে একটা <b>Backup</b> নামিয়ে রাখুন।</li>
            <li>GitHub-এ শুধু কোড ফাইল আপলোড করুন। <code>data</code> ফোল্ডার GitHub-এ নেই, থাকবেও না (<code>.gitignore</code> আটকে দেয়)।</li>
            <li>Render-এ <b>Disk</b> লাগানো থাকলে ডিপ্লয়ের পরও ডাটা থেকে যায়। Disk না থাকলে ডিপ্লয়ের পর এখানে এসে <b>Restore</b> করুন।</li>
            <li>নতুন ভার্সনের জিপ থেকে শুধু বদলানো ফাইলগুলো রিপোতে বসান, বাকি ফাইল ছুঁতে হবে না।</li>
        </ol>
    </div>

    <div class="custom-card">
        <h6 class="fw-bold mb-3">ব্যাকআপে যা যা যাবে</h6>
        <?php foreach ($files as $fn): ?>
            <div class="file-row"><span><i class="bi bi-file-earmark-lock2 text-muted me-2"></i><?= htmlspecialchars($fn) ?></span><span class="text-muted"><?= fmt_size((int)@filesize(DATA_DIR . '/' . $fn)) ?></span></div>
        <?php endforeach; ?>
    </div>

    <div class="text-center mt-4 pb-3">
        <a href="https://t.me/8801613535039" target="_blank" rel="noopener noreferrer" style="text-decoration:none; color:#64748b; font-size:12px; font-weight:600;">
            <i class="bi bi-telegram text-primary me-1"></i> Developer by Team Sohan
        </a>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="admin_panel.js"></script>
</body>
</html>
